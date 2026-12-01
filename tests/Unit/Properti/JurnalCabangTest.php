<?php

namespace Tests\Unit\Properti;

use App\Support\Keuangan\Jurnal;
use App\Support\Keuangan\JurnalCabang;
use PHPUnit\Framework\TestCase;
use Tests\Support\Acak;

/**
 * Properti Jurnal::kunciCabang() + katalog JurnalCabang::semua() (keduanya murni).
 * Jurnal::barisCabang() menembak DB → tidak diuji.
 */
class JurnalCabangTest extends TestCase
{
    private const N = 400;

    private const KOLOM = ['label', 'akun', 'akunLawan', 'tanggal', 'debit', 'kredit', 'from', 'where'];

    /** Kunci = 12 heksa, deterministik, dan UNIK di seluruh katalog (API SIKEU mengenali cabang lewat kunci ini). */
    public function test_kunci_katalog_unik_dan_berbentuk_tetap(): void
    {
        $katalog = JurnalCabang::semua();
        $kunciList = array_map([Jurnal::class, 'kunciCabang'], $katalog);
        foreach ($kunciList as $kunci) {
            $this->assertMatchesRegularExpression('/^[0-9a-f]{12}$/', $kunci);
        }
        $this->assertSame(count($kunciList), count(array_unique($kunciList)), 'dua cabang berbagi kunci');
        $this->assertSame($kunciList, array_map([Jurnal::class, 'kunciCabang'], JurnalCabang::semua()));
    }

    /** Katalog: semua kolom ada & bertipe string; jumlah genap (pasangan cermin); pasangan menukar debit↔kredit. */
    public function test_katalog_berpasangan_cermin(): void
    {
        $katalog = JurnalCabang::semua();
        $this->assertTrue(array_is_list($katalog));
        $this->assertSame(0, count($katalog) % 2);
        foreach ($katalog as $i => $cabang) {
            foreach (self::KOLOM as $kolom) {
                $this->assertIsString($cabang[$kolom] ?? null, "cabang $i kolom $kolom");
            }
        }
        for ($i = 0; $i < count($katalog); $i += 2) {
            [$a, $b] = [$katalog[$i], $katalog[$i + 1]];
            $this->assertSame($a['debit'], $b['kredit'], "pasangan $i");
            $this->assertSame($a['kredit'], $b['debit'], "pasangan $i");
            $this->assertSame(strtolower($a['tanggal']), strtolower($b['tanggal']), "pasangan $i");
        }
    }

    /**
     * Docblock: kunci berubah HANYA bila definisi cabang diubah — mengubah satu kolom mana pun
     * mengubah kunci; menyalin definisi yang sama memberi kunci sama.
     */
    public function test_kunci_berubah_bila_definisi_berubah(): void
    {
        $katalog = JurnalCabang::semua();
        Acak::untukSetiap(self::N, fn () => [mt_rand(0, count($katalog) - 1), Acak::pilih(self::KOLOM), Acak::teks(6, 'abcdefghij0123456789 ', 1)], function (array $k) use ($katalog) {
            [$i, $kolom, $tambahan] = $k;
            $cabang = $katalog[$i];
            $salinan = unserialize(serialize($cabang));
            $this->assertSame(Jurnal::kunciCabang($cabang), Jurnal::kunciCabang($salinan));

            $ubah = $cabang;
            $ubah[$kolom] .= $tambahan;
            $this->assertNotSame(Jurnal::kunciCabang($cabang), Jurnal::kunciCabang($ubah));
        });
    }
}
