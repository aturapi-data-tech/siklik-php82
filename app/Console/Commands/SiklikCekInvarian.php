<?php

namespace App\Console\Commands;

use App\Support\AksesHalaman;
use App\Support\AksiRole;
use App\Support\Keuangan\Jurnal;
use App\Support\ProgramAkses;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\Finder;
use Throwable;

/**
 * INVARIAN SIKLIK — aturan yang selama ini hanya tersirat di kode, diperiksa satu per satu. Tiap aturan
 * yang dilanggar dicetak bersama CONTOH PELANGGARANNYA (counterexample), bukan sekadar "gagal".
 *
 *   php artisan siklik:cek-invarian              # semua (statis + DB dev)
 *   php artisan siklik:cek-invarian --statis     # hanya kode (tanpa DB transaksi)
 *   php artisan siklik:cek-invarian --hanya=J1,R2
 *   php artisan siklik:cek-invarian --lengkap    # + J2 (stabilitas Jurnal per akun, ±2.000 query)
 *
 * Kode keluar 1 bila ada invarian yang dilanggar — bisa dipakai sebelum merge/deploy.
 * Semua pemeriksaan DB hanya SELECT. Daftar & alasannya: docs/invarian.md.
 */
class SiklikCekInvarian extends Command
{
    protected $signature = 'siklik:cek-invarian
        {--statis : Hanya invarian kode (A*, K*), tanpa query data transaksi}
        {--hanya= : Kode invarian dipisah koma, mis. J1,R2}
        {--lengkap : Ikutkan pemeriksaan berat (J2)}
        {--tahun= : Tahun data untuk J*/R* (bawaan: tahun ini)}
        {--contoh=5 : Jumlah contoh pelanggaran yang dicetak per invarian}';

    protected $description = 'Periksa invarian tersirat siklik (hak akses, kode, jurnal, data RJ, stok) dan cetak contoh pelanggarannya';

    private int $tahun;

    private int $maksContoh;

    /** @var array<int, array{kode: string, judul: string, status: string, jumlah: int, contoh: array<int, string>}> */
    private array $hasil = [];

    public function handle(): int
    {
        $this->tahun = (int) ($this->option('tahun') ?: now()->year);
        $this->maksContoh = max(1, (int) $this->option('contoh'));
        $hanya = $this->option('hanya') ? array_map('trim', explode(',', strtoupper($this->option('hanya')))) : null;

        $daftar = [
            'A1' => ['Setiap nama hak di kode dikenal Gate (salah ketik = tombol mati untuk semua role)', 'cekAbilityDikenal', false],
            'A2' => ['Katalog pintu modal hanya merujuk hak & pintu yang ada', 'cekPintu', false],
            'A3' => ['Setiap route menu terdaftar di router', 'cekRouteMenu', false],
            'A4' => ['Method publik komponen yang menulis DB dijaga hak akses', 'cekPenulisDijaga', false],
            'A5' => ['Method ber-#[Authorize] tidak dipanggil dari dalam ($this->x() melewati atribut)', 'cekAtributTakDipanggilDalam', false],
            'K1' => ['Setiap tabel literal DB::table() ada di skema Oracle', 'cekTabelAda', false],
            'K2' => ['Setiap kunci Pengaturan Integrasi ada di config/ (salah ketik = pengaturan tak berpengaruh)', 'cekKatalogIntegrasi', false],
            'J1' => ['Jurnal berpasangan: Σ debit = Σ kredit per bulan (semua akun)', 'cekJurnalSeimbang', true],
            'J2' => ['Jurnal stabil: arus banyak-akun = arus akun satu per satu (wrong result 10g)', 'cekJurnalStabil', true],
            'R1' => ['JSON EMR RJ menunjuk kunjungannya sendiri (rjNo/regNo = kolom)', 'cekJsonRj', true],
            'R2' => ['Tidak ada baris detail RJ yatim (rj_no tanpa header)', 'cekDetailYatim', true],
            'R3' => ['Diskon kasir RJ tak negatif & tak melebihi tagihan', 'cekTotalRj', true],
            'S1' => ['Saldo stok gudang akhir tahun tidak negatif', 'cekStokNegatif', true],
            'S2' => ['Tidak ada kunjungan RJ menggantung (Antrian lewat hari, obat ada, stok belum berkurang)', 'cekRjMenggantung', true],
            'U1' => ['Setiap user aktif punya role yang dikenal menu', 'cekUserRole', true],
        ];

        foreach ($daftar as $kode => [$judul, $metode, $pakaiData]) {
            if ($hanya !== null && !in_array($kode, $hanya, true)) {
                continue;
            }
            if ($pakaiData && $this->option('statis')) {
                continue;
            }
            if ($kode === 'J2' && !$this->option('lengkap') && $hanya === null) {
                continue;
            }
            $mulai = microtime(true);
            try {
                $contoh = $this->{$metode}();
                $status = $contoh === [] ? 'LULUS' : 'LANGGAR';
            } catch (Throwable $e) {
                $contoh = [get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 300)];
                $status = 'ERROR';
            }
            $this->laporkan($kode, $judul, $status, $contoh, microtime(true) - $mulai);
        }

        $gagal = collect($this->hasil)->where('status', '!=', 'LULUS')->count();
        $this->newLine();
        $this->line(sprintf('%d invarian diperiksa, %d lulus, %d dilanggar/error.', count($this->hasil), count($this->hasil) - $gagal, $gagal));

        return $gagal === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function laporkan(string $kode, string $judul, string $status, array $contoh, float $detik): void
    {
        $this->hasil[] = ['kode' => $kode, 'judul' => $judul, 'status' => $status, 'jumlah' => count($contoh), 'contoh' => $contoh];
        $warna = ['LULUS' => 'info', 'LANGGAR' => 'error', 'ERROR' => 'comment'][$status];
        $this->line(sprintf('<%s>[%s] %-7s</%s> %s <fg=gray>(%.1f dtk)</>', $warna, $kode, $status, $warna, $judul, $detik));
        foreach (array_slice($contoh, 0, $this->maksContoh) as $baris) {
            $this->line('         • ' . $baris);
        }
        if (count($contoh) > $this->maksContoh) {
            $this->line('         … ' . (count($contoh) - $this->maksContoh) . ' contoh lain (--contoh=N)');
        }
    }

    // ───────────────────────────── A: hak akses ─────────────────────────────

    /** Nama hak literal di kode: Gate::authorize/allows/denies/check, ->can/cannot, @can/@cannot, can(). */
    private function abilityLiteral(): array
    {
        $hasil = [];
        foreach ($this->berkasKode() as $berkas) {
            if ($berkas === __FILE__) {
                continue;   // pola pencarian di berkas ini sendiri
            }
            $isi = file_get_contents($berkas);
            if (preg_match_all("/(?:#\\[Authorize|Gate::(?:authorize|allows|denies|check|inspect)|->can(?:not)?|@can(?:not)?|\\bcan)\\(\\s*'([^'\$]+)'/", $isi, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as [$nama, $posisi]) {
                    if (preg_match('/[{}|<>]/', $nama)) {
                        continue;   // contoh di docblock, mis. '{rj|ugd|ri}.dokumen.hapus'
                    }
                    $hasil[] = [$nama, $this->relatif($berkas) . ':' . (substr_count(substr($isi, 0, $posisi), "\n") + 1)];
                }
            }
        }

        return $hasil;
    }

    private function abilityDikenal(string $nama): bool
    {
        if (str_starts_with($nama, 'pintu.')) {
            return isset(AksesHalaman::pintu()[substr($nama, 6)]);
        }

        return Gate::has($nama) || isset(AksiRole::khusus()[$nama]) || AksesHalaman::aturAbility(null, $nama) !== null;
    }

    private function cekAbilityDikenal(): array
    {
        $langgar = [];
        foreach ($this->abilityLiteral() as [$nama, $lokasi]) {
            if (!$this->abilityDikenal($nama)) {
                $langgar[] = "'{$nama}' di {$lokasi} — tak dikenal Gate, selalu ditolak";
            }
        }

        return $langgar;
    }

    private function cekPintu(): array
    {
        $langgar = [];
        foreach (AksesHalaman::pintu() as $event => $pembukaList) {
            if ($pembukaList === []) {
                $langgar[] = "pintu '{$event}' tanpa pembuka — modal tak pernah bisa dibuka";
            }
            foreach ($pembukaList as $pembuka) {
                if (str_starts_with($pembuka, 'pintu:')) {
                    if (!isset(AksesHalaman::pintu()[substr($pembuka, 6)])) {
                        $langgar[] = "pintu '{$event}' merujuk '{$pembuka}' yang tidak ada";
                    }
                } elseif (!$this->abilityDikenal($pembuka)) {
                    $langgar[] = "pintu '{$event}' merujuk hak '{$pembuka}' yang tak dikenal Gate";
                }
            }
        }

        return $langgar;
    }

    private function cekRouteMenu(): array
    {
        $langgar = [];
        foreach (ProgramAkses::menu() as $entri) {
            $route = $entri['route'] ?? null;
            if ($route && !Route::has($route)) {
                $langgar[] = "menu '" . ($entri['label'] ?? $route) . "' → route '{$route}' tidak ada";
            }
        }

        return $langgar;
    }

    /**
     * Method publik komponen Livewire (resources/views/pages) yang memanggil insert/update/delete/save harus
     * memuat penjaga (#[Authorize] di atasnya, atau Gate::authorize, abort_unless/abort_if, ->can di badannya), atau
     * memanggil method lain yang dijaga DI BADANNYA (atribut tak berlaku untuk panggilan dari dalam). Heuristik — hanya badan method yang dibaca, bukan aliran panggilan
     * lintas berkas; method yang sengaja tanpa penjaga diberi komentar `// invarian:bebas-penjaga <alasan>`.
     */
    private function cekPenulisDijaga(): array
    {
        $langgar = [];
        $finder = (new Finder())->files()->in(resource_path('views/pages'))->name('*.blade.php');
        foreach ($finder as $berkas) {
            $isi = $berkas->getContents();
            $akhirPhp = strpos($isi, '?>');
            if (!str_starts_with(ltrim($isi), '<?php') || $akhirPhp === false) {
                continue;
            }
            $kelas = substr($isi, 0, $akhirPhp);
            $methods = $this->badanMethod($kelas);
            $dijaga = [];
            $dijagaDalam = [];   // penjaga di BADAN method — satu-satunya yang berlaku saat dipanggil $this->x() dari dalam
            foreach ($methods as $nama => $info) {
                $dijaga[$nama] = $info['atribut'] || (bool) preg_match('/Gate::authorize|abort_unless|abort_if|->can\(|->authorize\(|invarian:bebas-penjaga/', $info['badan']);
                $dijagaDalam[$nama] = (bool) preg_match('/Gate::authorize|abort_unless|abort_if|->can\(|->authorize\(|invarian:bebas-penjaga/', $info['badan']);
            }
            foreach ($methods as $nama => $info) {
                if (!$info['publik'] || $dijaga[$nama] || in_array($nama, ['mount', 'render', 'boot', 'hydrate', 'dehydrate'], true)) {
                    continue;
                }
                if (!preg_match('/->(insert|update|delete|insertGetId|updateOrInsert|upsert|save)\(|DB::(statement|unprepared|insert|update|delete)\(/', $info['badan'])) {
                    continue;
                }
                // Dijaga tak langsung: memanggil method lain di kelas yang sama yang dijaga.
                $dipanggil = preg_match_all('/\$this->(\w+)\(/', $info['badan'], $m) ? $m[1] : [];
                // #[Authorize] TIDAK berlaku untuk panggilan $this->x() dari dalam — hanya penjaga di badan yang dihitung.
                if (array_filter($dipanggil, fn ($lain) => $dijagaDalam[$lain] ?? false) !== []) {
                    continue;
                }
                $langgar[] = $this->relatif($berkas->getPathname()) . ':' . $info['baris'] . " {$nama}() menulis DB tanpa penjaga";
            }
        }

        return $langgar;
    }

    /**
     * #[Authorize] hanya diperiksa Livewire saat method dipanggil dari browser/event. Panggilan $this->x() dari method
     * lain melewatinya diam-diam — method seperti itu wajib memakai Gate::authorize() di badannya.
     */
    private function cekAtributTakDipanggilDalam(): array
    {
        $langgar = [];
        foreach ((new Finder())->files()->in(resource_path('views'))->name('*.blade.php') as $berkas) {
            $isi = $berkas->getContents();
            if (!str_contains($isi, '#[Authorize(')) {
                continue;
            }
            foreach ($this->badanMethod($isi) as $nama => $info) {
                if ($info['atribut'] && preg_match('/\$this->' . $nama . '\s*\(/', $isi)) {
                    $langgar[] = $this->relatif($berkas->getPathname()) . ':' . $info['baris'] . " {$nama}() ber-#[Authorize] tapi dipanggil \$this->{$nama}() — pakai Gate::authorize() di badan";
                }
            }
        }

        return $langgar;
    }

    /** @return array<string, array{publik: bool, atribut: bool, badan: string, baris: int}> */
    private function badanMethod(string $kode): array
    {
        $hasil = [];
        if (!preg_match_all('/(public|protected|private)\s+(?:static\s+)?function\s+(\w+)\s*\([^)]*\)[^{;]*\{/', $kode, $m, PREG_OFFSET_CAPTURE)) {
            return $hasil;
        }
        foreach ($m[0] as $i => [$kepala, $posisi]) {
            $mulai = $posisi + strlen($kepala);
            $kedalaman = 1;
            $panjang = strlen($kode);
            for ($j = $mulai; $j < $panjang && $kedalaman > 0; $j++) {
                if ($kode[$j] === '{') {
                    $kedalaman++;
                } elseif ($kode[$j] === '}') {
                    $kedalaman--;
                }
            }
            // Atribut di atas method (#[Authorize(...)], Livewire >= 4.4) ikut dihitung sebagai bagian badan.
            $sebelum = substr($kode, 0, $posisi);
            $batas = max(strrpos($sebelum, '}') ?: 0, strrpos($sebelum, ';') ?: 0);
            $atribut = substr($sebelum, $batas);
            $hasil[$m[2][$i][0]] = [
                'publik' => $m[1][$i][0] === 'public',
                'atribut' => str_contains($atribut, '#[Authorize('),
                'badan' => substr($kode, $mulai, $j - $mulai),
                'baris' => substr_count(substr($kode, 0, $posisi), "\n") + 1,
            ];
        }

        return $hasil;
    }

    // ───────────────────────────── K: kode ↔ skema ─────────────────────────────

    private function cekTabelAda(): array
    {
        $objek = collect(DB::select("select object_name from user_objects where object_type in ('TABLE','VIEW','SYNONYM')"))
            ->map(fn ($r) => strtoupper($r->object_name))->flip();
        $langgar = [];
        foreach ($this->berkasKode() as $berkas) {
            if (str_ends_with($berkas, 'Console/Commands/MakeLov.php')) {
                continue;   // generator: 'nama_tabel' adalah isian template
            }
            $isi = file_get_contents($berkas);
            if (!preg_match_all("/DB::(?:connection\\(\\)->)?table\\(\\s*'([A-Za-z_][A-Za-z0-9_\$#]*)(?:\\s+as\\s+\\w+)?'/i", $isi, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($m[1] as [$tabel, $posisi]) {
                if (!isset($objek[strtoupper($tabel)])) {
                    $langgar[] = "'{$tabel}' di " . $this->relatif($berkas) . ':' . (substr_count(substr($isi, 0, $posisi), "\n") + 1) . ' — ORA-00942 saat dijalankan';
                }
            }
        }

        return array_values(array_unique($langgar));
    }

    /** Kunci katalog harus ada di file config/ ASLI (dibaca langsung, bukan config() yang mungkin sudah ditimpa DB). */
    private function cekKatalogIntegrasi(): array
    {
        $langgar = [];
        $berkas = [];
        foreach (array_keys(\App\Support\Integrasi\KatalogIntegrasi::kolom()) as $kunci) {
            [$file, $sisa] = explode('.', $kunci, 2);
            $berkas[$file] ??= is_file(config_path("{$file}.php")) ? require config_path("{$file}.php") : null;
            if (!is_array($berkas[$file]) || !\Illuminate\Support\Arr::has($berkas[$file], $sisa)) {
                $langgar[] = "'{$kunci}' tidak ada di config/{$file}.php — nilai dari layar tak dibaca kode mana pun";
            }
        }

        return $langgar;
    }

    // ───────────────────────────── J: jurnal ─────────────────────────────

    /** @return array<int, string> semua akun detail */
    private function semuaAkun(): array
    {
        return DB::table('skacc_accountses')->orderBy('acc_id')->pluck('acc_id')->map(fn ($a) => (string) $a)->all();
    }

    private function bulanTahun(): array
    {
        $akhir = $this->tahun === now()->year ? now()->month : 12;
        $bulan = [];
        for ($b = 1; $b <= $akhir; $b++) {
            $awal = sprintf('%04d-%02d-01', $this->tahun, $b);
            $bulan[] = [$awal, date('Y-m-t', strtotime($awal))];
        }

        return $bulan;
    }

    /**
     * Cabang JurnalCabang berpasangan cermin, jadi Σ debit semua akun = Σ kredit semua akun. Selisih = ada
     * cabang yang cerminnya memfilter berbeda (lihat catatan asimetri di JurnalCabang) atau akun lawan kosong.
     */
    private function cekJurnalSeimbang(): array
    {
        $akun = $this->semuaAkun();
        $langgar = [];
        foreach ($this->bulanTahun() as [$dari, $sampai]) {
            $arus = Jurnal::arusPerAkun($akun, $dari, $sampai, false);
            $debit = array_sum(array_column(array_filter($arus), 'debit'));
            $kredit = array_sum(array_column(array_filter($arus), 'kredit'));
            if (abs($debit - $kredit) >= 0.5) {
                $langgar[] = sprintf('%s: Σ debit %s ≠ Σ kredit %s (selisih %s)%s', substr($dari, 0, 7),
                    $this->rp($debit), $this->rp($kredit), $this->rp($debit - $kredit), $this->biangSelisih($dari, $sampai));
            }
        }

        return $langgar;
    }

    /** Cabang mana yang membuat selisih: bandingkan tiap pasangan cermin (indeks 2i, 2i+1). */
    private function biangSelisih(string $dari, string $sampai): string
    {
        $cabang = \App\Support\Keuangan\JurnalCabang::semua();
        $biang = [];
        for ($i = 0; $i + 1 < count($cabang); $i += 2) {
            $a = Jurnal::barisCabang($cabang[$i], $dari, $sampai);
            $b = Jurnal::barisCabang($cabang[$i + 1], $dari, $sampai);
            $sa = [array_sum(array_column($a, 'txn_d')), array_sum(array_column($a, 'txn_k'))];
            $sb = [array_sum(array_column($b, 'txn_d')), array_sum(array_column($b, 'txn_k'))];
            if (abs($sa[0] - $sb[1]) >= 0.5 || abs($sa[1] - $sb[0]) >= 0.5) {
                $biang[] = trim(explode("'", $cabang[$i]['label'] . "'")[1] ?? $cabang[$i]['label']) . " (#{$i}/" . ($i + 1) . ')';
            }
        }

        return $biang === [] ? '' : ' — pasangan cermin tak sama: ' . implode(', ', array_slice($biang, 0, 4));
    }

    private function cekJurnalStabil(): array
    {
        $akun = $this->semuaAkun();
        $langgar = [];
        // Bulan terakhir tahun itu yang ADA transaksinya (bulan kosong lulus dengan sendirinya).
        $banyak = [];
        foreach (array_reverse($this->bulanTahun()) as [$dari, $sampai]) {
            $banyak = Jurnal::arusPerAkun($akun, $dari, $sampai, false);
            if (array_filter($banyak, fn ($a) => $a && ($a['debit'] != 0 || $a['kredit'] != 0)) !== []) {
                break;
            }
        }
        $this->line("         (bulan diperiksa: " . substr($dari, 0, 7) . ', ' . count($akun) . ' akun)');
        foreach ($akun as $acc) {
            $satu = Jurnal::arusPerAkun([$acc], $dari, $sampai, false)[$acc];
            $b = $banyak[$acc] ?? ['debit' => 0.0, 'kredit' => 0.0];
            if (abs($satu['debit'] - $b['debit']) >= 0.5 || abs($satu['kredit'] - $b['kredit']) >= 0.5) {
                $langgar[] = sprintf('%s akun %s: sendiri D/K %s/%s, bersama %s/%s', substr($dari, 0, 7), $acc,
                    $this->rp($satu['debit']), $this->rp($satu['kredit']), $this->rp($b['debit']), $this->rp($b['kredit']));
            }
        }

        return $langgar;
    }

    // ───────────────────────────── R: rawat jalan ─────────────────────────────

    private function cekJsonRj(): array
    {
        $langgar = [];
        $baris = DB::table('sktxn_rjhdrs')
            ->whereRaw("rj_date >= to_date(?,'YYYY-MM-DD')", [sprintf('%04d-01-01', $this->tahun)])
            ->whereNotNull('datadaftarpolirj_json')
            ->orderByDesc('rj_no')->limit(2000)
            ->get(['rj_no', 'reg_no', 'datadaftarpolirj_json']);
        foreach ($baris as $r) {
            $json = json_decode((string) $r->datadaftarpolirj_json, true);
            if (!is_array($json)) {
                $langgar[] = "rj_no {$r->rj_no}: JSON EMR tidak bisa dibaca (" . json_last_error_msg() . ')';
                continue;
            }
            $rjNo = (string) ($json['rjNo'] ?? '');
            $regNo = (string) ($json['regNo'] ?? '');
            if ($rjNo !== '' && $rjNo !== (string) $r->rj_no) {
                $langgar[] = "rj_no {$r->rj_no}: JSON rjNo = {$rjNo} (milik kunjungan lain)";
            }
            if ($regNo !== '' && $regNo !== (string) $r->reg_no) {
                $langgar[] = "rj_no {$r->rj_no}: JSON regNo = {$regNo}, kolom reg_no = {$r->reg_no}";
            }
        }

        return $langgar;
    }

    private function cekDetailYatim(): array
    {
        $langgar = [];
        foreach (['sktxn_rjobats', 'sktxn_rjobatracikans', 'sktxn_rjothers', 'sktxn_rjaccdocs', 'sktxn_rjactemps',
            'sktxn_rjactparams', 'sktxn_rjlabs', 'sktxn_rjrads', 'sktxn_rjdtls'] as $tabel) {
            $yatim = DB::table($tabel . ' as d')
                ->leftJoin('sktxn_rjhdrs as h', 'h.rj_no', '=', 'd.rj_no')
                ->whereNull('h.rj_no')->whereNotNull('d.rj_no')
                ->selectRaw('count(*) jml, min(d.rj_no) contoh')->first();
            if ((int) $yatim->jml > 0) {
                $langgar[] = "{$tabel}: {$yatim->jml} baris tanpa header (mis. rj_no {$yatim->contoh})";
            }
        }

        return $langgar;
    }

    /**
     * Diskon kasir tak boleh melebihi tagihan. Kolom rj_total TIDAK pernah diisi (0 di semua kunjungan), jadi tagihan
     * dihitung dari rinciannya — komponen yang sama dengan cabang pendapatan RJ di JurnalCabang.
     */
    private function cekTotalRj(): array
    {
        $tagihan = "nvl(h.rj_admin,0) + nvl(h.rs_admin,0) + nvl(h.poli_price,0)
            + nvl((select sum(qty*price) from sktxn_rjobats x where x.rj_no = h.rj_no),0)
            + nvl((select sum(accdoc_price) from sktxn_rjaccdocs x where x.rj_no = h.rj_no),0)
            + nvl((select sum(acte_price) from sktxn_rjactemps x where x.rj_no = h.rj_no),0)
            + nvl((select sum(pact_price) from sktxn_rjactparams x where x.rj_no = h.rj_no),0)
            + nvl((select sum(lab_price) from sktxn_rjlabs x where x.rj_no = h.rj_no),0)
            + nvl((select sum(rad_price) from sktxn_rjrads x where x.rj_no = h.rj_no),0)
            + nvl((select sum(other_price) from sktxn_rjothers x where x.rj_no = h.rj_no),0)";

        return collect(DB::select(
            "select * from (select h.rj_no, h.txn_status, nvl(h.rj_diskon,0) diskon, {$tagihan} tagihan
               from sktxn_rjhdrs h
              where h.rj_date >= to_date(?,'YYYY-MM-DD') and h.rj_date < to_date(?,'YYYY-MM-DD'))
             where diskon < 0 or diskon > tagihan
             order by rj_no",
            [sprintf('%04d-01-01', $this->tahun), sprintf('%04d-01-01', $this->tahun + 1)]
        ))->map(fn ($r) => "rj_no {$r->rj_no} (status {$r->txn_status}): diskon {$this->rp((float) $r->diskon)} > tagihan {$this->rp((float) $r->tagihan)}")->all();
    }

    // ───────────────────────────── S, U ─────────────────────────────

    /** Rumus sama dengan Hpp::nilaiStokAkhir & Kartu Stock: saldo awal + MutasiStok (tabel langsung), per produk. */
    private function cekStokNegatif(): array
    {
        $mutasi = \App\Support\Keuangan\MutasiStok::bersihPerProduk(\App\Support\Keuangan\MutasiStok::JENIS_MEDIS,
            sprintf('%04d-01-01', $this->tahun), sprintf('%04d-01-01', $this->tahun + 1));

        return collect(DB::select(
            "select t.product_id, p.product_name, t.sa
               from (select product_id, sum(sa_stockwh) sa from sktxn_saldoawalstocks where sa_year = ? group by product_id) t
               left join skmst_products p on p.product_id = t.product_id",
            [(string) $this->tahun]
        ))->map(fn ($r) => ['id' => (string) $r->product_id, 'nama' => $r->product_name, 'akhir' => (float) $r->sa + ($mutasi[(string) $r->product_id] ?? 0)])
            ->filter(fn ($r) => $r['akhir'] < 0)->sortBy('akhir')
            ->map(fn ($r) => "{$r['id']} {$r['nama']}: saldo akhir {$r['akhir']}")->values()->all();
    }

    /**
     * Stok obat RJ baru berkurang saat kasir memposting (rj_status 'L', MutasiStok). Kunjungan yang tertinggal
     * di Antrian ('A') sesudah harinya lewat padahal sudah ada obat = stok di siklik lebih besar dari rak bila
     * obatnya sudah diserahkan. Selesaikan di kasir, atau batalkan kunjungan bila obat tak jadi diberikan.
     */
    private function cekRjMenggantung(): array
    {
        return collect(DB::select(
            "select h.rj_no, to_char(h.rj_date,'dd/mm/yyyy') tgl, h.reg_no,
                    (select count(*) from sktxn_rjobats o where o.rj_no = h.rj_no) item,
                    (select sum(nvl(qty,0)) from sktxn_rjobats o where o.rj_no = h.rj_no) qty
               from sktxn_rjhdrs h
              where h.rj_status = 'A' and h.rj_date < trunc(sysdate)
                and h.rj_date >= to_date(?,'YYYY-MM-DD') and h.rj_date < to_date(?,'YYYY-MM-DD')
                and exists (select 1 from sktxn_rjobats o where o.rj_no = h.rj_no)
              order by h.rj_date",
            [sprintf('%04d-01-01', $this->tahun), sprintf('%04d-01-01', $this->tahun + 1)]
        ))->map(fn ($r) => "RJ {$r->rj_no} tgl {$r->tgl} (RM {$r->reg_no}): {$r->item} obat, qty {$r->qty} — masih Antrian, stok belum berkurang")->all();
    }

    private function cekUserRole(): array
    {
        $roleMenu = collect(AksesHalaman::rolesMenu())->flatten()->unique()->flip();
        $langgar = [];
        foreach (\App\Models\User::with('roles')->get() as $user) {
            $roles = $user->roles->pluck('name')->map(fn ($r) => trim(strtolower($r)));
            if ($roles->isEmpty()) {
                $langgar[] = "user #{$user->id} {$user->name}: tanpa role — tak bisa membuka halaman apa pun";
            } elseif ($roles->every(fn ($r) => !isset($roleMenu[$r]) && $r !== 'admin' && !str_starts_with($r, 'api '))) {   // 'Api …' = akun mesin (API SIKEU), memang tanpa menu
                $langgar[] = "user #{$user->id} {$user->name}: role " . $roles->implode(', ') . ' tak muncul di menu mana pun';
            }
        }

        return $langgar;
    }

    // ───────────────────────────── bantu ─────────────────────────────

    /** @return array<int, string> */
    private function berkasKode(): array
    {
        static $berkas = null;
        if ($berkas === null) {
            $berkas = [];
            foreach ((new Finder())->files()->in([app_path(), resource_path('views')])->name('*.php') as $f) {
                $berkas[] = $f->getPathname();
            }
        }

        return $berkas;
    }

    private function relatif(string $path): string
    {
        return ltrim(str_replace(base_path(), '', $path), '/');
    }

    private function rp(float $nilai): string
    {
        return number_format($nilai, 0, ',', '.');
    }
}
