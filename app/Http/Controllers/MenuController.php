<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MenuController extends Controller
{
    public const CATEGORIES = ['Makanan Utama', 'Minuman', 'Snack', 'Dessert'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));

        $menus = Menu::query()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('category', 'like', "%{$search}%");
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
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('createMenu', $this->rules());

        Menu::create($data);

        return redirect()->route('order.menu.index')
            ->with('success', "Menu \"{$data['name']}\" berhasil ditambahkan dan kini tersedia di halaman Pemesanan.");
    }

    public function update(Request $request, Menu $menu): RedirectResponse
    {
        $data = $request->validateWithBag('updateMenu', $this->rules($menu));

        $menu->update($data);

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

    private function rules(?Menu $menu = null): array
    {
        return [
            'name' => ['required', 'string', 'max:150', Rule::unique('menus', 'name')->ignore($menu?->id)],
            'category' => ['required', 'string', 'max:100'],
            'price' => ['required', 'integer', 'min:0'],
        ];
    }
}
