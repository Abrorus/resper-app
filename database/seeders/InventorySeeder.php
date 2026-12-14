<?php

namespace Database\Seeders;

use App\Models\Inventory;
use Illuminate\Database\Seeder;

class InventorySeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            ['code' => '502623313', 'name' => 'Nasi',                 'total' => 250],
            ['code' => '502623314', 'name' => 'Minyak Goreng',        'total' => 490],
            ['code' => '502623315', 'name' => 'Ayam Potong',          'total' => 352],
            ['code' => '502623316', 'name' => 'Telur',                'total' => 358],
            ['code' => '502623317', 'name' => 'Gula Pasir',           'total' => 324],
            ['code' => '502623318', 'name' => 'Tepung Terigu',        'total' => 501],
            ['code' => '502623319', 'name' => 'Cabai Merah',          'total' => 154],
            ['code' => '502623320', 'name' => 'Daging Sapi',          'total' => 120],
            ['code' => '502623321', 'name' => 'Bawang Merah & Putih', 'total' => 220],
            ['code' => '502623322', 'name' => 'Kecap Manis',          'total' => 180],
            ['code' => '502623323', 'name' => 'Bumbu Soto',           'total' => 140],
            ['code' => '502623324', 'name' => 'Sayuran Segar',        'total' => 160],
            ['code' => '502623325', 'name' => 'Tahu & Tempe',         'total' => 200],
            ['code' => '502623326', 'name' => 'Teh Celup',            'total' => 300],
            ['code' => '502623327', 'name' => 'Jeruk Peras',          'total' => 190],
        ];

        foreach ($items as $i => $item) {
            Inventory::updateOrCreate(
                ['code' => $item['code']],
                [
                    'name' => $item['name'],
                    'total' => $item['total'],
                    'date' => now()->subDays($i % 5)->toDateString(),
                    'manager_name' => 'Manajer RESPER',
                    'position' => 'Manager',
                ]
            );
        }
    }
}
