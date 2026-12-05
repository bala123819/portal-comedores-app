<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrainingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'scheduled_at' => $this->scheduled_at?->toJSON(),
            'duration_minutes' => $this->duration_minutes,
            'location' => $this->location,
            'facilitator_name' => $this->facilitator_name,
            'status' => $this->status,
            'notes' => $this->notes,
        ];
    }
}
