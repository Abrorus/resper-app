<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use App\Models\Order;
use App\Services\InventorySyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    // READ: halaman Pesanan (daftar menu + riwayat pesanan offline)
    public function pesanan()
    {
        $orders = Order::with('items')
            ->where('type', 'offline')
            ->latest()
            ->take(10)
            ->get();

        return view('order.pesanan', [
            'menus'  => Menu::all(),
            'orders' => $orders,
        ]);
    }

    // READ: halaman Delivery Order (pesanan masuk dari pihak ketiga)
    public function delivery()
    {
        $orders = Order::with('items')
            ->where('type', 'third_party')
            ->where('status', 'pending')
            ->latest()
            ->get();

        return view('order.delivery', compact('orders'));
    }

    // CREATE: cek stok (tanpa mengurangi), lalu simpan pesanan offline dengan status Pending
    public function store(Request $request, InventorySyncService $inventorySync)
    {
        $data = $request->validate([
            'customer_name'    => ['required', 'string', 'max:100'],
            'guest_count'      => ['required', 'integer', 'min:1'],
            'table_number'     => ['required', 'string', 'max:10'],
            'items'            => ['required', 'array', 'min:1'],
            'items.*.menu_id'  => ['required', 'exists:menus,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ], [
            'customer_name.required' => 'Nama pelanggan wajib diisi.',
            'guest_count.required'   => 'Jumlah tamu wajib diisi.',
            'guest_count.integer'    => 'Jumlah tamu harus berupa angka.',
            'guest_count.min'        => 'Jumlah tamu minimal 1.',
            'table_number.required'  => 'Nomor meja wajib diisi.',
            'items.required'         => 'Pilih minimal satu menu.',
            'items.min'              => 'Pilih minimal satu menu.',
        ]);

        $menus = Menu::whereIn('id', collect($data['items'])->pluck('menu_id'))->get()->keyBy('id');

        // 1. Cek ketercukupan stok. Hanya mengecek, stok TIDAK dikurangi.
        $lines = collect($data['items'])->map(fn ($row) => [
            'menu_name' => $menus[$row['menu_id']]->name,
            'quantity'  => (int) $row['quantity'],
        ]);

        try {
            $inventorySync->checkStockForItems($lines);
        } catch (ValidationException $e) {
            return back()->withInput()->with('error', 'Pesanan tidak disimpan. ' . $e->validator->errors()->first());
        }

        // 2. Stok cukup: simpan pesanan (status Pending)
        DB::transaction(function () use ($data, $menus) {
            $order = Order::create([
                'order_number'  => 'ORD-' . now()->format('ymdHis') . '-' . Str::upper(Str::random(3)),
                'customer_name' => $data['customer_name'],
                'guest_count'   => $data['guest_count'],
                'table_number'  => $data['table_number'],
            ]);

            $total = 0;
            foreach ($data['items'] as $row) {
                $menu = $menus[$row['menu_id']];
                $order->items()->create([
                    'menu_name' => $menu->name,
                    'price'     => $menu->price,
                    'quantity'  => $row['quantity'],
                ]);
                $total += $menu->price * $row['quantity'];
            }

            $order->update(['total' => $total]);
        });

        return redirect()->route('order.pesanan')
            ->with('success', 'Stok bahan mencukupi dan pesanan berhasil disimpan. Pembayaran dicatat di menu Keuangan.');
    }

    // UPDATE (cadangan): proses pesanan. Alur utama sekarang lewat Keuangan (Catat Transaksi).
    public function process(Order $order, InventorySyncService $inventorySync)
    {
        if ($order->status !== 'pending') {
            return back()->with('error', 'Pesanan sudah diproses atau dibatalkan.');
        }

        try {
            $deducted = DB::transaction(function () use ($order, $inventorySync) {
                $summary = $inventorySync->deductForOrder($order);
                $order->update(['status' => 'processed']);

                return $summary;
            });
        } catch (ValidationException $e) {
            return back()->with('error', $e->validator->errors()->first());
        }

        if ($deducted !== []) {
            $detail = collect($deducted)->map(fn ($qty, $name) => "{$name} -{$qty}")->implode(', ');

            return back()->with('success', "Pesanan diproses dan stok inventaris diperbarui ({$detail}).");
        }

        return back()->with('success', 'Pesanan diproses.');
    }

    // DELETE: batalkan pesanan Pending (stok tidak berubah karena belum pernah dikurangi)
    public function destroy(Order $order)
    {
        if ($order->status !== 'pending') {
            return back()->with('error', 'Hanya pesanan berstatus pending yang dapat dibatalkan.');
        }

        $order->update(['status' => 'cancelled']);

        return back()->with('success', 'Pesanan dibatalkan.');
    }

    // Simulasi pesanan masuk dari platform pihak ketiga (untuk demo). Dicek stoknya dulu, sama seperti pesanan offline.
    public function simulate(InventorySyncService $inventorySync)
    {
        $menu = Menu::inRandomOrder()->first();

        if (! $menu) {
            return back()->with('error', 'Belum ada data menu. Tambahkan menu di Kelola Menu dulu.');
        }

        $qty = rand(1, 3);

        try {
            $inventorySync->checkStockForItems([['menu_name' => $menu->name, 'quantity' => $qty]]);
        } catch (ValidationException $e) {
            return back()->with('error', 'Pesanan dari platform ditolak. ' . $e->validator->errors()->first());
        }

        $order = Order::create([
            'order_number'  => 'ORD-' . now()->format('ymdHis') . '-' . Str::upper(Str::random(3)),
            'customer_name' => 'Pelanggan Online',
            'type'          => 'third_party',
            'platform'      => collect(['GoFood', 'GrabFood', 'ShopeeFood'])->random(),
            'total'         => $menu->price * $qty,
        ]);

        $order->items()->create([
            'menu_name' => $menu->name,
            'price'     => $menu->price,
            'quantity'  => $qty,
        ]);

        return back()->with('success', 'Pesanan masuk disimulasikan.');
    }
}
