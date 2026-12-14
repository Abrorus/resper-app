<?php

namespace Database\Seeders;

use App\Models\Staff;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data staf untuk akun contoh dari DatabaseSeeder, supaya ketiganya langsung muncul di Data Karyawan.
 * Aman dijalankan ulang: akun yang sudah punya data staf, atau Staff ID yang sudah dipakai, dilewati.
 */
class StaffSeeder extends Seeder
{
    private const DATA = [
        ['email' => 'manager@resper.test', 'staff_id' => 'DEMO-001', 'position' => 'Manajer Restoran', 'contact' => '081200000001'],
        ['email' => 'kasir@resper.test', 'staff_id' => 'DEMO-002', 'position' => 'Kasir', 'contact' => '081200000002'],
        ['email' => 'staff@resper.test', 'staff_id' => 'DEMO-003', 'position' => 'Pelayan', 'contact' => '081200000003'],
    ];

    public function run(): void
    {
        foreach (self::DATA as $data) {
            $email = $data['email'] === 'manager@resper.test' ? env('MANAGER_EMAIL', $data['email']) : $data['email'];
            $user = User::where('email', $email)->first();

            if (! $user || $user->staff()->exists() || Staff::where('staff_id', $data['staff_id'])->exists()) {
                continue;
            }

            // Kontak staf dan telepon akun disamakan, mengikuti sinkronisasi di Data Karyawan
            $user->phone ??= $data['contact'];
            $user->save();

            $staff = new Staff([
                'staff_id' => $data['staff_id'],
                'name' => $user->name,
                'position' => $data['position'],
                'contact' => $user->phone,
                'start_date' => $user->created_at ?? now(),
            ]);
            $staff->user()->associate($user);
            $staff->save();
        }
    }
}
