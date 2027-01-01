<?php

namespace App\Support\Keuangan;

use Illuminate\Support\Facades\DB;

/**
 * Tutup buku tahunan saldo HUTANG SUPPLIER PBF ke SKTXN_SALDOAWALHUTANGS — port sirus-php82 (ecba5cbf3),
 * rumus = form Oracle siklik tktxn_pros_001 (PROSES_HUTANG, membaca view SKVIEW_IOHUTANGS):
 *
 *   supplier yang ikut : semua supplier master (Forms: tkmst_suppliers)
 *   SAH_VALUE (T+1)    = SAH_VALUE (T) + Σ total nota tahun T (rumus TOTALALL SKVIEW_RCVHDRS, dari tabel langsung; rcv_status bukan A/F)
 *                        − Σ (cashout_value + cashout_value_topup) tahun T (SKTXN_CASHOUTHDRS yang punya rincian
 *                          ke nota bukan A/F; bagian _topup = dibayar dari saldo DP, sejak 2026-12-02)
 *
 *   SAH_VALUE_TOP (T+1) = saldo DP awal T + Σ setor DP tahun T − Σ cashout_value_topup tahun T   (pola sirus)
 *                        — TANPA opname DP (dijumlah terpisah oleh SaldoDpSupplier, supaya tak dobel).
 *
 * Ditulis sebagai dua query terpisah (padanan dua cabang SKVIEW_IOHUTANGS) lalu dijumlah di PHP.
 * Saldo awal DP dipakai SaldoDpSupplier sehingga saldo DP tidak menjumlah semua tahun.
 * siklik tak punya saldo awal hutang non-medis
 * (tak ada SKTXN_SALDOAWALHUTANGSNON) → hanya PBF. Piutang (PROSES_PIUTANG Forms) belum di-port.
 * Kelas ini hanya menghitung; menulis & membatalkan lewat TutupBukuTahunan.
 */
final class TutupBukuSupplier
{
    /**
     * @return array<int, array{suppId: string, nama: string, hutangAwal: float, beli: float, bayar: float,
     *   hutangBaru: float, dpAwal: float, setor: float, pakaiDp: float, dpBaru: float}>
     */
    public static function pratinjau(int $tahun): array
    {
        $thn = (string) $tahun;
        $berikut = (string) ($tahun + 1);
        $rentang = ["{$thn}-01-01", "{$berikut}-01-01"];

        // Total nota = netto + materai + PPN (rumus kolom TOTALALL view SKVIEW_RCVHDRS), dibaca dari tabel langsung
        // (2026-12-02). Join supplier dipertahankan seperti view; nota tanpa detail = NULL → 0.
        $netto = JurnalCabang::RCV_NETTO;
        $beli = collect(DB::select(
            "SELECT x.supp_id, SUM(NVL(x.netto + NVL(x.rcv_materai,0) + x.netto * NVL(x.rcv_ppn,0) / 100, 0)) AS nilai
               FROM (SELECT a.supp_id, a.rcv_materai, a.rcv_ppn, {$netto} AS netto
                       FROM sktxn_rcvhdrs a, skmst_suppliers b
                      WHERE a.supp_id = b.supp_id AND a.rcv_status NOT IN ('A','F')
                        AND a.rcv_date >= TO_DATE(?,'YYYY-MM-DD') AND a.rcv_date < TO_DATE(?,'YYYY-MM-DD')) x
              GROUP BY x.supp_id", $rentang))->mapWithKeys(fn ($r) => [(string) $r->supp_id => (float) $r->nilai]);

        $bayar = collect(DB::select(
            "SELECT a.supp_id, SUM(NVL(a.cashout_value,0) + NVL(a.cashout_value_topup,0)) AS nilai FROM sktxn_cashouthdrs a
              WHERE a.cashout_date >= TO_DATE(?,'YYYY-MM-DD') AND a.cashout_date < TO_DATE(?,'YYYY-MM-DD')
                AND EXISTS (SELECT 1 FROM sktxn_cashoutdtls b, sktxn_rcvhdrs r
                             WHERE b.cashout_no = a.cashout_no AND r.rcv_no = b.rcv_no AND r.rcv_status NOT IN ('A','F'))
              GROUP BY a.supp_id", $rentang))->mapWithKeys(fn ($r) => [(string) $r->supp_id => (float) $r->nilai]);

        $awal = DB::table('sktxn_saldoawalhutangs')->where('sah_year', $thn)->pluck('sah_value', 'supp_id');
        $dp = SaldoDpSupplier::bahanTutupBuku(SaldoDpSupplier::JENIS_PBF, $tahun);

        return DB::table('skmst_suppliers')->orderBy('supp_name')->get(['supp_id', 'supp_name'])
            ->map(function ($supplier) use ($beli, $bayar, $awal, $dp) {
                $id = (string) $supplier->supp_id;
                $hutangAwal = (float) ($awal[$id] ?? 0);
                $nilaiBeli = (float) ($beli[$id] ?? 0);
                $nilaiBayar = (float) ($bayar[$id] ?? 0);
                $hutangBaru = round($hutangAwal + $nilaiBeli - $nilaiBayar, 2);
                $dpAwal = (float) ($dp[$id]['awal'] ?? 0);
                $setor = (float) ($dp[$id]['setor'] ?? 0);
                $pakaiDp = (float) ($dp[$id]['pakai'] ?? 0);
                $dpBaru = round($dpAwal + $setor - $pakaiDp, 2);

                return [
                    'suppId' => $id,
                    'nama' => (string) ($supplier->supp_name ?? ''),
                    'hutangAwal' => round($hutangAwal, 2),
                    'beli' => round($nilaiBeli, 2),
                    'bayar' => round($nilaiBayar, 2),
                    'hutangBaru' => $hutangBaru,
                    'dpAwal' => round($dpAwal, 2),
                    'setor' => round($setor, 2),
                    'pakaiDp' => round($pakaiDp, 2),
                    'dpBaru' => $dpBaru,
                ];
            })->all();
    }

    /**
     * Baris SKTXN_SALDOAWALHUTANGS tahun T+1 dari pratinjau tahun T (murni, tanpa DB).
     *
     * @return list<array{sah_year: string, supp_id: string, sah_value: float, sah_value_top: float}>
     */
    public static function barisSaldoAwal(array $pratinjau, int $tahun): array
    {
        return array_map(fn ($baris) => [
            'sah_year' => (string) ($tahun + 1),
            'supp_id' => $baris['suppId'],
            'sah_value' => $baris['hutangBaru'],
            'sah_value_top' => $baris['dpBaru'],
        ], array_values($pratinjau));
    }
}
