<?php

namespace App\Services;

use App\Models\Inventory;
use App\Models\Menu;
use App\Models\Order;
use Illuminate\Validation\ValidationException;

class InventorySyncService
{
    /**
     * Pemetaan resep bahan inventaris per porsi menu (sesuai MenuSeeder & InventorySeeder).
     *
     * @var array<string, array<string, int>>
     */
    public const RECIPES = [
        'Nasi Goreng Spesial' => [
            'Nasi' => 1,
            'Telur' => 1,
            'Minyak Goreng' => 1,
            'Cabai Merah' => 1,
            'Kecap Manis' => 1,
        ],
        'Steak Tenderloin' => [
            'Daging Sapi' => 1,
            'Minyak Goreng' => 1,
            'Tepung Terigu' => 1,
        ],
        'Soto Ayam' => [
            'Ayam Potong' => 1,
            'Nasi' => 1,
            'Telur' => 1,
            'Bumbu Soto' => 1,
        ],
        'Penyetan Ayam Spesial' => [
            'Ayam Potong' => 1,
            'Nasi' => 1,
            'Minyak Goreng' => 1,
            'Cabai Merah' => 1,
            'Tahu & Tempe' => 1,
        ],
    ];

    /**
     * Hitung total kebutuhan bahan baku inventaris dari seluruh item pada sebuah Order.
     *
     * @return array<string, int>
     */
    public function requirementsForOrder(Order $order): array
    {
        $order->loadMissing('items');

        $menus = Menu::with('ingredients')
            ->whereIn('name', $order->items->pluck('menu_name'))
            ->get()
            ->keyBy('name');

        $requirements = [];

        foreach ($order->items as $item) {
            $menu = $menus->get($item->menu_name);

            if ($menu && $menu->ingredients->isNotEmpty()) {
                // Resep dari database (diatur di halaman Kelola Menu)
                $ingredients = $menu->ingredients
                    ->mapWithKeys(fn ($bahan) => [$bahan->name => (int) $bahan->pivot->quantity])
                    ->all();
            } else {
                // Cadangan: resep bawaan, atau bahan yang namanya sama dengan menu
                $ingredients = self::RECIPES[$item->menu_name] ?? [$item->menu_name => 1];
            }

            foreach ($ingredients as $inventoryName => $qtyPerPortion) {
                $requirements[$inventoryName] = ($requirements[$inventoryName] ?? 0) + ($qtyPerPortion * (int) $item->quantity);
            }
        }

        return $requirements;
    }

    /**
     * Validasi kecukupan stok dan kurangi stok inventaris untuk Order yang diproses.
     * Harus dipanggil di dalam DB::transaction().
     *
     * @return array<string, int> Ringkasan bahan yang dikurangi (nama => jumlah)
     *
     * @throws ValidationException
     */
    public function deductForOrder(Order $order): array
    {
        $requirements = $this->requirementsForOrder($order);

        if ($requirements === []) {
            return [];
        }

        $inventories = Inventory::query()
            ->whereIn('name', array_keys($requirements))
            ->lockForUpdate()
            ->get()
            ->keyBy('name');

        $shortages = [];

        foreach ($requirements as $name => $needed) {
            $inventory = $inventories->get($name);

            if (! $inventory) {
                continue;
            }

            if ($inventory->total < $needed) {
                $shortages[] = "{$name} (tersedia {$inventory->total}, butuh {$needed})";
            }
        }

        if ($shortages !== []) {
            throw ValidationException::withMessages([
                'stock' => 'Stok inventaris tidak mencukupi: '.implode(', ', $shortages).'.',
            ]);
        }

        $deducted = [];

        foreach ($requirements as $name => $needed) {
            $inventory = $inventories->get($name);

            if (! $inventory) {
                continue;
            }

            $inventory->decrement('total', $needed);
            $inventory->update(['date' => now()->toDateString()]);
            $deducted[$name] = $needed;
        }

        return $deducted;
    }
}
