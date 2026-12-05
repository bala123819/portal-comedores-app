<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Producto del catálogo tal como lo ve la organización (`GET /org/catalog`). */
class CatalogProductResource extends JsonResource
{
    public const AVAILABILITY_LABELS = ['disponible' => 'Disponible', 'poco_stock' => 'Poco stock', 'sin_stock' => 'Sin stock'];

    public function toArray(Request $request): array
    {
        $p = $this->resource;
        $availability = $p->availability();

        return [
            'product_id' => $p->id,
            'name' => $p->name,
            'brand' => $p->brand,
            'unit' => $p->unit,
            'weight_per_unit_kg' => $p->weight_per_unit_kg,
            'availability' => $availability,
            'availability_label' => self::AVAILABILITY_LABELS[$availability],
            'image_url' => $p->image_url,
            'category' => $p->category ? ['id' => $p->category->id, 'name' => $p->category->name] : null,
            'nutritional_group' => $p->nutritionalGroup ? ['code' => $p->nutritionalGroup->code, 'name' => $p->nutritionalGroup->name] : null,
        ];
    }
}
