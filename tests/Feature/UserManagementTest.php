<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\AccountActivationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->manager()->create();
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'Kasir Baru',
            'email' => 'kasir.baru@resper.test',
            'phone' => '081200000001',
            'role' => 'cashier',
            'account_status' => 'active',
        ], $override);
    }

    public function test_hanya_manajer_yang_bisa_membuka_kelola_pengguna(): void
    {
        $this->actingAs($this->manager)->get(route('akun.users.index'))->assertOk()->assertSee('Kelola Pengguna');
        $this->actingAs(User::factory()->cashier()->create())->get(route('akun.users.index'))->assertForbidden();
        $this->actingAs(User::factory()->staff()->create())->get(route('akun.users.index'))->assertForbidden();
    }

    public function test_index_mendukung_pencarian_dan_filter_role(): void
    {
        User::factory()->cashier()->create(['name' => 'Budi Kasir', 'email' => 'budi@resper.test']);
        User::factory()->staff()->create(['name' => 'Sari Staff', 'email' => 'sari@resper.test']);

        $this->actingAs($this->manager)
            ->get(route('akun.users.index', ['search' => 'budi']))
            ->assertOk()->assertSee('Budi Kasir')->assertDontSee('Sari Staff');

        $this->actingAs($this->manager)
            ->get(route('akun.users.index', ['role' => 'staff']))
            ->assertOk()->assertSee('Sari Staff')->assertDontSee('Budi Kasir');
    }

    public function test_manajer_bisa_menambah_pengguna_yang_belum_aktif_dan_link_aktivasi_terkirim(): void
    {
        Notification::fake();

        $this->actingAs($this->manager)
            ->post(route('akun.users.store'), $this->payload([
                // Disusupkan, harus diabaikan karena form tambah tidak punya input ini
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia123',
                'account_status' => 'blocked',
            ]))
            ->assertRedirect(route('akun.users.index'))
            ->assertSessionHas('success');

        $user = User::where('email', 'kasir.baru@resper.test')->first();
        $this->assertSame(UserRole::Cashier, $user->role);
        $this->assertSame('081200000001', $user->phone);
        $this->assertSame(AccountStatus::Active, $user->account_status);
        $this->assertNull($user->email_verified_at);
        $this->assertFalse(Hash::check('rahasia123', $user->password));
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'kasir.baru@resper.test']);

        Notification::assertSentTo($user, AccountActivationNotification::class, function ($notification) use ($user) {
            $mail = $notification->toMail($user);

            return $mail->subject === 'Aktivasi Akun RESPER'
                && $mail->actionUrl === $notification->activationUrl($user);
        });
    }

    public function test_form_tambah_tidak_meminta_password(): void
    {
        $this->actingAs($this->manager)->get(route('akun.users.index'))
            ->assertOk()
            ->assertDontSee('name="password"', false)
            ->assertDontSee('id="create-account_status"', false);
    }

    public function test_tambah_pengguna_memvalidasi_input_dengan_error_bag_create(): void
    {
        $this->actingAs($this->manager)
            ->post(route('akun.users.store'), $this->payload(['email' => $this->manager->email, 'role' => 'admin']))
            ->assertSessionHasErrors(['email', 'role'], errorBag: 'create');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_akun_tetap_dibuat_walaupun_email_aktivasi_gagal_terkirim(): void
    {
        Exceptions::fake();
        Notification::shouldReceive('send')->andThrow(new \RuntimeException('SMTP mati'));

        $this->actingAs($this->manager)
            ->post(route('akun.users.store'), $this->payload())
            ->assertRedirect(route('akun.users.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['email' => 'kasir.baru@resper.test', 'email_verified_at' => null]);
        Exceptions::assertReported(\RuntimeException::class);
    }

    public function test_role_di_form_tambah_tidak_punya_pilihan_default(): void
    {
        $this->actingAs($this->manager)->get(route('akun.users.index'))
            ->assertOk()
            ->assertSee('<option value="" disabled selected>Pilih role</option>', false);

        Notification::fake();
        $this->actingAs($this->manager)
            ->post(route('akun.users.store'), $this->payload(['role' => null]))
            ->assertSessionHasErrors(['role' => 'Role wajib dipilih.'], errorBag: 'create');

        $this->assertDatabaseMissing('users', ['email' => 'kasir.baru@resper.test']);
    }

    public function test_daftar_pengguna_menampilkan_status_belum_aktif_dan_tombol_kirim_ulang(): void
    {
        $baru = User::factory()->unverified()->staff()->create(['name' => 'Pegawai Baru']);
        $aktif = User::factory()->staff()->create(['name' => 'Pegawai Lama']);

        $this->actingAs($this->manager)->get(route('akun.users.index'))
            ->assertOk()
            ->assertSee('Belum aktif')
            ->assertSee(route('akun.users.activation.resend', $baru), false)
            ->assertDontSee(route('akun.users.activation.resend', $aktif), false);
    }

    public function test_manajer_bisa_mengirim_ulang_link_aktivasi(): void
    {
        Notification::fake();
        $baru = User::factory()->unverified()->staff()->create();

        $this->actingAs($this->manager)
            ->post(route('akun.users.activation.resend', $baru))
            ->assertRedirect(route('akun.users.index'))
            ->assertSessionHas('success');

        Notification::assertSentTo($baru, AccountActivationNotification::class);
    }

    public function test_kirim_ulang_ditolak_untuk_akun_yang_sudah_aktif(): void
    {
        Notification::fake();
        $aktif = User::factory()->staff()->create();

        $this->actingAs($this->manager)
            ->post(route('akun.users.activation.resend', $aktif))
            ->assertSessionHas('error');

        Notification::assertNothingSent();
    }

    public function test_hanya_manajer_yang_bisa_mengirim_ulang_link_aktivasi(): void
    {
        Notification::fake();
        $baru = User::factory()->unverified()->staff()->create();

        $this->actingAs(User::factory()->cashier()->create())
            ->post(route('akun.users.activation.resend', $baru))->assertForbidden();
        $this->actingAs(User::factory()->staff()->create())
            ->post(route('akun.users.activation.resend', $baru))->assertForbidden();
        // Manajer yang diblokir juga ditolak (Gate memeriksa status akun)
        $this->actingAs(User::factory()->manager()->blocked()->create())
            ->post(route('akun.users.activation.resend', $baru))->assertRedirect(route('login'));

        Notification::assertNothingSent();
    }

    public function test_kasir_tidak_bisa_menambah_pengguna(): void
    {
        $this->actingAs(User::factory()->cashier()->create())
            ->post(route('akun.users.store'), $this->payload())
            ->assertForbidden();
    }

    public function test_manajer_bisa_mengubah_pengguna_tetapi_tidak_bisa_mengganti_password(): void
    {
        $user = User::factory()->staff()->create(['password' => 'lama12345']);

        $this->actingAs($this->manager)
            ->put(route('akun.users.update', $user), $this->payload([
                'name' => 'Nama Baru',
                'email' => 'baru@resper.test',
                // Disusupkan, harus diabaikan
                'password' => 'barubanget1',
                'password_confirmation' => 'barubanget1',
                'role' => 'cashier',
            ]))
            ->assertRedirect(route('akun.users.index'))
            ->assertSessionHasNoErrors('update');

        $user->refresh();
        $this->assertSame('Nama Baru', $user->name);
        $this->assertSame(UserRole::Cashier, $user->role);
        $this->assertTrue(Hash::check('lama12345', $user->password));
    }

    public function test_memulihkan_akun_terblokir_mereset_hitungan_gagal(): void
    {
        $blocked = User::factory()->blocked()->create(['failed_login_attempts' => 5]);

        $this->actingAs($this->manager)
            ->put(route('akun.users.update', $blocked), $this->payload(['email' => $blocked->email, 'role' => 'staff', 'account_status' => 'active']));

        $this->assertSame(AccountStatus::Active, $blocked->fresh()->account_status);
        $this->assertSame(0, $blocked->fresh()->failed_login_attempts);
    }

    public function test_manajer_tidak_bisa_mengubah_role_sendiri(): void
    {
        $this->actingAs($this->manager)
            ->put(route('akun.users.update', $this->manager), $this->payload(['email' => $this->manager->email, 'role' => 'staff']))
            ->assertSessionHasErrors('role', errorBag: 'update');

        $this->assertSame(UserRole::Manager, $this->manager->fresh()->role);
    }

    public function test_manajer_tidak_bisa_memblokir_akun_sendiri(): void
    {
        $this->actingAs($this->manager)
            ->put(route('akun.users.update', $this->manager), $this->payload([
                'email' => $this->manager->email, 'role' => 'manager', 'account_status' => 'blocked',
            ]))
            ->assertSessionHasErrors('role', errorBag: 'update');

        $this->assertSame(AccountStatus::Active, $this->manager->fresh()->account_status);
    }

    public function test_validasi_gagal_membuka_kembali_modal_ubah_dengan_data_lama(): void
    {
        $user = User::factory()->staff()->create();

        $this->actingAs($this->manager)
            ->from(route('akun.users.index'))
            ->followingRedirects()
            ->put(route('akun.users.update', $user), $this->payload(['user_id' => $user->id, 'name' => 'Nama Diubah', 'email' => 'bukan-email', 'role' => 'staff']))
            ->assertOk()
            ->assertSee("open('update')", false)
            ->assertSee(route('akun.users.update', $user), false)
            ->assertSee('value="Nama Diubah"', false)
            ->assertSee('Format email tidak valid.');
    }

    public function test_manajer_bisa_menghapus_pengguna_lain(): void
    {
        $user = User::factory()->staff()->create();

        $this->actingAs($this->manager)->delete(route('akun.users.destroy', $user))->assertRedirect(route('akun.users.index'));
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_manajer_tidak_bisa_menghapus_diri_sendiri(): void
    {
        $this->actingAs($this->manager)->delete(route('akun.users.destroy', $this->manager))->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $this->manager->id]);
    }
}
