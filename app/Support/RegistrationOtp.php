<?php

namespace App\Support;

use App\Notifications\RegisterOtpNotification;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

/**
 * Menyimpan data registrasi yang menunggu verifikasi OTP (use case "Register Account", CDR 1.1.1).
 *
 * Sesuai CDR, akun baru baru disimpan ke database setelah OTP benar. Sampai saat itu data pendaftaran
 * (password sudah di-hash) dan hash kode OTP disimpan di session, jadi tidak perlu tabel tambahan.
 */
class RegistrationOtp
{
    /** Masa berlaku kode OTP (CDR: 5 menit). */
    public const EXPIRE_MINUTES = 5;

    /** Batas salah memasukkan kode sebelum kode dibatalkan dan harus kirim ulang. */
    public const MAX_ATTEMPTS = 5;

    /** Jeda minimal antar pengiriman kode, supaya tombol "Kirim Ulang" tidak dipakai untuk spam email. */
    public const RESEND_COOLDOWN_SECONDS = 60;

    public const VERIFIED = 'verified';
    public const INVALID = 'invalid';
    public const EXPIRED = 'expired';
    public const TOO_MANY_ATTEMPTS = 'too_many_attempts';

    private const SESSION_KEY = 'register_otp';

    public function __construct(private Session $session)
    {
    }

    /**
     * Simpan data registrasi yang sudah lolos validasi, lalu kirim kode OTP ke emailnya.
     *
     * @param  array{name: string, email: string, phone: string, password: string}  $data
     */
    public function start(array $data): void
    {
        $data['password'] = Hash::make($data['password']);

        $this->session->put(self::SESSION_KEY, ['data' => $data]);

        try {
            $this->issue();
        } catch (\Throwable $e) {
            // Jangan tinggalkan data pendaftaran kalau emailnya gagal terkirim
            $this->clear();

            throw $e;
        }
    }

    /** Buat kode OTP baru, kirim ke email pendaftar, dan reset waktu kedaluwarsa serta hitungan salah. */
    public function issue(): void
    {
        $pending = $this->pending();
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        Notification::route('mail', $pending['data']['email'])
            ->notify(new RegisterOtpNotification($code, $pending['data']['name']));

        $this->session->put(self::SESSION_KEY, [
            'data' => $pending['data'],
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::EXPIRE_MINUTES)->getTimestamp(),
            'sent_at' => now()->getTimestamp(),
            'attempts' => 0,
        ]);
    }

    public function verify(string $code): string
    {
        $pending = $this->pending();

        if ($pending['attempts'] >= self::MAX_ATTEMPTS) {
            return self::TOO_MANY_ATTEMPTS;
        }

        if (now()->getTimestamp() > $pending['expires_at']) {
            return self::EXPIRED;
        }

        if (! Hash::check($code, $pending['code_hash'])) {
            $pending['attempts']++;
            $this->session->put(self::SESSION_KEY, $pending);

            return $pending['attempts'] >= self::MAX_ATTEMPTS ? self::TOO_MANY_ATTEMPTS : self::INVALID;
        }

        return self::VERIFIED;
    }

    public function hasPending(): bool
    {
        return isset($this->session->get(self::SESSION_KEY)['code_hash']);
    }

    /** @return array{name: string, email: string, phone: string, password: string} */
    public function data(): array
    {
        return $this->pending()['data'];
    }

    /** Sisa detik sebelum "Kirim Ulang" boleh dipakai lagi (0 berarti boleh). */
    public function resendAvailableIn(): int
    {
        $sentAt = $this->pending()['sent_at'];

        return max(0, $sentAt + self::RESEND_COOLDOWN_SECONDS - now()->getTimestamp());
    }

    public function clear(): void
    {
        $this->session->forget(self::SESSION_KEY);
    }

    private function pending(): array
    {
        return $this->session->get(self::SESSION_KEY);
    }
}
