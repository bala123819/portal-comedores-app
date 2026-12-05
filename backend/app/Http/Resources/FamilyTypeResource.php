<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FamilyTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return collect([
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'color' => $this->color,
        ])->reject(fn ($v, $k) => $k === 'description' && $v === null)->all();
    }
}
