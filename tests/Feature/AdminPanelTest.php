<?php

namespace Tests\Feature;

use App\Mail\AdminPasswordChangedMail;
use App\Mail\AdminResetLinkMail;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
// 9.1 — Bagian 9 · Pengujian — Siapkan perangkat pengujian. Fungsi: Memuat model, alat uji email dan penyimpanan, serta basis pengujian Laravel.

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $seller;
    private Tenant $tenant;
    private Product $pending;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'mohridwanramadan@gmail.com')->firstOrFail();
        $this->seller = User::where('email', 'penjual@gmail.com')->firstOrFail();
        $this->pending = Product::where('slug', 'bibit-cabai')->firstOrFail();
        $this->tenant = $this->pending->tenant;
    }
    // 9.2 — Bagian 9 · Pengujian — Siapkan akun dan produk contoh. Fungsi: Menyiapkan data demo terisolasi, termasuk Bibit Cabai yang menunggu persetujuan di UD Pupuk Subur.

    public function test_tamu_dan_pedagang_tidak_dapat_memoderasi_produk(): void
    {
        $url = route('admin.tenant.product.approve', [$this->tenant, $this->pending]);
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->post('/admin/masuk', ['email' => $this->seller->email, 'password' => 'penjual'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($this->seller)->patch($url)->assertForbidden();
        $this->assertSame('pending', $this->pending->fresh()->status);
    }
    // 9.3 — Bagian 9 · Pengujian — Uji batas akses moderasi. Fungsi: Membuktikan tamu diarahkan untuk masuk dan akun pedagang tidak dapat menyetujui produknya sendiri.

    public function test_admin_masuk_mencari_lapak_dan_keluar(): void
    {
        $this->get('/admin/masuk')->assertOk();
        $this->post('/admin/masuk', ['email' => $this->admin->email, 'password' => 'admin'])
            ->assertRedirect(route('admin.dashboard'));
        $this->get('/admin?q=Subur')->assertOk()->assertSee($this->tenant->name)->assertDontSee($this->seller->tenant->name)
            ->assertSee('action="'.route('admin.logout').'"', false);
        $this->get(route('admin.tenant.show', $this->tenant))->assertOk()->assertSee($this->pending->name);
        $this->get(route('marketplace'))->assertOk()->assertSee('action="'.route('admin.logout').'"', false);
        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));
        $this->assertGuest();
    }
    // 9.4 — Bagian 9 · Pengujian — Uji login, pencarian, dan logout. Fungsi: Menguji formulir masuk, hasil pencarian lapak, detail produk, dan penutupan sesi admin.

    public function test_persetujuan_hanya_berlaku_untuk_produk_dalam_lapaknya(): void
    {
        $this->actingAs($this->admin);
        $other = $this->seller->tenant;
        $this->patch(route('admin.tenant.product.approve', [$other, $this->pending]))->assertNotFound();
        $this->delete(route('admin.tenant.product.destroy', [$other, $this->pending]))->assertNotFound();
        $this->assertSame('pending', $this->pending->fresh()->status);

        $url = route('admin.tenant.product.approve', [$this->tenant, $this->pending]);
        $this->patch($url)->assertRedirect(route('admin.tenant.show', $this->tenant));
        $this->patch($url)->assertRedirect();
        $this->assertSame('approved', $this->pending->fresh()->status);
    }
    // 9.5 — Bagian 9 · Pengujian — Uji persetujuan produk. Fungsi: Memeriksa pasangan lapak-produk dan persetujuan berulang.

    public function test_produk_disetujui_tetap_tampil_tanpa_fitur_stok(): void
    {
        $this->pending->update(['status' => 'approved', 'stock' => 0]);

        $this->get(route('produk.show', $this->pending->slug))
            ->assertOk()->assertSee($this->pending->name);
        $this->actingAs($this->admin)->get(route('admin.tenant.show', $this->tenant))
            ->assertOk()->assertSee('Disetujui')->assertDontSee('Disetujui · Habis');
        $this->actingAs($this->tenant->user)->get(route('penjual.dashboard'))
            ->assertOk()->assertDontSee('KETERSEDIAAN');
        $this->patch("/penjual/produk/{$this->pending->id}/stok")->assertNotFound();
    }

    public function test_admin_bisa_melihat_data_lapak_tanpa_rute_edit(): void
    {
        $url = route('admin.tenant.show', $this->tenant);
        $snapshot = $this->tenant->getAttributes();

        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('Informasi Lapak')
            ->assertSee('Terima Produk')->assertSee('Tolak Produk')->assertDontSee('Edit Produk');
        $this->put($url, ['name' => 'Nama baru'])->assertStatus(405);

        $this->assertSame($snapshot, $this->tenant->fresh()->getAttributes());
    }

    public function test_admin_tidak_bisa_mengedit_data_produk(): void
    {
        $url = route('admin.tenant.product.destroy', [$this->tenant, $this->pending]);
        $snapshot = $this->pending->getAttributes();

        $this->actingAs($this->admin)->get($url.'/edit')->assertNotFound();
        $this->patch($url, ['name' => 'Nama baru', 'price' => 5000])->assertStatus(405);

        $this->assertSame($snapshot, $this->pending->fresh()->getAttributes());
    }
    // 9.6 — Panel admin membatasi aksi produk pada persetujuan dan penghapusan.

    public function test_hanya_admin_bisa_menghapus_lapak_beserta_produk_tanpa_menghapus_akun(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/uji-lapak.jpg', 'foto');
        $this->pending->images()->create(['path' => 'storage/products/uji-lapak.jpg', 'sort' => 2]);
        $url = route('admin.tenant.destroy', $this->tenant);

        $this->actingAs($this->seller)->delete($url)->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Hapus Lapak');
        $this->delete($url)->assertRedirectToRoute('admin.dashboard');

        $this->assertDatabaseMissing('tenants', ['id' => $this->tenant->id]);
        $this->assertDatabaseMissing('products', ['tenant_id' => $this->tenant->id]);
        $this->assertDatabaseMissing('product_images', ['product_id' => $this->pending->id]);
        $this->assertDatabaseHas('users', ['id' => $this->tenant->user_id]);
        $this->assertDatabaseHas('tenants', ['id' => $this->seller->tenant->id]);
        Storage::disk('public')->assertMissing('products/uji-lapak.jpg');
    }

    public function test_produk_diterima_tampil_ke_publik_dan_tidak_dapat_ditolak_lewat_formulir_lama(): void
    {
        $params = [$this->tenant, $this->pending];
        $public = route('produk.show', $this->pending->slug);

        $this->get($public)->assertNotFound();
        $this->actingAs($this->admin)->patch(route('admin.tenant.product.approve', $params))
            ->assertRedirectToRoute('admin.tenant.show', $this->tenant);
        $this->delete(route('admin.tenant.product.destroy', $params))->assertSessionHasErrors('product');
        $this->assertDatabaseHas('products', ['id' => $this->pending->id, 'status' => 'approved']);

        $this->post(route('admin.logout'))->assertRedirectToRoute('admin.login');
        $this->get($public)->assertOk()->assertSee($this->pending->name);
        $this->get(route('marketplace', ['cari' => $this->pending->name]))->assertOk()->assertSee($this->pending->name);
    }

    public function test_menolak_produk_hanya_menghapus_produk_dan_fotonya(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/cabai.jpg', 'contoh');
        $this->pending->images()->create(['path' => 'storage/products/cabai.jpg', 'sort' => 2]);
        $this->actingAs($this->admin)->delete(route('admin.tenant.product.destroy', [$this->tenant, $this->pending]))
            ->assertSessionHas('ok', 'Pengajuan produk ditolak dan produknya dihapus.')
            ->assertRedirect(route('admin.tenant.show', $this->tenant));
        $this->assertDatabaseMissing('products', ['id' => $this->pending->id]);
        $this->assertDatabaseMissing('product_images', ['product_id' => $this->pending->id]);
        Storage::disk('public')->assertMissing('products/cabai.jpg');
        $this->assertDatabaseHas('tenants', ['id' => $this->tenant->id]);
        $this->assertDatabaseHas('users', ['id' => $this->tenant->user_id]);
    }
    // 9.7 — Produk yang ditolak dihapus bersama fotonya. Lapak dan pengguna pemiliknya tetap ada.

    public function test_permohonan_reset_tetap_netral_ketika_pengiriman_email_gagal(): void
    {
        Mail::shouldReceive('to')->once()->with($this->admin->email)
            ->andThrow(new \RuntimeException('SMTP tidak tersedia'));

        $this->post(route('admin.password.email'), ['email' => $this->admin->email])
            ->assertRedirectToRoute('admin.password.request')
            ->assertSessionHas(
                'status',
                'Permintaan pemulihan diterima. Jika email terdaftar sebagai administrator, periksa kotak masuk untuk tautan pemulihan.'
            );
    }

    public function test_pemulihan_sandi_mengirim_tautan_khusus_admin_sekali_pakai(): void
    {
        Mail::fake();
        $this->post('/admin/lupa-sandi', ['email' => $this->seller->email])->assertSessionHas('status');
        Mail::assertNothingSent();
        $this->get('/admin/lupa-sandi')->assertOk();
        $this->post('/admin/lupa-sandi', ['email' => $this->admin->email])->assertSessionHas('status');
        Mail::assertSent(AdminResetLinkMail::class, fn ($mail) => $mail->hasTo($this->admin->email));
        $link = Mail::sent(AdminResetLinkMail::class)->sole();
        $this->assertStringContainsString('Atur ulang kata sandi', $link->render());
        $this->get($link->url)->assertOk()->assertSee('Konfirmasi Kata Sandi Baru');
        $input = [
            'email' => $this->admin->email,
            'token' => basename(parse_url($link->url, PHP_URL_PATH)),
            'password' => 'Tani#2026Baru',
            'password_confirmation' => 'Tani#2026Baru',
        ];
        $this->post('/admin/atur-ulang-sandi', $input)->assertRedirect(route('admin.password.done'));
        $this->assertTrue(Hash::check($input['password'], $this->admin->fresh()->password));
        Mail::assertSent(AdminPasswordChangedMail::class, fn ($mail) => $mail->hasTo($this->admin->email));
        $this->post('/admin/atur-ulang-sandi', $input)->assertSessionHasErrors('password');
    }
    // 9.8 — Bagian 9 · Pengujian — Uji tautan pemulihan sekali pakai. Fungsi: Menguji pembatasan berdasarkan peran, isi email, keberhasilan penggantian sandi, dan penolakan pemakaian ulang token.
}
