<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /** GET /api/notifications?unread=1 */
    public function index(Request $request): JsonResponse
    {
        $items = $request->user()->notifications()->with('transaction')
            ->when($request->boolean('unread'), fn ($q) => $q->where('is_read', false))
            ->paginate($request->integer('per_page', 20))->withQueryString();

        return $this->paginated(NotificationResource::collection($items), $items, 'Daftar notifikasi berhasil dimuat.');
    }

    /** GET /api/notifications/unread-count */
    public function unreadCount(Request $request): JsonResponse
    {
        return $this->success(['unread' => $request->user()->notifications()->where('is_read', false)->count()]);
    }

    /** PATCH /api/notifications/{id}/read */
    public function markRead(Request $request, int $id): JsonResponse
    {
        $notification = Notification::where('user_id', $request->user()->id)->findOrFail($id);
        $notification->update(['is_read' => true, 'read_at' => $notification->read_at ?? now()]);

        return $this->success(new NotificationResource($notification), 'Notifikasi ditandai sudah dibaca.');
    }

    /** PATCH /api/notifications/read-all */
    public function markAllRead(Request $request): JsonResponse
    {
        $count = $request->user()->notifications()->where('is_read', false)->update(['is_read' => true, 'read_at' => now()]);

        return $this->success(['updated' => $count], 'Semua notifikasi ditandai sudah dibaca.');
    }
}
