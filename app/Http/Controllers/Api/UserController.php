<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Master data anggota (khusus admin).
 */
class UserController extends Controller
{
    /** GET /api/users?role=user&search= */
    public function index(Request $request): JsonResponse
    {
        $users = User::query()
            ->when($request->query('role'), fn ($q, $r) => $q->where('role', $r))
            ->when($request->query('search'), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->orWhere('member_number', 'like', "%{$s}%")))
            ->orderBy('name')
            ->paginate($request->integer('per_page', 15))->withQueryString();

        return $this->paginated(UserResource::collection($users), $users, 'Daftar pengguna berhasil dimuat.');
    }

    /** GET /api/users/{user} */
    public function show(User $user): JsonResponse
    {
        return $this->success([
            'user' => new UserResource($user),
            'summary' => [
                'total_loans' => $user->transactions()->count(),
                'active_loans' => $user->transactions()->whereIn('status', Transaction::ACTIVE_STATUSES)->count(),
                'unpaid_fine' => (float) $user->transactions()->where('fine_status', 'unpaid')->sum('total_fine'),
            ],
        ]);
    }

    /** PATCH /api/users/{user}/toggle-active */
    public function toggleActive(Request $request, User $user): JsonResponse
    {
        if ($user->id === $request->user()->id) {
            return $this->error('Anda tidak dapat menonaktifkan akun sendiri.', 422);
        }
        $user->update(['is_active' => ! $user->is_active]);
        if (! $user->is_active) {
            $user->tokens()->delete();
        }

        return $this->success(new UserResource($user), $user->is_active ? 'Akun diaktifkan.' : 'Akun dinonaktifkan.');
    }
}
