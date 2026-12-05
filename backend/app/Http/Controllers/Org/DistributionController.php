<?php

namespace App\Http\Controllers\Org;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogProductResource;
use App\Http\Resources\DistributionResource;
use App\Models\Distribution;
use App\Models\Organization;
use App\Models\Product;
use App\Support\SimplePdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Pedidos de mercadería al Banco: catálogo, cupo mensual, pedidos y remito. */
class DistributionController extends Controller
{
    private const MAX_WAITING = 3;

    private const MAX_ITEMS = 30;

    /** GET /org/catalog?search&food_category_id */
    public function catalog(Request $request): JsonResponse
    {
        $q = Product::with(['category', 'nutritionalGroup'])
            ->where('tenant_id', $this->org($request)->tenant_id)
            ->where('is_orderable', true)->orderBy('name');
        if ($t = trim((string) $request->query('search'))) {
            $q->where('name', 'like', "%{$t}%");
        }
        if ($c = $request->query('food_category_id')) {
            $q->where('food_category_id', $c);
        }

        return $this->paginated($q->get(), $request, fn ($p) => (new CatalogProductResource($p))->resolve());
    }

    /** GET /org/quota — cupo del mes: entregado, en curso y restante. */
    public function quota(Request $request): JsonResponse
    {
        return $this->ok($this->quotaFor($this->org($request)));
    }

    /** GET /org/distributions?status (`abiertos` = todos los que siguen en curso) */
    public function index(Request $request): JsonResponse
    {
        $q = $this->org($request)->distributions()->with('items.product')->latest();
        $s = $request->query('status');
        if ($s === 'abiertos') {
            $q->whereIn('status', Distribution::OPEN);
        } elseif ($s) {
            $q->where('status', $s);
        }

        return $this->paginated($q->get(), $request, fn ($d) => DistributionResource::summary($d), 20);
    }

    /** GET /org/distributions/{id} */
    public function show(Request $request, string $distribution): JsonResponse
    {
        $d = $this->org($request)->distributions()->with('items.product')->find($distribution);

        return $d ? $this->ok(new DistributionResource($d)) : $this->fail(404, 'Pedido no encontrado');
    }

    /**
     * POST /org/distributions — pedido nuevo. Stock bajo o cupo superado no frenan el pedido:
     * vuelven como `warnings` (el Banco ajusta al aprobar). Más de 3 esperando respuesta → 422.
     */
    public function store(Request $request): JsonResponse
    {
        $org = $this->org($request);
        $data = $request->validate([
            'requested_distribution_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'time_slot' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_urgent' => ['nullable', 'boolean'],
            'urgency_reason' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.product_id' => ['required', 'uuid', 'distinct', 'exists:products,id'],
            'items.*.quantity_requested' => ['required', 'numeric', 'gt:0'],
        ], [
            'requested_distribution_date.required' => 'La fecha de retiro es obligatoria.',
            'requested_distribution_date.after_or_equal' => 'La fecha de retiro no puede ser anterior a hoy.',
            'items.required' => 'Agregá al menos un producto.',
            'items.min' => 'Agregá al menos un producto.',
            'items.max' => 'Un pedido puede tener hasta '.self::MAX_ITEMS.' productos.',
            'items.*.product_id.exists' => 'El producto no existe o no está disponible.',
            'items.*.product_id.distinct' => 'El producto está repetido en el pedido.',
            'items.*.quantity_requested.gt' => 'La cantidad tiene que ser mayor a cero.',
        ]);

        if ($org->distributions()->whereIn('status', Distribution::WAITING)->count() >= self::MAX_WAITING) {
            return $this->fail(422, 'Ya tenés '.self::MAX_WAITING.' pedidos esperando respuesta del banco. Esperá a que los revisen o cancelá alguno.',
                null, 'TOO_MANY_OPEN_REQUESTS');
        }

        $products = Product::whereIn('id', collect($data['items'])->pluck('product_id'))->get()->keyBy('id');
        $warnings = [];
        foreach ($data['items'] as $i => $it) {
            $p = $products[$it['product_id']];
            if ($it['quantity_requested'] > $p->stock_quantity) {
                $warnings[] = [
                    'code' => 'STOCK_INSUFFICIENT',
                    'field' => "items.$i.quantity_requested",
                    'message' => "Puede que no haya todo lo que pediste de \"{$p->name}\": el banco lo ajusta al aprobar.",
                ];
            }
        }

        $d = DB::transaction(function () use ($org, $data) {
            $d = $org->distributions()->create([
                'number' => $this->nextNumber(),
                'status' => 'pendiente',
                'request_date' => now()->toDateString(),
                'requested_distribution_date' => $data['requested_distribution_date'],
                'time_slot' => $data['time_slot'] ?? null,
                'is_urgent' => (bool) ($data['is_urgent'] ?? false),
                'urgency_reason' => $data['urgency_reason'] ?? null,
                'notes' => $data['notes'] ?? null,
                'requested_by_organization' => true,
            ]);
            foreach ($data['items'] as $it) {
                $d->items()->create(['product_id' => $it['product_id'], 'quantity_requested' => $it['quantity_requested']]);
            }

            return $d->load('items.product');
        });

        $quota = $this->quotaFor($org);
        if ($quota['remaining_kg'] < 0) {
            $warnings[] = [
                'code' => 'QUOTA_EXCEEDED',
                'field' => null,
                'message' => "Con este pedido se pasan del cupo del mes ({$quota['monthly_quota_kg']} kg) por "
                    .number_format(-$quota['remaining_kg'], 2, ',', '.').' kg.',
            ];
        }

        return $this->ok(new DistributionResource($d), 201, 'Pedido enviado al banco', ['warnings' => $warnings, 'quota' => $quota]);
    }

    /** POST /org/distributions/{id}/cancel — `reason` obligatorio; sólo mientras el Banco no lo aprobó. */
    public function cancel(Request $request, string $distribution): JsonResponse
    {
        $d = $this->org($request)->distributions()->with('items.product')->find($distribution);
        if (! $d) {
            return $this->fail(404, 'Pedido no encontrado');
        }
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']], ['reason.required' => 'El motivo es obligatorio.']);
        if (! in_array($d->status, Distribution::WAITING, true)) {
            $label = mb_strtolower(Distribution::LABELS[$d->status] ?? $d->status);

            return $this->fail(409, "El pedido ya está {$label}: pedile al banco que lo cancele.", null, 'DISTRIBUTION_NOT_CANCELLABLE');
        }
        $d->update(['status' => 'cancelada', 'rejection_reason' => 'Cancelado por la organización: '.trim($data['reason'])]);

        return $this->ok(new DistributionResource($d), 200, 'Pedido cancelado');
    }

    /** GET /org/distributions/{id}/receipt — remito en PDF, desde que está listo para retirar. */
    public function receipt(Request $request, string $distribution): Response
    {
        $org = $this->org($request);
        $d = $org->distributions()->with('items.product')->find($distribution);
        if (! $d) {
            return $this->fail(404, 'Pedido no encontrado');
        }
        if (! in_array($d->status, Distribution::WITH_RECEIPT, true)) {
            return $this->fail(422, 'El remito está disponible desde que el pedido está listo para retirar.');
        }

        $lines = [
            'Banco de Alimentos - Remito '.($d->receipt_number ?? 'REC-'.$d->number),
            "Pedido: {$d->number}",
            "Organizacion: {$org->name}",
            'Fecha de retiro: '.($d->scheduled_distribution_date ?? $d->requested_distribution_date)?->format('d/m/Y'),
            '',
            'Producto                                   Cantidad      Kg',
        ];
        foreach ($d->items as $i) {
            $q = $i->finalQuantity();
            $lines[] = sprintf('%-42s %8s %7.2f', mb_substr($i->product->name, 0, 42), rtrim(rtrim(number_format($q, 2, '.', ''), '0'), '.').' '.$i->product->unit, $q * ($i->product->weight_per_unit_kg ?? 0));
        }
        $lines[] = '';
        $lines[] = sprintf('Total: %.2f kg', $d->totalKg());
        $lines[] = 'Recibio: ______________________   DNI: ____________';

        return response(SimplePdf::fromLines($lines), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"remito-{$d->number}.pdf\"",
        ]);
    }

    /** Cupo del mes: lo entregado este mes y lo que está en curso descuentan del cupo. */
    public function quotaFor(Organization $org): array
    {
        $month = now()->format('Y-m');
        $ds = $org->distributions()->with('items.product')->get();
        $delivered = $ds->filter(fn ($d) => $d->status === 'distribuida' && $d->actual_distribution_date?->format('Y-m') === $month)
            ->sum(fn ($d) => $d->items->sum(fn ($i) => $i->finalQuantity() * ($i->product->weight_per_unit_kg ?? 0)));
        $inProgress = $ds->whereIn('status', Distribution::OPEN)->sum(fn ($d) => $d->totalKg());
        $quota = (float) $org->monthly_quota_kg;

        return [
            'month' => $month,
            'monthly_quota_kg' => $quota,
            'delivered_kg' => round($delivered, 2),
            'requested_in_progress_kg' => round($inProgress, 2),
            'remaining_kg' => round($quota - $delivered - $inProgress, 2),
            'enforced' => false,
        ];
    }

    private function nextNumber(): string
    {
        $year = now()->year;
        $last = Distribution::where('number', 'like', "DIST-$year-%")->orderByDesc('number')->value('number');
        $n = $last ? (int) substr($last, -5) + 1 : 1;

        return sprintf('DIST-%d-%05d', $year, $n);
    }
}
