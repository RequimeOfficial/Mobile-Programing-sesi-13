<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LoanResource;
use App\Models\Transaction;
use App\Services\LoanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Transaksi peminjaman buku (tabel transactions + transaction_details).
 */
class LoanController extends Controller
{
    public function __construct(private readonly LoanService $loans)
    {
    }

    /**
     * GET /api/loans?status=pending,approved&search=
     * User hanya melihat miliknya sendiri, Admin melihat semua.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $statuses = array_filter(explode(',', (string) $request->query('status')));

        $loans = Transaction::with(['user', 'details.item', 'approver'])
            ->when(! $user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
            ->when($statuses, fn ($q) => $q->whereIn('status', $statuses))
            ->when($request->query('search'), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('code', 'like', "%{$s}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$s}%")->orWhere('member_number', 'like', "%{$s}%"))))
            ->latest()
            ->paginate($request->integer('per_page', 15))->withQueryString();

        return $this->paginated(LoanResource::collection($loans), $loans, 'Daftar peminjaman berhasil dimuat.');
    }

    /** POST /api/loans (user) — { book_ids: [1,2], notes } */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'book_ids' => ['required', 'array', 'min:1', 'max:'.Transaction::MAX_BOOKS],
            'book_ids.*' => ['integer', 'distinct', 'exists:items,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'book_ids.max' => 'Maksimal '.Transaction::MAX_BOOKS.' buku dalam satu pengajuan.',
        ]);

        $loan = $this->loans->submit($request->user(), $data['book_ids'], $data['notes'] ?? null);

        return $this->success(new LoanResource($loan), 'Pengajuan peminjaman berhasil dikirim.', 201);
    }

    /** GET /api/loans/{loan} */
    public function show(Request $request, Transaction $loan): JsonResponse
    {
        $this->authorizeOwner($request, $loan);

        return $this->success(new LoanResource($loan->load(['user', 'details.item', 'approver'])), 'Detail peminjaman berhasil dimuat.');
    }

    /** PATCH /api/loans/{loan}/cancel (user) */
    public function cancel(Request $request, Transaction $loan): JsonResponse
    {
        return $this->success(new LoanResource($this->loans->cancel($loan, $request->user())), 'Pengajuan berhasil dibatalkan.');
    }

    /** PATCH /api/loans/{loan}/approve (admin) — { note } */
    public function approve(Request $request, Transaction $loan): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return $this->success(new LoanResource($this->loans->approve($loan, $request->user(), $data['note'] ?? null)), 'Pengajuan peminjaman disetujui.');
    }

    /** PATCH /api/loans/{loan}/reject (admin) — { reason } */
    public function reject(Request $request, Transaction $loan): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return $this->success(new LoanResource($this->loans->reject($loan, $request->user(), $data['reason'])), 'Pengajuan peminjaman ditolak.');
    }

    /** PATCH /api/loans/{loan}/pickup (admin) */
    public function pickup(Transaction $loan): JsonResponse
    {
        return $this->success(new LoanResource($this->loans->pickup($loan)), 'Pengambilan buku dikonfirmasi. Status: borrowed.');
    }

    /**
     * POST /api/loans/{loan}/return (admin)
     * { items: [ { item_id: 1, condition: "baik|rusak|hilang", damage_fine: 0 } ] }  (opsional, default semua "baik")
     */
    public function returnBooks(Request $request, Transaction $loan): JsonResponse
    {
        $data = $request->validate([
            'items' => ['nullable', 'array'],
            'items.*.item_id' => ['required', 'integer'],
            'items.*.condition' => ['required', 'in:baik,rusak,hilang'],
            'items.*.damage_fine' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
        ]);

        $loan = $this->loans->returnBooks($loan, $data['items'] ?? []);

        return $this->success(new LoanResource($loan), 'Pengembalian buku berhasil dicatat.');
    }

    /** PATCH /api/loans/{loan}/pay-fine (admin) */
    public function payFine(Transaction $loan): JsonResponse
    {
        return $this->success(new LoanResource($this->loans->payFine($loan)), 'Pembayaran denda dikonfirmasi.');
    }

    private function authorizeOwner(Request $request, Transaction $loan): void
    {
        $user = $request->user();
        abort_if(! $user->isAdmin() && $loan->user_id !== $user->id, 403, 'Anda tidak memiliki akses ke transaksi ini.');
    }
}
