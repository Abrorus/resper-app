<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\RegisterOtpNotification;
use App\Support\RegistrationOtp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Halaman Verifikasi OTP pada use case "Register Account" (CDR 1.1.1).
 */
class RegisterOtpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    private function daftar(string $email = 'baru@resper.test'): void
    {
        $this->post(route('register.store'), [
            'name' => 'Pengguna Baru',
            'email' => $email,
            'phone' => '081234567890',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ]);
    }

    /** Kode OTP dari email yang paling akhir dikirim. */
    private function kodeTerakhir(): string
    {
        $code = null;
        Notification::assertSentOnDemand(RegisterOtpNotification::class, function ($notification) use (&$code) {
            $code = $notification->code;

            return true;
        });

        return $code;
    }

    private function kodeSalah(string $benar): string
    {
        return $benar === '000000' ? '111111' : '000000';
    }

    public function test_halaman_verifikasi_menampilkan_email_tujuan(): void
    {
        $this->daftar();

        $this->get(route('register.otp'))
            ->assertOk()
            ->assertSee('Verifikasi OTP')
            ->assertSee('baru@resper.test')
            ->assertSee('Kirim Ulang');
    }

    public function test_halaman_verifikasi_tanpa_pendaftaran_dialihkan_ke_register(): void
    {
        $this->get(route('register.otp'))->assertRedirect(route('register'));
        $this->post(route('register.otp.verify'), ['otp' => '123456'])->assertRedirect(route('register'));
        $this->post(route('register.otp.resend'))->assertRedirect(route('register'));
    }

    public function test_email_otp_berisi_kode(): void
    {
        $this->daftar();
        $code = $this->kodeTerakhir();

        $mail = (new RegisterOtpNotification($code, 'Pengguna Baru'))->toMail(new \stdClass);

        $this->assertSame('Kode OTP Registrasi RESPER', $mail->subject);
        $this->assertStringContainsString($code, implode(' ', $mail->introLines));
    }

    public function test_kode_otp_salah_menampilkan_peringatan_dan_tidak_menyimpan_akun(): void
    {
        $this->daftar();

        $this->from(route('register.otp'))
            ->post(route('register.otp.verify'), ['otp' => $this->kodeSalah($this->kodeTerakhir())])
            ->assertRedirect(route('register.otp'))
            ->assertSessionHasErrors(['otp' => 'Kode OTP salah.']);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_format_kode_otp_divalidasi(): void
    {
        $this->daftar();

        $this->post(route('register.otp.verify'), ['otp' => 'abc'])->assertSessionHasErrors('otp');
        $this->post(route('register.otp.verify'), ['otp' => ''])->assertSessionHasErrors('otp');
    }

    public function test_kode_otp_kedaluwarsa_setelah_5_menit(): void
    {
        $this->daftar();
        $code = $this->kodeTerakhir();

        $this->travel(RegistrationOtp::EXPIRE_MINUTES)->minutes();
        $this->travel(1)->seconds();

        $this->post(route('register.otp.verify'), ['otp' => $code])->assertSessionHasErrors('otp');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_kirim_ulang_mengirim_kode_baru_dan_mereset_waktu_kedaluwarsa(): void
    {
        $this->daftar();
        $kodeLama = $this->kodeTerakhir();

        $this->travel(RegistrationOtp::EXPIRE_MINUTES + 1)->minutes();

        $this->from(route('register.otp'))
            ->post(route('register.otp.resend'))
            ->assertRedirect(route('register.otp'))
            ->assertSessionHas('success');

        Notification::assertSentOnDemandTimes(RegisterOtpNotification::class, 2);
        $kodeBaru = $this->kodeTerakhir();

        // Kode lama tidak berlaku lagi (kecuali kebetulan sama persis)
        if ($kodeLama !== $kodeBaru) {
            $this->post(route('register.otp.verify'), ['otp' => $kodeLama])->assertSessionHasErrors('otp');
        }

        $this->post(route('register.otp.verify'), ['otp' => $kodeBaru])->assertRedirect(route('login'));
        $this->assertDatabaseHas('users', ['email' => 'baru@resper.test']);
    }

    public function test_kirim_ulang_dibatasi_jeda_waktu(): void
    {
        $this->daftar();

        $this->post(route('register.otp.resend'))->assertSessionHasErrors('otp');
        Notification::assertSentOnDemandTimes(RegisterOtpNotification::class, 1);

        $this->travel(RegistrationOtp::RESEND_COOLDOWN_SECONDS)->seconds();

        $this->post(route('register.otp.resend'))->assertSessionHasNoErrors();
        Notification::assertSentOnDemandTimes(RegisterOtpNotification::class, 2);
    }

    public function test_terlalu_banyak_salah_membatalkan_kode(): void
    {
        $this->daftar();
        $code = $this->kodeTerakhir();

        for ($i = 0; $i < RegistrationOtp::MAX_ATTEMPTS; $i++) {
            $this->post(route('register.otp.verify'), ['otp' => $this->kodeSalah($code)]);
        }

        // Kode yang benar pun ditolak sampai user menekan "Kirim Ulang"
        $this->post(route('register.otp.verify'), ['otp' => $code])->assertSessionHasErrors('otp');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_email_yang_keburu_terdaftar_ditolak_saat_verifikasi(): void
    {
        $this->daftar();
        $code = $this->kodeTerakhir();

        User::factory()->create(['email' => 'baru@resper.test']);

        $this->post(route('register.otp.verify'), ['otp' => $code])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors('email');

        $this->assertDatabaseCount('users', 1);
        $this->get(route('register.otp'))->assertRedirect(route('register'));
    }

    public function test_akun_hasil_registrasi_bisa_login(): void
    {
        $this->daftar();

        $this->post(route('register.otp.verify'), ['otp' => $this->kodeTerakhir()]);

        $this->post(route('login.store'), ['email' => 'baru@resper.test', 'password' => 'rahasia123'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
    }

    public function test_pengiriman_email_gagal_tidak_meninggalkan_pendaftaran(): void
    {
        Notification::swap(new class extends \Illuminate\Support\Testing\Fakes\NotificationFake
        {
            public function sendNow($notifiables, $notification, ?array $channels = null)
            {
                throw new \RuntimeException('SMTP mati');
            }
        });

        $this->from(route('register'))
            ->post(route('register.store'), [
                'name' => 'Pengguna Baru',
                'email' => 'baru@resper.test',
                'phone' => '081234567890',
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia123',
            ])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors('email');

        $this->get(route('register.otp'))->assertRedirect(route('register'));
    }
}
