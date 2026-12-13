<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * Aktivasi akun yang dibuat Manajer di Kelola Pengguna.
 * Pegawai membuka tautan dari email "Aktivasi Akun RESPER", lalu membuat password sendiri.
 * Setelah berhasil, email_verified_at diisi (akun aktif) dan token dihapus sehingga tautan tidak bisa dipakai lagi.
 */
class AccountActivationController extends Controller
{
    public function create(Request $request, string $token): View
    {
        $user = $this->pendingUser((string) $request->query('email'), $token);

        return view('auth.activate-account', [
            'token' => $token,
            'user' => $user,
            // Akun lain yang sedang login di browser ini (misalnya Manajer yang membuka tautan untuk dicoba)
            'current' => $request->user(),
        ]);
    }

    /** Keluarkan akun yang sedang login, lalu kembali ke halaman aktivasi yang sama. */
    public function logout(Request $request, string $token): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('activation.show', ['token' => $token, 'email' => (string) $request->input('email')]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Aktivasi hanya dari browser yang tidak sedang login, supaya tidak tertukar dengan sesi akun lain
        if ($request->user()) {
            return redirect()->route('activation.show', [
                'token' => (string) $request->input('token'),
                'email' => (string) $request->input('email'),
            ]);
        }

        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ], [
            'token.required' => 'Tautan aktivasi tidak valid.',
            'email.required' => 'Tautan aktivasi tidak valid.',
            'email.email' => 'Tautan aktivasi tidak valid.',
            'password.required' => 'Password wajib diisi.',
            'password.confirmed' => 'Konfirmasi password tidak sama.',
            'password.min' => 'Password minimal 8 karakter.',
        ]);

        $email = (string) $request->input('email');
        $token = (string) $request->input('token');

        // Akun yang sudah aktif tidak boleh memakai halaman ini untuk mengganti password
        if (! $this->pendingUser($email, $token)) {
            return redirect()->route('activation.show', ['token' => $token, 'email' => $email]);
        }

        $status = $this->broker()->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->password = $password;
                $user->email_verified_at = now();
                $user->failed_login_attempts = 0;
                $user->setRememberToken(Str::random(60));
                $user->save();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return redirect()->route('activation.show', ['token' => $token, 'email' => $email]);
        }

        return redirect()->route('login')
            ->with('success', 'Akun berhasil diaktifkan. Silakan masuk dengan email dan password baru Anda.');
    }

    /** User yang belum aktif dan tokennya masih berlaku, atau null kalau tautan tidak valid/kedaluwarsa. */
    private function pendingUser(string $email, string $token): ?User
    {
        if ($email === '' || $token === '') {
            return null;
        }

        $user = $this->broker()->getUser(['email' => $email]);

        if (! $user instanceof User || $user->isActivated() || ! $this->broker()->tokenExists($user, $token)) {
            return null;
        }

        return $user;
    }

    private function broker(): PasswordBroker
    {
        return Password::broker(User::ACTIVATION_BROKER);
    }
}
