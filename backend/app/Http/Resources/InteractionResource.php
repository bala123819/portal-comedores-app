<?php

namespace App\Http\Resources;

use App\Models\Interaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InteractionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $i = $this->resource;

        return [
            'id' => $i->id,
            'interaction_type' => $i->interaction_type,
            'type_label' => Interaction::TYPES[$i->interaction_type] ?? $i->interaction_type,
            'title' => $i->title,
            'notes' => $i->notes,
            'status' => $i->status,
            'attended_at' => $i->attended_at?->toJSON(),
            'created_by' => $i->creator ? ['id' => $i->creator->id, 'name' => $i->creator->full_name] : null,
            'created_at' => $i->created_at?->toJSON(),
        ];
    }
}
