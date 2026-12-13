<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateManagerCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_membuat_manajer_yang_langsung_aktif(): void
    {
        $this->artisan('resper:create-manager')
            ->expectsQuestion('Nama', 'Manajer Utama')
            ->expectsQuestion('Email', 'bos@resper.test')
            ->expectsQuestion('Password', 'rahasia123')
            ->expectsQuestion('Konfirmasi password', 'rahasia123')
            ->assertSuccessful();

        $user = User::where('email', 'bos@resper.test')->first();
        $this->assertSame('Manajer Utama', $user->name);
        $this->assertSame(UserRole::Manager, $user->role);
        $this->assertSame(AccountStatus::Active, $user->account_status);
        $this->assertTrue($user->isActivated());
        $this->assertTrue(Hash::check('rahasia123', $user->password));

        $this->post(route('login.store'), ['email' => 'bos@resper.test', 'password' => 'rahasia123'])
            ->assertRedirect(route('dashboard'));
    }

    // Di terminal asli prompt yang gagal validasi akan bertanya ulang. Saat unit test, Laravel menghentikan
    // command setelah pesan error pertama, jadi tiap aturan dites terpisah.
    public function test_email_yang_sudah_terdaftar_ditolak(): void
    {
        User::factory()->staff()->create(['email' => 'pakai@resper.test']);

        $this->artisan('resper:create-manager')
            ->expectsQuestion('Nama', 'Manajer Utama')
            ->expectsQuestion('Email', 'pakai@resper.test')
            ->expectsOutputToContain('Email sudah terdaftar.')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['role' => 'manager']);
    }

    public function test_password_pendek_ditolak(): void
    {
        $this->artisan('resper:create-manager')
            ->expectsQuestion('Nama', 'Manajer Utama')
            ->expectsQuestion('Email', 'bos@resper.test')
            ->expectsQuestion('Password', 'pendek')
            ->expectsOutputToContain('Password minimal 8 karakter.')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'bos@resper.test']);
    }

    public function test_konfirmasi_password_harus_sama(): void
    {
        $this->artisan('resper:create-manager')
            ->expectsQuestion('Nama', 'Manajer Utama')
            ->expectsQuestion('Email', 'bos@resper.test')
            ->expectsQuestion('Password', 'rahasia123')
            ->expectsQuestion('Konfirmasi password', 'rahasia999')
            ->expectsOutputToContain('Konfirmasi password tidak sama.')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'bos@resper.test']);
    }

    public function test_meminta_konfirmasi_kalau_sudah_ada_manajer(): void
    {
        User::factory()->manager()->create();

        $this->artisan('resper:create-manager')
            ->expectsConfirmation('Sudah ada 1 akun Manajer. Tetap buat akun Manajer baru?', 'no')
            ->assertSuccessful();

        $this->assertDatabaseCount('users', 1);
    }
}
