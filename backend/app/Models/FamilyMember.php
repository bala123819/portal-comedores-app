<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class FamilyMember extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = [
        'birth_date' => 'date:Y-m-d',
        'is_head_of_household' => 'boolean',
        'is_pregnant' => 'boolean',
        'is_nursing_mother' => 'boolean',
        'is_diabetic' => 'boolean',
        'is_celiac' => 'boolean',
        'is_lactose_intolerant' => 'boolean',
        'has_disability' => 'boolean',
    ];

    public function family()
    {
        return $this->belongsTo(Family::class);
    }

    public function age(): ?int
    {
        return $this->birth_date?->age;
    }

    public function ageGroup(): ?string
    {
        $age = $this->age();
        if ($age === null) {
            return null;
        }

        return match (true) {
            $age <= 2 => 'infants_0_2',
            $age <= 12 => 'children_3_12',
            $age <= 17 => 'teens_13_17',
            $age <= 64 => 'adults_18_64',
            default => 'seniors_65_plus',
        };
    }

    public function hasSpecialConditions(): bool
    {
        return $this->is_pregnant || $this->is_nursing_mother || $this->is_diabetic
            || $this->is_celiac || $this->is_lactose_intolerant || $this->has_disability;
    }

    /** Peso nutricional por edad y condición (equivalente adulto) */
    public function nutritionalWeight(): float
    {
        $base = match ($this->ageGroup()) {
            'infants_0_2' => 0.5,
            'children_3_12' => 0.8,
            'teens_13_17', 'adults_18_64', null => 1.0,
            default => 0.9,
        };
        if ($this->is_pregnant || $this->is_nursing_mother) {
            $base += 0.3;
        }

        return round($base, 2);
    }
}
