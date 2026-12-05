<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DocumentRequirement extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = ['is_required' => 'boolean', 'has_expiration' => 'boolean', 'sort_order' => 'integer'];
}
