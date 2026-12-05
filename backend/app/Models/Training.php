<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Training extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = ['scheduled_at' => 'datetime', 'duration_minutes' => 'integer'];
}
