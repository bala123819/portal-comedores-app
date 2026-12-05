<?php

namespace App\Http\Controllers\Org;

use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentResource;
use App\Http\Resources\OrganizationResource;
use App\Models\Distribution;
use App\Models\DocumentRequirement;
use App\Models\GeographicZone;
use App\Models\Merma;
use App\Models\MermaAssignment;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Perfil de la organización: datos, dirección, logística, ficha social y documentación. */
class ProfileController extends Controller
{
    /** Lo único que la organización puede cambiar de su perfil; el resto lo carga el Banco. */
    public const EDITABLE_FIELDS = [
        'email', 'phone', 'description', 'pickup_preference', 'preferred_pickup_days',
        'preferred_pickup_time_start', 'preferred_pickup_time_end', 'has_refrigeration', 'vehicle_capacity_kg',
    ];

    private const DAYS = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado'];

    /** GET /org/profile → `{ organization, user }` */
    public function show(Request $request): JsonResponse
    {
        return $this->ok($this->profilePayload($request));
    }

    /** PUT /org/profile — un campo no editable da 422 `FIELD_NOT_EDITABLE`. */
    public function update(Request $request): JsonResponse
    {
        $org = $this->org($request);
        $locked = array_values(array_diff(array_keys($request->all()), self::EDITABLE_FIELDS));
        if ($locked) {
            return $this->fail(422, 'Estos datos no se pueden cambiar desde la app: '.implode(', ', $locked).'. Pedíselo al banco.',
                null, 'FIELD_NOT_EDITABLE', ['fields' => $locked, 'editable_fields' => self::EDITABLE_FIELDS]);
        }

        $daysMessage = 'Los días van en minúscula y sin tilde: '.implode(', ', self::DAYS).'.';
        $data = $request->validate([
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'pickup_preference' => ['sometimes', 'in:pickup,delivery'],
            'preferred_pickup_days' => ['sometimes', 'nullable', 'array'],
            'preferred_pickup_days.*' => ['in:'.implode(',', self::DAYS)],
            'preferred_pickup_time_start' => ['sometimes', 'nullable', 'date_format:H:i'],
            'preferred_pickup_time_end' => ['sometimes', 'nullable', 'date_format:H:i'],
            'has_refrigeration' => ['sometimes', 'boolean'],
            'vehicle_capacity_kg' => ['sometimes', 'nullable', 'numeric', 'min:0'],
        ], [
            'email.email' => 'El email no es válido.',
            'pickup_preference.in' => 'La preferencia tiene que ser pickup (retiran ustedes) o delivery (se la llevan).',
            'preferred_pickup_days.*.in' => $daysMessage,
        ]);

        $start = $data['preferred_pickup_time_start'] ?? substr((string) $org->preferred_pickup_time_start, 0, 5);
        $end = $data['preferred_pickup_time_end'] ?? substr((string) $org->preferred_pickup_time_end, 0, 5);
        if ($start && $end && $end <= $start) {
            return $this->invalid('preferred_pickup_time_end', 'El horario de fin tiene que ser posterior al de inicio.');
        }

        foreach (['preferred_pickup_time_start', 'preferred_pickup_time_end'] as $k) {
            if (array_key_exists($k, $data) && $data[$k]) {
                $data[$k] .= ':00';
            }
        }
        $org->fill(array_map(fn ($v) => $v === '' ? null : $v, $data))->save();

        return $this->ok($this->profilePayload($request));
    }

    /** GET /org/stats — resumen para el inicio. */
    public function stats(Request $request): JsonResponse
    {
        $org = $this->org($request);
        $apps = $org->applications()->get();
        $asg = $org->assignments()->get();
        $delivered = $org->distributions()->with('items.product')->where('status', 'distribuida')->get();

        return $this->ok([
            'postulaciones' => [
                'total' => $apps->count(),
                'pendientes' => $apps->where('status', 'pendiente')->count(),
                'aprobadas' => $apps->where('status', 'aprobada')->count(),
                'rechazadas' => $apps->where('status', 'rechazada')->count(),
            ],
            'asignaciones' => [
                'total' => $asg->count(),
                'pendientes' => $asg->whereIn('status', MermaAssignment::IN_PROGRESS)->count(),
                'completadas' => $asg->where('status', 'completada')->count(),
                'canceladas' => $asg->where('status', 'cancelada')->count(),
                'este_mes' => $asg->filter(fn ($a) => $a->created_at?->isCurrentMonth())->count(),
            ],
            'impacto' => [
                'total_kg_recibidos' => round($delivered->sum(fn (Distribution $d) => $d->totalKg()), 2),
                'total_distribuciones' => $delivered->count(),
            ],
            'disponibilidad' => [
                'mermas_disponibles' => Merma::where('tenant_id', $org->tenant_id)->where('status', 'activa')->count(),
            ],
        ]);
    }

    /** PUT /org/address — guarda la dirección y busca la zona geográfica. */
    public function updateAddress(Request $request): JsonResponse
    {
        $data = $request->validate([
            'street' => ['required', 'string', 'max:255'],
            'street_number' => ['nullable', 'string', 'max:20'],
            'neighborhood' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'state' => ['required', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $org = $this->org($request);
        $org->address = $data;
        // Zona: la primera zona activa del tenant cuyo nombre coincide con la ciudad
        $zone = GeographicZone::where('tenant_id', $org->tenant_id)->where('is_active', true)
            ->where('name', 'like', '%'.$data['city'].'%')->first();
        $org->geographic_zone_id = $zone?->id ?? $org->geographic_zone_id;
        $org->save();

        return $this->ok([
            'address' => OrganizationResource::address($data),
            'geographic_zone' => $zone ? ['id' => $zone->id, 'code' => $zone->code, 'name' => $zone->name] : null,
            'zone_assigned' => (bool) $zone,
        ], 200, $zone ? "Dirección actualizada. Zona asignada: {$zone->name}." : 'Dirección actualizada. No se encontró una zona geográfica compatible.');
    }

    /** GET /org/social-data — ficha social relevada por el Banco (sólo lectura). */
    public function socialData(Request $request): JsonResponse
    {
        $org = $this->org($request);
        $social = $org->social_data ?? [];

        return $this->ok([
            'organization_id' => $org->id,
            'fields' => $social['fields'] ?? (object) [],
            'fiscal_address' => $social['fiscal_address'] ?? null,
            'services' => $social['services'] ?? [],
            'meal_schedule' => $social['meal_schedule'] ?? [],
            'funding_sources' => $social['funding_sources'] ?? [],
            'kitchen_equipment' => $social['kitchen_equipment'] ?? [],
        ]);
    }

    /** GET /org/logistics */
    public function logistics(Request $request): JsonResponse
    {
        $org = $this->org($request);

        return $this->ok($org->logistics()->firstOrCreate([]));
    }

    /** PUT /org/logistics */
    public function updateLogistics(Request $request): JsonResponse
    {
        $data = $request->validate([
            'cold_capacity_m3' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'cold_capacity_type' => ['sometimes', 'nullable', 'in:camara_frigorifica,freezer,heladera,ninguna'],
            'own_transport_capable' => ['sometimes', 'boolean'],
            'transport_vehicle_type' => ['sometimes', 'nullable', 'in:camion,camioneta,moto,otro'],
            'transport_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'operational_contact_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'operational_contact_phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'operational_contact_email' => ['sometimes', 'nullable', 'email', 'max:255'],
        ]);

        $logistics = $this->org($request)->logistics()->firstOrCreate([]);
        $logistics->fill($data)->save();

        return $this->ok($logistics->fresh(), 200, 'Capacidad logística actualizada');
    }

    /** GET /org/documents */
    public function documents(Request $request): JsonResponse
    {
        return $this->ok(DocumentResource::collection($this->org($request)->documents()->latest()->get()));
    }

    /** GET /org/documents/{id}/download — el archivo, o 404 `DOCUMENT_NOT_FOUND`. */
    public function downloadDocument(Request $request, string $document): Response
    {
        $doc = $this->org($request)->documents()->whereKey($document)->first();
        if (! $doc || ! $doc->file_path || ! Storage::disk('local')->exists($doc->file_path)) {
            return $this->fail(404, 'Documento no encontrado', null, 'DOCUMENT_NOT_FOUND');
        }

        return Storage::disk('local')->download($doc->file_path, $doc->document_name.'.pdf', ['Content-Type' => $doc->mime_type]);
    }

    /** GET /org/requirements — requisitos de documentación y el estado de cada uno. */
    public function requirements(Request $request): JsonResponse
    {
        $org = $this->org($request);
        $docs = $org->documents()->latest()->get()->groupBy('document_type');

        $items = DocumentRequirement::where('tenant_id', $org->tenant_id)
            ->where(fn ($q) => $q->where('scope', 'global')->orWhere('organization_type', $org->organization_type))
            ->orderBy('sort_order')->get()
            ->map(function (DocumentRequirement $r) use ($docs) {
                $doc = $docs->get($r->document_type)?->first();
                $status = match (true) {
                    ! $doc => 'missing',
                    $doc->isExpired() => 'expired',
                    $doc->is_verified => 'verified',
                    default => 'pending',
                };

                return [
                    'id' => $r->id,
                    'document_type' => $r->document_type,
                    'label' => $r->label,
                    'is_required' => $r->is_required,
                    'has_expiration' => $r->has_expiration,
                    'sort_order' => $r->sort_order,
                    'scope' => $r->scope,
                    'status' => $status,
                    'document' => $doc ? (new DocumentResource($doc))->resolve() : null,
                ];
            });

        return $this->ok($items);
    }

    private function profilePayload(Request $request): array
    {
        $user = $request->user();
        /** @var Organization $org */
        $org = $this->org($request)->fresh('geographicZone');

        return [
            'organization' => (new OrganizationResource($org))->resolve(),
            'user' => ['id' => $user->id, 'full_name' => $user->full_name, 'email' => $user->email],
        ];
    }
}
