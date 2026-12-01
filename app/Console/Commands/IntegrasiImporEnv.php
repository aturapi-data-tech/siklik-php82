<?php

namespace App\Console\Commands;

use App\Support\Integrasi\KatalogIntegrasi;
use App\Support\Integrasi\PengaturanIntegrasi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Pindahkan pengaturan aplikasi luar dari .env ke tabel SKMST_INTEGRASIS (sekali jalan, saat beralih ke layar
 * Sistem → Pengaturan Integrasi). Hanya variabel .env yang TERISI yang disalin; rahasia dienkripsi APP_KEY.
 * Nilai tak pernah dicetak. Baris yang sudah ada di tabel dilewati kecuali --timpa.
 *
 *   php artisan integrasi:impor-env            # salin
 *   php artisan integrasi:impor-env --kering   # hanya tampilkan apa yang akan disalin
 *   php artisan integrasi:impor-env --timpa    # timpa baris yang sudah diatur dari layar
 *
 * Sesudahnya baris-baris itu boleh dihapus dari .env (daftar nama variabel dicetak di akhir).
 */
class IntegrasiImporEnv extends Command
{
    protected $signature = 'integrasi:impor-env {--kering : Jangan simpan, tampilkan saja} {--timpa : Timpa baris yang sudah ada di tabel}';

    protected $description = 'Salin pengaturan aplikasi luar (BPJS, SATUSEHAT, Mindray, SIKEU) dari .env ke tabel SKMST_INTEGRASIS';

    public function handle(): int
    {
        if (!PengaturanIntegrasi::tabelTersedia()) {
            $this->error('Tabel SKMST_INTEGRASIS belum ada — jalankan database/sql/2026_12_01_create_skmst_integrasis.sql dulu.');

            return self::FAILURE;
        }

        $sudahAda = DB::table(PengaturanIntegrasi::TABEL)->pluck('kunci')->flip();
        $disalin = $dilewati = $gagal = 0;
        $boleh = [];

        foreach (KatalogIntegrasi::kolom() as $kunci => $def) {
            $mentah = env($def['env']);
            if ($mentah === null || $mentah === '') {
                continue;   // tak diisi di .env → biarkan kosong / bawaan config
            }
            $nilai = match ($def['tipe']) {
                'bool' => filter_var($mentah, FILTER_VALIDATE_BOOL) ? '1' : '0',
                default => (string) $mentah,
            };
            $tampil = $def['tipe'] === 'rahasia' ? '(rahasia)' : $nilai;

            if (isset($sudahAda[$kunci]) && !$this->option('timpa')) {
                $this->line("  = {$def['env']} → sudah diatur di layar, dilewati");
                $dilewati++;
                $boleh[] = $def['env'];
                continue;
            }
            if ($this->option('kering')) {
                $this->line("  ~ {$def['env']} → {$kunci} = {$tampil}");
                continue;
            }
            try {
                PengaturanIntegrasi::simpan($kunci, $nilai, 'impor-env');
                $this->line("  + {$def['env']} → {$kunci}" . ($def['tipe'] === 'rahasia' ? ' (terenkripsi)' : ''));
                $disalin++;
                $boleh[] = $def['env'];
            } catch (InvalidArgumentException $e) {
                $this->warn("  ! {$def['env']}: {$e->getMessage()} — tidak disalin, tetap pakai .env");
                $gagal++;
            }
        }

        $this->newLine();
        $diTabel = DB::table(PengaturanIntegrasi::TABEL)->count();
        if ($disalin === 0 && $dilewati === 0 && $gagal === 0) {
            $this->info("Tidak ada variabel integrasi di .env — tidak ada yang perlu disalin. Tabel sudah berisi {$diTabel} pengaturan.");

            return self::SUCCESS;
        }
        $this->info("Disalin {$disalin}, sudah ada {$dilewati}, gagal {$gagal}. Tabel kini berisi {$diTabel} pengaturan.");
        if ($boleh !== [] && !$this->option('kering')) {
            $this->line('Variabel .env yang kini boleh dihapus (nilainya sudah di tabel):');
            $this->line('  ' . implode(' ', array_unique($boleh)));
        }

        return $gagal === 0 ? self::SUCCESS : self::FAILURE;
    }
}
