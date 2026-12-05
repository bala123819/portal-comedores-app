<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class MermaApplication extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = ['can_pickup_immediately' => 'boolean', 'requires_transport_help' => 'boolean'];

    public function merma()
    {
        return $this->belongsTo(Merma::class);
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }
}
