<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title,
            'message' => $this->message,
            'is_read' => $this->is_read,
            'read_at' => $this->read_at?->toIso8601String(),
            'transaction_id' => $this->transaction_id,
            'transaction_code' => $this->whenLoaded('transaction', fn () => $this->transaction?->code),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
