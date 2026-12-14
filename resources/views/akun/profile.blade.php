@extends('layouts.app')

@section('title', 'Profil')

@php
    $inputCls = 'h-11 w-full rounded-xl border border-[#dce3e0] bg-white px-3.5 text-sm outline-none transition focus:border-[#27AE60] focus:ring-4 focus:ring-[#27AE60]/15';
    $labelCls = 'mb-1.5 block text-sm font-medium';
    $errorCls = 'mt-1 text-xs text-red-600';
    $btnCls = 'cursor-pointer rounded-full bg-[#27AE60] px-5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-[#229954]';
    $badgeRole = match ($user->role) {
        \App\Enums\UserRole::Manager => 'bg-[#e6a417]/15 text-[#8a5a00]',
        \App\Enums\UserRole::Cashier => 'bg-[#27AE60]/15 text-[#1d6b3e]',
        default => 'bg-[#dce3e0] text-[#13211e]',
    };
@endphp

@section('content')
    <p class="mb-1.5 text-[0.9rem] text-[#5a6b66]">Akun / Profil</p>
    <h1 class="font-['Bricolage_Grotesque',sans-serif] text-[2.1rem] font-bold leading-tight tracking-tight">Profil Saya</h1>
    <p class="mt-1.5 text-[#5a6b66]">Perbarui data diri dan password akun Anda.</p>

    <div class="mt-6">
        @include('keuangan._flash')
    </div>

    <div class="grid gap-6 lg:grid-cols-[300px_1fr]">
        {{-- Ringkasan akun (hanya baca) --}}
        <section class="h-fit rounded-2xl border border-[#dce3e0] bg-white p-6">
            <div class="flex items-center gap-4">
                <div class="grid h-14 w-14 shrink-0 place-items-center rounded-full bg-[#e9efe9] text-xl font-bold text-[#0b3d31]" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</div>
                <div class="min-w-0">
                    <p class="truncate font-semibold">{{ $user->name }}</p>
                    <p class="truncate text-sm text-[#5a6b66]">{{ $user->email }}</p>
                </div>
            </div>
            <dl class="mt-5 space-y-3 border-t border-[#dce3e0] pt-5 text-sm">
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-[#5a6b66]">Role</dt>
                    <dd><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $badgeRole }}">{{ $user->role->label() }}</span></dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-[#5a6b66]">Status</dt>
                    <dd><span class="rounded-full bg-[#27AE60]/15 px-2.5 py-1 text-xs font-semibold text-[#1d6b3e]">{{ $user->account_status->label() }}</span></dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-[#5a6b66]">Terdaftar</dt>
                    <dd>{{ $user->created_at?->translatedFormat('d M Y') ?? '-' }}</dd>
                </div>
            </dl>
            <p class="mt-5 rounded-xl bg-[#f1f4f2] px-3.5 py-2.5 text-xs text-[#5a6b66]">Role dan status akun hanya bisa diubah oleh Manajer.</p>
        </section>

        <div class="space-y-6">
            {{-- Data profil --}}
            <section class="rounded-2xl border border-[#dce3e0] bg-white p-6">
                <h2 class="text-lg font-semibold">Data Profil</h2>
                <form method="POST" action="{{ route('akun.profile.update') }}" novalidate class="mt-4 space-y-4">
                    @csrf
                    @method('PUT')

                    <div>
                        <label for="profile-name" class="{{ $labelCls }}">Nama <span class="text-red-500">*</span></label>
                        <input id="profile-name" type="text" name="name" value="{{ old('name', $user->name) }}" required maxlength="100" autocomplete="name" class="{{ $inputCls }}">
                        @error('name', 'profile')<p class="{{ $errorCls }}">{{ $message }}</p>@enderror
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label for="profile-email" class="{{ $labelCls }}">Email <span class="text-red-500">*</span></label>
                            <input id="profile-email" type="email" name="email" value="{{ old('email', $user->email) }}" required maxlength="255" autocomplete="email" class="{{ $inputCls }}">
                            @error('email', 'profile')<p class="{{ $errorCls }}">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="profile-phone" class="{{ $labelCls }}">Nomor Telepon</label>
                            <input id="profile-phone" type="tel" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="20" autocomplete="tel" class="{{ $inputCls }}">
                            @error('phone', 'profile')<p class="{{ $errorCls }}">{{ $message }}</p>@enderror
                        </div>
                    </div>

                    <div>
                        <label for="profile-current_password" class="{{ $labelCls }}">Password Saat Ini</label>
                        <input id="profile-current_password" type="password" name="current_password" autocomplete="current-password" class="{{ $inputCls }} md:max-w-sm">
                        <p class="mt-1 text-xs text-[#5a6b66]">Wajib diisi hanya jika Anda mengganti email. Email baru dipakai untuk login dan Lupa Password.</p>
                        @error('current_password', 'profile')<p class="{{ $errorCls }}">{{ $message }}</p>@enderror
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="{{ $btnCls }}">Simpan Profil</button>
                    </div>
                </form>
            </section>

            {{-- Ganti password --}}
            <section class="rounded-2xl border border-[#dce3e0] bg-white p-6">
                <h2 class="text-lg font-semibold">Ganti Password</h2>
                <p class="mt-1 text-sm text-[#5a6b66]">Setelah password diganti, sesi login di perangkat lain akan dikeluarkan.</p>
                <form method="POST" action="{{ route('akun.password.update') }}" novalidate class="mt-4 space-y-4">
                    @csrf
                    @method('PUT')

                    <div>
                        <label for="password-current_password" class="{{ $labelCls }}">Password Saat Ini <span class="text-red-500">*</span></label>
                        <input id="password-current_password" type="password" name="current_password" required autocomplete="current-password" class="{{ $inputCls }} md:max-w-sm">
                        @error('current_password', 'password')<p class="{{ $errorCls }}">{{ $message }}</p>@enderror
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label for="password-password" class="{{ $labelCls }}">Password Baru <span class="text-red-500">*</span></label>
                            <input id="password-password" type="password" name="password" required minlength="8" autocomplete="new-password" class="{{ $inputCls }}">
                            @error('password', 'password')<p class="{{ $errorCls }}">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="password-password_confirmation" class="{{ $labelCls }}">Konfirmasi Password Baru <span class="text-red-500">*</span></label>
                            <input id="password-password_confirmation" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password" class="{{ $inputCls }}">
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="{{ $btnCls }}">Ganti Password</button>
                    </div>
                </form>
            </section>
        </div>
    </div>
@endsection
