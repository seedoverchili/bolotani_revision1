<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_keluar_ke_formulir_admin_dari_rute_baru_dan_rute_lama(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach (['admin.logout', 'logout'] as $logout) {
            $this->actingAs($admin)->post(route($logout))->assertRedirectToRoute('admin.login');
            $this->assertGuest();
        }
    }

    public function test_penjual_keluar_ke_formulir_penjual_dan_dilarang_memakai_rute_admin(): void
    {
        $seller = User::factory()->create(['role' => 'penjual']);

        $this->actingAs($seller)->post(route('admin.logout'))->assertForbidden();
        $this->assertAuthenticatedAs($seller);
        $this->post(route('logout'))->assertRedirectToRoute('login');
        $this->assertGuest();
    }

    public function test_logout_admin_dengan_token_dari_sesi_yang_sudah_berakhir(): void
    {
        $this->enforceCsrfInTest();

        $this->post(route('admin.logout'), ['_token' => 'token-lama'])
            ->assertRedirectToRoute('admin.login')
            ->assertSessionHas('status', 'Sesi sudah berakhir. Silakan masuk kembali.');
        $this->assertGuest();

        $this->post(route('logout'), ['_token' => 'token-lama'])
            ->assertRedirectToRoute('login');
    }

    public function test_logout_admin_dengan_token_salah_tetap_ditolak_selama_sesi_aktif(): void
    {
        $this->enforceCsrfInTest();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->withSession(['_token' => 'token-aktif'])
            ->post(route('admin.logout'), ['_token' => 'token-salah'])
            ->assertStatus(419);
        $this->assertAuthenticatedAs($admin);

        $this->post(route('admin.logout'), ['_token' => 'token-aktif'])
            ->assertRedirectToRoute('admin.login');
        $this->assertGuest();
    }

    public function test_login_penjual_mengabaikan_tujuan_admin_yang_tersimpan(): void
    {
        $seller = User::factory()->create(['role' => 'penjual']);

        $this->withSession(['url.intended' => route('admin.dashboard')])
            ->post(route('login.store'), ['email' => $seller->email, 'password' => 'password'])
            ->assertRedirectToRoute('penjual.dashboard')
            ->assertSessionMissing('url.intended');
        $this->assertAuthenticatedAs($seller);
    }

    public function test_login_penjual_tetap_bisa_membuka_halaman_foto_yang_dituju(): void
    {
        $seller = User::factory()->create(['role' => 'penjual']);
        $destination = route('penjual.foto', ['tab' => 'sampul']);

        $this->withSession(['url.intended' => $destination])
            ->post(route('login.store'), ['email' => $seller->email, 'password' => 'password'])
            ->assertRedirect($destination);
    }

    public function test_kredensial_salah_kembali_ke_formulir_sesuai_peran(): void
    {
        $this->from(route('login'))
            ->post(route('admin.login.store'), ['email' => 'uji@example.test', 'password' => 'salah'])
            ->assertRedirectToRoute('admin.login')->assertSessionHasErrors('email');
        $this->from(route('admin.login'))
            ->post(route('login.store'), ['email' => 'uji@example.test', 'password' => 'salah'])
            ->assertRedirectToRoute('login')->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    private function enforceCsrfInTest(): void
    {
        // Laravel melewati pemeriksaan CSRF dalam pengujian. Hidupkan kembali untuk skenario token.
        $middleware = new class($this->app, $this->app->make(Encrypter::class)) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        };

        $this->app->instance(PreventRequestForgery::class, $middleware);
    }
}
