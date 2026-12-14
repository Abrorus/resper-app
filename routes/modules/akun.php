<?php

use App\Http\Controllers\Akun\ProfileController;
use Illuminate\Support\Facades\Route;

// Profil akun sendiri, untuk semua role. Nama route akun.index dipertahankan karena dipakai sidebar.
Route::get('/akun', [ProfileController::class, 'edit'])->name('akun.index');
Route::put('/akun/profil', [ProfileController::class, 'update'])
    ->middleware('throttle:10,1')->name('akun.profile.update');
Route::put('/akun/password', [ProfileController::class, 'updatePassword'])
    ->middleware('throttle:6,1')->name('akun.password.update');

// Akun pegawai (tambah, hak akses, status, aktivasi) dikelola Manajer di Data Karyawan (routes/modules/staff.php)
