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
    public function __construct(private readonly StaffAccountService $accounts) {}

    // DATA KARYAWAN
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
                'status_label' => $user->isActive() && ! $user->isActivated()
                    ? 'Belum aktif'
                    : $user->account_status->label(),
            ])
            ->toArray();

        return view('staff.index', [
            'staff' => $staff,
            'orphanAccounts' => $orphanAccounts,
            'roles' => UserRole::cases(),
        ]);
    }

    public function store(StoreStaffRequest $request): RedirectResponse
    {
        [$jenis, $pesan] = $this->accounts->create($request->validated(), $request->user());

        return redirect()->route('staff.index')->with($jenis, $pesan);
    }

    public function update(UpdateStaffRequest $request, Staff $staff): RedirectResponse
    {
        [$jenis, $pesan] = $this->accounts->update($staff, $request->validated(), $request->user());

        return redirect()->route('staff.index')->with($jenis, $pesan);
    }

    public function destroy(Request $request, Staff $staff): RedirectResponse
    {
        [$jenis, $pesan] = $this->accounts->delete($staff, $request->user());

        return redirect()->route('staff.index')->with($jenis, $pesan);
    }

    public function resendActivation(Staff $staff): RedirectResponse
    {
        [$jenis, $pesan] = $this->accounts->resendActivation($staff);

        return redirect()->route('staff.index')->with($jenis, $pesan);
    }

    public function updateStatus(Request $request, Staff $staff): RedirectResponse
    {
        $request->validate([
            'status' => [
                'required',
                Rule::in([AccountStatus::Active->value, AccountStatus::Inactive->value]),
            ],
        ], [
            'status.required' => 'Status akun wajib dipilih.',
            'status.in' => 'Status akun tidak dikenal.',
        ]);

        [$jenis, $pesan] = $this->accounts->setStatus(
            $staff,
            AccountStatus::from($request->input('status')),
            $request->user()
        );

        return redirect()->route('staff.index')->with($jenis, $pesan);
    }

    // JADWAL KARYAWAN: manajer melihat semua, Staff dan Kasir melihat jadwal sendiri
    public function schedule(Request $request)
    {
        $user = $request->user();
        $canManageSchedule = $user->can('kelola-jadwal');

        $staffMembers = $canManageSchedule
            ? Staff::orderBy('name')->get()
            : collect();

        $query = StaffSchedule::with('staff')->orderBy('id');

        if (! $canManageSchedule) {
            $loggedInStaff = $user->staff;

            if ($loggedInStaff) {
                $query->where('staff_id', $loggedInStaff->id);
            } else {
                // Jangan tampilkan jadwal orang lain bila akun belum terhubung ke karyawan
                $query->whereRaw('1 = 0');
            }
        }

        $staffSchedules = $query->get()->map(function ($schedule) {
            return [
                'db_id' => $schedule->id,
                'staff_db_id' => $schedule->staff_id,
                'id' => $schedule->staff->staff_id,
                'name' => $schedule->staff->name,
                'position' => $schedule->staff->position,
                'day' => $schedule->day,
                'start_time' => substr($schedule->start_time, 0, 5),
                'end_time' => substr($schedule->end_time, 0, 5),
                'time' => substr($schedule->start_time, 0, 5).' - '.substr($schedule->end_time, 0, 5),
                // Hitung juga untuk jadwal lama yang dulu diisi Shift secara manual.
                'shift' => $this->shiftFromStartTime($schedule->start_time),
            ];
        })->toArray();

        return view('staff.schedule', compact('staffSchedules', 'staffMembers'));
    }

    // Shift diambil dari Start Time, bukan dari input pengguna.
    private function shiftFromStartTime(string $startTime): string
    {
        $hour = (int) substr($startTime, 0, 2);

        if ($hour >= 5 && $hour < 12) {
            return 'Morning';
        }

        if ($hour >= 12 && $hour < 16) {
            return 'Afternoon';
        }

        return 'Night';
    }

    public function storeSchedule(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'staff_id' => ['required', 'integer', 'exists:staff,id'],
            'day' => ['required', Rule::in([
                'Monday', 'Tuesday', 'Wednesday', 'Thursday',
                'Friday', 'Saturday', 'Sunday',
            ])],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
        ]);

        $validated['shift'] = $this->shiftFromStartTime($validated['start_time']);
        StaffSchedule::create($validated);

        return redirect()->route('staff.schedule')
            ->with('success', 'Jadwal karyawan berhasil ditambahkan.');
    }

    public function updateSchedule(Request $request, StaffSchedule $staffSchedule): RedirectResponse
    {
        $validated = $request->validate([
            'staff_id' => ['required', 'integer', 'exists:staff,id'],
            'day' => ['required', Rule::in([
                'Monday', 'Tuesday', 'Wednesday', 'Thursday',
                'Friday', 'Saturday', 'Sunday',
            ])],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
        ]);

        $validated['shift'] = $this->shiftFromStartTime($validated['start_time']);
        $staffSchedule->update($validated);

        return redirect()->route('staff.schedule')
            ->with('success', 'Jadwal karyawan berhasil diperbarui.');
    }

    public function destroySchedule(StaffSchedule $staffSchedule): RedirectResponse
    {
        $staffSchedule->delete();

        return redirect()->route('staff.schedule')
            ->with('success', 'Jadwal karyawan berhasil dihapus.');
    }
}