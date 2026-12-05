<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FamilyMemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $m = $this->resource;

        return [
            'id' => $m->id,
            'family_id' => $m->family_id,
            'first_name' => $m->first_name,
            'last_name' => $m->last_name,
            'full_name' => trim("{$m->first_name} {$m->last_name}"),
            'document_type' => $m->document_type,
            'document_number' => $m->document_number,
            'birth_date' => $m->birth_date?->toDateString(),
            'age' => $m->age(),
            'age_group' => $m->ageGroup(),
            'gender' => $m->gender,
            'relationship' => $m->relationship,
            'is_head_of_household' => $m->is_head_of_household,
            'is_pregnant' => $m->is_pregnant,
            'is_nursing_mother' => $m->is_nursing_mother,
            'is_diabetic' => $m->is_diabetic,
            'is_celiac' => $m->is_celiac,
            'is_lactose_intolerant' => $m->is_lactose_intolerant,
            'has_disability' => $m->has_disability,
            'has_special_conditions' => $m->hasSpecialConditions(),
            'nutritional_weight' => $m->nutritionalWeight(),
            'status' => $m->status,
            'notes' => $m->notes,
        ];
    }
}
