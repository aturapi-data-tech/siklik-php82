<?php

namespace App\Console\Commands;

use App\Support\Integrasi\KatalogIntegrasi;
use App\Support\Integrasi\PengaturanIntegrasi;
use App\Support\OracleLob;
use App\Support\PenilaianLegacy;
use App\Support\TtdUser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * UPGRADE DATA PRODUKSI — pasangan database/sql/upgrade-produksi/upgrade_siklik_php82.sql (3 Des 2026).
 * Gabungan perintah sekali-pakai yang dulu terpisah (integrasi:impor-env, siklik:migrasi-json-emr,
 * siklik:unikkan-nomor-racikan, siklik:satukan-folder-ttd). HAPUS berkas ini bersama skrip upgrade SQL
 * setelah produksi selesai di-upgrade.
 *
 * Langkah (urut):
 *   integrasi  pengaturan BPJS/SATUSEHAT/Mindray/SIKEU dari .env → SKMST_INTEGRASIS (rahasia dienkripsi APP_KEY;
 *              baris yang sudah diatur dari layar dilewati kecuali --timpa-integrasi; nilai tak pernah dicetak)
 *   json-emr   JSON EMR RJ legacy → bentuk baru: penilaian resikoJatuh/nyeri objek → list entri (salinan legacy
 *              disimpan untuk rollback), objek penilaian kosong → [], eresep/diagnosis berlubang → array_values.
 *              Log ke docs/migrasi-skema-data.md §3.
 *   racikan    SKTXN_RJOBATRACIKANS.RJOBAT_DTL kembar lintas kunjungan (data siklik-lite, nomor per kunjungan) →
 *              nomor baru max+1…; JSON eresepRacikan[].rjObatDtl ikut. SATU transaksi + LOCK TABLE. Peta lama→baru
 *              ke storage/app/migrasi/racikan-dtl-*.csv. Sesudahnya jalankan ULANG skrip SQL (bagian 6 → PK RJOBAT_DTL).
 *   ttd        berkas TTD petugas di UserTtd/ (atau nama-berkas-saja) → storage/app/public/ttd/, kolom ikut;
 *              berkas yang tidak ditemukan dibiarkan & dilaporkan.
 *
 * Default = UJI (tanpa menulis). BACKUP dulu (exp schema + storage/app/public) sebelum --jalankan.
 *
 *   php artisan siklik:upgrade-data                         # uji semua langkah
 *   php artisan siklik:upgrade-data --jalankan              # tulis semua langkah
 *   php artisan siklik:upgrade-data --langkah=racikan       # satu/lebih langkah (pisah koma)
 *   php artisan siklik:upgrade-data --langkah=json-emr --rjno=1923
 *   php artisan siklik:upgrade-data --langkah=json-emr --rollback-json --jalankan
 */
class SiklikUpgradeData extends Command
{
    private const LANGKAH = ['integrasi', 'json-emr', 'racikan', 'ttd'];

    protected $signature = 'siklik:upgrade-data
        {--jalankan : Tulis (tanpa ini hanya uji)}
        {--langkah= : Langkah tertentu, pisah koma: integrasi,json-emr,racikan,ttd (bawaan semua)}
        {--timpa-integrasi : integrasi — timpa baris yang sudah diatur dari layar}
        {--rjno= : json-emr — batasi satu rj_no}
        {--rollback-json : json-emr — pulihkan salinan penilaian legacy}
        {--tanpa-log : json-emr — jangan tulis log ke docs/migrasi-skema-data.md}';

    protected $description = 'Upgrade DATA produksi sekali jalan (integrasi .env, JSON EMR legacy, nomor racikan, folder TTD) — pasangan skrip upgrade SQL';

    private bool $tulis = false;

    public function handle(): int
    {
        $this->tulis = (bool) $this->option('jalankan');
        $dipilih = $this->option('langkah') ? array_map('trim', explode(',', (string) $this->option('langkah'))) : self::LANGKAH;
        $salah = array_diff($dipilih, self::LANGKAH);
        if ($salah !== []) {
            $this->error('Langkah tidak dikenal: ' . implode(', ', $salah) . ' — pilihan: ' . implode(', ', self::LANGKAH));

            return self::FAILURE;
        }

        $this->info($this->tulis ? 'MODE TULIS' : 'MODE UJI (tanpa menulis)');
        $hasil = self::SUCCESS;
        foreach (self::LANGKAH as $langkah) {
            if (! in_array($langkah, $dipilih, true)) {
                continue;
            }
            $this->newLine();
            $this->line("<fg=cyan>━━ {$langkah} ━━</>");
            $ok = match ($langkah) {
                'integrasi' => $this->integrasi(),
                'json-emr' => $this->jsonEmr(),
                'racikan' => $this->racikan(),
                'ttd' => $this->ttd(),
            };
            if (! $ok) {
                $hasil = self::FAILURE;
            }
        }

        if (! $this->tulis) {
            $this->newLine();
            $this->comment('Jalankan ulang dengan --jalankan untuk menulis.');
        }

        return $hasil;
    }

    /* ═══════════════════════════ integrasi ═══════════════════════════ */

    private function integrasi(): bool
    {
        if (! PengaturanIntegrasi::tabelTersedia()) {
            $this->error('Tabel SKMST_INTEGRASIS belum ada — jalankan database/sql/upgrade-produksi/upgrade_siklik_php82.sql dulu.');

            return false;
        }

        $sudahAda = DB::table(PengaturanIntegrasi::TABEL)->pluck('kunci')->flip();
        $disalin = $dilewati = $gagal = 0;
        $boleh = [];

        foreach (KatalogIntegrasi::kolom() as $kunci => $def) {
            $mentah = env($def['env']);
            if ($mentah === null || $mentah === '') {
                continue;
            }
            $nilai = match ($def['tipe']) {
                'bool' => filter_var($mentah, FILTER_VALIDATE_BOOL) ? '1' : '0',
                default => (string) $mentah,
            };
            $tampil = $def['tipe'] === 'rahasia' ? '(rahasia)' : $nilai;

            if (isset($sudahAda[$kunci]) && ! $this->option('timpa-integrasi')) {
                $this->line("  = {$def['env']} → sudah diatur di layar, dilewati");
                $dilewati++;
                $boleh[] = $def['env'];
                continue;
            }
            if (! $this->tulis) {
                $this->line("  ~ {$def['env']} → {$kunci} = {$tampil}");
                continue;
            }
            try {
                PengaturanIntegrasi::simpan($kunci, $nilai, 'upgrade-data');
                $this->line("  + {$def['env']} → {$kunci}" . ($def['tipe'] === 'rahasia' ? ' (terenkripsi)' : ''));
                $disalin++;
                $boleh[] = $def['env'];
            } catch (InvalidArgumentException $e) {
                $this->warn("  ! {$def['env']}: {$e->getMessage()} — tidak disalin, tetap pakai .env");
                $gagal++;
            }
        }

        $diTabel = DB::table(PengaturanIntegrasi::TABEL)->count();
        $this->info("Disalin {$disalin}, sudah ada {$dilewati}, gagal {$gagal}. Tabel berisi {$diTabel} pengaturan.");
        if ($boleh !== [] && $this->tulis) {
            $this->line('Variabel .env yang kini boleh dihapus (nilainya sudah di tabel):');
            $this->line('  ' . implode(' ', array_unique($boleh)));
        }

        return $gagal === 0;
    }

    /* ═══════════════════════════ json-emr ═══════════════════════════ */

    private function jsonEmr(): bool
    {
        $rollback = (bool) $this->option('rollback-json');
        if ($rollback) {
            $this->warn('ROLLBACK penilaian legacy');
        }

        $q = DB::table('sktxn_rjhdrs')->select('rj_no')->whereNotNull('datadaftarpolirj_json');
        if ($this->option('rjno')) {
            $q->where('rj_no', $this->option('rjno'));
        } elseif ($rollback) {
            $q->whereRaw("INSTR(datadaftarpolirj_json, '\"migrasiPenilaian\"') > 0");
        } else {
            $q->whereRaw("INSTR(datadaftarpolirj_json, '\"penilaian\"') > 0 or INSTR(datadaftarpolirj_json, '\"eresep\":{') > 0 or INSTR(datadaftarpolirj_json, '\"diagnosis\":{') > 0");
        }
        $rjNos = $q->orderBy('rj_no')->pluck('rj_no')->all();
        $this->line('Kandidat: ' . count($rjNos) . ' kunjungan');

        $stat = ['diproses' => 0, 'diubah' => 0, 'rusak' => 0, 'penilaianLegacy' => 0, 'rjKonversi' => 0, 'nyeriKonversi' => 0,
            'eresepReindex' => 0, 'diagnosisReindex' => 0, 'berisiDibiarkan' => 0, 'rollback' => 0];
        $contoh = [];

        foreach (array_chunk($rjNos, 250) as $kelompok) {
            foreach ($kelompok as $rjNo) {
                $stat['diproses']++;
                // Closure biasa dengan use-by-reference: arrow fn menangkap $stat/$contoh BY VALUE sehingga hitungannya hilang.
                $mutasi = function (array $data, string $rjDate) use ($rollback, $rjNo, &$stat, &$contoh) {
                    return $rollback ? $this->rollbackPenilaian($data, $stat) : $this->migrasiJson($data, $rjDate, $stat, $contoh, (string) $rjNo);
                };
                try {
                    $baca = fn (bool $kunci) => ($kunci ? DB::table('sktxn_rjhdrs')->where('rj_no', $rjNo)->lockForUpdate() : DB::table('sktxn_rjhdrs')->where('rj_no', $rjNo))
                        ->select('datadaftarpolirj_json', DB::raw("to_char(rj_date,'DD/MM/YYYY HH24:MI:SS') rj_date_teks"))->first();
                    if ($this->tulis) {
                        DB::transaction(function () use ($rjNo, $mutasi, $baca, &$stat) {
                            $row = $baca(true);
                            $data = $this->decodeJson($row->datadaftarpolirj_json, (string) $rjNo);
                            if ($data === null) {
                                $stat['rusak']++;

                                return;
                            }
                            [$baru, $berubah] = $mutasi($data, (string) $row->rj_date_teks);
                            if ($berubah) {
                                DB::table('sktxn_rjhdrs')->where('rj_no', $rjNo)->update([
                                    'datadaftarpolirj_json' => json_encode($baru, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                                ]);
                                $stat['diubah']++;
                            }
                        });
                    } else {
                        $row = $baca(false);
                        $data = $this->decodeJson($row->datadaftarpolirj_json, (string) $rjNo);
                        if ($data === null) {
                            $stat['rusak']++;
                            continue;
                        }
                        [, $berubah] = $mutasi($data, (string) $row->rj_date_teks);
                        if ($berubah) {
                            $stat['diubah']++;
                        }
                    }
                } catch (\Throwable $e) {
                    $stat['rusak']++;
                    $this->error("rj_no $rjNo: " . substr($e->getMessage(), 0, 160));
                }
            }
            $this->output->write('.');
        }
        $this->newLine();

        $this->table(['Ukuran', 'Jumlah'], array_map(fn ($k, $v) => [$k, $v], array_keys($stat), $stat));
        foreach ($contoh as $c) {
            $this->line('  ' . $c);
        }
        if ($this->tulis && ! $this->option('tanpa-log')) {
            $this->tulisLogJson($stat, $rollback);
        }

        return true;
    }

    /** @return array{0: array, 1: bool} */
    private function migrasiJson(array $data, string $rjDate, array &$stat, array &$contoh, string $rjNo): array
    {
        $berubah = false;

        $penilaian = $data['penilaian'] ?? null;
        if (is_array($penilaian) && PenilaianLegacy::adalahLegacy($penilaian)) {
            $stat['penilaianLegacy']++;
            $tgl = trim((string) ($data['rjDate'] ?? '')) ?: (trim((string) ($data['userLogs'][0]['userLogDate'] ?? '')) ?: $rjDate);
            $petugas = trim((string) ($data['userLogs'][0]['userLog'] ?? '')) ?: 'Migrasi Data';
            $hasil = PenilaianLegacy::konversi($penilaian, ['tgl' => $tgl, 'petugas' => $petugas]);
            $data['penilaian'] = $hasil['penilaian'];
            $berubah = true;
            $lap = $hasil['laporan'];
            if (str_starts_with($lap['resikoJatuh'] ?? '', 'dikonversi')) {
                $stat['rjKonversi']++;
                $contoh[] = "rj_no $rjNo: resikoJatuh {$lap['resikoJatuh']}" . (isset($lap['resikoJatuhCatatan']) ? " [{$lap['resikoJatuhCatatan']}]" : '');
            }
            if (str_starts_with($lap['nyeri'] ?? '', 'dikonversi')) {
                $stat['nyeriKonversi']++;
                $contoh[] = "rj_no $rjNo: nyeri {$lap['nyeri']}";
            }
            foreach ($lap as $k => $v) {
                if (str_starts_with($v, 'BERISI')) {
                    $stat['berisiDibiarkan']++;
                    $contoh[] = "rj_no $rjNo: $k $v";
                }
            }
        }

        foreach (['eresep' => 'eresepReindex', 'diagnosis' => 'diagnosisReindex'] as $k => $ukuran) {
            if (isset($data[$k]) && is_array($data[$k]) && $data[$k] !== [] && ! array_is_list($data[$k])) {
                $data[$k] = array_values($data[$k]);
                $stat[$ukuran]++;
                $berubah = true;
            }
        }

        return [$data, $berubah];
    }

    /** @return array{0: array, 1: bool} */
    private function rollbackPenilaian(array $data, array &$stat): array
    {
        if (! isset($data['penilaian']['migrasiPenilaian'])) {
            return [$data, false];
        }
        $data['penilaian'] = PenilaianLegacy::rollback($data['penilaian']);
        $stat['rollback']++;

        return [$data, true];
    }

    private function decodeJson(mixed $raw, string $rjNo): ?array
    {
        $teks = OracleLob::read($raw, 'sktxn_rjhdrs', 'rj_no', $rjNo, 'datadaftarpolirj_json');
        if ($teks === null || trim((string) $teks) === '') {
            return null;
        }
        $data = json_decode((string) $teks, true);

        return is_array($data) ? $data : null;
    }

    private function tulisLogJson(array $stat, bool $rollback): void
    {
        $berkas = base_path('docs/migrasi-skema-data.md');
        if (! File::exists($berkas)) {
            return;
        }
        $isi = File::get($berkas);
        $awal = '<!-- LOG-MIGRASI-JSON:awal -->';
        $akhir = '<!-- LOG-MIGRASI-JSON:akhir -->';
        $i = strpos($isi, $awal);
        $j = strpos($isi, $akhir);
        if ($i === false || $j === false) {
            return;
        }
        $lama = trim(substr($isi, $i + strlen($awal), $j - $i - strlen($awal)));
        $baris = sprintf('| %s | %s | %s | %d | %d | %d | %d | %d | %d | %d | %d |', now()->format('Y-m-d H:i'), config('database.connections.' . config('database.default') . '.host'),
            $rollback ? 'ROLLBACK' : 'migrasi v' . PenilaianLegacy::VERSI, $stat['diproses'], $stat['diubah'], $stat['rjKonversi'], $stat['nyeriKonversi'],
            $stat['eresepReindex'], $stat['diagnosisReindex'], $stat['berisiDibiarkan'], $stat['rusak']);
        File::put($berkas, substr($isi, 0, $i + strlen($awal)) . "\n" . $lama . "\n" . $baris . "\n" . substr($isi, $j));
        $this->info('Log ditulis ke docs/migrasi-skema-data.md');
    }

    /* ═══════════════════════════ racikan ═══════════════════════════ */

    private function racikan(): bool
    {
        [$stat, $petaPerKunjungan] = DB::transaction(function () {
            if ($this->tulis) {
                DB::statement('LOCK TABLE sktxn_rjobatracikans IN EXCLUSIVE MODE');
            }

            // baris dengan rj_no TERKECIL mempertahankan nomornya; sisanya diberi nomor baru
            $barisList = DB::select('
                SELECT rj_no, rjobat_dtl FROM (
                    SELECT rj_no, rjobat_dtl,
                           ROW_NUMBER() OVER (PARTITION BY rjobat_dtl ORDER BY rj_no) AS urut
                    FROM sktxn_rjobatracikans
                ) WHERE urut > 1
                ORDER BY rj_no, rjobat_dtl');

            $nomor = (int) DB::table('sktxn_rjobatracikans')->max('rjobat_dtl');
            $peta = [];
            foreach ($barisList as $b) {
                $peta[(int) $b->rj_no][(int) $b->rjobat_dtl] = ++$nomor;
            }

            $stat = ['baris' => count($barisList), 'kunjungan' => count($peta),
                'jsonDiubah' => 0, 'jsonEntriDiganti' => 0, 'jsonTanpaEntri' => 0, 'jsonRusak' => 0];

            foreach ($peta as $rjNo => $petaKunjungan) {
                if ($this->tulis) {
                    foreach ($petaKunjungan as $lama => $baru) {
                        DB::table('sktxn_rjobatracikans')->where('rj_no', $rjNo)->where('rjobat_dtl', $lama)
                            ->update(['rjobat_dtl' => $baru]);
                    }
                }

                $q = DB::table('sktxn_rjhdrs')->where('rj_no', $rjNo);
                $row = ($this->tulis ? $q->lockForUpdate() : $q)->select('datadaftarpolirj_json')->first();
                $data = $row ? $this->decodeJson($row->datadaftarpolirj_json, (string) $rjNo) : null;
                if ($data === null) {
                    $stat['jsonRusak']++;
                    continue;
                }

                $diganti = 0;
                foreach (($data['eresepRacikan'] ?? []) as $i => $entri) {
                    $lama = $entri['rjObatDtl'] ?? null;
                    if (is_numeric($lama) && isset($petaKunjungan[(int) $lama])) {
                        $data['eresepRacikan'][$i]['rjObatDtl'] = $petaKunjungan[(int) $lama];
                        $diganti++;
                    }
                }
                if ($diganti === 0) {
                    $stat['jsonTanpaEntri']++;
                    continue;
                }
                $stat['jsonDiubah']++;
                $stat['jsonEntriDiganti'] += $diganti;
                if ($this->tulis) {
                    DB::table('sktxn_rjhdrs')->where('rj_no', $rjNo)->update([
                        'datadaftarpolirj_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                    ]);
                }
            }

            return [$stat, $peta];
        });

        $this->table(
            ['baris diberi nomor baru', 'kunjungan', 'JSON diubah', 'entri JSON diganti', 'JSON tanpa entri cocok', 'JSON rusak/kosong'],
            [[$stat['baris'], $stat['kunjungan'], $stat['jsonDiubah'], $stat['jsonEntriDiganti'], $stat['jsonTanpaEntri'], $stat['jsonRusak']]]
        );

        if ($this->tulis && $stat['baris'] > 0) {
            $dir = storage_path('app/migrasi');
            File::ensureDirectoryExists($dir);
            $berkas = $dir . '/racikan-dtl-' . now(config('app.timezone'))->format('Ymd-His') . '.csv';
            $isi = "rj_no,rjobat_dtl_lama,rjobat_dtl_baru\n";
            foreach ($petaPerKunjungan as $rjNo => $petaKunjungan) {
                foreach ($petaKunjungan as $lama => $baru) {
                    $isi .= "{$rjNo},{$lama},{$baru}\n";
                }
            }
            File::put($berkas, $isi);
            $this->info("Peta nomor disimpan: {$berkas}");
        }

        $sisa = (int) DB::selectOne('SELECT COUNT(*) c FROM (SELECT rjobat_dtl FROM sktxn_rjobatracikans GROUP BY rjobat_dtl HAVING COUNT(*) > 1)')->c;
        $this->line("Nomor racikan yang masih kembar: {$sisa}");
        if ($this->tulis && $stat['baris'] > 0) {
            $this->comment('Jalankan ULANG upgrade_siklik_php82.sql supaya PK racikan pindah ke RJOBAT_DTL (bagian 6).');
        }

        return true;
    }

    /* ═══════════════════════════ ttd ═══════════════════════════ */

    private function ttd(): bool
    {
        $disk = Storage::disk('public');
        $baris = DB::table('users')->whereNotNull('myuser_ttd_image')
            ->select('id', 'myuser_code', 'myuser_ttd_image')->orderBy('id')->get();

        $stat = ['sudahBaku' => 0, 'dipindah' => 0, 'hilang' => 0];
        foreach ($baris as $u) {
            $lama = TtdUser::pathDiskPublic($u->myuser_ttd_image);
            if ($lama === null) {
                continue;
            }
            if (str_starts_with($lama, TtdUser::FOLDER . '/')) {
                $stat['sudahBaku']++;
                continue;
            }

            $baru = TtdUser::FOLDER . '/' . basename($lama);
            $adaLama = $disk->exists($lama);
            $adaBaru = $disk->exists($baru);
            if (! $adaLama && ! $adaBaru) {
                $stat['hilang']++;
                $this->warn("  {$u->myuser_code}: berkas {$lama} tidak ada di disk — kolom dibiarkan");
                continue;
            }

            $this->line("  {$u->myuser_code}: {$lama} → {$baru}");
            $stat['dipindah']++;
            if ($this->tulis) {
                if ($adaLama && ! $adaBaru) {
                    $disk->move($lama, $baru);
                }
                DB::table('users')->where('id', $u->id)->update(['myuser_ttd_image' => $baru]);
            }
        }

        $this->table(['sudah di ' . TtdUser::FOLDER . '/', $this->tulis ? 'dipindah' : 'akan dipindah', 'berkas hilang'],
            [[$stat['sudahBaku'], $stat['dipindah'], $stat['hilang']]]);

        return true;
    }
}
