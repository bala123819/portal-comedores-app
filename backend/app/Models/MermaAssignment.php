<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class MermaAssignment extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = [
        'scheduled_pickup_date' => 'date:Y-m-d',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public const IN_PROGRESS = ['asignada', 'confirmada', 'en_camino'];

    public function merma()
    {
        return $this->belongsTo(Merma::class);
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function products()
    {
        return $this->hasMany(AssignmentProduct::class, 'assignment_id');
    }

    public function pickers()
    {
        return $this->hasMany(AssignmentPicker::class, 'assignment_id');
    }
}
