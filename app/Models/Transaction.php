<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Transaksi peminjaman buku.
 */
class Transaction extends Model
{
    use HasFactory;

    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const CANCELLED = 'cancelled';
    public const BORROWED = 'borrowed';
    public const OVERDUE = 'overdue';
    public const RETURNED = 'returned';

    /** Status yang masih menahan kuota/stok anggota. */
    public const ACTIVE_STATUSES = [self::PENDING, self::APPROVED, self::BORROWED, self::OVERDUE];

    /** Status akhir (masuk riwayat). */
    public const FINISHED_STATUSES = [self::RETURNED, self::REJECTED, self::CANCELLED];

    public const MAX_BOOKS = 3;
    public const LOAN_DAYS = 7;
    public const PICKUP_DAYS = 2;
    public const FINE_PER_DAY = 1000;

    protected $fillable = [
        'code', 'user_id', 'approved_by', 'status', 'request_date', 'approved_at', 'pickup_deadline',
        'borrow_date', 'due_date', 'return_date', 'total_items', 'total_fine', 'fine_status', 'notes', 'admin_note',
    ];

    protected function casts(): array
    {
        return [
            'request_date' => 'datetime',
            'approved_at' => 'datetime',
            'pickup_deadline' => 'datetime',
            'borrow_date' => 'date',
            'due_date' => 'date',
            'return_date' => 'date',
            'total_items' => 'integer',
            'total_fine' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function details(): HasMany
    {
        return $this->hasMany(TransactionDetail::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    /** Kode transaksi otomatis, format BR-YYYYMMDD-0001. */
    public static function generateCode(): string
    {
        $prefix = 'BR-'.now()->format('Ymd').'-';
        $last = static::where('code', 'like', $prefix.'%')->max('code');
        $next = $last ? ((int) substr($last, -4)) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
