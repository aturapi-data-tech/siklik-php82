<?php

namespace Tests\Unit\Properti;

use App\Support\RisikoJatuh;
use PHPUnit\Framework\TestCase;
use Tests\Support\Acak;

/**
 * Properti App\Support\RisikoJatuh::terakhir() — penanda risiko jatuh dari deret penilaian EMR.
 */
class RisikoJatuhTest extends TestCase
{
    private const N = 500;

    private const KATEGORI = ['Rendah', 'Sedang', 'Tinggi', '', 'tinggi'];

    private static function entri(int $timestamp): array
    {
        return [
            'tglPenilaian' => date('d/m/Y H:i:s', $timestamp),
            'petugasPenilai' => Acak::teks(6),
            'resikoJatuh' => [
                'resikoJatuh' => Acak::pilih(['Ya', 'Tidak']),
                'resikoJatuhMetode' => [
                    'resikoJatuhMetode' => Acak::pilih(['Skala Morse', 'Humpty Dumpty']),
                    'resikoJatuhMetodeScore' => mt_rand(0, 125),
                ],
                'kategoriResiko' => Acak::pilih(self::KATEGORI),
            ],
        ];
    }

    /** Deret entri bertanggal sah dan BERBEDA semua (urutan array acak, tidak kronologis). */
    private static function deretBertanggal(): array
    {
        $tsList = [];
        for ($i = 0, $n = mt_rand(0, 6); $i < $n; $i++) {
            $tsList[1_700_000_000 + mt_rand(0, 60_000_000)] = true;
        }

        return array_map(fn ($ts) => self::entri($ts), array_keys($tsList));
    }

    /** Bentuk keluaran: [] atau {kategori ∈ Sedang/Tinggi, metode, skor, tgl}. */
    public function test_bentuk_keluaran(): void
    {
        Acak::untukSetiap(self::N, function () {
            $deret = self::deretBertanggal();
            foreach ($deret as $i => $e) {
                if (Acak::bool(20)) {
                    $deret[$i]['tglPenilaian'] = Acak::pilih(['', '2026-06-05 09:30:00', Acak::teks(8), null]);
                }
            }

            return ['penilaian' => ['resikoJatuh' => $deret]];
        }, function (array $emr) {
            $hasil = RisikoJatuh::terakhir($emr);
            if ($hasil === []) {
                $this->addToAssertionCount(1);

                return;
            }
            $this->assertSame(['kategori', 'metode', 'skor', 'tgl'], array_keys($hasil));
            $this->assertContains($hasil['kategori'], RisikoJatuh::KATEGORI_BERPENANDA);
            $this->assertIsString($hasil['skor']);
        });
    }

    /**
     * Docblock: "terakhir" = tglPenilaian paling baru, BUKAN entri paling belakang (tanggal bisa diisi
     * mundur). Jadi untuk tanggal sah & berbeda, hasil tidak bergantung urutan array.
     */
    public function test_tak_bergantung_urutan_array(): void
    {
        Acak::untukSetiap(self::N, fn () => self::deretBertanggal(), function (array $deret) {
            $acak = $deret;
            shuffle($acak);
            $this->assertSame(
                RisikoJatuh::terakhir(['penilaian' => ['resikoJatuh' => $deret]]),
                RisikoJatuh::terakhir(['penilaian' => ['resikoJatuh' => $acak]])
            );
            $this->assertSame(
                RisikoJatuh::terakhir(['penilaian' => ['resikoJatuh' => $deret]]),
                RisikoJatuh::terakhir(['penilaian' => ['resikoJatuh' => array_reverse($deret)]])
            );
        });
    }

    /** Yang dipakai adalah entri bertanggal terbaru; bila kategorinya Rendah, penanda hilang walau entri lama Tinggi. */
    public function test_memakai_penilaian_terbaru(): void
    {
        Acak::untukSetiap(self::N, fn () => self::deretBertanggal(), function (array $deret) {
            $hasil = RisikoJatuh::terakhir(['penilaian' => ['resikoJatuh' => $deret]]);
            if ($deret === []) {
                $this->assertSame([], $hasil);

                return;
            }
            $terbaru = null;
            foreach ($deret as $e) {
                $ts = \DateTime::createFromFormat('d/m/Y H:i:s', $e['tglPenilaian'])->getTimestamp();
                if ($terbaru === null || $ts > $terbaru[0]) {
                    $terbaru = [$ts, $e];
                }
            }
            $e = $terbaru[1];
            if (in_array($e['resikoJatuh']['kategoriResiko'], RisikoJatuh::KATEGORI_BERPENANDA, true)) {
                $this->assertSame([
                    'kategori' => $e['resikoJatuh']['kategoriResiko'],
                    'metode' => $e['resikoJatuh']['resikoJatuhMetode']['resikoJatuhMetode'],
                    'skor' => (string) $e['resikoJatuh']['resikoJatuhMetode']['resikoJatuhMetodeScore'],
                    'tgl' => $e['tglPenilaian'],
                ], $hasil);
            } else {
                $this->assertSame([], $hasil);
            }
        });
    }

    /** Node bentuk lama siklik-lite (OBJEK, bukan deret) dan EMR sampah → [] tanpa galat. */
    public function test_bentuk_lama_dan_sampah(): void
    {
        $kosakata = ['penilaian', 'resikoJatuh', 'skalaMorse', 'skalaHumptyDumpty', 'tglPenilaian', 'kategoriResiko', 'resikoJatuhMetode', 'resikoJatuhMetodeScore'];
        Acak::untukSetiap(self::N, fn () => Acak::bool(30)
            ? ['penilaian' => ['resikoJatuh' => ['skalaMorse' => Acak::bersarang($kosakata, 2), 'skalaHumptyDumpty' => []]]]
            : ['penilaian' => ['resikoJatuh' => array_values(Acak::bersarang($kosakata, 3))]], function (array $emr) {
                $hasil = RisikoJatuh::terakhir($emr);
                if (!array_is_list($emr['penilaian']['resikoJatuh'])) {
                    $this->assertSame([], $hasil);
                }
                $this->assertTrue($hasil === [] || in_array($hasil['kategori'], RisikoJatuh::KATEGORI_BERPENANDA, true));
            });
    }
}
