<?php

namespace App\Http\Requests\Staff;

use App\Enums\UserRole;
use Illuminate\Validation\Rule;

/** Tambah staf sekaligus membuat (atau menautkan) akun login-nya. */
class StoreStaffRequest extends StaffRequest
{
    public function rules(): array
    {
        return $this->staffRules() + [
            'staff_id' => ['required', 'string', 'max:20', 'unique:staff,staff_id'],
            'email' => ['required', 'string', 'email', 'max:255', $this->emailBelumDipakaiStafLain()],
            'role' => ['required', Rule::enum(UserRole::class)],
        ];
    }
}
