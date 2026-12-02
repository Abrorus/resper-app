<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\RegistrationOtp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Use case Akun "Register Account" (CDR 1.1.1), halaman Verifikasi OTP.
 * Basic flow: kode benar -> akun disimpan -> diarahkan ke Login dengan notifikasi registrasi berhasil.
 * Alternate flow: "Kode OTP salah", dan kode expired/tidak diterima -> "Kirim Ulang".
 */
class RegisterOtpController extends Controller
{
    public function __construct(private RegistrationOtp $otp)
    {
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->otp->hasPending()) {
            return redirect()->route('register');
        }

        return view('auth.verify-otp', [
            'email' => $this->otp->data()['email'],
            'resendIn' => $this->otp->resendAvailableIn(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (! $this->otp->hasPending()) {
            return redirect()->route('register');
        }

        $request->validate([
            'otp' => ['required', 'digits:6'],
        ], [
            'otp.required' => 'Kode OTP wajib diisi.',
            'otp.digits' => 'Kode OTP terdiri dari 6 angka.',
        ]);

        $pesanGagal = match ($this->otp->verify($request->input('otp'))) {
            RegistrationOtp::INVALID => 'Kode OTP salah.',
            RegistrationOtp::EXPIRED => 'Kode OTP sudah kedaluwarsa. Tekan "Kirim Ulang" untuk mendapatkan kode baru.',
            RegistrationOtp::TOO_MANY_ATTEMPTS => 'Terlalu banyak percobaan salah. Tekan "Kirim Ulang" untuk mendapatkan kode baru.',
            default => null,
        };

        if ($pesanGagal) {
            return back()->withErrors(['otp' => $pesanGagal]);
        }

        $data = $this->otp->data();

        // Email bisa saja sudah dipakai orang lain selama menunggu OTP
        if (User::where('email', $data['email'])->exists()) {
            $this->otp->clear();

            return redirect()->route('register')
                ->withErrors(['email' => 'Email sudah terdaftar.'])
                ->withInput(['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone']]);
        }

        // role, account_status, dan failed_login_attempts memakai nilai default dari model (Staff, aktif, 0).
        // Password di session sudah berupa hash, cast 'hashed' di model tidak meng-hash ulang.
        $user = User::create($data);
        // Email sudah terbukti milik pendaftar karena kode OTP diterima di email tersebut
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->otp->clear();

        return redirect()->route('login')
            ->with('success', 'Registrasi berhasil. Silakan masuk dengan akun Anda.');
    }

    public function resend(): RedirectResponse
    {
        if (! $this->otp->hasPending()) {
            return redirect()->route('register');
        }

        $tunggu = $this->otp->resendAvailableIn();

        if ($tunggu > 0) {
            return back()->withErrors(['otp' => "Tunggu {$tunggu} detik sebelum meminta kode baru."]);
        }

        try {
            $this->otp->issue();
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['otp' => 'Kode OTP gagal dikirim. Coba lagi beberapa saat lagi.']);
        }

        return back()->with('success', 'Kode OTP baru sudah dikirim ke email Anda.');
    }
}
