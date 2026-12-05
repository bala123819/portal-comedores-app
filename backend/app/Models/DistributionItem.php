<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DistributionItem extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = ['quantity_requested' => 'float', 'quantity_approved' => 'float', 'quantity_delivered' => 'float'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function kgRequested(): float
    {
        return round($this->quantity_requested * ($this->product->weight_per_unit_kg ?? 0), 2);
    }

    /** Lo que efectivamente se entregó (o lo aprobado / pedido si todavía no hay dato) */
    public function finalQuantity(): float
    {
        return $this->quantity_delivered ?? $this->quantity_approved ?? $this->quantity_requested;
    }
}
