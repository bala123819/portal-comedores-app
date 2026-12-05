<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class MermaProduct extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = [
        'quantity' => 'float',
        'weight_per_unit_kg' => 'float',
        'quantity_assigned' => 'float',
        'expiry_date' => 'date:Y-m-d',
    ];

    public function merma()
    {
        return $this->belongsTo(Merma::class);
    }

    public function nutritionalGroup()
    {
        return $this->belongsTo(NutritionalGroup::class);
    }

    public function kg(?float $quantity = null): float
    {
        $q = $quantity ?? $this->quantity;

        return $this->unit === 'kg' ? $q : $q * ($this->weight_per_unit_kg ?? 1);
    }
}
