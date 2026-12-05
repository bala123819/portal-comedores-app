<?php

namespace App\Http\Resources;

use App\Models\Distribution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DistributionResource extends JsonResource
{
    /** El listado no trae los renglones; el detalle sí */
    public bool $withItems = true;

    public function toArray(Request $request): array
    {
        $d = $this->resource;
        $data = [
            'id' => $d->id,
            'number' => $d->number,
            'status' => $d->status,
            'status_label' => Distribution::LABELS[$d->status] ?? $d->status,
            'request_date' => $d->request_date?->toDateString(),
            'requested_distribution_date' => $d->requested_distribution_date?->toDateString(),
            'scheduled_distribution_date' => $d->scheduled_distribution_date?->toDateString(),
            'actual_distribution_date' => $d->actual_distribution_date?->toDateString(),
            'time_slot' => $d->time_slot,
            'pickup_type' => $d->pickup_type,
            'total_items' => $d->items->count(),
            'total_kg' => $d->totalKg(),
            'is_urgent' => $d->is_urgent,
            'urgency_reason' => $d->urgency_reason,
            'notes' => $d->notes,
            'rejection_reason' => $d->rejection_reason,
            'received_by_name' => $d->received_by_name,
            'receipt_number' => $d->receipt_number,
            'can_cancel' => in_array($d->status, Distribution::WAITING, true),
            'receipt_available' => in_array($d->status, Distribution::WITH_RECEIPT, true),
            'requested_by_organization' => $d->requested_by_organization,
            'created_at' => $d->created_at?->toJSON(),
            'updated_at' => $d->updated_at?->toJSON(),
        ];
        if ($this->withItems) {
            $data['items'] = $d->items->map(fn ($i) => [
                'id' => $i->id,
                'product' => ['id' => $i->product->id, 'name' => $i->product->name, 'brand' => $i->product->brand],
                'unit' => $i->product->unit,
                'weight_per_unit_kg' => $i->product->weight_per_unit_kg,
                'quantity_requested' => $i->quantity_requested,
                'quantity_approved' => $i->quantity_approved,
                'quantity_delivered' => $i->quantity_delivered,
                'kg_requested' => $i->kgRequested(),
            ])->values()->all();
        }

        return $data;
    }

    public static function summary($distribution): array
    {
        $r = new self($distribution);
        $r->withItems = false;

        return $r->resolve();
    }
}
