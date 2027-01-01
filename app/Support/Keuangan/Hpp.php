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
        $mutasiPerProduk = MutasiStok::bersihPerProduk(MutasiStok::JENIS_MEDIS, sprintf('%04d-01-01', $tahun), sprintf('%04d-01-01', $tahun + 1));

        $saldoAwalStokRows = DB::select(
            "select g.product_id, g.hpp_product, g.n, t.sa
               from (select product_id, hpp_product, count(*) n from sktxn_saldoawalstocks where sa_year = ? group by product_id, hpp_product) g
               join (select product_id, sum(sa_stockwh) sa from sktxn_saldoawalstocks where sa_year = ? group by product_id) t on t.product_id = g.product_id",
            [(string) $tahun, (string) $tahun]
        );

        $nilaiStok = 0.0;
        foreach ($saldoAwalStokRows as $row) {
            if ($row->sa === null) {
                continue; // view: SUM saldo awal null → nvl(...,0) = 0 walau ada mutasi
            }
            $nilaiStok += (float) ($row->hpp_product ?? 0) * (float) $row->n * ((float) $row->sa + ($mutasiPerProduk[(string) $row->product_id] ?? 0.0));
        }

        return $nilaiStok;
    }

    /**
     * Baris semu jurnal HPP untuk tahun-tahun yang 1 Desembernya masuk rentang, berbentuk sama dengan baris
     * Jurnal::baris(). Kosong (dan HPP tidak dihitung) bila kolom $sisi-nya bukan akun yang diminta.
     *
     * @return list<object{txn_name:string,txn_acc:string,txn_acc_k:string,shift:string,txn_date:string,txn_d:float,txn_k:float}>
     */
    public static function barisSemu(array $accIdList, string $sisi, string $dari, string $sampai): array
    {
        $akunHpp = Jurnal::akunKonfigurasiId(self::CONF_HPP);
        $akunPersediaan = Jurnal::akunKonfigurasiId(self::CONF_PERSEDIAAN);
        if ($akunHpp === null || $akunPersediaan === null) {
            return [];
        }

        $hppRows = [];
        for ($tahun = (int) substr($dari, 0, 4); $tahun <= (int) substr($sampai, 0, 4); $tahun++) {
            $tanggal = sprintf('%04d-12-01', $tahun);
            if ($tanggal < $dari || $tanggal > $sampai) {
                continue;
            }
            foreach ([[$akunHpp, $akunPersediaan, true], [$akunPersediaan, $akunHpp, false]] as [$akun, $akunLawan, $didebit]) {
                if (! in_array($sisi === Jurnal::SISI_ACCK ? $akunLawan : $akun, $accIdList, true)) {
                    continue;
                }
                $nilaiHpp = self::nilai($tahun);
                $hppRows[] = (object) [
                    'txn_name' => 'HPP',
                    'txn_acc' => $akun,
                    'txn_acc_k' => $akunLawan,
                    'shift' => '1',
                    'txn_date' => "{$tanggal} 00:00:00",
                    'txn_d' => $didebit ? $nilaiHpp : 0.0,
                    'txn_k' => $didebit ? 0.0 : $nilaiHpp,
                ];
            }
        }

        return $hppRows;
    }
}
