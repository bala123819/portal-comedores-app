<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Interaction extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = ['attended_at' => 'datetime'];

    public const TYPES = ['suceso' => 'Suceso', 'solicitud' => 'Solicitud', 'consulta' => 'Consulta', 'reclamo' => 'Reclamo'];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
