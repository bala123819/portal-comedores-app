<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CollectionSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'program_id' => $this->program_id,
            'program' => $this->program ? (new ProgramResource($this->program))->resolve() : null,
            'session_date' => $this->session_date?->toDateString(),
            'organization_id' => $this->organization_id,
            'status' => $this->status,
            'total_kg' => $this->total_kg,
            'volunteers_count' => $this->volunteers_count,
            'hours_total' => $this->hours_total,
            'notes' => $this->notes,
        ];
    }
}
