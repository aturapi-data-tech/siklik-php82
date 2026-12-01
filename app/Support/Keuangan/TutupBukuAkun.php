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
 * dari Forms sebesar transaksi itu. Default proses TIDAK menimpa baris tahun depan yang sudah ada.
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
     *   laba: float, baru: float, ada: bool, lama: ?float, akunLaba: bool}>
     */
    public static function pratinjau(int $tahun): array
    {
        $thn = (string) $tahun;
        $berikut = (string) ($tahun + 1);

        $master = DB::table('skacc_accountses as a')
            ->leftJoin('skacc_gr_accountses as g', 'g.gra_id', '=', 'a.gra_id')
            ->orderBy('a.acc_id')
            ->get(['a.acc_id', 'a.acc_desc', 'a.acc_dk_status', 'a.gra_id', 'g.gra_status', 'g.dk_status'])
            ->keyBy(fn ($akun) => (string) $akun->acc_id);
        $awal = DB::table('sktxn_saldoawalakuns')->where('sa_year', $thn)->get()->keyBy(fn ($r) => (string) $r->acc_id);
        $tersimpan = DB::table('sktxn_saldoawalakuns')->where('sa_year', $berikut)->get()->keyBy(fn ($r) => (string) $r->acc_id);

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
            $simpan = $tersimpan[$id] ?? null;

            $barisList[] = [
                'accId' => $id,
                'nama' => (string) ($akun->acc_desc ?? ''),
                'dk' => $dk,
                'awal' => round($nilaiAwal, 2),
                'debit' => round($debit, 2),
                'kredit' => round($kredit, 2),
                'laba' => round($laba, 2),
                'baru' => round($nilaiBaru, 2),
                'ada' => $simpan !== null,
                'lama' => $simpan !== null ? round((float) ($dk === 'D' ? $simpan->sa_acc_d : $simpan->sa_acc_k), 2) : null,
                'akunLaba' => $id === $akunLaba,
            ];
        }

        return $barisList;
    }

    public static function sama(?float $a, ?float $b): bool
    {
        return $a !== null && $b !== null && abs($a - $b) < 0.01;
    }

    /**
     * Tulis saldo awal T+1. $timpa = false → hanya akun yang belum punya baris; true → hitung ulang & timpa yang beda
     * (koreksi manual di baris tahun depan ikut tertimpa).
     *
     * @return array{tahunBaru: string, dibuat: int, diubah: int, sama: int, dilewati: int, sebelum: array<string, ?float>}
     */
    public static function proses(int $tahun, bool $timpa): array
    {
        $berikut = (string) ($tahun + 1);
        $barisList = self::pratinjau($tahun);

        return DB::transaction(function () use ($barisList, $berikut, $timpa) {
            DB::table('sktxn_saldoawalakuns')->where('sa_year', $berikut)->lockForUpdate()->get(['acc_id']);

            $dibuat = $diubah = $sama = $dilewati = 0;
            $sebelum = [];
            foreach ($barisList as $baris) {
                $kolom = $baris['dk'] === 'D'
                    ? ['sa_acc_d' => $baris['baru'], 'sa_acc_k' => 0]
                    : ['sa_acc_d' => 0, 'sa_acc_k' => $baris['baru']];

                if (! $baris['ada']) {
                    DB::table('sktxn_saldoawalakuns')->insert(['sa_year' => $berikut, 'acc_id' => $baris['accId']] + $kolom);
                    $dibuat++;

                    continue;
                }
                if (self::sama($baris['lama'], $baris['baru'])) {
                    $sama++;

                    continue;
                }
                if (! $timpa) {
                    $dilewati++;

                    continue;
                }
                $sebelum[$baris['accId']] = $baris['lama'];
                DB::table('sktxn_saldoawalakuns')->where('sa_year', $berikut)->where('acc_id', $baris['accId'])->update($kolom);
                $diubah++;
            }

            return ['tahunBaru' => $berikut, 'dibuat' => $dibuat, 'diubah' => $diubah, 'sama' => $sama, 'dilewati' => $dilewati, 'sebelum' => $sebelum];
        });
    }
}
