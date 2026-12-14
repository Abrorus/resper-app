<?php

namespace App\Console\Commands;

use App\Models\ExpenseTransaction;
use App\Models\Menu;
use App\Models\Order;
use App\Models\SalesTransaction;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Mengisi data dummy Keuangan untuk beberapa hari terakhir agar grafik
 * Laporan Keuangan (Hari ini dan 7 hari) memiliki data saat demo.
 *
 * Aman untuk database bersama:
 * - hanya mengisi tanggal yang belum memiliki transaksi Keuangan sama sekali,
 * - tidak menghapus atau mengubah data yang sudah ada,
 * - boleh dijalankan berulang kali tanpa membuat data ganda.
 */
class IsiDataDemoKeuangan extends Command
{
    protected $signature = 'keuangan:data-demo
                            {--hari=7 : Jumlah hari terakhir yang diisi, termasuk hari ini (1 sampai 31)}
                            {--yes : Lewati konfirmasi}';

    protected $description = 'Isi data dummy Keuangan untuk tanggal yang masih kosong pada beberapa hari terakhir';

    /** Cadangan jika tabel menu masih kosong. */
    private const MENU_CADANGAN = [
        ['Nasi Goreng Spesial', 24000],
        ['Soto Ayam', 15000],
        ['Penyetan Ayam Spesial', 18000],
        ['Steak Tenderloin', 115000],
    ];

    public function handle(): int
    {
        $hari = (int) $this->option('hari');
        if ($hari < 1 || $hari > 31) {
            $this->error('Nilai --hari harus antara 1 dan 31.');

            return self::FAILURE;
        }

        $hariIni = now()->startOfDay();
        $tanggalKosong = collect(range($hari - 1, 0))
            ->map(fn (int $i) => $hariIni->copy()->subDays($i))
            ->reject(fn (CarbonInterface $t) => $this->adaTransaksi($t))
            ->values();

        $perluOrderDemo = ! $this->adaOrderBelumTercatat();

        if ($tanggalKosong->isEmpty() && ! $perluOrderDemo) {
            $this->info('Semua tanggal pada periode ini sudah memiliki transaksi. Tidak ada data yang ditambahkan.');

            return self::SUCCESS;
        }

        $this->line('Koneksi database: ' . config('database.default') . ' (' . config('database.connections.' . config('database.default') . '.host', 'lokal') . ')');
        $this->line('Tanggal yang akan diisi: ' . ($tanggalKosong->isEmpty() ? '-' : $tanggalKosong->map->format('d/m/Y')->implode(', ')));
        if ($perluOrderDemo) {
            $this->line('Ditambah 2 Order hari ini yang belum tercatat, untuk demo Transaksi Penjualan.');
        }

        if (! $this->option('yes') && ! $this->confirm('Lanjutkan? Data yang sudah ada tidak akan diubah.', true)) {
            $this->warn('Dibatalkan.');

            return self::SUCCESS;
        }

        $kasir = User::query()->where('role', 'cashier')->orderBy('id')->value('id')
            ?? User::query()->orderBy('id')->value('id');
        $menu = $this->daftarMenu();

        $ringkasan = DB::transaction(function () use ($tanggalKosong, $perluOrderDemo, $kasir, $menu, $hariIni) {
            $ringkasan = [];

            foreach ($tanggalKosong as $tanggal) {
                $jumlahJual = 0;
                $totalJual = 0;
                $totalKeluar = 0;

                // Penjualan: Order offline yang sudah diproses lalu dicatat Kasir.
                for ($k = 0, $n = mt_rand(3, 5); $k < $n; $k++) {
                    $waktu = $this->waktuAcak($tanggal, 10, 20);
                    $order = $this->buatOrder($tanggal, $waktu, $menu);

                    $sale = new SalesTransaction([
                        'order_id' => $order->id,
                        'payment_method' => SalesTransaction::PAYMENT_METHODS[array_rand(SalesTransaction::PAYMENT_METHODS)],
                        'amount' => $order->total,
                        'transaction_date' => $tanggal->toDateString(),
                        'user_id' => $kasir,
                    ]);
                    $sale->created_at = $sale->updated_at = $waktu->copy()->addMinutes(mt_rand(20, 50));
                    $sale->save();

                    $jumlahJual++;
                    $totalJual += $order->total;
                }

                // Pengeluaran: belanja bahan baku setiap hari, ditambah biaya lain secara bergantian.
                $pengeluaran = [['Bahan baku', 'Belanja bahan baku pasar', mt_rand(40, 90) * 5000]];
                if ($tanggal->isSaturday()) {
                    $pengeluaran[] = ['Gaji', 'Gaji staf mingguan', 2500000];
                }
                if ($tanggal->isMonday()) {
                    $pengeluaran[] = ['Utilitas', 'Listrik dan gas', mt_rand(90, 120) * 5000];
                }
                if ($tanggal->dayOfYear % 4 === 0) {
                    $pengeluaran[] = ['Perawatan', 'Servis peralatan dapur', mt_rand(20, 60) * 5000];
                }

                foreach ($pengeluaran as [$kategori, $keterangan, $nominal]) {
                    $expense = new ExpenseTransaction([
                        'category' => $kategori,
                        'amount' => $nominal,
                        'description' => $keterangan,
                        'transaction_date' => $tanggal->toDateString(),
                        'user_id' => $kasir,
                    ]);
                    $expense->created_at = $expense->updated_at = $this->waktuAcak($tanggal, 8, 10);
                    $expense->save();
                    $totalKeluar += $nominal;
                }

                $ringkasan[] = [
                    $tanggal->format('d/m/Y'),
                    $jumlahJual,
                    'Rp ' . number_format($totalJual, 0, ',', '.'),
                    count($pengeluaran),
                    'Rp ' . number_format($totalKeluar, 0, ',', '.'),
                ];
            }

            // Order hari ini yang belum tercatat, agar halaman Transaksi Penjualan tidak kosong saat demo.
            if ($perluOrderDemo) {
                for ($k = 0; $k < 2; $k++) {
                    $this->buatOrder($hariIni, now(), $menu);
                }
            }

            return $ringkasan;
        });

        if ($ringkasan !== []) {
            $this->table(['Tanggal', 'Penjualan', 'Total penjualan', 'Pengeluaran', 'Total pengeluaran'], $ringkasan);
        }
        $this->info('Selesai. Buka Laporan Keuangan untuk melihat grafiknya.');

        return self::SUCCESS;
    }

    private function adaTransaksi(CarbonInterface $tanggal): bool
    {
        return SalesTransaction::whereDate('transaction_date', $tanggal->toDateString())->exists()
            || ExpenseTransaction::whereDate('transaction_date', $tanggal->toDateString())->exists();
    }

    private function adaOrderBelumTercatat(): bool
    {
        return Order::query()
            ->whereIn('status', ['pending', 'processed'])
            ->whereNotIn('id', SalesTransaction::query()->select('order_id'))
            ->exists();
    }

    /** @return array<int, array{0: string, 1: int}> */
    private function daftarMenu(): array
    {
        $menu = Menu::query()->get(['name', 'price'])
            ->map(fn (Menu $m) => [$m->name, (int) $m->price])
            ->all();

        return $menu !== [] ? $menu : self::MENU_CADANGAN;
    }

    private function waktuAcak(CarbonInterface $tanggal, int $jamAwal, int $jamAkhir): CarbonInterface
    {
        return $tanggal->copy()->setTime(mt_rand($jamAwal, $jamAkhir), mt_rand(0, 59));
    }

    private function buatOrder(CarbonInterface $tanggal, CarbonInterface $waktu, array $menu): Order
    {
        $urut = Order::where('order_number', 'like', 'ORD-DEMO-' . $tanggal->format('ymd') . '-%')->count() + 1;

        $order = new Order([
            'order_number' => 'ORD-DEMO-' . $tanggal->format('ymd') . '-' . str_pad((string) $urut, 2, '0', STR_PAD_LEFT),
            'customer_name' => 'Pelanggan Demo ' . $urut,
            'guest_count' => mt_rand(1, 5),
            'table_number' => (string) mt_rand(1, 20),
            'type' => 'offline',
            'status' => 'processed',
            'total' => 0,
        ]);
        $order->created_at = $order->updated_at = $waktu;
        $order->save();

        $total = 0;
        $pilihan = (array) array_rand($menu, min(count($menu), mt_rand(1, 3)));
        foreach ($pilihan as $idx) {
            [$nama, $harga] = $menu[$idx];
            $qty = mt_rand(1, 3);
            $order->items()->create(['menu_name' => $nama, 'price' => $harga, 'quantity' => $qty]);
            $total += $harga * $qty;
        }

        $order->timestamps = false;
        $order->total = $total;
        $order->save();

        return $order;
    }
}
