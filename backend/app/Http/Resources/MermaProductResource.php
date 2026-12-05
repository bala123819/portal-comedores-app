<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MermaProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $p = $this->resource;

        return [
            'id' => $p->id,
            'name' => $p->name,
            'description' => $p->description,
            'category' => $p->category,
            'nutritional_group' => $p->nutritionalGroup?->code,
            'nutritional_group_id' => $p->nutritional_group_id,
            'quantity' => $p->quantity,
            'unit' => $p->unit,
            'weight_per_unit_kg' => $p->weight_per_unit_kg,
            'barcode' => $p->barcode,
            'expiry_date' => $p->expiry_date?->toDateString(),
            'condition' => $p->condition,
            'quantity_assigned' => $p->quantity_assigned,
        ];
    }
}
