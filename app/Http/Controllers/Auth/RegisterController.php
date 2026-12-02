<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\RegistrationOtp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Use case Akun "Register Account" (CDR 1.1.1).
 * Langkah 1: validasi data lalu kirim kode OTP ke email. Akun baru disimpan setelah OTP diverifikasi
 * di RegisterOtpController, dengan role Staff dan status aktif.
 */
class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request, RegistrationOtp $otp): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9]{8,15}$/'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar.',
            'phone.required' => 'Nomor telepon wajib diisi.',
            'phone.regex' => 'Nomor telepon hanya boleh angka (8-15 digit), boleh diawali +.',
            'password.required' => 'Password wajib diisi.',
            'password.confirmed' => 'Konfirmasi password tidak sama.',
            'password.min' => 'Password minimal 8 karakter.',
        ]);

        try {
            $otp->start($data);
        } catch (\Throwable $e) {
            report($e);

            return back()
                ->withErrors(['email' => 'Kode OTP gagal dikirim ke email. Periksa alamat email atau coba lagi beberapa saat lagi.'])
                ->withInput($request->except('password', 'password_confirmation'));
        }

        return redirect()->route('register.otp')
            ->with('success', 'Kode OTP sudah dikirim ke email Anda.');
    }
}
