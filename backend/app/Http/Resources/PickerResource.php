<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PickerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $p = $this->resource;

        return [
            'id' => $p->id,
            'organization_contact_id' => $p->organization_contact_id,
            'name' => $p->name,
            'dni' => $p->dni,
            'declared_via' => $p->declared_via,
            'is_unlisted' => $p->organization_contact_id === null,
            'contact' => $p->contact ? (new ContactResource($p->contact))->resolve() : null,
        ];
    }
}
