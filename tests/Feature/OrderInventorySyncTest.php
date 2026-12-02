<?php

namespace Tests\Feature;

use App\Models\Inventory;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderInventorySyncTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cashier = User::factory()->cashier()->create();
    }

    private function seedStock(string $name, string $code, int $total): Inventory
    {
        return Inventory::create([
            'name' => $name,
            'code' => $code,
            'total' => $total,
            'date' => '2026-11-20',
            'manager_name' => 'Manajer Restoran',
            'position' => 'Manager',
        ]);
    }

    private function createOrder(string $menuName, int $quantity, string $type = 'offline'): Order
    {
        $order = Order::create([
            'order_number' => 'ORD-TEST-'.uniqid(),
            'customer_name' => 'Pelanggan Test',
            'type' => $type,
            'platform' => $type === 'third_party' ? 'GoFood' : null,
            'status' => 'pending',
            'total' => 24000 * $quantity,
        ]);

        $order->items()->create([
            'menu_name' => $menuName,
            'price' => 24000,
            'quantity' => $quantity,
        ]);

        return $order;
    }

    public function test_processing_offline_order_deducts_inventory_stock(): void
    {
        $beras = $this->seedStock('Beras', 'INV-001', 10);
        $telur = $this->seedStock('Telur', 'INV-002', 10);
        $minyak = $this->seedStock('Minyak Goreng', 'INV-003', 10);
        $cabai = $this->seedStock('Cabai Merah', 'INV-004', 10);

        $order = $this->createOrder('Nasi Goreng Spesial', 3);

        $this->actingAs($this->cashier)
            ->patch(route('order.process', $order))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('processed', $order->fresh()->status);
        $this->assertSame(7, $beras->fresh()->total);
        $this->assertSame(7, $telur->fresh()->total);
        $this->assertSame(7, $minyak->fresh()->total);
        $this->assertSame(7, $cabai->fresh()->total);
    }

    public function test_processing_third_party_order_deducts_inventory_stock(): void
    {
        $ayam = $this->seedStock('Ayam Potong', 'INV-010', 20);
        $beras = $this->seedStock('Beras', 'INV-011', 20);
        $telur = $this->seedStock('Telur', 'INV-012', 20);

        $order = $this->createOrder('Soto Ayam', 2, 'third_party');

        $this->actingAs($this->cashier)
            ->patch(route('order.process', $order))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('processed', $order->fresh()->status);
        $this->assertSame(18, $ayam->fresh()->total);
        $this->assertSame(18, $beras->fresh()->total);
        $this->assertSame(18, $telur->fresh()->total);
    }

    public function test_processing_order_fails_and_rolls_back_when_stock_is_insufficient(): void
    {
        $beras = $this->seedStock('Beras', 'INV-020', 10);
        $telur = $this->seedStock('Telur', 'INV-021', 1); // kurang (butuh 3)

        $order = $this->createOrder('Nasi Goreng Spesial', 3);

        $this->actingAs($this->cashier)
            ->patch(route('order.process', $order))
            ->assertRedirect()
            ->assertSessionHas('error');

        // Order tetap pending dan stok Beras tidak ikut berkurang (rollback atomik)
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame(10, $beras->fresh()->total);
        $this->assertSame(1, $telur->fresh()->total);
    }

    public function test_already_processed_order_cannot_deduct_stock_twice(): void
    {
        $beras = $this->seedStock('Beras', 'INV-030', 10);
        $order = $this->createOrder('Soto Ayam', 2);

        $this->actingAs($this->cashier)->patch(route('order.process', $order));
        $this->assertSame(8, $beras->fresh()->total);

        $this->actingAs($this->cashier)
            ->patch(route('order.process', $order))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(8, $beras->fresh()->total);
    }

    public function test_database_seeder_populates_all_modules_idempotently(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class); // pastikan aman dijalankan ulang

        $this->assertDatabaseHas('users', ['email' => 'manager@resper.test']);
        $this->assertDatabaseHas('users', ['email' => 'kasir@resper.test']);
        $this->assertDatabaseHas('users', ['email' => 'staff@resper.test']);
        $this->assertDatabaseHas('inventories', ['name' => 'Beras']);
        $this->assertDatabaseHas('menus', ['name' => 'Nasi Goreng Spesial']);
    }
}
