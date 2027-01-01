<?php

namespace App\Support\Keuangan;

use Illuminate\Support\Facades\DB;

/**
 * Tutup buku tahunan SALDO AKUN (Kas & Neraca) ke SKTXN_SALDOAWALAKUNS — port sirus-php82 (ecba5cbf3),
 * rumusnya mengikuti form Oracle siklik tktxn_pros_001 (prosedur PROSES_AKUN, dibaca dari .fmb):
 *
 *   akun yang ikut  = semua akun master ber-grup gra_status 'N' (Neraca)  ∪  akun yang sudah punya baris tahun T
 *   akun D (dk grup): SA_ACC_D(T+1) = SA_ACC_D(T) + Σ debit − Σ kredit tahun T     (SA_ACC_K = 0)
 *   akun K (dk grup): SA_ACC_K(T+1) = SA_ACC_K(T) + Σ kredit − Σ debit tahun T     (SA_ACC_D = 0)
 *   arus            = view SKVIEW_ACCOUNTS_NERACA tahun T = jurnal (+HPP 1 Des) + cabang 'LABARUGI BERJALAN':
 *                     Σ(K − D) akun grup 4/5 ber-gra_status 'L' dikreditkan ke akun konfigurasi conf 10
 *                     (LABA BERJALAN, 3002 di dev). Itulah padanan siklik untuk L01 sirus — siklik tak punya
 *                     bpl_flag maupun akun penyeimbang; laba tahun berjalan menumpuk di akun conf 10.
 *
 * Arus dibaca Jurnal::arusPerAkunPerCabang (bukan UNION ALL — wrong result Oracle 10.2.0.1).
 * Beda dk: Forms memakai dk_status GRUP (skacc_gr_accountses), bukan acc_dk_status; untuk grup neraca
 * 1/2/3 keduanya sama di data dev.
 * Catatan: jurnal web memuat cabang WEB (BAYAR NON MEDIS) yang tak ada di view 6i — hasil web bisa beda
 * dari Forms sebesar transaksi itu. Kelas ini hanya menghitung; menulis & membatalkan lewat TutupBukuTahunan.
 */
final class TutupBukuAkun
{
    /** skacc_confacctxns conf_id akun LABA BERJALAN (tujuan cabang 'LABARUGI BERJALAN' view _NERACA). */
    public const CONF_LABA_BERJALAN = '10';

    public static function akunLaba(): ?string
    {
        return Jurnal::akunKonfigurasiId(self::CONF_LABA_BERJALAN);
    }

    /**
     * Saldo awal akun T+1 hasil hitungan jurnal tahun T.
     *
     * @return array<int, array{accId: string, namaAkun: string, sisiDebitKredit: string, saldoAwal: float, debit: float, kredit: float,
     *   laba: float, saldoHitung: float, akunLaba: bool}>
     */
    public static function hitungSaldoAwalAkunBerikutnya(int $tahun): array
    {
        $tahunDitutup = (string) $tahun;

        $akunMasterPerId = DB::table('skacc_accountses as a')
            ->leftJoin('skacc_gr_accountses as g', 'g.gra_id', '=', 'a.gra_id')
            ->orderBy('a.acc_id')
            ->get(['a.acc_id', 'a.acc_desc', 'a.acc_dk_status', 'a.gra_id', 'g.gra_status', 'g.dk_status'])
            ->keyBy(fn ($row) => (string) $row->acc_id);
        $saldoAwalPerAkun = DB::table('sktxn_saldoawalakuns')->where('sa_year', $tahunDitutup)->get()->keyBy(fn ($row) => (string) $row->acc_id);

        $accIdNeracaList = $akunMasterPerId->filter(fn ($row) => $row->gra_status === 'N')->keys();
        $accIdLabaRugiList = $akunMasterPerId->filter(fn ($row) => $row->gra_status === 'L' && in_array((string) $row->gra_id, ['4', '5'], true))->keys();
        $accIdList = $accIdNeracaList->merge($saldoAwalPerAkun->keys())->map(fn ($accId) => (string) $accId)->unique()->sort()->values()->all();

        $arusPerAkun = Jurnal::arusPerAkunPerCabang(array_merge($accIdList, $accIdLabaRugiList->all()), "{$tahunDitutup}-01-01", "{$tahunDitutup}-12-31");
        $labaTahunDitutup = $accIdLabaRugiList->sum(fn ($accId) => $arusPerAkun[(string) $accId]['kredit'] - $arusPerAkun[(string) $accId]['debit']);
        $accIdLaba = self::akunLaba();

        $saldoAkunRows = [];
        foreach ($accIdList as $accId) {
            $rowAkun = $akunMasterPerId[$accId] ?? null;
            $sisiDebitKredit = ($rowAkun->dk_status ?? $rowAkun->acc_dk_status ?? 'D') === 'K' ? 'K' : 'D';
            $rowSaldoAwal = $saldoAwalPerAkun[$accId] ?? null;
            $saldoAwal = (float) ($sisiDebitKredit === 'D' ? ($rowSaldoAwal->sa_acc_d ?? 0) : ($rowSaldoAwal->sa_acc_k ?? 0));
            $totalDebit = $arusPerAkun[$accId]['debit'] ?? 0.0;
            $totalKredit = $arusPerAkun[$accId]['kredit'] ?? 0.0;
            $laba = $accId === $accIdLaba ? $labaTahunDitutup : 0.0;   // cabang LABARUGI BERJALAN: kredit ke akun conf 10
            $saldoHitung = $sisiDebitKredit === 'D' ? $saldoAwal + $totalDebit - $totalKredit - $laba : $saldoAwal + $totalKredit - $totalDebit + $laba;

            $saldoAkunRows[] = [
                'accId' => $accId,
                'namaAkun' => (string) ($rowAkun->acc_desc ?? ''),
                'sisiDebitKredit' => $sisiDebitKredit,
                'saldoAwal' => round($saldoAwal, 2),
                'debit' => round($totalDebit, 2),
                'kredit' => round($totalKredit, 2),
                'laba' => round($laba, 2),
                'saldoHitung' => round($saldoHitung, 2),
                'akunLaba' => $accId === $accIdLaba,
            ];
        }

        return $saldoAkunRows;
    }

    /**
     * Baris SKTXN_SALDOAWALAKUNS tahun T+1 dari hitungSaldoAwalAkunBerikutnya() tahun T (murni, tanpa DB).
     *
     * @return list<array{sa_year: string, acc_id: string, sa_acc_d: float|int, sa_acc_k: float|int}>
     */
    public static function barisSaldoAwal(array $saldoAkunRows, int $tahun): array
    {
        return array_map(fn ($row) => [
            'sa_year' => (string) ($tahun + 1),
            'acc_id' => $row['accId'],
            'sa_acc_d' => $row['sisiDebitKredit'] === 'D' ? $row['saldoHitung'] : 0,
            'sa_acc_k' => $row['sisiDebitKredit'] === 'D' ? 0 : $row['saldoHitung'],
        ], array_values($saldoAkunRows));
    }
}
