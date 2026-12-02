<?php

namespace App\Support\Keuangan;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Jurnal umum dibaca LANGSUNG dari tabel transaksi — pengganti view SKVIEW_ACCOUNTS
 * (dan turunannya _LABARUGI / _NERACA) untuk laporan keuangan web. Pola sirus-php82.
 *
 * Katalog cabangnya (JurnalCabang, dirawat di PHP; diturunkan dari DDL view) berbentuk SAMA
 * dengan view: TXN_NAME, TXN_ACC, TXN_ACC_K, TXN_DATE, TXN_D, TXN_K (+ SHIFT tetap '1' supaya
 * bentuk hasil sama dengan sirus). Bedanya, query dibangun PER AKUN:
 *   - cabang yang akunnya akun konfigurasi (skacc_confacctxns) dan bukan akun yang diminta
 *     dibuang di PHP, sama sekali tidak dikirim ke Oracle;
 *   - cabang yang akunnya kolom tabel sumber (b.acc_id) diberi predikat `kolom = ?`;
 *   - predikat tanggal sargable ditanam di TIAP cabang (bukan di luar);
 *   - HPP tahunan (dulu cabang view _LABARUGI yang membaca SKVIEW_HPPES) disisipkan sebagai
 *     cabang semu `from dual` per tahun dari App\Support\Keuangan\Hpp, tanggal 1 Desember.
 *
 * Kenapa bukan view: Oracle 10.2.0.1 memberi hasil TIDAK STABIL untuk UNION ALL + subquery skalar
 * (agregat berubah tergantung bentuk query) — lihat docs/jurnal-keuangan.md.
 *
 * Konvensi sisi: baris `txn_acc = akun` adalah baris MILIK akun itu (txn_d/txn_k = debit/kredit
 * akun itu sendiri); baris `txn_acc_k = akun` adalah baris cermin milik akun lawan.
 */
final class Jurnal
{
    public const SISI_ACC = 'txn_acc';

    public const SISI_ACCK = 'txn_acc_k';

    private static ?array $konfigurasi = null;

    /**
     * conf_id => acc_id dari skacc_confacctxns (di-cache satu request), ditambah akun semu
     * JurnalCabang::CONF_HUTANG_NON_MEDIS bila belum ada barisnya: config keuangan.akun_hutang_non_medis,
     * jatuh ke akun conf 8 (HUTANG) — lihat config/keuangan.php.
     */
    public static function konfigurasiAkun(): array
    {
        if (self::$konfigurasi === null) {
            $peta = DB::table('skacc_confacctxns')
                ->pluck('acc_id', 'conf_id')
                ->map(fn ($accId) => (string) $accId)
                ->all();
            $akunHutangNonMedis = config('keuangan.akun_hutang_non_medis') ?: ($peta['8'] ?? null);
            if (! isset($peta[JurnalCabang::CONF_HUTANG_NON_MEDIS]) && $akunHutangNonMedis !== null) {
                $peta[JurnalCabang::CONF_HUTANG_NON_MEDIS] = (string) $akunHutangNonMedis;
            }
            self::$konfigurasi = $peta;
        }

        return self::$konfigurasi;
    }

    /**
     * conf_id yang dibaca kode laporan keuangan (cabang JurnalCabang, HPP, tutup buku). Baris ini di
     * skacc_confacctxns tidak boleh dihapus dari master — tanpa akunnya satu sisi jurnal hilang (tak seimbang).
     *
     * @return list<string>
     */
    public static function konfigurasiDipakai(): array
    {
        $dipakai = [Hpp::CONF_HPP, Hpp::CONF_PERSEDIAAN, TutupBukuAkun::CONF_LABA_BERJALAN];
        foreach (JurnalCabang::semua() as $cabang) {
            foreach (['akun', 'akunLawan'] as $sisi) {
                if (str_starts_with($cabang[$sisi], 'conf:')) {
                    $dipakai[] = substr($cabang[$sisi], 5);
                }
            }
        }
        $dipakai = array_values(array_unique(array_diff($dipakai, [JurnalCabang::CONF_HUTANG_NON_MEDIS])));
        sort($dipakai, SORT_NATURAL);

        return $dipakai;
    }

    /** acc_id untuk satu conf_id, null bila belum dikonfigurasi. */
    public static function akunKonfigurasiId(string $confId): ?string
    {
        return self::konfigurasiAkun()[$confId] ?? null;
    }

    private static function isKonfigurasi(string $ekspresi): bool
    {
        return str_starts_with($ekspresi, 'conf:');
    }

    private static function akunKonfigurasi(string $ekspresi, array $petaKonfigurasi): ?string
    {
        return $petaKonfigurasi[substr($ekspresi, 5)] ?? null;
    }

    /**
     * Baris jurnal satu akun pada rentang tanggal (inklusif, 'YYYY-MM-DD').
     * $sisi: SISI_ACC (baris milik akun) atau SISI_ACCK (baris lawan).
     * Kolom hasil: txn_name, txn_acc, txn_acc_k, shift, txn_date, txn_d, txn_k.
     */
    public static function query(string $accId, string $sisi, string $dari, string $sampai): Builder
    {
        return self::queryBanyak([$accId], $sisi, $dari, $sampai);
    }

    /**
     * Arus D/K per akun, TIAP CABANG DIJUMLAH DENGAN QUERY SENDIRI lalu dijumlah di PHP (port sirus).
     *
     * Kenapa: di Oracle 10.2.0.1 UNION ALL raksasa queryBanyak() terbukti (di sirus, 2026-11-18) memberi
     * WRONG RESULT yang bergantung pada cabang mana yang ikut; hint optimizer tidak menolong. Per cabang
     * hasilnya stabil di semua kombinasi akun. Lebih lambat — dipakai proses yang jarang (tutup buku),
     * bukan layar harian. Hanya sisi SISI_ACC (cabang berpasangan cermin, cukup satu sisi).
     * HPP tahunan (cabang semu 1 Desember) ditambahkan di PHP dari Hpp::nilai — tanpa SQL tambahan.
     */
    public static function arusPerAkunPerCabang(array $accIds, string $dari, string $sampai, bool $denganHpp = true): array
    {
        $accIds = array_values(array_unique(array_map('strval', $accIds)));
        $petaKonfigurasi = self::konfigurasiAkun();
        $arusList = array_fill_keys($accIds, ['debit' => 0.0, 'kredit' => 0.0]);
        if ($accIds === []) {
            return $arusList;
        }

        foreach (JurnalCabang::semua() as $cabang) {
            $akun = $cabang['akun'];
            $binding = [];
            if (self::isKonfigurasi($akun)) {
                $accId = self::akunKonfigurasi($akun, $petaKonfigurasi);
                if ($accId === null || ! in_array($accId, $accIds, true)) {
                    continue;
                }
                $akunSql = 'to_char(?)';
                $binding[] = $accId;
                $saringAkun = '';
                $kelompok = '';
            } else {
                $akunSql = $akun;
                $saringAkun = " and {$akun} in (".implode(',', array_fill(0, count($accIds), '?')).')';
                $kelompok = " group by {$akun}";
            }

            $sql = "select {$akunSql} acc, sum(nvl({$cabang['debit']},0)) d, sum(nvl({$cabang['kredit']},0)) k"
                ." from {$cabang['from']}"
                ." where {$cabang['tanggal']} >= TO_DATE(?,'YYYY-MM-DD') and {$cabang['tanggal']} < TO_DATE(?,'YYYY-MM-DD') + 1"
                .($cabang['where'] !== '' ? " and ({$cabang['where']})" : '')
                .$saringAkun.$kelompok;
            array_push($binding, $dari, $sampai);
            if ($saringAkun !== '') {
                array_push($binding, ...$accIds);
            }

            foreach (DB::select($sql, $binding) as $baris) {
                $accId = (string) $baris->acc;
                if (isset($arusList[$accId])) {
                    $arusList[$accId]['debit'] += (float) $baris->d;
                    $arusList[$accId]['kredit'] += (float) $baris->k;
                }
            }
        }

        if ($denganHpp) {
            $akunHpp = self::akunKonfigurasiId(Hpp::CONF_HPP);
            $akunPersediaan = self::akunKonfigurasiId(Hpp::CONF_PERSEDIAAN);
            for ($tahun = (int) substr($dari, 0, 4); $tahun <= (int) substr($sampai, 0, 4); $tahun++) {
                $tanggalHpp = sprintf('%04d-12-01', $tahun);
                if ($tanggalHpp < $dari || $tanggalHpp > $sampai || $akunHpp === null || $akunPersediaan === null) {
                    continue;
                }
                if (! isset($arusList[$akunHpp]) && ! isset($arusList[$akunPersediaan])) {
                    continue;
                }
                $nilaiHpp = Hpp::nilai($tahun);
                if (isset($arusList[$akunHpp])) {
                    $arusList[$akunHpp]['debit'] += $nilaiHpp;
                }
                if (isset($arusList[$akunPersediaan])) {
                    $arusList[$akunPersediaan]['kredit'] += $nilaiHpp;
                }
            }
        }

        return $arusList;
    }

    /**
     * Arus D/K per akun untuk SEKUMPULAN akun sekaligus — dipakai laporan ber-template (Laba Rugi, Neraca),
     * saldo awal periode Buku Besar, dan Hpp. Hasil: [acc_id => ['debit' => float, 'kredit' => float]],
     * akun tanpa transaksi tetap ada dengan nol. $denganHpp=false dipakai Hpp sendiri (cegah rekursi).
     *
     * SEJAK 2026-12-01 dihitung PER CABANG (arusPerAkunPerCabang), BUKAN group-by di atas UNION ALL
     * queryBanyak(): di Oracle 10.2.0.1 dev UNION ALL banyak-akun terbukti WRONG RESULT — semua akun,
     * Agustus 2026: 1131 kredit 26.968.304 (benar 6.731.504; cabang 'RJ OBAT PIUTANG TRANSAKSI' yang
     * kreditnya literal 0 keluar 20,2 jt); Juli 2026 28.378.800 vs 6.195.600; 2025 151.293.471 vs 34.853.471.
     * Per cabang malah lebih cepat (Agustus 0,12 dtk vs 0,15; 2025 0,23 vs 0,41).
     * queryBanyak() SATU akun (Buku Besar, Saldo Kas) diuji cocok dengan per cabang untuk 49 akun, dua sisi.
     */
    public static function arusPerAkun(array $accIds, string $dari, string $sampai, bool $denganHpp = true): array
    {
        $accIds = array_values(array_unique(array_map('strval', $accIds)));
        $arusList = [];

        foreach (array_chunk($accIds, 900) as $kelompokAkun) {   // batas IN-list Oracle 1000
            $arusList += self::arusPerAkunPerCabang($kelompokAkun, $dari, $sampai, $denganHpp);
        }

        return $arusList === [] ? [] : array_replace(array_fill_keys($accIds, null), $arusList);
    }

    /**
     * Baris jurnal sekumpulan akun (lihat query()). Cabang ber-akun konfigurasi ikut hanya bila akunnya
     * ada di daftar; cabang ber-kolom akun mendapat predikat `kolom IN (...)`.
     */
    public static function queryBanyak(array $accIds, string $sisi, string $dari, string $sampai, bool $denganHpp = true): Builder
    {
        $accIds = array_values(array_unique(array_map('strval', $accIds)));
        $petaKonfigurasi = self::konfigurasiAkun();
        $cabangSql = [];
        $bindings = [];

        foreach (JurnalCabang::semua() as $cabang) {
            $akunSisi = $sisi === self::SISI_ACCK ? $cabang['akunLawan'] : $cabang['akun'];

            if (self::isKonfigurasi($akunSisi) && ! in_array(self::akunKonfigurasi($akunSisi, $petaKonfigurasi), $accIds, true)) {
                continue; // akun konfigurasi cabang ini tidak diminta
            }

            // Ekspresi akun di select-list: konfigurasi → binding literal, kolom/subquery → apa adanya.
            $bindingSelect = [];
            $akunSql = $cabang['akun'];
            if (self::isKonfigurasi($akunSql)) {
                $bindingSelect[] = self::akunKonfigurasi($akunSql, $petaKonfigurasi);
                $akunSql = '?';
            }
            $akunLawanSql = $cabang['akunLawan'];
            if (self::isKonfigurasi($akunLawanSql)) {
                $bindingSelect[] = self::akunKonfigurasi($akunLawanSql, $petaKonfigurasi);
                $akunLawanSql = '?';
            }

            $where = [];
            $bindingWhere = [];
            if (! self::isKonfigurasi($akunSisi)) {
                $where[] = count($accIds) === 1
                    ? "{$akunSisi} = ?"
                    : "{$akunSisi} in (".implode(',', array_fill(0, count($accIds), '?')).')';
                array_push($bindingWhere, ...$accIds);
            }
            $where[] = "{$cabang['tanggal']} >= TO_DATE(?,'YYYY-MM-DD') and {$cabang['tanggal']} < TO_DATE(?,'YYYY-MM-DD') + 1";
            $bindingWhere[] = $dari;
            $bindingWhere[] = $sampai;
            if ($cabang['where'] !== '') {
                $where[] = "({$cabang['where']})";
            }

            $cabangSql[] = "select {$cabang['label']} txn_name, {$akunSql} txn_acc, {$akunLawanSql} txn_acc_k, '1' shift, "
                ."{$cabang['tanggal']} txn_date, {$cabang['debit']} txn_d, {$cabang['kredit']} txn_k from {$cabang['from']} where ".implode(' and ', $where);

            array_push($bindings, ...$bindingSelect, ...$bindingWhere);
        }

        if ($denganHpp) {
            foreach (Hpp::cabangSemu($accIds, $sisi, $dari, $sampai) as [$sql, $bind]) {
                $cabangSql[] = $sql;
                array_push($bindings, ...$bind);
            }
        }

        if ($cabangSql === []) {
            // Akun tidak pernah muncul di jurnal → query kosong yang tetap sah.
            $cabangSql[] = "select null txn_name, null txn_acc, null txn_acc_k, '1' shift, "
                .'cast(null as date) txn_date, 0 txn_d, 0 txn_k from dual where 1 = 0';
        }

        return DB::table(DB::raw('('.implode("\nunion all\n", $cabangSql).') j'))
            ->addBinding($bindings, 'from');
    }

    /**
     * Saldo awal tahun (sktxn_saldoawalakuns) untuk sekumpulan akun:
     * [acc_id => ['debit' => sa_acc_d, 'kredit' => sa_acc_k]], akun tanpa baris = nol.
     */
    public static function saldoAwalPerAkun(array $accIds, int $tahun): array
    {
        $accIds = array_values(array_unique(array_map('strval', $accIds)));
        $saldoList = array_fill_keys($accIds, ['debit' => 0.0, 'kredit' => 0.0]);

        foreach (array_chunk($accIds, 900) as $kelompokAkun) {
            $rows = DB::table('sktxn_saldoawalakuns')
                ->whereIn('acc_id', $kelompokAkun)
                ->where('sa_year', (string) $tahun)
                ->get();
            foreach ($rows as $baris) {
                $saldoList[(string) $baris->acc_id] = [
                    'debit' => (float) ($baris->sa_acc_d ?? 0),
                    'kredit' => (float) ($baris->sa_acc_k ?? 0),
                ];
            }
        }

        return $saldoList;
    }

    /** Nama akun untuk kumpulan acc_id (query kecil terpisah; jangan join di atas jurnal). */
    public static function namaAkun(iterable $accIds): array
    {
        $accIdList = collect($accIds)->filter()->unique()->values()->all();

        return $accIdList === [] ? [] : DB::table('skacc_accountses')
            ->whereIn('acc_id', $accIdList)
            ->pluck('acc_desc', 'acc_id')
            ->all();
    }

    /**
     * Kunci tetap satu cabang katalog (12 heksa sha1 dari definisinya) — dipakai API SIKEU untuk mengenali
     * cabang antar-snapshot: berubah HANYA bila definisi cabangnya di JurnalCabang diubah. Pola sirus-php82.
     */
    public static function kunciCabang(array $cabang): string
    {
        return substr(sha1(json_encode($cabang)), 0, 12);
    }

    /**
     * SEMUA baris jurnal satu cabang pada rentang tanggal (inklusif), semua akun — satu SELECT tanpa UNION,
     * jadi aman dari wrong-result Oracle 10.2.0.1. Akun konfigurasi yang belum dipetakan di skacc_confacctxns
     * keluar NULL, barisnya tetap ikut supaya transaksi tidak hilang. Tanpa cabang semu HPP.
     * Kolom hasil sama dengan queryBanyak(): txn_name, txn_acc, txn_acc_k, shift('1'), txn_date, txn_d, txn_k.
     * Dipakai API SIKEU (App\Http\Controllers\Api\Sikeu\JurnalApiController).
     */
    public static function barisCabang(array $cabang, string $dari, string $sampai): array
    {
        $petaKonfigurasi = self::konfigurasiAkun();
        $binding = [];

        $akunSql = $cabang['akun'];
        if (self::isKonfigurasi($akunSql)) {
            $binding[] = self::akunKonfigurasi($akunSql, $petaKonfigurasi);
            $akunSql = '?';
        }
        $akunLawanSql = $cabang['akunLawan'];
        if (self::isKonfigurasi($akunLawanSql)) {
            $binding[] = self::akunKonfigurasi($akunLawanSql, $petaKonfigurasi);
            $akunLawanSql = '?';
        }

        $sql = "select {$cabang['label']} txn_name, {$akunSql} txn_acc, {$akunLawanSql} txn_acc_k, '1' shift, "
            ."{$cabang['tanggal']} txn_date, {$cabang['debit']} txn_d, {$cabang['kredit']} txn_k from {$cabang['from']}"
            ." where {$cabang['tanggal']} >= TO_DATE(?,'YYYY-MM-DD') and {$cabang['tanggal']} < TO_DATE(?,'YYYY-MM-DD') + 1"
            .($cabang['where'] !== '' ? " and ({$cabang['where']})" : '');
        array_push($binding, $dari, $sampai);

        return DB::select($sql, $binding);
    }
}
