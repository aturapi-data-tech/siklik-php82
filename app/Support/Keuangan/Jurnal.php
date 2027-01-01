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
     * SATU-SATUNYA pembuat SQL jurnal: satu cabang katalog = satu SELECT. Semua pemakai (Buku Besar, Saldo Kas,
     * Laba Rugi, Neraca, tutup buku, API SIKEU) lewat sini, jadi tabel baru / berubah cukup diurus di JurnalCabang.
     *
     * JANGAN digabung dengan UNION ALL: Oracle 10.2.0.1 terbukti memberi WRONG RESULT yang bergantung pada cabang
     * mana yang ikut, dan hint optimizer tidak menolong (angkanya di docs/jurnal-keuangan.md).
     *
     * $accIds null = semua akun; selain itu hanya baris yang kolom $sisi-nya termasuk daftar.
     * $dijumlah false: kolom txn_name, txn_acc, txn_acc_k, shift('1'), txn_date, txn_d, txn_k.
     * $dijumlah true : kolom acc, d, k per akun — $accIds wajib, hanya SISI_ACC (akunLawan kas TU berupa
     * subquery, tidak boleh di GROUP BY: ORA-22818).
     *
     * @return array{0:string,1:array}|null [sql, binding]; null bila cabang ini tidak memuat akun yang diminta
     */
    private static function sqlCabang(array $cabang, string $dari, string $sampai, ?array $accIds = null, string $sisi = self::SISI_ACC, bool $dijumlah = false): ?array
    {
        $petaKonfigurasi = self::konfigurasiAkun();
        $akunSisi = $sisi === self::SISI_ACCK ? $cabang['akunLawan'] : $cabang['akun'];
        $sisiKonfigurasi = self::isKonfigurasi($akunSisi);

        if ($accIds !== null && $sisiKonfigurasi && ! in_array(self::akunKonfigurasi($akunSisi, $petaKonfigurasi), $accIds, true)) {
            return null;
        }

        // Akun konfigurasi → binding (NULL bila belum dipetakan), kolom → apa adanya.
        $binding = [];
        $akunSql = function (string $ekspresi, string $penanda) use ($petaKonfigurasi, &$binding): string {
            if (! self::isKonfigurasi($ekspresi)) {
                return $ekspresi;
            }
            $binding[] = self::akunKonfigurasi($ekspresi, $petaKonfigurasi);

            return $penanda;
        };

        $kolomSql = $dijumlah
            ? $akunSql($akunSisi, 'to_char(?)')." acc, sum(nvl({$cabang['debit']},0)) d, sum(nvl({$cabang['kredit']},0)) k"
            : "{$cabang['label']} txn_name, ".$akunSql($cabang['akun'], '?').' txn_acc, '.$akunSql($cabang['akunLawan'], '?')." txn_acc_k, '1' shift, "
                ."{$cabang['tanggal']} txn_date, {$cabang['debit']} txn_d, {$cabang['kredit']} txn_k";

        $sql = "select {$kolomSql} from {$cabang['from']}"
            ." where {$cabang['tanggal']} >= TO_DATE(?,'YYYY-MM-DD') and {$cabang['tanggal']} < TO_DATE(?,'YYYY-MM-DD') + 1"
            .($cabang['where'] !== '' ? " and ({$cabang['where']})" : '');
        array_push($binding, $dari, $sampai);

        if ($accIds !== null && ! $sisiKonfigurasi) {
            $sql .= " and {$akunSisi} in (".implode(',', array_fill(0, count($accIds), '?')).')'
                .($dijumlah ? " group by {$akunSisi}" : '');
            array_push($binding, ...$accIds);
        }

        return [$sql, $binding];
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
        $barisList = [];
        foreach (JurnalCabang::semua() as $cabang) {
            $query = self::sqlCabang($cabang, $dari, $sampai, [$accId], $sisi);
            if ($query !== null) {
                array_push($barisList, ...DB::select(...$query));
            }
        }
        array_push($barisList, ...Hpp::barisSemu([$accId], $sisi, $dari, $sampai));

        return collect($barisList)->sortBy('txn_date', SORT_STRING)->values();
    }

    /**
     * Arus D/K per akun, tiap cabang dijumlah dengan query sendiri lalu dijumlah di PHP.
     * Hasil: [acc_id => ['debit' => float, 'kredit' => float]], akun tanpa transaksi tetap ada (nol).
     * Hanya SISI_ACC (baris milik akun). HPP tahunan ditambahkan dari Hpp::barisSemu.
     */
    public static function arusPerAkunPerCabang(array $accIds, string $dari, string $sampai, bool $denganHpp = true): array
    {
        $accIds = array_values(array_unique(array_map('strval', $accIds)));
        $arusList = array_fill_keys($accIds, ['debit' => 0.0, 'kredit' => 0.0]);
        if ($accIds === []) {
            return $arusList;
        }

        foreach (JurnalCabang::semua() as $cabang) {
            $query = self::sqlCabang($cabang, $dari, $sampai, $accIds, dijumlah: true);
            if ($query === null) {
                continue;
            }
            foreach (DB::select(...$query) as $baris) {
                $accId = (string) $baris->acc;
                if (isset($arusList[$accId])) {
                    $arusList[$accId]['debit'] += (float) $baris->d;
                    $arusList[$accId]['kredit'] += (float) $baris->k;
                }
            }
        }

        if ($denganHpp) {
            foreach (Hpp::barisSemu($accIds, self::SISI_ACC, $dari, $sampai) as $baris) {
                $arusList[$baris->txn_acc]['debit'] += $baris->txn_d;
                $arusList[$baris->txn_acc]['kredit'] += $baris->txn_k;
            }
        }

        return $arusList;
    }

    /**
     * Arus D/K per akun untuk SEKUMPULAN akun sekaligus — dipakai laporan ber-template (Laba Rugi, Neraca),
     * saldo awal periode Buku Besar, dan Hpp. Hasil: [acc_id => ['debit' => float, 'kredit' => float]],
     * akun tanpa transaksi tetap ada dengan nol. $denganHpp=false dipakai Hpp sendiri (cegah rekursi).
     *
     * = arusPerAkunPerCabang per 900 akun. Tiap panggilan menjalankan semua cabang terkait, jadi kumpulkan
     * akunnya dalam satu panggilan.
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
     * SEMUA baris jurnal satu cabang pada rentang tanggal (inklusif), semua akun. Akun konfigurasi yang belum
     * dipetakan di skacc_confacctxns keluar NULL, barisnya tetap ikut supaya transaksi tidak hilang. Tanpa HPP.
     * Dipakai API SIKEU (App\Http\Controllers\Api\Sikeu\JurnalApiController) dan siklik:cek-invarian.
     */
    public static function barisCabang(array $cabang, string $dari, string $sampai): array
    {
        return DB::select(...self::sqlCabang($cabang, $dari, $sampai));
    }
}
