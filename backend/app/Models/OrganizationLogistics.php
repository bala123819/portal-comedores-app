<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class OrganizationLogistics extends Model
{
    use HasUuids;

    protected $table = 'organization_logistics';

    protected $guarded = [];

    protected $casts = ['cold_capacity_m3' => 'float', 'own_transport_capable' => 'boolean'];
}
