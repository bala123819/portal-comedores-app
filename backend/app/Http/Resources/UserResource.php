<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Usuario autenticado (`GET /auth/me`). */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $u = $this->resource;

        return [
            'id' => $u->id,
            'email' => $u->email,
            'first_name' => $u->first_name,
            'last_name' => $u->last_name,
            'full_name' => $u->full_name,
            'phone' => $u->phone,
            'avatar_url' => $u->avatar_url,
            'tenant_id' => $u->tenant_id,
            'tenant' => $u->tenant ? ['id' => $u->tenant->id, 'name' => $u->tenant->name, 'timezone' => $u->tenant->timezone] : null,
            'roles' => $u->roles ?? [],
            'permissions' => $u->permissions ?? [],
            'is_verified' => (bool) $u->is_verified,
            'is_active' => (bool) $u->is_active,
            'last_login_at' => $u->last_login_at?->toJSON(),
            'preferences' => $u->preferences ?? [],
        ];
    }

    /** Versión reducida que devuelve el login */
    public static function forLogin($user): array
    {
        return collect((new self($user))->resolve())
            ->except(['phone', 'tenant', 'is_active', 'last_login_at', 'preferences'])
            ->all();
    }
}
