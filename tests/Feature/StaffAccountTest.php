<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\SalesTransaction;
use App\Models\Staff;
use App\Models\StaffSchedule;
use App\Models\User;
use App\Notifications\AccountActivationNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Data Karyawan sekaligus akun login staf (menggantikan Kelola Pengguna dan Kelola Role). */
class StaffAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->manager()->create(['email' => 'manager@resper.test']);
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'Budi Kasir',
            'staff_id' => 'STF-010',
            'position' => 'Kasir Depan',
            'contact' => '081200000010',
            'start_date' => '2026-12-01',
            'email' => 'budi@resper.test',
            'role' => 'cashier',
        ], $override);
    }

    /** Staf beserta akun yang terhubung. */
    private function staffWithUser(User $user, array $override = []): Staff
    {
        $staff = new Staff(array_merge([
            'staff_id' => 'STF-'.$user->id,
            'name' => $user->name,
            'position' => 'Pelayan',
            'contact' => '081200000099',
            'start_date' => '2026-11-01',
        ], $override));
        $staff->user()->associate($user);
        $staff->save();

        return $staff;
    }

    private function staffWithoutUser(array $override = []): Staff
    {
        return Staff::create(array_merge([
            'staff_id' => 'STF-LAMA',
            'name' => 'Sari Lama',
            'position' => 'Koki',
            'contact' => '081200000020',
            'start_date' => '2026-10-01',
        ], $override));
    }

    public function test_manajer_menambah_staf_membuat_user_dan_staff_lalu_mengirim_aktivasi(): void
    {
        Notification::fake();

        $this->actingAs($this->manager)
            ->post(route('staff.store'), $this->payload([
                // Disusupkan, harus diabaikan
                'password' => 'rahasia123',
                'account_status' => 'blocked',
                'user_id' => $this->manager->id,
            ]))
            ->assertRedirect(route('staff.index'))
            ->assertSessionHas('success');

        $user = User::where('email', 'budi@resper.test')->firstOrFail();
        $staff = Staff::where('staff_id', 'STF-010')->firstOrFail();

        $this->assertSame($user->id, $staff->user_id);
        $this->assertSame(UserRole::Cashier, $user->role);
        $this->assertSame(AccountStatus::Active, $user->account_status);
        $this->assertNull($user->email_verified_at);
        $this->assertSame('Budi Kasir', $user->name);
        $this->assertSame('081200000010', $user->phone);
        $this->assertSame('081200000010', $staff->contact);
        $this->assertFalse(Hash::check('rahasia123', $user->password));
        Notification::assertSentTo($user, AccountActivationNotification::class);

        $this->get(route('staff.index'))
            ->assertOk()
            ->assertSee('budi@resper.test')
            ->assertSee('Belum aktif')
            ->assertSee(route('staff.activation.resend', $staff), false);
    }

    public function test_email_dan_kontak_dinormalisasi(): void
    {
        Notification::fake();

        $this->actingAs($this->manager)
            ->post(route('staff.store'), $this->payload(['email' => '  Budi@Resper.TEST ', 'contact' => '0812-0000 0010']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'budi@resper.test', 'phone' => '081200000010']);
    }

    public function test_email_gagal_terkirim_data_tetap_tersimpan(): void
    {
        Exceptions::fake();
        Notification::shouldReceive('send')->andThrow(new \RuntimeException('SMTP mati'));

        $this->actingAs($this->manager)
            ->post(route('staff.store'), $this->payload())
            ->assertRedirect(route('staff.index'))
            ->assertSessionHas('error', fn ($pesan) => str_contains($pesan, 'Kirim Ulang Aktivasi'));

        $this->assertDatabaseHas('staff', ['staff_id' => 'STF-010']);
        $this->assertDatabaseHas('users', ['email' => 'budi@resper.test']);
        Exceptions::assertReported(\RuntimeException::class);
    }

    public function test_email_milik_staf_lain_ditolak(): void
    {
        $kasir = User::factory()->cashier()->create(['email' => 'kasir@resper.test']);
        $this->staffWithUser($kasir);

        $this->actingAs($this->manager)
            ->post(route('staff.store'), $this->payload(['email' => 'kasir@resper.test']))
            ->assertSessionHasErrors(['email' => 'Email sudah dipakai karyawan lain.']);

        $this->assertDatabaseMissing('staff', ['staff_id' => 'STF-010']);
    }

    public function test_email_user_lama_tanpa_staf_ditautkan_tanpa_membuat_user_baru(): void
    {
        Notification::fake();
        $lama = User::factory()->staff()->create(['email' => 'kasir@resper.test', 'name' => 'Nama Lama']);
        $jumlahUser = User::count();

        $this->actingAs($this->manager)
            ->post(route('staff.store'), $this->payload(['email' => 'kasir@resper.test', 'role' => 'cashier']))
            ->assertRedirect(route('staff.index'))
            ->assertSessionHas('success', fn ($pesan) => str_contains($pesan, 'sudah aktif'));

        $this->assertSame($jumlahUser, User::count());
        $this->assertSame($lama->id, Staff::where('staff_id', 'STF-010')->value('user_id'));
        $lama->refresh();
        $this->assertSame(UserRole::Cashier, $lama->role);
        $this->assertSame('Budi Kasir', $lama->name);
        // Akun lama sudah aktif, jadi tidak perlu email aktivasi
        Notification::assertNothingSent();
    }

    public function test_manajer_bisa_menautkan_akunnya_sendiri_tanpa_mengubah_hak_akses(): void
    {
        $this->actingAs($this->manager)
            ->post(route('staff.store'), $this->payload(['email' => 'manager@resper.test', 'role' => 'staff']))
            ->assertSessionHasErrors(['role' => 'Anda tidak dapat mengubah hak akses akun sendiri.']);

        $this->assertSame(UserRole::Manager, $this->manager->fresh()->role);
        $this->assertDatabaseMissing('staff', ['staff_id' => 'STF-010']);

        $this->actingAs($this->manager)
            ->post(route('staff.store'), $this->payload(['email' => 'manager@resper.test', 'role' => 'manager']))
            ->assertSessionHasNoErrors();

        $this->assertSame($this->manager->id, Staff::where('staff_id', 'STF-010')->value('user_id'));
    }

    public function test_kasir_dan_staff_mendapat_403(): void
    {
        $staff = $this->staffWithoutUser();

        foreach ([User::factory()->cashier()->create(), User::factory()->staff()->create()] as $user) {
            $this->actingAs($user);

            $this->get(route('staff.index'))->assertForbidden();
            $this->post(route('staff.store'), $this->payload())->assertForbidden();
            $this->put(route('staff.update', $staff), $this->payload())->assertForbidden();
            $this->delete(route('staff.destroy', $staff))->assertForbidden();
            $this->post(route('staff.activation.resend', $staff))->assertForbidden();
            $this->patch(route('staff.status.update', $staff), ['status' => 'inactive'])->assertForbidden();
        }

        $this->assertDatabaseMissing('users', ['email' => 'budi@resper.test']);
    }

    public function test_edit_staf_menyinkronkan_nama_telepon_email_dan_role(): void
    {
        $user = User::factory()->unverified()->cashier()->create(['email' => 'lama@resper.test']);
        $staff = $this->staffWithUser($user);
        DB::table('password_reset_tokens')->insert(['email' => 'lama@resper.test', 'token' => Hash::make('x'), 'created_at' => now()]);

        $this->actingAs($this->manager)
            ->put(route('staff.update', $staff), $this->payload([
                'staff_id' => $staff->staff_id,
                'name' => 'Nama Baru',
                'contact' => '+6281299998888',
                'email' => 'baru@resper.test',
                'role' => 'staff',
            ]))
            ->assertRedirect(route('staff.index'))
            ->assertSessionHas('success', fn ($pesan) => str_contains($pesan, 'kirim ulang link aktivasi'));

        $user->refresh();
        $this->assertSame('Nama Baru', $user->name);
        $this->assertSame('+6281299998888', $user->phone);
        $this->assertSame('baru@resper.test', $user->email);
        $this->assertSame(UserRole::Staff, $user->role);
        $this->assertSame('Nama Baru', $staff->fresh()->name);
        $this->assertSame('+6281299998888', $staff->fresh()->contact);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'lama@resper.test']);
    }

    public function test_edit_staf_menolak_email_milik_akun_lain(): void
    {
        $staff = $this->staffWithUser(User::factory()->cashier()->create());

        $this->actingAs($this->manager)
            ->put(route('staff.update', $staff), $this->payload(['staff_id' => $staff->staff_id, 'email' => 'manager@resper.test']))
            ->assertSessionHasErrors(['email' => 'Email sudah dipakai pengguna lain.']);
    }

    public function test_staf_lama_tanpa_akun_bisa_diedit_tanpa_email_atau_dibuatkan_akun(): void
    {
        Notification::fake();
        $staff = $this->staffWithoutUser();

        $this->actingAs($this->manager)
            ->put(route('staff.update', $staff), $this->payload(['staff_id' => 'STF-LAMA', 'name' => 'Sari Diubah', 'email' => '', 'role' => '']))
            ->assertSessionHasNoErrors();

        $this->assertNull($staff->fresh()->user_id);
        $this->assertSame('Sari Diubah', $staff->fresh()->name);

        // Email tanpa hak akses ditolak
        $this->actingAs($this->manager)
            ->put(route('staff.update', $staff), $this->payload(['staff_id' => 'STF-LAMA', 'email' => 'sari@resper.test', 'role' => '']))
            ->assertSessionHasErrors('role');

        $this->actingAs($this->manager)
            ->put(route('staff.update', $staff), $this->payload(['staff_id' => 'STF-LAMA', 'email' => 'sari@resper.test', 'role' => 'staff']))
            ->assertSessionHasNoErrors();

        $user = $staff->fresh()->user;
        $this->assertSame('sari@resper.test', $user->email);
        $this->assertFalse($user->isActivated());
        Notification::assertSentTo($user, AccountActivationNotification::class);
    }

    public function test_manajer_tidak_bisa_mengubah_hak_akses_sendiri_lewat_edit(): void
    {
        $staff = $this->staffWithUser($this->manager);

        $this->actingAs($this->manager)
            ->put(route('staff.update', $staff), $this->payload(['staff_id' => $staff->staff_id, 'email' => 'manager@resper.test', 'role' => 'staff']))
            ->assertSessionHasErrors('role');

        $this->assertSame(UserRole::Manager, $this->manager->fresh()->role);
    }

    public function test_kirim_ulang_aktivasi_hanya_untuk_akun_belum_aktif(): void
    {
        Notification::fake();
        $baru = User::factory()->unverified()->staff()->create();
        $aktif = User::factory()->staff()->create();
        $stafBaru = $this->staffWithUser($baru);
        $stafAktif = $this->staffWithUser($aktif);
        $tanpaAkun = $this->staffWithoutUser();

        $this->actingAs($this->manager)
            ->post(route('staff.activation.resend', $stafBaru))
            ->assertRedirect(route('staff.index'))
            ->assertSessionHas('success');
        Notification::assertSentTo($baru, AccountActivationNotification::class);

        $this->post(route('staff.activation.resend', $stafAktif))->assertSessionHas('error');
        $this->post(route('staff.activation.resend', $tanpaAkun))->assertSessionHas('error');
        Notification::assertNotSentTo($aktif, AccountActivationNotification::class);

        // Tombolnya hanya muncul untuk akun yang belum aktif
        $this->get(route('staff.index'))
            ->assertSee(route('staff.activation.resend', $stafBaru), false)
            ->assertDontSee(route('staff.activation.resend', $stafAktif), false);
    }

    public function test_membuka_blokir_mereset_hitungan_gagal_login(): void
    {
        $blocked = User::factory()->blocked()->create(['failed_login_attempts' => 5]);
        $staff = $this->staffWithUser($blocked);

        $this->actingAs($this->manager)
            ->patch(route('staff.status.update', $staff), ['status' => 'active'])
            ->assertSessionHas('success');

        $blocked->refresh();
        $this->assertSame(AccountStatus::Active, $blocked->account_status);
        $this->assertSame(0, $blocked->failed_login_attempts);
    }

    public function test_status_hanya_menerima_active_atau_inactive(): void
    {
        $staff = $this->staffWithUser(User::factory()->cashier()->create());

        $this->actingAs($this->manager)
            ->patch(route('staff.status.update', $staff), ['status' => 'blocked'])
            ->assertSessionHasErrors('status');
    }

    public function test_akun_nonaktif_tidak_bisa_login_dan_sesinya_dikeluarkan(): void
    {
        $user = User::factory()->cashier()->create(['email' => 'kasir@resper.test']);
        $staff = $this->staffWithUser($user);

        $this->actingAs($this->manager)
            ->patch(route('staff.status.update', $staff), ['status' => 'inactive'])
            ->assertSessionHas('success');
        $this->assertSame(AccountStatus::Inactive, $user->fresh()->account_status);

        auth()->logout();

        $this->post(route('login.store'), ['email' => 'kasir@resper.test', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Akun Anda sudah dinonaktifkan. Hubungi manajer.']);
        $this->assertGuest();

        // Sesi yang masih terbuka ikut dikeluarkan dengan pesan nonaktif, bukan pesan blokir
        $this->actingAs($user->fresh())
            ->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Akun Anda sudah dinonaktifkan. Hubungi manajer.']);
        $this->assertGuest();
    }

    public function test_akun_diblokir_tetap_mendapat_pesan_blokir(): void
    {
        User::factory()->blocked()->create(['email' => 'blok@resper.test']);

        $this->post(route('login.store'), ['email' => 'blok@resper.test', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Akun Anda diblokir sementara. Hubungi manajer.']);
    }

    public function test_hapus_staf_menonaktifkan_user_dan_pencatat_transaksi_tetap_ada(): void
    {
        $kasir = User::factory()->cashier()->create();
        $staff = $this->staffWithUser($kasir);
        StaffSchedule::create(['staff_id' => $staff->id, 'day' => 'Monday', 'start_time' => '08:00', 'end_time' => '16:00', 'shift' => 'Morning']);

        $order = Order::create(['order_number' => 'ORD-HAPUS', 'type' => 'offline', 'status' => 'processed', 'total' => 50000]);
        $sale = SalesTransaction::withoutEvents(fn () => SalesTransaction::create([
            'order_id' => $order->id, 'payment_method' => 'Tunai', 'amount' => 50000,
            'transaction_date' => now()->toDateString(), 'user_id' => $kasir->id,
        ]));

        $this->actingAs($this->manager)
            ->delete(route('staff.destroy', $staff))
            ->assertRedirect(route('staff.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('staff', ['id' => $staff->id]);
        $this->assertDatabaseMissing('staff_schedules', ['staff_id' => $staff->id]);
        $this->assertDatabaseHas('users', ['id' => $kasir->id, 'account_status' => 'inactive']);
        $this->assertSame($kasir->id, $sale->fresh()->user_id);
    }

    public function test_staf_yang_pernah_dihapus_bisa_direkrut_ulang_dengan_email_yang_sama(): void
    {
        $lama = User::factory()->cashier()->create(['email' => 'balik@resper.test', 'account_status' => 'inactive']);

        $this->actingAs($this->manager)
            ->post(route('staff.store'), $this->payload(['email' => 'balik@resper.test']))
            ->assertSessionHasNoErrors();

        $this->assertSame(AccountStatus::Active, $lama->fresh()->account_status);
        $this->assertSame($lama->id, Staff::where('staff_id', 'STF-010')->value('user_id'));
    }

    public function test_manajer_tidak_bisa_menonaktifkan_atau_menghapus_dirinya_sendiri(): void
    {
        $staff = $this->staffWithUser($this->manager);

        $this->actingAs($this->manager)
            ->patch(route('staff.status.update', $staff), ['status' => 'inactive'])
            ->assertSessionHas('error');

        $this->delete(route('staff.destroy', $staff))->assertSessionHas('error');

        $this->assertDatabaseHas('staff', ['id' => $staff->id]);
        $this->assertSame(AccountStatus::Active, $this->manager->fresh()->account_status);

        $this->get(route('staff.index'))
            ->assertOk()
            ->assertSee('Akun Anda')
            // URL destroy sama dengan update (dipakai modal Edit), jadi yang dicek form hapusnya
            ->assertDontSee('Akun login-nya akan dinonaktifkan')
            ->assertDontSee(route('staff.status.update', $staff), false);
    }

    public function test_profil_ikut_memperbarui_staf_yang_terhubung(): void
    {
        $user = User::factory()->cashier()->create();
        $staff = $this->staffWithUser($user);

        $this->actingAs($user)
            ->put(route('akun.profile.update'), ['name' => 'Ganti Nama', 'email' => $user->email, 'phone' => '081277776666'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Ganti Nama', $staff->fresh()->name);
        $this->assertSame('081277776666', $staff->fresh()->contact);

        // Telepon wajib karena staff.contact tidak boleh kosong
        $this->actingAs($user)
            ->put(route('akun.profile.update'), ['name' => 'Ganti Nama', 'email' => $user->email, 'phone' => ''])
            ->assertSessionHasErrors('phone', null, 'profile');
    }

    public function test_akun_tanpa_data_staf_ditampilkan_agar_bisa_dilengkapi(): void
    {
        User::factory()->cashier()->create(['name' => 'Kasir Seeder', 'email' => 'kasir@resper.test']);
        User::factory()->unverified()->staff()->create(['name' => 'Staff Belum Aktif', 'email' => 'baru@resper.test']);
        User::factory()->cashier()->create(['name' => 'Mantan Kasir', 'email' => 'mantan@resper.test', 'account_status' => 'inactive']);
        $this->staffWithUser(User::factory()->staff()->create(['name' => 'Sudah Terhubung', 'email' => 'terhubung@resper.test']));

        $html = $this->actingAs($this->manager)
            ->get(route('staff.index'))
            ->assertOk()
            ->assertSee('Akun tanpa data karyawan')
            ->getContent();

        // Hanya bagian "Akun tanpa data karyawan", sebelum modal Add/Edit yang juga memuat email staf
        $mulai = strpos($html, 'Akun tanpa data karyawan');
        $bagian = substr($html, $mulai, strpos($html, '<!-- ADD STAFF MODAL -->') - $mulai);

        $this->assertStringContainsString('data-email="kasir@resper.test"', $bagian);
        $this->assertStringContainsString('data-email="baru@resper.test"', $bagian);
        // Akun Manajer dari seeder/perintah artisan juga belum punya data staf
        $this->assertStringContainsString('data-email="manager@resper.test"', $bagian);
        $this->assertStringContainsString('Belum aktif', $bagian);
        $this->assertStringNotContainsString('terhubung@resper.test', $bagian);
        $this->assertStringNotContainsString('mantan@resper.test', $bagian);
    }

    public function test_bagian_akun_tanpa_data_staf_hilang_kalau_semua_sudah_terhubung(): void
    {
        $this->staffWithUser($this->manager);

        $this->actingAs($this->manager)
            ->get(route('staff.index'))
            ->assertOk()
            ->assertDontSee('Akun tanpa data karyawan');
    }

    public function test_seeder_membuat_data_staf_untuk_akun_contoh_dan_aman_diulang(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        foreach (['manager@resper.test' => 'manager', 'kasir@resper.test' => 'cashier', 'staff@resper.test' => 'staff'] as $email => $role) {
            $user = User::where('email', $email)->firstOrFail();

            $this->assertSame($role, $user->role->value);
            $this->assertNotNull($user->staff, "{$email} belum punya data staf");
            $this->assertSame($user->phone, $user->staff->contact);
        }

        $this->assertSame(3, Staff::where('staff_id', 'like', 'DEMO-%')->count());
    }

    public function test_kelola_pengguna_dan_kelola_role_sudah_dihapus(): void
    {
        $this->assertFalse(Route::has('akun.users.index'));
        $this->assertFalse(Route::has('akun.role.index'));
        $this->assertFalse(Route::has('akun.users.store'));
        $this->assertFalse(Route::has('akun.role.update'));

        $this->actingAs($this->manager)->get('/dashboard/akun/pengguna')->assertNotFound();
        $this->actingAs($this->manager)->get('/dashboard/akun/role')->assertNotFound();

        $this->get(route('akun.index'))
            ->assertOk()
            ->assertDontSee('Kelola Pengguna')
            ->assertDontSee('Kelola Role');
    }
}
