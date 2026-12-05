<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $n = $this->resource;

        return [
            'id' => $n->id,
            'type' => $n->type,
            'title' => $n->title,
            'body' => $n->body,
            'data' => $n->data ?? (object) [],
            'action_url' => $n->action_url,
            'icon' => $n->icon,
            'is_read' => $n->read_at !== null,
            'read_at' => $n->read_at?->toJSON(),
            'created_at' => $n->created_at?->toJSON(),
        ];
    }
}
