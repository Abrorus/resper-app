<?php

namespace App\Enums;

enum AccountStatus: string
{
    case Active = 'active';
    case Blocked = 'blocked';
    // Dinonaktifkan Manajer (misalnya staf sudah keluar). User tidak dihapus supaya riwayat transaksinya tetap punya pencatat.
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Aktif',
            self::Blocked => 'Diblokir',
            self::Inactive => 'Nonaktif',
        };
    }

    /** Pesan di halaman login untuk akun yang tidak boleh masuk. */
    public function loginMessage(): ?string
    {
        return match ($this) {
            self::Active => null,
            self::Blocked => 'Akun Anda diblokir sementara. Hubungi manajer.',
            self::Inactive => 'Akun Anda sudah dinonaktifkan. Hubungi manajer.',
        };
    }
}
