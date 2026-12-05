<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DonorBranch extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = ['latitude' => 'float', 'longitude' => 'float'];
}
