<?php

namespace App\Notifications;

use App\Support\RegistrationOtp;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email berisi kode OTP verifikasi registrasi (use case "Register Account", CDR 1.1.1).
 * Dikirim langsung (tidak lewat antrean) supaya kode tiba tanpa perlu menjalankan queue worker.
 */
class RegisterOtpNotification extends Notification
{
    public function __construct(
        #[\SensitiveParameter] public readonly string $code,
        public readonly string $name,
    ) {
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Kode OTP Registrasi RESPER')
            ->greeting('Halo, '.$this->name.'!')
            ->line('Gunakan kode berikut untuk menyelesaikan pendaftaran akun RESPER Anda:')
            ->line('# '.$this->code)
            ->line('Kode ini hanya berlaku selama '.RegistrationOtp::EXPIRE_MINUTES.' menit. Jangan berikan kode ini kepada siapa pun.')
            ->line('Jika Anda tidak merasa mendaftar di RESPER, abaikan email ini.')
            ->salutation('Salam, Tim RESPER');
    }
}
