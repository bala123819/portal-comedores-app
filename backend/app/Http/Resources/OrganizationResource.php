<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrganizationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $o = $this->resource;
        $a = $o->address;

        return [
            'id' => $o->id,
            'name' => $o->name,
            'legal_name' => $o->legal_name,
            'tax_id' => $o->tax_id,
            'organization_type' => $o->organization_type,
            'email' => $o->email,
            'phone' => $o->phone,
            'description' => $o->description,
            'total_beneficiaries' => $o->total_beneficiaries,
            'services_per_day' => $o->services_per_day,
            'monthly_quota_kg' => $o->monthly_quota_kg,
            'status' => $o->status,
            'pickup_preference' => $o->pickup_preference,
            'preferred_pickup_days' => $o->preferred_pickup_days ?? [],
            'preferred_pickup_time_start' => $o->preferred_pickup_time_start,
            'preferred_pickup_time_end' => $o->preferred_pickup_time_end,
            'has_refrigeration' => $o->has_refrigeration,
            'has_own_vehicle' => $o->has_own_vehicle,
            'vehicle_capacity_kg' => $o->vehicle_capacity_kg,
            'compliance_score' => $o->compliance_score,
            'geographic_zone' => $o->geographicZone ? [
                'id' => $o->geographicZone->id,
                'code' => $o->geographicZone->code,
                'name' => $o->geographicZone->name,
                'max_radius_km' => $o->geographicZone->max_radius_km,
                'is_active' => $o->geographicZone->is_active,
            ] : null,
            'address' => $a ? self::address($a) : null,
        ];
    }

    public static function address(array $a): array
    {
        $street = trim(($a['street'] ?? '').' '.($a['street_number'] ?? ''));
        $full = collect([$street, $a['neighborhood'] ?? null, $a['city'] ?? null, $a['state'] ?? null])->filter()->implode(', ');
        if (! empty($a['postal_code'])) {
            $full .= " ({$a['postal_code']})";
        }

        return [
            'street' => $a['street'] ?? null,
            'street_number' => $a['street_number'] ?? null,
            'neighborhood' => $a['neighborhood'] ?? null,
            'city' => $a['city'] ?? null,
            'state' => $a['state'] ?? null,
            'postal_code' => $a['postal_code'] ?? null,
            'full_address' => $full,
            'latitude' => isset($a['latitude']) ? number_format((float) $a['latitude'], 8, '.', '') : null,
            'longitude' => isset($a['longitude']) ? number_format((float) $a['longitude'], 8, '.', '') : null,
        ];
    }
}
