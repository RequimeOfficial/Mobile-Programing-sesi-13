<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresi temuan pengujian aplikasi Android (Sesi 15):
 * pesan validasi harus berbahasa Indonesia dan URL gambar harus mengikuti host yang diakses klien.
 */
class MobileClientTest extends TestCase
{
    use RefreshDatabase;

    public function test_pesan_validasi_registrasi_berbahasa_indonesia(): void
    {
        User::factory()->create(['email' => 'anggota@bookrent.test']);

        $this->postJson('/api/register', [
            'name' => 'Rina',
            'email' => 'anggota@bookrent.test',
            'password' => 'Rahasia123',
            'password_confirmation' => 'Rahasia124',
        ])->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Email sudah terdaftar.')
            ->assertJsonPath('errors.password.0', 'Konfirmasi password tidak sama.');
    }

    public function test_url_sampul_mengikuti_host_yang_diakses_perangkat(): void
    {
        Item::factory()->create(['cover_image' => 'covers/contoh.jpg']);
        $this->actingAsUser($this->member());

        $url = $this->getJson('http://10.0.2.2:8000/api/books')->assertOk()->json('data.0.cover_url');

        $this->assertSame('http://10.0.2.2:8000/storage/covers/contoh.jpg', $url);
    }
}
