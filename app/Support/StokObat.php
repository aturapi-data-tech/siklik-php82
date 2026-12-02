<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Saldo stok obat (satu lokasi gudang/apotek klinik) — rumus sama dengan layar Kartu Stok:
 * saldo awal tahun (SKTXN_SALDOAWALSTOCKS.sa_stockwh) + masuk − keluar tahun itu (SKVIEW_IOSTOCKWHS).
 *
 * Pemakaian obat RJ (SKTXN_RJOBATS) sudah ikut terhitung keluar di view, jadi saldo = sisa sekarang.
 * Angka bisa minus bila stock opname / saldo awal belum lengkap — tampilkan apa adanya, jangan dipaksa 0.
 */
final class StokObat
{
    public static function saldo(string $productId, ?int $tahun = null): float
    {
        $tahun = (string) ($tahun ?? now()->year);

        $awal = (float) DB::table('sktxn_saldoawalstocks')
            ->where('product_id', $productId)
            ->where('sa_year', $tahun)
            ->sum('sa_stockwh');

        $mutasi = DB::table('skview_iostockwhs')
            ->where('product_id', $productId)
            ->whereRaw("TO_CHAR(txn_date,'YYYY') = ?", [$tahun])
            ->selectRaw('NVL(SUM(qty_d),0) as masuk, NVL(SUM(qty_k),0) as keluar')
            ->first();

        return $awal + (float) ($mutasi->masuk ?? 0) - (float) ($mutasi->keluar ?? 0);
    }

    /** Angka stok untuk tampilan: tanpa desimal nol (12 / 2,5). */
    public static function tampil(float $saldo): string
    {
        return rtrim(rtrim(number_format($saldo, 2, ',', '.'), '0'), ',');
    }
}
