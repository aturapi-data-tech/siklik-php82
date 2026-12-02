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
 *   HPP_PRODUCT      = harga beli master (cost_price) SAAT tutup buku dijalankan — hanya untuk baris BARU;
 *                      baris yang sudah ada dipertahankan HPP-nya (Forms menawarkan menimpa HPP semua baris).
 *                      Tabel non-medis tidak punya kolom HPP.
 * Siklik hanya punya stok gudang (tak ada kolom SA_STOCKAPT seperti sirus).
 * Proses SELALU menulis saldo akhir T sebagai saldo awal T+1 (baris yang sudah ada diganti, angka lama dicatat
 * di log) — keputusan user 2026-12-02: tampilan cukup Saldo Awal · Masuk · Keluar · Saldo Akhir, tanpa pilihan timpa.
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
     *   whMutasi: float, whBaru: float, hpp: float, ada: bool, whLama: ?float, status: string}>
     */
    public static function pratinjau(string $jenis, int $tahun): array
    {
        $tabel = self::tabel($jenis);
        $thn = (string) $tahun;
        $berikut = (string) ($tahun + 1);

        // Mutasi tahun T dari tabel transaksi langsung (pengganti view SKVIEW_IOSTOCKWHS[NON], 2026-12-02).
        $mutasi = MutasiStok::perProduk($tabel['mutasi'], "{$thn}-01-01", "{$berikut}-01-01");

        $kolomSaldo = $tabel['hpp'] ? ['product_id', 'sa_stockwh', 'hpp_product'] : ['product_id', 'sa_stockwh'];
        $awal = DB::table($tabel['saldoAwal'])->where('sa_year', $thn)->get($kolomSaldo)->keyBy(fn ($r) => (string) $r->product_id);
        $tersimpan = DB::table($tabel['saldoAwal'])->where('sa_year', $berikut)->get($kolomSaldo)->keyBy(fn ($r) => (string) $r->product_id);

        return DB::table($tabel['produk'])->orderBy('product_name')
            ->get(['product_id', 'product_name', 'cost_price', 'active_status'])
            ->map(function ($produk) use ($awal, $tersimpan, $mutasi, $tabel) {
                $id = (string) $produk->product_id;
                $saldoAwal = $awal[$id] ?? null;
                $simpan = $tersimpan[$id] ?? null;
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
                    // baris ada → HPP snapshot dipertahankan; baris baru → harga master sekarang
                    'hpp' => (float) ($simpan !== null && $tabel['hpp'] ? ($simpan->hpp_product ?? 0) : ($produk->cost_price ?? 0)),
                    'ada' => $simpan !== null,
                    'whLama' => $simpan !== null ? (float) $simpan->sa_stockwh : null,
                    'status' => $simpan === null ? 'baru' : (self::sama((float) $simpan->sa_stockwh, $whBaru) ? 'sama' : 'beda'),
                ];
            })->all();
    }

    public static function sama(?float $a, ?float $b): bool
    {
        return $a !== null && $b !== null && abs($a - $b) < 0.001;
    }

    /**
     * Tulis saldo akhir T sebagai saldo awal stok T+1: baris baru dibuat (HPP = harga master sekarang); baris yang
     * sudah ada diganti qty-nya (HPP tetap); baris yang angkanya sudah sama tidak disentuh.
     *
     * @return array{tahunBaru: string, dibuat: int, diubah: int, sama: int, sebelum: array<string, ?float>}
     */
    public static function proses(string $jenis, int $tahun): array
    {
        $tabel = self::tabel($jenis);
        $berikut = (string) ($tahun + 1);
        $barisList = self::pratinjau($jenis, $tahun);

        return DB::transaction(function () use ($tabel, $barisList, $berikut) {
            DB::table($tabel['saldoAwal'])->where('sa_year', $berikut)->lockForUpdate()->get(['product_id']);

            $dibuat = $diubah = $sama = 0;
            $sebelum = [];
            $sisipan = [];
            foreach ($barisList as $baris) {
                if ($baris['status'] === 'sama') {
                    $sama++;

                    continue;
                }
                if ($baris['status'] === 'baru') {
                    $sisipan[] = ['sa_year' => $berikut, 'product_id' => $baris['productId'], 'sa_stockwh' => $baris['whBaru']]
                        + ($tabel['hpp'] ? ['hpp_product' => $baris['hpp']] : []);
                    $dibuat++;

                    continue;
                }
                $sebelum[$baris['productId']] = $baris['whLama'];
                DB::table($tabel['saldoAwal'])->where('sa_year', $berikut)->where('product_id', $baris['productId'])
                    ->update(['sa_stockwh' => $baris['whBaru']]);
                $diubah++;
            }

            foreach (array_chunk($sisipan, 200) as $potongan) {
                DB::table($tabel['saldoAwal'])->insert($potongan);
            }

            return ['tahunBaru' => $berikut, 'dibuat' => $dibuat, 'diubah' => $diubah, 'sama' => $sama, 'sebelum' => $sebelum];
        });
    }
}
