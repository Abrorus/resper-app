<?php

use App\Http\Controllers\Akun\ProfileController;
use App\Http\Controllers\Akun\UserController;
use App\Http\Controllers\Akun\UserRoleController;
use Illuminate\Support\Facades\Route;

// Profil akun sendiri, untuk semua role. Nama route akun.index dipertahankan karena dipakai sidebar.
Route::get('/akun', [ProfileController::class, 'edit'])->name('akun.index');
Route::put('/akun/profil', [ProfileController::class, 'update'])
    ->middleware('throttle:10,1')->name('akun.profile.update');
Route::put('/akun/password', [ProfileController::class, 'updatePassword'])
    ->middleware('throttle:6,1')->name('akun.password.update');

// CRUD pengguna, khusus manajer
Route::middleware('can:kelola-pengguna')->group(function () {
    Route::get('/akun/pengguna', [UserController::class, 'index'])->name('akun.users.index');
    Route::post('/akun/pengguna', [UserController::class, 'store'])->name('akun.users.store');
    Route::put('/akun/pengguna/{user}', [UserController::class, 'update'])->name('akun.users.update');
    Route::delete('/akun/pengguna/{user}', [UserController::class, 'destroy'])->name('akun.users.destroy');
    Route::post('/akun/pengguna/{user}/aktivasi', [UserController::class, 'resendActivation'])
        ->middleware('throttle:6,1')->name('akun.users.activation.resend');
});

Route::middleware('can:kelola-role')->group(function () {
    Route::get('/akun/role', [UserRoleController::class, 'index'])->name('akun.role.index');
    Route::patch('/akun/role/{user}', [UserRoleController::class, 'update'])->name('akun.role.update');
});
