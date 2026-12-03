<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verifikasi OTP | RESPER</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=poppins:400,500,600,700" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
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
                <h1 class="text-2xl font-semibold">Verifikasi OTP</h1>
                <p class="mt-1 text-sm text-gray-600">
                    Masukkan 6 digit kode yang kami kirim ke <span class="font-semibold text-gray-900">{{ $email }}</span>.
                    Kode berlaku {{ \App\Support\RegistrationOtp::EXPIRE_MINUTES }} menit.
                </p>

                @if (session('success'))
                    <div class="mt-6 rounded-lg border border-[#27AE60]/30 bg-[#27AE60]/10 px-4 py-3 text-sm text-[#1d6b3e]">{{ session('success') }}</div>
                @endif

                <form method="POST" action="{{ route('register.otp.verify') }}" class="mt-8 space-y-5" novalidate>
                    @csrf

                    <div>
                        <label for="otp" class="mb-1.5 block text-sm font-medium">
                            Kode OTP <span class="text-red-500">*</span>
                        </label>
                        <input id="otp" name="otp" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="6"
                               placeholder="••••••" autocomplete="one-time-code" autofocus required
                               @class([
                                   'w-full rounded-lg border px-3 py-2.5 text-center text-xl font-semibold tracking-[0.5em] placeholder:text-gray-300 focus:outline-none focus:ring-2 focus:ring-[#27AE60]/20',
                                   'border-red-500' => $errors->has('otp'),
                                   'border-gray-300 focus:border-[#27AE60]' => ! $errors->has('otp'),
                               ])>
                        @error('otp')
                            <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <button type="submit"
                            class="w-full rounded-full bg-[#27AE60] py-2.5 text-sm font-semibold text-white transition hover:bg-[#229954] focus:outline-none focus:ring-2 focus:ring-[#27AE60]/40">
                        Verifikasi
                    </button>
                </form>

                <form method="POST" action="{{ route('register.otp.resend') }}" class="mt-4 text-xs">
                    @csrf
                    Tidak menerima kode?
                    <button type="submit" id="resend-btn" data-wait="{{ $resendIn }}"
                            class="font-semibold text-[#27AE60] hover:underline disabled:cursor-not-allowed disabled:text-gray-400 disabled:no-underline">
                        Kirim Ulang
                    </button>
                    <span id="resend-timer" class="text-gray-500"></span>
                </form>

                <p class="mt-3 text-xs">
                    Salah email?
                    <a href="{{ route('register') }}" class="font-semibold text-[#27AE60] hover:underline">Daftar ulang</a>
                </p>
            </div>

            <p class="text-center text-xs text-gray-400">RESPER by Kelompok 6</p>
        </div>
    </div>

    {{-- Kolom kanan: foto (disembunyikan di layar kecil) --}}
    <div class="relative hidden overflow-hidden bg-gray-100 lg:block lg:w-1/2">
        <img src="{{ asset('images/resper-landingpage.webp') }}" alt="" class="absolute inset-0 h-full w-full object-cover object-bottom">
    </div>
</div>

<script>
    // Nonaktifkan "Kirim Ulang" selama masa jeda. Server tetap memeriksa jeda ini sendiri.
    (function () {
        const btn = document.getElementById('resend-btn');
        const timer = document.getElementById('resend-timer');
        let wait = parseInt(btn.dataset.wait, 10) || 0;

        function tick() {
            if (wait <= 0) {
                btn.disabled = false;
                timer.textContent = '';
                return;
            }
            btn.disabled = true;
            timer.textContent = '(' + wait + ' detik)';
            wait--;
            setTimeout(tick, 1000);
        }

        tick();
    })();
</script>
</body>
</html>
