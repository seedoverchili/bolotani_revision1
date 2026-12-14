<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        // 1.01 Memuat file rute web. Rute web dapat memakai sesi dan pemeriksaan CSRF.
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('admin', 'admin/*')
            ? route('admin.login')
            : route('login'));
            // 1.25 redirectGuestsTo() memilih /admin/masuk untuk tamu yang mencoba URL admin. Untuk URL lainnya, tujuan menjadi halaman masuk penjual.

        $middleware->redirectUsersTo(fn (Request $request) => $request->user()->isAdmin()
            ? route('admin.dashboard')
            : route('penjual.dashboard'));
            // 1.26 redirectUsersTo() dipakai saat pengguna yang sudah login membuka rute khusus tamu. Tujuannya dashboard sesuai peran akun.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (HttpException $exception, Request $request) {
            // Tautan keluar dari halaman lama dapat membawa token dari sesi yang sudah habis.
            if ($exception->getPrevious() instanceof TokenMismatchException
                && $request->routeIs('admin.logout', 'logout')
                && ! $request->expectsJson()
                && $request->user() === null) {
                return to_route($request->routeIs('admin.logout') ? 'admin.login' : 'login')
                    ->with('status', 'Sesi sudah berakhir. Silakan masuk kembali.');
            }

            return null;
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
