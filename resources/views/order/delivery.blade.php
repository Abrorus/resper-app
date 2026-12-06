@extends('layouts.app')

@section('title', 'Delivery Order')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold sm:text-2xl">Delivery Order</h1>
            <p class="mt-1 text-sm text-gray-500">Pesanan masuk dari platform pihak ketiga (GoFood, GrabFood, ShopeeFood).</p>
        </div>
        <form method="POST" action="{{ route('order.simulate') }}">
            @csrf
            <button class="inline-flex items-center gap-2 rounded-xl bg-[#27AE60] px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-[#1f9a52]">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                Simulasi Pesanan Masuk
            </button>
        </form>
    </div>

    @if (session('success'))
        <div class="mt-5 rounded-xl bg-[#27AE60]/10 px-4 py-3 text-sm text-[#1d6b3e] ring-1 ring-[#27AE60]/20">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="mt-5 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-100">{{ session('error') }}</div>
    @endif

    <div class="mt-6 flex items-center gap-3 rounded-2xl bg-white px-4 py-2.5 shadow-sm ring-1 ring-gray-100 sm:w-fit">
        <span class="grid h-9 w-9 place-items-center rounded-xl bg-[#27AE60]/10 text-[#27AE60]">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M6 3h12v18l-3-2-3 2-3-2-3 2Z"/></svg>
        </span>
        <div class="leading-tight">
            <div class="text-lg font-semibold">{{ $orders->count() }}</div>
            <div class="text-xs text-gray-500">Pesanan Masuk</div>
        </div>
    </div>

    <div class="mt-5 grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($orders as $order)
            <div class="flex flex-col rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="font-semibold text-gray-900">{{ $order->order_number }}</p>
                        <p class="mt-0.5 text-xs text-gray-500">{{ $order->customer_name ?? '-' }}</p>
                    </div>
                    <span class="rounded-full bg-[#27AE60]/10 px-3 py-1 text-xs font-medium text-[#1d8a4c]">{{ $order->platform ?? '-' }}</span>
                </div>

                <table class="mt-4 w-full text-sm">
                    <thead>
                        <tr class="bg-[#27AE60]/5 text-xs font-medium uppercase tracking-wide text-gray-500">
                            <th class="px-3 py-2 text-left">Menu</th>
                            <th class="px-3 py-2 text-center">Jml</th>
                            <th class="px-3 py-2 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($order->items as $item)
                            <tr>
                                <td class="px-3 py-2 text-gray-800">{{ $item->menu_name }}</td>
                                <td class="px-3 py-2 text-center text-gray-600">{{ $item->quantity }}</td>
                                <td class="px-3 py-2 text-right font-medium">Rp {{ number_format($item->price * $item->quantity, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div class="mt-4 flex items-center justify-between border-t border-gray-100 pt-4">
                    <span class="font-semibold">Total</span>
                    <span class="text-lg font-semibold">Rp {{ number_format($order->total, 0, ',', '.') }}</span>
                </div>

                <div class="mt-4 flex gap-2">
                    <form method="POST" action="{{ route('order.process', $order) }}">
                        @csrf @method('PATCH')
                        <button class="rounded-xl bg-[#27AE60] px-4 py-2 text-xs font-medium text-white shadow-sm transition hover:bg-[#1f9a52]">Proses Pesanan</button>
                    </form>
                    <form method="POST" action="{{ route('order.destroy', $order) }}">
                        @csrf @method('DELETE')
                        <button class="rounded-xl border border-red-300 px-4 py-2 text-xs font-medium text-red-600 transition hover:bg-red-50">Batal</button>
                    </form>
                </div>
            </div>
        @empty
            <div class="rounded-2xl bg-white px-5 py-12 text-center text-sm text-gray-400 shadow-sm ring-1 ring-gray-100 md:col-span-2 xl:col-span-3">
                Belum ada pesanan masuk. Klik "Simulasi Pesanan Masuk" untuk mencoba.
            </div>
        @endforelse
    </div>
@endsection
