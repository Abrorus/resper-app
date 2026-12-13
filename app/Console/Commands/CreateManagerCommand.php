<?php

namespace App\Console\Commands;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Membuat akun Manajer pertama yang langsung aktif, untuk setup awal di server.
 * Registrasi publik tidak ada, jadi tanpa command ini tidak ada yang bisa membuat akun pertama.
 */
class CreateManagerCommand extends Command
{
    protected $signature = 'resper:create-manager';

    protected $description = 'Membuat akun Manajer yang langsung aktif (untuk setup awal server)';

    public function handle(): int
    {
        $jumlahManajer = User::role(UserRole::Manager)->count();

        if ($jumlahManajer > 0 && ! confirm(
            label: "Sudah ada {$jumlahManajer} akun Manajer. Tetap buat akun Manajer baru?",
            default: false,
        )) {
            $this->components->info('Dibatalkan. Tidak ada akun yang dibuat.');

            return self::SUCCESS;
        }

        $name = text(
            label: 'Nama',
            required: 'Nama wajib diisi.',
            validate: fn (string $value) => $this->validasi('name', trim($value), ['max:100'], [
                'max' => 'Nama maksimal 100 karakter.',
            ]),
        );

        $email = text(
            label: 'Email',
            required: 'Email wajib diisi.',
            validate: fn (string $value) => $this->validasi('email', trim($value), ['email', 'max:255', 'unique:users,email'], [
                'email' => 'Format email tidak valid.',
                'max' => 'Email maksimal 255 karakter.',
                'unique' => 'Email sudah terdaftar.',
            ]),
        );

        $password = password(
            label: 'Password',
            required: 'Password wajib diisi.',
            validate: fn (string $value) => mb_strlen($value) < 8 ? 'Password minimal 8 karakter.' : null,
        );

        password(
            label: 'Konfirmasi password',
            required: 'Konfirmasi password wajib diisi.',
            validate: fn (string $value) => $value !== $password ? 'Konfirmasi password tidak sama.' : null,
        );

        $user = new User([
            'name' => trim($name),
            'email' => trim($email),
            'password' => $password,
        ]);
        $user->role = UserRole::Manager;
        $user->account_status = AccountStatus::Active;
        $user->email_verified_at = now();
        $user->save();

        $this->components->info("Akun Manajer {$user->email} berhasil dibuat dan langsung aktif.");

        return self::SUCCESS;
    }

    /** @param  array<int, string>  $rules  @param  array<string, string>  $messages */
    private function validasi(string $field, string $value, array $rules, array $messages): ?string
    {
        $validator = Validator::make([$field => $value], [$field => $rules], $messages);

        return $validator->fails() ? $validator->errors()->first($field) : null;
    }
}
