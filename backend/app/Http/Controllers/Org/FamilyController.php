<?php

namespace App\Http\Controllers\Org;

use App\Http\Controllers\Controller;
use App\Http\Resources\FamilyMemberResource;
use App\Http\Resources\FamilyResource;
use App\Http\Resources\FamilyTypeResource;
use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\FamilyType;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Padrón de familias y sus integrantes. */
class FamilyController extends Controller
{
    public const OPTIONS = [
        'housing_situations' => ['propietario', 'alquilado', 'prestado', 'tomado', 'en_situacion_de_calle', 'otro'],
        'family_statuses' => ['activa', 'inactiva'],
        'member_statuses' => ['activo', 'inactivo'],
        'genders' => ['masculino', 'femenino', 'otro', 'no_especificado'],
        'relationships' => ['jefe_hogar', 'conyuge', 'hijo', 'padre_madre', 'abuelo', 'nieto', 'hermano', 'tio', 'sobrino', 'otro_familiar', 'no_familiar'],
        'document_types' => ['dni', 'pasaporte', 'otro'],
        'employment_levels' => ['empleado_formal', 'empleado_informal', 'desempleado', 'jubilado_pensionado', 'trabajo_domestico', 'otro'],
        'education_levels' => ['sin_instruccion', 'primario_incompleto', 'primario_completo', 'secundario_incompleto', 'secundario_completo', 'terciario_universitario', 'otro'],
    ];

    /** GET /org/families?search&status&source (por defecto, sólo las cargadas por la organización) */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'source' => ['nullable', 'in:manual,program_enrollment,all'],
            'status' => ['nullable', 'in:activa,inactiva,suspendida'],
        ]);
        $q = $this->families($request)->orderBy('name');
        $source = $request->query('source', 'manual');
        if ($source !== 'all') {
            $q->where('source', $source);
        }
        if ($s = $request->query('status')) {
            $q->where('status', $s);
        }
        if ($t = trim((string) $request->query('search'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$t}%")->orWhere('code', 'like', "%{$t}%"));
        }

        return $this->paginated($q->get(), $request, fn ($f) => (new FamilyResource($f))->resolve(), 25);
    }

    /** GET /org/families/{id} */
    public function show(Request $request, string $family): JsonResponse
    {
        $f = $this->families($request)->find($family);

        return $f ? $this->ok(new FamilyResource($f)) : $this->fail(404, 'Familia no encontrada', null, 'FAMILY_NOT_FOUND');
    }

    /** GET /org/families/demographics — composición del padrón. */
    public function demographics(Request $request): JsonResponse
    {
        $families = $this->families($request)->get();
        $members = $families->flatMap->members;
        $count = fn (callable $fn) => $members->filter($fn)->count();
        $byAge = $members->countBy(fn (FamilyMember $m) => $m->ageGroup());

        return $this->ok([
            'total_families' => $families->count(),
            'total_members' => $members->count(),
            'weighted_beneficiaries' => round($members->sum(fn (FamilyMember $m) => $m->nutritionalWeight()), 2),
            'family_types' => $families->filter->familyType->groupBy('family_type_id')->map(fn ($g) => [
                'name' => $g->first()->familyType->name,
                'code' => $g->first()->familyType->code,
                'count' => $g->count(),
            ])->values(),
            'age_groups' => collect(['infants_0_2', 'children_3_12', 'teens_13_17', 'adults_18_64', 'seniors_65_plus'])
                ->mapWithKeys(fn ($g) => [$g => $byAge->get($g, 0)]),
            'special_conditions' => [
                'pregnant_women' => $count(fn ($m) => $m->is_pregnant),
                'nursing_mothers' => $count(fn ($m) => $m->is_nursing_mother),
                'diabetics' => $count(fn ($m) => $m->is_diabetic),
                'celiacs' => $count(fn ($m) => $m->is_celiac),
                'lactose_intolerant' => $count(fn ($m) => $m->is_lactose_intolerant),
                'disabled' => $count(fn ($m) => $m->has_disability),
            ],
        ]);
    }

    /** GET /org/family-types */
    public function types(Request $request): JsonResponse
    {
        return $this->ok(FamilyTypeResource::collection(
            FamilyType::where('tenant_id', $this->org($request)->tenant_id)->orderBy('name')->get()
        ));
    }

    /** GET /org/families/form-config — qué campos pide el Banco y sus opciones. */
    public function formConfig(): JsonResponse
    {
        return $this->ok([
            'config' => ['required_fields' => [
                'housing_situation' => ['enabled' => true, 'required' => false],
                'employment_level' => ['enabled' => true, 'required' => false],
                'education_level' => ['enabled' => true, 'required' => false],
                'email' => ['enabled' => true, 'required' => false],
            ]],
            'options' => self::OPTIONS,
        ]);
    }

    /** GET /org/families/members/search?document_number — ¿ya está esa persona en la organización? */
    public function searchMember(Request $request): JsonResponse
    {
        $dni = self::digits($request->query('document_number'));
        if (! $dni) {
            return $this->invalid('document_number', 'Indicá el DNI.');
        }
        $m = $this->memberByDni($this->org($request), $dni);

        return $this->ok($m ? ['found' => true, 'member' => [
            'id' => $m->id,
            'first_name' => $m->first_name,
            'last_name' => $m->last_name,
            'status' => $m->status,
            'family' => ['id' => $m->family->id, 'name' => $m->family->name, 'code' => $m->family->code, 'source' => $m->family->source],
        ]] : ['found' => false]);
    }

    /** POST /org/families — alta con sus integrantes. */
    public function store(Request $request): JsonResponse
    {
        $org = $this->org($request);
        $data = $request->validate($this->familyRules(true) + $this->memberRules('members.*.', true) + [
            'members' => ['nullable', 'array', 'max:30'],
        ], $this->messages());

        // DNI único dentro de la organización y sin repetir dentro de la familia
        $errors = [];
        $seen = [];
        foreach ($data['members'] ?? [] as $i => $m) {
            $d = self::digits($m['document_number'] ?? null);
            if (! $d) {
                continue;
            }
            if ($taken = $this->memberByDni($org, $d)) {
                $errors["members.$i.document_number"] = [$this->dniMessage($taken->family)];
            } elseif (isset($seen[$d])) {
                $errors["members.$i.document_number"] = ['Ese DNI está repetido en la familia.'];
            }
            $seen[$d] = true;
        }
        if ($errors) {
            return $this->fail(422, reset($errors)[0], $errors);
        }

        $family = DB::transaction(function () use ($org, $data) {
            $family = $org->families()->create([
                'family_type_id' => $data['family_type_id'],
                'source' => 'manual',
                'code' => $this->nextCode(),
                'name' => $data['name'],
                'registration_date' => now()->toDateString(),
                'status' => 'activa',
            ] + collect($data)->only(['phone', 'email', 'notes', 'special_needs_notes', 'housing_situation', 'employment_level', 'education_level'])->all());

            $hasHead = false;
            foreach ($data['members'] ?? [] as $m) {
                $isHead = ! $hasHead && ($m['is_head_of_household'] ?? false);
                $hasHead = $hasHead || $isHead;
                $family->members()->create($this->memberAttributes($m) + ['is_head_of_household' => $isHead]);
            }

            return $family;
        });

        return $this->ok(new FamilyResource($family->load(['familyType', 'members'])), 201, 'Familia creada exitosamente');
    }

    /** PUT /org/families/{id} — sólo cambia lo enviado; `null` o `''` borra el dato. */
    public function update(Request $request, string $family): JsonResponse
    {
        [$f, $blocked] = $this->editable($request, $family);
        if ($blocked) {
            return $blocked;
        }
        $data = $request->validate($this->familyRules(false) + [
            'status' => ['sometimes', 'in:activa,inactiva'],
        ], $this->messages() + ['status.in' => 'El estado no es válido.']);

        $f->fill(array_map(fn ($v) => $v === '' ? null : $v, $data))->save();

        return $this->ok(new FamilyResource($f->fresh(['familyType', 'members'])), 200, 'Familia actualizada exitosamente');
    }

    /** DELETE /org/families/{id} — si tiene entregas registradas, 409: se pasa a inactiva. */
    public function destroy(Request $request, string $family): JsonResponse
    {
        [$f, $blocked] = $this->editable($request, $family);
        if ($blocked) {
            return $blocked;
        }
        if ($f->deliveries_count > 0) {
            return $this->fail(409, 'No se puede borrar la familia porque tiene entregas registradas. Podés pasarla a inactiva.',
                ['reasons' => ['tiene entregas registradas']]);
        }
        $f->delete();

        return $this->message('Familia dada de baja');
    }

    /** GET /org/families/{id}/members */
    public function members(Request $request, string $family): JsonResponse
    {
        $f = $this->families($request)->find($family);

        return $f ? $this->ok(FamilyMemberResource::collection($f->members))
            : $this->fail(404, 'Familia no encontrada', null, 'FAMILY_NOT_FOUND');
    }

    /** POST /org/families/{id}/members */
    public function addMember(Request $request, string $family): JsonResponse
    {
        [$f, $blocked] = $this->editable($request, $family);
        if ($blocked) {
            return $blocked;
        }
        $data = $request->validate($this->memberRules('', true), $this->messages());
        if (($d = self::digits($data['document_number'] ?? null)) && ($taken = $this->memberByDni($f->organization, $d))) {
            return $this->invalid('document_number', $this->dniMessage($taken->family));
        }

        $m = DB::transaction(function () use ($f, $data) {
            if ($data['is_head_of_household'] ?? false) {
                $f->members()->update(['is_head_of_household' => false]);
            }

            return $f->members()->create($this->memberAttributes($data));
        });

        return $this->ok(new FamilyMemberResource($m), 201, 'Miembro agregado exitosamente');
    }

    /** PUT /org/families/{id}/members/{member} — un solo referente: marcar uno desmarca al anterior. */
    public function updateMember(Request $request, string $family, string $member): JsonResponse
    {
        [$f, $blocked] = $this->editable($request, $family);
        if ($blocked) {
            return $blocked;
        }
        $m = $f->members()->find($member);
        if (! $m) {
            return $this->fail(404, 'Miembro no encontrado');
        }
        $data = $request->validate($this->memberRules('', false), $this->messages());
        if (($d = self::digits($data['document_number'] ?? null)) && ($taken = $this->memberByDni($f->organization, $d, $m->id))) {
            return $this->invalid('document_number', $this->dniMessage($taken->family));
        }

        DB::transaction(function () use ($f, $m, $data) {
            if (($data['is_head_of_household'] ?? null) === true) {
                $f->members()->whereKeyNot($m->id)->update(['is_head_of_household' => false]);
            }
            $m->fill(array_map(fn ($v) => $v === '' ? null : $v, $data))->save();
        });

        return $this->ok(new FamilyMemberResource($m->fresh()), 200, 'Miembro actualizado exitosamente');
    }

    /** DELETE /org/families/{id}/members/{member} */
    public function removeMember(Request $request, string $family, string $member): JsonResponse
    {
        [$f, $blocked] = $this->editable($request, $family);
        if ($blocked) {
            return $blocked;
        }
        $m = $f->members()->find($member);
        if (! $m) {
            return $this->fail(404, 'Miembro no encontrado');
        }
        $m->delete();

        return $this->message('Miembro quitado');
    }

    // ─── Ayudas ─────────────────────────────────────────────────────────────

    private function families(Request $request)
    {
        return $this->org($request)->families()->with(['familyType', 'members']);
    }

    /**
     * Familia de la organización que se puede editar. Suspendida por el Banco o cargada por un
     * programa → 409 con su `error_code`.
     *
     * @return array{0: ?Family, 1: ?JsonResponse}
     */
    private function editable(Request $request, string $id): array
    {
        $f = $this->families($request)->find($id);
        if (! $f) {
            return [null, $this->fail(404, 'Familia no encontrada', null, 'FAMILY_NOT_FOUND')];
        }
        if ($f->status === 'suspendida') {
            return [$f, $this->fail(409, 'El banco suspendió esta familia. Para reactivarla o cambiarla, pedíselo al banco.', null, 'FAMILY_SUSPENDED_BY_BANK')];
        }
        if ($f->source !== 'manual') {
            return [$f, $this->fail(409, 'Esta familia la carga el banco por un programa: no se edita desde la app.', null, 'FAMILY_MANAGED_BY_BANK')];
        }

        return [$f, null];
    }

    private function familyRules(bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$req, 'string', 'max:255'],
            'family_type_id' => [$req, 'uuid', 'exists:family_types,id'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'special_needs_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'housing_situation' => ['sometimes', 'nullable', 'in:'.implode(',', self::OPTIONS['housing_situations'])],
            'employment_level' => ['sometimes', 'nullable', 'in:'.implode(',', self::OPTIONS['employment_levels'])],
            'education_level' => ['sometimes', 'nullable', 'in:'.implode(',', self::OPTIONS['education_levels'])],
        ];
    }

    private function memberRules(string $prefix, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';
        $rules = [
            'first_name' => [$req, 'string', 'max:100'],
            'last_name' => [$req, 'string', 'max:100'],
            'document_type' => ['sometimes', 'nullable', 'in:'.implode(',', self::OPTIONS['document_types'])],
            'document_number' => ['sometimes', 'nullable', 'string', 'max:20'],
            'birth_date' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
            'gender' => ['sometimes', 'nullable', 'in:'.implode(',', self::OPTIONS['genders'])],
            'relationship' => ['sometimes', 'nullable', 'in:'.implode(',', self::OPTIONS['relationships'])],
            'is_head_of_household' => ['sometimes', 'boolean'],
            'is_pregnant' => ['sometimes', 'boolean'],
            'is_nursing_mother' => ['sometimes', 'boolean'],
            'is_diabetic' => ['sometimes', 'boolean'],
            'is_celiac' => ['sometimes', 'boolean'],
            'is_lactose_intolerant' => ['sometimes', 'boolean'],
            'has_disability' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:'.implode(',', self::OPTIONS['member_statuses'])],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];

        return collect($rules)->mapWithKeys(fn ($r, $k) => [$prefix.$k => $r])->all();
    }

    private function memberAttributes(array $m): array
    {
        return collect($m)->only(array_keys($this->memberRules('', true)))->all()
            + ['document_type' => ! empty($m['document_number']) ? 'dni' : null, 'status' => 'activo'];
    }

    private function messages(): array
    {
        return [
            'name.required' => 'El nombre es obligatorio.',
            'family_type_id.required' => 'Elegí el tipo de familia.',
            'first_name.required' => 'El nombre es obligatorio.',
            'last_name.required' => 'El apellido es obligatorio.',
            'members.*.first_name.required' => 'El nombre es obligatorio.',
            'members.*.last_name.required' => 'El apellido es obligatorio.',
        ];
    }

    private function memberByDni(Organization $org, string $dni, ?string $exceptId = null): ?FamilyMember
    {
        return FamilyMember::with('family')
            ->whereHas('family', fn ($q) => $q->where('organization_id', $org->id))
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->whereNotNull('document_number')->get()
            ->first(fn (FamilyMember $m) => self::digits($m->document_number) === $dni);
    }

    private function dniMessage(Family $f): string
    {
        return "Ya hay una persona con ese DNI en la organización (familia {$f->code}, {$f->name}).";
    }

    private function nextCode(): string
    {
        $year = now()->year;
        $n = Family::where('code', 'like', "FAM-$year-%")->count() + 1;
        do {
            $code = sprintf('FAM-%d-%04d', $year, $n++);
        } while (Family::where('code', $code)->exists());

        return $code;
    }

    private static function digits(mixed $v): string
    {
        return preg_replace('/\D/', '', (string) $v);
    }
}
