<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rincian buku pada sebuah transaksi peminjaman.
 */
class TransactionDetail extends Model
{
    protected $fillable = [
        'transaction_id', 'item_id', 'quantity', 'returned_at', 'return_condition',
        'late_days', 'late_fine', 'damage_fine', 'subtotal_fine',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'returned_at' => 'datetime',
            'late_days' => 'integer',
            'late_fine' => 'decimal:2',
            'damage_fine' => 'decimal:2',
            'subtotal_fine' => 'decimal:2',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /** Buku yang dipinjam (tetap terbaca walau buku sudah di-soft delete). */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }
}
