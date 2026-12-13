<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * Use case Akun "Login", alternate flow "Lupa Password" (CDR 1.1.2).
 * Langkah 2: User membuka tautan dari email, mengatur password baru, dan sistem memperbarui password akun.
 */
class ResetPasswordController extends Controller
{
    public function create(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            // Aturan password disamakan dengan halaman Registrasi
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ], [
            'token.required' => 'Tautan reset tidak valid.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Password wajib diisi.',
            'password.confirmed' => 'Konfirmasi password tidak sama.',
            'password.min' => 'Password minimal 8 karakter.',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->password = $password;
                // Ganti remember token supaya sesi "Remember me" di perangkat lain tidak berlaku lagi
                $user->setRememberToken(Str::random(60));

                // Akun yang diblokir tetap diblokir. Blokir hanya bisa dibuka manajer (use case Login).
                if ($user->isActive()) {
                    $user->failed_login_attempts = 0;
                }

                // Akun yang belum diaktifkan ikut aktif, karena pemilik email sudah membuktikan email itu miliknya
                if (! $user->isActivated()) {
                    $user->email_verified_at = now();
                }

                $user->save();

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()
                ->withErrors(['email' => $this->pesanGagal($status)])
                ->onlyInput('email');
        }

        return redirect()->route('login')
            ->with('success', 'Password berhasil diperbarui. Silakan masuk dengan password baru Anda.');
    }

    private function pesanGagal(string $status): string
    {
        return match ($status) {
            Password::RESET_THROTTLED => 'Tunggu sebentar sebelum mencoba lagi.',
            // INVALID_USER juga diberi pesan ini supaya tidak membocorkan email mana yang terdaftar
            default => 'Tautan reset password tidak valid atau sudah kedaluwarsa. Silakan minta tautan baru.',
        };
    }
}
