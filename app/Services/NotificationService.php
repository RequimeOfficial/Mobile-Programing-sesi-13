<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Transaction;
use App\Models\User;

class NotificationService
{
    public function send(User|int $user, string $type, string $title, string $message, ?Transaction $transaction = null): Notification
    {
        return Notification::create([
            'user_id' => $user instanceof User ? $user->id : $user,
            'transaction_id' => $transaction?->id,
            'type' => $type,
            'title' => $title,
            'message' => $message,
        ]);
    }

    /** Kirim notifikasi ke seluruh admin yang aktif. */
    public function toAdmins(string $type, string $title, string $message, ?Transaction $transaction = null): void
    {
        User::where('role', User::ROLE_ADMIN)->where('is_active', true)->pluck('id')
            ->each(fn (int $id) => $this->send($id, $type, $title, $message, $transaction));
    }
}
