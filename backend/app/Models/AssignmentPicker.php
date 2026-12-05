<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AssignmentPicker extends Model
{
    use HasUuids;

    protected $guarded = [];

    public function assignment()
    {
        return $this->belongsTo(MermaAssignment::class, 'assignment_id');
    }

    public function contact()
    {
        return $this->belongsTo(OrganizationContact::class, 'organization_contact_id');
    }
}
