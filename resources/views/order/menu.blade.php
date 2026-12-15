@extends('layouts.app')

@section('title', 'Kelola Menu')

@php
    $inputCls =
        'h-11 w-full rounded-xl border border-gray-200 bg-white px-3.5 text-sm outline-none transition focus:border-[#27AE60] focus:ring-4 focus:ring-[#27AE60]/15';
@endphp

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold sm:text-2xl">Kelola Menu Restoran</h1>
            <p class="mt-1 text-sm text-gray-500">Tambah, ubah, atau hapus daftar menu, harga jual, dan bahan per porsi
                (khusus Manajer Restoran).</p>
        </div>
        <button type="button" id="btn-add-menu"
            class="inline-flex items-center gap-2 rounded-xl bg-[#27AE60] px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-[#1f9a52]">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
            </svg>
            Tambah Menu
        </button>
    </div>

    @if (session('success'))
        <div class="mt-5 rounded-xl bg-[#27AE60]/10 px-4 py-3 text-sm text-[#1d6b3e] ring-1 ring-[#27AE60]/20">
            {{ session('success') }}</div>
    @endif
    @if ($errors->createMenu->any() || $errors->updateMenu->any())
        <div class="mt-5 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-100">
            @foreach ($errors->createMenu->all() as $err)
                <p>{{ $err }}</p>
            @endforeach
            @foreach ($errors->updateMenu->all() as $err)
                <p>{{ $err }}</p>
            @endforeach
        </div>
    @endif

    {{-- Toolbar --}}
    <div class="mt-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3 rounded-2xl bg-white px-4 py-2.5 shadow-sm ring-1 ring-gray-100">
            <span class="grid h-9 w-9 place-items-center rounded-xl bg-[#27AE60]/10 text-[#27AE60]">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25" />
                </svg>
            </span>
            <div class="leading-tight">
                <div class="text-lg font-semibold">{{ $totalMenus }}</div>
                <div class="text-xs text-gray-500">Total Menu</div>
            </div>
        </div>

        <form method="GET" action="{{ route('order.menu.index') }}" class="relative w-full sm:w-80">
            <input type="text" name="search" value="{{ $search }}" placeholder="Cari nama atau kategori menu..."
                id="menu-search" autocomplete="off"
                class="h-11 w-full rounded-2xl border-0 bg-white pl-4 pr-11 text-sm shadow-sm ring-1 ring-gray-100 outline-none transition focus:ring-2 focus:ring-[#27AE60]/40">
            <button type="submit" aria-label="Cari"
                class="absolute right-2 top-1/2 grid h-8 w-8 -translate-y-1/2 place-items-center rounded-lg text-gray-500 transition hover:bg-[#27AE60]/10 hover:text-[#27AE60]">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                </svg>
            </button>
        </form>
    </div>

    {{-- Tabel Daftar Menu --}}
    <div class="mt-5 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-100">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-sm">
                <thead>
                    <tr class="bg-[#27AE60]/5 text-xs font-medium uppercase tracking-wide text-gray-500">
                        <th class="w-14 px-5 py-4 text-left">No</th>
                        <th class="px-4 py-4 text-left">Nama Menu</th>
                        <th class="px-4 py-4 text-center">Kategori</th>
                        <th class="px-4 py-4 text-left">Bahan per Porsi</th>
                        <th class="px-4 py-4 text-right">Harga</th>
                        <th class="w-36 px-5 py-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($menus as $menu)
                        <tr class="menu-row transition hover:bg-[#27AE60]/[0.03]"
                            data-search="{{ strtolower($menu->name . ' ' . $menu->category . ' ' . $menu->ingredients->pluck('name')->implode(' ')) }}">
                            <td class="menu-no px-5 py-4 text-gray-500">{{ $loop->iteration }}.</td>
                            <td class="px-4 py-4 font-medium text-gray-900">{{ $menu->name }}</td>
                            <td class="px-4 py-4 text-center">
                                <span
                                    class="rounded-full bg-[#27AE60]/10 px-3 py-1 text-xs font-medium text-[#1d8a4c]">{{ $menu->category }}</span>
                            </td>
                            <td class="px-4 py-4 text-xs text-gray-600">
                                @forelse ($menu->ingredients as $bahan)
                                    <span
                                        class="mb-1 mr-1 inline-block rounded bg-gray-100 px-2 py-0.5">{{ $bahan->name }}
                                        × {{ $bahan->pivot->quantity }}</span>
                                @empty
                                    <span class="text-gray-400">-</span>
                                @endforelse
                            </td>
                            <td class="px-4 py-4 text-right font-semibold text-gray-800">Rp
                                {{ number_format($menu->price, 0, ',', '.') }}</td>
                            <td class="px-5 py-4 text-center">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button"
                                        class="btn-edit-menu rounded-lg px-2.5 py-1.5 text-xs font-medium text-[#1d8a4c] transition hover:bg-[#27AE60]/10"
                                        data-action="{{ route('order.menu.update', $menu) }}"
                                        data-name="{{ $menu->name }}" data-category="{{ $menu->category }}"
                                        data-price="{{ $menu->price }}"
                                        data-ingredients="{{ $menu->ingredients->map(fn($b) => ['inventory_id' => $b->id, 'quantity' => $b->pivot->quantity])->values()->toJson() }}">Edit</button>
                                    <button type="button"
                                        class="btn-delete-menu rounded-lg px-2.5 py-1.5 text-xs font-medium text-red-600 transition hover:bg-red-50"
                                        data-action="{{ route('order.menu.destroy', $menu) }}"
                                        data-name="{{ $menu->name }}">Hapus</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center text-gray-400">Belum ada data menu. Klik
                                "Tambah Menu" untuk menambahkan.</td>
                        </tr>
                    @endforelse
                    <tr id="menu-empty-search" class="hidden">
                        <td colspan="6" class="px-5 py-12 text-center text-gray-400">Tidak ada menu yang cocok dengan
                            pencarian.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('modals')
    {{-- Modal Tambah Menu --}}
    <div id="modal-create-menu"
        class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-900/30 p-4 backdrop-blur-sm">
        <form method="POST" action="{{ route('order.menu.store') }}"
            class="max-h-[90vh] w-full max-w-md overflow-y-auto rounded-3xl bg-white pb-6 shadow-2xl">
            @csrf
            <div class="flex items-center justify-between border-b border-gray-100 px-6 py-5">
                <h3 class="text-lg font-semibold">Tambah Menu Baru</h3>
                <div class="flex gap-2">
                    <button type="button" data-close-menu
                        class="rounded-lg border border-red-300 px-4 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50">BATAL</button>
                    <button type="submit"
                        class="rounded-lg bg-[#27AE60] px-4 py-1.5 text-xs font-medium text-white shadow-sm hover:bg-[#1f9a52]">SIMPAN</button>
                </div>
            </div>
            <div class="space-y-4 px-6 pt-5">
                <div>
                    <label for="create-menu-name" class="mb-1.5 block text-sm font-medium text-gray-700">Nama Menu</label>
                    <input id="create-menu-name" type="text" name="name" required
                        placeholder="Contoh: Nasi Goreng Seafood" value="{{ old('name') }}"
                        class="{{ $inputCls }}">
                </div>
                <div>
                    <label for="create-menu-category"
                        class="mb-1.5 block text-sm font-medium text-gray-700">Kategori</label>
                    <select id="create-menu-category" name="category" required class="{{ $inputCls }}">
                        @foreach ($categories as $cat)
                            <option value="{{ $cat }}" @selected(old('category') === $cat)>{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="create-menu-price" class="mb-1.5 block text-sm font-medium text-gray-700">Harga
                        (Rp)</label>
                    <input id="create-menu-price" type="number" name="price" min="0" required
                        placeholder="Contoh: 32000" value="{{ old('price') }}" class="{{ $inputCls }}">
                </div>
                @include('order._ingredients')
            </div>
        </form>
    </div>

    {{-- Modal Edit Menu --}}
    <div id="modal-edit-menu"
        class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-900/30 p-4 backdrop-blur-sm">
        <form id="form-edit-menu" method="POST" action="#"
            class="max-h-[90vh] w-full max-w-md overflow-y-auto rounded-3xl bg-white pb-6 shadow-2xl">
            @csrf @method('PUT')
            <input type="hidden" name="search" value="{{ $search }}">
            <input type="hidden" name="sync_ingredients" value="1">
            <div class="flex items-center justify-between border-b border-gray-100 px-6 py-5">
                <h3 class="text-lg font-semibold">Edit Menu</h3>
                <div class="flex gap-2">
                    <button type="button" data-close-menu
                        class="rounded-lg border border-red-300 px-4 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50">BATAL</button>
                    <button type="submit"
                        class="rounded-lg bg-[#27AE60] px-4 py-1.5 text-xs font-medium text-white shadow-sm hover:bg-[#1f9a52]">SIMPAN</button>
                </div>
            </div>
            <div class="space-y-4 px-6 pt-5">
                <div>
                    <label for="edit-menu-name" class="mb-1.5 block text-sm font-medium text-gray-700">Nama Menu</label>
                    <input id="edit-menu-name" type="text" name="name" required class="{{ $inputCls }}">
                </div>
                <div>
                    <label for="edit-menu-category"
                        class="mb-1.5 block text-sm font-medium text-gray-700">Kategori</label>
                    <select id="edit-menu-category" name="category" required class="{{ $inputCls }}">
                        @foreach ($categories as $cat)
                            <option value="{{ $cat }}">{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="edit-menu-price" class="mb-1.5 block text-sm font-medium text-gray-700">Harga (Rp)</label>
                    <input id="edit-menu-price" type="number" name="price" min="0" required
                        class="{{ $inputCls }}">
                </div>
                @include('order._ingredients')
            </div>
        </form>
    </div>

    {{-- Modal Hapus Menu --}}
    <div id="modal-delete-menu"
        class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-900/30 p-4 backdrop-blur-sm">
        <form id="form-delete-menu" method="POST" action="#"
            class="relative w-full max-w-sm rounded-3xl bg-white p-8 text-center shadow-2xl">
            @csrf @method('DELETE')
            <input type="hidden" name="search" value="{{ $search }}">
            <h3 class="text-lg font-semibold">Hapus Menu</h3>
            <p class="mt-2 text-sm text-gray-500">Yakin ingin menghapus menu <strong id="delete-menu-name"
                    class="text-gray-800"></strong>?</p>
            <div class="mt-6 flex justify-center gap-3">
                <button type="button" data-close-menu
                    class="rounded-lg border border-gray-300 px-5 py-2 text-xs font-medium text-gray-600 hover:bg-gray-50">BATAL</button>
                <button type="submit"
                    class="rounded-lg bg-red-500 px-5 py-2 text-xs font-medium text-white shadow-sm hover:bg-red-600">YA,
                    HAPUS</button>
            </div>
        </form>
    </div>
@endpush

@push('scripts')
    <script>
        const openMenuModal = id => {
            const m = document.getElementById(id);
            m.classList.remove('hidden');
            m.classList.add('flex');
        };
        const closeMenuModals = () => ['modal-create-menu', 'modal-edit-menu', 'modal-delete-menu'].forEach(id => {
            const m = document.getElementById(id);
            m.classList.add('hidden');
            m.classList.remove('flex');
        });

        document.querySelectorAll('[data-close-menu]').forEach(b => b.addEventListener('click', closeMenuModals));
        ['modal-create-menu', 'modal-edit-menu', 'modal-delete-menu'].forEach(id => {
            document.getElementById(id).addEventListener('click', e => {
                if (e.target.id === id) closeMenuModals();
            });
        });

        // ---- Bahan per porsi ----
        const inventoryOptions = @json($inventories->map(fn($i) => ['id' => $i->id, 'name' => $i->name, 'total' => $i->total])->values());
        let ingredientIndex = 0;

        const toggleEmpty = block => {
            block.querySelector('.ingredient-empty')
                .classList.toggle('hidden', block.querySelector('.ingredient-rows').children.length > 0);
        };

        const addIngredientRow = (block, data = {}) => {
            const i = ingredientIndex++;
            const row = document.createElement('div');
            row.className = 'flex items-center gap-2';

            const select = document.createElement('select');
            select.name = `ingredients[${i}][inventory_id]`;
            select.required = true;
            select.className = 'h-10 flex-1 rounded-xl border border-gray-200 bg-white px-3 text-sm';
            inventoryOptions.forEach(o => select.add(
                new Option(`${o.name} (stok ${o.total})`, o.id, false, String(o.id) === String(data
                    .inventory_id))
            ));

            const qty = document.createElement('input');
            qty.type = 'number';
            qty.min = 1;
            qty.required = true;
            qty.name = `ingredients[${i}][quantity]`;
            qty.value = data.quantity || 1;
            qty.title = 'Jumlah bahan per porsi';
            qty.className = 'h-10 w-20 rounded-xl border border-gray-200 px-2 text-sm';

            const del = document.createElement('button');
            del.type = 'button';
            del.textContent = '✕';
            del.className = 'px-2 text-red-500';
            del.addEventListener('click', () => {
                row.remove();
                toggleEmpty(block);
            });

            row.append(select, qty, del);
            block.querySelector('.ingredient-rows').append(row);
            toggleEmpty(block);
        };

        const resetIngredients = (block, list = []) => {
            block.querySelector('.ingredient-rows').innerHTML = '';
            list.forEach(item => addIngredientRow(block, item));
            toggleEmpty(block);
        };

        document.querySelectorAll('.ingredient-block').forEach(block => {
            block.querySelector('.btn-add-ingredient').addEventListener('click', () => addIngredientRow(block));
            toggleEmpty(block);
        });

        // ---- Tombol-tombol ----
        document.getElementById('btn-add-menu').addEventListener('click', () => {
            resetIngredients(document.querySelector('#modal-create-menu .ingredient-block'));
            openMenuModal('modal-create-menu');
        });

        document.querySelectorAll('.btn-edit-menu').forEach(btn => btn.addEventListener('click', () => {
            document.getElementById('form-edit-menu').action = btn.dataset.action;
            document.getElementById('edit-menu-name').value = btn.dataset.name;
            document.getElementById('edit-menu-category').value = btn.dataset.category;
            document.getElementById('edit-menu-price').value = btn.dataset.price;
            resetIngredients(
                document.querySelector('#modal-edit-menu .ingredient-block'),
                JSON.parse(btn.dataset.ingredients || '[]')
            );
            openMenuModal('modal-edit-menu');
        }));

        document.querySelectorAll('.btn-delete-menu').forEach(btn => btn.addEventListener('click', () => {
            document.getElementById('form-delete-menu').action = btn.dataset.action;
            document.getElementById('delete-menu-name').textContent = btn.dataset.name;
            openMenuModal('modal-delete-menu');
        }));

        @if ($errors->createMenu->any())
            openMenuModal('modal-create-menu');
        @endif

        // ---- Pencarian langsung ----
        const searchInput = document.getElementById('menu-search');
        const menuRows = document.querySelectorAll('.menu-row');
        const emptySearchRow = document.getElementById('menu-empty-search');

        const filterMenus = () => {
            const q = searchInput.value.trim().toLowerCase();
            let visible = 0;
            menuRows.forEach(row => {
                const show = row.dataset.search.includes(q);
                row.classList.toggle('hidden', !show);
                if (show) {
                    visible++;
                    row.querySelector('.menu-no').textContent = visible + '.';
                }
            });
            if (emptySearchRow && menuRows.length > 0) {
                emptySearchRow.classList.toggle('hidden', visible > 0);
            }
        };

        searchInput.addEventListener('input', filterMenus);
        filterMenus();
    </script>
@endpush
