<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Family extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = ['registration_date' => 'date:Y-m-d', 'is_direct' => 'boolean', 'deliveries_count' => 'integer'];

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function familyType()
    {
        return $this->belongsTo(FamilyType::class);
    }

    public function members()
    {
        return $this->hasMany(FamilyMember::class)->orderByDesc('is_head_of_household')->orderBy('created_at');
    }
}
