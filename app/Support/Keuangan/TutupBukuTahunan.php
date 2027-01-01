<?php

namespace App\Support\Keuangan;

use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Aturan Tutup Buku Tahunan — SATU pintu tulis saldo awal T+1 untuk semua jenis (akun, stok medis, stok non-medis,
 * hutang & DP PBF). Keputusan user 2027-01-01, menggantikan keputusan 2026-12-02 (proses selalu mengganti baris):
 *
 *   - Tahun T hanya punya dua keadaan: BELUM diproses (tak ada baris T+1) / SUDAH diproses (ada baris T+1, berapa pun,
 *     termasuk sebagian — mis. isi manual lewat Saldo Kas → Edit Saldo).
 *   - Proses : menulis SEMUA baris T+1 sekaligus; ditolak bila sudah ada baris T+1. Tidak pernah mengubah baris yang ada.
 *   - Batal  : menghapus SEMUA baris T+1 jenis itu (isinya dicatat di log); ditolak bila saldo awal T+2 sudah ada.
 *     Hanya tabel saldo awal di TABEL — transaksi pelayanan/jurnal/kas tidak pernah disentuh.
 *
 * Rumus saldo ada di TutupBukuAkun / TutupBukuStok / TutupBukuSupplier (barisSaldoAwal).
 */
final class TutupBukuTahunan
{
    public const AKUN = 'akun';

    public const STOK_MEDIS = 'stok-medis';

    public const STOK_NON_MEDIS = 'stok-non-medis';

    public const HUTANG_PBF = 'hutang-pbf';

    /**
     * toleransi = selisih yang masih dianggap sama; mengikuti presisi kolom, karena angka tersimpan sudah dibulatkan
     * Oracle (SA_ACC_D/K NUMBER(15) = rupiah bulat, SA_STOCKWH & SAH_VALUE 2 desimal).
     * HPP_PRODUCT sengaja tidak dibandingkan: itu snapshot harga, bukan hasil hitungan.
     */
    private const TABEL = [
        self::AKUN => [
            'label' => 'saldo akun', 'tabel' => 'sktxn_saldoawalakuns', 'kolomTahun' => 'sa_year', 'kolomId' => 'acc_id',
            'kolomNilai' => ['sa_acc_d', 'sa_acc_k'], 'toleransi' => 0.51,
        ],
        self::STOK_MEDIS => [
            'label' => 'stok medis', 'tabel' => 'sktxn_saldoawalstocks', 'kolomTahun' => 'sa_year', 'kolomId' => 'product_id',
            'kolomNilai' => ['sa_stockwh'], 'toleransi' => 0.0051,
        ],
        self::STOK_NON_MEDIS => [
            'label' => 'stok non-medis', 'tabel' => 'sktxn_saldoawalstocksnon', 'kolomTahun' => 'sa_year', 'kolomId' => 'product_id',
            'kolomNilai' => ['sa_stockwh'], 'toleransi' => 0.0051,
        ],
        self::HUTANG_PBF => [
            'label' => 'hutang & DP supplier PBF', 'tabel' => 'sktxn_saldoawalhutangs', 'kolomTahun' => 'sah_year', 'kolomId' => 'supp_id',
            'kolomNilai' => ['sah_value', 'sah_value_top'], 'toleransi' => 0.01,
        ],
    ];

    private static function tabel(string $jenis): array
    {
        return self::TABEL[$jenis] ?? throw new \InvalidArgumentException("Jenis tutup buku tidak dikenal: {$jenis}");
    }

    /**
     * Keadaan tahun T: sudah/belum diproses, jumlah baris saldo awal T+1, dan apakah boleh dibatalkan (T+2 belum ada).
     *
     * @return array{sudah: bool, jumlah: int, bolehBatal: bool}
     */
    public static function status(string $jenis, int $tahun): array
    {
        $jumlah = self::jumlahBaris($jenis, $tahun + 1);

        return [
            'sudah' => $jumlah > 0,
            'jumlah' => $jumlah,
            'bolehBatal' => $jumlah > 0 && self::jumlahBaris($jenis, $tahun + 2) === 0,
        ];
    }

    private static function jumlahBaris(string $jenis, int $tahunSaldo): int
    {
        $tabel = self::tabel($jenis);

        return DB::table($tabel['tabel'])->where($tabel['kolomTahun'], (string) $tahunSaldo)->count();
    }

    /**
     * Berapa baris hitungan sekarang yang tidak sama dengan saldo awal T+1 yang tersimpan.
     *
     * @param  list<array<string, mixed>>  $barisSaldoAwal  hasil barisSaldoAwal() tahun T
     */
    public static function jumlahBerubah(string $jenis, int $tahun, array $barisSaldoAwal): int
    {
        $tabel = self::tabel($jenis);
        $tersimpan = DB::table($tabel['tabel'])->where($tabel['kolomTahun'], (string) ($tahun + 1))
            ->get(array_merge([$tabel['kolomId']], $tabel['kolomNilai']))->map(fn ($baris) => (array) $baris)->all();

        return self::hitungBerubah($jenis, $barisSaldoAwal, $tersimpan);
    }

    /**
     * Murni (tanpa DB). Baris yang tidak ada dianggap bernilai 0, supaya produk/supplier/akun yang baru dibuat
     * sesudah proses (saldo akhir 0, belum punya baris) tidak dianggap perubahan data.
     *
     * @param  array<int, array<string, mixed>>  $hitungan
     * @param  array<int, array<string, mixed>>  $tersimpan
     */
    public static function hitungBerubah(string $jenis, array $hitungan, array $tersimpan): int
    {
        $tabel = self::tabel($jenis);
        $hitunganPerId = array_column($hitungan, null, $tabel['kolomId']);
        $tersimpanPerId = array_column($tersimpan, null, $tabel['kolomId']);

        $berubah = 0;
        foreach (array_keys($hitunganPerId + $tersimpanPerId) as $id) {
            foreach ($tabel['kolomNilai'] as $kolom) {
                $selisih = (float) ($hitunganPerId[$id][$kolom] ?? 0) - (float) ($tersimpanPerId[$id][$kolom] ?? 0);
                if (abs($selisih) >= $tabel['toleransi']) {
                    $berubah++;

                    break;
                }
            }
        }

        return $berubah;
    }

    /**
     * Tulis saldo akhir T sebagai saldo awal T+1 untuk semua baris, dalam satu transaksi.
     *
     * @return array{tahunBaru: string, dibuat: int}
     *
     * @throws DomainException bila sudah diproses / tidak ada yang bisa diproses (pesan siap tampil)
     */
    public static function proses(string $jenis, int $tahun): array
    {
        $tabel = self::tabel($jenis);
        $berikut = (string) ($tahun + 1);

        return DB::transaction(function () use ($jenis, $tahun, $tabel, $berikut) {
            self::kunciTabel($tabel['tabel']);

            $jumlah = self::jumlahBaris($jenis, $tahun + 1);
            if ($jumlah > 0) {
                throw new DomainException("Tutup buku {$tabel['label']} {$tahun} sudah diproses: saldo awal {$berikut} sudah berisi {$jumlah} baris. "
                    .'Batalkan tutup bukunya dulu, lalu proses ulang.');
            }

            // Dihitung di dalam transaksi sesudah terkunci — bukan dari angka yang tampil di layar.
            $barisSaldoAwal = self::hitungBarisSaldoAwal($jenis, $tahun);
            if ($barisSaldoAwal === []) {
                throw new DomainException("Tidak ada data {$tabel['label']} yang bisa diproses.");
            }
            foreach (array_chunk($barisSaldoAwal, 200) as $potongan) {
                DB::table($tabel['tabel'])->insert($potongan);
            }

            $hasil = ['tahunBaru' => $berikut, 'dibuat' => count($barisSaldoAwal)];
            Log::info("Tutup buku {$tabel['label']}", ['tahun_ditutup' => $tahun, 'user' => auth()->user()?->myuser_code] + $hasil);

            return $hasil;
        });
    }

    /**
     * Hapus semua baris saldo awal T+1 jenis itu (termasuk koreksi manual) supaya T bisa diproses ulang.
     *
     * @return array{tahunBaru: string, dihapus: int}
     *
     * @throws DomainException bila belum diproses / tahun sesudahnya sudah diproses (pesan siap tampil)
     */
    public static function batal(string $jenis, int $tahun): array
    {
        $tabel = self::tabel($jenis);
        $berikut = (string) ($tahun + 1);

        return DB::transaction(function () use ($jenis, $tahun, $tabel, $berikut) {
            self::kunciTabel($tabel['tabel']);

            if (self::jumlahBaris($jenis, $tahun + 2) > 0) {
                throw new DomainException("Saldo awal {$tabel['label']} ".($tahun + 2)." sudah ada. Batalkan tutup buku {$berikut} dulu, baru {$tahun}.");
            }
            $barisDihapus = DB::table($tabel['tabel'])->where($tabel['kolomTahun'], $berikut)->orderBy($tabel['kolomId'])->get()
                ->map(fn ($baris) => (array) $baris)->all();
            if ($barisDihapus === []) {
                throw new DomainException("Tutup buku {$tabel['label']} {$tahun} belum diproses — tidak ada yang dibatalkan.");
            }

            DB::table($tabel['tabel'])->where($tabel['kolomTahun'], $berikut)->delete();

            $hasil = ['tahunBaru' => $berikut, 'dihapus' => count($barisDihapus)];
            // Di dalam transaksi: log satu-satunya salinan isi yang dihapus — gagal mencatat = penghapusan ikut batal.
            Log::info("Batal tutup buku {$tabel['label']}", ['tahun_ditutup' => $tahun, 'user' => auth()->user()?->myuser_code]
                + $hasil + ['baris_dihapus' => $barisDihapus]);

            return $hasil;
        });
    }

    /**
     * Kunci seluruh tabel sampai transaksi selesai. Kunci baris (FOR UPDATE) tidak cukup: saat T+1 masih kosong tak ada
     * baris yang bisa dikunci. Pembaca tidak tertahan; admin kedua menunggu, lalu ditolak oleh cek sesudahnya.
     */
    private static function kunciTabel(string $tabel): void
    {
        DB::statement("LOCK TABLE {$tabel} IN EXCLUSIVE MODE");
    }

    /** @return list<array<string, mixed>> */
    private static function hitungBarisSaldoAwal(string $jenis, int $tahun): array
    {
        return match ($jenis) {
            self::AKUN => TutupBukuAkun::barisSaldoAwal(TutupBukuAkun::pratinjau($tahun), $tahun),
            self::STOK_MEDIS => TutupBukuStok::barisSaldoAwal(TutupBukuStok::JENIS_MEDIS, TutupBukuStok::pratinjau(TutupBukuStok::JENIS_MEDIS, $tahun), $tahun),
            self::STOK_NON_MEDIS => TutupBukuStok::barisSaldoAwal(TutupBukuStok::JENIS_NON_MEDIS, TutupBukuStok::pratinjau(TutupBukuStok::JENIS_NON_MEDIS, $tahun), $tahun),
            self::HUTANG_PBF => TutupBukuSupplier::barisSaldoAwal(TutupBukuSupplier::pratinjau($tahun), $tahun),
        };
    }
}
