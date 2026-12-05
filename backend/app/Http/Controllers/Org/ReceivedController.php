<?php

namespace App\Http\Controllers\Org;

use App\Http\Controllers\Controller;
use App\Models\NutritionalGroup;
use App\Models\Organization;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Lo que recibió la organización (pedidos entregados + mermas retiradas) y el panel
 * nutricional del mes contra el cupo.
 */
class ReceivedController extends Controller
{
    /** GET /org/received?from&to&kind — `data = { summary, items }`; la paginación va en `meta`. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'kind' => ['nullable', 'in:distribution,merma'],
        ], [
            'from.date_format' => 'La fecha "desde" no es válida.',
            'to.date_format' => 'La fecha "hasta" no es válida.',
            'kind.in' => 'El tipo elegido no es válido.',
        ]);
        $from = $data['from'] ?? now()->subDays(90)->toDateString();
        $to = $data['to'] ?? now()->toDateString();
        if ($to < $from) {
            return $this->invalid('to', 'La fecha "hasta" no puede ser anterior a la fecha "desde".');
        }
        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 366) {
            return $this->invalid('from', 'El período puede ser de hasta un año.');
        }

        $entries = $this->entries($this->org($request))
            ->filter(fn ($e) => $e['date'] >= $from && $e['date'] <= $to && (empty($data['kind']) || $e['kind'] === $data['kind']))
            ->values();

        $kg = fn ($e) => round(collect($e['lines'])->sum('kg'), 2);
        $group = fn (Collection $es) => ['count' => $es->count(), 'kg' => round($es->sum($kg), 2)];

        $summary = [
            'period' => ['from' => $from, 'to' => $to],
            'total_count' => $entries->count(),
            'total_kg' => round($entries->sum($kg), 2),
            'by_kind' => $entries->groupBy('kind')->map($group),
            'by_month' => $entries->groupBy(fn ($e) => substr($e['date'], 0, 7))->sortKeys()
                ->map(fn ($es, $month) => ['month' => $month] + $group($es))->values(),
            'last_received_date' => $entries->first()['date'] ?? null,
        ];

        [, , $slice, $meta] = $this->slice($entries, $request, 20);
        $items = $slice->map(fn ($e) => [
            'key' => "{$e['kind']}:{$e['id']}",
            'kind' => $e['kind'],
            'id' => $e['id'],
            'date' => $e['date'],
            'number' => $e['number'],
            'kg' => $kg($e),
            'items_count' => count($e['lines']),
            'items_preview' => collect($e['lines'])->take(3)->map(fn ($l) => collect($l)->only(['name', 'quantity', 'unit', 'kg']))->values(),
            'more_items' => max(0, count($e['lines']) - 3),
            'origin' => $e['kind'] === 'merma'
                ? ['tag' => 'merma', 'label' => 'Rescate de merma']
                : ['tag' => 'inventario', 'label' => 'Pedido al banco'],
            'receipt_number' => $e['receipt_number'],
            'detail_path' => $e['kind'] === 'merma' ? "/api/org/assignments/{$e['id']}" : "/api/org/distributions/{$e['id']}",
        ])->values();

        return response()->json(['success' => true, 'data' => ['summary' => $summary, 'items' => $items], 'meta' => $meta]);
    }

    /** GET /org/nutrition?month=AAAA-MM — lo recibido por grupo nutricional contra la necesidad del cupo. */
    public function nutrition(Request $request): JsonResponse
    {
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']], ['month.date_format' => 'El mes tiene que tener el formato AAAA-MM.']);
        $month = Carbon::createFromFormat('Y-m-d', ($data['month'] ?? now()->format('Y-m')).'-01');
        $from = $month->copy()->startOfMonth()->toDateString();
        $to = $month->copy()->endOfMonth()->toDateString();

        $org = $this->org($request);
        $entries = $this->entries($org)->filter(fn ($e) => $e['date'] >= $from && $e['date'] <= $to);
        $lines = $entries->flatMap(fn ($e) => $e['lines']);
        $quota = (float) $org->monthly_quota_kg;
        $sum = fn (Collection $ls) => round($ls->sum('kg'), 2);
        $pct = fn (float $part, float $whole) => $whole > 0 ? round($part / $whole * 100, 1) : null;

        $groups = NutritionalGroup::orderBy('display_order')->get()->map(function (NutritionalGroup $g) use ($lines, $quota, $sum, $pct) {
            $received = $sum($lines->where('group', $g->code));
            $need = round($quota * $g->quota_share, 2);

            return [
                'code' => $g->code, 'name' => $g->name, 'color' => $g->color,
                'received_kg' => $received, 'quota_kg' => $need, 'coverage_pct' => $pct($received, $need),
            ];
        });
        $total = $sum($lines);

        return $this->ok([
            'period' => ['from' => $from, 'to' => $to, 'months' => 1],
            'beneficiaries' => [
                'total_beneficiaries' => $org->total_beneficiaries,
                'services_per_day' => $org->services_per_day,
                'organization_type' => $org->organization_type,
            ],
            'groups' => $groups,
            'unclassified_kg' => $sum($lines->whereNull('group')),
            'bulk_kg' => 0,
            'totals' => ['received_kg' => $total, 'quota_kg' => $quota, 'coverage_pct' => $pct($total, $quota)],
            'sources' => [
                'distributions_kg' => $sum($entries->where('kind', 'distribution')->flatMap(fn ($e) => $e['lines'])),
                'mermas_kg' => $sum($entries->where('kind', 'merma')->flatMap(fn ($e) => $e['lines'])),
            ],
            'needs_available' => true,
        ]);
    }

    /**
     * Todo lo recibido, del más nuevo al más viejo. Cada entrada trae sus renglones con kg y
     * grupo nutricional.
     *
     * @return Collection<int, array{kind:string,id:string,date:string,number:string,receipt_number:?string,lines:array}>
     */
    private function entries(Organization $org): Collection
    {
        $fromOrders = $org->distributions()->with('items.product.category.nutritionalGroup', 'items.product.nutritionalGroup')
            ->where('status', 'distribuida')->whereNotNull('actual_distribution_date')->get()
            ->map(fn ($d) => [
                'kind' => 'distribution',
                'id' => $d->id,
                'date' => $d->actual_distribution_date->toDateString(),
                'number' => $d->number,
                'receipt_number' => $d->receipt_number,
                'lines' => $d->items->map(fn ($i) => [
                    'name' => $i->product->name,
                    'quantity' => $i->finalQuantity(),
                    'unit' => $i->product->unit,
                    'kg' => round($i->finalQuantity() * ($i->product->weight_per_unit_kg ?? 1), 2),
                    'group' => $i->product->effectiveGroup()?->code,
                ])->all(),
            ]);

        $fromMermas = $org->assignments()->with('products.mermaProduct.nutritionalGroup')
            ->where('status', 'completada')->whereNotNull('completed_at')->get()
            ->map(fn ($a) => [
                'kind' => 'merma',
                'id' => $a->id,
                'date' => $a->completed_at->toDateString(),
                'number' => 'MRM-'.$a->completed_at->format('Ymd').'-'.strtoupper(substr($a->id, 0, 4)),
                'receipt_number' => null,
                'lines' => $a->products->map(function ($p) {
                    $q = $p->quantity_received ?? $p->quantity_assigned;

                    return [
                        'name' => $p->mermaProduct->name,
                        'quantity' => $q,
                        'unit' => $p->mermaProduct->unit,
                        'kg' => round($p->mermaProduct->kg($q), 2),
                        'group' => $p->mermaProduct->nutritionalGroup?->code,
                    ];
                })->all(),
            ]);

        return $fromOrders->concat($fromMermas)->sortByDesc('date')->values();
    }
}
