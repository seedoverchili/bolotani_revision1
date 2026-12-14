<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ProductModerationController;
use App\Http\Controllers\AuthController as SharedAuthController;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->group(function () {
    // 1.03 Menambahkan /admin di depan URL dan admin. di depan nama semua rute dalam grup.
    Route::middleware('guest')->group(function () {
        // 1.04 Middleware bawaan ini mengizinkan pengguna yang belum login membuka rute masuk dan pemulihan sandi.
        Route::get('/masuk', [AuthController::class, 'showLogin'])->name('login');
        // 1.05 GET /admin/masuk menjalankan showLogin() saat formulir diminta oleh browser.
        Route::post('/masuk', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.store');
        // 1.11 POST /admin/masuk memanggil login() melalui pembatas percobaan throttle:login.

        Route::get('/lupa-sandi', [AuthController::class, 'forgot'])->name('password.request');
        // 2.02 Menghubungkan halaman lupa sandi dengan fungsi forgot().
        Route::post('/lupa-sandi', [AuthController::class, 'sendLink'])->middleware('throttle:admin-reset')->name('password.email');
        // 2.05 Menjalankan sendLink(). Middleware admin-reset membatasi jumlah permintaan.

        Route::get('/atur-ulang-sandi/{token}', [AuthController::class, 'resetForm'])->name('password.reset');
        // 2.18 Tautan di Mailtrap membuka resetForm() dan membawa token sebagai bagian dari URL.
        Route::post('/atur-ulang-sandi', [AuthController::class, 'reset'])->middleware('throttle:admin-reset')->name('password.update');
        // 2.22 Meneruskan formulir ke reset() setelah melewati pembatas permintaan admin-reset.
        Route::view('/sandi-berhasil', 'admin.reset-done')->name('password.done');
        // 2.31 Membuka Blade admin.reset-done setelah redirect dari controller.
    });

    Route::middleware(['auth', EnsureRole::class.':admin'])->scopeBindings()->group(function () {
        // 1.23 Dashboard dan aksi admin memerlukan sesi aktif serta peran admin. scopeBindings() juga mengikat produk pada lapak dalam URL.
        Route::post('/keluar', [SharedAuthController::class, 'logout'])->name('logout');
        // Logout admin memakai URL /admin/keluar agar pengalihan tetap di area admin.
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        // 4.01 GET /admin membuka dashboard admin dan daftar lapak.
        Route::get('/tenant/{tenant}', [DashboardController::class, 'show'])->name('tenant.show');
        // 4.04 GET /admin/tenant/{tenant} memanggil show() dengan data lapak dari URL.

        Route::delete('/tenant/{tenant}', [DashboardController::class, 'destroyTenant'])->name('tenant.destroy');
        // Penghapusan lapak adalah aksi tersendiri dan membutuhkan konfirmasi di dashboard.

        // Admin dapat menerima atau menolak produk yang masih menunggu.
        Route::prefix('/tenant/{tenant}/produk/{product}')->name('tenant.product.')->group(function () {
            Route::patch('/setujui', [ProductModerationController::class, 'approve'])->name('approve');
            // 4.08 Rute PATCH memanggil approve(). scopeBindings memastikan produk berasal dari lapak pada URL.
            Route::delete('/', [ProductModerationController::class, 'destroy'])->name('destroy');
        });
    });
});
