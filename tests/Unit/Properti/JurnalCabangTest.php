<?php

namespace Tests\Unit\Properti;

use App\Support\Keuangan\Jurnal;
use App\Support\Keuangan\JurnalCabang;
use PHPUnit\Framework\TestCase;
use Tests\Support\Acak;

/**
 * Properti Jurnal::kunciCabang() + katalog JurnalCabang::semua() (keduanya murni).
 * SQL yang dibangun dari katalog ini diuji di tests/Unit/JurnalTest.php.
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

    /** Katalog: semua kolom ada & bertipe string; jumlah genap (pasangan cermin); pasangan menukar akun↔lawan dan debit↔kredit pada tabel & tanggal yang sama. */
    public function test_katalog_lengkap_dan_berpasangan_cermin(): void
    {
        $katalog = JurnalCabang::semua();
        $this->assertTrue(array_is_list($katalog));
        $this->assertSame(0, count($katalog) % 2);
        foreach ($katalog as $nomor => $cabang) {
            $this->assertEqualsCanonicalizing(self::KOLOM, array_keys(array_diff_key($cabang, ['sumber' => true])), "cabang $nomor");
            foreach (self::KOLOM as $kolom) {
                $this->assertIsString($cabang[$kolom], "cabang $nomor kolom $kolom");
                if ($kolom !== 'where') {
                    $this->assertNotSame('', trim($cabang[$kolom]), "cabang $nomor kolom $kolom kosong");
                }
            }
            // Binding disusun Jurnal::sqlCabang; tanda tanya di katalog menggeser urutannya.
            $this->assertStringNotContainsString('?', implode(' ', $cabang), "cabang $nomor");
        }
        for ($nomor = 0; $nomor < count($katalog); $nomor += 2) {
            [$cabangPertama, $cabangKedua] = [$katalog[$nomor], $katalog[$nomor + 1]];
            $this->assertSame($cabangPertama['debit'], $cabangKedua['kredit'], "pasangan $nomor");
            $this->assertSame($cabangPertama['kredit'], $cabangKedua['debit'], "pasangan $nomor");
            $this->assertSame(strtolower($cabangPertama['tanggal']), strtolower($cabangKedua['tanggal']), "pasangan $nomor");
            $tabelSumber = fn (array $cabang) => strtolower(strtok($cabang['from'], ' ,'));
            $this->assertSame($tabelSumber($cabangPertama), $tabelSumber($cabangKedua), "pasangan $nomor");
            foreach ([[$cabangPertama, $cabangKedua], [$cabangKedua, $cabangPertama]] as [$cabang, $cermin]) {
                // Kas TU: kedua akun berupa kolom tabel master, jadi lawannya ditulis subquery ke master milik cermin.
                if (preg_match('/^\(select y\.acc_id from \w+ x,(\w+) y /i', $cabang['akunLawan'], $cocok)) {
                    $this->assertStringContainsStringIgnoringCase("{$cocok[1]} b", $cermin['from'], "pasangan $nomor");

                    continue;
                }
                $this->assertSame($cabang['akunLawan'], $cermin['akun'], "pasangan $nomor");
            }
            $this->assertSame($cabangPertama['sumber'] ?? null, $cabangKedua['sumber'] ?? null, "pasangan $nomor");
        }
    }

    /**
     * Docblock: kunci berubah HANYA bila definisi cabang diubah — mengubah satu kolom mana pun
     * mengubah kunci; menyalin definisi yang sama memberi kunci sama.
     */
    public function test_kunci_berubah_bila_definisi_berubah(): void
    {
        $katalog = JurnalCabang::semua();
        Acak::untukSetiap(self::N, fn () => [mt_rand(0, count($katalog) - 1), Acak::pilih(self::KOLOM), Acak::teks(6, 'abcdefghij0123456789 ', 1)], function (array $contohUji) use ($katalog) {
            [$nomor, $kolom, $tambahan] = $contohUji;
            $cabang = $katalog[$nomor];
            $salinan = unserialize(serialize($cabang));
            $this->assertSame(Jurnal::kunciCabang($cabang), Jurnal::kunciCabang($salinan));

            $ubah = $cabang;
            $ubah[$kolom] .= $tambahan;
            $this->assertNotSame(Jurnal::kunciCabang($cabang), Jurnal::kunciCabang($ubah));
        });
    }
}
