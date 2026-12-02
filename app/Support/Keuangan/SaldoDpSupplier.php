<?php

namespace App\Support\Keuangan;

use Illuminate\Support\Facades\DB;

/**
 * Saldo DP (uang muka) supplier — SATU sumber rumus untuk Topup, Pembayaran Hutang, rekap, dan Kartu DP.
 * Port sirus-php82 App\Support\Keuangan\SaldoDpSupplier (7cc702ede, 934924154) ke skema siklik
 * (DDL database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 4h)).
 *
 *   saldo = saldo awal DP tahun terakhir yang ada (SKTXN_SALDOAWALHUTANGS.SAH_VALUE_TOP, ≤ tahun ini)
 *         + setor    sejak 1 Jan tahun itu (SKTXN_CASHOUTHDRTOPUPS[NONS].CASHOUT_VALUE)
 *         − terpakai sejak 1 Jan tahun itu (SKTXN_CASHOUTHDRS[NONS].CASHOUT_VALUE_TOPUP)
 *         + Σ SEMUA opname                 (SKTXN_SODPSUPPS / SKTXN_SODPSUPPNONS: SO_D − SO_K)
 *
 * Sama dengan sirus: saldo awal DP ditulis Tutup Buku Hutang (App\Support\Keuangan\TutupBukuSupplier) supaya
 * hitungan tidak menjumlah semua tahun. Tutup buku tidak memuat opname → opname dijumlah semua tahun.
 * Tanpa baris saldo awal → semua transaksi. Non-medis belum punya tabel saldo awal hutang → selalu semua
 * transaksi. Kas sumber setoran = cara bayar (CB_ID).
 * Opname TIDAK dijurnal (Saldo Kas / Neraca tak membaca tabel opname) → saldo DP supplier bisa berbeda
 * dari akun 1153 Uang Muka Pembelian sebesar total opname, disengaja.
 */
final class SaldoDpSupplier
{
    public const JENIS_PBF = 'pbf';
    public const JENIS_NON_MEDIS = 'non-medis';

    private const TABEL = [
        self::JENIS_PBF => [
            'saldoAwal' => 'sktxn_saldoawalhutangs',
            'setor'  => 'sktxn_cashouthdrtopups',
            'pakai'  => 'sktxn_cashouthdrs',
            'dtl'    => 'sktxn_cashoutdtls',
            'opname' => 'sktxn_sodpsupps',
            'seq'    => 'sodpsupp_seq',
            'seqKas' => 'cashout_seq',
        ],
        self::JENIS_NON_MEDIS => [
            'saldoAwal' => null,
            'setor'  => 'sktxn_cashouthdrtopupnons',
            'pakai'  => 'sktxn_cashouthdrnons',
            'dtl'    => 'sktxn_cashoutdtlnons',
            'opname' => 'sktxn_sodpsuppnons',
            'seq'    => 'sodpsuppnon_seq',
            'seqKas' => 'cashoutnon_seq',
        ],
    ];

    public static function tabel(string $jenis, string $peran): string
    {
        $peta = self::TABEL[$jenis] ?? null;
        if ($peta === null || !isset($peta[$peran])) {
            throw new \InvalidArgumentException("Jenis/peran tabel DP tidak dikenal: {$jenis}/{$peran}");
        }

        return $peta[$peran];
    }

    /**
     * Rincian saldo DP satu supplier: saldo awal tahun terakhir ≤ $tahun + transaksi sejak tahun itu.
     *
     * @return array{tahunAwal: ?string, awal: int, setor: int, pakai: int, opname: int, saldo: int, dari: string}
     *   dari = 'YYYY-MM-DD' batas transaksi yang dihitung (1 Jan tahun saldo awal, atau 1900-01-01)
     */
    public static function rincian(string $jenis, string $suppId, ?int $tahun = null): array
    {
        $tahun ??= (int) now()->year;
        $t = self::TABEL[$jenis] ?? self::TABEL[self::JENIS_PBF];

        // Hanya baris yang SAH_VALUE_TOP-nya terisi: baris saldo awal hutang dari sebelum kolom DP ada
        // (NULL) bukan saldo awal DP — kalau dipakai, transaksi DP tahun sebelumnya ikut hilang.
        $awalRow = $t['saldoAwal'] === null ? null : DB::table($t['saldoAwal'])
            ->where('supp_id', $suppId)
            ->where('sah_year', '<=', (string) $tahun)
            ->whereNotNull('sah_value_top')
            ->orderByDesc('sah_year')
            ->first(['sah_year', 'sah_value_top as nilai']);

        $tahunAwal = $awalRow ? (string) $awalRow->sah_year : null;
        $dari = $tahunAwal ? $tahunAwal . '-01-01' : '1900-01-01';

        $setor = (float) DB::table($t['setor'])->where('supp_id', $suppId)
            ->whereRaw("cashout_date >= TO_DATE(?,'YYYY-MM-DD')", [$dari])->sum('cashout_value');
        $pakai = (float) DB::table($t['pakai'])->where('supp_id', $suppId)
            ->whereRaw("cashout_date >= TO_DATE(?,'YYYY-MM-DD')", [$dari])->sum('cashout_value_topup');
        $opname = (float) DB::table($t['opname'])->where('supp_id', $suppId)
            ->sum(DB::raw('NVL(so_d,0) - NVL(so_k,0)'));

        $awal = (int) round((float) ($awalRow->nilai ?? 0));
        $setor = (int) round($setor);
        $pakai = (int) round($pakai);
        $opname = (int) round($opname);

        return [
            'tahunAwal' => $tahunAwal,
            'awal' => $awal,
            'setor' => $setor,
            'pakai' => $pakai,
            'opname' => $opname,
            'saldo' => $awal + $setor - $pakai + $opname,
            'dari' => $dari,
        ];
    }

    /**
     * Bahan Tutup Buku Hutang: per supplier saldo DP awal 1 Jan $tahun TANPA opname (SAH_VALUE_TOP tahun terakhir
     * + setor − pakai sejak tahun itu), setor & pakai tahun $tahun. Opname sengaja di luar (dijumlah terpisah
     * oleh rincian()/rekapTahun(), pola sirus) supaya tak terhitung dua kali.
     *
     * @return array<string, array{awal: float, setor: float, pakai: float}>
     */
    public static function bahanTutupBuku(string $jenis, int $tahun): array
    {
        $t = self::TABEL[$jenis] ?? self::TABEL[self::JENIS_PBF];
        $th = (string) $tahun;

        $dasar = [];
        if ($t['saldoAwal'] !== null) {
            foreach (DB::table($t['saldoAwal'])->where('sah_year', '<=', $th)->whereNotNull('sah_value_top')
                ->get(['supp_id', 'sah_year', 'sah_value_top as nilai']) as $row) {
                $id = (string) $row->supp_id;
                if (!isset($dasar[$id]) || (string) $row->sah_year > $dasar[$id]['tahun']) {
                    $dasar[$id] = ['tahun' => (string) $row->sah_year, 'nilai' => (float) $row->nilai];
                }
            }
        }

        $hasil = [];
        foreach ($dasar as $id => $d) {
            $hasil[$id] = ['awal' => $d['nilai'], 'setor' => 0.0, 'pakai' => 0.0];
        }
        $batasAkhir = ($tahun + 1) . '-01-01';
        foreach ([['setor', 'cashout_value'], ['pakai', 'cashout_value_topup']] as [$peran, $kolom]) {
            $sql = "SELECT supp_id, TO_CHAR(cashout_date,'YYYY') th, SUM(NVL({$kolom},0)) n FROM {$t[$peran]}
                     WHERE cashout_date < TO_DATE(?,'YYYY-MM-DD') GROUP BY supp_id, TO_CHAR(cashout_date,'YYYY')";
            foreach (DB::select($sql, [$batasAkhir]) as $row) {
                $id = (string) $row->supp_id;
                $tahunMutasi = (string) $row->th;
                if ($tahunMutasi < ($dasar[$id]['tahun'] ?? '0000')) {
                    continue;
                }
                $hasil[$id] ??= ['awal' => 0.0, 'setor' => 0.0, 'pakai' => 0.0];
                if ($tahunMutasi === $th) {
                    $hasil[$id][$peran] += (float) $row->n;
                } else {
                    $hasil[$id]['awal'] += ($peran === 'pakai' ? -1 : 1) * (float) $row->n;
                }
            }
        }

        return $hasil;
    }

    public static function saldo(string $jenis, string $suppId): int
    {
        return self::rincian($jenis, $suppId)['saldo'];
    }

    /**
     * Rekap saldo DP per supplier untuk SATU TAHUN (pola saldo kas): saldo awal 1 Jan → disetor,
     * terpakai, opname tahun itu → saldo akhir 31 Des (tahun berjalan: s.d. hari ini). Urut transaksi
     * terakhir (≤ akhir tahun) paling atas. Supplier tanpa mutasi & saldo dilewati kecuali $semua.
     *
     *   saldo awal T = SAH_VALUE_TOP tahun terakhir ≤ T (tahun B) + setor − pakai dari 1 Jan B s.d. 31 Des T−1
     *                  + Σ opname sebelum 1 Jan T   (saldo awal tak memuat opname — lihat rincian())
     *   saldo akhir T = saldo awal T + setor T − pakai T + opname T
     *
     * @return array<int, array{suppId: string, nama: string, awal: int, setor: int, pakai: int, opname: int,
     *   akhir: int, terakhir: ?string, terakhirUrut: string}>
     */
    public static function rekapTahun(string $jenis, int $tahun, string $cari = '', bool $semua = false): array
    {
        $t = self::TABEL[$jenis] ?? self::TABEL[self::JENIS_PBF];
        $batasAkhir = ($tahun + 1) . '-01-01';

        // Saldo awal DP tahun B terakhir ≤ T per supplier (baris tanpa SAH_VALUE_TOP diabaikan, lihat rincian()).
        $dasar = [];
        if ($t['saldoAwal'] !== null) {
            foreach (DB::table($t['saldoAwal'])->where('sah_year', '<=', (string) $tahun)->whereNotNull('sah_value_top')
                ->get(['supp_id', 'sah_year', 'sah_value_top as nilai']) as $row) {
                $id = (string) $row->supp_id;
                if (!isset($dasar[$id]) || (string) $row->sah_year > $dasar[$id]['tahun']) {
                    $dasar[$id] = ['tahun' => (string) $row->sah_year, 'nilai' => (float) $row->nilai];
                }
            }
        }

        // Mutasi per supplier per tahun (≤ T): [supp][tahun] => [nilai, urut, tgl]
        $mutasi = function (string $tabel, string $kolomNilai, string $kolomTanggal, string $syarat = '') use ($batasAkhir) {
            $hasil = [];
            $sql = "SELECT supp_id, TO_CHAR({$kolomTanggal},'YYYY') th, SUM({$kolomNilai}) n,
                           TO_CHAR(MAX({$kolomTanggal}),'YYYYMMDDHH24MISS') urut, TO_CHAR(MAX({$kolomTanggal}),'dd/mm/yyyy') tgl
                      FROM {$tabel}
                     WHERE {$kolomTanggal} < TO_DATE(?,'YYYY-MM-DD') {$syarat}
                     GROUP BY supp_id, TO_CHAR({$kolomTanggal},'YYYY')";
            foreach (DB::select($sql, [$batasAkhir]) as $row) {
                $hasil[(string) $row->supp_id][(string) $row->th] = [(float) $row->n, (string) $row->urut, (string) $row->tgl];
            }

            return $hasil;
        };
        $setor = $mutasi($t['setor'], 'NVL(cashout_value,0)', 'cashout_date');
        $pakai = $mutasi($t['pakai'], 'NVL(cashout_value_topup,0)', 'cashout_date', 'AND NVL(cashout_value_topup,0) > 0');
        $opname = $mutasi($t['opname'], 'NVL(so_d,0) - NVL(so_k,0)', 'so_date');

        $ids = array_map('strval', array_unique(array_merge(array_keys($dasar), array_keys($setor), array_keys($pakai), array_keys($opname))));
        if ($semua) {
            $ids = DB::table('skmst_suppliers')->pluck('supp_id')->map(fn ($id) => (string) $id)->all();
        }
        $nama = DB::table('skmst_suppliers')->whereIn('supp_id', $ids ?: ['-'])->pluck('supp_name', 'supp_id');

        $th = (string) $tahun;
        $baris = [];
        foreach ($ids as $id) {
            $tahunDasar = $dasar[$id]['tahun'] ?? '0000';
            $awal = $dasar[$id]['nilai'] ?? 0.0;
            $terakhirUrut = '';
            $terakhir = null;
            $setorT = $pakaiT = $opnameT = 0.0;

            foreach (['setor' => $setor, 'pakai' => $pakai, 'opname' => $opname] as $jenisMutasi => $peta) {
                foreach ($peta[$id] ?? [] as $tahunMutasi => [$nilai, $urut, $tgl]) {
                    $tahunMutasi = (string) $tahunMutasi; // kunci array numerik jadi int di PHP
                    if ($urut > $terakhirUrut) {
                        $terakhirUrut = $urut;
                        $terakhir = $tgl;
                    }
                    if ($tahunMutasi === $th) {
                        match ($jenisMutasi) {
                            'setor' => $setorT += $nilai,
                            'pakai' => $pakaiT += $nilai,
                            'opname' => $opnameT += $nilai,
                        };
                    } elseif ($jenisMutasi === 'opname' || $tahunMutasi >= $tahunDasar) {
                        // setor/pakai sejak tahun saldo awal; opname semua tahun sebelum T
                        $awal += ($jenisMutasi === 'pakai' ? -1 : 1) * $nilai;
                    }
                }
            }

            $akhir = $awal + $setorT - $pakaiT + $opnameT;
            if (!$semua && abs($awal) < 0.5 && abs($akhir) < 0.5 && abs($setorT) < 0.5 && abs($pakaiT) < 0.5 && abs($opnameT) < 0.5) {
                continue;
            }

            $baris[] = [
                'suppId' => $id,
                'nama' => (string) ($nama[$id] ?? $id),
                'awal' => (int) round($awal),
                'setor' => (int) round($setorT),
                'pakai' => (int) round($pakaiT),
                'opname' => (int) round($opnameT),
                'akhir' => (int) round($akhir),
                'terakhir' => $terakhir,
                'terakhirUrut' => $terakhirUrut,
            ];
        }

        $cari = mb_strtoupper(trim($cari));
        if ($cari !== '') {
            $baris = array_values(array_filter($baris, fn ($r) => str_contains(mb_strtoupper($r['nama']), $cari)
                || str_contains(mb_strtoupper($r['suppId']), $cari)));
        }
        usort($baris, fn ($a, $b) => [$b['terakhirUrut'], $b['akhir'], $a['nama']] <=> [$a['terakhirUrut'], $a['akhir'], $b['nama']]);

        return $baris;
    }

    /**
     * Kartu DP satu supplier satu tahun (pola kartu stok): saldo awal 1 Jan + mutasi bertanggal
     * (setor = masuk, dipakai bayar nota = keluar, opname = masuk/keluar) dengan saldo berjalan.
     * Saldo awal & akhir = rekapTahun() (satu rumus).
     *
     * @return array{awal: int, masuk: int, keluar: int, akhir: int, mutasi: array<int, array{tgl: string, jenis: string,
     *   no: int, ket: string, info: string, masuk: int, keluar: int, saldo: int}>}
     */
    public static function kartu(string $jenis, string $suppId, int $tahun): array
    {
        $t = self::TABEL[$jenis] ?? self::TABEL[self::JENIS_PBF];
        $baris = collect(self::rekapTahun($jenis, $tahun, '', true))->firstWhere('suppId', $suppId);
        $awal = (int) ($baris['awal'] ?? 0);
        $dari = "{$tahun}-01-01";
        $sampai = ($tahun + 1) . '-01-01';
        $rentang = fn (string $kolom) => ["{$kolom} >= TO_DATE(?,'YYYY-MM-DD') AND {$kolom} < TO_DATE(?,'YYYY-MM-DD')", [$dari, $sampai]];

        [$w, $b] = $rentang('t.cashout_date');
        $setor = DB::table("{$t['setor']} as t")
            ->leftJoin('skacc_carabayars as cb', 'cb.cb_id', '=', 't.cb_id')
            ->leftJoin('skmst_kasirs as k', 'k.kasir_id', '=', 't.kasir_id')
            ->where('t.supp_id', $suppId)->whereRaw($w, $b)
            ->get(['t.cashout_no', 't.cashout_desc', 't.cb_id', 'cb.cb_desc', 'k.kasir_name', DB::raw('NVL(t.cashout_value,0) as n'),
                DB::raw("to_char(t.cashout_date,'dd/mm/yyyy hh24:mi:ss') as tgl"), DB::raw("to_char(t.cashout_date,'yyyymmddhh24miss') as urut")])
            ->map(fn ($r) => ['urut' => $r->urut, 'tgl' => $r->tgl, 'jenis' => 'setor', 'no' => (int) $r->cashout_no,
                'ket' => (string) ($r->cashout_desc ?? 'Setor DP'),
                'info' => trim(($r->cb_desc ?? $r->cb_id) . ' · ' . ($r->kasir_name ?? '-')),
                'masuk' => (int) round((float) $r->n), 'keluar' => 0]);

        [$w, $b] = $rentang('c.cashout_date');
        $pakaiRows = DB::table("{$t['pakai']} as c")
            ->leftJoin('skmst_kasirs as k', 'k.kasir_id', '=', 'c.kasir_id')
            ->where('c.supp_id', $suppId)->whereRaw('NVL(c.cashout_value_topup,0) > 0')->whereRaw($w, $b)
            ->get(['c.cashout_no', 'k.kasir_name', DB::raw('NVL(c.cashout_value_topup,0) as n'),
                DB::raw("to_char(c.cashout_date,'dd/mm/yyyy hh24:mi:ss') as tgl"), DB::raw("to_char(c.cashout_date,'yyyymmddhh24miss') as urut")]);
        $notaPerKas = DB::table($t['dtl'])->whereIn('cashout_no', $pakaiRows->pluck('cashout_no')->all() ?: [-1])
            ->get(['cashout_no', 'rcv_no'])->groupBy('cashout_no')->map(fn ($x) => $x->pluck('rcv_no')->implode(', '));
        $pakai = $pakaiRows->map(fn ($r) => ['urut' => $r->urut, 'tgl' => $r->tgl, 'jenis' => 'pakai', 'no' => (int) $r->cashout_no,
            'ket' => 'Bayar nota ' . ($notaPerKas[$r->cashout_no] ?? '-'), 'info' => (string) ($r->kasir_name ?? '-'),
            'masuk' => 0, 'keluar' => (int) round((float) $r->n)]);

        [$w, $b] = $rentang('o.so_date');
        $opname = DB::table("{$t['opname']} as o")
            ->leftJoin('users as u', 'u.myuser_code', '=', 'o.user_code')
            ->where('o.supp_id', $suppId)->whereRaw($w, $b)
            ->get(['o.so_no', 'o.so_desc', 'o.saldo_sistem', 'o.saldo_fisik', 'u.myuser_name', 'o.user_code',
                DB::raw('NVL(o.so_d,0) as d'), DB::raw('NVL(o.so_k,0) as k'),
                DB::raw("to_char(o.so_date,'dd/mm/yyyy hh24:mi:ss') as tgl"), DB::raw("to_char(o.so_date,'yyyymmddhh24miss') as urut")])
            ->map(fn ($r) => ['urut' => $r->urut, 'tgl' => $r->tgl, 'jenis' => 'opname', 'no' => (int) $r->so_no,
                'ket' => (string) ($r->so_desc ?? 'Opname'),
                'info' => 'Sistem Rp ' . number_format((float) $r->saldo_sistem, 0, ',', '.') . ' → sebenarnya Rp '
                    . number_format((float) $r->saldo_fisik, 0, ',', '.') . ' · ' . ($r->myuser_name ?: $r->user_code ?: '-'),
                'masuk' => (int) round((float) $r->d), 'keluar' => (int) round((float) $r->k)]);

        $saldo = $awal;
        $mutasi = $setor->concat($pakai)->concat($opname)->sortBy([['urut', 'asc'], ['no', 'asc']])->values()
            ->map(function ($r) use (&$saldo) {
                $saldo += $r['masuk'] - $r['keluar'];
                unset($r['urut']);

                return $r + ['saldo' => $saldo];
            })->all();

        $masuk = (int) array_sum(array_column($mutasi, 'masuk'));
        $keluar = (int) array_sum(array_column($mutasi, 'keluar'));

        return ['awal' => $awal, 'masuk' => $masuk, 'keluar' => $keluar, 'akhir' => $awal + $masuk - $keluar, 'mutasi' => $mutasi];
    }
}
