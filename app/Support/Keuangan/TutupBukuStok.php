<?php

namespace App\Support\Keuangan;

use Illuminate\Support\Facades\DB;

/**
 * Tutup buku tahunan SALDO STOK ke SKTXN_SALDOAWALSTOCKS / SKTXN_SALDOAWALSTOCKSNON — port sirus-php82
 * (ecba5cbf3), rumus = form Oracle siklik tktxn_pros_001 (PROSES_STOCKWH + UPDATE_HPP_ITEM):
 *
 *   produk yang ikut : SEMUA produk master (aktif maupun tidak)
 *   SA_STOCKWH (T+1) = SA_STOCKWH (T) + Σ qty_d − Σ qty_k tahun T   (MutasiStok: tabel transaksi langsung,
 *                      rumus view skview_iostockwhs / skview_iostockwhsnon)
 *   HPP_PRODUCT      = harga beli master (cost_price) SAAT tutup buku dijalankan. Batal lalu proses ulang =
 *                      memakai harga master terbaru (dipakai Hpp::nilaiStokAkhir tahun T+1). Tabel non-medis tidak punya kolom HPP.
 * Siklik hanya punya stok gudang (tak ada kolom SA_STOCKAPT seperti sirus).
 * Kelas ini hanya menghitung; menulis & membatalkan lewat TutupBukuTahunan.
 * Kolom beda tipe: SA_YEAR medis VARCHAR2(5) / non-medis VARCHAR2(4); PRODUCT_ID medis VARCHAR2 / non-medis NUMBER.
 */
final class TutupBukuStok
{
    public const JENIS_MEDIS = 'medis';

    public const JENIS_NON_MEDIS = 'non-medis';

    private const TABEL = [
        self::JENIS_MEDIS => [
            'saldoAwal' => 'sktxn_saldoawalstocks',
            'produk' => 'skmst_products',
            'mutasi' => MutasiStok::JENIS_MEDIS,
            'punyaKolomHpp' => true,
        ],
        self::JENIS_NON_MEDIS => [
            'saldoAwal' => 'sktxn_saldoawalstocksnon',
            'produk' => 'skmst_productnons',
            'mutasi' => MutasiStok::JENIS_NON_MEDIS,
            'punyaKolomHpp' => false,
        ],
    ];

    private static function tabelStok(string $jenis): array
    {
        return self::TABEL[$jenis] ?? throw new \InvalidArgumentException("Jenis tidak dikenal: {$jenis}");
    }

    /**
     * Stok awal T+1 hasil hitungan mutasi tahun T.
     *
     * @return array<int, array{productId: string, namaProduk: string, aktif: bool, stokGudangAwal: float, masuk: float, keluar: float,
     *   mutasiGudang: float, stokGudangHitung: float, hpp: float}>
     */
    public static function hitungStokAwalBerikutnya(string $jenis, int $tahun): array
    {
        $tabelStok = self::tabelStok($jenis);
        $tahunDitutup = (string) $tahun;
        $tahunBerikutnya = (string) ($tahun + 1);

        // Mutasi tahun T dari tabel transaksi langsung (pengganti view SKVIEW_IOSTOCKWHS[NON], 2026-12-02).
        $mutasiPerProduk = MutasiStok::perProduk($tabelStok['mutasi'], "{$tahunDitutup}-01-01", "{$tahunBerikutnya}-01-01");

        $stokAwalPerProduk = DB::table($tabelStok['saldoAwal'])->where('sa_year', $tahunDitutup)->get(['product_id', 'sa_stockwh'])->keyBy(fn ($row) => (string) $row->product_id);

        return DB::table($tabelStok['produk'])->orderBy('product_name')
            ->get(['product_id', 'product_name', 'cost_price', 'active_status'])
            ->map(function ($rowProduk) use ($stokAwalPerProduk, $mutasiPerProduk) {
                $productId = (string) $rowProduk->product_id;
                $rowStokAwal = $stokAwalPerProduk[$productId] ?? null;
                $stokGudangAwal = (float) ($rowStokAwal->sa_stockwh ?? 0);
                $masuk = (float) ($mutasiPerProduk[$productId]['masuk'] ?? 0);
                $keluar = (float) ($mutasiPerProduk[$productId]['keluar'] ?? 0);
                $mutasiGudang = $masuk - $keluar;
                $stokGudangHitung = $stokGudangAwal + $mutasiGudang;

                return [
                    'productId' => $productId,
                    'namaProduk' => (string) ($rowProduk->product_name ?? ''),
                    'aktif' => (string) ($rowProduk->active_status ?? '') === '1',
                    'stokGudangAwal' => $stokGudangAwal,
                    'masuk' => $masuk,
                    'keluar' => $keluar,
                    'mutasiGudang' => $mutasiGudang,
                    'stokGudangHitung' => $stokGudangHitung,
                    'hpp' => (float) ($rowProduk->cost_price ?? 0),   // harga master sekarang
                ];
            })->all();
    }

    /**
     * Baris saldo awal stok tahun T+1 dari hitungStokAwalBerikutnya() tahun T (murni, tanpa DB).
     *
     * @return list<array<string, mixed>>
     */
    public static function barisSaldoAwal(string $jenis, array $stokProdukRows, int $tahun): array
    {
        $punyaKolomHpp = self::tabelStok($jenis)['punyaKolomHpp'];

        return array_map(fn ($row) => [
            'sa_year' => (string) ($tahun + 1),
            'product_id' => $row['productId'],
            'sa_stockwh' => $row['stokGudangHitung'],
        ] + ($punyaKolomHpp ? ['hpp_product' => $row['hpp']] : []), array_values($stokProdukRows));
    }
}
