<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\Item;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Seluruh aturan bisnis peminjaman buku BookRent:
 * pengajuan, persetujuan/penolakan, pengambilan, pengembalian, denda, dan pengecekan harian.
 */
class LoanService
{
    public function __construct(private readonly NotificationService $notifier)
    {
    }

    public static function rupiah(float|int|string $value): string
    {
        return 'Rp'.number_format((float) $value, 0, ',', '.');
    }

    /** Anggota mengajukan peminjaman 1–3 buku. */
    public function submit(User $user, array $itemIds, ?string $notes = null): Transaction
    {
        $itemIds = array_values(array_unique(array_map('intval', $itemIds)));

        $hasProblem = $user->transactions()
            ->where(fn ($q) => $q->where('status', Transaction::OVERDUE)->orWhere('fine_status', 'unpaid'))
            ->exists();
        if ($hasProblem) {
            throw new BusinessException('Anda masih memiliki pinjaman terlambat atau denda yang belum dibayar.');
        }

        $activeBooks = (int) TransactionDetail::whereHas('transaction', fn ($q) => $q
            ->where('user_id', $user->id)->whereIn('status', Transaction::ACTIVE_STATUSES))
            ->sum('quantity');
        if ($activeBooks + count($itemIds) > Transaction::MAX_BOOKS) {
            throw new BusinessException("Kuota peminjaman maksimal ".Transaction::MAX_BOOKS." buku. Saat ini Anda memiliki {$activeBooks} buku aktif.");
        }

        $items = Item::whereIn('id', $itemIds)->where('is_active', true)->get();
        if ($items->count() !== count($itemIds)) {
            throw new BusinessException('Ada buku yang tidak ditemukan atau sedang tidak tersedia di katalog.');
        }
        foreach ($items as $item) {
            if ($item->available_stock < 1) {
                throw new BusinessException("Stok buku \"{$item->title}\" sedang habis.");
            }
        }

        $alreadyBorrowed = TransactionDetail::whereIn('item_id', $itemIds)
            ->whereHas('transaction', fn ($q) => $q->where('user_id', $user->id)->whereIn('status', Transaction::ACTIVE_STATUSES))
            ->with('item')->first();
        if ($alreadyBorrowed) {
            throw new BusinessException("Buku \"{$alreadyBorrowed->item->title}\" sudah ada di pinjaman aktif Anda.");
        }

        $loan = DB::transaction(function () use ($user, $items, $notes) {
            $loan = Transaction::create([
                'code' => Transaction::generateCode(),
                'user_id' => $user->id,
                'status' => Transaction::PENDING,
                'request_date' => now(),
                'total_items' => $items->count(),
                'notes' => $notes,
            ]);
            $loan->details()->createMany($items->map(fn (Item $item) => ['item_id' => $item->id, 'quantity' => 1])->all());

            return $loan;
        });

        $this->notifier->toAdmins('loan_request', 'Pengajuan peminjaman baru',
            "{$user->name} mengajukan peminjaman {$loan->total_items} buku ({$loan->code}).", $loan);
        $this->notifier->send($user, 'general', 'Pengajuan terkirim',
            "Pengajuan {$loan->code} berhasil dikirim dan menunggu persetujuan admin.", $loan);

        return $loan->load('details.item', 'user');
    }

    /** Admin menyetujui pengajuan: stok tersedia dikurangi, batas ambil 2 hari. */
    public function approve(Transaction $loan, User $admin, ?string $note = null): Transaction
    {
        $this->ensureStatus($loan, [Transaction::PENDING], 'Hanya pengajuan berstatus pending yang dapat disetujui.');

        DB::transaction(function () use ($loan, $admin, $note) {
            foreach ($loan->details as $detail) {
                $item = Item::lockForUpdate()->find($detail->item_id);
                if (! $item || $item->available_stock < $detail->quantity) {
                    throw new BusinessException('Stok buku "'.($item->title ?? 'tidak dikenal').'" tidak mencukupi untuk disetujui.');
                }
                $item->decrement('available_stock', $detail->quantity);
            }
            $loan->update([
                'status' => Transaction::APPROVED,
                'approved_by' => $admin->id,
                'approved_at' => now(),
                'pickup_deadline' => now()->addDays(Transaction::PICKUP_DAYS),
                'admin_note' => $note,
            ]);
        });

        $this->notifier->send($loan->user_id, 'loan_approved', 'Peminjaman disetujui',
            "Pengajuan {$loan->code} disetujui. Silakan ambil buku di perpustakaan paling lambat ".$loan->pickup_deadline->translatedFormat('d M Y H:i').'.', $loan);

        return $loan->fresh(['details.item', 'user', 'approver']);
    }

    public function reject(Transaction $loan, User $admin, string $reason): Transaction
    {
        $this->ensureStatus($loan, [Transaction::PENDING], 'Hanya pengajuan berstatus pending yang dapat ditolak.');

        $loan->update([
            'status' => Transaction::REJECTED,
            'approved_by' => $admin->id,
            'approved_at' => now(),
            'admin_note' => $reason,
        ]);

        $this->notifier->send($loan->user_id, 'loan_rejected', 'Peminjaman ditolak',
            "Pengajuan {$loan->code} ditolak. Alasan: {$reason}", $loan);

        return $loan->fresh(['details.item', 'user', 'approver']);
    }

    /** Anggota membatalkan pengajuan miliknya selama masih pending. */
    public function cancel(Transaction $loan, User $user): Transaction
    {
        if ($loan->user_id !== $user->id) {
            throw new BusinessException('Anda tidak memiliki akses ke transaksi ini.', 403);
        }
        $this->ensureStatus($loan, [Transaction::PENDING], 'Pengajuan hanya dapat dibatalkan selama status masih pending.');

        $loan->update(['status' => Transaction::CANCELLED, 'admin_note' => 'Dibatalkan oleh anggota.']);
        $this->notifier->send($user, 'general', 'Pengajuan dibatalkan', "Pengajuan {$loan->code} telah Anda batalkan.", $loan);

        return $loan->fresh(['details.item', 'user']);
    }

    /** Admin mengonfirmasi buku sudah diambil: status borrowed, jatuh tempo +7 hari. */
    public function pickup(Transaction $loan): Transaction
    {
        $this->ensureStatus($loan, [Transaction::APPROVED], 'Konfirmasi pengambilan hanya untuk transaksi berstatus approved.');

        $loan->update([
            'status' => Transaction::BORROWED,
            'borrow_date' => today(),
            'due_date' => today()->addDays(Transaction::LOAN_DAYS),
        ]);

        $this->notifier->send($loan->user_id, 'general', 'Buku sudah diambil',
            "Peminjaman {$loan->code} aktif. Jatuh tempo pengembalian ".$loan->due_date->translatedFormat('d M Y').'.', $loan);

        return $loan->fresh(['details.item', 'user', 'approver']);
    }

    /**
     * Admin mencatat pengembalian beserta kondisi tiap buku.
     * $conditions: [ ['item_id' => 1, 'condition' => 'baik|rusak|hilang', 'damage_fine' => 0], ... ]
     */
    public function returnBooks(Transaction $loan, array $conditions = []): Transaction
    {
        $this->ensureStatus($loan, [Transaction::BORROWED, Transaction::OVERDUE], 'Pengembalian hanya untuk transaksi yang sedang dipinjam atau terlambat.');

        $byItem = collect($conditions)->keyBy('item_id');
        $lateDays = max(0, (int) $loan->due_date->diffInDays(today(), false));

        DB::transaction(function () use ($loan, $byItem, $lateDays) {
            $total = 0;
            foreach ($loan->details as $detail) {
                $input = $byItem->get($detail->item_id, []);
                $condition = $input['condition'] ?? 'baik';
                $damage = $condition === 'baik' ? 0 : (float) ($input['damage_fine'] ?? 0);
                $late = $lateDays * Transaction::FINE_PER_DAY * $detail->quantity;
                $subtotal = $late + $damage;

                $detail->update([
                    'returned_at' => now(),
                    'return_condition' => $condition,
                    'late_days' => $lateDays,
                    'late_fine' => $late,
                    'damage_fine' => $damage,
                    'subtotal_fine' => $subtotal,
                ]);

                $item = Item::withTrashed()->lockForUpdate()->find($detail->item_id);
                if ($condition === 'hilang') {
                    $item->update(['stock' => max(0, $item->stock - $detail->quantity)]);
                } else {
                    $item->increment('available_stock', $detail->quantity);
                }
                $total += $subtotal;
            }

            $loan->update([
                'status' => Transaction::RETURNED,
                'return_date' => today(),
                'total_fine' => $total,
                'fine_status' => $total > 0 ? 'unpaid' : 'none',
            ]);
        });

        $loan->refresh();
        $message = "Pengembalian {$loan->code} sudah dicatat.";
        $message .= $loan->total_fine > 0
            ? ' Total denda '.self::rupiah($loan->total_fine).', silakan bayar di perpustakaan.'
            : ' Terima kasih sudah mengembalikan tepat waktu.';
        $this->notifier->send($loan->user_id, 'loan_returned', 'Pengembalian selesai', $message, $loan);

        return $loan->load(['details.item', 'user', 'approver']);
    }

    public function payFine(Transaction $loan): Transaction
    {
        if ($loan->fine_status !== 'unpaid') {
            throw new BusinessException('Transaksi ini tidak memiliki denda yang belum dibayar.');
        }
        $loan->update(['fine_status' => 'paid']);
        $this->notifier->send($loan->user_id, 'general', 'Denda lunas',
            'Pembayaran denda '.self::rupiah($loan->total_fine)." untuk {$loan->code} sudah dikonfirmasi.", $loan);

        return $loan->fresh(['details.item', 'user', 'approver']);
    }

    /**
     * Dijalankan setiap hari oleh scheduler (php artisan loans:check):
     * tandai terlambat, batalkan yang tidak diambil, dan kirim pengingat H-1.
     */
    public function dailyCheck(): array
    {
        $result = ['overdue' => 0, 'expired' => 0, 'reminded' => 0];

        Transaction::where('status', Transaction::BORROWED)->whereDate('due_date', '<', today())->get()
            ->each(function (Transaction $loan) use (&$result) {
                $loan->update(['status' => Transaction::OVERDUE]);
                $this->notifier->send($loan->user_id, 'overdue', 'Peminjaman terlambat',
                    "Peminjaman {$loan->code} sudah melewati jatuh tempo. Denda ".self::rupiah(Transaction::FINE_PER_DAY).'/hari/buku berlaku.', $loan);
                $result['overdue']++;
            });

        Transaction::where('status', Transaction::APPROVED)->where('pickup_deadline', '<', now())->with('details')->get()
            ->each(function (Transaction $loan) use (&$result) {
                DB::transaction(function () use ($loan) {
                    foreach ($loan->details as $detail) {
                        Item::withTrashed()->whereKey($detail->item_id)->increment('available_stock', $detail->quantity);
                    }
                    $loan->update(['status' => Transaction::CANCELLED, 'admin_note' => 'Dibatalkan otomatis: buku tidak diambil dalam '.Transaction::PICKUP_DAYS.' hari.']);
                });
                $this->notifier->send($loan->user_id, 'general', 'Pengajuan dibatalkan otomatis',
                    "Pengajuan {$loan->code} dibatalkan karena buku tidak diambil dalam ".Transaction::PICKUP_DAYS.' hari.', $loan);
                $result['expired']++;
            });

        Transaction::where('status', Transaction::BORROWED)->whereDate('due_date', today()->addDay())
            ->whereDoesntHave('notifications', fn ($q) => $q->where('type', 'due_reminder'))->get()
            ->each(function (Transaction $loan) use (&$result) {
                $this->notifier->send($loan->user_id, 'due_reminder', 'Jatuh tempo besok',
                    "Peminjaman {$loan->code} jatuh tempo besok (".$loan->due_date->translatedFormat('d M Y').'). Jangan lupa dikembalikan.', $loan);
                $result['reminded']++;
            });

        return $result;
    }

    private function ensureStatus(Transaction $loan, array $allowed, string $message): void
    {
        if (! in_array($loan->status, $allowed, true)) {
            throw new BusinessException($message.' Status saat ini: '.$loan->status.'.');
        }
    }
}
