<?php

namespace Tests\Feature;

use App\Mail\SellerActionMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SellerVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_pendaftaran_memerlukan_tautan_verifikasi_sekali_pakai(): void
    {
        Mail::fake();
        $input = [
            'name' => 'Pedagang Uji',
            'email' => 'pedagang@example.test',
            'password' => 'Tani1234',
            'password_confirmation' => 'Tani1234',
            'business_name' => 'Lapak Uji',
            'categories' => ['hasil_pertanian'],
            'whatsapp' => '081234567890',
            'address' => 'Banyuwangi',
            'lat' => -8.2192,
            'lng' => 114.3267,
            'agree' => '1',
        ];
        $this->post(route('register.store'), $input)->assertRedirect(route('login'));
        $this->assertGuest();

        $user = User::whereEmail($input['email'])->sole();
        $this->assertNull($user->email_verified_at);
        $this->assertNotNull($user->tenant);
        $mail = Mail::sent(SellerActionMail::class)->sole();
        $this->assertTrue($mail->hasTo($user->email));
        $this->assertStringContainsString('Verifikasi email', $mail->render());
        $this->get($mail->url.'&tambahan=1')->assertForbidden();
        $this->head($mail->url)->assertNoContent();
        $this->assertNull($user->fresh()->email_verified_at);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => $input['password']])
            ->assertRedirect(route('login'));
        $this->assertGuest();
        Mail::assertSentCount(2);

        $this->get($mail->url)->assertRedirect(route('penjual.dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->get(route('penjual.dashboard'))->assertOk();
        $this->post(route('logout'));
        $this->get($mail->url)->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
