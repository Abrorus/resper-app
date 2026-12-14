<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('akun.index'))->assertRedirect(route('login'));
        $this->put(route('akun.profile.update'), ['name' => 'X'])->assertRedirect(route('login'));
        $this->put(route('akun.password.update'), [])->assertRedirect(route('login'));
    }

    public function test_semua_role_bisa_membuka_profil_sendiri(): void
    {
        foreach (['manager', 'cashier', 'staff'] as $role) {
            $user = User::factory()->{$role}()->create(['name' => "Pengguna {$role}"]);

            $this->actingAs($user)->get(route('akun.index'))
                ->assertOk()
                ->assertSee('Profil Saya')
                ->assertSee("Pengguna {$role}")
                ->assertSee($user->role->label());
        }
    }

    public function test_bisa_mengubah_nama_dan_telepon_tanpa_password(): void
    {
        $user = User::factory()->staff()->create(['email' => 'sari@resper.test']);

        $this->actingAs($user)
            ->put(route('akun.profile.update'), [
                'name' => 'Sari Baru',
                'email' => 'sari@resper.test',
                'phone' => '+6281200000002',
            ])
            ->assertRedirect(route('akun.index'))
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertSame('Sari Baru', $user->name);
        $this->assertSame('+6281200000002', $user->phone);
    }

    public function test_role_dan_status_tidak_bisa_diubah_lewat_profil(): void
    {
        $user = User::factory()->staff()->create();

        $this->actingAs($user)
            ->put(route('akun.profile.update'), [
                'name' => 'Staff Nakal',
                'email' => $user->email,
                'role' => 'manager',
                'account_status' => 'blocked',
                'failed_login_attempts' => 99,
                'email_verified_at' => null,
            ])
            ->assertRedirect(route('akun.index'));

        $user->refresh();
        $this->assertSame(UserRole::Staff, $user->role);
        $this->assertSame(AccountStatus::Active, $user->account_status);
        $this->assertSame(0, $user->failed_login_attempts);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('Staff Nakal', $user->name);
    }

    public function test_ganti_email_wajib_password_saat_ini(): void
    {
        $user = User::factory()->cashier()->create(['email' => 'lama@resper.test']);
        $data = ['name' => $user->name, 'email' => 'baru@resper.test'];

        $this->actingAs($user)->put(route('akun.profile.update'), $data)
            ->assertSessionHasErrors('current_password', null, 'profile');

        $this->actingAs($user)->put(route('akun.profile.update'), $data + ['current_password' => 'salah-banget'])
            ->assertSessionHasErrors('current_password', null, 'profile');

        $this->assertSame('lama@resper.test', $user->fresh()->email);

        $this->actingAs($user)->put(route('akun.profile.update'), $data + ['current_password' => 'password'])
            ->assertRedirect(route('akun.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('baru@resper.test', $user->fresh()->email);
    }

    public function test_ganti_email_menghapus_token_reset_milik_email_lama(): void
    {
        $user = User::factory()->create(['email' => 'lama@resper.test']);
        DB::table('password_reset_tokens')->insert([
            'email' => 'lama@resper.test', 'token' => Hash::make('abc'), 'created_at' => now(),
        ]);

        $this->actingAs($user)->put(route('akun.profile.update'), [
            'name' => $user->name, 'email' => 'baru@resper.test', 'current_password' => 'password',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'lama@resper.test']);
    }

    public function test_email_tidak_boleh_dipakai_pengguna_lain(): void
    {
        User::factory()->create(['email' => 'dipakai@resper.test']);
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('akun.profile.update'), [
            'name' => $user->name, 'email' => 'dipakai@resper.test', 'current_password' => 'password',
        ])->assertSessionHasErrors(['email' => 'Email sudah dipakai pengguna lain.'], null, 'profile');
    }

    public function test_validasi_data_profil(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('akun.profile.update'), [
            'name' => '', 'email' => 'bukan-email', 'phone' => '08-12',
        ])->assertSessionHasErrors(['name', 'email', 'phone'], null, 'profile');
    }

    public function test_bisa_mengganti_password_dengan_password_lama_yang_benar(): void
    {
        $user = User::factory()->create();
        $rememberLama = $user->remember_token;

        $this->actingAs($user)
            ->put(route('akun.password.update'), [
                'current_password' => 'password',
                'password' => 'rahasiaBaru123',
                'password_confirmation' => 'rahasiaBaru123',
            ])
            ->assertRedirect(route('akun.index'))
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue(Hash::check('rahasiaBaru123', $user->password));
        $this->assertNotSame($rememberLama, $user->remember_token);
        $this->assertAuthenticatedAs($user);
    }

    public function test_ganti_password_menolak_input_tidak_valid(): void
    {
        $user = User::factory()->create();
        $hashLama = $user->password;

        $kasus = [
            ['current_password' => 'salah', 'password' => 'rahasiaBaru123', 'password_confirmation' => 'rahasiaBaru123'],
            ['current_password' => 'password', 'password' => 'pendek', 'password_confirmation' => 'pendek'],
            ['current_password' => 'password', 'password' => 'rahasiaBaru123', 'password_confirmation' => 'beda12345'],
            ['current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password'],
        ];

        foreach ($kasus as $data) {
            $this->actingAs($user)->put(route('akun.password.update'), $data)
                ->assertSessionHasErrorsIn('password');
        }

        $this->assertSame($hashLama, $user->fresh()->password);
    }

    public function test_ganti_password_mengeluarkan_sesi_lain_milik_user(): void
    {
        config(['session.driver' => 'database']);

        $user = User::factory()->create();
        $lain = User::factory()->create();

        DB::table('sessions')->insert([
            ['id' => 'sesi-hp-user', 'user_id' => $user->id, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => time()],
            ['id' => 'sesi-user-lain', 'user_id' => $lain->id, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => time()],
        ]);

        $this->actingAs($user)->put(route('akun.password.update'), [
            'current_password' => 'password',
            'password' => 'rahasiaBaru123',
            'password_confirmation' => 'rahasiaBaru123',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-hp-user']);
        $this->assertDatabaseHas('sessions', ['id' => 'sesi-user-lain']);
    }
}
