<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountActivationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Registrasi publik dihapus. Akun dibuat Manajer, lalu pegawai mengaktifkannya lewat tautan di email.
 */
class AccountActivationTest extends TestCase
{
    use RefreshDatabase;

    private const PESAN_TIDAK_VALID = 'Tautan aktivasi ini tidak valid';

    /** Akun seperti yang dibuat Manajer: password acak, belum aktif. */
    private function akunBaru(): User
    {
        return User::factory()->unverified()->staff()->create([
            'name' => 'Pegawai Baru',
            'email' => 'pegawai@resper.test',
            'password' => Hash::make(Str::random(64)),
        ]);
    }

    private function tokenAktivasi(User $user): string
    {
        return Password::broker(User::ACTIVATION_BROKER)->createToken($user);
    }

    private function aktifkan(string $token, array $override = [])
    {
        return $this->post(route('activation.store'), array_merge([
            'token' => $token,
            'email' => 'pegawai@resper.test',
            'password' => 'passwordku123',
            'password_confirmation' => 'passwordku123',
        ], $override));
    }

    public function test_halaman_register_sudah_dihapus(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
        $this->get('/register/verify-otp')->assertNotFound();
        $this->get(route('login'))->assertOk()->assertDontSee('Sign Up');
    }

    public function test_halaman_aktivasi_menampilkan_form_untuk_tautan_valid(): void
    {
        $user = $this->akunBaru();
        $token = $this->tokenAktivasi($user);

        $this->get(route('activation.show', ['token' => $token, 'email' => $user->email]))
            ->assertOk()
            ->assertSee('Aktivasi akun')
            ->assertSee('pegawai@resper.test')
            ->assertSee('name="password_confirmation"', false);
    }

    public function test_aktivasi_berhasil_mengatur_password_dan_mengaktifkan_akun(): void
    {
        $user = $this->akunBaru();
        $token = $this->tokenAktivasi($user);

        $this->aktifkan($token)
            ->assertRedirect(route('login'))
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue($user->isActivated());
        $this->assertTrue(Hash::check('passwordku123', $user->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'pegawai@resper.test']);
        $this->assertGuest();

        $this->post(route('login.store'), ['email' => 'pegawai@resper.test', 'password' => 'passwordku123'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_tautan_tidak_bisa_dipakai_dua_kali(): void
    {
        $user = $this->akunBaru();
        $token = $this->tokenAktivasi($user);
        $this->aktifkan($token);

        $this->get(route('activation.show', ['token' => $token, 'email' => $user->email]))
            ->assertOk()->assertSee(self::PESAN_TIDAK_VALID)->assertSee('Hubungi Manajer');

        $this->aktifkan($token, ['password' => 'gantilagi123', 'password_confirmation' => 'gantilagi123']);
        $this->assertTrue(Hash::check('passwordku123', $user->fresh()->password));
    }

    public function test_tautan_salah_ditolak_dengan_pesan_jelas(): void
    {
        $user = $this->akunBaru();
        $this->tokenAktivasi($user);

        $this->get(route('activation.show', ['token' => 'token-palsu', 'email' => $user->email]))
            ->assertOk()->assertSee(self::PESAN_TIDAK_VALID)->assertDontSee('name="password"', false);

        $this->get(route('activation.show', ['token' => 'token-palsu']))
            ->assertOk()->assertSee(self::PESAN_TIDAK_VALID);

        $this->aktifkan('token-palsu')
            ->assertRedirect(route('activation.show', ['token' => 'token-palsu', 'email' => 'pegawai@resper.test']));
        $this->assertFalse($user->fresh()->isActivated());
    }

    public function test_tautan_berlaku_24_jam(): void
    {
        $user = $this->akunBaru();
        $token = $this->tokenAktivasi($user);

        $this->travel(23)->hours();
        $this->get(route('activation.show', ['token' => $token, 'email' => $user->email]))
            ->assertOk()->assertDontSee(self::PESAN_TIDAK_VALID);

        $this->travel(2)->hours();
        $this->get(route('activation.show', ['token' => $token, 'email' => $user->email]))
            ->assertOk()->assertSee(self::PESAN_TIDAK_VALID);

        $this->aktifkan($token);
        $this->assertFalse($user->fresh()->isActivated());
    }

    public function test_tautan_lama_tidak_berlaku_setelah_kirim_ulang(): void
    {
        Notification::fake();
        $user = $this->akunBaru();
        $tokenLama = $this->tokenAktivasi($user);

        $user->sendActivationNotification();

        $this->get(route('activation.show', ['token' => $tokenLama, 'email' => $user->email]))
            ->assertSee(self::PESAN_TIDAK_VALID);

        Notification::assertSentTo($user, AccountActivationNotification::class, function ($notification) use ($user) {
            $this->get($notification->activationUrl($user))->assertOk()->assertDontSee(self::PESAN_TIDAK_VALID);

            return true;
        });
    }

    public function test_akun_yang_sudah_aktif_tidak_bisa_memakai_halaman_aktivasi(): void
    {
        $user = User::factory()->create(['email' => 'pegawai@resper.test', 'password' => 'passwordlama1']);
        $token = $this->tokenAktivasi($user);

        $this->get(route('activation.show', ['token' => $token, 'email' => $user->email]))
            ->assertSee(self::PESAN_TIDAK_VALID);

        $this->aktifkan($token);
        $this->assertTrue(Hash::check('passwordlama1', $user->fresh()->password));
    }

    public function test_password_aktivasi_divalidasi(): void
    {
        $user = $this->akunBaru();
        $token = $this->tokenAktivasi($user);

        $this->aktifkan($token, ['password' => 'pendek', 'password_confirmation' => 'pendek'])
            ->assertSessionHasErrors(['password' => 'Password minimal 8 karakter.']);
        $this->aktifkan($token, ['password_confirmation' => 'berbeda12345'])
            ->assertSessionHasErrors(['password' => 'Konfirmasi password tidak sama.']);

        $this->assertFalse($user->fresh()->isActivated());
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'pegawai@resper.test']);
    }

    public function test_akun_belum_aktif_tidak_bisa_login(): void
    {
        $this->akunBaru();

        $this->from(route('login'))
            ->post(route('login.store'), ['email' => 'pegawai@resper.test', 'password' => 'apa-saja-123'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Akun belum diaktifkan, cek email aktivasi atau hubungi Manajer.']);

        $this->assertGuest();
        $this->assertSame(0, User::where('email', 'pegawai@resper.test')->value('failed_login_attempts'));
    }

    public function test_manajer_yang_masih_login_tidak_dialihkan_ke_dashboard_saat_membuka_tautan(): void
    {
        $manajer = User::factory()->manager()->create(['name' => 'Bu Manajer']);
        $user = $this->akunBaru();
        $token = $this->tokenAktivasi($user);
        $url = route('activation.show', ['token' => $token, 'email' => $user->email]);

        // Bug sebelumnya: middleware guest mengalihkan diam-diam ke dashboard Manajer
        $this->actingAs($manajer)->get($url)
            ->assertOk()
            ->assertSee('sedang masuk sebagai')
            ->assertSee('Bu Manajer')
            ->assertSee('pegawai@resper.test')
            ->assertDontSee('name="password"', false);

        // Mengirim form aktivasi sambil login sebagai Manajer juga tidak memproses apa pun
        $this->aktifkan($token)->assertRedirect($url);
        $this->assertFalse($user->fresh()->isActivated());
        $this->assertAuthenticatedAs($manajer);
    }

    public function test_keluar_lalu_melanjutkan_aktivasi(): void
    {
        $manajer = User::factory()->manager()->create();
        $user = $this->akunBaru();
        $token = $this->tokenAktivasi($user);
        $url = route('activation.show', ['token' => $token, 'email' => $user->email]);

        $this->actingAs($manajer)
            ->post(route('activation.logout', $token), ['email' => $user->email])
            ->assertRedirect($url);
        $this->assertGuest();

        $this->get($url)->assertOk()->assertSee('name="password"', false);

        $this->aktifkan($token)->assertRedirect(route('login'));
        $this->assertTrue($user->fresh()->isActivated());
        // Manajer tidak ikut terpengaruh
        $this->assertTrue($manajer->fresh()->isActivated());
    }
}
