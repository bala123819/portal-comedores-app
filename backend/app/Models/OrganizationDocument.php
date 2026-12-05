<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class OrganizationDocument extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = ['expires_at' => 'date:Y-m-d', 'is_verified' => 'boolean', 'file_size' => 'integer'];

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
