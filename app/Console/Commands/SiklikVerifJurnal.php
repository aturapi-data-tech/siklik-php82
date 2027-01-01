<?php

namespace App\Console\Commands;

use App\Support\Keuangan\Hpp;
use App\Support\Keuangan\Jurnal;
use App\Support\Keuangan\JurnalCabang;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Verifikasi katalog jurnal: bandingkan App\Support\Keuangan\Jurnal dengan view SKVIEW_ACCOUNTS
 * per akun pada TINGKAT BARIS (jumlah baris + Σ debit + Σ kredit) untuk rentang tanggal pendek.
 * Agregat view di Oracle 10g tidak stabil, jadi pembanding dihitung di PHP dari baris mentah.
 *
 *   php artisan siklik:verif-jurnal                       # bulan lalu, semua akun yang punya transaksi
 *   php artisan siklik:verif-jurnal --dari=2026-08-01 --sampai=2026-08-31 --akun=1112,1131
 */
class SiklikVerifJurnal extends Command
{
    protected $signature = 'siklik:verif-jurnal
        {--dari= : Tanggal awal YYYY-MM-DD (bawaan: awal bulan lalu)}
        {--sampai= : Tanggal akhir YYYY-MM-DD (bawaan: akhir bulan lalu)}
        {--akun= : Daftar acc_id dipisah koma (bawaan: semua akun yang muncul di view pada rentang itu)}';

    protected $description = 'Bandingkan Jurnal (tabel transaksi langsung) vs view SKVIEW_ACCOUNTS per akun tingkat baris';

    public function handle(): int
    {
        $dari = $this->option('dari') ?: now()->subMonthNoOverflow()->startOfMonth()->format('Y-m-d');
        $sampai = $this->option('sampai') ?: now()->subMonthNoOverflow()->endOfMonth()->format('Y-m-d');
        $saringTanggal = ["txn_date >= to_date(?,'YYYY-MM-DD') and txn_date < to_date(?,'YYYY-MM-DD') + 1", [$dari, $sampai]];

        $accIdList = $this->option('akun')
            ? array_map('trim', explode(',', $this->option('akun')))
            : DB::table('skview_accounts')->whereRaw($saringTanggal[0], $saringTanggal[1])->distinct()->orderBy('txn_acc')->pluck('txn_acc')->all();

        $this->info("Rentang $dari s/d $sampai — ".count($accIdList).' akun');
        $jumlahAkunBeda = 0;
        $hasilRows = [];
        $jumlahBarisDiluarView = 0;
        foreach ($accIdList as $accId) {
            $accId = (string) $accId;
            $jurnalRows = Jurnal::baris($accId, Jurnal::SISI_ACC, $dari, $sampai);
            $viewRows = DB::table('skview_accounts')->where('txn_acc', $accId)->whereRaw($saringTanggal[0], $saringTanggal[1])->get();
            // Cabang semu HPP (1 Des) tidak ada di SKVIEW_ACCOUNTS (ada di _LABARUGI) → keluarkan dari pembanding;
            // begitu pula cabang sumber WEB (mis. BAYAR NON MEDIS) yang memang tidak ada di view 6i.
            $jumlahSebelumDisaring = $jurnalRows->count();
            $jurnalRows = $jurnalRows->filter(fn ($row) => $row->txn_name !== 'HPP' && ! $this->dariCabangWeb((string) $row->txn_name));
            $jumlahBarisDiluarView += $jumlahSebelumDisaring - $jurnalRows->count();
            $sama = $jurnalRows->count() === $viewRows->count()
                && round((float) $jurnalRows->sum('txn_d')) === round((float) $viewRows->sum('txn_d'))
                && round((float) $jurnalRows->sum('txn_k')) === round((float) $viewRows->sum('txn_k'));
            $jumlahAkunBeda += $sama ? 0 : 1;
            $hasilRows[] = [$accId, $jurnalRows->count(), number_format((float) $jurnalRows->sum('txn_d')), number_format((float) $jurnalRows->sum('txn_k')),
                $viewRows->count(), number_format((float) $viewRows->sum('txn_d')), number_format((float) $viewRows->sum('txn_k')), $sama ? 'SAMA' : 'BEDA'];
        }
        $this->table(['Akun', 'Jurnal baris', 'Jurnal D', 'Jurnal K', 'View baris', 'View D', 'View K', 'Hasil'], $hasilRows);

        $tahun = (int) substr($sampai, 0, 4);
        $hppView = DB::table('skview_hppes')->where('hpp_year', (string) $tahun)->value('hpp');
        $this->line(sprintf('HPP %d: Jurnal/Hpp = %s | view HPPES = %s', $tahun, number_format(Hpp::nilai($tahun)), $hppView === null ? 'null' : number_format((float) $hppView)));

        $this->line('Baris cabang WEB / HPP di luar pembanding: '.$jumlahBarisDiluarView);

        if ($jumlahAkunBeda > 0) {
            $this->error("$jumlahAkunBeda akun BEDA — periksa katalog JurnalCabang (atau view di DB target berbeda dari yang diturunkan).");

            return self::FAILURE;
        }
        $this->info('Semua akun SAMA.');

        return self::SUCCESS;
    }

    /** Prefiks literal label cabang sumber WEB (tanpa padanan di view), mis. 'BAYAR NON MEDIS / '. */
    private function dariCabangWeb(string $txnName): bool
    {
        static $prefiksList = null;
        $prefiksList ??= collect(JurnalCabang::semua())
            ->filter(fn ($cabang) => ($cabang['sumber'] ?? '') === 'WEB')
            ->map(fn ($cabang) => preg_match("/^'([^']*)'/", $cabang['label'], $cocok) ? $cocok[1] : null)
            ->filter()->unique()->values()->all();

        foreach ($prefiksList as $prefiks) {
            if (str_starts_with($txnName, $prefiks)) {
                return true;
            }
        }

        return false;
    }
}
