<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Organization extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = [
        'preferred_pickup_days' => 'array',
        'address' => 'array',
        'social_data' => 'array',
        'has_refrigeration' => 'boolean',
        'has_own_vehicle' => 'boolean',
        'monthly_quota_kg' => 'float',
        'total_beneficiaries' => 'integer',
        'services_per_day' => 'integer',
        'compliance_score' => 'integer',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function geographicZone()
    {
        return $this->belongsTo(GeographicZone::class);
    }

    public function logistics()
    {
        return $this->hasOne(OrganizationLogistics::class);
    }

    public function documents()
    {
        return $this->hasMany(OrganizationDocument::class);
    }

    public function contacts()
    {
        return $this->hasMany(OrganizationContact::class);
    }

    public function families()
    {
        return $this->hasMany(Family::class);
    }

    public function applications()
    {
        return $this->hasMany(MermaApplication::class);
    }

    public function assignments()
    {
        return $this->hasMany(MermaAssignment::class);
    }

    public function distributions()
    {
        return $this->hasMany(Distribution::class);
    }

    public function interactions()
    {
        return $this->hasMany(Interaction::class);
    }
}
