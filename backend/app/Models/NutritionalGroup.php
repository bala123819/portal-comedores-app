<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class NutritionalGroup extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = ['daily_recommended_grams' => 'integer', 'display_order' => 'integer', 'quota_share' => 'float'];
}
