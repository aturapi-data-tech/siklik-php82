<?php

namespace App\Support\Keuangan;

use Illuminate\Support\Facades\DB;

/**
 * Tutup buku tahunan SALDO STOK ke SKTXN_SALDOAWALSTOCKS / SKTXN_SALDOAWALSTOCKSNON — port sirus-php82
 * (ecba5cbf3), rumus = form Oracle siklik tktxn_pros_001 (PROSES_STOCKWH + UPDATE_HPP_ITEM):
 *
 *   produk yang ikut : SEMUA produk master (aktif maupun tidak)
 *   SA_STOCKWH (T+1) = SA_STOCKWH (T) + Σ qty_d − Σ qty_k tahun T   (skview_iostockwhs / skview_iostockwhsnon)
 *   HPP_PRODUCT      = harga beli master (cost_price) SAAT tutup buku dijalankan — hanya untuk baris BARU;
 *                      baris yang sudah ada dipertahankan HPP-nya (Forms menawarkan menimpa HPP semua baris).
 *                      Tabel non-medis tidak punya kolom HPP.
 * Siklik hanya punya stok gudang (tak ada kolom SA_STOCKAPT seperti sirus).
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
            'mutasi' => 'skview_iostockwhs',
            'hpp' => true,
        ],
        self::JENIS_NON_MEDIS => [
            'saldoAwal' => 'sktxn_saldoawalstocksnon',
            'produk' => 'skmst_productnons',
            'mutasi' => 'skview_iostockwhsnon',
            'hpp' => false,
        ],
    ];

    private static function tabel(string $jenis): array
    {
        return self::TABEL[$jenis] ?? throw new \InvalidArgumentException("Jenis tidak dikenal: {$jenis}");
    }

    /**
     * @return array<int, array{productId: string, nama: string, aktif: bool, whAwal: float, whMutasi: float,
     *   whBaru: float, hpp: float, ada: bool, whLama: ?float, status: string}>
     */
    public static function pratinjau(string $jenis, int $tahun): array
    {
        $tabel = self::tabel($jenis);
        $thn = (string) $tahun;
        $berikut = (string) ($tahun + 1);

        $mutasi = collect(DB::select(
            "SELECT product_id, SUM(NVL(qty_d,0)) - SUM(NVL(qty_k,0)) AS m FROM {$tabel['mutasi']}
              WHERE txn_date >= TO_DATE(?,'YYYY-MM-DD') AND txn_date < TO_DATE(?,'YYYY-MM-DD')
              GROUP BY product_id", ["{$thn}-01-01", "{$berikut}-01-01"]))
            ->mapWithKeys(fn ($r) => [(string) $r->product_id => (float) $r->m]);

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
                $whMutasi = (float) ($mutasi[$id] ?? 0);
                $whBaru = $whAwal + $whMutasi;

                return [
                    'productId' => $id,
                    'nama' => (string) ($produk->product_name ?? ''),
                    'aktif' => (string) ($produk->active_status ?? '') === '1',
                    'whAwal' => $whAwal,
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
     * Tulis saldo awal stok T+1: baris baru dibuat (HPP = harga master sekarang); baris beda diperbarui
     * qty-nya saja (HPP tetap) bila $timpa; baris sama dilewati.
     *
     * @return array{tahunBaru: string, dibuat: int, diubah: int, sama: int, dilewati: int, sebelum: array<string, ?float>}
     */
    public static function proses(string $jenis, int $tahun, bool $timpa): array
    {
        $tabel = self::tabel($jenis);
        $berikut = (string) ($tahun + 1);
        $barisList = self::pratinjau($jenis, $tahun);

        return DB::transaction(function () use ($tabel, $barisList, $berikut, $timpa) {
            DB::table($tabel['saldoAwal'])->where('sa_year', $berikut)->lockForUpdate()->get(['product_id']);

            $dibuat = $diubah = $sama = $dilewati = 0;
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
                if (! $timpa) {
                    $dilewati++;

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

            return ['tahunBaru' => $berikut, 'dibuat' => $dibuat, 'diubah' => $diubah, 'sama' => $sama, 'dilewati' => $dilewati, 'sebelum' => $sebelum];
        });
    }
}
