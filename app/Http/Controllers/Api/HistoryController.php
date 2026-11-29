<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LoanResource;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HistoryController extends Controller
{
    /**
     * GET /api/history?status=returned&from=2026-01-01&to=2026-12-31
     * Riwayat peminjaman yang sudah selesai (returned / rejected / cancelled).
     */
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', 'in:'.implode(',', Transaction::FINISHED_STATUSES)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $user = $request->user();

        $history = Transaction::with(['user', 'details.item', 'approver'])
            ->whereIn('status', $request->filled('status') ? [$request->query('status')] : Transaction::FINISHED_STATUSES)
            ->when(! $user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
            ->when($request->query('from'), fn ($q, $d) => $q->whereDate('request_date', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->whereDate('request_date', '<=', $d))
            ->latest('updated_at')
            ->paginate($request->integer('per_page', 15))->withQueryString();

        return $this->paginated(LoanResource::collection($history), $history, 'Riwayat peminjaman berhasil dimuat.');
    }
}
