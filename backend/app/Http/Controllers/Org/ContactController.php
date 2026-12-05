<?php

namespace App\Http\Controllers\Org;

use App\Http\Controllers\Controller;
use App\Http\Resources\ContactResource;
use App\Models\MermaAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Padrón de contactos de la organización. Autorizar a retirar lo hace el Banco. */
class ContactController extends Controller
{
    private const DNI_TAKEN = 'Ya hay un contacto de la organización con ese DNI.';

    /** GET /org/contacts — sin paginar. */
    public function index(Request $request): JsonResponse
    {
        return $this->ok(ContactResource::collection(
            $this->org($request)->contacts()->orderByDesc('is_primary')->orderBy('name')->get()
        ));
    }

    /** POST /org/contacts */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules(true), ['name.required' => 'El nombre es obligatorio.']);
        $org = $this->org($request);
        $dni = $this->normalizeDni($data['dni'] ?? null);
        if ($dni && $org->contacts()->where('dni', $dni)->exists()) {
            return $this->invalid('dni', self::DNI_TAKEN);
        }

        $contact = DB::transaction(function () use ($org, $data, $dni) {
            if ($data['is_primary'] ?? false) {
                $org->contacts()->update(['is_primary' => false]);
            }

            return $org->contacts()->create([
                'name' => $data['name'],
                'position' => $data['position'] ?? null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'dni' => $dni,
                'is_primary' => (bool) ($data['is_primary'] ?? false),
                'authorizations' => [],
            ]);
        });

        return $this->ok(new ContactResource($contact), 201, 'Contacto agregado');
    }

    /** PUT /org/contacts/{id} — a alguien autorizado por el Banco no se le cambia nombre ni DNI (409). */
    public function update(Request $request, string $contact): JsonResponse
    {
        $org = $this->org($request);
        $c = $org->contacts()->find($contact);
        if (! $c) {
            return $this->fail(404, 'Contacto no encontrado', null, 'CONTACT_NOT_FOUND');
        }
        $data = $request->validate($this->rules(false));
        $dni = array_key_exists('dni', $data) ? $this->normalizeDni($data['dni']) : $c->dni;

        $identityChanged = (array_key_exists('name', $data) && $data['name'] !== $c->name) || $dni !== $c->dni;
        if ($c->isPickupAuthorized() && $identityChanged) {
            return $this->fail(409, 'Esta persona está autorizada por el banco para retirar: no se le puede cambiar el nombre ni el DNI. '
                .'Si es otra persona, cargala como contacto nuevo y pedile al banco que la autorice.', null, 'CONTACT_IDENTITY_LOCKED');
        }
        if ($dni && $org->contacts()->where('dni', $dni)->whereKeyNot($c->id)->exists()) {
            return $this->invalid('dni', self::DNI_TAKEN);
        }

        DB::transaction(function () use ($org, $c, $data, $dni) {
            if (($data['is_primary'] ?? null) === true) {
                $org->contacts()->whereKeyNot($c->id)->update(['is_primary' => false]);
            }
            $c->fill(collect($data)->only(['name', 'position', 'phone', 'email', 'is_primary'])->all() + ['dni' => $dni])->save();
        });

        return $this->ok(new ContactResource($c->fresh()), 200, 'Contacto actualizado');
    }

    /** DELETE /org/contacts/{id} — 409 si está declarado para un retiro de merma en curso. */
    public function destroy(Request $request, string $contact): JsonResponse
    {
        $c = $this->org($request)->contacts()->find($contact);
        if (! $c) {
            return $this->fail(404, 'Contacto no encontrado', null, 'CONTACT_NOT_FOUND');
        }
        $assignmentIds = MermaAssignment::whereIn('status', MermaAssignment::IN_PROGRESS)
            ->whereHas('pickers', fn ($q) => $q->where('organization_contact_id', $c->id))
            ->pluck('id')->all();
        if ($assignmentIds) {
            return $this->fail(409, 'Esta persona está declarada para retirar una merma en curso. Dala de baja de ese retiro primero.',
                null, 'CONTACT_DECLARED_FOR_PICKUP', ['assignment_ids' => $assignmentIds]);
        }
        $c->delete();

        return $this->message('Contacto dado de baja');
    }

    private function rules(bool $creating): array
    {
        return [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'position' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'dni' => ['sometimes', 'nullable', 'string', 'max:20'],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }

    /** El DNI se guarda sólo con números */
    private function normalizeDni(?string $dni): ?string
    {
        $d = preg_replace('/\D/', '', (string) $dni);

        return $d !== '' ? $d : null;
    }
}
