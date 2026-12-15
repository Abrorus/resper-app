@extends('layouts.app')

@section('title', 'Pesanan')

@php
    $inputCls =
        'h-10 w-full rounded-xl border border-gray-200 bg-white px-3 text-sm outline-none transition focus:border-[#27AE60] focus:ring-4 focus:ring-[#27AE60]/15';
    $statusCls = [
        'pending' => 'bg-amber-50 text-amber-700',
        'processed' => 'bg-[#27AE60]/10 text-[#1d8a4c]',
        'cancelled' => 'bg-red-50 text-red-600',
    ];
@endphp

@section('content')
    <div x-data="pesanan(@js($menus), @js(old('items', [])))">
        <div>
            <h1 class="text-xl font-semibold sm:text-2xl">Pesanan</h1>
            <p class="mt-1 text-sm text-gray-500">Pilih menu, isi data pelanggan, lalu proses check out.</p>
        </div>

        @if (session('success'))
            <div class="mt-5 rounded-xl bg-[#27AE60]/10 px-4 py-3 text-sm text-[#1d6b3e] ring-1 ring-[#27AE60]/20">
                {{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="mt-5 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-100">{{ session('error') }}
            </div>
        @endif
        @if ($errors->any())
            <div class="mt-5 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-100">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            {{-- Kiri: Pilih Menu --}}
            <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100">
                <h2 class="font-semibold">Pilih Menu</h2>

                <label for="kategori" class="mb-1.5 mt-4 block text-sm font-medium text-gray-700">Kategori</label>
                <select id="kategori" x-model="kategori" class="{{ $inputCls }}">
                    <template x-for="k in kategoriList" :key="k">
                        <option :value="k" x-text="k"></option>
                    </template>
                </select>

                <p x-show="menus.length === 0" class="mt-4 text-sm text-gray-400">Belum ada menu. Tambahkan melalui Kelola
                    Menu.</p>

                <div class="mt-4 divide-y divide-gray-100">
                    <template x-for="m in menus.filter(m => m.category === kategori)" :key="m.id">
                        <div class="flex items-center gap-3 py-3">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-gray-900" x-text="m.name"></p>
                                <span
                                    class="mt-1 inline-block rounded-full bg-[#27AE60]/10 px-2.5 py-0.5 text-xs font-medium text-[#1d8a4c]"
                                    x-text="rupiah(m.price)"></span>
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button" x-on:click="kurang(m.id)" x-bind:disabled="!cart[m.id]"
                                    aria-label="Kurangi"
                                    class="grid h-8 w-8 place-items-center rounded-full bg-gray-100 text-gray-600 transition hover:bg-gray-200 disabled:opacity-40">−</button>
                                <span class="w-6 text-center text-sm font-medium" x-text="cart[m.id] || 0"></span>
                                <button type="button" x-on:click="tambah(m.id)" aria-label="Tambah"
                                    class="grid h-8 w-8 place-items-center rounded-full bg-[#27AE60] text-white transition hover:bg-[#1f9a52]">+</button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- Kanan: Detail Pesanan & Check Out --}}
            <form method="POST" action="{{ route('order.store') }}"
                class="h-fit rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100">
                @csrf
                <h2 class="font-semibold">Detail Pesanan & Check Out</h2>
                <p class="mt-1 text-xs text-gray-500">Nomor pesanan dibuat otomatis oleh sistem.</p>

                <div class="mt-4 grid gap-3 sm:grid-cols-3">
                    <div class="sm:col-span-3">
                        <label for="customer_name" class="mb-1.5 block text-sm font-medium text-gray-700">Nama Pelanggan
                            <span class="text-red-500">*</span></label>
                        <input id="customer_name" type="text" name="customer_name" value="{{ old('customer_name') }}"
                            required maxlength="100" class="{{ $inputCls }}">
                    </div>
                    <div>
                        <label for="guest_count" class="mb-1.5 block text-sm font-medium text-gray-700">Jumlah Tamu <span
                                class="text-red-500">*</span></label>
                        <input id="guest_count" type="number" min="1" name="guest_count"
                            value="{{ old('guest_count') }}" required class="{{ $inputCls }}">
                    </div>
                    <div>
                        <label for="table_number" class="mb-1.5 block text-sm font-medium text-gray-700">Nomor Meja <span
                                class="text-red-500">*</span></label>
                        <input id="table_number" type="text" name="table_number" value="{{ old('table_number') }}"
                            required maxlength="10" class="{{ $inputCls }}">
                    </div>
                </div>

                <div class="mt-5 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-[#27AE60]/5 text-xs font-medium uppercase tracking-wide text-gray-500">
                                <th class="px-3 py-2.5 text-left">Menu</th>
                                <th class="px-3 py-2.5 text-right">Harga</th>
                                <th class="px-3 py-2.5 text-center">Jumlah</th>
                                <th class="px-3 py-2.5 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <template x-for="item in items" :key="item.id">
                                <tr>
                                    <td class="px-3 py-2.5 font-medium text-gray-900" x-text="item.name"></td>
                                    <td class="px-3 py-2.5 text-right text-gray-600" x-text="rupiah(item.price)"></td>
                                    <td class="px-3 py-2.5 text-center" x-text="item.qty"></td>
                                    <td class="px-3 py-2.5 text-right font-semibold" x-text="rupiah(item.subtotal)"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <p x-show="items.length === 0" class="px-3 py-4 text-center text-sm text-gray-400">Belum ada item. Tekan
                        + pada menu.</p>
                </div>

                <template x-for="(item, i) in items" :key="'h' + item.id">
                    <div>
                        <input type="hidden" :name="`items[${i}][menu_id]`" :value="item.id">
                        <input type="hidden" :name="`items[${i}][quantity]`" :value="item.qty">
                    </div>
                </template>

                <div class="mt-4 flex items-center justify-between border-t border-gray-100 pt-4">
                    <span class="font-semibold">Total</span>
                    <span class="text-lg font-semibold" x-text="rupiah(total)"></span>
                </div>

                <div class="mt-5 flex gap-2">
                    <button type="submit" x-bind:disabled="items.length === 0"
                        class="rounded-xl bg-[#27AE60] px-5 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-[#1f9a52] disabled:opacity-40">Proses
                        Pesanan</button>
                    <button type="button" x-on:click="cart = {}"
                        class="rounded-xl border border-gray-300 px-5 py-2.5 text-sm font-medium text-gray-600 transition hover:bg-gray-50">Batal</button>
                </div>
            </form>
        </div>

        {{-- Riwayat Pesanan --}}
        <h2 class="mb-3 mt-8 font-semibold">Riwayat Pesanan</h2>
        <p class="-mt-2 mb-3 text-xs text-gray-500">Pesanan berstatus Pending diproses saat transaksinya dicatat di menu
            Keuangan.</p>
        <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-100">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-sm">
                    <thead>
                        <tr class="bg-[#27AE60]/5 text-xs font-medium uppercase tracking-wide text-gray-500">
                            <th class="px-5 py-4 text-left">No. Pesanan</th>
                            <th class="px-4 py-4 text-left">Pelanggan</th>
                            <th class="px-4 py-4 text-center">Meja</th>
                            <th class="px-4 py-4 text-right">Total</th>
                            <th class="px-4 py-4 text-center">Status</th>
                            <th class="px-5 py-4 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($orders as $order)
                            <tr class="transition hover:bg-[#27AE60]/[0.03]">
                                <td class="px-5 py-4 font-medium text-gray-900">{{ $order->order_number }}</td>
                                <td class="px-4 py-4 text-gray-600">{{ $order->customer_name ?? '-' }}</td>
                                <td class="px-4 py-4 text-center text-gray-600">{{ $order->table_number ?? '-' }}</td>
                                <td class="px-4 py-4 text-right font-semibold text-gray-800">Rp
                                    {{ number_format($order->total, 0, ',', '.') }}</td>
                                <td class="px-4 py-4 text-center">
                                    <span
                                        class="rounded-full px-3 py-1 text-xs font-medium {{ $statusCls[$order->status] ?? 'bg-gray-100 text-gray-600' }}">{{ ucfirst($order->status) }}</span>
                                </td>
                                <td class="px-5 py-4 text-center">
                                    @if ($order->status === 'pending')
                                        <form method="POST" action="{{ route('order.destroy', $order) }}"
                                            onsubmit="return confirm('Batalkan pesanan ini?')">
                                            @csrf @method('DELETE')
                                            <button
                                                class="rounded-lg px-2.5 py-1.5 text-xs font-medium text-red-600 transition hover:bg-red-50">Batal</button>
                                        </form>
                                    @else
                                        <span class="text-gray-300">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-12 text-center text-gray-400">Belum ada pesanan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('pesanan', (menus, oldItems = []) => ({
                menus,
                cart: Object.fromEntries(oldItems.map(i => [i.menu_id, Number(i.quantity)])),
                kategori: menus.length ? menus[0].category : '',
                get kategoriList() {
                    return [...new Set(this.menus.map(m => m.category))];
                },
                get items() {
                    return this.menus.filter(m => this.cart[m.id]).map(m => ({
                        ...m,
                        qty: this.cart[m.id],
                        subtotal: m.price * this.cart[m.id],
                    }));
                },
                get total() {
                    return this.items.reduce((s, i) => s + i.subtotal, 0);
                },
                tambah(id) {
                    this.cart[id] = (this.cart[id] || 0) + 1;
                },
                kurang(id) {
                    if (this.cart[id] > 1) this.cart[id]--;
                    else delete this.cart[id];
                },
                rupiah(n) {
                    return 'Rp ' + Number(n).toLocaleString('id-ID');
                },
            }));
        });
    </script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.9/dist/cdn.min.js"></script>
@endpush
