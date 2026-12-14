<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Notifications\AccountActivationNotification;
use App\Notifications\ResetPasswordNotification;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Password;

// role, account_status, dan failed_login_attempts SENGAJA tidak dimasukkan ke Fillable
#[Fillable(['name', 'email', 'phone', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Batas salah password sebelum akun diblokir (use case Login). */
    public const MAX_FAILED_LOGIN = 5;

    /** Password broker untuk tautan aktivasi akun (config/auth.php, passwords.activations). */
    public const ACTIVATION_BROKER = 'activations';

    protected $attributes = [
        'role' => UserRole::Staff->value,
        'account_status' => AccountStatus::Active->value,
        'failed_login_attempts' => 0,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'account_status' => AccountStatus::class,
        ];
    }

    /** Data staf yang terhubung ke akun ini (lewat staff.user_id), null kalau tidak ada. */
    public function staff(): HasOne
    {
        return $this->hasOne(Staff::class);
    }

    public function hasRole(UserRole ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isManager(): bool
    {
        return $this->role === UserRole::Manager;
    }

    public function isCashier(): bool
    {
        return $this->role === UserRole::Cashier;
    }

    public function isStaff(): bool
    {
        return $this->role === UserRole::Staff;
    }

    public function isActive(): bool
    {
        return $this->account_status === AccountStatus::Active;
    }

    /**
     * Akun dibuat Manajer dengan email_verified_at null. Kolom ini baru diisi setelah pegawai
     * mengatur password lewat tautan aktivasi (atau Lupa Password), jadi null berarti "Belum aktif".
     */
    public function isActivated(): bool
    {
        return $this->email_verified_at !== null;
    }

    /** Buat token aktivasi baru (token lama otomatis tidak berlaku) lalu kirim tautannya ke email. */
    public function sendActivationNotification(): void
    {
        $token = Password::broker(self::ACTIVATION_BROKER)->createToken($this);

        $this->notify(new AccountActivationNotification($token));
    }

    public function scopeRole(Builder $query, UserRole $role): Builder
    {
        return $query->where('role', $role->value);
    }

    /** Kirim tautan reset password dengan email berbahasa Indonesia (alternate flow "Lupa Password"). */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }
}
