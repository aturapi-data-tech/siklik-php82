<?php

namespace App\Support\Keuangan;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mutasi stok gudang dibaca LANGSUNG dari tabel transaksi — pengganti view SKVIEW_IOSTOCKWHS (medis) /
 * SKVIEW_IOSTOCKWHSNON (non-medis) untuk HPP, tutup buku, Kartu Stock, dan saldo stok obat (2026-12-02).
 *
 * Rumus = isi view, satu cabang per sumber:
 *   medis     : RCV  SKTXN_RCVHDRS×RCVDTLS  rcv_status bukan A/F  → masuk qty   (tanggal rcv_date)
 *               SLS  SKTXN_SLSHDRS×SLSDTLS  sls_status H/L         → keluar qty  (sls_date)
 *               RJ   SKTXN_RJHDRS×RJOBATS   rj_status  = 'L'       → keluar qty  (rj_date)
 *               Sejak 2026-12-02 SLS & RJ memakai daftar status POSITIF (pola sirus TKVIEW_IOSTOCKAPTS
 *               `rj_status='L'`; SLS H/L = sama dengan jurnal penjualan), bukan "bukan A/F" seperti view lama:
 *               status lain (mis. 'I' Rujuk) tak ikut mengurangi stok. Data saat ini hanya A/L/F → angka tak
 *               berubah. RJ baru 'L' saat kasir memposting pembayaran; kunjungan yang menggantung di 'A'
 *               (obat sudah ada) belum mengurangi stok — dipantau siklik:cek-invarian S2.
 *               SO   SKTXN_SOWHS                                   → masuk so_d / keluar so_k (so_date)
 *               semua cabang inner join SKMST_PRODUCTS seperti view (produk tanpa master tidak ikut);
 *               RCV/SLS/RJ satu baris per (produk, dokumen) seperti GROUP BY view.
 *   non-medis : RCV  SKTXN_RCVHDRNONS×RCVDTLNONS  rcv_status bukan A/F → masuk qty (per baris detail)
 *               Seragam dengan medis sejak 2026-12-02 (keputusan user): hanya nota yang SUDAH DIPOSTING (H/L).
 *               View lama SKVIEW_IOSTOCKWHSNON ikut menghitung Daftar Tunggu (A) — view ikut diperbaiki
 *               (database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 2)).
 *               KLR  SKTXN_KELUARHDRNONS×KELUARDTLNONS keluar_status 'L' → keluar qty (pengeluaran ke ruangan,
 *               2026-12-02; view lama tidak mengenalnya).
 *               SO   SKTXN_SOWHSNON → masuk so_d / keluar so_k
 *
 * Tiap cabang dijalankan sebagai query tersendiri lalu digabung di PHP — TIDAK memakai UNION ALL
 * (wrong result Oracle 10.2.0.1, lihat TutupBukuAkun).
 */
final class MutasiStok
{
    public const JENIS_MEDIS = 'medis';

    public const JENIS_NON_MEDIS = 'non-medis';

    /**
     * Definisi cabang: from/where (alias produk = p, tanggal = tgl, nomor = no), kolom masuk/keluar per baris,
     * dan apakah view mengelompokkan per dokumen.
     *
     * @return list<array{status:string, from:string, where:string, produk:string, tgl:string, no:string,
     *   masuk:string, keluar:string, grup:bool}>
     */
    private static function cabang(string $jenis): array
    {
        return match ($jenis) {
            self::JENIS_MEDIS => [
                ['status' => 'RCV', 'from' => 'sktxn_rcvhdrs a, sktxn_rcvdtls b, skmst_products c',
                    'where' => "a.rcv_no = b.rcv_no AND b.product_id = c.product_id AND a.rcv_status NOT IN ('A','F')",
                    'produk' => 'b.product_id', 'tgl' => 'a.rcv_date', 'no' => 'a.rcv_no',
                    'masuk' => 'NVL(b.qty,0)', 'keluar' => '0', 'grup' => true],
                ['status' => 'SLS', 'from' => 'sktxn_slshdrs a, sktxn_slsdtls b, skmst_products c',
                    'where' => "a.sls_no = b.sls_no AND b.product_id = c.product_id AND a.sls_status IN ('H','L')",
                    'produk' => 'b.product_id', 'tgl' => 'a.sls_date', 'no' => 'a.sls_no',
                    'masuk' => '0', 'keluar' => 'NVL(b.qty,0)', 'grup' => true],
                ['status' => 'RJ', 'from' => 'sktxn_rjhdrs a, sktxn_rjobats b, skmst_products c',
                    'where' => "a.rj_no = b.rj_no AND b.product_id = c.product_id AND a.rj_status = 'L'",
                    'produk' => 'b.product_id', 'tgl' => 'a.rj_date', 'no' => 'a.rj_no',
                    'masuk' => '0', 'keluar' => 'NVL(b.qty,0)', 'grup' => true],
                ['status' => 'SO', 'from' => 'sktxn_sowhs s, skmst_products c',
                    'where' => 's.product_id = c.product_id',
                    'produk' => 's.product_id', 'tgl' => 's.so_date', 'no' => 's.so_no',
                    'masuk' => 'NVL(s.so_d,0)', 'keluar' => 'NVL(s.so_k,0)', 'grup' => false],
            ],
            self::JENIS_NON_MEDIS => [
                ['status' => 'RCV', 'from' => 'sktxn_rcvdtlnons d, sktxn_rcvhdrnons h',
                    'where' => "h.rcv_no = d.rcv_no AND h.rcv_status NOT IN ('A','F')",
                    'produk' => 'd.product_id', 'tgl' => 'h.rcv_date', 'no' => 'h.rcv_no',
                    'masuk' => 'NVL(d.qty,0)', 'keluar' => '0', 'grup' => false],
                // Pengeluaran ke ruangan (2026-12-02, database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 4f)).
                ['status' => 'KLR', 'from' => 'sktxn_keluardtlnons d, sktxn_keluarhdrnons h',
                    'where' => "h.keluar_no = d.keluar_no AND h.keluar_status = 'L'",
                    'produk' => 'd.product_id', 'tgl' => 'h.keluar_date', 'no' => 'h.keluar_no',
                    'masuk' => '0', 'keluar' => 'NVL(d.qty,0)', 'grup' => false],
                ['status' => 'SO', 'from' => 'sktxn_sowhsnon s', 'where' => '1 = 1',
                    'produk' => 's.product_id', 'tgl' => 's.so_date', 'no' => 's.so_no',
                    'masuk' => 'NVL(s.so_d,0)', 'keluar' => 'NVL(s.so_k,0)', 'grup' => false],
            ],
            default => throw new \InvalidArgumentException("Jenis mutasi stok tidak dikenal: {$jenis}"),
        };
    }

    /**
     * Total masuk & keluar per produk dalam rentang [$dari, $sampai) ('YYYY-MM-DD').
     * $productIds = null → semua produk; array → hanya produk itu (dipecah per 900 untuk batas IN Oracle).
     *
     * @return array<string, array{masuk: float, keluar: float}>
     */
    public static function perProduk(string $jenis, string $dari, string $sampai, ?array $productIds = null): array
    {
        $hasil = [];
        $kelompok = $productIds === null ? [null] : array_chunk(array_values(array_unique(array_map('strval', $productIds))), 900);

        foreach (self::cabang($jenis) as $c) {
            foreach ($kelompok as $ids) {
                if ($ids === []) {
                    continue;
                }
                $saring = $ids === null ? '' : " AND {$c['produk']} IN (" . implode(',', array_fill(0, count($ids), '?')) . ')';
                $baris = DB::select(
                    "SELECT {$c['produk']} AS product_id, SUM({$c['masuk']}) AS masuk, SUM({$c['keluar']}) AS keluar
                       FROM {$c['from']}
                      WHERE {$c['where']}
                        AND {$c['tgl']} >= TO_DATE(?,'YYYY-MM-DD') AND {$c['tgl']} < TO_DATE(?,'YYYY-MM-DD'){$saring}
                      GROUP BY {$c['produk']}",
                    array_merge([$dari, $sampai], $ids ?? [])
                );
                foreach ($baris as $b) {
                    $id = (string) $b->product_id;
                    $hasil[$id]['masuk'] = ($hasil[$id]['masuk'] ?? 0.0) + (float) $b->masuk;
                    $hasil[$id]['keluar'] = ($hasil[$id]['keluar'] ?? 0.0) + (float) $b->keluar;
                }
            }
        }

        return $hasil;
    }

    /**
     * Mutasi bersih (masuk − keluar) per produk.
     *
     * @return array<string, float>
     */
    public static function bersihPerProduk(string $jenis, string $dari, string $sampai, ?array $productIds = null): array
    {
        return array_map(fn (array $m) => $m['masuk'] - $m['keluar'], self::perProduk($jenis, $dari, $sampai, $productIds));
    }

    /**
     * Saldo stok SEKARANG per produk (rumus Kartu Stock): saldo awal tahun berjalan + mutasi 1 Januari s/d hari ini.
     *
     * @param  list<string|int>  $productIds
     * @return array<string, float>
     */
    public static function saldoSekarang(string $jenis, array $productIds): array
    {
        $ids = array_values(array_unique(array_map('strval', $productIds)));
        if ($ids === []) {
            return [];
        }
        $tahun = (string) now()->year;
        $tabelAwal = $jenis === self::JENIS_NON_MEDIS ? 'sktxn_saldoawalstocksnon' : 'sktxn_saldoawalstocks';
        $awal = DB::table($tabelAwal)->where('sa_year', $tahun)->whereIn('product_id', $ids)
            ->pluck('sa_stockwh', 'product_id')->mapWithKeys(fn ($v, $k) => [(string) $k => (float) $v]);
        $mutasi = self::bersihPerProduk($jenis, "{$tahun}-01-01", now()->addDay()->toDateString(), $ids);

        $hasil = [];
        foreach ($ids as $id) {
            $hasil[$id] = (float) ($awal[$id] ?? 0) + (float) ($mutasi[$id] ?? 0);
        }

        return $hasil;
    }

    /**
     * Riwayat mutasi satu produk (baris sama dengan view), urut tanggal lalu nomor.
     *
     * @return Collection<int, object{txn_date: string, txn_date_display: string, txn_no: string, txn_status: string,
     *   qty_d: float, qty_k: float}>
     */
    public static function riwayat(string $jenis, string $productId, string $dari, string $sampai): Collection
    {
        $baris = collect();
        foreach (self::cabang($jenis) as $c) {
            $masuk = $c['grup'] ? "SUM({$c['masuk']})" : $c['masuk'];
            $keluar = $c['grup'] ? "SUM({$c['keluar']})" : $c['keluar'];
            $grup = $c['grup'] ? " GROUP BY {$c['tgl']}, {$c['no']}" : '';
            $baris = $baris->concat(DB::select(
                "SELECT TO_CHAR({$c['tgl']},'YYYY-MM-DD HH24:MI:SS') AS txn_date,
                        TO_CHAR({$c['tgl']},'dd/mm/yyyy hh24:mi:ss') AS txn_date_display,
                        {$c['no']} AS txn_no, '{$c['status']}' AS txn_status, {$masuk} AS qty_d, {$keluar} AS qty_k
                   FROM {$c['from']}
                  WHERE {$c['where']} AND {$c['produk']} = ?
                    AND {$c['tgl']} >= TO_DATE(?,'YYYY-MM-DD') AND {$c['tgl']} < TO_DATE(?,'YYYY-MM-DD'){$grup}",
                [$productId, $dari, $sampai]
            ));
        }

        $daftar = $baris->map(function ($r) {
            $r->qty_d = (float) $r->qty_d;
            $r->qty_k = (float) $r->qty_k;

            return $r;
        })->all();
        usort($daftar, fn ($a, $b) => [$a->txn_date, (float) $a->txn_no] <=> [$b->txn_date, (float) $b->txn_no]);

        return collect($daftar);
    }
}
