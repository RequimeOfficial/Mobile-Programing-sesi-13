<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Representasi JSON untuk model Transaction (peminjaman).
 */
class LoanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => $this->status,
            'request_date' => $this->request_date?->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'pickup_deadline' => $this->pickup_deadline?->toIso8601String(),
            'borrow_date' => $this->borrow_date?->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'return_date' => $this->return_date?->toDateString(),
            'total_items' => $this->total_items,
            'total_fine' => (float) $this->total_fine,
            'fine_status' => $this->fine_status,
            'notes' => $this->notes,
            'admin_note' => $this->admin_note,
            'member' => new UserResource($this->whenLoaded('user')),
            'approved_by' => $this->whenLoaded('approver', fn () => $this->approver ? ['id' => $this->approver->id, 'name' => $this->approver->name] : null),
            'details' => $this->whenLoaded('details', fn () => $this->details->map(fn ($d) => [
                'id' => $d->id,
                'quantity' => $d->quantity,
                'returned_at' => $d->returned_at?->toIso8601String(),
                'return_condition' => $d->return_condition,
                'late_days' => $d->late_days,
                'late_fine' => (float) $d->late_fine,
                'damage_fine' => (float) $d->damage_fine,
                'subtotal_fine' => (float) $d->subtotal_fine,
                'book' => $d->relationLoaded('item') && $d->item ? [
                    'id' => $d->item->id,
                    'code' => $d->item->code,
                    'title' => $d->item->title,
                    'author' => $d->item->author,
                    'cover_url' => $d->item->cover_image ? \Illuminate\Support\Facades\Storage::disk('public')->url($d->item->cover_image) : null,
                ] : null,
            ])),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
