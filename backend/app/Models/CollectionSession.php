<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CollectionSession extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = ['session_date' => 'date:Y-m-d', 'total_kg' => 'float', 'volunteers_count' => 'integer', 'hours_total' => 'float'];

    public function program()
    {
        return $this->belongsTo(Program::class);
    }
}
