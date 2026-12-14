<?php

namespace App\Http\Requests\Staff;

use App\Enums\UserRole;
use App\Models\Staff;
use App\Models\User;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Edit staf. Staf yang sudah punya akun wajib tetap punya email dan hak akses.
 * Staf lama tanpa akun boleh dikosongkan, atau diisi email dan hak akses untuk dibuatkan akun.
 */
class UpdateStaffRequest extends StaffRequest
{
    public function rules(): array
    {
        /** @var Staff $staff */
        $staff = $this->route('staff');

        $rules = $this->staffRules() + [
            'staff_id' => ['required', 'string', 'max:20', Rule::unique('staff', 'staff_id')->ignore($staff->id)],
        ];

        if ($staff->user_id) {
            return $rules + [
                'email' => ['required', 'string', 'email', 'max:255', $this->emailBelumDipakaiAkunLain($staff->user_id)],
                'role' => ['required', Rule::enum(UserRole::class)],
            ];
        }

        return $rules + [
            'email' => ['nullable', 'required_with:role', 'string', 'email', 'max:255', $this->emailBelumDipakaiStafLain($staff)],
            'role' => ['nullable', 'required_with:email', Rule::enum(UserRole::class)],
        ];
    }

    /** Akun yang sudah ada hanya boleh pindah ke email yang belum dipakai akun mana pun. */
    private function emailBelumDipakaiAkunLain(int $userId): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($userId) {
            $dipakai = User::query()
                ->whereRaw('LOWER(email) = ?', [mb_strtolower((string) $value)])
                ->whereKeyNot($userId)
                ->exists();

            if ($dipakai) {
                $fail('Email sudah dipakai pengguna lain.');
            }
        };
    }
}
