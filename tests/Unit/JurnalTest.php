<?php

namespace Tests\Unit;

use App\Support\Keuangan\Hpp;
use App\Support\Keuangan\Jurnal;
use App\Support\Keuangan\JurnalCabang;
use App\Support\Keuangan\SaldoKas;
use Illuminate\Support\Facades\DB;
use ReflectionProperty;
use Tests\TestCase;

/** Jurnal & SaldoKas: satu SELECT per cabang, digabung di PHP. Tanpa DB (SELECT dijawab tiruan). */
class JurnalTest extends TestCase
{
    private const KAS = '1112';

    private const PERSEDIAAN = '1141';

    private const HPP = '5101';

    private const NILAI_HPP = 500.0;

    protected function setUp(): void
    {
        parent::setUp();
        $konfigurasi = ['1' => '4101', '5' => '5102', '6' => '5103', '7' => '1131', '8' => '2101', '12' => '5104', '13' => '1151', '14' => '1153'];
        $this->isiCache(Jurnal::class, 'konfigurasi', $konfigurasi + [
            Hpp::CONF_PERSEDIAAN => self::PERSEDIAAN, Hpp::CONF_HPP => self::HPP, JurnalCabang::CONF_HUTANG_NON_MEDIS => '2101',
        ]);
        $this->isiCache(Hpp::class, 'cache', [2026 => ['hpp' => self::NILAI_HPP]]);
    }

    protected function tearDown(): void
    {
        $this->isiCache(Jurnal::class, 'konfigurasi', null);
        $this->isiCache(Hpp::class, 'cache', []);
        parent::tearDown();
    }

    private function isiCache(string $kelas, string $properti, mixed $nilai): void
    {
        (new ReflectionProperty($kelas, $properti))->setValue(null, $nilai);
    }

    /** @param \Closure(string $sql, array $bindingList, int $urutan): array $jawab */
    private function dbTiruan(\Closure $jawab): object
    {
        $tiruan = new class($jawab)
        {
            /** @var list<array{0:string,1:array}> */
            public array $queryList = [];

            public function __construct(private \Closure $jawab) {}

            public function select(string $sql, array $bindingList = []): array
            {
                $this->queryList[] = [$sql, $bindingList];

                return ($this->jawab)($sql, $bindingList, count($this->queryList) - 1);
            }

            public function table(): object
            {
                return new class
                {
                    public function where(): static
                    {
                        return $this;
                    }

                    public function first(): object
                    {
                        return (object) ['sa_acc_d' => 1000, 'sa_acc_k' => 40];
                    }
                };
            }
        };
        DB::swap($tiruan);

        return $tiruan;
    }

    private function barisJurnal(string $nama, string $waktu): object
    {
        return (object) ['txn_name' => $nama, 'txn_acc' => self::PERSEDIAAN, 'txn_acc_k' => '2101', 'shift' => '1', 'txn_date' => $waktu, 'txn_d' => '10', 'txn_k' => '0'];
    }

    public function test_semua_query_satu_select_tanpa_union_dan_binding_pas(): void
    {
        $tiruan = $this->dbTiruan(fn () => []);
        foreach ([Jurnal::SISI_ACC, Jurnal::SISI_ACCK] as $sisi) {
            foreach ([self::KAS, '1131', '2101'] as $accId) {
                Jurnal::baris($accId, $sisi, '2026-08-01', '2026-08-31');
            }
        }
        Jurnal::arusPerAkun([self::KAS, '1131', '2101'], '2026-08-01', '2026-08-31');
        foreach (JurnalCabang::semua() as $cabang) {
            Jurnal::barisCabang($cabang, '2026-08-01', '2026-08-31');
        }

        $this->assertNotEmpty($tiruan->queryList);
        foreach ($tiruan->queryList as [$sql, $bindingList]) {
            $this->assertDoesNotMatchRegularExpression('/\bunion\b/i', $sql);
            $this->assertSame(substr_count($sql, '?'), count($bindingList), $sql);
            $this->assertDoesNotMatchRegularExpression('/group by\s*\(/i', $sql, 'GROUP BY subquery = ORA-22818');
        }
    }

    /** API SIKEU: satu cabang, semua akun, tanpa saringan akun maupun HPP. */
    public function test_baris_cabang_tidak_menyaring_akun(): void
    {
        $tiruan = $this->dbTiruan(fn () => []);
        $this->assertSame([], Jurnal::barisCabang(JurnalCabang::semua()[0], '2026-12-01', '2026-12-31'));

        $this->assertCount(1, $tiruan->queryList);
        $this->assertSame(['1131', '2026-12-01', '2026-12-31'], $tiruan->queryList[0][1]);
        $this->assertStringNotContainsString(' in (?)', $tiruan->queryList[0][0]);
    }

    /** Urut waktu; waktu sama = urutan katalog; HPP 1 Desember sesudah transaksi jam 00:00:00. */
    public function test_baris_urut_waktu_lalu_katalog_lalu_hpp(): void
    {
        $this->dbTiruan(fn (string $sql, array $bindingList, int $urutan) => match ($urutan) {
            0 => [$this->barisJurnal('A akhir', '2026-12-05 09:00:00'), $this->barisJurnal('A awal', '2026-12-01 00:00:00')],
            1 => [$this->barisJurnal('B awal', '2026-12-01 00:00:00'), $this->barisJurnal('B pagi', '2026-12-01 07:00:00')],
            default => [],
        });

        $jurnalRows = Jurnal::baris(self::PERSEDIAAN, Jurnal::SISI_ACC, '2026-12-01', '2026-12-31');

        $this->assertSame(['A awal', 'B awal', 'HPP', 'B pagi', 'A akhir'], $jurnalRows->pluck('txn_name')->all());
        $this->assertSame([0, 1, 2, 3, 4], $jurnalRows->keys()->all());
        $this->assertEquals((object) [
            'txn_name' => 'HPP', 'txn_acc' => self::PERSEDIAAN, 'txn_acc_k' => self::HPP, 'shift' => '1',
            'txn_date' => '2026-12-01 00:00:00', 'txn_d' => 0.0, 'txn_k' => self::NILAI_HPP,
        ], $jurnalRows[2]);
    }

    public function test_hpp_pada_arus_dan_bisa_dimatikan(): void
    {
        $this->dbTiruan(fn () => []);
        $arus = fn (string $dari, bool $denganHpp) => Jurnal::arusPerAkun([self::HPP, self::PERSEDIAAN], $dari, '2026-12-31', $denganHpp);
        $nol = ['debit' => 0.0, 'kredit' => 0.0];

        $this->assertSame([
            5101 => ['debit' => self::NILAI_HPP, 'kredit' => 0.0],
            1141 => ['debit' => 0.0, 'kredit' => self::NILAI_HPP],
        ], $arus('2026-01-01', true));
        $this->assertSame([5101 => $nol, 1141 => $nol], $arus('2026-01-01', false));
        $this->assertSame([5101 => $nol, 1141 => $nol], $arus('2026-12-02', true));
    }

    public function test_hpp_pada_sisi_lawan(): void
    {
        $this->dbTiruan(fn () => []);
        $jurnalRows = Jurnal::baris(self::HPP, Jurnal::SISI_ACCK, '2026-12-01', '2026-12-31');

        $this->assertSame([[self::PERSEDIAAN, self::HPP, 0.0, self::NILAI_HPP]],
            $jurnalRows->map(fn ($row) => [$row->txn_acc, $row->txn_acc_k, $row->txn_d, $row->txn_k])->all());
    }

    /** Akun D: dijumlah SQL dari baris miliknya. Akun K: dijumlah PHP dari baris lawan. Shift tidak berpengaruh. */
    public function test_saldo_kas_dua_sisi_dan_shift(): void
    {
        foreach ([null, '1', '3'] as $shift) {
            $this->dbTiruan(fn (string $sql, array $bindingList, int $urutan) => $urutan === 0 ? [(object) ['acc' => self::KAS, 'd' => '300', 'k' => '120']] : []);
            $this->assertSame(['awal' => 1000.0, 'masuk' => 300.0, 'keluar' => 120.0, 'saldo' => 1180.0], SaldoKas::rincian(self::KAS, 'D', '2026-08-31', $shift));

            $this->dbTiruan(fn (string $sql, array $bindingList, int $urutan) => $urutan === 0
                ? [(object) ['txn_date' => '2026-08-02 08:00:00', 'txn_d' => '300', 'txn_k' => null], (object) ['txn_date' => '2026-08-01 08:00:00', 'txn_d' => '0', 'txn_k' => '120']]
                : []);
            $this->assertSame(['awal' => 40.0, 'masuk' => 120.0, 'keluar' => 300.0, 'saldo' => -140.0], SaldoKas::rincian(self::KAS, 'K', '2026-08-31', $shift));
        }
    }
}
