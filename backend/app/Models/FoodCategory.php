<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class FoodCategory extends Model
{
    use HasUuids;

    protected $guarded = [];

    public function nutritionalGroup()
    {
        return $this->belongsTo(NutritionalGroup::class);
    }
}
