<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class RolePermissions
{
    public const MAP = [
        // Modul Akun
        'kelola-role' => [UserRole::Manager],                       // akun.role.*
        'kelola-pengguna' => [UserRole::Manager],                   // akun.users.*

        // Modul Inventaris
        'kelola-inventaris' => [UserRole::Manager],                 // inventory.*

        // Modul Staff
        'kelola-staf' => [UserRole::Manager],                       // staff.index
        'lihat-jadwal' => [UserRole::Manager, UserRole::Staff, UserRole::Cashier], // staff.schedule
        'kelola-jadwal' => [UserRole::Manager],                     // tombol Add Schedule

        // Modul Pemesanan dijalankan Kasir sesuai SRS. Manajer tidak ikut supaya pencatatan pesanan
        // terpisah dari koreksi transaksi (koreksi-transaksi).
        'kelola-pesanan' => [UserRole::Cashier],                    // order.pesanan, order.delivery, order.store/process/simulate/destroy
        'kelola-menu' => [UserRole::Manager],                       // order.menu.* (hanya Manajer yang boleh tambah/ubah/hapus menu & harga)

        // Modul Keuangan
        'lihat-laporan-keuangan' => [UserRole::Manager],            // finance.report (Keuangan-3)
        'koreksi-transaksi' => [UserRole::Manager],                 // Keuangan-4
        'catat-transaksi' => [UserRole::Cashier],                   // Keuangan-1 dan 2 (Transaksi Penjualan dan Pengeluaran)
    ];

    public static function register(): void
    {
        foreach (self::MAP as $ability => $roles) {
            Gate::define(
                $ability,
                fn (User $user): bool => $user->isActive() && $user->hasRole(...$roles)
            );
        }
    }
}