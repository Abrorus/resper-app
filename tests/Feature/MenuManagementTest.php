<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_manajer_bisa_melihat_menambah_mengubah_dan_menghapus_menu(): void
    {
        $manager = User::factory()->manager()->create();

        // Create: Nasi Goreng Seafood
        $this->actingAs($manager)
            ->post(route('order.menu.store'), [
                'name' => 'Nasi Goreng Seafood',
                'category' => 'Makanan Utama',
                'price' => 32000,
            ])
            ->assertRedirect(route('order.menu.index'))
            ->assertSessionHas('success');

        $menu = Menu::where('name', 'Nasi Goreng Seafood')->firstOrFail();
        $this->assertSame(32000, $menu->price);

        // Read & tampil di halaman Kelola Menu
        $this->actingAs($manager)
            ->get(route('order.menu.index'))
            ->assertOk()
            ->assertSee('Nasi Goreng Seafood');

        // Update harga
        $this->actingAs($manager)
            ->put(route('order.menu.update', $menu), [
                'name' => 'Nasi Goreng Seafood Spesial',
                'category' => 'Makanan Utama',
                'price' => 35000,
            ])
            ->assertRedirect(route('order.menu.index'));

        $this->assertSame('Nasi Goreng Seafood Spesial', $menu->fresh()->name);
        $this->assertSame(35000, $menu->fresh()->price);

        // Delete
        $this->actingAs($manager)
            ->delete(route('order.menu.destroy', $menu))
            ->assertRedirect(route('order.menu.index'));

        $this->assertDatabaseMissing('menus', ['id' => $menu->id]);
    }

    public function test_menu_baru_langsung_muncul_di_halaman_pemesanan_kasir(): void
    {
        $manager = User::factory()->manager()->create();
        $cashier = User::factory()->cashier()->create();

        $this->actingAs($manager)->post(route('order.menu.store'), [
            'name' => 'Nasi Goreng Seafood',
            'category' => 'Makanan Utama',
            'price' => 32000,
        ]);

        $this->actingAs($cashier)
            ->get(route('order.pesanan'))
            ->assertOk()
            ->assertSee('Nasi Goreng Seafood');
    }

    public function test_kasir_dan_staff_tidak_bisa_mengakses_kelola_menu(): void
    {
        $cashier = User::factory()->cashier()->create();
        $staff = User::factory()->staff()->create();

        $this->actingAs($cashier)->get(route('order.menu.index'))->assertForbidden();
        $this->actingAs($cashier)->post(route('order.menu.store'), [
            'name' => 'Menu Ilegal',
            'category' => 'Snack',
            'price' => 1000,
        ])->assertForbidden();

        $this->actingAs($staff)->get(route('order.menu.index'))->assertForbidden();
    }
}
