<?php

namespace App\Http\Controllers\Staff;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreStaffRequest;
use App\Http\Requests\Staff\UpdateStaffRequest;
use App\Models\Staff;
use App\Models\StaffSchedule;
use App\Models\User;
use App\Services\StaffAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StaffController extends Controller
{
    // Logic akun login staf (buat, tautkan, aktivasi, status) ada di StaffAccountService
    public function __construct(private readonly StaffAccountService $accounts) {}

    // READ - Menampilkan data Staff beserta akun login-nya
    public function index(Request $request)
    {
        $staff = Staff::with('user')
            ->orderBy('id')
            ->get()
            ->map(function ($person) use ($request) {
                return [
                    'db_id' => $person->id,
                    'id' => $person->staff_id,
                    'name' => $person->name,
                    'position' => $person->position,
                    'contact' => $person->contact,
                    'start_date' => $person->start_date->format('Y-m-d'),
                    'email' => $person->user?->email,
                    'role' => $person->user?->role->value,
                    'role_label' => $person->user?->role->label(),
                    'account' => $person->accountState(),
                    'is_self' => $person->user !== null && $person->user->is($request->user()),
                ];
            })
            ->toArray();

        // Akun login yang belum terhubung ke data staf (akun dari seeder, dari Kelola Pengguna lama,
        // atau dari perintah artisan pembuat manajer). Akun Nonaktif adalah mantan staf, jadi tidak ditampilkan.
        $orphanAccounts = User::query()
            ->whereDoesntHave('staff')
            ->where('account_status', '!=', AccountStatus::Inactive->value)
            ->orderBy('role')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role->value,
                'role_label' => $user->role->label(),
                'status_label' => $user->isActive() && ! $user->isActivated() ? 'Belum aktif' : $user->account_status->label(),
            ])
            ->toArray();

        return view('staff.index', [
            'staff' => $staff,
            'orphanAccounts' => $orphanAccounts,
            'roles' => UserRole::cases(),
        ]);
    }

    // CREATE - Menambahkan data Staff sekaligus akun login-nya
    public function store(StoreStaffRequest $request): RedirectResponse
    {
        [$jenis, $pesan] = $this->accounts->create($request->validated(), $request->user());

        return redirect()->route('staff.index')->with($jenis, $pesan);
    }

    // UPDATE - Memperbarui data Staff dan akun login-nya
    public function update(UpdateStaffRequest $request, Staff $staff): RedirectResponse
    {
        [$jenis, $pesan] = $this->accounts->update($staff, $request->validated(), $request->user());

        return redirect()->route('staff.index')->with($jenis, $pesan);
    }

    // DELETE - Menghapus data Staff (akun login-nya dinonaktifkan, tidak dihapus)
    public function destroy(Request $request, Staff $staff): RedirectResponse
    {
        [$jenis, $pesan] = $this->accounts->delete($staff, $request->user());

        return redirect()->route('staff.index')->with($jenis, $pesan);
    }

    // Kirim ulang link aktivasi untuk akun staf yang belum aktif
    public function resendActivation(Staff $staff): RedirectResponse
    {
        [$jenis, $pesan] = $this->accounts->resendActivation($staff);

        return redirect()->route('staff.index')->with($jenis, $pesan);
    }

    // Aktifkan atau nonaktifkan akun login staf
    public function updateStatus(Request $request, Staff $staff): RedirectResponse
    {
        $request->validate([
            'status' => ['required', Rule::in([AccountStatus::Active->value, AccountStatus::Inactive->value])],
        ], [
            'status.required' => 'Status akun wajib dipilih.',
            'status.in' => 'Status akun tidak dikenal.',
        ]);

        [$jenis, $pesan] = $this->accounts->setStatus($staff, AccountStatus::from($request->input('status')), $request->user());

        return redirect()->route('staff.index')->with($jenis, $pesan);
    }

    // READ - Menampilkan jadwal Staff dari MySQL
    public function schedule()
    {
        // Mengambil daftar karyawan untuk formulir jadwal
        $staffMembers = Staff::orderBy('name')->get();

        // Mengambil jadwal beserta data karyawannya
        $staffSchedules = StaffSchedule::with('staff')
            ->orderBy('id')
            ->get()
            ->map(function ($schedule) {
                return [
                    'db_id' => $schedule->id,
                    'staff_db_id' => $schedule->staff_id,
                    'id' => $schedule->staff->staff_id,
                    'name' => $schedule->staff->name,
                    'position' => $schedule->staff->position,
                    'day' => $schedule->day,
                    'start_time' => substr($schedule->start_time, 0, 5),
                    'end_time' => substr($schedule->end_time, 0, 5),
                    'time' => substr($schedule->start_time, 0, 5)
                        .' - '.
                        substr($schedule->end_time, 0, 5),
                    'shift' => $schedule->shift,
                ];
            })
            ->toArray();

        return view('staff.schedule', compact(
            'staffSchedules',
            'staffMembers'
        ));
    }

    // CREATE - Menambahkan jadwal Staff ke MySQL
    public function storeSchedule(Request $request)
    {
        $validated = $request->validate([
            'staff_id' => 'required|integer|exists:staff,id',
            'day' => [
                'required',
                Rule::in([
                    'Monday', 'Tuesday', 'Wednesday',
                    'Thursday', 'Friday', 'Saturday', 'Sunday',
                ]),
            ],
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|different:start_time',
            'shift' => [
                'required',
                Rule::in(['Morning', 'Afternoon', 'Night']),
            ],
        ]);

        StaffSchedule::create($validated);

        return redirect()
            ->route('staff.schedule')
            ->with('success', 'Jadwal staff berhasil ditambahkan.');
    }

    // UPDATE - Memperbarui jadwal Staff di MySQL
    public function updateSchedule(Request $request, StaffSchedule $staffSchedule)
    {
        $validated = $request->validate([
            'staff_id' => 'required|integer|exists:staff,id',

            'day' => [
                'required',
                Rule::in([
                    'Monday',
                    'Tuesday',
                    'Wednesday',
                    'Thursday',
                    'Friday',
                    'Saturday',
                    'Sunday',
                ]),
            ],

            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|different:start_time',

            'shift' => [
                'required',
                Rule::in([
                    'Morning',
                    'Afternoon',
                    'Night',
                ]),
            ],
        ]);

        $staffSchedule->update($validated);

        return redirect()
            ->route('staff.schedule')
            ->with('success', 'Jadwal staff berhasil diperbarui.');
    }

    // DELETE - Menghapus jadwal Staff dari MySQL
    public function destroySchedule(StaffSchedule $staffSchedule)
    {
        $staffSchedule->delete();

        return redirect()
            ->route('staff.schedule')
            ->with('success', 'Jadwal staff berhasil dihapus.');
    }
}
