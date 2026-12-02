<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

/**
 * Use case Akun "Login", alternate flow "Lupa Password" (CDR 1.1.2).
 * Langkah 1: User memasukkan email terdaftar, sistem mengirim tautan reset ke email tersebut.
 */
class ForgotPasswordController extends Controller
{
    /** Pesan sama untuk email terdaftar maupun tidak, supaya daftar email user tidak bisa ditebak. */
    private const PESAN_TERKIRIM = 'Jika email tersebut terdaftar, tautan reset password sudah dikirim. Silakan cek kotak masuk Anda.';

    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        $status = Password::sendResetLink($request->only('email'));

        if ($status === Password::RESET_THROTTLED) {
            return back()
                ->withErrors(['email' => 'Tunggu sebentar sebelum meminta tautan reset lagi.'])
                ->onlyInput('email');
        }

        // RESET_LINK_SENT dan INVALID_USER sengaja diberi respons yang sama
        return back()->with('success', self::PESAN_TERKIRIM);
    }
}
