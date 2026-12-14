<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Data staf sekaligus akun login-nya (halaman Data Karyawan, khusus Manajer).
 * Tabel users dan staff tetap terpisah, dihubungkan lewat staff.user_id.
 *
 * Akun baru dibuat tanpa password yang diketahui siapa pun. Pegawai mengaktifkan akunnya sendiri
 * lewat tautan aktivasi di email. Setiap method mengembalikan [jenis flash, pesan] untuk controller.
 */
class StaffAccountService
{
    private const STAFF_FIELDS = ['staff_id', 'name', 'position', 'contact', 'start_date'];

    /** @return array{0: string, 1: string} */
    public function create(array $data, User $actor): array
    {
        [$staff, $user] = DB::transaction(function () use ($data, $actor) {
            $staff = new Staff(Arr::only($data, self::STAFF_FIELDS));
            $user = $this->attachAccount($staff, $data, $actor);
            $staff->save();

            return [$staff, $user];
        });

        return $this->afterAttach($staff, $user, "Karyawan {$staff->name} berhasil ditambahkan.");
    }

    /** @return array{0: string, 1: string} */
    public function update(Staff $staff, array $data, User $actor): array
    {
        $user = $staff->user;

        // Staf lama tanpa akun: kalau email diisi, akunnya dibuat dengan alur yang sama seperti tambah staf
        if (! $user) {
            $user = DB::transaction(function () use ($staff, $data, $actor) {
                $staff->fill(Arr::only($data, self::STAFF_FIELDS));
                $user = empty($data['email']) ? null : $this->attachAccount($staff, $data, $actor);
                $staff->save();

                return $user;
            });

            $pesan = "Data karyawan {$staff->name} berhasil diperbarui.";

            return $user ? $this->afterAttach($staff, $user, $pesan) : ['success', $pesan];
        }

        $role = UserRole::from($data['role']);
        $this->tolakUbahRoleSendiri($user, $role, $actor);

        $emailLama = $user->email;

        DB::transaction(function () use ($staff, $user, $data, $role) {
            $staff->fill(Arr::only($data, self::STAFF_FIELDS))->save();

            $user->fill(['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['contact']]);
            $user->role = $role;
            $user->save();
        });

        $pesan = "Data karyawan {$staff->name} berhasil diperbarui.";

        if ($user->wasChanged('email')) {
            // Token aktivasi/reset terikat ke email lama, jadi tautan yang sudah terkirim tidak berlaku lagi
            $this->hapusToken($emailLama);

            if (! $user->isActivated()) {
                $pesan .= ' Email berubah, kirim ulang link aktivasi ke email yang baru.';
            }
        }

        return ['success', $pesan];
    }

    /**
     * Hapus data staf (jadwalnya ikut terhapus lewat cascade). Akunnya TIDAK dihapus, hanya dinonaktifkan,
     * karena sales_transactions.user_id dan transaction_logs.user_id memakai nullOnDelete
     * sehingga menghapus user akan menghilangkan pencatat transaksi.
     *
     * @return array{0: string, 1: string}
     */
    public function delete(Staff $staff, User $actor): array
    {
        $user = $staff->user;

        if ($user?->is($actor)) {
            return ['error', 'Anda tidak dapat menghapus data karyawan Anda sendiri.'];
        }

        DB::transaction(function () use ($staff, $user) {
            $staff->delete();

            if ($user) {
                $user->account_status = AccountStatus::Inactive;
                $user->save();
                $this->hapusToken($user->email);
            }
        });

        return ['success', $user
            ? "Data karyawan {$staff->name} berhasil dihapus. Akun login-nya dinonaktifkan."
            : "Data karyawan {$staff->name} berhasil dihapus."];
    }

    /** Kirim ulang tautan aktivasi untuk akun yang belum aktif. Tautan lama otomatis tidak berlaku. */
    public function resendActivation(Staff $staff): array
    {
        $user = $staff->user;

        if (! $user) {
            return ['error', "Karyawan {$staff->name} belum punya akun. Isi email dan hak akses lewat tombol Edit."];
        }

        if ($user->isActivated()) {
            return ['error', "Akun {$staff->name} sudah aktif, tidak perlu link aktivasi."];
        }

        if (! $user->isActive()) {
            return ['error', "Akun {$staff->name} sedang {$user->account_status->label()}. Aktifkan akunnya dulu."];
        }

        try {
            $user->sendActivationNotification();
        } catch (\Throwable $e) {
            report($e);

            return ['error', "Link aktivasi untuk {$staff->name} gagal dikirim. Coba lagi beberapa saat lagi."];
        }

        return ['success', "Link aktivasi baru sudah dikirim ke {$user->email}. Link sebelumnya tidak berlaku lagi."];
    }

    /** Aktifkan atau nonaktifkan akun staf. Mengaktifkan akun terblokir sekaligus mereset hitungan gagal login. */
    public function setStatus(Staff $staff, AccountStatus $status, User $actor): array
    {
        $user = $staff->user;

        if (! $user) {
            return ['error', "Karyawan {$staff->name} belum punya akun."];
        }

        if ($user->is($actor)) {
            return ['error', 'Anda tidak dapat mengubah status akun sendiri.'];
        }

        if ($user->account_status === $status) {
            return ['info', "Akun {$staff->name} sudah {$status->label()}."];
        }

        if ($status === AccountStatus::Active) {
            $user->failed_login_attempts = 0;
        }

        $user->account_status = $status;
        $user->save();

        return ['success', "Akun {$staff->name} sekarang {$status->label()}."];
    }

    /**
     * Hubungkan staf ke akun dengan email dari form. Kalau email sudah dipakai akun yang belum terhubung ke staf
     * (akun lama seperti manager@resper.test), akun itu yang dipakai. Kalau belum ada, akun baru dibuat.
     * Dipanggil di dalam transaksi. Staff belum disimpan.
     */
    private function attachAccount(Staff $staff, array $data, User $actor): User
    {
        $role = UserRole::from($data['role']);

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($data['email'])])
            ->lockForUpdate()
            ->first();

        if ($user) {
            // Cek ulang di dalam transaksi untuk dua request yang bersamaan (kolom staff.user_id juga unique)
            $stafLain = $user->staff()->when($staff->exists, fn ($q) => $q->whereKeyNot($staff->getKey()));

            if ($stafLain->exists()) {
                throw ValidationException::withMessages(['email' => 'Email sudah dipakai karyawan lain.']);
            }

            $this->tolakUbahRoleSendiri($user, $role, $actor);

            // Staf yang pernah dihapus lalu direkrut lagi. Akun yang diblokir tetap diblokir.
            if ($user->account_status === AccountStatus::Inactive) {
                $user->account_status = AccountStatus::Active;
                $user->failed_login_attempts = 0;
            }
        } else {
            $user = new User(['email' => $data['email']]);
            // Password acak yang tidak diketahui siapa pun. email_verified_at dibiarkan null = "Belum aktif".
            $user->password = Hash::make(Str::random(64));
            $user->account_status = AccountStatus::Active;
        }

        $user->fill(['name' => $data['name'], 'phone' => $data['contact']]);
        $user->role = $role;
        $user->save();

        $staff->user()->associate($user);

        return $user;
    }

    /** Setelah transaksi commit: kirim tautan aktivasi untuk akun yang belum aktif. */
    private function afterAttach(Staff $staff, User $user, string $pesan): array
    {
        if ($user->isActivated()) {
            return ['success', "{$pesan} Karyawan terhubung ke akun {$user->email} yang sudah aktif."];
        }

        if (! $user->isActive()) {
            return ['error', "{$pesan} Akun {$user->email} sedang {$user->account_status->label()}, jadi link aktivasi tidak dikirim."];
        }

        try {
            $user->sendActivationNotification();
        } catch (\Throwable $e) {
            report($e);

            return ['error', "{$pesan} Tetapi email aktivasi gagal dikirim. Gunakan tombol \"Kirim Ulang Aktivasi\"."];
        }

        return ['success', "{$pesan} Link aktivasi sudah dikirim ke {$user->email}."];
    }

    /** Manajer tidak boleh menurunkan hak akses akunnya sendiri (mencegah terkunci dari sistem). */
    private function tolakUbahRoleSendiri(User $user, UserRole $role, User $actor): void
    {
        if ($user->is($actor) && $role !== $user->role) {
            throw ValidationException::withMessages(['role' => 'Anda tidak dapat mengubah hak akses akun sendiri.']);
        }
    }

    private function hapusToken(string $email): void
    {
        DB::table(config('auth.passwords.users.table'))->where('email', $email)->delete();
    }
}
