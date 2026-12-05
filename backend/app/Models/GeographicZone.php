<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class GeographicZone extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean', 'max_radius_km' => 'integer'];
}
