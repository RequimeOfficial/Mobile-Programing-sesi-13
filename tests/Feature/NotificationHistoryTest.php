<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Notification;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_notifikasi_milik_sendiri_jumlah_belum_dibaca_dan_tandai_dibaca(): void
    {
        $member = $this->member();
        $this->makeLoan($member, [Item::factory()->create()], Transaction::APPROVED); // terkirim + disetujui
        $other = Notification::create(['user_id' => $this->member()->id, 'title' => 'x', 'message' => 'x']);
        $this->actingAsUser($member);

        $this->getJson('/api/notifications')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/notifications/unread-count')->assertJsonPath('data.unread', 2);

        $id = $this->getJson('/api/notifications')->json('data.0.id');
        $this->patchJson("/api/notifications/{$id}/read")->assertOk()->assertJsonPath('data.is_read', true);
        $this->getJson('/api/notifications?unread=1')->assertJsonPath('meta.total', 1);

        $this->patchJson("/api/notifications/{$other->id}/read")->assertNotFound();

        $this->patchJson('/api/notifications/read-all')->assertOk()->assertJsonPath('data.updated', 1);
        $this->getJson('/api/notifications/unread-count')->assertJsonPath('data.unread', 0);
    }

    public function test_riwayat_hanya_berisi_transaksi_selesai_milik_sendiri(): void
    {
        $member = $this->member();
        $admin = $this->admin();
        $returned = $this->makeLoan($member, [Item::factory()->create()], Transaction::RETURNED, $admin);
        $this->makeLoan($member, [Item::factory()->create()], Transaction::BORROWED, $admin);
        $this->makeLoan($this->member(), [Item::factory()->create()], Transaction::RETURNED, $admin);
        $this->actingAsUser($member);

        $this->getJson('/api/history')->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $returned->id)
            ->assertJsonPath('data.0.status', 'returned');

        $this->actingAsUser($admin);
        $this->getJson('/api/history?status=returned')->assertJsonPath('meta.total', 2);
    }
}
