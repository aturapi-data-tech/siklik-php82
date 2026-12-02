<?php

namespace App\Support\Keuangan;

use Illuminate\Support\Facades\DB;

/**
 * Opname Kas — padanan opname stok untuk kas (keputusan user 2026-12-02): petugas mengisi uang fisik hasil hitung,
 * selisihnya dengan saldo sistem dicatat sebagai transaksi Kas TU bertanggal. Saldo awal TIDAK diubah.
 *
 *   fisik > sistem → SKTXN_TUCASHINS  kategori OPNL (SKACC_TUCICOS → 6101 PENDAPATAN LAIN-LAIN)
 *   fisik < sistem → SKTXN_TUCASHOUTS kategori OPNK (SKACC_TUCICOS → 6102 BIAYA LAIN-LAIN)
 *
 * Karena lewat Kas TU (status 'L'), selisih otomatis masuk jurnal (JurnalCabang cabang TU CASH IN/OUT): Saldo Kas,
 * Buku Besar, Laba Rugi & Neraca ikut seimbang. Kategori dibuat database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 4g).
 */
final class OpnameKas
{
    public const TUCICO_LEBIH = 'OPNL';

    public const TUCICO_KURANG = 'OPNK';

    /** Kategori opname sudah ada (skrip SQL sudah dijalankan). */
    public static function siap(): bool
    {
        return DB::table('skacc_tucicos')->whereIn('tucico_id', [self::TUCICO_LEBIH, self::TUCICO_KURANG])->count() === 2;
    }

    /**
     * Saldo sistem kas satu cara bayar saat ini (rumus Saldo Kas, akhir hari ini).
     *
     * @return array{cbId: string, cbDesc: string, accId: string, accDesc: string, dk: string, saldo: float}|null
     */
    public static function kas(string $cbId): ?array
    {
        $kas = DB::table('skacc_carabayars as cb')
            ->leftJoin('skacc_accountses as a', 'a.acc_id', '=', 'cb.acc_id')
            ->where('cb.cb_id', $cbId)
            ->first(['cb.cb_id', 'cb.cb_desc', 'cb.acc_id', 'a.acc_desc', 'a.acc_dk_status']);
        if (! $kas || ! $kas->acc_id) {
            return null;
        }
        $dk = (string) ($kas->acc_dk_status ?: 'D');

        return [
            'cbId' => (string) $kas->cb_id,
            'cbDesc' => (string) ($kas->cb_desc ?? ''),
            'accId' => (string) $kas->acc_id,
            'accDesc' => (string) ($kas->acc_desc ?? ''),
            'dk' => $dk,
            'saldo' => SaldoKas::hitung((string) $kas->acc_id, $dk, now()->toDateString()),
        ];
    }

    /**
     * Catat opname: hitung ulang saldo sistem di server, simpan selisihnya sebagai Kas TU (jam sekarang).
     *
     * @return array{sistem: float, fisik: float, selisih: float, jenis: string, nomor: ?int}
     *   jenis 'sama' (tak ada yang ditulis) | 'lebih' (CI) | 'kurang' (CO)
     */
    public static function catat(string $cbId, float $fisik, string $kasirId, string $catatan = ''): array
    {
        return DB::transaction(function () use ($cbId, $fisik, $kasirId, $catatan) {
            // Kunci baris cara bayar supaya dua opname kas yang sama tidak dihitung bersamaan.
            DB::table('skacc_carabayars')->where('cb_id', $cbId)->lockForUpdate()->first(['cb_id']);
            $kas = self::kas($cbId) ?? throw new \DomainException('Kas tidak ditemukan / belum punya akun.');
            $sistem = round($kas['saldo'], 2);
            $selisih = round($fisik - $sistem, 2);
            if (abs($selisih) < 0.5) {
                return ['sistem' => $sistem, 'fisik' => $fisik, 'selisih' => 0.0, 'jenis' => 'sama', 'nomor' => null];
            }

            $ket = mb_substr(trim('OPNAME KAS: sistem '.number_format($sistem, 0, ',', '.').', fisik '
                .number_format($fisik, 0, ',', '.').($catatan !== '' ? '. '.$catatan : '')), 0, 100);   // CI_DESC/CO_DESC 100

            if ($selisih > 0) {
                $nomor = (int) DB::table('sktxn_tucashins')->max('ci_no') + 1;
                DB::table('sktxn_tucashins')->insert([
                    'ci_no' => $nomor, 'ci_date' => DB::raw('SYSDATE'), 'ci_desc' => $ket, 'ci_nominal' => $selisih,
                    'ci_status' => 'L', 'tucico_id' => self::TUCICO_LEBIH, 'kasir_id' => $kasirId, 'cb_id' => $cbId,
                ]);

                return ['sistem' => $sistem, 'fisik' => $fisik, 'selisih' => $selisih, 'jenis' => 'lebih', 'nomor' => $nomor];
            }

            $nomor = (int) DB::table('sktxn_tucashouts')->max('co_no') + 1;
            DB::table('sktxn_tucashouts')->insert([
                'co_no' => $nomor, 'co_date' => DB::raw('SYSDATE'), 'co_desc' => $ket, 'co_nominal' => abs($selisih),
                'co_status' => 'L', 'tucico_id' => self::TUCICO_KURANG, 'kasir_id' => $kasirId, 'cb_id' => $cbId,
            ]);

            return ['sistem' => $sistem, 'fisik' => $fisik, 'selisih' => $selisih, 'jenis' => 'kurang', 'nomor' => $nomor];
        });
    }
}
