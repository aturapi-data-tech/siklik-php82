<?php

namespace Tests\Unit\Properti;

use App\Support\Pcare\EmrPcare;
use App\Support\Pcare\McuPcare;
use Tests\Support\Acak;
use Tests\TestCase;

/**
 * Properti App\Support\Pcare\McuPcare (Tests\TestCase karena badan() membaca config()).
 * Tanpa DB.
 */
class McuPcareTest extends TestCase
{
    private const N = 400;

    private static function fieldList(): array
    {
        $hasil = [];
        foreach (McuPcare::GRUP as $field) {
            foreach (array_keys($field) as $nama) {
                $hasil[rtrim($nama, '*')] = str_ends_with($nama, '*');
            }
        }

        return $hasil; // kunci => apakah teks
    }

    private static function isianAcak(bool $teksBolehNol = true): array
    {
        $isian = [];
        foreach (self::fieldList() as $kunci => $teks) {
            if (Acak::bool(20)) {
                continue; // kunci absen
            }
            $isian[$kunci] = $teks
                ? Acak::pilih(array_merge(['', Acak::spasi(), Acak::teks(15, 'abc NORMAL', 1)], $teksBolehNol ? ['0'] : []))
                : Acak::pilih(['', '0', Acak::teksAngka(), (string) mt_rand(1, 400), mt_rand(1, 400), Acak::teks(4)]);
        }

        return $isian;
    }

    /** isianAwal: kunci = semua field (tanpa '*'); pra-isi hanya tensi (dari EmrPcare) & GDS numerik, sisanya ''. */
    public function test_isian_awal(): void
    {
        $kosakata = ['pemeriksaan', 'tandaVital', 'sistolik', 'distolik', 'gda', 'nutrisi', 'pemeriksaanFisik', 'sistole', 'diastole'];
        Acak::untukSetiap(self::N, fn () => Acak::pasang(
            Acak::bersarang($kosakata, 3),
            'pemeriksaan.tandaVital',
            ['sistolik' => Acak::skalar(), 'distolik' => Acak::skalar(), 'gda' => Acak::skalar()]
        ), function (array $emr) {
            $isian = McuPcare::isianAwal($emr);
            $this->assertSame(array_keys(self::fieldList()), array_keys($isian));
            $tv = EmrPcare::tandaVital($emr);
            $this->assertSame($tv['sistole'] ?: '', $isian['tekananDarahSistole']);
            $this->assertSame($tv['diastole'] ?: '', $isian['tekananDarahDiastole']);
            $gds = $emr['pemeriksaan']['tandaVital']['gda'];
            $this->assertSame(is_numeric($gds) ? $gds : '', $isian['gulaDarahSewaktu']);
            foreach ($isian as $kunci => $nilai) {
                if (!in_array($kunci, ['tekananDarahSistole', 'tekananDarahDiastole', 'gulaDarahSewaktu'], true)) {
                    $this->assertSame('', $nilai, $kunci);
                }
            }
        });
    }

    /** badan: numerik kosong/bukan angka → 0, angka (koma = titik) → float; teks kosong → null. */
    public function test_badan_bentuk_payload(): void
    {
        Acak::untukSetiap(self::N, fn () => self::isianAcak(), function (array $isian) {
            $badan = McuPcare::badan($isian, '0114U001', '01-12-2026', 7);
            $this->assertSame(7, $badan['kdMCU']);
            $this->assertSame('0114U001', $badan['noKunjungan']);
            foreach (self::fieldList() as $kunci => $teks) {
                $this->assertArrayHasKey($kunci, $badan);
                $mentah = trim((string) ($isian[$kunci] ?? ''));
                if ($teks) {
                    $this->assertSame($mentah === '' ? null : $mentah, $badan[$kunci], $kunci);
                } else {
                    $angka = str_replace(',', '.', $mentah);
                    $this->assertSame(is_numeric($angka) ? (float) $angka : 0.0, $badan[$kunci], $kunci);
                }
            }
        });
    }

    /** Edit ulang: isianDariRespons(badan(x)) lalu badan lagi = badan(x) — untuk field NUMERIK. */
    public function test_round_trip_edit_numerik(): void
    {
        Acak::untukSetiap(self::N, fn () => self::isianAcak(false), function (array $isian) {
            $badan = McuPcare::badan($isian, 'K1', '01-12-2026');
            $ulang = McuPcare::badan(McuPcare::isianDariRespons($badan), 'K1', '01-12-2026');
            foreach (self::fieldList() as $kunci => $teks) {
                if (!$teks) {
                    $this->assertEquals($badan[$kunci], $ulang[$kunci], $kunci);
                }
            }
        });
    }

    /**
     * Edit ulang untuk field TEKS (EKG, Echo, Radiologi, Funduskopi, Pemeriksaan Lain, Keterangan):
     * yang dikirim harus kembali sama setelah dibuka & disimpan ulang.
     *
     * DULU TEMUAN (diperbaiki 1 Des 2026): isianDariRespons() memperlakukan '0' sebagai "tidak diperiksa" untuk SEMUA field,
     * termasuk teks — keterangan "0" yang tersimpan di PCare hilang (jadi null) saat diedit ulang.
     */
    public function test_round_trip_edit_teks(): void
    {
        Acak::untukSetiap(self::N, fn () => self::isianAcak(true), function (array $isian) {
            $badan = McuPcare::badan($isian, 'K1', '01-12-2026');
            $ulang = McuPcare::badan(McuPcare::isianDariRespons($badan), 'K1', '01-12-2026');
            $this->assertSame($badan, $ulang);
        });
    }
}
