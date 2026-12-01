<?php

namespace Tests\Unit\Properti;

use App\Support\HasilLab;
use PHPUnit\Framework\TestCase;
use Tests\Support\Acak;

/**
 * Properti App\Support\HasilLab — hasil lab × unit_convert.
 *
 * Bug yang dijaga: commit 3f7b123 "unit_convert lab" — hasil lab dikirim ke SATUSEHAT tanpa dikali
 * unit_convert. Docblock: yang dibaca klinisi DAN yang keluar dari siklik = hasil × unit_convert,
 * aktif hanya bila lowhigh_status = 'Y'.
 */
class HasilLabTest extends TestCase
{
    private const N = 600;

    private static function pengaliAcak(): mixed
    {
        return Acak::pilih([1, 10, 1000, 1000000, '1000', '0.001', 0.1, 2.5, '100', 100]);
    }

    private static function hasilAngkaTitik(): string
    {
        return Acak::pilih([
            (string) mt_rand(0, 500),
            mt_rand(0, 500) . '.' . mt_rand(0, 99),
            Acak::spasi() . mt_rand(1, 99) . '.' . mt_rand(1, 9) . Acak::spasi(),
            '0.' . str_pad((string) mt_rand(0, 999), 3, '0', STR_PAD_LEFT),
        ]);
    }

    /** lowhigh_status selain 'Y' → tampil = hasil apa adanya (trim), kirim = angka alat tanpa pengali. */
    public function test_konversi_hanya_bila_lowhigh_y(): void
    {
        Acak::untukSetiap(self::N, fn () => [
            Acak::pilih([self::hasilAngkaTitik(), Acak::teks(8), Acak::teksAngka()]),
            self::pengaliAcak(),
            Acak::pilih(['N', 'K', '', null, 'y', ' Y', 'YES']),
        ], function (array $k) {
            [$hasil, $pengali, $status] = $k;
            $this->assertSame(trim($hasil), HasilLab::teksTampil($hasil, $pengali, $status));
            $this->assertSame(HasilLab::nilaiKirim($hasil, 1, 'Y'), HasilLab::nilaiKirim($hasil, $pengali, $status));
        });
    }

    /** unit_convert kosong / 0 / bukan angka diperlakukan sebagai pengali 1. */
    public function test_pengali_tak_sah_sama_dengan_satu(): void
    {
        Acak::untukSetiap(self::N, fn () => [self::hasilAngkaTitik(), Acak::pilih([null, 0, '0', '', 'abc', false, '0.0'])], function (array $k) {
            [$hasil, $pengali] = $k;
            $this->assertSame(HasilLab::teksTampil($hasil, 1, 'Y'), HasilLab::teksTampil($hasil, $pengali, 'Y'));
            $this->assertSame(HasilLab::nilaiKirim($hasil, 1, 'Y'), HasilLab::nilaiKirim($hasil, $pengali, 'Y'));
        });
    }

    /** Bug 3f7b123: nilai kirim = hasil × unit_convert (dibulatkan 4 desimal) bila 'Y'. */
    public function test_nilai_kirim_dikali_unit_convert(): void
    {
        Acak::untukSetiap(self::N, fn () => [self::hasilAngkaTitik(), self::pengaliAcak()], function (array $k) {
            [$hasil, $pengali] = $k;
            $this->assertSame(round((float) trim($hasil) * (float) $pengali, 4), HasilLab::nilaiKirim($hasil, $pengali, 'Y'));
        });
    }

    /** Hasil teks (bukan angka) → tampil apa adanya, kirim null. */
    public function test_hasil_teks_tidak_dikonversi(): void
    {
        Acak::untukSetiap(self::N, fn () => [Acak::pilih(['NEGATIF', 'POSITIF (+)', 'Reactive', '1-2', Acak::teks(6, 'abcXYZ+-()', 1)]), self::pengaliAcak()], function (array $k) {
            [$hasil, $pengali] = $k;
            $this->assertSame(trim($hasil), HasilLab::teksTampil($hasil, $pengali, 'Y'));
            $this->assertNull(HasilLab::nilaiKirim($hasil, $pengali, 'Y'));
        });
    }

    /**
     * Yang DIBACA klinisi (teksTampil) dan yang KELUAR (nilaiKirim) adalah angka yang sama
     * (selisih hanya pembulatan tampilan: 0 desimal bila pengali >= 1000, 2 desimal bila tidak).
     * Hasil bertitik desimal.
     */
    public function test_tampil_dan_kirim_sepakat_titik_desimal(): void
    {
        Acak::untukSetiap(self::N, fn () => [self::hasilAngkaTitik(), self::pengaliAcak()], function (array $k) {
            [$hasil, $pengali] = $k;
            $this->assertKonsisten($hasil, $pengali);
        });
    }

    /**
     * Sama dengan di atas untuk hasil berKOMA desimal ("12,5") yang lazim diketik petugas.
     *
     * DULU TEMUAN (diperbaiki 1 Des 2026): nilaiKirim() membaca koma sebagai titik (12,5 × 1000 = 12500 dikirim ke SATUSEHAT),
     * tetapi teksTampil() menganggap "12,5" bukan angka dan menampilkannya TANPA dikali → klinisi
     * melihat 12,5 sementara SATUSEHAT menerima 12500.
     */
    public function test_tampil_dan_kirim_sepakat_koma_desimal(): void
    {
        Acak::untukSetiap(self::N, fn () => [mt_rand(0, 500) . ',' . mt_rand(1, 99), self::pengaliAcak()], function (array $k) {
            [$hasil, $pengali] = $k;
            $this->assertKonsisten($hasil, $pengali);
        });
    }

    private function assertKonsisten(string $hasil, mixed $pengali): void
    {
        $kirim = HasilLab::nilaiKirim($hasil, $pengali, 'Y');
        $tampil = HasilLab::teksTampil($hasil, $pengali, 'Y');
        $this->assertNotNull($kirim);
        if ((float) $pengali >= 1000) {
            $this->assertMatchesRegularExpression('/^-?[\d,]+$/', $tampil);
            $this->assertEqualsWithDelta($kirim, (float) str_replace(',', '', $tampil), 0.5 + 1e-9, "tampil '$tampil' vs kirim $kirim");
        } else {
            $this->assertTrue(is_numeric($tampil), "tampil '$tampil' bukan angka");
            $this->assertEqualsWithDelta($kirim, (float) $tampil, 0.005 + 1e-9, "tampil '$tampil' vs kirim $kirim");
            $this->assertDoesNotMatchRegularExpression('/\.\d*0$|\.$/', $tampil, 'nol/titik di ekor tidak dibuang');
        }
    }
}
