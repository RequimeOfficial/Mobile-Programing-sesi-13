<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_semua_role_dapat_melihat_daftar_kategori_beserta_jumlah_buku(): void
    {
        $cat = Category::factory()->create(['name' => 'Novel']);
        Item::factory()->count(2)->create(['category_id' => $cat->id]);
        $this->actingAsUser($this->member());

        $this->getJson('/api/categories')->assertOk()
            ->assertJsonPath('data.0.name', 'Novel')
            ->assertJsonPath('data.0.books_count', 2);
    }

    public function test_admin_dapat_tambah_ubah_hapus_kategori(): void
    {
        $this->actingAsUser($this->admin());

        $id = $this->postJson('/api/categories', ['name' => 'Teknologi Informasi', 'description' => 'Buku IT'])
            ->assertCreated()->assertJsonPath('data.slug', 'teknologi-informasi')->json('data.id');

        $this->putJson("/api/categories/{$id}", ['name' => 'Ilmu Komputer'])
            ->assertOk()->assertJsonPath('data.slug', 'ilmu-komputer');

        $this->deleteJson("/api/categories/{$id}")->assertOk();
        $this->assertDatabaseMissing('categories', ['id' => $id]);
    }

    public function test_kategori_yang_masih_punya_buku_tidak_dapat_dihapus(): void
    {
        $this->actingAsUser($this->admin());
        $book = Item::factory()->create();

        $this->deleteJson("/api/categories/{$book->category_id}")->assertStatus(409);
    }

    public function test_user_biasa_tidak_boleh_mengelola_kategori(): void
    {
        $this->actingAsUser($this->member());

        $this->postJson('/api/categories', ['name' => 'Coba'])->assertStatus(403)->assertJsonPath('success', false);
    }

    public function test_kategori_tidak_ditemukan_dibalas_404_json(): void
    {
        $this->actingAsUser($this->member());

        $this->getJson('/api/categories/9999')->assertNotFound()->assertJsonPath('message', 'Data tidak ditemukan.');
    }
}
