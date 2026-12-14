<?php

namespace App\Http\Requests\Staff;

use App\Http\Requests\Akun\UserRequestMessages;
use App\Models\Staff;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Aturan bersama form Tambah dan Edit karyawan (halaman Data Karyawan).
 * Data staf sekaligus akun login-nya: email dan hak akses (role) disimpan ke users,
 * sisanya ke staff. Hanya Manajer (can:kelola-staf) yang bisa mengirim form ini.
 */
abstract class StaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('kelola-staf');
    }

    /** Email tanpa spasi dan huruf kecil (PostgreSQL membandingkan teks case-sensitive). Kontak tanpa spasi dan tanda "-". */
    protected function prepareForValidation(): void
    {
        $this->merge(array_filter([
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : null,
            'contact' => is_string($this->input('contact')) ? str_replace([' ', '-'], '', $this->input('contact')) : null,
        ], fn ($v) => $v !== null));
    }

    /** Aturan kolom tabel staff (tanpa staff_id yang beda untuk tambah dan edit). */
    protected function staffRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'position' => ['required', 'string', 'max:100'],
            // Disimpan juga ke users.phone, jadi mengikuti aturan telepon akun
            'contact' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9]{8,15}$/'],
            'start_date' => ['required', 'date'],
        ];
    }

    /** Email boleh milik akun yang belum terhubung ke staf (akun lama), tapi tidak boleh milik staf lain. */
    protected function emailBelumDipakaiStafLain(?Staff $kecuali = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($kecuali) {
            $user = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower((string) $value)])->with('staff')->first();

            if ($user?->staff && ! $user->staff->is($kecuali)) {
                $fail('Email sudah dipakai karyawan lain.');
            }
        };
    }

    public function messages(): array
    {
        // Pesan khusus staf di kiri supaya menang atas pesan umum (operator + mempertahankan key kiri)
        return [
            'staff_id.required' => 'ID karyawan wajib diisi.',
            'staff_id.unique' => 'ID karyawan sudah dipakai karyawan lain.',
            'position.required' => 'Jabatan wajib diisi.',
            'contact.required' => 'Kontak wajib diisi.',
            'contact.regex' => 'Kontak hanya boleh angka (8-15 digit), boleh diawali +.',
            'contact.max' => 'Kontak maksimal 20 karakter.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'start_date.date' => 'Tanggal mulai tidak valid.',
            'role.required' => 'Hak akses wajib dipilih.',
            'role.enum' => 'Hak akses tidak dikenal.',
            'email.required_with' => 'Email wajib diisi kalau hak akses dipilih.',
            'role.required_with' => 'Hak akses wajib dipilih kalau email diisi.',
        ] + UserRequestMessages::MESSAGES;
    }
}
