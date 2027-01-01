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
            'hpp' => true,
        ],
        self::JENIS_NON_MEDIS => [
            'saldoAwal' => 'sktxn_saldoawalstocksnon',
            'produk' => 'skmst_productnons',
            'mutasi' => MutasiStok::JENIS_NON_MEDIS,
            'hpp' => false,
        ],
    ];

    private static function tabel(string $jenis): array
    {
        return self::TABEL[$jenis] ?? throw new \InvalidArgumentException("Jenis tidak dikenal: {$jenis}");
    }

    /**
     * @return array<int, array{productId: string, nama: string, aktif: bool, whAwal: float, masuk: float, keluar: float,
     *   whMutasi: float, whBaru: float, hpp: float}>
     */
    public static function pratinjau(string $jenis, int $tahun): array
    {
        $tabel = self::tabel($jenis);
        $thn = (string) $tahun;
        $berikut = (string) ($tahun + 1);

        // Mutasi tahun T dari tabel transaksi langsung (pengganti view SKVIEW_IOSTOCKWHS[NON], 2026-12-02).
        $mutasi = MutasiStok::perProduk($tabel['mutasi'], "{$thn}-01-01", "{$berikut}-01-01");

        $awal = DB::table($tabel['saldoAwal'])->where('sa_year', $thn)->get(['product_id', 'sa_stockwh'])->keyBy(fn ($r) => (string) $r->product_id);

        return DB::table($tabel['produk'])->orderBy('product_name')
            ->get(['product_id', 'product_name', 'cost_price', 'active_status'])
            ->map(function ($produk) use ($awal, $mutasi) {
                $id = (string) $produk->product_id;
                $saldoAwal = $awal[$id] ?? null;
                $whAwal = (float) ($saldoAwal->sa_stockwh ?? 0);
                $masuk = (float) ($mutasi[$id]['masuk'] ?? 0);
                $keluar = (float) ($mutasi[$id]['keluar'] ?? 0);
                $whMutasi = $masuk - $keluar;
                $whBaru = $whAwal + $whMutasi;

                return [
                    'productId' => $id,
                    'nama' => (string) ($produk->product_name ?? ''),
                    'aktif' => (string) ($produk->active_status ?? '') === '1',
                    'whAwal' => $whAwal,
                    'masuk' => $masuk,
                    'keluar' => $keluar,
                    'whMutasi' => $whMutasi,
                    'whBaru' => $whBaru,
                    'hpp' => (float) ($produk->cost_price ?? 0),   // harga master sekarang
                ];
            })->all();
    }

    /**
     * Baris saldo awal stok tahun T+1 dari pratinjau tahun T (murni, tanpa DB).
     *
     * @return list<array<string, mixed>>
     */
    public static function barisSaldoAwal(string $jenis, array $pratinjau, int $tahun): array
    {
        $denganHpp = self::tabel($jenis)['hpp'];

        return array_map(fn ($baris) => [
            'sa_year' => (string) ($tahun + 1),
            'product_id' => $baris['productId'],
            'sa_stockwh' => $baris['whBaru'],
        ] + ($denganHpp ? ['hpp_product' => $baris['hpp']] : []), array_values($pratinjau));
    }
}
