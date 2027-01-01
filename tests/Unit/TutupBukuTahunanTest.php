<?php

namespace Tests\Unit;

use App\Support\Keuangan\TutupBukuAkun;
use App\Support\Keuangan\TutupBukuStok;
use App\Support\Keuangan\TutupBukuSupplier;
use App\Support\Keuangan\TutupBukuTahunan;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Tutup Buku Tahunan: satu aksi untuk keempat buku, semua atau tidak sama sekali. Tanpa DB (tiruan di memori). */
class TutupBukuTahunanTest extends TestCase
{
    private const TABEL = ['sktxn_saldoawalakuns', 'sktxn_saldoawalstocks', 'sktxn_saldoawalstocksnon', 'sktxn_saldoawalhutangs'];

    private const PER_BUKU_SATU = ['Saldo Akun' => 1, 'Stok Medis' => 1, 'Stok Non-Medis' => 1, 'Hutang & DP PBF' => 1];

    /** DB tiruan: where/count/get/pluck/insert/delete, rollback saat gagal, dan catatan urutan operasi tulis. */
    private function dbTiruan(array $isi, ?string $gagalSaatMenulis = null): object
    {
        $tiruan = new class($isi, $gagalSaatMenulis)
        {
            /** @var list<string> */
            public array $catatan = [];

            public ?string $pesanSaatKunci = null;

            public function __construct(public array $isi, public ?string $gagalSaatMenulis) {}

            public function transaction(\Closure $aksi): mixed
            {
                $cadangan = $this->isi;
                try {
                    return $aksi();
                } catch (\Throwable $e) {
                    $this->isi = $cadangan;
                    throw $e;
                }
            }

            public function statement(string $sql): bool
            {
                if ($this->pesanSaatKunci !== null) {
                    throw new QueryException('oracle', $sql, [], new \Exception($this->pesanSaatKunci));
                }
                $this->catatan[] = $sql;

                return true;
            }

            /** Transaksi setahun: kosong. */
            public function select(): array
            {
                return [];
            }

            public function catatTulis(string $operasi, string $tabel): void
            {
                if ($this->gagalSaatMenulis === $tabel) {
                    throw new \RuntimeException('gagal menulis '.$tabel);
                }
                $this->catatan[] = "{$operasi} {$tabel}";
            }

            public function table(string $nama): object
            {
                return new class($this, explode(' ', $nama)[0])
                {
                    private array $syarat = [];

                    public function __construct(private object $db, private string $nama) {}

                    public function where(string $kolom, mixed $nilaiAtauOperator, mixed $nilai = null): static
                    {
                        $this->syarat[] = $nilai === null ? [$kolom, '=', $nilaiAtauOperator] : [$kolom, $nilaiAtauOperator, $nilai];

                        return $this;
                    }

                    public function __call(string $metode, array $argumen): static
                    {
                        return $this; // leftJoin, orderBy, whereNotNull: tak berpengaruh pada data uji
                    }

                    private function cocok(array $row): bool
                    {
                        foreach ($this->syarat as [$kolom, $operator, $nilai]) {
                            if ($operator === '=' ? $row[$kolom] !== $nilai : $row[$kolom] > $nilai) {
                                return false;
                            }
                        }

                        return true;
                    }

                    public function get(array $kolomList = []): Collection
                    {
                        return collect($this->db->isi[$this->nama] ?? [])->filter(fn ($row) => $this->cocok($row))
                            ->map(function ($row) use ($kolomList) {
                                foreach ($kolomList as $kolom) {
                                    if (str_contains($kolom, ' as ')) {
                                        [$asal, $alias] = explode(' as ', $kolom);
                                        $row[$alias] = $row[$asal];
                                    }
                                }

                                return (object) $row;
                            })->values();
                    }

                    public function pluck(string $nilai, ?string $kunci = null): Collection
                    {
                        return $this->get()->pluck($nilai, $kunci);
                    }

                    public function count(): int
                    {
                        return $this->get()->count();
                    }

                    public function insert(array $barisList): bool
                    {
                        $this->db->catatTulis('insert', $this->nama);
                        array_push($this->db->isi[$this->nama], ...$barisList);

                        return true;
                    }

                    public function delete(): int
                    {
                        $this->db->catatTulis('delete', $this->nama);
                        $jumlah = $this->count();
                        $this->db->isi[$this->nama] = array_values(array_filter($this->db->isi[$this->nama], fn ($row) => ! $this->cocok($row)));

                        return $jumlah;
                    }
                };
            }
        };
        DB::swap($tiruan);

        return $tiruan;
    }

    /** Satu akun, satu obat, satu barang non-medis, satu supplier; saldo awal untuk tahun-tahun yang diminta. */
    private function isiKlinik(string ...$tahunList): array
    {
        $produk = fn ($productId) => ['product_id' => $productId, 'product_name' => "Barang {$productId}", 'cost_price' => 250, 'active_status' => '1'];
        $perTahun = fn (\Closure $susunRow) => array_map($susunRow, $tahunList);

        return [
            'skacc_accountses' => [['acc_id' => '1110', 'acc_desc' => 'Kas', 'acc_dk_status' => 'D', 'gra_id' => '1', 'gra_status' => 'N', 'dk_status' => 'D']],
            'skmst_products' => [$produk('A')],
            'skmst_productnons' => [$produk('1')],
            'skmst_suppliers' => [['supp_id' => 'S1', 'supp_name' => 'PBF']],
            'sktxn_saldoawalakuns' => $perTahun(fn ($tahun) => ['sa_year' => $tahun, 'acc_id' => '1110', 'sa_acc_d' => 100, 'sa_acc_k' => 0]),
            'sktxn_saldoawalstocks' => $perTahun(fn ($tahun) => ['sa_year' => $tahun, 'product_id' => 'A', 'sa_stockwh' => 3, 'hpp_product' => 200]),
            'sktxn_saldoawalstocksnon' => $perTahun(fn ($tahun) => ['sa_year' => $tahun, 'product_id' => '1', 'sa_stockwh' => 7]),
            'sktxn_saldoawalhutangs' => $perTahun(fn ($tahun) => ['sah_year' => $tahun, 'supp_id' => 'S1', 'sah_value' => 50, 'sah_value_top' => 5]),
        ];
    }

    private function kunciSemua(): array
    {
        return array_map(fn ($tabel) => "LOCK TABLE {$tabel} IN EXCLUSIVE MODE NOWAIT", self::TABEL);
    }

    private function pastikanDitolak(string $pesan, \Closure $aksi): void
    {
        try {
            $aksi();
        } catch (DomainException $e) {
            $this->assertStringContainsString($pesan, $e->getMessage());

            return;
        }
        $this->fail("Seharusnya ditolak: {$pesan}");
    }

    public function test_proses_menulis_keempat_buku_sesudah_semua_tabel_dikunci(): void
    {
        $db = $this->dbTiruan($this->isiKlinik('2025'));

        $this->assertSame(self::PER_BUKU_SATU, TutupBukuTahunan::proses(2025));
        $this->assertSame([...$this->kunciSemua(), ...array_map(fn ($tabel) => "insert {$tabel}", self::TABEL)], $db->catatan);
        $this->assertSame(self::PER_BUKU_SATU, TutupBukuTahunan::jumlahPerBuku(2025), 'Saldo awal tahun T tidak tersentuh.');

        $harapan = $this->isiKlinik('2025', '2026');
        $harapan['sktxn_saldoawalstocks'][1]['hpp_product'] = 250; // harga beli master saat ini
        $this->assertEquals($harapan, $db->isi);
    }

    public static function tabelSaldoAwal(): array
    {
        return array_combine(self::TABEL, array_map(fn ($tabel) => [$tabel], self::TABEL));
    }

    #[DataProvider('tabelSaldoAwal')]
    public function test_proses_ditolak_bila_satu_buku_saja_sudah_berisi(string $tabel): void
    {
        $isi = $this->isiKlinik('2025');
        $isi[$tabel] = $this->isiKlinik('2025', '2026')[$tabel];
        $db = $this->dbTiruan($isi);

        $this->pastikanDitolak('Batalkan dulu tutup buku 2025', fn () => TutupBukuTahunan::proses(2025));
        $this->assertSame($this->kunciSemua(), $db->catatan);
        $this->assertSame($isi, $db->isi);
    }

    #[DataProvider('tabelSaldoAwal')]
    public function test_batal_ditolak_bila_satu_buku_saja_sudah_punya_tahun_sesudahnya(string $tabel): void
    {
        $isi = $this->isiKlinik('2025', '2026');
        $isi[$tabel] = $this->isiKlinik('2025', '2026', '2027')[$tabel];
        $db = $this->dbTiruan($isi);

        $this->pastikanDitolak('Batalkan dulu tutup buku 2026', fn () => TutupBukuTahunan::batal(2025));
        $this->assertSame($isi, $db->isi);
    }

    public function test_batal_menghapus_keempat_buku_lalu_bisa_proses_ulang(): void
    {
        Log::spy();
        $db = $this->dbTiruan($this->isiKlinik('2025', '2026'));

        $this->assertSame(self::PER_BUKU_SATU, TutupBukuTahunan::batal(2025));
        $this->assertSame([...$this->kunciSemua(), ...array_map(fn ($tabel) => "delete {$tabel}", self::TABEL)], $db->catatan);
        $this->assertSame($this->isiKlinik('2025'), $db->isi);

        $this->pastikanDitolak('belum diproses', fn () => TutupBukuTahunan::batal(2025));
        $this->assertSame(self::PER_BUKU_SATU, TutupBukuTahunan::proses(2025));
    }

    /** Monolog memotong array > 1.000 isi: semua baris yang dihapus harus tetap tercatat. */
    public function test_semua_baris_yang_dihapus_masuk_log(): void
    {
        $tercatat = [];
        Log::shouldReceive('info')->andReturnUsing(function ($pesan, $isi) use (&$tercatat) {
            $this->assertLessThanOrEqual(500, count($isi['baris']));
            array_push($tercatat, ...array_column($isi['baris'], 'product_id'));
        });
        $isi = $this->isiKlinik('2025');
        $isi['sktxn_saldoawalstocks'] = array_map(fn ($no) => ['sa_year' => '2026', 'product_id' => "P{$no}", 'sa_stockwh' => 1, 'hpp_product' => 1], range(1, 1201));
        $this->dbTiruan($isi);

        TutupBukuTahunan::batal(2025);

        $this->assertSame(array_map(fn ($no) => "P{$no}", range(1, 1201)), $tercatat);
    }

    #[DataProvider('tabelSaldoAwal')]
    public function test_satu_buku_gagal_berarti_tidak_ada_yang_berubah(string $tabel): void
    {
        Log::spy();
        foreach ([['proses', $this->isiKlinik('2025')], ['batal', $this->isiKlinik('2025', '2026')]] as [$aksi, $isi]) {
            $db = $this->dbTiruan($isi, gagalSaatMenulis: $tabel);
            try {
                TutupBukuTahunan::$aksi(2025);
                $this->fail('Seharusnya gagal.');
            } catch (\RuntimeException $e) {
                $this->assertSame("gagal menulis {$tabel}", $e->getMessage());
            }
            $this->assertSame($isi, $db->isi);
        }
    }

    public function test_tabel_sedang_dikunci_pengguna_lain(): void
    {
        $db = $this->dbTiruan($this->isiKlinik('2025'));
        $db->pesanSaatKunci = 'ORA-00054: resource busy and acquire with NOWAIT specified';
        $this->pastikanDitolak('Coba lagi sebentar', fn () => TutupBukuTahunan::proses(2025));

        $db->pesanSaatKunci = 'ORA-00942: table or view does not exist';
        $this->expectException(QueryException::class);
        TutupBukuTahunan::proses(2025);
    }

    public static function perbandingan(): array
    {
        $akun = fn ($accId, $saldoDebit, $saldoKredit) => ['acc_id' => $accId, 'sa_acc_d' => $saldoDebit, 'sa_acc_k' => $saldoKredit];
        $hutang = fn ($suppId, $saldoHutang, $saldoDp) => ['supp_id' => $suppId, 'sah_value' => $saldoHutang, 'sah_value_top' => $saldoDp];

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
    public function test_hitung_saldo_berbeda(string $namaBuku, array $saldoHitungRows, array $saldoTersimpanRows, int $harapan): void
    {
        $this->assertSame($harapan, TutupBukuTahunan::hitungSaldoBerbeda($namaBuku, $saldoHitungRows, $saldoTersimpanRows));
    }

    public function test_baris_saldo_awal_per_jenis(): void
    {
        $this->assertSame([
            ['sa_year' => '2026', 'acc_id' => '1110', 'sa_acc_d' => 5.0, 'sa_acc_k' => 0],
            ['sa_year' => '2026', 'acc_id' => '2110', 'sa_acc_d' => 0, 'sa_acc_k' => 7.0],
        ], TutupBukuAkun::barisSaldoAwal([['accId' => '1110', 'sisiDebitKredit' => 'D', 'saldoHitung' => 5.0], ['accId' => '2110', 'sisiDebitKredit' => 'K', 'saldoHitung' => 7.0]], 2025));

        $produk = [['productId' => 'A', 'stokGudangHitung' => 3.0, 'hpp' => 250.0]];
        $this->assertSame([['sa_year' => '2026', 'product_id' => 'A', 'sa_stockwh' => 3.0, 'hpp_product' => 250.0]],
            TutupBukuStok::barisSaldoAwal(TutupBukuStok::JENIS_MEDIS, $produk, 2025));
        $this->assertSame([['sa_year' => '2026', 'product_id' => 'A', 'sa_stockwh' => 3.0]],
            TutupBukuStok::barisSaldoAwal(TutupBukuStok::JENIS_NON_MEDIS, $produk, 2025));

        $this->assertSame([['sah_year' => '2026', 'supp_id' => 'S1', 'sah_value' => 10.0, 'sah_value_top' => 4.0]],
            TutupBukuSupplier::barisSaldoAwal([['suppId' => 'S1', 'hutangHitung' => 10.0, 'dpHitung' => 4.0]], 2025));
    }
}
