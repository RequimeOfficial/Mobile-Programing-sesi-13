<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Item;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BookTest extends TestCase
{
    use RefreshDatabase;

    public function test_daftar_buku_dipaginasi_dan_bisa_dicari(): void
    {
        Item::factory()->create(['title' => 'Laskar Pelangi', 'author' => 'Andrea Hirata']);
        Item::factory()->create(['title' => 'Clean Code', 'author' => 'Robert C. Martin']);
        $this->actingAsUser($this->member());

        $this->getJson('/api/books')->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonStructure(['data' => [['id', 'code', 'title', 'cover_url', 'available_stock', 'is_available', 'category']], 'meta']);

        $this->getJson('/api/books?search=pelangi')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', 'Laskar Pelangi');
        $this->getJson('/api/books?search=martin')->assertOk()->assertJsonPath('data.0.title', 'Clean Code');
    }

    public function test_filter_kategori_ketersediaan_dan_tahun(): void
    {
        $novel = Category::factory()->create();
        Item::factory()->create(['category_id' => $novel->id, 'publish_year' => 2015]);
        Item::factory()->outOfStock()->create(['category_id' => $novel->id, 'publish_year' => 2020]);
        Item::factory()->create(['publish_year' => 2020]);
        $this->actingAsUser($this->member());

        $this->getJson("/api/books?category_id={$novel->id}")->assertJsonPath('meta.total', 2);
        $this->getJson("/api/books?category_id={$novel->id}&available=1")->assertJsonPath('meta.total', 1);
        $this->getJson('/api/books?available=0')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/books?year=2020')->assertJsonPath('meta.total', 2);
    }

    public function test_detail_buku_dan_buku_nonaktif_tersembunyi_untuk_user(): void
    {
        $book = Item::factory()->create(['title' => 'Bumi Manusia']);
        $hidden = Item::factory()->create(['is_active' => false]);
        $this->actingAsUser($this->member());

        $this->getJson("/api/books/{$book->id}")->assertOk()->assertJsonPath('data.title', 'Bumi Manusia')->assertJsonPath('data.category.id', $book->category_id);
        $this->getJson("/api/books/{$hidden->id}")->assertNotFound();
        $this->getJson('/api/books')->assertJsonPath('meta.total', 1);
    }

    public function test_admin_dapat_menambah_buku_beserta_upload_gambar_sampul(): void
    {
        Storage::fake('public');
        $cat = Category::factory()->create();
        $this->actingAsUser($this->admin());

        $res = $this->post('/api/books', [
            'category_id' => $cat->id,
            'title' => 'Flutter in Action',
            'author' => 'Eric Windmill',
            'publish_year' => 2020,
            'stock' => 3,
            'cover' => UploadedFile::fake()->image('cover.jpg', 400, 600),
        ], ['Accept' => 'application/json']);

        $res->assertCreated()->assertJsonPath('data.available_stock', 3)->assertJsonPath('data.code', 'BK-0001');
        $book = Item::first();
        Storage::disk('public')->assertExists($book->cover_image);
        $this->assertNotNull($res->json('data.cover_url'));
    }

    public function test_validasi_tambah_buku(): void
    {
        $this->actingAsUser($this->admin());

        $this->postJson('/api/books', ['title' => '', 'stock' => -1, 'category_id' => 999])
            ->assertStatus(422)->assertJsonValidationErrors(['title', 'author', 'stock', 'category_id']);
    }

    public function test_admin_ubah_stok_dengan_memperhitungkan_buku_yang_dipinjam(): void
    {
        $admin = $this->admin();
        $book = Item::factory()->create(['stock' => 3, 'available_stock' => 3]);
        $this->makeLoan($this->member(), [$book], Transaction::BORROWED, $admin); // 1 eksemplar sedang dipinjam
        $this->actingAsUser($admin);

        $this->putJson("/api/books/{$book->id}", ['stock' => 5])->assertOk()
            ->assertJsonPath('data.stock', 5)->assertJsonPath('data.available_stock', 4);
        $this->putJson("/api/books/{$book->id}", ['stock' => 0])->assertStatus(422);
    }

    public function test_admin_upload_ulang_sampul_menggantikan_file_lama(): void
    {
        Storage::fake('public');
        $book = Item::factory()->create(['cover_image' => 'covers/lama.jpg']);
        Storage::disk('public')->put('covers/lama.jpg', 'x');
        $this->actingAsUser($this->admin());

        $this->post("/api/books/{$book->id}/cover", ['cover' => UploadedFile::fake()->image('baru.png')], ['Accept' => 'application/json'])
            ->assertOk();
        Storage::disk('public')->assertMissing('covers/lama.jpg');
        Storage::disk('public')->assertExists($book->fresh()->cover_image);
    }

    public function test_buku_yang_sedang_dipinjam_tidak_dapat_dihapus_dan_hapus_memakai_soft_delete(): void
    {
        $admin = $this->admin();
        [$dipinjam, $bebas] = Item::factory()->count(2)->create()->all();
        $this->makeLoan($this->member(), [$dipinjam], Transaction::PENDING, $admin);
        $this->actingAsUser($admin);

        $this->deleteJson("/api/books/{$dipinjam->id}")->assertStatus(409);
        $this->deleteJson("/api/books/{$bebas->id}")->assertOk();
        $this->assertSoftDeleted('items', ['id' => $bebas->id]);
        $this->getJson("/api/books/{$bebas->id}")->assertNotFound();
    }

    public function test_user_biasa_tidak_boleh_menambah_atau_menghapus_buku(): void
    {
        $book = Item::factory()->create();
        $this->actingAsUser($this->member());

        $this->postJson('/api/books', ['title' => 'X'])->assertForbidden();
        $this->deleteJson("/api/books/{$book->id}")->assertForbidden();
    }
}
