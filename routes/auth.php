<?php

use App\Http\Controllers\Auth\AccountActivationController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\ResetPasswordController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    // Lupa Password (alternate flow use case Login). Nama route mengikuti konvensi Laravel
    // karena tautan di email reset dibuat dari route('password.reset').
    Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])
        ->middleware('throttle:6,1')->name('password.email');

    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'store'])
        ->middleware('throttle:6,1')->name('password.update');
});

// Aktivasi akun: tautan dikirim ke email saat Manajer menambah karyawan di Data Karyawan.
// Registrasi publik dihapus, semua akun dibuat oleh Manajer.
// Sengaja tidak memakai middleware guest: kalau browser masih login sebagai akun lain (misalnya Manajer
// yang baru membuat akun), halaman menjelaskannya dan meminta keluar dulu, bukan diam-diam membuka dashboard.
Route::get('/aktivasi-akun/{token}', [AccountActivationController::class, 'create'])
    ->middleware('throttle:20,1')->name('activation.show');
Route::post('/aktivasi-akun', [AccountActivationController::class, 'store'])
    ->middleware('throttle:6,1')->name('activation.store');
Route::post('/aktivasi-akun/{token}/keluar', [AccountActivationController::class, 'logout'])
    ->middleware(['auth', 'throttle:6,1'])->name('activation.logout');

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');
