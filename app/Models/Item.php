<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Data utama aplikasi BookRent, yaitu buku.
 */
class Item extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'category_id', 'code', 'isbn', 'title', 'author', 'publisher', 'publish_year',
        'pages', 'description', 'cover_image', 'stock', 'available_stock', 'shelf_location', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'publish_year' => 'integer',
            'pages' => 'integer',
            'stock' => 'integer',
            'available_stock' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function transactionDetails(): HasMany
    {
        return $this->hasMany(TransactionDetail::class);
    }

    /** Buku sedang berada di tangan peminjam (belum dikembalikan). */
    public function isBorrowed(): bool
    {
        return $this->transactionDetails()
            ->whereHas('transaction', fn (Builder $q) => $q->whereIn('status', Transaction::ACTIVE_STATUSES))
            ->exists();
    }

    /** Pencarian judul, penulis, atau ISBN. */
    public function scopeSearch(Builder $query, ?string $keyword): Builder
    {
        if (! $keyword) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($keyword) {
            $q->where('title', 'like', "%{$keyword}%")
                ->orWhere('author', 'like', "%{$keyword}%")
                ->orWhere('isbn', 'like', "%{$keyword}%")
                ->orWhere('code', 'like', "%{$keyword}%");
        });
    }

    /** Kode buku otomatis, format BK-0001. */
    public static function generateCode(): string
    {
        $last = static::withTrashed()->where('code', 'like', 'BK-%')->max('code');
        $next = $last ? ((int) substr($last, 3)) + 1 : 1;

        return 'BK-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
