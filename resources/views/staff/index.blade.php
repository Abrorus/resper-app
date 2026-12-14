@extends('layouts.app')

@section('title', 'Data Karyawan')

@php
    // Label dan warna badge Status Akun, serta helper isi ulang form setelah validasi gagal
    $accountBadge = [
        'none' => ['Tanpa akun', 'bg-gray-100 text-gray-600'],
        'pending' => ['Belum aktif', 'bg-yellow-100 text-yellow-800'],
        'active' => ['Aktif', 'bg-green-100 text-green-800'],
        'blocked' => ['Diblokir', 'bg-red-100 text-red-700'],
        'inactive' => ['Nonaktif', 'bg-gray-200 text-gray-700'],
    ];
    $editOld = fn (array $person, string $field, $default) => (string) old('_editing_staff') === (string) $person['db_id'] ? old($field, $default) : $default;
@endphp

@section('content')

<div class="max-w-6xl mx-auto p-8">

    <!-- PAGE TITLE -->
    <h2 class="text-2xl font-bold mb-2">
        Data Karyawan Restoran
    </h2>

    <p class="text-gray-500 mb-6">
        Kelola data karyawan restoran beserta akun login-nya.
    </p>

    <!-- STAFF NAVIGATION -->
    <div class="flex gap-3 mb-6">

        <a href="{{ route('staff.index') }}"
           class="px-5 py-3 bg-[#27AE60] text-white rounded-lg font-semibold">
            Data Karyawan
        </a>

        <a href="{{ route('staff.schedule') }}"
           class="px-5 py-3 bg-white border border-gray-200 text-gray-600 rounded-lg hover:bg-gray-100">
            Jadwal Karyawan
        </a>

    </div>

    <!-- SUCCESS MESSAGE -->
    @if(session('success'))
        <div class="bg-green-100 border border-green-300 text-green-800 p-4 rounded-lg mb-6">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="bg-red-100 border border-red-300 text-red-700 p-4 rounded-lg mb-6">
            {{ session('error') }}
        </div>
    @endif

    @if(session('info'))
        <div class="bg-yellow-50 border border-yellow-300 text-yellow-800 p-4 rounded-lg mb-6">
            {{ session('info') }}
        </div>
    @endif

    <!-- TOTAL STAFF -->
    <div class="bg-white rounded-xl shadow-sm p-6 mb-6">

        <p class="text-gray-500">
            Total Karyawan
        </p>

        <h3 class="text-3xl font-bold text-[#27AE60]">
            {{ count($staff) }}
        </h3>

    </div>

    <!-- ADD STAFF BUTTON -->
    <div class="flex justify-end mb-5">

        <button
            type="button"
            onclick="document.getElementById('addStaffModal').showModal()"
            class="bg-[#27AE60] hover:bg-[#229954] text-white px-6 py-3 rounded-full font-semibold cursor-pointer"
        >
            + Tambah Karyawan
        </button>

    </div>

    <!-- STAFF TABLE -->
    <div class="bg-white rounded-xl shadow-sm overflow-hidden">

        <div class="overflow-x-auto">

            <table class="w-full text-left">

                <thead class="bg-[#27AE60] text-white">
                    <tr>
                        <th class="p-4">ID Karyawan</th>
                        <th class="p-4">Name</th>
                        <th class="p-4">Jabatan</th>
                        <th class="p-4">Contact</th>
                        <th class="p-4">Email</th>
                        <th class="p-4">Hak Akses</th>
                        <th class="p-4">Status Akun</th>
                        <th class="p-4">Start Date</th>
                        <th class="p-4">Action</th>
                    </tr>
                </thead>

                <tbody>

                    @forelse($staff as $person)

                        <tr class="border-b border-gray-200">

                            <td class="p-4">
                                {{ $person['id'] }}
                            </td>

                            <td class="p-4">
                                {{ $person['name'] }}
                            </td>

                            <td class="p-4">
                                {{ $person['position'] }}
                            </td>

                            <td class="p-4">
                                {{ $person['contact'] }}
                            </td>

                            <td class="p-4">
                                {{ $person['email'] ?? '-' }}
                            </td>

                            <td class="p-4">
                                {{ $person['role_label'] ?? '-' }}
                            </td>

                            <td class="p-4">
                                <span class="inline-block whitespace-nowrap rounded-full px-3 py-1 text-xs font-semibold {{ $accountBadge[$person['account']][1] }}">
                                    {{ $accountBadge[$person['account']][0] }}
                                </span>
                            </td>

                            <td class="p-4">
                                {{ $person['start_date'] }}
                            </td>

                            <!-- ACTION BUTTONS -->
                            <td class="p-4">

                                <div class="flex items-center gap-2">

                                    <!-- EDIT BUTTON -->
                                    <button
                                        type="button"
                                        onclick="document.getElementById('editStaffModal{{ $person['db_id'] }}').showModal()"
                                        class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg font-medium cursor-pointer"
                                    >
                                        Edit
                                    </button>

                                    <!-- ACCOUNT ACTIONS -->
                                    @if($person['is_self'])

                                        <span class="text-sm text-gray-500 whitespace-nowrap">Akun Anda</span>

                                    @else

                                        @if($person['account'] === 'pending')
                                            <form action="{{ route('staff.activation.resend', $person['db_id']) }}" method="POST">
                                                @csrf
                                                <button
                                                    type="submit"
                                                    class="bg-[#27AE60] hover:bg-[#229954] text-white px-4 py-2 rounded-lg font-medium cursor-pointer whitespace-nowrap"
                                                >
                                                    Kirim Ulang Aktivasi
                                                </button>
                                            </form>
                                        @endif

                                        @if(in_array($person['account'], ['blocked', 'inactive'], true))
                                            <form action="{{ route('staff.status.update', $person['db_id']) }}" method="POST">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="status" value="active">
                                                <button
                                                    type="submit"
                                                    class="bg-[#27AE60] hover:bg-[#229954] text-white px-4 py-2 rounded-lg font-medium cursor-pointer whitespace-nowrap"
                                                >
                                                    {{ $person['account'] === 'blocked' ? 'Buka Blokir' : 'Aktifkan' }}
                                                </button>
                                            </form>
                                        @endif

                                        @if(in_array($person['account'], ['pending', 'active', 'blocked'], true))
                                            <form
                                                action="{{ route('staff.status.update', $person['db_id']) }}"
                                                method="POST"
                                                onsubmit="return confirm('Nonaktifkan akun ini? Karyawan tidak akan bisa login sampai diaktifkan lagi.')"
                                            >
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="status" value="inactive">
                                                <button
                                                    type="submit"
                                                    class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg font-medium cursor-pointer"
                                                >
                                                    Nonaktifkan
                                                </button>
                                            </form>
                                        @endif

                                    @endif

                                    <!-- DELETE FORM -->
                                    @unless($person['is_self'])
                                    <form
                                        action="{{ route('staff.destroy', $person['db_id']) }}"
                                        method="POST"
                                        onsubmit="return confirm('Apakah kamu yakin ingin menghapus data karyawan ini? Akun login-nya akan dinonaktifkan.')"
                                    >

                                        @csrf
                                        @method('DELETE')

                                        <button
                                            type="submit"
                                            class="bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg font-medium cursor-pointer"
                                        >
                                            Delete
                                        </button>

                                    </form>
                                    @endunless

                                </div>

                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td
                                colspan="9"
                                class="p-8 text-center text-gray-500"
                            >
                                Belum ada data karyawan.
                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

    </div>

    <!-- ACCOUNTS WITHOUT STAFF DATA -->
    @if(count($orphanAccounts))

        <div class="bg-white rounded-xl shadow-sm overflow-hidden mt-8">

            <div class="p-6 border-b border-gray-200">

                <h3 class="text-lg font-bold">
                    Akun tanpa data karyawan
                </h3>

                <p class="text-sm text-gray-500 mt-1">
                    Akun login ini belum terhubung ke data karyawan, jadi hak akses dan statusnya belum bisa diatur di tabel atas.
                    Klik "Lengkapi Data Karyawan" lalu isi ID karyawan, jabatan, kontak, dan tanggal mulai.
                    Akun mantan karyawan (Nonaktif) tidak ditampilkan. Tambah karyawan dengan email yang sama untuk mengaktifkannya lagi.
                </p>

            </div>

            <div class="overflow-x-auto">

                <table class="w-full text-left">

                    <thead class="bg-gray-50 text-gray-600">
                        <tr>
                            <th class="p-4">Name</th>
                            <th class="p-4">Email</th>
                            <th class="p-4">Hak Akses</th>
                            <th class="p-4">Status Akun</th>
                            <th class="p-4">Action</th>
                        </tr>
                    </thead>

                    <tbody>

                        @foreach($orphanAccounts as $account)

                            <tr class="border-b border-gray-200">

                                <td class="p-4">{{ $account['name'] }}</td>

                                <td class="p-4">{{ $account['email'] }}</td>

                                <td class="p-4">{{ $account['role_label'] }}</td>

                                <td class="p-4">{{ $account['status_label'] }}</td>

                                <td class="p-4">
                                    <button
                                        type="button"
                                        data-lengkapi-staf
                                        data-name="{{ $account['name'] }}"
                                        data-email="{{ $account['email'] }}"
                                        data-contact="{{ $account['phone'] }}"
                                        data-role="{{ $account['role'] }}"
                                        class="bg-[#27AE60] hover:bg-[#229954] text-white px-4 py-2 rounded-lg font-medium cursor-pointer whitespace-nowrap"
                                    >
                                        Lengkapi Data Karyawan
                                    </button>
                                </td>

                            </tr>

                        @endforeach

                    </tbody>

                </table>

            </div>

        </div>

        <!-- PREFILL ADD MODAL FROM ACCOUNT -->
        <script>
            document.addEventListener('click', function (event) {

                const button = event.target.closest('[data-lengkapi-staf]');

                if (!button) {
                    return;
                }

                const form = document.querySelector('#addStaffModal form');

                const field = name => form.elements.namedItem(name);

                form.reset();
                field('name').value = button.dataset.name;
                field('email').value = button.dataset.email;
                field('contact').value = button.dataset.contact || '';
                field('role').value = button.dataset.role;

                document.getElementById('addStaffModal').showModal();

            });
        </script>

    @endif

</div>


<!-- ADD STAFF MODAL -->
<dialog
    id="addStaffModal"
    class="m-auto w-full max-w-lg rounded-2xl p-0 shadow-xl backdrop:bg-black/50"
>

    <form
        action="{{ route('staff.store') }}"
        method="POST"
        class="p-6"
    >

        @csrf

        <!-- MODAL HEADER -->
        <div class="flex justify-between items-center mb-6">

            <h2 class="text-xl font-bold">
                Tambah Data Karyawan
            </h2>

            <button
                type="button"
                onclick="document.getElementById('addStaffModal').close()"
                class="text-gray-500 cursor-pointer"
            >
                ✕
            </button>

        </div>

        <!-- ADD VALIDATION ERRORS -->
        @if($errors->any() && !old('_editing_staff'))

            <div class="bg-red-100 border border-red-300 text-red-700 p-4 rounded-lg mb-5">

                <p class="font-semibold mb-2">
                    Please check your input:
                </p>

                <ul class="list-disc pl-5 text-sm">

                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach

                </ul>

            </div>

        @endif

        <!-- ADD FORM FIELDS -->
        <div class="space-y-4">

            <!-- NAME -->
            <div>
                <label class="block text-sm font-medium mb-2">
                    Nama Karyawan
                </label>

                <input
                    type="text"
                    name="name"
                    value="{{ old('_editing_staff') ? '' : old('name') }}"
                    placeholder="Masukkan nama karyawan"
                    maxlength="100"
                    required
                    class="w-full border border-gray-300 rounded-lg p-3"
                >
            </div>

            <!-- STAFF ID -->
            <div>
                <label class="block text-sm font-medium mb-2">
                    ID Karyawan
                </label>

                <input
                    type="text"
                    name="staff_id"
                    value="{{ old('_editing_staff') ? '' : old('staff_id') }}"
                    placeholder="Masukkan ID karyawan"
                    maxlength="20"
                    required
                    class="w-full border border-gray-300 rounded-lg p-3"
                >
            </div>

            <!-- CONTACT -->
            <div>
                <label class="block text-sm font-medium mb-2">
                    Contact
                </label>

                <input
                    type="tel"
                    name="contact"
                    value="{{ old('_editing_staff') ? '' : old('contact') }}"
                    placeholder="Enter phone number"
                    maxlength="30"
                    required
                    class="w-full border border-gray-300 rounded-lg p-3"
                >
            </div>

            <!-- START DATE -->
            <div>
                <label class="block text-sm font-medium mb-2">
                    Start Date
                </label>

                <input
                    type="date"
                    name="start_date"
                    value="{{ old('_editing_staff') ? '' : old('start_date') }}"
                    required
                    class="w-full border border-gray-300 rounded-lg p-3"
                >
            </div>

            <!-- POSITION -->
            <div>
                <label class="block text-sm font-medium mb-2">
                    Jabatan
                </label>

                <input
                    type="text"
                    name="position"
                    value="{{ old('_editing_staff') ? '' : old('position') }}"
                    placeholder="Contoh: Koki, Pelayan"
                    maxlength="100"
                    required
                    class="w-full border border-gray-300 rounded-lg p-3"
                >

                <p class="mt-1 text-xs text-gray-500">
                    Jabatan adalah posisi kerja (koki, pelayan). Hak akses di bawah menentukan menu yang bisa dibuka di sistem.
                </p>
            </div>

            <!-- EMAIL -->
            <div>
                <label class="block text-sm font-medium mb-2">
                    Email
                </label>

                <input
                    type="email"
                    name="email"
                    value="{{ old('_editing_staff') ? '' : old('email') }}"
                    placeholder="Enter email"
                    maxlength="255"
                    required
                    class="w-full border border-gray-300 rounded-lg p-3"
                >

                <p class="mt-1 text-xs text-gray-500">
                    Link aktivasi akun dikirim ke email ini. Karyawan membuat password sendiri lewat link tersebut.
                </p>
            </div>

            <!-- ROLE -->
            <div>
                <label class="block text-sm font-medium mb-2">
                    Hak Akses
                </label>

                <select
                    name="role"
                    required
                    class="w-full border border-gray-300 rounded-lg p-3 bg-white"
                >
                    {{-- Tanpa pilihan default, supaya akun baru tidak tanpa sengaja menjadi Manajer --}}
                    <option value="" disabled @selected(old('_editing_staff') || ! old('role'))>Pilih hak akses</option>
                    @foreach($roles as $role)
                        <option value="{{ $role->value }}" @selected(! old('_editing_staff') && old('role') === $role->value)>{{ $role->label() }}</option>
                    @endforeach
                </select>
            </div>

        </div>

        <!-- ADD MODAL BUTTONS -->
        <div class="flex justify-end gap-3 mt-8">

            <button
                type="button"
                onclick="document.getElementById('addStaffModal').close()"
                class="px-5 py-2 border border-gray-300 rounded-full cursor-pointer"
            >
                Cancel
            </button>

            <button
                type="submit"
                class="px-6 py-2 bg-[#27AE60] hover:bg-[#229954] text-white rounded-full font-semibold cursor-pointer"
            >
                Save
            </button>

        </div>

    </form>

</dialog>


<!-- EDIT STAFF MODALS -->
@foreach($staff as $person)

    <dialog
        id="editStaffModal{{ $person['db_id'] }}"
        class="m-auto w-full max-w-lg rounded-2xl p-0 shadow-xl backdrop:bg-black/50"
    >

        <form
            action="{{ route('staff.update', $person['db_id']) }}"
            method="POST"
            class="p-6"
        >

            @csrf
            @method('PUT')

            <input
                type="hidden"
                name="_editing_staff"
                value="{{ $person['db_id'] }}"
            >

            <!-- EDIT MODAL HEADER -->
            <div class="flex justify-between items-center mb-6">

                <h2 class="text-xl font-bold">
                    Edit Data Karyawan
                </h2>

                <button
                    type="button"
                    onclick="document.getElementById('editStaffModal{{ $person['db_id'] }}').close()"
                    class="text-gray-500 cursor-pointer"
                >
                    ✕
                </button>

            </div>

            <!-- EDIT VALIDATION ERRORS -->
            @if($errors->any() && (string) old('_editing_staff') === (string) $person['db_id'])

                <div class="bg-red-100 border border-red-300 text-red-700 p-4 rounded-lg mb-5">

                    <p class="font-semibold mb-2">
                        Please check your input:
                    </p>

                    <ul class="list-disc pl-5 text-sm">

                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach

                    </ul>

                </div>

            @endif

            <!-- EDIT FORM FIELDS -->
            <div class="space-y-4">

                <!-- NAME -->
                <div>
                    <label class="block text-sm font-medium mb-2">
                        Nama Karyawan
                    </label>

                    <input
                        type="text"
                        name="name"
                        value="{{ (string) old('_editing_staff') === (string) $person['db_id'] ? old('name', $person['name']) : $person['name'] }}"
                        maxlength="100"
                        required
                        class="w-full border border-gray-300 rounded-lg p-3"
                    >
                </div>

                <!-- STAFF ID -->
                <div>
                    <label class="block text-sm font-medium mb-2">
                        ID Karyawan
                    </label>

                    <input
                        type="text"
                        name="staff_id"
                        value="{{ (string) old('_editing_staff') === (string) $person['db_id'] ? old('staff_id', $person['id']) : $person['id'] }}"
                        maxlength="20"
                        required
                        class="w-full border border-gray-300 rounded-lg p-3"
                    >
                </div>

                <!-- CONTACT -->
                <div>
                    <label class="block text-sm font-medium mb-2">
                        Contact
                    </label>

                    <input
                        type="tel"
                        name="contact"
                        value="{{ (string) old('_editing_staff') === (string) $person['db_id'] ? old('contact', $person['contact']) : $person['contact'] }}"
                        maxlength="30"
                        required
                        class="w-full border border-gray-300 rounded-lg p-3"
                    >
                </div>

                <!-- START DATE -->
                <div>
                    <label class="block text-sm font-medium mb-2">
                        Start Date
                    </label>

                    <input
                        type="date"
                        name="start_date"
                        value="{{ (string) old('_editing_staff') === (string) $person['db_id'] ? old('start_date', $person['start_date']) : $person['start_date'] }}"
                        required
                        class="w-full border border-gray-300 rounded-lg p-3"
                    >
                </div>

                <!-- POSITION -->
                <div>
                    <label class="block text-sm font-medium mb-2">
                        Jabatan
                    </label>

                    <input
                        type="text"
                        name="position"
                        value="{{ (string) old('_editing_staff') === (string) $person['db_id'] ? old('position', $person['position']) : $person['position'] }}"
                        maxlength="100"
                        required
                        class="w-full border border-gray-300 rounded-lg p-3"
                    >

                    <p class="mt-1 text-xs text-gray-500">
                        Jabatan adalah posisi kerja (koki, pelayan). Hak akses di bawah menentukan menu yang bisa dibuka di sistem.
                    </p>
                </div>

                <!-- EMAIL -->
                <div>
                    <label class="block text-sm font-medium mb-2">
                        Email
                    </label>

                    <input
                        type="email"
                        name="email"
                        value="{{ $editOld($person, 'email', $person['email']) }}"
                        maxlength="255"
                        @if($person['account'] !== 'none') required @endif
                        class="w-full border border-gray-300 rounded-lg p-3"
                    >

                    @if($person['account'] === 'none')
                        <p class="mt-1 text-xs text-gray-500">
                            Karyawan ini belum punya akun login. Isi email dan hak akses untuk membuatkan akun dan mengirim link aktivasi, atau kosongkan keduanya.
                        </p>
                    @endif
                </div>

                <!-- ROLE -->
                <div>
                    <label class="block text-sm font-medium mb-2">
                        Hak Akses
                    </label>

                    @if($person['is_self'])
                        {{-- Manajer tidak bisa mengubah hak akses akunnya sendiri --}}
                        <input type="hidden" name="role" value="{{ $person['role'] }}">
                        <select disabled class="w-full border border-gray-300 rounded-lg p-3 bg-gray-100 text-gray-500">
                            <option>{{ $person['role_label'] }}</option>
                        </select>
                        <p class="mt-1 text-xs text-gray-500">Hak akses akun Anda sendiri tidak bisa diubah.</p>
                    @else
                        <select
                            name="role"
                            @if($person['account'] !== 'none') required @endif
                            class="w-full border border-gray-300 rounded-lg p-3 bg-white"
                        >
                            <option value="" @if($person['account'] !== 'none') disabled @endif>{{ $person['account'] === 'none' ? 'Tanpa akun' : 'Pilih hak akses' }}</option>
                            @foreach($roles as $role)
                                <option value="{{ $role->value }}" @selected($editOld($person, 'role', $person['role']) === $role->value)>{{ $role->label() }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>

            </div>

            <!-- EDIT MODAL BUTTONS -->
            <div class="flex justify-end gap-3 mt-8">

                <button
                    type="button"
                    onclick="document.getElementById('editStaffModal{{ $person['db_id'] }}').close()"
                    class="px-5 py-2 border border-gray-300 rounded-full cursor-pointer"
                >
                    Cancel
                </button>

                <button
                    type="submit"
                    class="px-6 py-2 bg-[#27AE60] hover:bg-[#229954] text-white rounded-full font-semibold cursor-pointer"
                >
                    Save Changes
                </button>

            </div>

        </form>

    </dialog>

@endforeach


<!-- REOPEN CORRECT MODAL IF VALIDATION FAILS -->
@if($errors->any())

    <script>
        document.addEventListener('DOMContentLoaded', function () {

            const editingStaffId = @json(old('_editing_staff'));

            const modal = editingStaffId
                ? document.getElementById('editStaffModal' + editingStaffId)
                : document.getElementById('addStaffModal');

            if (modal) {
                modal.showModal();
            }

        });
    </script>

@endif

@endsection
