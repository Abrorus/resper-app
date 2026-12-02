<?php

use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\RegisterOtpController;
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

    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])
        ->middleware('throttle:6,1')->name('register.store');

    // Verifikasi OTP registrasi (use case Register Account)
    Route::get('/register/verify-otp', [RegisterOtpController::class, 'create'])->name('register.otp');
    Route::post('/register/verify-otp', [RegisterOtpController::class, 'store'])
        ->middleware('throttle:10,1')->name('register.otp.verify');
    Route::post('/register/resend-otp', [RegisterOtpController::class, 'resend'])
        ->middleware('throttle:6,1')->name('register.otp.resend');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');
