<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\Menu;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MenuController extends Controller
{
    public const CATEGORIES = ['Makanan Utama', 'Minuman', 'Snack', 'Dessert'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));

        $menus = Menu::query()
            ->with('ingredients')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->whereLike('name', "%{$search}%")
                        ->orWhereLike('category', "%{$search}%")
                        ->orWhereHas('ingredients', fn ($i) => $i->whereLike('name', "%{$search}%"));
                });
            })
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        return view('order.menu', [
            'menus' => $menus,
            'totalMenus' => Menu::count(),
            'categories' => self::CATEGORIES,
            'search' => $search,
            'inventories' => Inventory::orderBy('name')->get(['id', 'name', 'total']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('createMenu', $this->rules());

        $menu = Menu::create(Arr::only($data, ['name', 'category', 'price']));
        $this->syncIngredients($menu, $data['ingredients'] ?? []);

        return redirect()->route('order.menu.index')
            ->with('success', "Menu \"{$data['name']}\" berhasil ditambahkan dan kini tersedia di halaman Pemesanan.");
    }

    public function update(Request $request, Menu $menu): RedirectResponse
    {
        $data = $request->validateWithBag('updateMenu', $this->rules($menu));

        $menu->update(Arr::only($data, ['name', 'category', 'price']));

        if ($request->boolean('sync_ingredients')) {
            $this->syncIngredients($menu, $data['ingredients'] ?? []);
        }

        return redirect()->route('order.menu.index', $request->only('search'))
            ->with('success', "Menu \"{$menu->name}\" berhasil diperbarui.");
    }

    public function destroy(Request $request, Menu $menu): RedirectResponse
    {
        $name = $menu->name;
        $menu->delete();

        return redirect()->route('order.menu.index', $request->only('search'))
            ->with('success', "Menu \"{$name}\" berhasil dihapus.");
    }

    private function syncIngredients(Menu $menu, array $rows): void
    {
        $sync = collect($rows)
            ->mapWithKeys(fn ($row) => [(int) $row['inventory_id'] => ['quantity' => (int) $row['quantity']]])
            ->all();

        $menu->ingredients()->sync($sync);
    }

    private function rules(?Menu $menu = null): array
    {
        return [
            'name' => ['required', 'string', 'max:150', Rule::unique('menus', 'name')->ignore($menu?->id)],
            'category' => ['required', 'string', 'max:100'],
            'price' => ['required', 'integer', 'min:0'],
            'ingredients' => ['nullable', 'array'],
            'ingredients.*.inventory_id' => ['required', 'integer', 'exists:inventories,id'],
            'ingredients.*.quantity' => ['required', 'integer', 'min:1'],
        ];
    }
}
