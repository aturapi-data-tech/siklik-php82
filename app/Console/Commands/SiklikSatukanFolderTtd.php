<?php

namespace App\Console\Commands;

use App\Support\TtdUser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Satukan berkas TTD petugas ke SATU folder: storage/app/public/ttd/ (keputusan 3 Des 2026).
 *
 * Sebelumnya ada dua: "ttd/" (tempat Kelola User menyimpan) dan "UserTtd/" (data lama siklik-lite/sirus).
 * Untuk tiap users.myuser_ttd_image yang BUKAN di ttd/: berkas dipindah ke ttd/<nama berkas> lalu kolom
 * diperbarui. Berkas yang tidak ditemukan di disk TIDAK diubah kolomnya (dilaporkan) — supaya jejaknya tetap
 * bisa dicari manual. Default = UJI; --jalankan untuk memindah & menulis.
 *
 *   php artisan siklik:satukan-folder-ttd
 *   php artisan siklik:satukan-folder-ttd --jalankan
 */
class SiklikSatukanFolderTtd extends Command
{
    protected $signature = 'siklik:satukan-folder-ttd {--jalankan : Pindah berkas & tulis kolom (tanpa ini hanya uji)}';

    protected $description = 'Pindahkan TTD petugas dari UserTtd/ (dan nama-berkas-saja) ke folder baku ttd/';

    public function handle(): int
    {
        $tulis = (bool) $this->option('jalankan');
        $disk = Storage::disk('public');
        $this->info($tulis ? 'MODE TULIS' : 'MODE UJI (tanpa menulis)');

        $baris = DB::table('users')
            ->whereNotNull('myuser_ttd_image')
            ->select('id', 'myuser_code', 'myuser_ttd_image')
            ->orderBy('id')
            ->get();

        $stat = ['sudahBaku' => 0, 'dipindah' => 0, 'hilang' => 0];
        foreach ($baris as $u) {
            $lama = TtdUser::pathDiskPublic($u->myuser_ttd_image);
            if ($lama === null) {
                continue;
            }
            if (str_starts_with($lama, TtdUser::FOLDER . '/')) {
                $stat['sudahBaku']++;
                continue;
            }

            $baru = TtdUser::FOLDER . '/' . basename($lama);
            $adaLama = $disk->exists($lama);
            $adaBaru = $disk->exists($baru);

            if (!$adaLama && !$adaBaru) {
                $stat['hilang']++;
                $this->warn("  {$u->myuser_code}: berkas {$lama} tidak ada di disk — kolom dibiarkan");
                continue;
            }

            $this->line("  {$u->myuser_code}: {$lama} → {$baru}");
            $stat['dipindah']++;
            if ($tulis) {
                if ($adaLama && !$adaBaru) {
                    $disk->move($lama, $baru);
                }
                DB::table('users')->where('id', $u->id)->update(['myuser_ttd_image' => $baru]);
            }
        }

        $this->table(['sudah di ttd/', ($tulis ? 'dipindah' : 'akan dipindah'), 'berkas hilang'], [[$stat['sudahBaku'], $stat['dipindah'], $stat['hilang']]]);
        if (!$tulis && $stat['dipindah'] > 0) {
            $this->comment('Jalankan ulang dengan --jalankan untuk memindah.');
        }

        return self::SUCCESS;
    }
}
