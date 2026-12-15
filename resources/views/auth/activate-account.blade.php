<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Aktivasi Akun | RESPER</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=2" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=poppins:400,500,600,700" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    $inputCls = fn (string $field) => 'w-full rounded-lg border py-2.5 pl-10 pr-3 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#27AE60]/20 '
        . ($errors->has($field) ? 'border-red-500' : 'border-gray-300 focus:border-[#27AE60]');
    $lock = '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>';
    $fields = [
        ['password', 'Password Baru', 'Minimal 8 karakter'],
        ['password_confirmation', 'Konfirmasi Password', 'Ulangi password baru'],
    ];
@endphp
<body class="min-h-screen bg-white font-['Poppins'] text-gray-900 antialiased">
<div class="flex min-h-screen">

    {{-- Kolom kiri: form --}}
    <div class="flex w-full flex-col px-8 py-10 sm:px-16 lg:w-1/2 lg:px-12">
        <a href="{{ url('/') }}" class="flex items-center gap-2 self-start">
            <img src="{{ asset('images/resper-logo.png') }}" alt="" class="h-9 w-auto">
            <span class="text-xl font-bold tracking-wide">RESPER</span>
        </a>

        <div class="mx-auto flex w-full max-w-md flex-1 flex-col">
            <div class="my-auto w-full py-12">
                @if ($user && $current)
                    <h1 class="text-2xl font-semibold">Aktivasi akun</h1>
                    <div class="mt-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                        Browser ini sedang masuk sebagai <span class="font-semibold">{{ $current->name }}</span> ({{ $current->role->label() }}).
                        Tautan ini untuk mengaktifkan akun <span class="font-semibold">{{ $user->email }}</span>.
                        Keluar dulu untuk melanjutkan aktivasi, atau buka tautan ini di browser/perangkat milik pegawai tersebut.
                    </div>

                    <form method="POST" action="{{ route('activation.logout', $token) }}" class="mt-6">
                        @csrf
                        <input type="hidden" name="email" value="{{ $user->email }}">
                        <button type="submit"
                                class="w-full rounded-full bg-[#27AE60] py-2.5 text-sm font-semibold text-white transition hover:bg-[#229954] focus:outline-none focus:ring-2 focus:ring-[#27AE60]/40">
                            Keluar dan lanjutkan aktivasi
                        </button>
                    </form>
                    <p class="mt-4 text-center text-xs">
                        <a href="{{ route('dashboard') }}" class="font-semibold text-[#27AE60] hover:underline">Kembali ke dashboard</a>
                    </p>
                @elseif ($user)
                    <h1 class="text-2xl font-semibold">Aktivasi akun</h1>
                    <p class="mt-1 text-sm text-gray-600">
                        Halo, {{ $user->name }}. Buat password untuk akun <span class="font-medium text-gray-900">{{ $user->email }}</span>.
                    </p>

                    <form method="POST" action="{{ route('activation.store') }}" class="mt-8 space-y-4" novalidate>
                        @csrf
                        <input type="hidden" name="token" value="{{ $token }}">
                        <input type="hidden" name="email" value="{{ $user->email }}">

                        @foreach ($fields as [$name, $label, $placeholder])
                            <div>
                                <label for="{{ $name }}" class="mb-1.5 block text-sm font-medium">
                                    {{ $label }} <span class="text-red-500">*</span>
                                </label>
                                <div class="relative">
                                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $lock !!}</svg>
                                    <input id="{{ $name }}" name="{{ $name }}" type="password"
                                           placeholder="{{ $placeholder }}" autocomplete="new-password" required
                                           @if ($name === 'password') autofocus @endif
                                           class="{{ $inputCls($name) }}">
                                </div>
                                @error($name)
                                    <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                        @endforeach

                        <button type="submit"
                                class="mt-2 w-full rounded-full bg-[#27AE60] py-2.5 text-sm font-semibold text-white transition hover:bg-[#229954] focus:outline-none focus:ring-2 focus:ring-[#27AE60]/40">
                            Aktifkan Akun
                        </button>
                    </form>
                @else
                    <h1 class="text-2xl font-semibold">Tautan aktivasi tidak valid</h1>
                    <div class="mt-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                        Tautan aktivasi ini tidak valid, sudah kedaluwarsa, atau sudah pernah dipakai.
                        Hubungi Manajer untuk mengirim ulang link aktivasi ke email Anda.
                    </div>
                    <p class="mt-6 text-xs">
                        Akun Anda sudah aktif?
                        <a href="{{ route('login') }}" class="font-semibold text-[#27AE60] hover:underline">Masuk</a>
                    </p>
                @endif
            </div>

            <p class="text-center text-xs text-gray-400">RESPER by Kelompok 6</p>
        </div>
    </div>

    {{-- Kolom kanan: foto (disembunyikan di layar kecil) --}}
    <div class="relative hidden overflow-hidden bg-gray-100 lg:block lg:w-1/2">
        <img src="{{ asset('images/resper-landingpage.webp') }}" alt="" class="absolute inset-0 h-full w-full object-cover object-bottom">
    </div>
</div>
</body>
</html>
