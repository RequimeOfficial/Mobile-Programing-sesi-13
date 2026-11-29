<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookResource;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\LoanResource;
use App\Models\Category;
use App\Models\Item;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /** GET /api/dashboard — isi ringkasan menyesuaikan role pengguna. */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        return $this->success($user->isAdmin() ? $this->admin() : $this->member($user), 'Data dashboard berhasil dimuat.');
    }

    private function member(User $user): array
    {
        $loans = $user->transactions();

        return [
            'role' => 'user',
            'stats' => [
                'active_loans' => (clone $loans)->whereIn('status', Transaction::ACTIVE_STATUSES)->count(),
                'borrowed_books' => (int) TransactionDetail::whereHas('transaction', fn ($q) => $q
                    ->where('user_id', $user->id)->whereIn('status', [Transaction::BORROWED, Transaction::OVERDUE]))->sum('quantity'),
                'pending_requests' => (clone $loans)->where('status', Transaction::PENDING)->count(),
                'overdue_loans' => (clone $loans)->where('status', Transaction::OVERDUE)->count(),
                'nearest_due_date' => (clone $loans)->whereIn('status', [Transaction::BORROWED, Transaction::OVERDUE])->min('due_date'),
                'unpaid_fine' => (float) (clone $loans)->where('fine_status', 'unpaid')->sum('total_fine'),
                'unread_notifications' => $user->notifications()->where('is_read', false)->count(),
                'remaining_quota' => max(0, Transaction::MAX_BOOKS - (int) TransactionDetail::whereHas('transaction', fn ($q) => $q
                    ->where('user_id', $user->id)->whereIn('status', Transaction::ACTIVE_STATUSES))->sum('quantity')),
            ],
            'active_loans' => LoanResource::collection(
                (clone $loans)->whereIn('status', Transaction::ACTIVE_STATUSES)->with('details.item')->latest()->take(5)->get()
            )->resolve(),
            'categories' => CategoryResource::collection(Category::withCount('items')->orderBy('name')->get())->resolve(),
            'latest_books' => BookResource::collection(Item::where('is_active', true)->with('category')->latest()->take(6)->get())->resolve(),
        ];
    }

    private function admin(): array
    {
        $count = fn (string $status) => Transaction::where('status', $status)->count();

        return [
            'role' => 'admin',
            'stats' => [
                'total_titles' => Item::count(),
                'total_stock' => (int) Item::sum('stock'),
                'available_stock' => (int) Item::sum('available_stock'),
                'total_categories' => Category::count(),
                'total_members' => User::where('role', User::ROLE_USER)->count(),
                'pending_requests' => $count(Transaction::PENDING),
                'waiting_pickup' => $count(Transaction::APPROVED),
                'borrowed' => $count(Transaction::BORROWED),
                'overdue' => $count(Transaction::OVERDUE),
                'returned' => $count(Transaction::RETURNED),
                'unpaid_fine_total' => (float) Transaction::where('fine_status', 'unpaid')->sum('total_fine'),
            ],
            'pending_requests' => LoanResource::collection(
                Transaction::where('status', Transaction::PENDING)->with(['user', 'details.item'])->oldest('request_date')->take(5)->get()
            )->resolve(),
            'popular_books' => Item::withCount('transactionDetails')->orderByDesc('transaction_details_count')->take(5)->get()
                ->map(fn (Item $i) => ['id' => $i->id, 'title' => $i->title, 'author' => $i->author, 'times_borrowed' => $i->transaction_details_count])
                ->values(),
        ];
    }
}
