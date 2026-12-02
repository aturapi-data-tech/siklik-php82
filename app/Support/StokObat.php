<?php

namespace App\Support;

use App\Support\Keuangan\MutasiStok;
use Illuminate\Support\Facades\DB;

/**
 * Saldo stok obat (satu lokasi gudang/apotek klinik) — rumus sama dengan layar Kartu Stok:
 * saldo awal tahun (SKTXN_SALDOAWALSTOCKS.sa_stockwh) + masuk − keluar tahun itu (MutasiStok, tabel langsung).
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

        // Mutasi tahun itu dari tabel transaksi langsung (pengganti view SKVIEW_IOSTOCKWHS, 2026-12-02).
        $mutasi = MutasiStok::perProduk(MutasiStok::JENIS_MEDIS, "{$tahun}-01-01", ((int) $tahun + 1) . '-01-01', [$productId])[$productId]
            ?? ['masuk' => 0.0, 'keluar' => 0.0];

        return $awal + $mutasi['masuk'] - $mutasi['keluar'];
    }

    /** Angka stok untuk tampilan: tanpa desimal nol (12 / 2,5). */
    public static function tampil(float $saldo): string
    {
        return rtrim(rtrim(number_format($saldo, 2, ',', '.'), '0'), ',');
    }
}
