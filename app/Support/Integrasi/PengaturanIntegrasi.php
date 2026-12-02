<?php

namespace App\Support\Integrasi;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * PENGATURAN INTEGRASI — nilai di SKMST_INTEGRASIS menimpa config() (yang aslinya dari .env) saat aplikasi berjalan.
 *
 * Seluruh kode PCare/SATUSEHAT/Mindray/SIKEU tetap membaca config() seperti biasa — tak ada yang perlu diubah.
 * terapkan() dipanggil sekali di AppServiceProvider::boot(); baris DB di-cache (masih TERENKRIPSI untuk rahasia —
 * cache tak pernah memuat rahasia polos), dekripsi terjadi di memori proses.
 *
 * Aman sebelum tabel dibuat / saat tes (sqlite): kegagalan baca → diam, semua tetap dari .env.
 * APP_KEY berganti → rahasia tak bisa dibuka: dilewati (nilai .env yang berlaku) + dicatat di log, isi ulang dari layar.
 */
final class PengaturanIntegrasi
{
    public const TABEL = 'skmst_integrasis';

    private const KUNCI_CACHE = 'integrasi:baris';

    /** @var array<string, mixed> nilai config SEBELUM ditimpa (= dari .env / bawaan config) */
    private static array $asli = [];

    /** @var array<string, true> kunci yang sedang ditimpa DB */
    private static array $dariDb = [];

    /** @var array<string, true> kunci rahasia yang gagal didekripsi (APP_KEY berganti) */
    private static array $rusak = [];

    public static function terapkan(): void
    {
        try {
            $baris = Cache::rememberForever(self::KUNCI_CACHE, fn () => DB::table(self::TABEL)
                ->get(['kunci', 'nilai', 'rahasia'])->map(fn ($r) => (array) $r)->all());
        } catch (Throwable) {
            return;   // tabel belum dibuat / DB lain (tes) — tetap .env
        }

        foreach ($baris as $r) {
            $kunci = (string) $r['kunci'];
            if (!KatalogIntegrasi::dikenal($kunci)) {
                continue;   // baris liar tak boleh menimpa config apa pun
            }
            if (!array_key_exists($kunci, self::$asli)) {
                self::$asli[$kunci] = config($kunci);
            }
            $nilai = $r['nilai'];
            if ($r['rahasia'] === '1' && $nilai !== null && $nilai !== '') {
                try {
                    $nilai = Crypt::decryptString($nilai);
                } catch (DecryptException) {
                    self::$rusak[$kunci] = true;
                    Log::warning("Pengaturan integrasi {$kunci} tak bisa didekripsi (APP_KEY berganti?) — memakai nilai .env.");
                    continue;
                }
            }
            config([$kunci => self::bentuk($kunci, $nilai)]);
            self::$dariDb[$kunci] = true;
        }
    }

    /** Ubah teks tersimpan ke tipe yang diharapkan kode pemakai (bool/int seperti di config/*.php). */
    private static function bentuk(string $kunci, ?string $nilai): mixed
    {
        return match (KatalogIntegrasi::kolom()[$kunci]['tipe']) {
            'bool' => filter_var($nilai, FILTER_VALIDATE_BOOL),
            'angka' => $nilai === null || $nilai === '' ? null : (int) $nilai,
            default => $nilai,
        };
    }

    /** 'db' | 'env' | 'bawaan' | 'kosong' | 'rusak' */
    public static function sumber(string $kunci): string
    {
        if (isset(self::$rusak[$kunci])) {
            return 'rusak';
        }
        if (isset(self::$dariDb[$kunci])) {
            return 'db';
        }
        $nilai = config($kunci);
        if ($nilai === null || $nilai === '') {
            return 'kosong';
        }
        $env = KatalogIntegrasi::kolom()[$kunci]['env'] ?? null;

        // Tak ada di .env tapi config punya nilai → nilai bawaan config/*.php (mis. service name 'orcl').
        return $env !== null && env($env) !== null ? 'env' : 'bawaan';
    }

    /** Nilai bawaan .env (sebelum ditimpa) — untuk ditampilkan di samping nilai DB. Jangan dipakai untuk rahasia. */
    public static function nilaiEnv(string $kunci): mixed
    {
        return array_key_exists($kunci, self::$asli) ? self::$asli[$kunci] : config($kunci);
    }

    public static function tabelTersedia(): bool
    {
        try {
            DB::table(self::TABEL)->limit(1)->count();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Simpan satu nilai (menimpa .env). Rahasia dienkripsi. Langsung berlaku di proses ini & request berikutnya.
     */
    public static function simpan(string $kunci, ?string $nilai, string $oleh): void
    {
        $def = KatalogIntegrasi::kolom()[$kunci] ?? throw new InvalidArgumentException("Kunci {$kunci} tidak ada di katalog integrasi.");
        $nilai = $nilai === null ? null : trim($nilai);
        self::validasi($def, $kunci, $nilai);

        $rahasia = $def['tipe'] === 'rahasia';
        $simpan = $rahasia && $nilai !== null && $nilai !== '' ? Crypt::encryptString($nilai) : $nilai;
        $isi = ['nilai' => $simpan, 'rahasia' => $rahasia ? '1' : '0', 'updated_at' => now(), 'updated_by' => mb_substr($oleh, 0, 100)];

        DB::transaction(function () use ($kunci, $isi) {
            $ada = DB::table(self::TABEL)->where('kunci', $kunci)->lockForUpdate()->exists();
            $ada
                ? DB::table(self::TABEL)->where('kunci', $kunci)->update($isi)
                : DB::table(self::TABEL)->insert($isi + ['kunci' => $kunci]);
        });

        if (!array_key_exists($kunci, self::$asli)) {
            self::$asli[$kunci] = config($kunci);
        }
        config([$kunci => self::bentuk($kunci, $nilai)]);
        self::$dariDb[$kunci] = true;
        unset(self::$rusak[$kunci]);
        self::setelahUbah($kunci, $oleh, 'diubah');
    }

    /** Kembalikan ke .env: hapus barisnya. */
    public static function hapus(string $kunci, string $oleh): void
    {
        if (!KatalogIntegrasi::dikenal($kunci)) {
            throw new InvalidArgumentException("Kunci {$kunci} tidak ada di katalog integrasi.");
        }
        DB::table(self::TABEL)->where('kunci', $kunci)->delete();
        if (array_key_exists($kunci, self::$asli)) {
            config([$kunci => self::$asli[$kunci]]);
        }
        unset(self::$dariDb[$kunci], self::$rusak[$kunci]);
        self::setelahUbah($kunci, $oleh, 'dikembalikan ke .env');
    }

    private static function validasi(array $def, string $kunci, ?string $nilai): void
    {
        if ($nilai === null || $nilai === '') {
            return;
        }
        if (mb_strlen($nilai) > 1000) {
            throw new InvalidArgumentException("{$def['label']}: maksimal 1000 karakter.");
        }
        match ($def['tipe']) {
            'url' => filter_var($nilai, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $nilai)
                ?: throw new InvalidArgumentException("{$def['label']}: harus URL http(s)://…"),
            'angka' => ctype_digit($nilai) ?: throw new InvalidArgumentException("{$def['label']}: harus angka bulat ≥ 0."),
            'bool' => in_array($nilai, ['0', '1'], true) ?: throw new InvalidArgumentException("{$def['label']}: 0 atau 1."),
            default => true,
        };
        if ($kunci === 'services.sikeu.jwt_secret' && mb_strlen($nilai) < 32) {
            throw new InvalidArgumentException('JWT secret SIKEU minimal 32 karakter (di bawah itu API dimatikan).');
        }
    }

    private static function setelahUbah(string $kunci, string $oleh, string $aksi): void
    {
        Cache::forget(self::KUNCI_CACHE);
        if (str_starts_with($kunci, 'database.connections.')) {
            DB::purge(explode('.', $kunci)[2]);   // koneksi berikutnya memakai nilai baru
        }
        // Nilai TIDAK dicatat (bisa rahasia) — cukup siapa & kunci apa.
        Log::info("Pengaturan integrasi {$kunci} {$aksi} oleh {$oleh}.");
    }
}
