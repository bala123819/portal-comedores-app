<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FamilyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $f = $this->resource;
        $members = $f->members;
        $head = $members->firstWhere('is_head_of_household', true);

        return [
            'id' => $f->id,
            'organization_id' => $f->organization_id,
            'is_direct' => $f->is_direct,
            'source' => $f->source,
            'code' => $f->code,
            'name' => $f->name,
            'registration_date' => $f->registration_date?->toDateString(),
            'phone' => $f->phone,
            'email' => $f->email,
            'status' => $f->status,
            'notes' => $f->notes,
            'special_needs_notes' => $f->special_needs_notes,
            'housing_situation' => $f->housing_situation,
            'employment_level' => $f->employment_level,
            'education_level' => $f->education_level,
            'total_members' => $members->count(),
            'family_type' => $f->familyType ? (new FamilyTypeResource($f->familyType))->resolve() : null,
            'head_of_household' => $head ? [
                'id' => $head->id,
                'full_name' => trim("{$head->first_name} {$head->last_name}"),
                'document_number' => $head->document_number,
            ] : null,
            'members' => FamilyMemberResource::collection($members)->resolve(),
        ];
    }
}
