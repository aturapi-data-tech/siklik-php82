<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // API SIKEU (keuangan, baca saja; kontrak = sirus-php82) — prefix /api/sikeu, dimuat hanya bila
            // SIKEU_API_JWT_SECRET ≥ 32 karakter. Rate limiter 'sikeu-api' & 'sikeu-token' di AppServiceProvider::boot()
            // (callback ini dilewati saat route di-cache). SIKEU_API_HOST terisi → hanya host itu. Lihat docs/api-sikeu.md.
            if (strlen((string) config('services.sikeu.jwt_secret')) >= 32) {
                $hostSikeu = (string) config('services.sikeu.host', '');
                ($hostSikeu !== '' ? Route::domain($hostSikeu) : Route::prefix(''))
                    ->prefix('api/sikeu')
                    ->middleware([\Illuminate\Routing\Middleware\SubstituteBindings::class, 'throttle:sikeu-api'])
                    ->name('sikeu.')
                    ->group(base_path('routes/api-sikeu.php'));
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Track user aktif (users.last_seen_at + last_seen_route, throttled 1 menit)
        // — dipakai halaman Sistem → User Online.
        $middleware->web(append: [
            \App\Http\Middleware\TrackUserActivity::class,
        ]);

        // Penjaga URL halaman per centang Role Control (App\Support\AksesHalaman).
        $middleware->alias([
            'akses.halaman' => \App\Http\Middleware\CekAksesHalaman::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
