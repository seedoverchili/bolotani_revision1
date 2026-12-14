<?php

namespace App\Http\Controllers;

use App\Mail\SellerActionMail;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Mailer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        $pending = null;
        if (Auth::attemptWhen($credentials + ['role' => 'penjual'], function (User $user) use (&$pending) {
            if ($user->email_verified_at !== null) {
                return true;
            }

            $pending = $user;

            return false;
        }, $request->boolean('remember'))) {
            $request->session()->regenerate();

            $intended = $request->session()->pull('url.intended');
            $sellerPages = [route('penjual.dashboard'), route('penjual.foto')];
            // Tujuan yang disimpan hanya dipakai jika merupakan halaman GET milik penjual.
            if (is_string($intended) && in_array(strtok($intended, '?#'), $sellerPages, true)) {
                return redirect()->to($intended);
            }

            return to_route('penjual.dashboard');
        }

        if ($pending !== null) {
            return $this->sendVerification($pending);
        }

        return to_route('login')->withInput($request->only('email'))->withErrors(['email' => 'Email atau kata sandi salah.']);
        // Kredensial yang salah dikembalikan ke formulir masuk penjual.
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        // Koma desimal (-8,2192) diterima sebagai titik.
        $request->merge(array_map(fn ($v) => is_string($v) ? str_replace(',', '.', trim($v)) : $v, $request->only(['lat', 'lng'])));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'regex:/[A-Za-z]/', 'regex:/\d/'],
            'business_name' => ['required', 'string', 'max:160'],
            'categories' => ['required', 'array', 'min:1'],
            'categories.*' => [Rule::in(array_keys(Product::CATEGORIES))],
            'whatsapp' => ['required', 'regex:/^\d[\d\s-]{7,}$/'],
            'business_email' => ['nullable', 'email'],
            'kecamatan' => ['nullable', 'string', 'max:80'],
            'desa' => ['nullable', 'string', 'max:80'],
            'address' => ['required', 'string', 'max:500'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'agree' => ['accepted'],
        ], [
            'name.required' => 'Nama penanggung jawab wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah terdaftar. Silakan masuk.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'password.regex' => 'Kata sandi harus kombinasi huruf dan angka.',
            'business_name.required' => 'Nama usaha wajib diisi.',
            'categories.required' => 'Pilih minimal satu kategori.',
            'whatsapp.required' => 'Nomor WhatsApp wajib diisi.',
            'whatsapp.regex' => 'Nomor WhatsApp tidak valid.',
            'lat.required' => 'Tentukan titik koordinat lapak di peta.',
            'lng.required' => 'Tentukan titik koordinat lapak di peta.',
            'address.required' => 'Alamat lengkap wajib diisi.',
            'agree.accepted' => 'Anda harus menyetujui syarat dan ketentuan.',
        ]);

        $wa = '0'.ltrim(preg_replace('/\D+/', '', $data['whatsapp']), '0');

        $user = DB::transaction(function () use ($data, $wa) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => 'penjual',
            ]);

            $slug = Str::slug($data['business_name']);
            if (Tenant::where('slug', $slug)->exists()) {
                $slug .= '-'.Str::lower(Str::random(4));
            }

            Tenant::create([
                'user_id' => $user->id,
                'code' => 'TKT-'.now()->format('Y').'-'.str_pad((string) (Tenant::max('id') + 1), 4, '0', STR_PAD_LEFT),
                'name' => $data['business_name'],
                'slug' => $slug,
                'owner_name' => $data['name'],
                'whatsapp' => $wa,
                'email' => ($data['business_email'] ?? null) ?: $data['email'],
                'categories' => $data['categories'],
                'main_category' => Product::CATEGORIES[$data['categories'][0]] ?? null,
                'kecamatan' => $data['kecamatan'] ?? '',
                'desa' => $data['desa'] ?? null,
                'address' => $data['address'],
                'lat' => $data['lat'] ?? null,
                'lng' => $data['lng'] ?? null,
                'status' => 'approved',
                'approved_at' => now(),
            ]);

            return $user;
        });

        return $this->sendVerification($user);
    }

    private function sendVerification(User $user)
    {
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);
        $sent = Mailer::send($user->email, new SellerActionMail(
            $url, 60, 'Verifikasi email pedagang Bolo Tani', 'Verifikasi email'
        ));

        $redirect = to_route('login')->withInput(['email' => $user->email]);

        return $sent
            ? $redirect->with('status', 'Buka tautan verifikasi di email Anda untuk masuk ke dashboard.')
            : $redirect->withErrors(['email' => 'Email verifikasi gagal dikirim. Masuk dengan sandi yang benar untuk mencoba lagi.']);
    }

    public function verify(Request $request, string $id, string $hash)
    {
        if ($request->isMethod('HEAD')) {
            return response()->noContent();
        }

        $user = User::where('role', 'penjual')->findOrFail($id);
        abort_unless(hash_equals(sha1($user->email), $hash), 403);

        $verified = User::whereKey($user->id)->where('email', $user->email)
            ->where('role', 'penjual')->whereNull('email_verified_at')
            ->update(['email_verified_at' => now()]);

        if ($verified === 0) {
            return to_route('login')->with('status', 'Tautan sudah digunakan. Silakan masuk dengan kata sandi.');
        }

        Auth::login($user->refresh());
        $request->session()->regenerate();

        return to_route('penjual.dashboard')->with('ok', 'Email terverifikasi. Selamat datang di Bolo Tani!');
    }

    public function logout(Request $request)
    {
        // Kenali area dan peran akun sebelum menghapus sesi. URL lama /keluar masih bisa dipakai admin.
        $admin = $request->routeIs('admin.logout') || $request->user()?->isAdmin();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route($admin ? 'admin.login' : 'login');
    }
}
