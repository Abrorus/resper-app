<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email berisi tautan aktivasi akun yang dibuat Manajer di Kelola Pengguna.
 * Pegawai membuka tautan ini untuk mengatur password pertamanya.
 * Dikirim langsung (tidak lewat antrean) supaya tidak perlu menjalankan queue worker.
 */
class AccountActivationNotification extends Notification
{
    public function __construct(#[\SensitiveParameter] public readonly string $token) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function activationUrl(object $notifiable): string
    {
        return route('activation.show', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $jam = intdiv((int) config('auth.passwords.'.User::ACTIVATION_BROKER.'.expire'), 60);

        return (new MailMessage)
            ->subject('Aktivasi Akun RESPER')
            ->greeting('Halo, '.$notifiable->name.'!')
            ->line('Manajer telah membuatkan akun RESPER untuk Anda dengan role '.$notifiable->role->label().'.')
            ->line('Tekan tombol di bawah untuk mengaktifkan akun dan membuat password Anda sendiri.')
            ->action('Aktifkan Akun', $this->activationUrl($notifiable))
            ->line("Tautan ini hanya berlaku selama {$jam} jam dan hanya bisa dipakai sekali. Jika sudah kedaluwarsa, hubungi Manajer untuk mengirim ulang tautan aktivasi.")
            ->line('Jika Anda tidak merasa bekerja di restoran ini, abaikan email ini.')
            ->salutation('Salam, Tim RESPER');
    }
}
