<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssignmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $a = $this->resource;

        return [
            'id' => $a->id,
            'merma_id' => $a->merma_id,
            'application_id' => $a->application_id,
            'organization_id' => $a->organization_id,
            'status' => $a->status,
            'scheduled_pickup_date' => $a->scheduled_pickup_date?->toDateString(),
            'scheduled_pickup_time_start' => $a->scheduled_pickup_time_start ? substr($a->scheduled_pickup_time_start, 0, 5) : null,
            'scheduled_pickup_time_end' => $a->scheduled_pickup_time_end ? substr($a->scheduled_pickup_time_end, 0, 5) : null,
            'products' => $a->products->map(fn ($p) => [
                'id' => $p->id,
                'merma_product_id' => $p->merma_product_id,
                'quantity_assigned' => $p->quantity_assigned,
                'quantity_received' => $p->quantity_received,
                'name' => $p->mermaProduct?->name,
                'unit' => $p->mermaProduct?->unit,
                'merma_product' => $p->mermaProduct ? (new MermaProductResource($p->mermaProduct))->resolve() : null,
            ])->values()->all(),
            'picked_up_by_name' => $a->picked_up_by_name,
            'picked_up_by_dni' => $a->picked_up_by_dni,
            'completion_notes' => $a->completion_notes,
            'cancellation_reason' => $a->cancellation_reason,
            'completed_at' => $a->completed_at?->toJSON(),
            'cancelled_at' => $a->cancelled_at?->toJSON(),
            'created_at' => $a->created_at?->toJSON(),
            'merma' => $a->merma ? (new MermaResource($a->merma))->resolve() : null,
        ];
    }
}
