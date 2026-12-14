<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call(ManagerSeeder::class);

        if (! User::where('email', 'kasir@resper.test')->exists()) {
            User::factory()->cashier()->create([
                'name' => 'Kasir Contoh',
                'email' => 'kasir@resper.test',
            ]);
        }

        if (! User::where('email', 'staff@resper.test')->exists()) {
            User::factory()->staff()->create([
                'name' => 'Staff Contoh',
                'email' => 'staff@resper.test',
            ]);
        }

        $this->call([
            StaffSeeder::class,
            InventorySeeder::class,
            MenuSeeder::class,
            FinanceSeeder::class,
        ]);
    }
}
