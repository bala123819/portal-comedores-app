<?php

namespace App\Http\Controllers\Org;

use App\Http\Controllers\Controller;
use App\Http\Resources\InteractionResource;
use App\Models\Interaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Comunicación con el Banco: sucesos, solicitudes, consultas y reclamos. */
class InteractionController extends Controller
{
    /** GET /org/interactions?type&status */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'type' => ['nullable', 'in:'.implode(',', array_keys(Interaction::TYPES))],
            'status' => ['nullable', 'in:pendiente,atendida'],
        ]);
        $q = $this->org($request)->interactions()->with('creator')->latest();
        if ($t = $request->query('type')) {
            $q->where('interaction_type', $t);
        }
        if ($s = $request->query('status')) {
            $q->where('status', $s);
        }

        return $this->paginated($q->get(), $request, fn ($i) => (new InteractionResource($i))->resolve(), 20);
    }

    /** GET /org/interactions/summary — totales por tipo y por mes. */
    public function summary(Request $request): JsonResponse
    {
        $all = $this->org($request)->interactions()->get();

        return $this->ok([
            'total' => $all->count(),
            'pendientes' => $all->where('status', 'pendiente')->count(),
            'by_type' => collect(array_keys(Interaction::TYPES))->mapWithKeys(fn ($t) => [$t => [
                'total' => $all->where('interaction_type', $t)->count(),
                'pendientes' => $all->where('interaction_type', $t)->where('status', 'pendiente')->count(),
            ]]),
            'by_month' => $all->groupBy(fn ($i) => $i->created_at->format('Y-m'))->sortKeys()
                ->map(fn ($g, $month) => ['month' => $month, 'total' => $g->count()])->values(),
        ]);
    }

    /** GET /org/interactions/{id} */
    public function show(Request $request, string $interaction): JsonResponse
    {
        $i = $this->org($request)->interactions()->with('creator')->find($interaction);

        return $i ? $this->ok(new InteractionResource($i)) : $this->fail(404, 'Interacción no encontrada');
    }

    /** POST /org/interactions */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'interaction_type' => ['required', 'in:'.implode(',', array_keys(Interaction::TYPES))],
            'title' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'interaction_type.*' => 'El tipo debe ser suceso, solicitud, consulta o reclamo.',
            'title.required' => 'El título es obligatorio.',
            'title.max' => 'El título no puede tener más de 255 caracteres.',
            'notes.max' => 'El detalle no puede tener más de 5000 caracteres.',
        ]);

        $i = $this->org($request)->interactions()->create([
            'created_by' => $request->user()->id,
            'interaction_type' => $data['interaction_type'],
            'title' => trim($data['title']),
            'notes' => ($data['notes'] ?? '') !== '' ? $data['notes'] : null,
            'status' => 'pendiente',
        ]);

        return $this->ok(new InteractionResource($i->load('creator')), 201, 'Interacción enviada al banco');
    }
}
