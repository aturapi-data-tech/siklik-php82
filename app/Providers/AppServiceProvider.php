<?php

namespace App\Providers;

use App\Services\AppMenu;
use App\Support\AksesHalaman;
use App\Support\AksiRole;
use App\Support\LogCetak;
use App\Support\PdfTercatat;
use Livewire\Livewire;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // JEJAK CETAK — semua Pdf::loadView() dicatat ke SKTXN_LOG_CETAKS (App\Support\LogCetak, port sirus).
        // Menggantikan binding bawaan barryvdh/laravel-dompdf (provider paket didaftarkan lebih dulu
        // daripada provider aplikasi, jadi binding ini yang berlaku).
        $this->app->bind('dompdf.wrapper', function ($app) {
            return new PdfTercatat($app['dompdf'], $app['config'], $app['files'], $app['view']);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Pengaturan aplikasi luar dari tabel SKMST_INTEGRASIS menimpa .env (Sistem → Pengaturan Integrasi).
        // PALING AWAL: rute API SIKEU, koneksi Mindray & trait BPJS/SATUSEHAT membaca config() sesudah ini.
        \App\Support\Integrasi\PengaturanIntegrasi::terapkan();

        // JEJAK CETAK — judul & kode formulir RM dari prop layout PDF, untuk LogCetak.
        View::composer('components.pdf.layout-*', function ($view) {
            $dataLayout = $view->getData();
            LogCetak::tandaiLayout(
                is_string($dataLayout['title'] ?? null) ? $dataLayout['title'] : null,
                is_string($dataLayout['kode'] ?? null) ? $dataLayout['kode'] : null,
            );
        });

        // Penjaga URL halaman ikut berjalan di setiap aksi Livewire (/livewire/update), bukan cuma
        // saat halaman dibuka. Hanya berlaku untuk route ber-middleware akses.halaman (routes/web.php).
        Livewire::addPersistentMiddleware([\App\Http\Middleware\CekAksesHalaman::class]);

        // Hak akses model sirus (port 1 Des 2026, docs/standar-hak-akses.md):
        // permission halaman `{route}.{lihat|tambah|ubah|hapus}` lewat aturan yang sama dengan
        // penjaga URL (cadangan roles berkas program bila `akses:sinkron` belum jalan). Ability
        // lain → null (diteruskan ke Gate biasa).
        Gate::before(fn ($user, string $ability) => AksesHalaman::aturAbility($user, $ability));

        // Aksi khusus (dulu Gate::define hasAnyRole satu per satu): nama Gate TETAP sama
        // (dokumen.hapus, rujukan.kirim, …) supaya @can yang ada tak berubah; kini dicentang per
        // role di Role Control (kolom Khusus). Katalog di berkas program (kunci 'aksiKhusus').
        foreach (array_keys(AksiRole::khusus()) as $namaAksi) {
            Gate::define($namaAksi, fn ($user) => AksesHalaman::bolehKhusus($user, $namaAksi));
        }

        // Pintu modal: listener #[On] modal bersama dijaga Gate::authorize('pintu.<event>').
        foreach (array_keys(AksesHalaman::pintu()) as $eventPintu) {
            Gate::define('pintu.' . $eventPintu, fn ($user) => AksesHalaman::gatePintu($user, $eventPintu));
        }

        // API SIKEU (keuangan): satu snapshot = satu panggilan per cabang jurnal → 600/menit per IP; token 10/menit.
        // WAJIB di sini (bukan di callback then: withRouting) supaya tetap ada saat route di-cache.
        RateLimiter::for('sikeu-api', fn (Request $request) => Limit::perMinute(600)->by($request->ip()));
        RateLimiter::for('sikeu-token', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // Share $sidebarMenus (grouped + filtered by user role) ke sidebar layout.
        // Tidak query DB di guest pages — guard via auth check.
        View::composer('layouts.app-sidebar', function ($view) {
            $view->with('sidebarMenus', AppMenu::grouped(auth()->user()));
        });
    }
}
