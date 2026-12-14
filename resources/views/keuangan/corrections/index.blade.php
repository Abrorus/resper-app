@extends('layouts.app')

@section('title', 'Koreksi Transaksi')

@php $rp = fn ($n) => 'Rp ' . number_format($n, 0, ',', '.'); @endphp

@section('content')
    <p class="mb-1.5 text-[0.9rem] text-[#5a6b66]">Keuangan / Koreksi Transaksi</p>
    @include('keuangan._tabs')

    <div class="mb-6">
        <h1 class="font-['Bricolage_Grotesque',sans-serif] text-[2.1rem] font-bold leading-tight tracking-tight">Koreksi Transaksi</h1>
        <p class="mt-1.5 max-w-2xl text-[#5a6b66]">
            Pilih transaksi yang salah input, lalu tekan Koreksi. Setiap perubahan dan penghapusan dicatat di riwayat koreksi.
        </p>
    </div>

    @include('keuangan._flash')

    {{-- Daftar seluruh transaksi tercatat --}}
    <section class="mb-6 rounded-xl border border-[#dce3e0] bg-white px-4 pb-4 pt-5 md:px-6 md:pb-5" aria-labelledby="judul-transaksi">
        <div class="mb-4 flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 id="judul-transaksi" class="font-['Bricolage_Grotesque',sans-serif] text-xl font-semibold">Transaksi tercatat</h2>
                <p class="mt-0.5 text-[0.92rem] text-[#5a6b66]">{{ $transactions->total() }} transaksi{{ $jenis !== '' || $cari !== '' ? ' sesuai filter' : '' }}</p>
            </div>
            <form method="GET" action="{{ route('finance.corrections.index') }}" class="flex w-full flex-wrap items-center gap-2 md:w-auto">
                <label class="flex min-w-0 basis-full items-center gap-2 rounded-lg border border-[#dce3e0] px-3 py-2 text-[#5a6b66] md:basis-auto focus-within:border-[#0b3d31] focus-within:ring-3 focus-within:ring-[#0b3d31]/12 md:w-60">
                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <input type="search" name="cari" value="{{ $cari }}" placeholder="Cari transaksi" aria-label="Cari transaksi" class="w-full bg-transparent text-[#13211e] outline-none">
                </label>
                <select name="jenis" aria-label="Filter jenis transaksi" class="min-w-0 flex-1 rounded-lg border border-[#dce3e0] bg-white px-3 py-2 outline-none focus:border-[#0b3d31] md:flex-none">
                    <option value="">Semua jenis</option>
                    <option value="Penjualan" @selected($jenis === 'Penjualan')>Penjualan</option>
                    <option value="Pengeluaran" @selected($jenis === 'Pengeluaran')>Pengeluaran</option>
                </select>
                <button type="submit" class="cursor-pointer rounded-lg border border-[#0b3d31] px-3.5 py-2 font-semibold text-[#0b3d31] hover:bg-[#0b3d31] hover:text-white">Terapkan Filter</button>
                @if ($jenis !== '' || $cari !== '')
                    <a href="{{ route('finance.corrections.index') }}" class="px-1 text-[0.92rem] text-[#5a6b66] underline hover:text-[#13211e]">Batalkan Filter</a>
                @endif
            </form>
        </div>

        @if ($transactions->isEmpty())
            <p class="rounded-lg border border-dashed border-[#dce3e0] px-6 py-10 text-center text-[#5a6b66]">
                {{ $jenis !== '' || $cari !== '' ? 'Tidak ada transaksi yang cocok dengan filter. Ubah kata kunci atau jenis transaksi.' : 'Belum ada transaksi yang tercatat.' }}
            </p>
        @else
            <table class="block w-full border-collapse md:table">
                <thead class="hidden md:table-header-group">
                    <tr class="border-b border-[#dce3e0] text-left text-[0.88rem] text-[#5a6b66]">
                        <th class="p-3 font-medium">Tanggal</th>
                        <th class="p-3 font-medium">Transaksi</th>
                        <th class="p-3 font-medium">Jenis</th>
                        <th class="p-3 font-medium">Dicatat oleh</th>
                        <th class="p-3 text-right font-medium">Nominal</th>
                        <th class="p-3"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody class="block md:table-row-group">
                    @foreach ($transactions as $t)
                        @php $masuk = $t['jenis'] === 'Penjualan'; @endphp
                        <tr class="grid grid-cols-[minmax(0,1fr)_auto] [overflow-wrap:anywhere] gap-x-3 gap-y-1.5 border-b border-[#dce3e0] py-3.5 hover:bg-[#f8faf9] md:table-row md:py-0">
                            <td class="col-start-1 row-start-3 text-[0.85rem] tabular-nums text-[#5a6b66] md:table-cell md:p-3 md:text-[15px] md:text-[#13211e]">{{ $t['tanggal']->format('d/m/Y') }}</td>
                            <td class="col-start-1 row-start-1 md:table-cell md:p-3">
                                <b class="font-semibold">{{ $t['ket'] }}</b>
                                <small class="block text-[0.85rem] text-[#5a6b66]">{{ $t['sub'] }}</small>
                            </td>
                            <td class="col-start-1 row-start-2 md:table-cell md:p-3">
                                <span class="rounded-full px-2 py-px text-[0.8rem] font-semibold {{ $masuk ? 'bg-[#e2f1ea] text-[#0e5f46]' : 'bg-[#f9e5e3] text-[#a32c26]' }}">{{ $t['jenis'] }}</span>
                            </td>
                            <td class="hidden text-[#5a6b66] md:table-cell md:p-3">{{ $t['oleh'] ?? 'Tidak diketahui' }}</td>
                            <td class="col-start-2 row-start-1 whitespace-nowrap text-right font-semibold tabular-nums md:table-cell md:p-3 {{ $masuk ? 'text-[#12795a]' : 'text-[#c2362f]' }}">{{ $masuk ? '+' : '-' }} {{ $rp($t['nominal']) }}</td>
                            <td class="col-start-2 row-start-2 md:table-cell md:w-px md:p-3">
                                <div class="flex justify-end">
                                    <a href="{{ $t['url'] }}" class="whitespace-nowrap rounded-md border border-[#dce3e0] bg-white px-3 py-1 text-[0.88rem] hover:border-[#13211e]" aria-label="Koreksi {{ $t['ket'] }}">Koreksi</a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="mt-4">{{ $transactions->onEachSide(1)->links() }}</div>
        @endif
    </section>

    {{-- Riwayat koreksi (TransactionLog) --}}
    <section id="riwayat" class="rounded-xl border border-[#dce3e0] bg-white px-4 pb-4 pt-5 md:px-6 md:pb-5" aria-labelledby="judul-riwayat">
        <h2 id="judul-riwayat" class="font-['Bricolage_Grotesque',sans-serif] text-xl font-semibold">Riwayat koreksi</h2>
        <p class="mb-2 mt-0.5 text-[0.92rem] text-[#5a6b66]">Data lama, data baru, dan waktu setiap koreksi.</p>

        @forelse ($logs as $log)
            @if ($loop->first)<ol class="flex flex-col">@endif
            <li class="grid gap-x-5 gap-y-1 border-t border-[#dce3e0] py-4 md:grid-cols-[170px_1fr]">
                <div class="text-[0.88rem] text-[#5a6b66]">
                    <time datetime="{{ $log->created_at->toIso8601String() }}" class="block font-medium text-[#13211e]">{{ $log->created_at->locale('id')->translatedFormat('d M Y') }}</time>
                    {{ $log->created_at->format('H.i') }} WIB, {{ $log->user?->name ?? 'Pengguna' }}
                </div>
                <div>
                    <p class="flex flex-wrap items-center gap-2">
                        <b class="font-semibold">{{ $log->transaction_type }} {{ $log->label }}</b>
                        <span class="rounded-full px-2 py-px text-[0.78rem] font-semibold {{ $log->action === 'hapus' ? 'bg-[#f9e5e3] text-[#a32c26]' : 'bg-[#fbf1d9] text-[#8a5d00]' }}">{{ $log->action === 'hapus' ? 'Dihapus' : 'Diubah' }}</span>
                    </p>
                    <ul class="mt-1 text-[0.95rem]">
                        @foreach ($log->changes() as $perubahan)<li>{{ $perubahan }}</li>@endforeach
                    </ul>
                </div>
            </li>
            @if ($loop->last)</ol>@endif
        @empty
            <p class="mt-2 rounded-lg border border-dashed border-[#dce3e0] px-6 py-10 text-center text-[#5a6b66]">Belum ada koreksi transaksi. Semua transaksi masih sesuai input awal.</p>
        @endforelse

        <div class="mt-4">{{ $logs->fragment('riwayat')->links() }}</div>
    </section>
@endsection
