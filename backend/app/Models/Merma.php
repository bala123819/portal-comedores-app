<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Merma extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = [
        'is_urgent' => 'boolean',
        'publication_date' => 'datetime',
        'deadline' => 'datetime',
        'pickup_date' => 'date:Y-m-d',
        'requires_refrigerated_transport' => 'boolean',
        'requires_loading_help' => 'boolean',
        'returnable_containers' => 'boolean',
        'requires_gel_coolers' => 'boolean',
        'special_requirements' => 'array',
        'estimated_value' => 'float',
        'distance_km' => 'float',
    ];

    public function donor()
    {
        return $this->belongsTo(Donor::class);
    }

    public function donorBranch()
    {
        return $this->belongsTo(DonorBranch::class);
    }

    public function products()
    {
        return $this->hasMany(MermaProduct::class);
    }

    public function applications()
    {
        return $this->hasMany(MermaApplication::class);
    }

    public function totalKg(): float
    {
        return round($this->products->sum(fn (MermaProduct $p) => $p->kg()), 2);
    }
}
