<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Representasi JSON untuk model Item (buku).
 */
class BookResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'isbn' => $this->isbn,
            'title' => $this->title,
            'author' => $this->author,
            'publisher' => $this->publisher,
            'publish_year' => $this->publish_year,
            'pages' => $this->pages,
            'description' => $this->description,
            'cover_url' => $this->cover_image ? Storage::disk('public')->url($this->cover_image) : null,
            'stock' => $this->stock,
            'available_stock' => $this->available_stock,
            'is_available' => $this->is_active && $this->available_stock > 0,
            'shelf_location' => $this->shelf_location,
            'is_active' => $this->is_active,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
