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
     * @return array<int, array{accId: string, nama: string, dk: string, awal: float, debit: float, kredit: float,
     *   laba: float, baru: float, akunLaba: bool}>
     */
    public static function pratinjau(int $tahun): array
    {
        $thn = (string) $tahun;

        $master = DB::table('skacc_accountses as a')
            ->leftJoin('skacc_gr_accountses as g', 'g.gra_id', '=', 'a.gra_id')
            ->orderBy('a.acc_id')
            ->get(['a.acc_id', 'a.acc_desc', 'a.acc_dk_status', 'a.gra_id', 'g.gra_status', 'g.dk_status'])
            ->keyBy(fn ($akun) => (string) $akun->acc_id);
        $awal = DB::table('sktxn_saldoawalakuns')->where('sa_year', $thn)->get()->keyBy(fn ($r) => (string) $r->acc_id);

        $akunNeraca = $master->filter(fn ($akun) => $akun->gra_status === 'N')->keys();
        $akunLabaRugi = $master->filter(fn ($akun) => $akun->gra_status === 'L' && in_array((string) $akun->gra_id, ['4', '5'], true))->keys();
        $ids = $akunNeraca->merge($awal->keys())->map(fn ($id) => (string) $id)->unique()->sort()->values()->all();

        $arus = Jurnal::arusPerAkunPerCabang(array_merge($ids, $akunLabaRugi->all()), "{$thn}-01-01", "{$thn}-12-31");
        $labaTahun = $akunLabaRugi->sum(fn ($id) => $arus[(string) $id]['kredit'] - $arus[(string) $id]['debit']);
        $akunLaba = self::akunLaba();

        $barisList = [];
        foreach ($ids as $id) {
            $akun = $master[$id] ?? null;
            $dk = ($akun->dk_status ?? $akun->acc_dk_status ?? 'D') === 'K' ? 'K' : 'D';
            $saldoAwal = $awal[$id] ?? null;
            $nilaiAwal = (float) ($dk === 'D' ? ($saldoAwal->sa_acc_d ?? 0) : ($saldoAwal->sa_acc_k ?? 0));
            $debit = $arus[$id]['debit'] ?? 0.0;
            $kredit = $arus[$id]['kredit'] ?? 0.0;
            $laba = $id === $akunLaba ? $labaTahun : 0.0;   // cabang LABARUGI BERJALAN: kredit ke akun conf 10
            $nilaiBaru = $dk === 'D' ? $nilaiAwal + $debit - $kredit - $laba : $nilaiAwal + $kredit - $debit + $laba;

            $barisList[] = [
                'accId' => $id,
                'nama' => (string) ($akun->acc_desc ?? ''),
                'dk' => $dk,
                'awal' => round($nilaiAwal, 2),
                'debit' => round($debit, 2),
                'kredit' => round($kredit, 2),
                'laba' => round($laba, 2),
                'baru' => round($nilaiBaru, 2),
                'akunLaba' => $id === $akunLaba,
            ];
        }

        return $barisList;
    }

    /**
     * Baris SKTXN_SALDOAWALAKUNS tahun T+1 dari pratinjau tahun T (murni, tanpa DB).
     *
     * @return list<array{sa_year: string, acc_id: string, sa_acc_d: float|int, sa_acc_k: float|int}>
     */
    public static function barisSaldoAwal(array $pratinjau, int $tahun): array
    {
        return array_map(fn ($baris) => [
            'sa_year' => (string) ($tahun + 1),
            'acc_id' => $baris['accId'],
            'sa_acc_d' => $baris['dk'] === 'D' ? $baris['baru'] : 0,
            'sa_acc_k' => $baris['dk'] === 'D' ? 0 : $baris['baru'],
        ], array_values($pratinjau));
    }
}
