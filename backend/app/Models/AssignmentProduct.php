<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AssignmentProduct extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = ['quantity_assigned' => 'float', 'quantity_received' => 'float'];

    public function mermaProduct()
    {
        return $this->belongsTo(MermaProduct::class);
    }
}
