<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ContactResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $c = $this->resource;

        return [
            'id' => $c->id,
            'name' => $c->name,
            'position' => $c->position,
            'phone' => $c->phone,
            'email' => $c->email,
            'dni' => $c->dni,
            'is_primary' => $c->is_primary,
            'pickup_authorized' => $c->isPickupAuthorized(),
            'authorizations' => $c->authorizations ?? [],
        ];
    }
}
