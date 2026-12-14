<?php

namespace App\Http\Requests\Akun;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ubah data profil oleh pemilik akun sendiri (menu Akun / Profil).
 * Role dan status akun sengaja tidak ada di sini: keduanya hanya bisa diubah Manajer.
 */
class UpdateProfileRequest extends FormRequest
{
    protected $errorBag = 'profile';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user())],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9]{8,15}$/'],
            // Email dipakai untuk login dan Lupa Password, jadi menggantinya wajib dikonfirmasi dengan password
            'current_password' => [
                Rule::requiredIf(fn () => $this->emailChanged()),
                'nullable',
                'string',
                'current_password:web',
            ],
        ];
    }

    public function messages(): array
    {
        return UserRequestMessages::MESSAGES + [
            'current_password.required' => 'Masukkan password saat ini untuk mengganti email.',
            'current_password.current_password' => 'Password saat ini salah.',
        ];
    }

    public function emailChanged(): bool
    {
        return mb_strtolower(trim((string) $this->input('email'))) !== mb_strtolower((string) $this->user()->email);
    }
}
