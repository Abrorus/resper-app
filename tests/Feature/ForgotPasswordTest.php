<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class ForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_login_menautkan_ke_halaman_lupa_password(): void
    {
        $this->get(route('login'))->assertOk()->assertSee(route('password.request'));
    }

    public function test_halaman_lupa_password_bisa_dibuka_tamu(): void
    {
        $this->get(route('password.request'))->assertOk()->assertSee('Kirim Link Reset');
    }

    public function test_user_login_dialihkan_dari_halaman_lupa_password(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('password.request'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_tautan_reset_dikirim_ke_email_terdaftar(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'kasir@resper.test']);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'kasir@resper.test'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('success');

        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user) {
            $mail = $notification->toMail($user);

            return $mail->subject === 'Reset Password Akun RESPER'
                && str_contains($mail->actionUrl, '/reset-password/'.$notification->token);
        });
    }

    public function test_email_tidak_terdaftar_mendapat_respons_yang_sama(): void
    {
        Notification::fake();

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'tidakada@resper.test'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('success')
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_permintaan_tautan_memvalidasi_email(): void
    {
        $this->post(route('password.email'), ['email' => 'bukan-email'])->assertSessionHasErrors('email');
        $this->post(route('password.email'), ['email' => ''])->assertSessionHasErrors('email');
    }

    public function test_permintaan_tautan_beruntun_dibatasi(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'kasir@resper.test']);

        $this->post(route('password.email'), ['email' => 'kasir@resper.test'])->assertSessionHas('success');
        $this->post(route('password.email'), ['email' => 'kasir@resper.test'])->assertSessionHasErrors('email');

        Notification::assertCount(1);
    }

    public function test_halaman_reset_password_menampilkan_form_dengan_email_terisi(): void
    {
        $this->get(route('password.reset', ['token' => 'token-contoh', 'email' => 'kasir@resper.test']))
            ->assertOk()
            ->assertSee('token-contoh')
            ->assertSee('kasir@resper.test');
    }

    public function test_password_diperbarui_lewat_tautan_reset(): void
    {
        $user = User::factory()->create(['email' => 'kasir@resper.test']);
        $user->forceFill(['failed_login_attempts' => 3])->save();
        $rememberLama = $user->remember_token;
        $token = Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'kasir@resper.test',
            'password' => 'passwordbaru123',
            'password_confirmation' => 'passwordbaru123',
        ])->assertRedirect(route('login'))->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue(Hash::check('passwordbaru123', $user->password));
        $this->assertSame(0, $user->failed_login_attempts);
        $this->assertNotSame($rememberLama, $user->remember_token);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'kasir@resper.test']);
        $this->assertGuest();

        // Password baru langsung bisa dipakai login
        $this->post(route('login.store'), ['email' => 'kasir@resper.test', 'password' => 'passwordbaru123'])
            ->assertRedirect(route('dashboard'));
    }

    public function test_token_salah_ditolak(): void
    {
        $user = User::factory()->create(['email' => 'kasir@resper.test']);
        Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => 'token-palsu',
            'email' => 'kasir@resper.test',
            'password' => 'passwordbaru123',
            'password_confirmation' => 'passwordbaru123',
        ])->assertSessionHasErrors('email');

        $this->assertFalse(Hash::check('passwordbaru123', $user->fresh()->password));
    }

    public function test_token_kedaluwarsa_ditolak(): void
    {
        $user = User::factory()->create(['email' => 'kasir@resper.test']);
        $token = Password::createToken($user);

        $this->travel(61)->minutes();

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'kasir@resper.test',
            'password' => 'passwordbaru123',
            'password_confirmation' => 'passwordbaru123',
        ])->assertSessionHasErrors('email');

        $this->assertFalse(Hash::check('passwordbaru123', $user->fresh()->password));
    }

    public function test_password_baru_harus_memenuhi_aturan(): void
    {
        $user = User::factory()->create(['email' => 'kasir@resper.test']);
        $token = Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'kasir@resper.test',
            'password' => 'pendek',
            'password_confirmation' => 'beda',
        ])->assertSessionHasErrors('password');
    }

    public function test_reset_password_tidak_membuka_blokir_akun(): void
    {
        $user = User::factory()->create(['email' => 'kasir@resper.test']);
        $user->forceFill([
            'account_status' => AccountStatus::Blocked,
            'failed_login_attempts' => User::MAX_FAILED_LOGIN,
        ])->save();
        $token = Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'kasir@resper.test',
            'password' => 'passwordbaru123',
            'password_confirmation' => 'passwordbaru123',
        ])->assertRedirect(route('login'));

        $user->refresh();
        $this->assertTrue(Hash::check('passwordbaru123', $user->password));
        $this->assertSame(AccountStatus::Blocked, $user->account_status);

        $this->post(route('login.store'), ['email' => 'kasir@resper.test', 'password' => 'passwordbaru123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_reset_password_mengaktifkan_akun_yang_belum_aktif(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'baru@resper.test']);
        $token = Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'baru@resper.test',
            'password' => 'passwordbaru123',
            'password_confirmation' => 'passwordbaru123',
        ])->assertRedirect(route('login'));

        $this->assertTrue($user->fresh()->isActivated());

        $this->post(route('login.store'), ['email' => 'baru@resper.test', 'password' => 'passwordbaru123'])
            ->assertRedirect(route('dashboard'));
    }
}
