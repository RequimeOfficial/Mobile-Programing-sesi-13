<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_melihat_dan_mengubah_profil(): void
    {
        $this->actingAsUser($this->member());

        $this->getJson('/api/profile')->assertOk()->assertJsonStructure(['data' => ['id', 'name', 'member_number', 'photo_url']]);
        $this->putJson('/api/profile', ['name' => 'Nama Baru', 'phone' => '089999999999', 'address' => 'Tebuireng'])
            ->assertOk()->assertJsonPath('data.name', 'Nama Baru')->assertJsonPath('data.address', 'Tebuireng');
    }

    public function test_upload_foto_profil(): void
    {
        Storage::fake('public');
        $user = $this->actingAsUser($this->member());

        $this->post('/api/profile/photo', ['photo' => UploadedFile::fake()->image('me.jpg')], ['Accept' => 'application/json'])
            ->assertOk();
        Storage::disk('public')->assertExists($user->fresh()->photo);

        $this->post('/api/profile/photo', ['photo' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_ganti_password(): void
    {
        $user = User::factory()->create(['password' => 'LamaSekali1']);
        $this->actingAsUser($user);

        $this->putJson('/api/profile/password', ['current_password' => 'salah', 'password' => 'BaruSekali1', 'password_confirmation' => 'BaruSekali1'])
            ->assertStatus(422);
        $this->putJson('/api/profile/password', ['current_password' => 'LamaSekali1', 'password' => 'BaruSekali1', 'password_confirmation' => 'BaruSekali1'])
            ->assertOk();

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'BaruSekali1'])->assertOk();
    }

    public function test_dashboard_anggota(): void
    {
        $member = $this->member();
        $this->makeLoan($member, [Item::factory()->create()], Transaction::BORROWED);
        $this->actingAsUser($member);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.role', 'user')
            ->assertJsonPath('data.stats.active_loans', 1)
            ->assertJsonPath('data.stats.borrowed_books', 1)
            ->assertJsonPath('data.stats.remaining_quota', 2)
            ->assertJsonStructure(['data' => ['stats', 'active_loans', 'categories', 'latest_books']]);
    }

    public function test_dashboard_admin(): void
    {
        $this->makeLoan($this->member(), [Item::factory()->create()]);
        $this->actingAsUser($this->admin());

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.stats.pending_requests', 1)
            ->assertJsonStructure(['data' => ['stats' => ['total_titles', 'total_members', 'overdue', 'unpaid_fine_total'], 'pending_requests', 'popular_books']]);
    }

    public function test_admin_mengelola_status_akun_anggota(): void
    {
        $admin = $this->admin();
        $member = $this->member();
        $member->createToken('hp');
        $this->actingAsUser($admin);

        $this->getJson('/api/users?role=user')->assertOk()->assertJsonPath('meta.total', 1);
        $this->patchJson("/api/users/{$member->id}/toggle-active")->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertSame(0, $member->tokens()->count());
        $this->patchJson("/api/users/{$admin->id}/toggle-active")->assertStatus(422);
    }
}
