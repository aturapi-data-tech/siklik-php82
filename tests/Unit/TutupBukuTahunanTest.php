<?php

namespace Tests\Unit;

use App\Support\Keuangan\TutupBukuAkun;
use App\Support\Keuangan\TutupBukuStok;
use App\Support\Keuangan\TutupBukuSupplier;
use App\Support\Keuangan\TutupBukuTahunan;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Tutup Buku Tahunan: Belum/Sudah diproses, Proses menolak baris yang sudah ada, Batal hanya menghapus saldo awal. Tanpa DB. */
class TutupBukuTahunanTest extends TestCase
{
    private const SALDO_NON = 'sktxn_saldoawalstocksnon';

    /** DB tiruan di memori: cukup untuk where(=)/count/get/orderBy/insert/delete, dan mencatat urutan operasi tulis. */
    private function dbTiruan(array $isi): object
    {
        $tiruan = new class($isi)
        {
            /** @var list<string> */
            public array $catatan = [];

            public function __construct(public array $isi) {}

            public function transaction(\Closure $aksi): mixed
            {
                $this->catatan[] = 'mulai';
                $cadangan = $this->isi;
                try {
                    $hasil = $aksi();
                } catch (\Throwable $e) {
                    $this->isi = $cadangan;
                    throw $e;
                }
                $this->catatan[] = 'commit';

                return $hasil;
            }

            public function statement(string $sql): bool
            {
                $this->catatan[] = $sql;

                return true;
            }

            /** Mutasi stok: kosong. */
            public function select(): array
            {
                return [];
            }

            public function table(string $nama): object
            {
                return new class($this, $nama)
                {
                    private array $syarat = [];

                    public function __construct(private object $db, private string $nama) {}

                    public function where(string $kolom, mixed $nilai): static
                    {
                        $this->syarat[$kolom] = $nilai;

                        return $this;
                    }

                    public function orderBy(): static
                    {
                        return $this;
                    }

                    private function cocok(array $baris): bool
                    {
                        return array_intersect_assoc($this->syarat, $baris) === $this->syarat;
                    }

                    public function get(): \Illuminate\Support\Collection
                    {
                        return collect($this->db->isi[$this->nama] ?? [])->filter(fn ($baris) => $this->cocok($baris))
                            ->map(fn ($baris) => (object) $baris)->values();
                    }

                    public function count(): int
                    {
                        return $this->get()->count();
                    }

                    public function insert(array $barisList): bool
                    {
                        $this->db->catatan[] = 'insert '.$this->nama;
                        array_push($this->db->isi[$this->nama], ...$barisList);

                        return true;
                    }

                    public function delete(): int
                    {
                        $this->db->catatan[] = 'delete '.$this->nama;
                        $jumlah = $this->count();
                        $this->db->isi[$this->nama] = array_values(array_filter($this->db->isi[$this->nama], fn ($baris) => ! $this->cocok($baris)));

                        return $jumlah;
                    }
                };
            }
        };
        DB::swap($tiruan);

        return $tiruan;
    }

    private function saldo(string $tahun, string $productId, float $qty): array
    {
        return ['sa_year' => $tahun, 'product_id' => $productId, 'sa_stockwh' => $qty];
    }

    private function produk(string $productId): array
    {
        return ['product_id' => $productId, 'product_name' => "Barang {$productId}", 'cost_price' => 100, 'active_status' => '1'];
    }

    public function test_proses_menulis_semua_baris_sesudah_tabel_dikunci(): void
    {
        Log::spy();
        $db = $this->dbTiruan([
            'skmst_productnons' => [$this->produk('1'), $this->produk('2')],
            self::SALDO_NON => [$this->saldo('2025', '1', 7)],
        ]);

        $hasil = TutupBukuTahunan::proses(TutupBukuTahunan::STOK_NON_MEDIS, 2025);

        $this->assertSame(['tahunBaru' => '2026', 'dibuat' => 2], $hasil);
        $this->assertSame(['mulai', 'LOCK TABLE '.self::SALDO_NON.' IN EXCLUSIVE MODE', 'insert '.self::SALDO_NON, 'commit'], $db->catatan);
        $this->assertEquals([$this->saldo('2025', '1', 7), $this->saldo('2026', '1', 7), $this->saldo('2026', '2', 0)], $db->isi[self::SALDO_NON]);
    }

    public function test_proses_ditolak_walau_baru_ada_sebagian_baris(): void
    {
        $db = $this->dbTiruan([
            'skmst_productnons' => [$this->produk('1'), $this->produk('2')],
            self::SALDO_NON => [$this->saldo('2026', '1', 99)],
        ]);

        try {
            TutupBukuTahunan::proses(TutupBukuTahunan::STOK_NON_MEDIS, 2025);
            $this->fail('Proses seharusnya ditolak.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('sudah berisi 1 baris', $e->getMessage());
            $this->assertStringContainsString('Batalkan', $e->getMessage());
        }
        $this->assertNotContains('insert '.self::SALDO_NON, $db->catatan);
        $this->assertEquals([$this->saldo('2026', '1', 99)], $db->isi[self::SALDO_NON]);
    }

    public function test_batal_hanya_menghapus_saldo_awal_tahun_berikutnya_dan_mencatat_isinya(): void
    {
        Log::spy();
        $db = $this->dbTiruan([
            'skmst_productnons' => [$this->produk('1')],
            self::SALDO_NON => [$this->saldo('2025', '1', 7), $this->saldo('2026', '1', 9)],
        ]);

        $hasil = TutupBukuTahunan::batal(TutupBukuTahunan::STOK_NON_MEDIS, 2025);

        $this->assertSame(['tahunBaru' => '2026', 'dihapus' => 1], $hasil);
        $this->assertSame(['mulai', 'LOCK TABLE '.self::SALDO_NON.' IN EXCLUSIVE MODE', 'delete '.self::SALDO_NON, 'commit'], $db->catatan);
        $this->assertEquals([$this->saldo('2025', '1', 7)], $db->isi[self::SALDO_NON]);
        Log::shouldHaveReceived('info')->once()
            ->withArgs(fn ($pesan, $isi) => $isi['baris_dihapus'] == [$this->saldo('2026', '1', 9)] && array_key_exists('user', $isi));

        // Sesudah batal bisa diproses lagi.
        $this->assertSame(1, TutupBukuTahunan::proses(TutupBukuTahunan::STOK_NON_MEDIS, 2025)['dibuat']);
    }

    public function test_batal_ditolak_bila_tahun_sesudahnya_sudah_ada_atau_belum_diproses(): void
    {
        $db = $this->dbTiruan([self::SALDO_NON => [$this->saldo('2026', '1', 9), $this->saldo('2027', '1', 9)]]);

        foreach ([[2025, 'Batalkan tutup buku 2026 dulu'], [2023, 'belum diproses']] as [$tahun, $pesan]) {
            try {
                TutupBukuTahunan::batal(TutupBukuTahunan::STOK_NON_MEDIS, $tahun);
                $this->fail('Batal seharusnya ditolak.');
            } catch (DomainException $e) {
                $this->assertStringContainsString($pesan, $e->getMessage());
            }
        }
        $this->assertCount(2, $db->isi[self::SALDO_NON]);
        $this->assertSame(['sudah' => true, 'jumlah' => 1, 'bolehBatal' => false], TutupBukuTahunan::status(TutupBukuTahunan::STOK_NON_MEDIS, 2025));
        $this->assertSame(['sudah' => true, 'jumlah' => 1, 'bolehBatal' => true], TutupBukuTahunan::status(TutupBukuTahunan::STOK_NON_MEDIS, 2026));
        $this->assertSame(['sudah' => false, 'jumlah' => 0, 'bolehBatal' => false], TutupBukuTahunan::status(TutupBukuTahunan::STOK_NON_MEDIS, 2027));
    }

    public static function perbandingan(): array
    {
        $akun = fn ($id, $d, $k) => ['acc_id' => $id, 'sa_acc_d' => $d, 'sa_acc_k' => $k];
        $hutang = fn ($id, $nilai, $dp) => ['supp_id' => $id, 'sah_value' => $nilai, 'sah_value_top' => $dp];

        return [
            'pembulatan rupiah kolom akun bukan perubahan' => [TutupBukuTahunan::AKUN, [$akun('1110', 1000.5, 0)], [$akun('1110', '1001', null)], 0],
            'beda satu rupiah = berubah' => [TutupBukuTahunan::AKUN, [$akun('1110', 1000, 0)], [$akun('1110', '1001', 0)], 1],
            'akun baru bersaldo 0 tanpa baris bukan perubahan' => [TutupBukuTahunan::AKUN, [$akun('1110', 0, 0)], [], 0],
            'baris tersimpan yang tak terhitung lagi = berubah' => [TutupBukuTahunan::AKUN, [], [$akun('1110', 5, 0)], 1],
            'DP kosong (baris lama) setara 0' => [TutupBukuTahunan::HUTANG_PBF, [$hutang('S1', 10, 0)], [$hutang('S1', '10', null)], 0],
            'hutang sama tapi DP beda = satu baris berubah' => [TutupBukuTahunan::HUTANG_PBF, [$hutang('S1', 10, 3)], [$hutang('S1', '10', '2')], 1],
            'HPP beda tidak dihitung' => [TutupBukuTahunan::STOK_MEDIS,
                [['product_id' => 'A', 'sa_stockwh' => 2.0, 'hpp_product' => 500]], [['product_id' => 'A', 'sa_stockwh' => '2', 'hpp_product' => '400']], 0],
        ];
    }

    #[DataProvider('perbandingan')]
    public function test_hitung_berubah(string $jenis, array $hitungan, array $tersimpan, int $harapan): void
    {
        $this->assertSame($harapan, TutupBukuTahunan::hitungBerubah($jenis, $hitungan, $tersimpan));
    }

    public function test_baris_saldo_awal_per_jenis(): void
    {
        $this->assertSame([
            ['sa_year' => '2026', 'acc_id' => '1110', 'sa_acc_d' => 5.0, 'sa_acc_k' => 0],
            ['sa_year' => '2026', 'acc_id' => '2110', 'sa_acc_d' => 0, 'sa_acc_k' => 7.0],
        ], TutupBukuAkun::barisSaldoAwal([['accId' => '1110', 'dk' => 'D', 'baru' => 5.0], ['accId' => '2110', 'dk' => 'K', 'baru' => 7.0]], 2025));

        $produk = [['productId' => 'A', 'whBaru' => 3.0, 'hpp' => 250.0]];
        $this->assertSame([['sa_year' => '2026', 'product_id' => 'A', 'sa_stockwh' => 3.0, 'hpp_product' => 250.0]],
            TutupBukuStok::barisSaldoAwal(TutupBukuStok::JENIS_MEDIS, $produk, 2025));
        $this->assertSame([['sa_year' => '2026', 'product_id' => 'A', 'sa_stockwh' => 3.0]],
            TutupBukuStok::barisSaldoAwal(TutupBukuStok::JENIS_NON_MEDIS, $produk, 2025));

        $this->assertSame([['sah_year' => '2026', 'supp_id' => 'S1', 'sah_value' => 10.0, 'sah_value_top' => 4.0]],
            TutupBukuSupplier::barisSaldoAwal([['suppId' => 'S1', 'hutangBaru' => 10.0, 'dpBaru' => 4.0]], 2025));
    }
}
