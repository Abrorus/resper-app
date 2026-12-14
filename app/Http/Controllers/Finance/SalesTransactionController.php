<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\SalesTransaction;
use App\Models\TransactionLog;
use App\Services\InventorySyncService;
use App\Support\PeriodeKeuangan;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SalesTransactionController extends Controller
{
    private const PER_PAGE = 10;

    /** Read: daftar Order yang belum tercatat dan riwayat Transaksi Penjualan. */
    public function index(): View
    {
        return view('keuangan.sales.index', [
            'pendingOrders' => $this->orderBelumTercatat()->with('items')->latest()->get(),
            'sales' => SalesTransaction::with(['order', 'user'])->latest('transaction_date')->latest('id')->paginate(self::PER_PAGE),
            'totalHariIni' => SalesTransaction::whereDate('transaction_date', today())->sum('amount'),
        ]);
    }

    /** Create: Keuangan-1, Validasi Order lalu Buat Transaksi Penjualan. */
    public function store(Request $request, InventorySyncService $inventorySync): RedirectResponse
    {
        $data = $request->validateWithBag('sales', [
            'order_id' => ['required', 'integer'],
            'payment_method' => ['required', 'string'],
            'amount' => ['required', 'integer', 'min:1'],
        ], [
            'order_id.required' => 'Order belum dipilih.',
            'payment_method.required' => 'Metode pembayaran belum dipilih. Lengkapi metode pembayaran terlebih dahulu.',
            'amount.required' => 'Nominal pembayaran tidak boleh kosong.',
            'amount.integer' => 'Nominal pembayaran harus berupa angka bulat.',
            'amount.min' => 'Nominal pembayaran harus lebih dari nol.',
        ]);

        // Alternate a: Order tidak ditemukan atau sudah tercatat.
        $order = $this->orderBelumTercatat()->find($data['order_id']);
        if (! $order) {
            return redirect()->route('finance.sales.index')
                ->with('error', 'Order tidak valid: Order tidak ditemukan, dibatalkan, atau sudah tercatat.');
        }

        // Alternate b: metode pembayaran harus sesuai jenis Order (offline atau pihak ketiga).
        if (! in_array($data['payment_method'], SalesTransaction::methodsFor($order), true)) {
            return back()->withInput()->withErrors([
                'payment_method' => $order->type === 'third_party'
                    ? 'Order dari ' . ($order->platform ?? 'platform pihak ketiga') . ' dibayar melalui platform. Pilih metode Platform online.'
                    : 'Metode pembayaran tidak valid untuk Order offline.',
            ], 'sales');
        }

        // Alternate c: nominal tidak sesuai total Order.
        if ((int) $data['amount'] !== (int) $order->total) {
            return back()->withInput()->withErrors([
                'amount' => 'Nominal tidak sesuai total Order (Rp ' . number_format($order->total, 0, ',', '.') . '). Periksa kembali rincian Order.',
            ], 'sales');
        }

        try {
            [$sale, $diteruskanKeDapur] = DB::transaction(function () use ($order, $data, $request, $inventorySync) {
                // Kunci Order agar tidak dibatalkan atau diproses bersamaan selama pembayaran dicatat.
                $order = Order::query()->lockForUpdate()->findOrFail($order->id);
                if (! in_array($order->status, ['pending', 'processed'], true)) {
                    throw new \DomainException('Order sudah dibatalkan.');
                }

                // Order yang belum diproses langsung diteruskan ke dapur: stok dipotong dan status menjadi processed.
                // Jika stok tidak cukup, InventorySyncService melempar ValidationException dan seluruh transaksi dibatalkan.
                $diteruskan = false;
                if ($order->status === 'pending') {
                    $inventorySync->deductForOrder($order);
                    $order->update(['status' => 'processed']);
                    $diteruskan = true;
                }

                $sale = SalesTransaction::create([
                    'order_id' => $order->id,
                    'payment_method' => $data['payment_method'],
                    'amount' => $order->total,
                    'transaction_date' => today()->toDateString(),
                    'user_id' => $request->user()?->id,
                ]);

                return [$sale, $diteruskan];
            });
        } catch (ValidationException $e) {
            // Stok bahan tidak mencukupi: pembayaran tidak dicatat dan Order tetap pending (bisa diubah atau dibatalkan).
            return redirect()->route('finance.sales.index')
                ->with('error', $e->validator->errors()->first() . ' Pembayaran tidak dicatat. Ubah atau batalkan pesanan di modul Pemesanan.');
        } catch (UniqueConstraintViolationException|\DomainException) {
            // Dua Kasir mencatat Order yang sama pada saat bersamaan: yang kedua ditolak dengan pesan alternate a.
            return redirect()->route('finance.sales.index')
                ->with('error', 'Order tidak valid: Order tidak ditemukan, dibatalkan, atau sudah tercatat.');
        }

        return redirect()->route('finance.sales.show', $sale)
            ->with('success', $diteruskanKeDapur
                ? 'Transaksi penjualan berhasil dicatat. Pesanan diteruskan ke dapur dan stok inventaris diperbarui.'
                : 'Transaksi penjualan berhasil dicatat dan laporan keuangan sudah diperbarui.');
    }

    /** Read: halaman Struk Transaksi Penjualan. */
    public function show(SalesTransaction $sale): View
    {
        return view('keuangan.sales.show', ['sale' => $sale->load(['order.items', 'user'])]);
    }

    /** Update (form): Form Koreksi Transaksi Penjualan. */
    public function edit(SalesTransaction $sale): View
    {
        return view('keuangan.sales.edit', [
            'sale' => $sale->load('order'),
            'methods' => SalesTransaction::methodsFor($sale->order),
            'tanggalMin' => $this->tanggalPalingAwal($sale),
        ]);
    }

    /** Update (simpan): Keuangan-4, koreksi transaksi dan catat ke TransactionLog. */
    public function update(Request $request, SalesTransaction $sale): RedirectResponse
    {
        $tanggalOrder = $sale->order?->created_at?->toDateString();
        $palingAwal = $this->tanggalPalingAwal($sale);

        $data = $request->validate([
            'payment_method' => ['required', Rule::in(SalesTransaction::methodsFor($sale->order))],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'transaction_date' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:' . $palingAwal],
        ], [
            'payment_method.required' => 'Metode pembayaran belum dipilih.',
            'payment_method.in' => 'Metode pembayaran tidak sesuai jenis Order.',
            'amount.required' => 'Nominal tidak boleh kosong.',
            'amount.integer' => 'Nominal harus berupa angka bulat.',
            'amount.min' => 'Data koreksi tidak valid. Nominal harus lebih dari nol.',
            'transaction_date.before_or_equal' => 'Tanggal transaksi tidak boleh melewati hari ini.',
            'transaction_date.after_or_equal' => $palingAwal === $tanggalOrder
                ? 'Tanggal transaksi tidak boleh sebelum Order dibuat (' . $sale->order->created_at->format('d/m/Y') . ').'
                : 'Tanggal transaksi paling awal ' . PeriodeKeuangan::tanggalPalingAwalTampil() . ' (satu tahun terakhir).',
        ]);

        $lama = $this->snapshot($sale);
        $baru = ['payment_method' => $data['payment_method'], 'amount' => (int) $data['amount'], 'transaction_date' => $data['transaction_date']];

        if ($lama == $baru) {
            // Alternate b: data tidak berubah, kembali ke halaman Koreksi Transaksi tanpa TransactionLog.
            return redirect()->route('finance.corrections.index')
                ->with('info', 'Tidak ada perubahan pada ' . $sale->label() . '. Koreksi tidak disimpan.');
        }

        DB::transaction(function () use ($sale, $lama, $baru, $request) {
            $sale->update($baru);
            TransactionLog::create([
                'transaction_type' => 'Penjualan',
                'transaction_id' => $sale->id,
                'action' => 'ubah',
                'label' => $sale->label(),
                'old_values' => $lama,
                'new_values' => $baru,
                'user_id' => $request->user()?->id,
            ]);
        });

        return redirect()->route('finance.corrections.index')->with('success', 'Koreksi transaksi penjualan berhasil disimpan.');
    }

    /** Delete: batalkan pencatatan, Order kembali muncul di daftar belum tercatat. */
    public function destroy(Request $request, SalesTransaction $sale): RedirectResponse
    {
        DB::transaction(function () use ($sale, $request) {
            TransactionLog::create([
                'transaction_type' => 'Penjualan',
                'transaction_id' => $sale->id,
                'action' => 'hapus',
                'label' => $sale->label(),
                'old_values' => $this->snapshot($sale),
                'new_values' => null,
                'user_id' => $request->user()?->id,
            ]);
            $sale->delete();
        });

        return redirect()->route('finance.corrections.index')
            ->with('success', 'Transaksi penjualan dihapus. Order kembali ke daftar belum tercatat.');
    }

    /**
     * Order yang boleh dicatat: belum dibatalkan (pending atau processed), bernilai lebih dari nol,
     * dan belum punya SalesTransaction. Order pending diproses otomatis saat pembayarannya dicatat,
     * sehingga setiap Order yang sudah dibayar selalu berstatus processed dan tidak dapat dibatalkan.
     */
    private function orderBelumTercatat()
    {
        return Order::query()
            ->whereIn('status', ['pending', 'processed'])
            ->where('total', '>', 0) // Order Rp0 (misalnya menu gratis) tidak memiliki pembayaran untuk dicatat.
            ->whereNotIn('id', SalesTransaction::query()->select('order_id'));
    }

    /**
     * Tanggal paling awal untuk koreksi penjualan: tidak sebelum Order dibuat (pembayaran tidak mungkin
     * mendahului pesanan) dan tidak lebih dari satu tahun lalu, kecuali tanggal aslinya memang sudah lebih lama.
     */
    private function tanggalPalingAwal(SalesTransaction $sale): string
    {
        return max(
            $sale->order?->created_at?->toDateString() ?? '',
            min(PeriodeKeuangan::tanggalPalingAwal(), $sale->transaction_date->toDateString()),
        );
    }

    private function snapshot(SalesTransaction $sale): array
    {
        return [
            'payment_method' => $sale->payment_method,
            'amount' => (int) $sale->amount,
            'transaction_date' => $sale->transaction_date?->toDateString(),
        ];
    }
}
