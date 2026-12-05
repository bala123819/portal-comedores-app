<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AppNotification extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = ['data' => 'array', 'read_at' => 'datetime'];
}
