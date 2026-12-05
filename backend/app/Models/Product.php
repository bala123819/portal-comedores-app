<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = [
        'weight_per_unit_kg' => 'float',
        'stock_quantity' => 'float',
        'low_stock_threshold' => 'float',
        'is_orderable' => 'boolean',
        'nutriments' => 'array',
    ];

    public function category()
    {
        return $this->belongsTo(FoodCategory::class, 'food_category_id');
    }

    public function nutritionalGroup()
    {
        return $this->belongsTo(NutritionalGroup::class);
    }

    /** Grupo propio o, si no tiene, el de su categoría */
    public function effectiveGroup(): ?NutritionalGroup
    {
        return $this->nutritionalGroup ?? $this->category?->nutritionalGroup;
    }

    public function availability(): string
    {
        if ($this->stock_quantity <= 0) {
            return 'sin_stock';
        }

        return $this->stock_quantity <= $this->low_stock_threshold ? 'poco_stock' : 'disponible';
    }
}
