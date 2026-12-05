<?php

namespace App\Http\Controllers\Org;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApplicationResource;
use App\Http\Resources\AssignmentResource;
use App\Http\Resources\MermaResource;
use App\Http\Resources\PickerResource;
use App\Models\AppNotification;
use App\Models\AssignmentPicker;
use App\Models\Merma;
use App\Models\MermaAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Rescate de mermas: disponibles, postulaciones, asignaciones y quién retira. */
class MermaController extends Controller
{
    private const MERMA_RELATIONS = ['donor', 'donorBranch', 'products.nutritionalGroup'];

    // ─── Mermas disponibles ─────────────────────────────────────────────────

    /** GET /org/mermas/available?urgent&priority&max_distance */
    public function available(Request $request): JsonResponse
    {
        $request->validate([
            'priority' => ['nullable', 'in:baja,normal,alta,critica'],
            'max_distance' => ['nullable', 'numeric', 'min:0'],
        ]);
        $org = $this->org($request);

        $query = Merma::with(self::MERMA_RELATIONS)->withCount('applications')
            ->where('tenant_id', $org->tenant_id)->where('status', 'activa')
            ->orderByDesc('is_urgent')->orderBy('deadline');
        if ($request->query('urgent') === 'true') {
            $query->where('is_urgent', true);
        }
        if ($p = $request->query('priority')) {
            $query->where('priority', $p);
        }
        if ($d = $request->query('max_distance')) {
            $query->where('distance_km', '<=', (float) $d);
        }

        return $this->paginated($query->get(), $request, fn ($m) => (new MermaResource($m))->resolve());
    }

    /** GET /org/mermas/{id} */
    public function show(Request $request, string $merma): JsonResponse
    {
        $m = Merma::with(self::MERMA_RELATIONS)->withCount('applications')
            ->where('tenant_id', $this->org($request)->tenant_id)->find($merma);

        return $m ? $this->ok(new MermaResource($m)) : $this->fail(404, 'Merma no encontrada');
    }

    // ─── Postulaciones ──────────────────────────────────────────────────────

    /** GET /org/applications?status */
    public function applications(Request $request): JsonResponse
    {
        $q = $this->org($request)->applications()->with(['merma' => fn ($r) => $r->with(self::MERMA_RELATIONS)])->latest();
        if ($s = $request->query('status')) {
            $q->where('status', $s);
        }

        return $this->paginated($q->get(), $request, fn ($a) => (new ApplicationResource($a))->resolve());
    }

    /** GET /org/applications/{id} */
    public function application(Request $request, string $application): JsonResponse
    {
        $a = $this->org($request)->applications()->with(['merma' => fn ($r) => $r->with(self::MERMA_RELATIONS)])->find($application);

        return $a ? $this->ok(new ApplicationResource($a)) : $this->fail(404, 'Postulación no encontrada');
    }

    /** POST /org/applications — postularse a una merma activa (una sola pendiente por merma). */
    public function apply(Request $request): JsonResponse
    {
        $data = $request->validate([
            'merma_id' => ['required', 'uuid', 'exists:mermas,id'],
            'message' => ['nullable', 'string', 'max:1000'],
            'can_pickup_immediately' => ['nullable', 'boolean'],
            'preferred_pickup_time' => ['nullable', 'string', 'max:100'],
            'requires_transport_help' => ['nullable', 'boolean'],
        ], ['merma_id.exists' => 'La merma no existe.']);

        $org = $this->org($request);
        $merma = Merma::find($data['merma_id']);
        if ($merma->status !== 'activa') {
            return $this->fail(422, 'Esta merma ya no está disponible');
        }
        if ($org->applications()->where('merma_id', $merma->id)->where('status', 'pendiente')->exists()) {
            return $this->fail(422, 'Ya te postulaste a esta merma');
        }

        $app = $org->applications()->create([
            'merma_id' => $merma->id,
            'status' => 'pendiente',
            'message' => $data['message'] ?? null,
            'can_pickup_immediately' => (bool) ($data['can_pickup_immediately'] ?? false),
            'preferred_pickup_time' => $data['preferred_pickup_time'] ?? null,
            'requires_transport_help' => (bool) ($data['requires_transport_help'] ?? false),
        ]);

        AppNotification::create([
            'user_id' => $request->user()->id,
            'type' => 'postulacion_recibida',
            'title' => 'Recibimos tu pedido',
            'body' => "{$merma->title}: el Banco lo va a revisar.",
            'data' => ['application_id' => $app->id],
            'action_url' => '/notifications',
        ]);

        return $this->ok(new ApplicationResource($app->load(['merma' => fn ($r) => $r->with(self::MERMA_RELATIONS)])), 201);
    }

    /** DELETE /org/applications/{id} — cancelar (sólo si sigue pendiente). */
    public function cancelApplication(Request $request, string $application): JsonResponse
    {
        $a = $this->org($request)->applications()->find($application);
        if (! $a) {
            return $this->fail(404, 'Postulación no encontrada');
        }
        if ($a->status !== 'pendiente') {
            return $this->fail(422, 'Solo se pueden cancelar postulaciones pendientes');
        }
        $a->update(['status' => 'cancelada']);

        return $this->ok(new ApplicationResource($a->load('merma')));
    }

    // ─── Asignaciones (retiros) ─────────────────────────────────────────────

    /** GET /org/assignments?status (`pending` = asignada, confirmada o en camino; o lista separada por comas) */
    public function assignments(Request $request): JsonResponse
    {
        $q = $this->assignmentQuery($request)->latest();
        $s = $request->query('status');
        if ($s === 'pending') {
            $q->whereIn('status', MermaAssignment::IN_PROGRESS);
        } elseif ($s) {
            $q->whereIn('status', explode(',', $s));
        }

        return $this->paginated($q->get(), $request, fn ($a) => (new AssignmentResource($a))->resolve());
    }

    /** GET /org/assignments/{id} */
    public function assignment(Request $request, string $assignment): JsonResponse
    {
        $a = $this->assignmentQuery($request)->find($assignment);

        return $a ? $this->ok(new AssignmentResource($a)) : $this->fail(404, 'Asignación no encontrada');
    }

    /** POST /org/assignments/{id}/confirm */
    public function confirm(Request $request, string $assignment): JsonResponse
    {
        return $this->transition($request, $assignment, ['asignada'], 'confirmada');
    }

    /** POST /org/assignments/{id}/start-transit */
    public function startTransit(Request $request, string $assignment): JsonResponse
    {
        return $this->transition($request, $assignment, ['confirmada'], 'en_camino');
    }

    /** POST /org/assignments/{id}/complete — registra quién retiró y lo recibido. */
    public function complete(Request $request, string $assignment): JsonResponse
    {
        $data = $request->validate([
            'picked_up_by_name' => ['required', 'string', 'max:255'],
            'picked_up_by_dni' => ['required', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'products' => ['nullable', 'array'],
            'products.*.id' => ['required_with:products', 'uuid'],
            'products.*.quantity_received' => ['required_with:products', 'numeric', 'min:0'],
        ], [
            'picked_up_by_name.required' => 'Indicá quién retiró.',
            'picked_up_by_dni.required' => 'Indicá el DNI de quien retiró.',
        ]);

        $received = collect($data['products'] ?? [])->keyBy('id');

        return $this->transition($request, $assignment, MermaAssignment::IN_PROGRESS, 'completada', [
            'picked_up_by_name' => $data['picked_up_by_name'],
            'picked_up_by_dni' => $data['picked_up_by_dni'],
            'completion_notes' => $data['notes'] ?? null,
            'completed_at' => now(),
        ], function (MermaAssignment $a) use ($received) {
            foreach ($a->products as $p) {
                $p->update(['quantity_received' => $received->get($p->id)['quantity_received'] ?? $p->quantity_assigned]);
            }
            $a->merma->update(['status' => 'completada']);
        });
    }

    /** POST /org/assignments/{id}/cancel */
    public function cancel(Request $request, string $assignment): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        return $this->transition($request, $assignment, MermaAssignment::IN_PROGRESS, 'cancelada', [
            'cancellation_reason' => $data['reason'] ?? null,
            'cancelled_at' => now(),
        ], fn (MermaAssignment $a) => $a->merma->update(['status' => 'activa']));
    }

    // ─── Quién retira (`/assignments/{id}/pickers`) ─────────────────────────

    /** GET /assignments/{id}/eligible-contacts — contactos con DNI pueden retirar. */
    public function eligibleContacts(Request $request, string $assignment): JsonResponse
    {
        if (! $this->assignmentQuery($request)->whereKey($assignment)->exists()) {
            return $this->fail(404, 'Asignación no encontrada');
        }

        return $this->ok($this->org($request)->contacts()->orderBy('name')->get()->map(fn ($c) => [
            'organization_contact_id' => $c->id,
            'name' => $c->name,
            'dni' => $c->dni,
            'eligible' => (bool) $c->dni,
            'reason' => $c->dni ? null : 'No tiene DNI cargado',
        ]));
    }

    /** GET /assignments/{id}/pickers */
    public function pickers(Request $request, string $assignment): JsonResponse
    {
        $a = $this->assignmentQuery($request)->find($assignment);
        if (! $a) {
            return $this->fail(404, 'Asignación no encontrada');
        }

        return $this->ok(PickerResource::collection($a->pickers()->with('contact')->get()));
    }

    /** POST /assignments/{id}/pickers — un contacto del padrón o alguien nuevo (nombre + DNI). */
    public function declarePicker(Request $request, string $assignment): JsonResponse
    {
        $a = $this->assignmentQuery($request)->find($assignment);
        if (! $a) {
            return $this->fail(404, 'Asignación no encontrada');
        }
        $data = $request->validate([
            'organization_contact_id' => ['nullable', 'uuid'],
            'name' => ['nullable', 'string', 'max:255'],
            'dni' => ['nullable', 'string', 'max:20'],
        ]);

        $contact = isset($data['organization_contact_id'])
            ? $this->org($request)->contacts()->find($data['organization_contact_id'])
            : null;
        if (! $contact && ! (! empty($data['name']) && ! empty($data['dni']))) {
            return $this->fail(422, 'Elegí un contacto o completá nombre y DNI', ['name' => ['Completá nombre y DNI.']]);
        }

        $picker = $a->pickers()->create([
            'organization_contact_id' => $contact?->id,
            'name' => $contact?->name ?? $data['name'],
            'dni' => $contact?->dni ?? $data['dni'],
            'declared_via' => 'web',
        ]);

        return $this->ok(new PickerResource($picker->load('contact')), 201);
    }

    /** DELETE /pickers/{id} */
    public function removePicker(Request $request, string $picker): JsonResponse
    {
        $p = AssignmentPicker::whereKey($picker)
            ->whereHas('assignment', fn ($q) => $q->where('organization_id', $this->org($request)->id))->first();
        if (! $p) {
            return $this->fail(404, 'Persona no encontrada');
        }
        $p->delete();

        return $this->ok(null, 200, 'Persona quitada del retiro');
    }

    private function assignmentQuery(Request $request)
    {
        return $this->org($request)->assignments()->with([
            'products.mermaProduct.nutritionalGroup',
            'merma' => fn ($r) => $r->with(self::MERMA_RELATIONS),
        ]);
    }

    /** Las asignaciones cambian de estado sólo por acción y en el orden permitido. */
    private function transition(Request $request, string $id, array $from, string $to, array $extra = [], ?callable $after = null): JsonResponse
    {
        $a = $this->assignmentQuery($request)->find($id);
        if (! $a) {
            return $this->fail(404, 'Asignación no encontrada');
        }
        if (! in_array($a->status, $from, true)) {
            return $this->fail(422, "No se puede pasar de \"{$a->status}\" a \"{$to}\"");
        }
        $a->update(['status' => $to] + $extra);
        if ($after) {
            $after($a);
        }

        return $this->ok(new AssignmentResource($a->fresh(['products.mermaProduct', 'merma.donor', 'merma.donorBranch', 'merma.products'])));
    }
}
