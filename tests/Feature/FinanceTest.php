<?php

namespace Tests\Feature;

use App\Models\ExpenseTransaction;
use App\Models\Order;
use App\Models\SalesTransaction;
use App\Models\TransactionLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    use RefreshDatabase;

    private function order(int $total = 50000): Order
    {
        $order = Order::create([
            'order_number' => 'ORD-T-' . uniqid(),
            'customer_name' => 'Pelanggan',
            'guest_count' => 2,
            'table_number' => '3',
            'type' => 'offline',
            'status' => 'pending',
        ]);
        $order->total = $total;
        $order->save();

        return $order;
    }

    public function test_akses_halaman_keuangan_sesuai_role(): void
    {
        $this->actingAs(User::factory()->cashier()->create());
        $this->get(route('finance.sales.index'))->assertOk();
        $this->get(route('finance.expenses.index'))->assertOk();
        $this->get(route('finance.expenses.create'))->assertOk();
        $this->get(route('finance.report'))->assertForbidden();
        $this->get(route('finance.corrections.index'))->assertForbidden();

        $this->actingAs(User::factory()->manager()->create());
        $this->get(route('finance.report'))->assertOk();
        $this->get(route('finance.corrections.index'))->assertOk();
        $this->get(route('finance.sales.index'))->assertForbidden();

        $this->actingAs(User::factory()->staff()->create());
        $this->get(route('finance.expenses.index'))->assertForbidden();
    }

    public function test_kasir_mencatat_pengeluaran_dan_validasi(): void
    {
        $this->actingAs(User::factory()->cashier()->create());

        $this->post(route('finance.expenses.store'), [])
            ->assertSessionHasErrors(['category', 'amount', 'transaction_date']);

        $this->post(route('finance.expenses.store'), [
            'category' => 'Bahan baku',
            'amount' => 150000,
            'description' => 'Beli telur',
            'transaction_date' => now()->toDateString(),
        ])->assertRedirect(route('finance.expenses.index'));

        $this->assertDatabaseHas('expense_transactions', ['amount' => 150000, 'description' => 'Beli telur']);
    }

    public function test_kasir_mencatat_penjualan_sesuai_total_order(): void
    {
        $this->actingAs(User::factory()->cashier()->create());
        $order = $this->order(50000);

        $this->post(route('finance.sales.store'), ['order_id' => $order->id, 'payment_method' => 'QRIS', 'amount' => 1000])
            ->assertSessionHasErrors('amount', null, 'sales');

        $this->post(route('finance.sales.store'), ['order_id' => $order->id, 'payment_method' => 'QRIS', 'amount' => 50000])
            ->assertRedirect();
        $this->assertDatabaseHas('sales_transactions', ['order_id' => $order->id, 'amount' => 50000]);

        // Order yang sudah tercatat tidak bisa dicatat dua kali.
        $this->post(route('finance.sales.store'), ['order_id' => $order->id, 'payment_method' => 'Tunai', 'amount' => 50000])
            ->assertSessionHas('error');
        $this->assertSame(1, SalesTransaction::count());
    }

    public function test_order_pihak_ketiga_dibayar_melalui_platform(): void
    {
        $this->actingAs(User::factory()->cashier()->create());
        $order = $this->order(60000);
        $order->update(['type' => 'third_party', 'platform' => 'GoFood']);

        $this->get(route('finance.sales.index'))->assertSee('Platform online (GoFood)');

        $this->post(route('finance.sales.store'), ['order_id' => $order->id, 'payment_method' => 'Tunai', 'amount' => 60000])
            ->assertSessionHasErrors('payment_method', null, 'sales');
        $this->assertSame(0, SalesTransaction::count());

        $this->post(route('finance.sales.store'), ['order_id' => $order->id, 'payment_method' => SalesTransaction::PLATFORM_METHOD, 'amount' => 60000])
            ->assertRedirect();
        $sale = SalesTransaction::firstOrFail();
        $this->assertSame('Platform online (GoFood)', $sale->methodLabel());

        // Order offline tidak boleh memakai metode Platform online.
        $offline = $this->order(20000);
        $this->post(route('finance.sales.store'), ['order_id' => $offline->id, 'payment_method' => SalesTransaction::PLATFORM_METHOD, 'amount' => 20000])
            ->assertSessionHasErrors('payment_method', null, 'sales');
    }

    public function test_perintah_data_demo_hanya_mengisi_tanggal_kosong(): void
    {
        User::factory()->cashier()->create();
        ExpenseTransaction::create([
            'category' => 'Gaji', 'amount' => 777000, 'description' => 'Data lama', 'transaction_date' => now()->subDay()->toDateString(),
        ]);

        $this->artisan('keuangan:data-demo', ['--hari' => 3, '--yes' => true])->assertSuccessful();

        // Kemarin sudah punya transaksi, jadi tidak diisi; hari ini dan dua hari lalu diisi.
        $this->assertSame(0, SalesTransaction::whereDate('transaction_date', now()->subDay()->toDateString())->count());
        $this->assertGreaterThan(0, SalesTransaction::whereDate('transaction_date', now()->toDateString())->count());
        $this->assertGreaterThan(0, SalesTransaction::whereDate('transaction_date', now()->subDays(2)->toDateString())->count());
        $this->assertDatabaseHas('expense_transactions', ['amount' => 777000, 'description' => 'Data lama']);

        // Total penjualan selalu sama dengan total Order-nya.
        SalesTransaction::with('order')->get()->each(fn ($s) => $this->assertSame((int) $s->order->total, (int) $s->amount));

        // Dijalankan ulang tidak menambah data.
        $jumlah = [SalesTransaction::count(), ExpenseTransaction::count(), Order::count()];
        $this->artisan('keuangan:data-demo', ['--hari' => 3, '--yes' => true])->assertSuccessful();
        $this->assertSame($jumlah, [SalesTransaction::count(), ExpenseTransaction::count(), Order::count()]);
    }

    public function test_order_bernilai_nol_tidak_masuk_daftar_k1(): void
    {
        $this->actingAs(User::factory()->cashier()->create());
        $gratis = $this->order(0);
        $biasa = $this->order(15000);

        $daftar = $this->get(route('finance.sales.index'))->viewData('pendingOrders')->pluck('id');
        $this->assertFalse($daftar->contains($gratis->id));
        $this->assertTrue($daftar->contains($biasa->id));
    }

    public function test_pencatatan_bersamaan_ditolak_dengan_pesan_bukan_error(): void
    {
        $kasir = User::factory()->cashier()->create();
        $order = $this->order(40000);

        // Simulasikan Kasir lain yang menyimpan Order yang sama tepat sebelum insert.
        SalesTransaction::creating(function (SalesTransaction $s) use ($kasir) {
            if (! SalesTransaction::where('order_id', $s->order_id)->exists()) {
                SalesTransaction::withoutEvents(fn () => SalesTransaction::create([
                    'order_id' => $s->order_id, 'payment_method' => 'Tunai', 'amount' => $s->amount,
                    'transaction_date' => now()->toDateString(), 'user_id' => $kasir->id,
                ]));
            }
        });

        $this->actingAs($kasir)
            ->post(route('finance.sales.store'), ['order_id' => $order->id, 'payment_method' => 'QRIS', 'amount' => 40000])
            ->assertRedirect(route('finance.sales.index'))
            ->assertSessionHas('error');
        $this->assertSame(1, SalesTransaction::where('order_id', $order->id)->count());
    }

    public function test_tanggal_transaksi_dibatasi_satu_tahun_terakhir(): void
    {
        $this->actingAs(User::factory()->cashier()->create());
        $this->post(route('finance.expenses.store'), [
            'category' => 'Gaji', 'amount' => 100000, 'transaction_date' => now()->subYear()->subDay()->toDateString(),
        ])->assertSessionHasErrors('transaction_date');
        $this->assertSame(0, ExpenseTransaction::count());

        // Transaksi lama yang sudah ada tetap bisa dikoreksi tanpa mengubah tanggalnya.
        $lama = ExpenseTransaction::create(['category' => 'Gaji', 'amount' => 100000, 'transaction_date' => now()->subMonths(13)->toDateString()]);
        $this->actingAs(User::factory()->manager()->create())
            ->put(route('finance.expenses.update', $lama), ['category' => 'Gaji', 'amount' => 120000, 'transaction_date' => $lama->transaction_date->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertSame(120000, $lama->fresh()->amount);
    }

    public function test_koreksi_tanggal_penjualan_tidak_boleh_sebelum_order_dibuat(): void
    {
        $order = $this->order(50000);
        $order->forceFill(['created_at' => now()->subDays(3)])->saveQuietly();
        $sale = SalesTransaction::create(['order_id' => $order->id, 'payment_method' => 'Tunai', 'amount' => 50000, 'transaction_date' => now()->toDateString()]);

        $this->actingAs(User::factory()->manager()->create());
        $this->put(route('finance.sales.update', $sale), ['payment_method' => 'Tunai', 'amount' => 50000, 'transaction_date' => now()->subDays(5)->toDateString()])
            ->assertSessionHasErrors('transaction_date');
        $this->put(route('finance.sales.update', $sale), ['payment_method' => 'Tunai', 'amount' => 50000, 'transaction_date' => now()->subDays(3)->toDateString()])
            ->assertSessionHasNoErrors();
    }

    public function test_manajer_mengoreksi_dan_tercatat_di_log(): void
    {
        $expense = ExpenseTransaction::create([
            'category' => 'Bahan baku', 'amount' => 150000, 'description' => 'Beli telur', 'transaction_date' => now()->toDateString(),
        ]);

        $this->actingAs(User::factory()->cashier()->create())
            ->put(route('finance.expenses.update', $expense), ['category' => 'Bahan baku', 'amount' => 1, 'transaction_date' => now()->toDateString()])
            ->assertForbidden();

        $this->actingAs(User::factory()->manager()->create());
        $data = ['category' => 'Bahan baku', 'amount' => 175000, 'description' => 'Beli telur', 'transaction_date' => now()->toDateString()];
        $this->put(route('finance.expenses.update', $expense), $data)->assertRedirect(route('finance.corrections.index'));
        $this->assertSame(175000, $expense->fresh()->amount);

        $this->delete(route('finance.expenses.destroy', $expense))->assertRedirect(route('finance.corrections.index'));
        $this->assertDatabaseMissing('expense_transactions', ['id' => $expense->id]);
        $this->assertSame(['ubah', 'hapus'], TransactionLog::orderBy('id')->pluck('action')->all());
    }

    public function test_halaman_koreksi_menampilkan_seluruh_transaksi_tercatat(): void
    {
        ExpenseTransaction::create([
            'category' => 'Utilitas', 'amount' => 500000, 'description' => 'Listrik dan gas', 'transaction_date' => now()->toDateString(),
        ]);
        $order = $this->order(75000);
        SalesTransaction::create([
            'order_id' => $order->id, 'payment_method' => 'QRIS', 'amount' => 75000, 'transaction_date' => now()->toDateString(),
        ]);

        $this->actingAs(User::factory()->manager()->create())
            ->get(route('finance.corrections.index'))
            ->assertOk()
            ->assertSee('Listrik dan gas')
            ->assertSee('Order #' . $order->order_number)
            ->assertSee('Koreksi');

        $this->get(route('finance.corrections.index', ['jenis' => 'Pengeluaran']))
            ->assertSee('Listrik dan gas')
            ->assertDontSee('Order #' . $order->order_number);
    }

    public function test_koreksi_tanpa_perubahan_kembali_ke_halaman_koreksi_tanpa_log(): void
    {
        $expense = ExpenseTransaction::create([
            'category' => 'Bahan baku', 'amount' => 150000, 'description' => 'Beli telur', 'transaction_date' => now()->toDateString(),
        ]);

        $this->actingAs(User::factory()->manager()->create())
            ->put(route('finance.expenses.update', $expense), [
                'category' => 'Bahan baku', 'amount' => 150000, 'description' => 'Beli telur', 'transaction_date' => now()->toDateString(),
            ])
            ->assertRedirect(route('finance.corrections.index'))
            ->assertSessionHas('info');

        $this->assertSame(0, TransactionLog::count());
    }

    public function test_koreksi_penjualan_boleh_berbeda_dari_total_order_dan_tidak_valid_jika_nol(): void
    {
        $order = $this->order(50000);
        $sale = SalesTransaction::create([
            'order_id' => $order->id, 'payment_method' => 'Tunai', 'amount' => 50000, 'transaction_date' => now()->toDateString(),
        ]);
        $this->actingAs(User::factory()->manager()->create());

        $this->put(route('finance.sales.update', $sale), ['payment_method' => 'Tunai', 'amount' => 0, 'transaction_date' => now()->toDateString()])
            ->assertSessionHasErrors('amount');

        $this->put(route('finance.sales.update', $sale), ['payment_method' => 'QRIS', 'amount' => 45000, 'transaction_date' => now()->toDateString()])
            ->assertRedirect(route('finance.corrections.index'));
        $this->assertSame(45000, $sale->fresh()->amount);
        $this->assertSame(1, TransactionLog::count());
    }
}
