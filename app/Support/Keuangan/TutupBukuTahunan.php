<?php

namespace App\Support\Keuangan;

use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Tutup Buku Tahunan: SATU aksi untuk keempat buku (saldo akun, stok medis, stok non-medis, hutang & DP PBF).
 * Keputusan user 2027-01-01 (pola sirus): satu kali klik, tidak per buku dan tidak per baris. Menggantikan
 * keputusan 2026-12-02 (proses selalu mengganti baris).
 *
 *   Sudah diproses = ada baris saldo awal T+1 di salah satu buku, termasuk isian manual Saldo Kas → Edit Saldo.
 *   Proses = isi saldo awal T+1 semua buku; ditolak bila salah satunya sudah punya baris. Baris lama tak pernah diubah.
 *   Batal  = hapus saldo awal T+1 semua buku; ditolak bila ada saldo awal T+2 di salah satu buku.
 *
 * Keduanya satu transaksi: gagal di satu buku = tidak ada yang berubah. Hanya tabel saldo awal di BUKU yang ditulis /
 * dihapus; transaksi pelayanan/jurnal/kas tidak disentuh. Rumus ada di TutupBukuAkun / TutupBukuStok / TutupBukuSupplier.
 */
final class TutupBukuTahunan
{
    public const AKUN = 'Saldo Akun';

    public const STOK_MEDIS = 'Stok Medis';

    public const STOK_NON_MEDIS = 'Stok Non-Medis';

    public const HUTANG_PBF = 'Hutang & DP PBF';

    /** Monolog memotong array > 1.000 isi, jadi log baris yang dihapus dipecah. */
    private const BARIS_PER_LOG = 500;

    /**
     * toleransi = selisih yang masih dianggap sama; mengikuti presisi kolom, karena angka tersimpan sudah dibulatkan
     * Oracle (SA_ACC_D/K NUMBER(15) = rupiah bulat, SA_STOCKWH & SAH_VALUE 2 desimal).
     * HPP_PRODUCT sengaja tidak dibandingkan: itu snapshot harga, bukan hasil hitungan.
     */
    private const BUKU = [
        self::AKUN => [
            'tabel' => 'sktxn_saldoawalakuns', 'kolomTahun' => 'sa_year', 'kolomId' => 'acc_id',
            'kolomNilai' => ['sa_acc_d', 'sa_acc_k'], 'toleransi' => 0.51,
        ],
        self::STOK_MEDIS => [
            'tabel' => 'sktxn_saldoawalstocks', 'kolomTahun' => 'sa_year', 'kolomId' => 'product_id',
            'kolomNilai' => ['sa_stockwh'], 'toleransi' => 0.0051,
        ],
        self::STOK_NON_MEDIS => [
            'tabel' => 'sktxn_saldoawalstocksnon', 'kolomTahun' => 'sa_year', 'kolomId' => 'product_id',
            'kolomNilai' => ['sa_stockwh'], 'toleransi' => 0.0051,
        ],
        self::HUTANG_PBF => [
            'tabel' => 'sktxn_saldoawalhutangs', 'kolomTahun' => 'sah_year', 'kolomId' => 'supp_id',
            'kolomNilai' => ['sah_value', 'sah_value_top'], 'toleransi' => 0.01,
        ],
    ];

    /** @return array<string, int> nama buku => jumlah baris saldo awal milik $tahunSaldoAwal */
    public static function jumlahPerBuku(int $tahunSaldoAwal): array
    {
        return array_map(
            fn ($buku) => DB::table($buku['tabel'])->where($buku['kolomTahun'], (string) $tahunSaldoAwal)->count(),
            self::BUKU,
        );
    }

    /** null = boleh diproses. $jumlahSaldoAwalTahunBerikutnya = jumlahPerBuku(T+1). */
    public static function alasanTolakProses(int $tahun, array $jumlahSaldoAwalTahunBerikutnya): ?string
    {
        $bukuSudahTerisiList = array_keys(array_filter($jumlahSaldoAwalTahunBerikutnya));
        if ($bukuSudahTerisiList === []) {
            return null;
        }

        return 'Saldo awal '.($tahun + 1).' sudah ada ('.implode(', ', $bukuSudahTerisiList)."). Batalkan dulu tutup buku {$tahun}, lalu proses ulang.";
    }

    /** null = boleh dibatalkan. $jumlahSaldoAwalTahunBerikutnya = jumlahPerBuku(T+1), $jumlahSaldoAwalDuaTahunLagi = jumlahPerBuku(T+2). */
    public static function alasanTolakBatal(int $tahun, array $jumlahSaldoAwalTahunBerikutnya, array $jumlahSaldoAwalDuaTahunLagi): ?string
    {
        if (array_sum($jumlahSaldoAwalTahunBerikutnya) === 0) {
            return "Tutup buku {$tahun} belum diproses, tidak ada yang dibatalkan.";
        }
        $bukuSudahTerisiList = array_keys(array_filter($jumlahSaldoAwalDuaTahunLagi));
        if ($bukuSudahTerisiList !== []) {
            return 'Saldo awal '.($tahun + 2).' sudah ada ('.implode(', ', $bukuSudahTerisiList).'). Batalkan dulu tutup buku '.($tahun + 1).", baru tutup buku {$tahun}.";
        }

        return null;
    }

    /**
     * Tulis saldo awal T+1 keempat buku.
     *
     * @return array<string, int> nama buku => jumlah baris yang ditulis
     *
     * @throws DomainException ditolak; pesannya siap tampil
     */
    public static function proses(int $tahun): array
    {
        return DB::transaction(function () use ($tahun) {
            self::kunciTabel();

            $alasanTolak = self::alasanTolakProses($tahun, self::jumlahPerBuku($tahun + 1));
            if ($alasanTolak !== null) {
                throw new DomainException($alasanTolak);
            }

            $jumlahDitulis = [];
            foreach (self::BUKU as $namaBuku => $buku) {
                $saldoAwalRows = self::hitungBarisSaldoAwal($namaBuku, $tahun);
                foreach (array_chunk($saldoAwalRows, 200) as $saldoAwalPotonganRows) {
                    DB::table($buku['tabel'])->insert($saldoAwalPotonganRows);
                }
                $jumlahDitulis[$namaBuku] = count($saldoAwalRows);
            }
            if (array_sum($jumlahDitulis) === 0) {
                throw new DomainException("Tidak ada data tahun {$tahun} untuk ditutup.");
            }

            return $jumlahDitulis;
        });
    }

    /**
     * Hapus saldo awal T+1 keempat buku. Isinya dicatat ke log SEBELUM dihapus: satu-satunya jejak koreksi manual.
     * Log gagal = transaksi batal, tidak ada yang terhapus.
     *
     * @return array<string, int> nama buku => jumlah baris yang dihapus
     *
     * @throws DomainException ditolak; pesannya siap tampil
     */
    public static function batal(int $tahun): array
    {
        return DB::transaction(function () use ($tahun) {
            self::kunciTabel();

            $alasanTolak = self::alasanTolakBatal($tahun, self::jumlahPerBuku($tahun + 1), self::jumlahPerBuku($tahun + 2));
            if ($alasanTolak !== null) {
                throw new DomainException($alasanTolak);
            }

            $jumlahDihapus = [];
            foreach (self::BUKU as $namaBuku => $buku) {
                self::catatBarisDihapus($buku, $tahun);
                $jumlahDihapus[$namaBuku] = DB::table($buku['tabel'])->where($buku['kolomTahun'], (string) ($tahun + 1))->delete();
            }

            return $jumlahDihapus;
        });
    }

    private static function catatBarisDihapus(array $buku, int $tahun): void
    {
        $saldoAwalPotonganList = DB::table($buku['tabel'])->where($buku['kolomTahun'], (string) ($tahun + 1))->get()
            ->map(fn ($row) => (array) $row)->chunk(self::BARIS_PER_LOG);
        foreach ($saldoAwalPotonganList as $urutan => $saldoAwalPotonganRows) {
            Log::info('Batal tutup buku: baris saldo awal yang dihapus', [
                'tabel' => $buku['tabel'],
                'tahun_ditutup' => $tahun,
                'bagian' => ($urutan + 1).'/'.$saldoAwalPotonganList->count(),
                'user' => auth()->user()?->myuser_code,
                'baris' => $saldoAwalPotonganRows->values()->all(),
            ]);
        }
    }

    /**
     * Kunci keempat tabel SEBELUM cek & hitung, jadi dua admin bersamaan tidak bisa sama-sama menulis. Kunci baris
     * (FOR UPDATE) tidak cukup: saat T+1 masih kosong tak ada yang bisa dikunci. Mode EXCLUSIVE menahan penulis lain
     * (termasuk Edit Saldo Kas) sampai transaksi selesai; pembaca tetap jalan.
     */
    private static function kunciTabel(): void
    {
        try {
            foreach (self::BUKU as $buku) {
                DB::statement("LOCK TABLE {$buku['tabel']} IN EXCLUSIVE MODE NOWAIT");
            }
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'ORA-00054')) {
                throw new DomainException('Saldo awal sedang diubah pengguna lain. Coba lagi sebentar.', 0, $e);
            }
            throw $e;
        }
    }

    /** @return list<array<string, mixed>> */
    private static function hitungBarisSaldoAwal(string $namaBuku, int $tahun): array
    {
        return match ($namaBuku) {
            self::AKUN => TutupBukuAkun::barisSaldoAwal(TutupBukuAkun::hitungSaldoAwalAkunBerikutnya($tahun), $tahun),
            self::STOK_MEDIS => TutupBukuStok::barisSaldoAwal(TutupBukuStok::JENIS_MEDIS, TutupBukuStok::hitungStokAwalBerikutnya(TutupBukuStok::JENIS_MEDIS, $tahun), $tahun),
            self::STOK_NON_MEDIS => TutupBukuStok::barisSaldoAwal(TutupBukuStok::JENIS_NON_MEDIS, TutupBukuStok::hitungStokAwalBerikutnya(TutupBukuStok::JENIS_NON_MEDIS, $tahun), $tahun),
            self::HUTANG_PBF => TutupBukuSupplier::barisSaldoAwal(TutupBukuSupplier::hitungSaldoAwalSupplierBerikutnya($tahun), $tahun),
        };
    }

    /**
     * Berapa baris hitungan sekarang yang tidak sama dengan saldo awal T+1 yang tersimpan (hanya membaca).
     *
     * @param  list<array<string, mixed>>  $saldoAwalRows  hasil barisSaldoAwal() tahun T
     */
    public static function jumlahSaldoBerbeda(string $namaBuku, int $tahun, array $saldoAwalRows): int
    {
        $buku = self::BUKU[$namaBuku];
        $saldoTersimpanRows = DB::table($buku['tabel'])->where($buku['kolomTahun'], (string) ($tahun + 1))
            ->get(array_merge([$buku['kolomId']], $buku['kolomNilai']))->map(fn ($row) => (array) $row)->all();

        return self::hitungSaldoBerbeda($namaBuku, $saldoAwalRows, $saldoTersimpanRows);
    }

    /**
     * Murni (tanpa DB). Baris yang tidak ada dianggap bernilai 0, supaya produk/supplier/akun yang baru dibuat
     * sesudah proses (saldo akhir 0, belum punya baris) tidak dianggap perubahan data.
     *
     * @param  array<int, array<string, mixed>>  $saldoHitungRows
     * @param  array<int, array<string, mixed>>  $saldoTersimpanRows
     */
    public static function hitungSaldoBerbeda(string $namaBuku, array $saldoHitungRows, array $saldoTersimpanRows): int
    {
        $buku = self::BUKU[$namaBuku];
        $saldoHitungPerId = array_column($saldoHitungRows, null, $buku['kolomId']);
        $saldoTersimpanPerId = array_column($saldoTersimpanRows, null, $buku['kolomId']);

        $jumlahBerbeda = 0;
        foreach (array_keys($saldoHitungPerId + $saldoTersimpanPerId) as $id) {
            foreach ($buku['kolomNilai'] as $kolom) {
                $selisih = (float) ($saldoHitungPerId[$id][$kolom] ?? 0) - (float) ($saldoTersimpanPerId[$id][$kolom] ?? 0);
                if (abs($selisih) >= $buku['toleransi']) {
                    $jumlahBerbeda++;

                    break;
                }
            }
        }

        return $jumlahBerbeda;
    }
}
