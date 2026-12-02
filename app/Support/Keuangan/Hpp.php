<?php

namespace App\Support\Keuangan;

use Illuminate\Support\Facades\DB;

/**
 * Harga Pokok Penjualan tahunan — padanan view SKVIEW_HPPES + cabang HPP di SKVIEW_ACCOUNTS_LABARUGI,
 * dihitung di PHP supaya tidak bergantung pada SKVIEW_ACCOUNTS (hasil tak stabil di Oracle 10.2).
 *
 * Rumus (sama dengan view HPPES):
 *   HPP(tahun) = saldo awal persediaan (sktxn_saldoawalakuns akun conf:2, D − K)
 *              + arus persediaan tahun itu (Jurnal, akun conf:2, D − K, TANPA cabang HPP)
 *              − Σ hpp_product × stockwh_akhir (padanan SKVIEW_SALDOAKHIRSTOCKS tahun itu, lihat nilaiStokAkhir)
 * Dijurnalkan 1 Desember tahun itu: akun HPP (conf:9) debit, persediaan (conf:2) kredit — plus baris cermin.
 *
 * Catatan data: stock opname yang belum rutin dan saldo awal yang belum lengkap membuat HPP bisa
 * menyimpang jauh (lihat memori proyek "Data integrity keuangan"); laporan menampilkan rumusnya
 * dan halaman Laba Rugi memberi opsi override manual bila diperlukan.
 */
final class Hpp
{
    public const CONF_PERSEDIAAN = '2';

    public const CONF_HPP = '9';

    private static array $cache = [];

    public static function nilai(int $tahun): float
    {
        return self::rincian($tahun)['hpp'];
    }

    /**
     * Kewajaran HPP: stok akhir tidak boleh melebihi saldo awal + arus persediaan (HPP negatif berarti
     * data stock opname / hpp_product rusak). Halaman memakai ini untuk mengganti HPP dengan 0 + override manual.
     */
    public static function wajar(int $tahun): bool
    {
        return self::nilai($tahun) >= 0;
    }

    /**
     * Rincian komponen rumus untuk ditampilkan di laporan. Dihitung sekali per tahun per proses —
     * nilai() & rincian() berbagi hasil (SKVIEW_SALDOAKHIRSTOCKS ±150 ms, dulu dihitung dua kali per halaman).
     */
    public static function rincian(int $tahun): array
    {
        if (isset(self::$cache[$tahun])) {
            return self::$cache[$tahun];
        }

        $akunPersediaan = Jurnal::akunKonfigurasiId(self::CONF_PERSEDIAAN);
        if ($akunPersediaan === null) {
            return self::$cache[$tahun] = ['akunPersediaan' => null, 'saldoAwal' => 0.0, 'arus' => 0.0, 'stokAkhir' => 0.0, 'hpp' => 0.0];
        }

        $saldoAwal = Jurnal::saldoAwalPerAkun([$akunPersediaan], $tahun)[$akunPersediaan];
        $arus = Jurnal::arusPerAkun([$akunPersediaan], sprintf('%04d-01-01', $tahun), sprintf('%04d-12-31', $tahun), false)[$akunPersediaan];
        $stokAkhir = self::nilaiStokAkhir($tahun);
        $saldoAwalBersih = $saldoAwal['debit'] - $saldoAwal['kredit'];
        $arusBersih = $arus['debit'] - $arus['kredit'];

        return self::$cache[$tahun] = [
            'akunPersediaan' => $akunPersediaan,
            'saldoAwal' => $saldoAwalBersih,
            'arus' => $arusBersih,
            'stokAkhir' => $stokAkhir,
            'hpp' => $saldoAwalBersih + $arusBersih - $stokAkhir,
        ];
    }

    /**
     * Σ hpp_product × stockwh_akhir tahun itu — padanan persis SKVIEW_SALDOAKHIRSTOCKS (diverifikasi sama sampai
     * rupiah untuk 2024–2026), tapi tanpa subquery berkorelasi per produk & to_char(txn_date) yang tak bisa memakai
     * index: ±110–150 ms → ±20–30 ms. Faktor n meniru view: baris saldo awal kembar (produk+hpp sama) ikut
     * menggandakan saldonya, dan produk tanpa saldo awal (SUM null) bernilai 0 walau ada mutasi.
     */
    private static function nilaiStokAkhir(int $tahun): float
    {
        // Mutasi tahun itu dari tabel transaksi langsung (MutasiStok, pengganti view SKVIEW_IOSTOCKWHS, 2026-12-02).
        $mutasi = MutasiStok::bersihPerProduk(MutasiStok::JENIS_MEDIS, sprintf('%04d-01-01', $tahun), sprintf('%04d-01-01', $tahun + 1));

        $baris = DB::select(
            "select g.product_id, g.hpp_product, g.n, t.sa
               from (select product_id, hpp_product, count(*) n from sktxn_saldoawalstocks where sa_year = ? group by product_id, hpp_product) g
               join (select product_id, sum(sa_stockwh) sa from sktxn_saldoawalstocks where sa_year = ? group by product_id) t on t.product_id = g.product_id",
            [(string) $tahun, (string) $tahun]
        );

        $nilai = 0.0;
        foreach ($baris as $b) {
            if ($b->sa === null) {
                continue; // view: SUM saldo awal null → nvl(...,0) = 0 walau ada mutasi
            }
            $nilai += (float) ($b->hpp_product ?? 0) * (float) $b->n * ((float) $b->sa + ($mutasi[(string) $b->product_id] ?? 0.0));
        }

        return $nilai;
    }

    /**
     * Cabang semu jurnal HPP (`from dual`) untuk tahun-tahun yang 1 Desembernya masuk rentang.
     * Mengembalikan list [sql, bindings]; kosong bila akun HPP/persediaan tidak diminta.
     *
     * @return list<array{0:string,1:array}>
     */
    public static function cabangSemu(array $accIds, string $sisi, string $dari, string $sampai): array
    {
        $akunHpp = Jurnal::akunKonfigurasiId(self::CONF_HPP);
        $akunPersediaan = Jurnal::akunKonfigurasiId(self::CONF_PERSEDIAAN);
        if ($akunHpp === null || $akunPersediaan === null) {
            return [];
        }

        $pasangan = [
            // [akun, akunLawan, debit?, kredit?]
            [$akunHpp, $akunPersediaan, true, false],
            [$akunPersediaan, $akunHpp, false, true],
        ];

        $hasil = [];
        for ($tahun = (int) substr($dari, 0, 4); $tahun <= (int) substr($sampai, 0, 4); $tahun++) {
            $tanggal = sprintf('%04d-12-01', $tahun);
            if ($tanggal < $dari || $tanggal > $sampai) {
                continue;
            }
            $nilai = null;
            foreach ($pasangan as [$akun, $lawan, $debit, $kredit]) {
                $akunSisi = $sisi === Jurnal::SISI_ACCK ? $lawan : $akun;
                if (! in_array($akunSisi, $accIds, true)) {
                    continue;
                }
                $nilai ??= self::nilai($tahun);
                $hasil[] = [
                    // to_number(?): driver oci8 mem-bind semua placeholder sebagai VARCHAR2; tanpa cast, UNION ALL
                    // dengan cabang lain yang txn_d/txn_k-nya NUMBER melempar ORA-01790.
                    "select 'HPP' txn_name, ? txn_acc, ? txn_acc_k, '1' shift, TO_DATE(?,'YYYY-MM-DD') txn_date, to_number(?) txn_d, to_number(?) txn_k from dual",
                    [$akun, $lawan, $tanggal, $debit ? $nilai : 0, $kredit ? $nilai : 0],
                ];
            }
        }

        return $hasil;
    }
}
