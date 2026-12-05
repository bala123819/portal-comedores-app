<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MermaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $m = $this->resource;
        $b = $m->donorBranch;

        return [
            'id' => $m->id,
            'merma_number' => $m->merma_number,
            'title' => $m->title,
            'description' => $m->description,
            'status' => $m->status,
            'priority' => $m->priority,
            'is_urgent' => $m->is_urgent,
            'publication_date' => $m->publication_date?->toJSON(),
            'deadline' => $m->deadline?->toJSON(),
            'pickup_date' => $m->pickup_date?->toDateString(),
            'pickup_time_start' => $m->pickup_time_start ? substr($m->pickup_time_start, 0, 5) : null,
            'pickup_time_end' => $m->pickup_time_end ? substr($m->pickup_time_end, 0, 5) : null,
            'requires_refrigerated_transport' => $m->requires_refrigerated_transport,
            'requires_loading_help' => $m->requires_loading_help,
            'returnable_containers' => $m->returnable_containers,
            'requires_gel_coolers' => $m->requires_gel_coolers,
            'special_requirements' => $m->special_requirements ?? [],
            'contact_name' => $m->contact_name,
            'contact_phone' => $m->contact_phone,
            'contact_email' => $m->contact_email,
            'total_products' => $m->products->count(),
            'total_kg' => $m->totalKg(),
            'estimated_value' => $m->estimated_value,
            'applications_count' => $m->applications_count ?? $m->applications()->count(),
            'created_at' => $m->created_at?->toJSON(),
            'donor_id' => $m->donor_id,
            'donor_branch_id' => $m->donor_branch_id,
            'donor' => $m->donor ? ['id' => $m->donor->id, 'name' => $m->donor->name] : null,
            'donor_branch' => $b ? [
                'id' => $b->id, 'name' => $b->name, 'address' => $b->address, 'city' => $b->city,
                'province' => $b->province, 'phone' => $b->phone, 'latitude' => $b->latitude, 'longitude' => $b->longitude,
            ] : null,
            'distance_km' => $m->distance_km,
            'products' => MermaProductResource::collection($m->products)->resolve(),
        ];
    }
}
