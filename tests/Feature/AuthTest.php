<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_anggota_dapat_registrasi_dan_mendapat_token(): void
    {
        $res = $this->postJson('/api/register', [
            'name' => 'Rina Anggota',
            'email' => 'rina@bookrent.test',
            'phone' => '081234567890',
            'password' => 'Rahasia@123',
            'password_confirmation' => 'Rahasia@123',
        ]);

        $res->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', 'user')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'member_number', 'email']]]);
        $this->assertMatchesRegularExpression('/^AGT-\d{4}-\d{4}$/', $res->json('data.user.member_number'));
        $this->assertDatabaseHas('users', ['email' => 'rina@bookrent.test', 'role' => 'user']);
    }

    public function test_registrasi_gagal_bila_data_tidak_valid_atau_email_terdaftar(): void
    {
        User::factory()->create(['email' => 'dobel@bookrent.test']);

        $this->postJson('/api/register', ['name' => '', 'email' => 'bukan-email', 'password' => '123'])
            ->assertStatus(422)->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['name', 'email', 'password']);

        $this->postJson('/api/register', [
            'name' => 'Dobel', 'email' => 'dobel@bookrent.test', 'password' => 'Rahasia@123', 'password_confirmation' => 'Rahasia@123',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);
    }

    public function test_login_berhasil_untuk_admin_dan_user(): void
    {
        User::factory()->admin()->create(['email' => 'admin@bookrent.test', 'password' => 'Admin@2026']);
        User::factory()->create(['email' => 'user@bookrent.test', 'password' => 'User@2026']);

        $this->postJson('/api/login', ['email' => 'admin@bookrent.test', 'password' => 'Admin@2026'])
            ->assertOk()->assertJsonPath('data.user.role', 'admin')->assertJsonStructure(['data' => ['token']]);
        $this->postJson('/api/login', ['email' => 'user@bookrent.test', 'password' => 'User@2026'])
            ->assertOk()->assertJsonPath('data.user.role', 'user');
    }

    public function test_login_gagal_bila_password_salah_atau_akun_nonaktif(): void
    {
        User::factory()->create(['email' => 'user@bookrent.test', 'password' => 'User@2026']);
        User::factory()->inactive()->create(['email' => 'off@bookrent.test', 'password' => 'User@2026']);

        $this->postJson('/api/login', ['email' => 'user@bookrent.test', 'password' => 'salah'])
            ->assertStatus(401)->assertJsonPath('message', 'Email atau password salah.');
        $this->postJson('/api/login', ['email' => 'off@bookrent.test', 'password' => 'User@2026'])
            ->assertStatus(403);
    }

    public function test_logout_menghapus_token_dan_endpoint_terlindungi_menolak_tanpa_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('data.email', $user->email);
        $this->withToken($token)->postJson('/api/logout')->assertOk()->assertJsonPath('message', 'Logout berhasil.');
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertStatus(401)->assertJsonPath('success', false);
    }
}
