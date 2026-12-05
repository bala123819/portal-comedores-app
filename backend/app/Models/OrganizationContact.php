<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class OrganizationContact extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = ['is_primary' => 'boolean', 'authorizations' => 'array'];

    /** Autorizada por el Banco para retirar (tiene al menos una autorización vigente) */
    public function isPickupAuthorized(): bool
    {
        $today = now()->toDateString();
        foreach ($this->authorizations ?? [] as $a) {
            $from = $a['valid_from'] ?? null;
            $until = $a['valid_until'] ?? null;
            if ((! $from || $from <= $today) && (! $until || $until >= $today)) {
                return true;
            }
        }

        return false;
    }
}
