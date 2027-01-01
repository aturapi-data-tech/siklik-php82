<?php

/**
 * Pembanding SEKALI PAKAI: Jurnal/SaldoKas lama (commit 2fcfed8, UNION ALL) vs kode di folder ini (satu SELECT per cabang).
 * Hapus berkas ini setelah hasilnya diterima.
 *
 * HANYA SELECT: transaksinya SET TRANSACTION READ ONLY (Oracle menolak tulis, data kedua sisi dari satu saat yang sama),
 * skrip berhenti bila ada perintah selain SELECT, dan menolak APP_ENV=production. Keluaran hanya kode akun & jumlah,
 * tanpa nama pasien.
 *
 *   php scripts/banding-jurnal-2fcfed8.php <folder-aplikasi ber-.env & vendor> [YYYY-MM]
 *   (bulan bawaan 2026-08; uji juga YYYY-12 supaya baris HPP 1 Desember ikut)
 */

use App\Support\Keuangan\Jurnal;
use App\Support\Keuangan\JurnalCabang;
use App\Support\Keuangan\SaldoKas;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$folderKode = dirname(__DIR__);
$folderAplikasi = rtrim($argv[1] ?? '', '/');
$bulan = $argv[2] ?? '2026-08';
if (! is_file("{$folderAplikasi}/vendor/autoload.php") || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) {
    exit("Pakai: php scripts/banding-jurnal-2fcfed8.php <folder-aplikasi> [YYYY-MM]\n");
}

require "{$folderAplikasi}/vendor/autoload.php";
foreach (['JurnalCabang', 'Jurnal', 'Hpp', 'SaldoKas'] as $kelas) {
    require "{$folderKode}/app/Support/Keuangan/{$kelas}.php";   // kode baru, bukan milik folder aplikasi
    if ($kelas === 'JurnalCabang') {
        continue;   // isi katalog tidak berubah
    }
    $sumberLama = (string) shell_exec('git -C '.escapeshellarg($folderKode)." show 2fcfed8:app/Support/Keuangan/{$kelas}.php");
    $sumberLama = str_replace('namespace App\Support\Keuangan;', "namespace BandingLama;\nuse App\\Support\\Keuangan\\{JurnalCabang, MutasiStok, TutupBukuAkun};", $sumberLama, $jumlahGanti);
    if ($jumlahGanti !== 1) {
        exit("Kode lama {$kelas} tidak terbaca dari git.\n");
    }
    eval('?>'.$sumberLama);
}

$aplikasi = require "{$folderAplikasi}/bootstrap/app.php";
$aplikasi->make(Kernel::class)->bootstrap();
if ($aplikasi->environment('production')) {
    exit("APP_ENV=production: dihentikan.\n");
}

$dari = "{$bulan}-01";
$sampai = date('Y-m-t', strtotime($dari));
$tahun = substr($bulan, 0, 4);
$jumlahBeda = 0;
$banding = function (string $nama, mixed $lama, mixed $baru) use (&$jumlahBeda): bool {
    $sama = $lama == $baru;
    if (! $sama) {
        $jumlahBeda++;
        echo "BEDA  {$nama}\n";
    }

    return $sama;
};
$bulatkan = fn (array $angkaList) => array_map(fn ($angka) => round((float) $angka, 2), $angkaList);

DB::beginTransaction();
DB::statement('set transaction read only');
DB::connection()->beforeExecuting(function (string $sql) {
    if (! preg_match('/^\s*select\b/i', $sql)) {
        throw new RuntimeException('Bukan SELECT, dihentikan: '.substr($sql, 0, 60));
    }
});

try {
    // 1. API SIKEU: semua cabang sebulan.
    $jumlahBaris = 0;
    foreach (JurnalCabang::semua() as $nomor => $cabang) {
        $lama = BandingLama\Jurnal::barisCabang($cabang, $dari, $sampai);
        $jumlahBaris += count($lama);
        $banding("barisCabang {$nomor}", $lama, Jurnal::barisCabang($cabang, $dari, $sampai));
        $banding("kunci cabang {$nomor}", BandingLama\Jurnal::kunciCabang($cabang), Jurnal::kunciCabang($cabang));
    }
    echo "1. barisCabang {$bulan}: {$jumlahBaris} baris\n";

    // 2. Arus semua akun setahun, dengan & tanpa HPP.
    $akunList = DB::table('skacc_accountses')->orderBy('acc_id')->pluck('acc_id')->map(fn ($accId) => (string) $accId)->all();
    foreach ([true, false] as $denganHpp) {
        $lama = BandingLama\Jurnal::arusPerAkun($akunList, "{$tahun}-01-01", "{$tahun}-12-31", $denganHpp);
        $baru = Jurnal::arusPerAkun($akunList, "{$tahun}-01-01", "{$tahun}-12-31", $denganHpp);
        foreach ($akunList as $accId) {
            $banding("arus {$accId} ".($denganHpp ? 'dengan' : 'tanpa').' HPP', $bulatkan($lama[$accId]), $bulatkan($baru[$accId]));
        }
    }
    echo '2. arus '.count($akunList)." akun tahun {$tahun}\n";

    // 3. Baris Buku Besar (sisi akun) dan Saldo Kas (dua sisi): isi, urutan, saldo berjalan.
    $ringkas = fn ($barisList) => $barisList->map(fn ($baris) => implode('|', [
        $baris->txn_date, $baris->txn_name, $baris->txn_acc, $baris->txn_acc_k, $baris->shift, ...$bulatkan([$baris->txn_d, $baris->txn_k]),
    ]))->all();
    $urutanBeda = 0;
    $jumlahBaris = 0;
    foreach ($akunList as $accId) {
        foreach ([Jurnal::SISI_ACC, Jurnal::SISI_ACCK] as $sisi) {
            $lama = $ringkas(BandingLama\Jurnal::query($accId, $sisi, $dari, $sampai)->orderBy('txn_date')->get());
            $barisBaru = Jurnal::baris($accId, $sisi, $dari, $sampai);
            $baru = $ringkas($barisBaru);
            $jumlahBaris += count($lama);
            // Urutan harus sama kecuali di antara transaksi berwaktu sama persis, yang dulu terserah Oracle.
            $urutanBeda += $lama === $baru ? 0 : 1;
            sort($lama);
            $isiBaru = $baru;
            sort($isiBaru);
            $banding("baris {$accId} {$sisi}", $lama, $isiBaru);
            $waktuList = $barisBaru->pluck('txn_date')->all();
            $waktuUrut = $waktuList;
            sort($waktuUrut, SORT_STRING);
            $banding("urutan waktu {$accId} {$sisi}", $waktuUrut, $waktuList);
        }
    }
    echo "3. baris Buku Besar & lawan {$bulan}: {$jumlahBaris} baris; {$urutanBeda} daftar berbeda urutan hanya pada waktu yang sama\n";

    // 4. Saldo Kas semua akun cara bayar: dua sisi, tanpa shift & per shift.
    $akunKasList = DB::table('skacc_carabayars')->whereNotNull('acc_id')->distinct()->pluck('acc_id')->map(fn ($accId) => (string) $accId)->all();
    foreach ($akunKasList as $accId) {
        foreach (['D', 'K'] as $dkStatus) {
            foreach ([null, '1', '2', '3'] as $shift) {
                $banding("saldo kas {$accId} {$dkStatus} shift ".($shift ?? '-'),
                    $bulatkan(BandingLama\SaldoKas::rincian($accId, $dkStatus, $sampai, $shift)),
                    $bulatkan(SaldoKas::rincian($accId, $dkStatus, $sampai, $shift)));
            }
        }
    }
    echo '4. Saldo Kas '.count($akunKasList)." akun × 2 sisi × 4 pilihan shift s/d {$sampai}\n";
} finally {
    DB::rollBack();
}

echo $jumlahBeda === 0 ? "SEMUA SAMA\n" : "{$jumlahBeda} BEDA\n";
exit($jumlahBeda === 0 ? 0 : 1);
