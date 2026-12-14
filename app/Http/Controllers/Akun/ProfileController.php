<?php

namespace App\Http\Controllers\Akun;

use App\Http\Controllers\Controller;
use App\Http\Requests\Akun\UpdatePasswordRequest;
use App\Http\Requests\Akun\UpdateProfileRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Profil akun milik pengguna yang sedang login (menu Akun / Profil), untuk semua role.
 * Pengguna hanya bisa mengubah nama, email, telepon, dan password-nya sendiri.
 * Role dan status akun tetap dikelola Manajer lewat Data Karyawan.
 * Nama dan telepon ikut disalin ke data staf yang terhubung (staff.name dan staff.contact).
 */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('akun.profile', ['user' => $request->user()]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $emailLama = $user->email;

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
        ]);

        if (! $user->isDirty()) {
            return redirect()->route('akun.index')->with('info', 'Tidak ada perubahan pada profil.');
        }

        DB::transaction(function () use ($user) {
            $user->save();
            $user->staff?->update(['name' => $user->name, 'contact' => $user->phone]);
        });

        // Token reset/aktivasi yang terikat ke email lama tidak dipakai lagi
        if ($user->wasChanged('email')) {
            DB::table(config('auth.passwords.users.table'))->where('email', $emailLama)->delete();
        }

        return redirect()->route('akun.index')->with('success', 'Profil berhasil diperbarui.');
    }

    public function updatePassword(UpdatePasswordRequest $request): RedirectResponse
    {
        $user = $request->user();

        $user->password = $request->validated('password');
        // Sesi "Remember me" di perangkat lain ikut tidak berlaku
        $user->setRememberToken(Str::random(60));
        $user->save();

        $this->logoutSesiLain($request);
        $request->session()->regenerate();

        return redirect()->route('akun.index')
            ->with('success', 'Password berhasil diganti. Sesi di perangkat lain sudah dikeluarkan.');
    }

    /** Hapus sesi lain milik user ini (hanya untuk SESSION_DRIVER=database, driver yang dipakai aplikasi). */
    private function logoutSesiLain(Request $request): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $request->user()->getAuthIdentifier())
            ->where('id', '!=', $request->session()->getId())
            ->delete();
    }
}
