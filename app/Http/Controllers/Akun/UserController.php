<?php

namespace App\Http\Controllers\Akun;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Akun\StoreUserRequest;
use App\Http\Requests\Akun\UpdateUserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * CRUD data pengguna oleh Manajer (modul Akun).
 * Akun baru dibuat tanpa password yang diketahui siapa pun. Pegawai mengaktifkan akunnya sendiri
 * dengan membuat password lewat tautan aktivasi yang dikirim ke email.
 */
class UserController extends Controller
{
    private const PER_PAGE = 10;

    public function index(Request $request): View
    {
        $request->validate(['role' => ['nullable', Rule::enum(UserRole::class)]]);

        $search = trim((string) $request->query('search', ''));
        $filter = $request->enum('role', UserRole::class);

        $users = User::query()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($filter, fn ($query) => $query->role($filter))
            ->orderBy('role')
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('akun.users', [
            'users' => $users,
            'totalUsers' => User::count(),
            'roles' => UserRole::cases(),
            'statuses' => AccountStatus::cases(),
            'search' => $search,
            'filter' => $filter,
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $user = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
        ]);
        // Password acak yang tidak diketahui siapa pun. email_verified_at dibiarkan null = "Belum aktif".
        $user->password = Hash::make(Str::random(64));
        $user->role = UserRole::from($data['role']);
        $user->account_status = AccountStatus::Active;
        $user->save();

        try {
            $user->sendActivationNotification();
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('akun.users.index')->with('error',
                "Pengguna {$user->name} berhasil ditambahkan, tetapi email aktivasi gagal dikirim. Gunakan tombol \"Kirim ulang link aktivasi\".");
        }

        return redirect()->route('akun.users.index')
            ->with('success', "Pengguna {$user->name} berhasil ditambahkan. Link aktivasi sudah dikirim ke {$user->email}.");
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        $newRole = UserRole::from($data['role']);
        $newStatus = AccountStatus::from($data['account_status']);

        // Manajer tidak boleh menurunkan role atau memblokir akunnya sendiri (mencegah terkunci dari sistem)
        if ($user->is($request->user()) && ($newRole !== $user->role || $newStatus !== $user->account_status)) {
            return back()->withInput()
                ->withErrors(['role' => 'Anda tidak dapat mengubah role atau status akun sendiri.'], 'update');
        }

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
        ]);

        // Memulihkan akun terblokir sekaligus mereset hitungan gagal login
        if ($user->account_status === AccountStatus::Blocked && $newStatus === AccountStatus::Active) {
            $user->failed_login_attempts = 0;
        }

        $user->role = $newRole;
        $user->account_status = $newStatus;
        $user->save();

        $pesan = "Pengguna {$user->name} berhasil diperbarui.";

        // Token aktivasi terikat ke email lama, jadi tautan yang sudah terkirim tidak berlaku lagi
        if ($user->wasChanged('email') && ! $user->isActivated()) {
            $pesan .= ' Email berubah, kirim ulang link aktivasi ke email yang baru.';
        }

        return redirect()->route('akun.users.index', $request->only('page', 'search', 'role_filter'))
            ->with('success', $pesan);
    }

    /** Kirim ulang tautan aktivasi untuk akun yang belum aktif. Tautan lama otomatis tidak berlaku. */
    public function resendActivation(Request $request, User $user): RedirectResponse
    {
        $kembali = redirect()->route('akun.users.index', array_filter($request->only('page', 'search', 'role')));

        if ($user->isActivated()) {
            return $kembali->with('error', "Akun {$user->name} sudah aktif, tidak perlu link aktivasi.");
        }

        try {
            $user->sendActivationNotification();
        } catch (\Throwable $e) {
            report($e);

            return $kembali->with('error', "Link aktivasi untuk {$user->name} gagal dikirim. Coba lagi beberapa saat lagi.");
        }

        return $kembali->with('success', "Link aktivasi baru sudah dikirim ke {$user->email}. Link sebelumnya tidak berlaku lagi.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('error', 'Anda tidak dapat menghapus akun sendiri.');
        }

        $user->delete();

        return redirect()->route('akun.users.index', $request->only('page', 'search'))
            ->with('success', "Pengguna {$user->name} berhasil dihapus.");
    }
}
