<?php

namespace App\Console\Commands;

use App\Support\OracleLob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Jadikan SKTXN_RJOBATRACIKANS.RJOBAT_DTL unik di seluruh tabel (pola sirus / form Oracle asli:
 * nvl(max(rjobat_dtl)+1,1) dari SELURUH tabel). Keputusan 3 Des 2026.
 *
 * Latar: siklik-lite memberi nomor PER KUNJUNGAN (max(rjobat_dtl) WHERE rj_no = … + 1), sehingga nomor
 * 1, 2, 3 … kembar lintas kunjungan (nomor 1 = 1.277 baris di dev). Kode sirus yang diport ke siklik-php82
 * menganggap nomor itu unik.
 *
 * Cara kerja (SATU transaksi, tabel racikan dikunci EXCLUSIVE supaya tak ada insert di tengah jalan):
 *   1. Untuk tiap nomor kembar, baris dengan rj_no TERKECIL mempertahankan nomornya; sisanya diberi nomor
 *      baru = max(rjobat_dtl) + 1, + 2, … (urut rj_no, nomor lama).
 *   2. JSON kunjungan (datadaftarpolirj_json → eresepRacikan[].rjObatDtl) diganti lama → baru untuk
 *      kunjungan yang sama. Hanya key itu yang disentuh.
 *   3. Peta lama → baru disimpan ke storage/app/migrasi/racikan-dtl-<waktu>.csv (bukti & bahan rollback).
 *
 * Default = UJI (tanpa menulis). Jalankan sesudah 2026_12_03_primary_key_tabel_sisa.sql, lalu pasang
 * database/sql/2026_12_03_racikan_dtl_unik.sql (PK pindah ke RJOBAT_DTL).
 *
 *   php artisan siklik:unikkan-nomor-racikan
 *   php artisan siklik:unikkan-nomor-racikan --jalankan
 */
class SiklikUnikkanNomorRacikan extends Command
{
    protected $signature = 'siklik:unikkan-nomor-racikan {--jalankan : Tulis ke DB (tanpa ini hanya uji)}';

    protected $description = 'Beri nomor baru racikan RJ yang kembar lintas kunjungan (data siklik-lite) + sesuaikan JSON e-resep';

    public function handle(): int
    {
        $tulis = (bool) $this->option('jalankan');
        $this->info($tulis ? 'MODE TULIS' : 'MODE UJI (tanpa menulis)');

        $hasil = DB::transaction(function () use ($tulis) {
            if ($tulis) {
                DB::statement('LOCK TABLE sktxn_rjobatracikans IN EXCLUSIVE MODE');
            }

            $barisList = DB::select("
                SELECT rj_no, rjobat_dtl FROM (
                    SELECT rj_no, rjobat_dtl,
                           ROW_NUMBER() OVER (PARTITION BY rjobat_dtl ORDER BY rj_no) AS urut
                    FROM sktxn_rjobatracikans
                ) WHERE urut > 1
                ORDER BY rj_no, rjobat_dtl");

            $nomor = (int) DB::table('sktxn_rjobatracikans')->max('rjobat_dtl');
            $petaPerKunjungan = [];
            foreach ($barisList as $b) {
                $petaPerKunjungan[(int) $b->rj_no][(int) $b->rjobat_dtl] = ++$nomor;
            }

            $stat = ['baris' => count($barisList), 'kunjungan' => count($petaPerKunjungan),
                'jsonDiubah' => 0, 'jsonEntriDiganti' => 0, 'jsonTanpaEntri' => 0, 'jsonRusak' => 0];

            foreach ($petaPerKunjungan as $rjNo => $peta) {
                if ($tulis) {
                    foreach ($peta as $lama => $baru) {
                        DB::table('sktxn_rjobatracikans')->where('rj_no', $rjNo)->where('rjobat_dtl', $lama)
                            ->update(['rjobat_dtl' => $baru]);
                    }
                }

                $q = DB::table('sktxn_rjhdrs')->where('rj_no', $rjNo);
                $row = ($tulis ? $q->lockForUpdate() : $q)->select('datadaftarpolirj_json')->first();
                $teks = $row ? OracleLob::read($row->datadaftarpolirj_json, 'sktxn_rjhdrs', 'rj_no', $rjNo, 'datadaftarpolirj_json') : '';
                $data = trim((string) $teks) === '' ? null : json_decode((string) $teks, true);
                if (! is_array($data)) {
                    $stat['jsonRusak']++;

                    continue;
                }

                $diganti = 0;
                foreach (($data['eresepRacikan'] ?? []) as $i => $entri) {
                    $lama = $entri['rjObatDtl'] ?? null;
                    if (is_numeric($lama) && isset($peta[(int) $lama])) {
                        $data['eresepRacikan'][$i]['rjObatDtl'] = $peta[(int) $lama];
                        $diganti++;
                    }
                }

                if ($diganti === 0) {
                    $stat['jsonTanpaEntri']++;

                    continue;
                }
                $stat['jsonDiubah']++;
                $stat['jsonEntriDiganti'] += $diganti;
                if ($tulis) {
                    DB::table('sktxn_rjhdrs')->where('rj_no', $rjNo)->update([
                        'datadaftarpolirj_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                    ]);
                }
            }

            return [$stat, $petaPerKunjungan];
        });

        [$stat, $petaPerKunjungan] = $hasil;

        $this->table(
            ['baris racikan diberi nomor baru', 'kunjungan', 'JSON diubah', 'entri JSON diganti', 'JSON tanpa entri cocok', 'JSON rusak/kosong'],
            [[$stat['baris'], $stat['kunjungan'], $stat['jsonDiubah'], $stat['jsonEntriDiganti'], $stat['jsonTanpaEntri'], $stat['jsonRusak']]]
        );

        if ($tulis && $stat['baris'] > 0) {
            $dir = storage_path('app/migrasi');
            File::ensureDirectoryExists($dir);
            $berkas = $dir . '/racikan-dtl-' . now(config('app.timezone'))->format('Ymd-His') . '.csv';
            $isi = "rj_no,rjobat_dtl_lama,rjobat_dtl_baru\n";
            foreach ($petaPerKunjungan as $rjNo => $peta) {
                foreach ($peta as $lama => $baru) {
                    $isi .= "{$rjNo},{$lama},{$baru}\n";
                }
            }
            File::put($berkas, $isi);
            $this->info("Peta nomor disimpan: {$berkas}");
        }

        $sisa = (int) DB::selectOne('SELECT COUNT(*) c FROM (SELECT rjobat_dtl FROM sktxn_rjobatracikans GROUP BY rjobat_dtl HAVING COUNT(*) > 1)')->c;
        $this->line("Nomor racikan yang masih kembar: {$sisa}");
        if (! $tulis && $stat['baris'] > 0) {
            $this->comment('Jalankan ulang dengan --jalankan untuk menulis.');
        }

        return self::SUCCESS;
    }
}
