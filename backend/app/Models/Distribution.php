<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Distribution extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = [
        'request_date' => 'date:Y-m-d',
        'requested_distribution_date' => 'date:Y-m-d',
        'scheduled_distribution_date' => 'date:Y-m-d',
        'actual_distribution_date' => 'date:Y-m-d',
        'is_urgent' => 'boolean',
        'requested_by_organization' => 'boolean',
    ];

    /** Esperando respuesta del Banco: la organización todavía puede cancelarlos */
    public const WAITING = ['pendiente', 'en_revision'];

    /** Pedidos abiertos (cuentan contra el cupo como "en curso") */
    public const OPEN = ['pendiente', 'en_revision', 'aprobada', 'programada', 'en_preparacion', 'lista_para_retiro'];

    /** Estados desde los que hay remito */
    public const WITH_RECEIPT = ['lista_para_retiro', 'distribuida'];

    public const LABELS = [
        'pendiente' => 'Pendiente de revisión',
        'en_revision' => 'En revisión',
        'aprobada' => 'Aprobado',
        'programada' => 'Programado',
        'en_preparacion' => 'En preparación',
        'lista_para_retiro' => 'Listo para retirar',
        'distribuida' => 'Entregado',
        'rechazada' => 'Rechazado',
        'cancelada' => 'Cancelado',
    ];

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function items()
    {
        return $this->hasMany(DistributionItem::class);
    }

    public function totalKg(): float
    {
        return round($this->items->sum(fn (DistributionItem $i) => $i->kgRequested()), 2);
    }
}
