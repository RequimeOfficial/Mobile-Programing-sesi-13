<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailyCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_perintah_harian_menandai_terlambat_membatalkan_yang_tidak_diambil_dan_mengirim_pengingat(): void
    {
        $admin = $this->admin();
        $book = Item::factory()->create(['stock' => 1, 'available_stock' => 1]);
        $borrowed = $this->makeLoan($this->member(), [Item::factory()->create()], Transaction::BORROWED, $admin);
        $approved = $this->makeLoan($this->member(), [$book], Transaction::APPROVED, $admin);
        $reminded = $this->makeLoan($this->member(), [Item::factory()->create()], Transaction::BORROWED, $admin);
        $reminded->update(['due_date' => today()->addDays(9)]);

        $this->travel(8)->days();
        $this->artisan('loans:check')->assertSuccessful();

        $this->assertSame('overdue', $borrowed->fresh()->status);
        $this->assertSame('cancelled', $approved->fresh()->status);
        $this->assertSame(1, $book->fresh()->available_stock);
        $this->assertDatabaseHas('notifications', ['transaction_id' => $borrowed->id, 'type' => 'overdue']);
        $this->assertDatabaseHas('notifications', ['transaction_id' => $reminded->id, 'type' => 'due_reminder']);

        // dijalankan ulang di hari yang sama: pengingat tidak dobel
        $this->artisan('loans:check')->assertSuccessful();
        $this->assertSame(1, $reminded->notifications()->where('type', 'due_reminder')->count());
    }
}
