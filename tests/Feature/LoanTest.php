<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoanTest extends TestCase
{
    use RefreshDatabase;

    public function test_anggota_mengajukan_peminjaman_dan_admin_mendapat_notifikasi(): void
    {
        $admin = $this->admin();
        $books = Item::factory()->count(2)->create();
        $member = $this->actingAsUser($this->member());

        $res = $this->postJson('/api/loans', ['book_ids' => $books->pluck('id')->all(), 'notes' => 'Untuk tugas']);

        $res->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.total_items', 2)
            ->assertJsonCount(2, 'data.details');
        $this->assertMatchesRegularExpression('/^BR-\d{8}-\d{4}$/', $res->json('data.code'));
        $this->assertDatabaseHas('notifications', ['user_id' => $admin->id, 'type' => 'loan_request']);
        $this->assertDatabaseHas('transactions', ['user_id' => $member->id, 'status' => 'pending']);
    }

    public function test_pengajuan_maksimal_tiga_buku_dan_kuota_aktif(): void
    {
        $books = Item::factory()->count(4)->create();
        $member = $this->actingAsUser($this->member());

        $this->postJson('/api/loans', ['book_ids' => $books->pluck('id')->all()])
            ->assertStatus(422)->assertJsonValidationErrors(['book_ids']);

        $this->makeLoan($member, [$books[0], $books[1]]);
        $this->postJson('/api/loans', ['book_ids' => [$books[2]->id, $books[3]->id]])
            ->assertStatus(422)->assertJsonPath('message', 'Kuota peminjaman maksimal 3 buku. Saat ini Anda memiliki 2 buku aktif.');
    }

    public function test_pengajuan_ditolak_bila_stok_habis_atau_buku_sudah_dipinjam(): void
    {
        $habis = Item::factory()->outOfStock()->create(['title' => 'Buku Habis']);
        $book = Item::factory()->create();
        $member = $this->actingAsUser($this->member());

        $this->postJson('/api/loans', ['book_ids' => [$habis->id]])->assertStatus(422)->assertJsonPath('message', 'Stok buku "Buku Habis" sedang habis.');

        $this->makeLoan($member, [$book]);
        $this->postJson('/api/loans', ['book_ids' => [$book->id]])->assertStatus(422);
    }

    public function test_pengajuan_diblokir_bila_ada_denda_belum_dibayar(): void
    {
        $member = $this->member();
        Transaction::create([
            'code' => 'BR-20260101-0001', 'user_id' => $member->id, 'status' => 'returned', 'request_date' => now(),
            'total_fine' => 5000, 'fine_status' => 'unpaid',
        ]);
        $book = Item::factory()->create();
        $this->actingAsUser($member);

        $this->postJson('/api/loans', ['book_ids' => [$book->id]])
            ->assertStatus(422)->assertJsonPath('message', 'Anda masih memiliki pinjaman terlambat atau denda yang belum dibayar.');
    }

    public function test_admin_tidak_bisa_mengajukan_dan_user_tidak_bisa_menyetujui(): void
    {
        $book = Item::factory()->create();
        $loan = $this->makeLoan($this->member(), [$book]);

        $this->actingAsUser($this->admin());
        $this->postJson('/api/loans', ['book_ids' => [$book->id]])->assertForbidden();

        $this->actingAsUser($this->member());
        $this->patchJson("/api/loans/{$loan->id}/approve")->assertForbidden();
    }

    public function test_user_hanya_melihat_transaksi_miliknya(): void
    {
        $book = Item::factory()->create();
        $mine = $this->makeLoan($me = $this->member(), [$book]);
        $other = $this->makeLoan($this->member(), [Item::factory()->create()]);
        $this->actingAsUser($me);

        $this->getJson('/api/loans')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $mine->id);
        $this->getJson("/api/loans/{$mine->id}")->assertOk();
        $this->getJson("/api/loans/{$other->id}")->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Anda tidak memiliki akses ke transaksi ini.');
    }

    public function test_anggota_dapat_membatalkan_pengajuan_pending_saja(): void
    {
        $member = $this->member();
        $pending = $this->makeLoan($member, [Item::factory()->create()]);
        $approved = $this->makeLoan($member, [Item::factory()->create()], Transaction::APPROVED);
        $this->actingAsUser($member);

        $this->patchJson("/api/loans/{$pending->id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->patchJson("/api/loans/{$approved->id}/cancel")->assertStatus(422);
    }

    public function test_admin_menyetujui_pengajuan_stok_berkurang_dan_anggota_dinotifikasi(): void
    {
        $book = Item::factory()->create(['stock' => 2, 'available_stock' => 2]);
        $member = $this->member();
        $loan = $this->makeLoan($member, [$book]);
        $admin = $this->actingAsUser($this->admin());

        $this->patchJson("/api/loans/{$loan->id}/approve", ['note' => 'Ambil di meja 1'])
            ->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.approved_by.id', $admin->id);

        $this->assertSame(1, $book->fresh()->available_stock);
        $this->assertNotNull($loan->fresh()->pickup_deadline);
        $this->assertDatabaseHas('notifications', ['user_id' => $member->id, 'type' => 'loan_approved']);

        $this->patchJson("/api/loans/{$loan->id}/approve")->assertStatus(422); // sudah tidak pending
    }

    public function test_admin_menolak_pengajuan_wajib_alasan(): void
    {
        $member = $this->member();
        $loan = $this->makeLoan($member, [Item::factory()->create()]);
        $this->actingAsUser($this->admin());

        $this->patchJson("/api/loans/{$loan->id}/reject")->assertStatus(422)->assertJsonValidationErrors(['reason']);
        $this->patchJson("/api/loans/{$loan->id}/reject", ['reason' => 'Kartu anggota kedaluwarsa'])
            ->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.admin_note', 'Kartu anggota kedaluwarsa');
        $this->assertDatabaseHas('notifications', ['user_id' => $member->id, 'type' => 'loan_rejected']);
    }

    public function test_konfirmasi_pengambilan_menetapkan_jatuh_tempo_tujuh_hari(): void
    {
        $loan = $this->makeLoan($this->member(), [Item::factory()->create()], Transaction::APPROVED);
        $this->actingAsUser($this->admin());

        $this->patchJson("/api/loans/{$loan->id}/pickup")->assertOk()
            ->assertJsonPath('data.status', 'borrowed')
            ->assertJsonPath('data.borrow_date', today()->toDateString())
            ->assertJsonPath('data.due_date', today()->addDays(7)->toDateString());
    }

    public function test_pengembalian_tepat_waktu_tanpa_denda_dan_stok_kembali(): void
    {
        $book = Item::factory()->create(['stock' => 1, 'available_stock' => 1]);
        $loan = $this->makeLoan($this->member(), [$book], Transaction::BORROWED);
        $this->actingAsUser($this->admin());
        $this->assertSame(0, $book->fresh()->available_stock);

        $this->postJson("/api/loans/{$loan->id}/return")->assertOk()
            ->assertJsonPath('data.status', 'returned')
            ->assertJsonPath('data.total_fine', 0)
            ->assertJsonPath('data.fine_status', 'none');
        $this->assertSame(1, $book->fresh()->available_stock);
    }

    public function test_pengembalian_terlambat_dan_rusak_menghitung_denda_lalu_denda_dibayar(): void
    {
        [$a, $b] = Item::factory()->count(2)->create(['stock' => 2, 'available_stock' => 2])->all();
        $member = $this->member();
        $loan = $this->makeLoan($member, [$a, $b], Transaction::BORROWED);
        $this->travel(10)->days(); // jatuh tempo +7, terlambat 3 hari
        $this->actingAsUser($this->admin());

        $res = $this->postJson("/api/loans/{$loan->id}/return", ['items' => [
            ['item_id' => $a->id, 'condition' => 'baik'],
            ['item_id' => $b->id, 'condition' => 'rusak', 'damage_fine' => 15000],
        ]])->assertOk();

        // 3 hari x Rp1.000 x 2 buku = 6.000 + kerusakan 15.000
        $res->assertJsonPath('data.total_fine', 21000)->assertJsonPath('data.fine_status', 'unpaid')
            ->assertJsonPath('data.details.0.late_days', 3);

        $this->patchJson("/api/loans/{$loan->id}/pay-fine")->assertOk()->assertJsonPath('data.fine_status', 'paid');
        $this->patchJson("/api/loans/{$loan->id}/pay-fine")->assertStatus(422);
    }

    public function test_buku_hilang_mengurangi_stok_total(): void
    {
        $book = Item::factory()->create(['stock' => 2, 'available_stock' => 2]);
        $loan = $this->makeLoan($this->member(), [$book], Transaction::BORROWED);
        $this->actingAsUser($this->admin());

        $this->postJson("/api/loans/{$loan->id}/return", ['items' => [['item_id' => $book->id, 'condition' => 'hilang', 'damage_fine' => 90000]]])
            ->assertOk()->assertJsonPath('data.total_fine', 90000);
        $this->assertSame(1, $book->fresh()->stock);
        $this->assertSame(1, $book->fresh()->available_stock);
    }

    public function test_admin_melihat_semua_transaksi_dengan_filter_status_dan_pencarian(): void
    {
        $budi = User::factory()->create(['name' => 'Budi Santoso']);
        $this->makeLoan($budi, [Item::factory()->create()]);
        $this->makeLoan($this->member(), [Item::factory()->create()], Transaction::APPROVED);
        $this->actingAsUser($this->admin());

        $this->getJson('/api/loans')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/loans?status=pending')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/loans?status=pending,approved')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/loans?search=Budi')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.member.name', 'Budi Santoso');
    }
}
