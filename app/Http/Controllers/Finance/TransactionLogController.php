<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\ExpenseTransaction;
use App\Models\SalesTransaction;
use App\Models\TransactionLog;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class TransactionLogController extends Controller
{
    private const PER_PAGE = 15;

    private const JENIS = ['Penjualan', 'Pengeluaran'];

    /**
     * Halaman Koreksi Transaksi (use case Keuangan-4).
     * Menampilkan seluruh SalesTransaction dan ExpenseTransaction tercatat beserta
     * tombol Koreksi, lalu riwayat koreksi (TransactionLog) di bagian bawah.
     */
    public function index(Request $request): View
    {
        $jenis = in_array($request->query('jenis'), self::JENIS, true) ? $request->query('jenis') : '';
        $cari = trim((string) $request->query('cari', ''));

        $transaksi = $this->daftarTransaksi($jenis, $cari);
        $halaman = LengthAwarePaginator::resolveCurrentPage();

        return view('keuangan.corrections.index', [
            'transactions' => new LengthAwarePaginator(
                $transaksi->forPage($halaman, self::PER_PAGE)->values(),
                $transaksi->count(),
                self::PER_PAGE,
                $halaman,
                ['path' => $request->url(), 'query' => $request->except('page')],
            ),
            'logs' => TransactionLog::with('user')->latest()->paginate(10, ['*'], 'log_page')->withQueryString(),
            'jenis' => $jenis,
            'cari' => $cari,
        ]);
    }

    /** Gabungan transaksi penjualan dan pengeluaran, terbaru di atas. */
    private function daftarTransaksi(string $jenis, string $cari): Collection
    {
        $penjualan = $jenis === 'Pengeluaran' ? collect() : SalesTransaction::with(['order', 'user'])->get()
            ->map(fn (SalesTransaction $t) => [
                'jenis' => 'Penjualan',
                'ket' => $t->label(),
                'sub' => 'Dibayar dengan ' . $t->payment_method,
                'nominal' => (int) $t->amount,
                'tanggal' => $t->transaction_date,
                'urut' => $t->transaction_date->toDateString() . ($t->created_at?->format('His') ?? '') . str_pad((string) $t->id, 8, '0', STR_PAD_LEFT),
                'oleh' => $t->user?->name,
                'url' => route('finance.sales.edit', $t),
            ]);

        $pengeluaran = $jenis === 'Penjualan' ? collect() : ExpenseTransaction::with('user')->get()
            ->map(fn (ExpenseTransaction $t) => [
                'jenis' => 'Pengeluaran',
                'ket' => $t->label(),
                'sub' => 'Kategori ' . strtolower($t->category),
                'nominal' => (int) $t->amount,
                'tanggal' => $t->transaction_date,
                'urut' => $t->transaction_date->toDateString() . ($t->created_at?->format('His') ?? '') . str_pad((string) $t->id, 8, '0', STR_PAD_LEFT),
                'oleh' => $t->user?->name,
                'url' => route('finance.expenses.edit', $t),
            ]);

        return $penjualan->concat($pengeluaran)
            ->when($cari !== '', fn ($c) => $c->filter(
                fn ($t) => str_contains(mb_strtolower($t['ket'] . ' ' . $t['sub']), mb_strtolower($cari))
            ))
            ->sortByDesc('urut')
            ->values();
    }
}
