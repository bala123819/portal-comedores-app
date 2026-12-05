<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $a = $this->resource;

        return [
            'id' => $a->id,
            'merma_id' => $a->merma_id,
            'organization_id' => $a->organization_id,
            'status' => $a->status,
            'message' => $a->message,
            'can_pickup_immediately' => $a->can_pickup_immediately,
            'preferred_pickup_time' => $a->preferred_pickup_time,
            'requires_transport_help' => $a->requires_transport_help,
            'created_at' => $a->created_at?->toJSON(),
            'merma' => $a->merma ? (new MermaResource($a->merma))->resolve() : null,
        ];
    }
}
