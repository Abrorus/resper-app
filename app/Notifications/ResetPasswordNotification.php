<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Email berisi tautan reset password (use case Login, alternate flow "Lupa Password").
 * Turunan dari notifikasi bawaan Laravel, hanya isi email yang diganti ke Bahasa Indonesia.
 */
class ResetPasswordNotification extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $menit = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Reset Password Akun RESPER')
            ->greeting('Halo, '.$notifiable->name.'!')
            ->line('Kami menerima permintaan untuk mengatur ulang password akun RESPER Anda.')
            ->action('Atur Password Baru', $this->resetUrl($notifiable))
            ->line("Tautan ini hanya berlaku selama {$menit} menit.")
            ->line('Jika Anda tidak merasa meminta reset password, abaikan email ini. Password Anda tidak akan berubah.')
            ->salutation('Salam, Tim RESPER');
    }
}
