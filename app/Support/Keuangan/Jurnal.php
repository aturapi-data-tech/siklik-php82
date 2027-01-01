<?php

namespace App\Support\Keuangan;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Jurnal umum dibaca LANGSUNG dari tabel transaksi — pengganti view SKVIEW_ACCOUNTS
 * (dan turunannya _LABARUGI / _NERACA) untuk laporan keuangan web. Pola sirus-php82.
 *
 * Katalog cabangnya (JurnalCabang, dirawat di PHP; diturunkan dari DDL view) berbentuk SAMA
 * dengan view: TXN_NAME, TXN_ACC, TXN_ACC_K, TXN_DATE, TXN_D, TXN_K (+ SHIFT tetap '1' supaya
 * bentuk hasil sama dengan sirus). Bedanya, tiap cabang dijalankan SENDIRI (lihat sqlCabang):
 *   - cabang yang akunnya akun konfigurasi (skacc_confacctxns) dan bukan akun yang diminta
 *     dibuang di PHP, sama sekali tidak dikirim ke Oracle;
 *   - cabang yang akunnya kolom tabel sumber (b.acc_id) diberi predikat `kolom in (?)`;
 *   - predikat tanggal sargable ditanam di TIAP cabang (bukan di luar);
 *   - HPP tahunan (dulu cabang view _LABARUGI yang membaca SKVIEW_HPPES) ditambahkan di PHP sebagai
 *     baris semu bertanggal 1 Desember (Hpp::barisSemu).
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
            $akunPerKonfigurasi = DB::table('skacc_confacctxns')
                ->pluck('acc_id', 'conf_id')
                ->map(fn ($accId) => (string) $accId)
                ->all();
            $akunHutangNonMedis = config('keuangan.akun_hutang_non_medis') ?: ($akunPerKonfigurasi['8'] ?? null);
            if (! isset($akunPerKonfigurasi[JurnalCabang::CONF_HUTANG_NON_MEDIS]) && $akunHutangNonMedis !== null) {
                $akunPerKonfigurasi[JurnalCabang::CONF_HUTANG_NON_MEDIS] = (string) $akunHutangNonMedis;
            }
            self::$konfigurasi = $akunPerKonfigurasi;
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

    private static function akunKonfigurasi(string $ekspresi, array $akunPerKonfigurasi): ?string
    {
        return $akunPerKonfigurasi[substr($ekspresi, 5)] ?? null;
    }

    /**
     * SATU-SATUNYA pembuat SQL jurnal: satu cabang katalog = satu SELECT. Semua pemakai (Buku Besar, Saldo Kas,
     * Laba Rugi, Neraca, tutup buku, API SIKEU) lewat sini, jadi tabel baru / berubah cukup diurus di JurnalCabang.
     *
     * JANGAN digabung dengan UNION ALL: Oracle 10.2.0.1 terbukti memberi WRONG RESULT yang bergantung pada cabang
     * mana yang ikut, dan hint optimizer tidak menolong (angkanya di docs/jurnal-keuangan.md).
     *
     * $accIdList null = semua akun; selain itu hanya baris yang kolom $sisi-nya termasuk daftar.
     * $dijumlah false: kolom txn_name, txn_acc, txn_acc_k, shift('1'), txn_date, txn_d, txn_k.
     * $dijumlah true : kolom acc, d, k per akun — $accIdList wajib, hanya SISI_ACC (akunLawan kas TU berupa
     * subquery, tidak boleh di GROUP BY: ORA-22818).
     *
     * @return array{0:string,1:array}|null [sql, binding]; null bila cabang ini tidak memuat akun yang diminta
     */
    private static function sqlCabang(array $cabang, string $dari, string $sampai, ?array $accIdList = null, string $sisi = self::SISI_ACC, bool $dijumlah = false): ?array
    {
        $akunPerKonfigurasi = self::konfigurasiAkun();
        $akunSisi = $sisi === self::SISI_ACCK ? $cabang['akunLawan'] : $cabang['akun'];
        $sisiKonfigurasi = self::isKonfigurasi($akunSisi);

        if ($accIdList !== null && $sisiKonfigurasi && ! in_array(self::akunKonfigurasi($akunSisi, $akunPerKonfigurasi), $accIdList, true)) {
            return null;
        }

        // Akun konfigurasi → binding (NULL bila belum dipetakan), kolom → apa adanya.
        $bindingList = [];
        $sqlAkun = function (string $ekspresi, string $penanda) use ($akunPerKonfigurasi, &$bindingList): string {
            if (! self::isKonfigurasi($ekspresi)) {
                return $ekspresi;
            }
            $bindingList[] = self::akunKonfigurasi($ekspresi, $akunPerKonfigurasi);

            return $penanda;
        };

        $sqlKolom = $dijumlah
            ? $sqlAkun($akunSisi, 'to_char(?)')." acc, sum(nvl({$cabang['debit']},0)) d, sum(nvl({$cabang['kredit']},0)) k"
            : "{$cabang['label']} txn_name, ".$sqlAkun($cabang['akun'], '?').' txn_acc, '.$sqlAkun($cabang['akunLawan'], '?')." txn_acc_k, '1' shift, "
                ."{$cabang['tanggal']} txn_date, {$cabang['debit']} txn_d, {$cabang['kredit']} txn_k";

        $sql = "select {$sqlKolom} from {$cabang['from']}"
            ." where {$cabang['tanggal']} >= TO_DATE(?,'YYYY-MM-DD') and {$cabang['tanggal']} < TO_DATE(?,'YYYY-MM-DD') + 1"
            .($cabang['where'] !== '' ? " and ({$cabang['where']})" : '');
        array_push($bindingList, $dari, $sampai);

        if ($accIdList !== null && ! $sisiKonfigurasi) {
            $sql .= " and {$akunSisi} in (".implode(',', array_fill(0, count($accIdList), '?')).')'
                .($dijumlah ? " group by {$akunSisi}" : '');
            array_push($bindingList, ...$accIdList);
        }

        return [$sql, $bindingList];
    }

    /**
     * Baris jurnal satu akun pada rentang tanggal (inklusif, 'YYYY-MM-DD'), termasuk baris semu HPP.
     * $sisi: SISI_ACC (baris milik akun) atau SISI_ACCK (baris lawan).
     * Kolom: txn_name, txn_acc, txn_acc_k, shift, txn_date, txn_d, txn_k.
     *
     * Urut txn_date sampai detik; waktu yang sama persis mengikuti urutan katalog lalu HPP, jadi saldo
     * berjalan dan paginasi pemakainya tidak berpindah antar-muat.
     */
    public static function baris(string $accId, string $sisi, string $dari, string $sampai): Collection
    {
        $jurnalRows = [];
        foreach (JurnalCabang::semua() as $cabang) {
            $sqlDanBinding = self::sqlCabang($cabang, $dari, $sampai, [$accId], $sisi);
            if ($sqlDanBinding !== null) {
                array_push($jurnalRows, ...DB::select(...$sqlDanBinding));
            }
        }
        array_push($jurnalRows, ...Hpp::barisSemu([$accId], $sisi, $dari, $sampai));

        return collect($jurnalRows)->sortBy('txn_date', SORT_STRING)->values();
    }

    /**
     * Arus D/K per akun, tiap cabang dijumlah dengan query sendiri lalu dijumlah di PHP.
     * Hasil: [acc_id => ['debit' => float, 'kredit' => float]], akun tanpa transaksi tetap ada (nol).
     * Hanya SISI_ACC (baris milik akun). HPP tahunan ditambahkan dari Hpp::barisSemu.
     */
    public static function arusPerAkunPerCabang(array $accIdList, string $dari, string $sampai, bool $denganHpp = true): array
    {
        $accIdList = array_values(array_unique(array_map('strval', $accIdList)));
        $arusPerAkun = array_fill_keys($accIdList, ['debit' => 0.0, 'kredit' => 0.0]);
        if ($accIdList === []) {
            return $arusPerAkun;
        }

        foreach (JurnalCabang::semua() as $cabang) {
            $sqlDanBinding = self::sqlCabang($cabang, $dari, $sampai, $accIdList, dijumlah: true);
            if ($sqlDanBinding === null) {
                continue;
            }
            foreach (DB::select(...$sqlDanBinding) as $row) {
                $accId = (string) $row->acc;
                if (isset($arusPerAkun[$accId])) {
                    $arusPerAkun[$accId]['debit'] += (float) $row->d;
                    $arusPerAkun[$accId]['kredit'] += (float) $row->k;
                }
            }
        }

        if ($denganHpp) {
            foreach (Hpp::barisSemu($accIdList, self::SISI_ACC, $dari, $sampai) as $row) {
                $arusPerAkun[$row->txn_acc]['debit'] += $row->txn_d;
                $arusPerAkun[$row->txn_acc]['kredit'] += $row->txn_k;
            }
        }

        return $arusPerAkun;
    }

    /**
     * Arus D/K per akun untuk SEKUMPULAN akun sekaligus — dipakai laporan ber-template (Laba Rugi, Neraca),
     * saldo awal periode Buku Besar, dan Hpp. Hasil: [acc_id => ['debit' => float, 'kredit' => float]],
     * akun tanpa transaksi tetap ada dengan nol. $denganHpp=false dipakai Hpp sendiri (cegah rekursi).
     *
     * = arusPerAkunPerCabang per 900 akun. Tiap panggilan menjalankan semua cabang terkait, jadi kumpulkan
     * akunnya dalam satu panggilan.
     */
    public static function arusPerAkun(array $accIdList, string $dari, string $sampai, bool $denganHpp = true): array
    {
        $accIdList = array_values(array_unique(array_map('strval', $accIdList)));
        $arusPerAkun = [];

        foreach (array_chunk($accIdList, 900) as $accIdPotonganList) {   // batas IN-list Oracle 1000
            $arusPerAkun += self::arusPerAkunPerCabang($accIdPotonganList, $dari, $sampai, $denganHpp);
        }

        return $arusPerAkun === [] ? [] : array_replace(array_fill_keys($accIdList, null), $arusPerAkun);
    }

    /**
     * Saldo awal tahun (sktxn_saldoawalakuns) untuk sekumpulan akun:
     * [acc_id => ['debit' => sa_acc_d, 'kredit' => sa_acc_k]], akun tanpa baris = nol.
     */
    public static function saldoAwalPerAkun(array $accIdList, int $tahun): array
    {
        $accIdList = array_values(array_unique(array_map('strval', $accIdList)));
        $saldoAwalPerAkun = array_fill_keys($accIdList, ['debit' => 0.0, 'kredit' => 0.0]);

        foreach (array_chunk($accIdList, 900) as $accIdPotonganList) {
            $rows = DB::table('sktxn_saldoawalakuns')
                ->whereIn('acc_id', $accIdPotonganList)
                ->where('sa_year', (string) $tahun)
                ->get();
            foreach ($rows as $row) {
                $saldoAwalPerAkun[(string) $row->acc_id] = [
                    'debit' => (float) ($row->sa_acc_d ?? 0),
                    'kredit' => (float) ($row->sa_acc_k ?? 0),
                ];
            }
        }

        return $saldoAwalPerAkun;
    }

    /** Nama akun untuk kumpulan acc_id (query kecil terpisah; jangan join di atas jurnal). */
    public static function namaAkun(iterable $accIdList): array
    {
        $accIdList = collect($accIdList)->filter()->unique()->values()->all();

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
     * SEMUA baris jurnal satu cabang pada rentang tanggal (inklusif), semua akun. Akun konfigurasi yang belum
     * dipetakan di skacc_confacctxns keluar NULL, barisnya tetap ikut supaya transaksi tidak hilang. Tanpa HPP.
     * Dipakai API SIKEU (App\Http\Controllers\Api\Sikeu\JurnalApiController) dan siklik:cek-invarian.
     */
    public static function barisCabang(array $cabang, string $dari, string $sampai): array
    {
        return DB::select(...self::sqlCabang($cabang, $dari, $sampai));
    }
}
