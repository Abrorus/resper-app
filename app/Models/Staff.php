<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Staff extends Model
{
    protected $table = 'staff';

    // user_id sengaja tidak dimasukkan ke fillable, diisi eksplisit oleh StaffAccountService
    protected $fillable = [
        'staff_id',
        'name',
        'position',
        'contact',
        'start_date',
    ];

    protected $casts = [
        'start_date' => 'date',
    ];

    // Akun login milik staf ini (null kalau staf belum punya akun)
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Status akun untuk tabel Data Karyawan: none, pending (belum aktif), active, blocked, inactive. */
    public function accountState(): string
    {
        return match (true) {
            $this->user === null => 'none',
            ! $this->user->isActive() => $this->user->account_status->value,
            ! $this->user->isActivated() => 'pending',
            default => 'active',
        };
    }

    // Relasi satu Staff memiliki banyak jadwal kerja
    public function schedules(): HasMany
    {
        return $this->hasMany(StaffSchedule::class, 'staff_id');
    }
}
