<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $d = $this->resource;

        return [
            'id' => $d->id,
            'document_type' => $d->document_type,
            'document_name' => $d->document_name,
            'mime_type' => $d->mime_type,
            'file_size' => $d->file_size,
            'expires_at' => $d->expires_at?->toDateString(),
            'is_expired' => $d->isExpired(),
            'is_verified' => $d->is_verified,
            'created_at' => $d->created_at?->toJSON(),
            'download_path' => "/api/org/documents/{$d->id}/download",
        ];
    }
}
