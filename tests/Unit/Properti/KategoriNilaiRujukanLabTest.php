<?php

namespace Tests\Unit\Properti;

use App\Support\KategoriNilaiRujukanLab as K;
use PHPUnit\Framework\TestCase;
use Tests\Support\Acak;

/**
 * Properti fungsi MURNI App\Support\KategoriNilaiRujukanLab (jenis nilai rujukan 'K').
 * untukItem/kritis/labelHasil menyentuh DB → tidak diuji di sini.
 */
class KategoriNilaiRujukanLabTest extends TestCase
{
    private const N = 600;

    /** Kosakata teks hasil lab yang nyata + pola wildcard. */
    private const KATA = ['NEGATIF', 'NEG', '-', 'POSITIF', 'POS', '+', '+1', '+2', '+3', '(+)', 'REACTIVE', 'NON-REACTIVE',
        'NON REACTIVE', 'Reactive (Remang)', 'BORDERLINE', 'A', 'B', 'O', 'AB', '"O" RH (+)', 'AMORF PHOSPAT', '1/80', '1/160'];

    private const POLA_WILDCARD = ['*', 'POS*', '+*', '*REACTIVE', '1/*'];

    /** Satu baris kategori berbentuk sama dengan untukItem(). */
    private static function kategoriAcak(int $urut): array
    {
        $teks = Acak::bool(60);
        $nilaiTeks = '';
        if ($teks) {
            $alternatif = [];
            for ($i = 0, $n = mt_rand(1, 3); $i < $n; $i++) {
                $alternatif[] = Acak::bool(80) ? Acak::pilih(self::KATA) : Acak::pilih(self::POLA_WILDCARD);
            }
            $nilaiTeks = implode('|', $alternatif);
        }
        $min = !$teks && Acak::bool(75) ? (float) mt_rand(0, 10) : null;
        $max = !$teks && Acak::bool(75) ? (float) mt_rand((int) ($min ?? 0), 20) : null;

        return [
            'urut' => $urut,
            'nilaiMin' => $min,
            'nilaiMax' => $max,
            'nilaiTeks' => $nilaiTeks,
            'label' => Acak::pilih(['NEGATIF', 'POSITIF', 'BORDERLINE', 'NORMAL', 'Gol A']),
            'status' => Acak::pilih(['N', 'N', 'B', 'A']),
            'kritis' => Acak::bool(10),
        ];
    }

    private static function daftarAcak(int $maks = 5): array
    {
        $jumlah = mt_rand(0, $maks);

        return $jumlah === 0 ? [] : array_map(fn ($i) => self::kategoriAcak($i), range(1, $jumlah));
    }

    /** Hasil acak; bila $daftar diberi, 40% diambil dari alternatif baris-barisnya (supaya sering cocok). */
    private static function hasilAcak(array $daftar = []): string
    {
        $altList = [];
        foreach ($daftar as $kategori) {
            foreach (explode('|', $kategori['nilaiTeks']) as $alt) {
                if (trim($alt) !== '' && !str_contains($alt, '*')) {
                    $altList[] = $alt;
                }
            }
        }
        if ($altList !== [] && Acak::bool(40)) {
            $alt = Acak::pilih($altList);

            return Acak::pilih([$alt, mb_strtolower($alt), ' ' . $alt . ' ']);
        }

        return Acak::pilih([
            Acak::pilih(self::KATA),
            mb_strtolower(Acak::pilih(self::KATA)),
            Acak::spasi() . Acak::pilih(self::KATA) . Acak::spasi(),
            'SKOR : ' . mt_rand(0, 10),
            (string) mt_rand(0, 20),
            mt_rand(0, 5) . '-' . mt_rand(5, 10),
            Acak::teks(8),
            Acak::teksUnicode(6),
            '',
        ]);
    }

    /** [hasil, daftar kategori] — hasil sering diambil dari kosakata daftar itu sendiri. */
    private static function kasusAcak(int $maks = 5): array
    {
        $daftar = self::daftarAcak($maks);

        return [self::hasilAcak($daftar), $daftar];
    }

    // ---------------------------------------------------------------- angkaDariHasil

    /** Contoh docblock + null ⇔ tak ada digit; hasil >= 0 dan = angka terbesar. */
    public function test_angka_dari_hasil(): void
    {
        $this->assertSame(2.0, K::angkaDariHasil('SKOR : 2'));
        $this->assertSame(2.0, K::angkaDariHasil('SKOR 2'));
        $this->assertSame(2.0, K::angkaDariHasil('1-2'));
        $this->assertSame(2.5, K::angkaDariHasil('2,5'));
        $this->assertNull(K::angkaDariHasil('SKOR : -'));

        Acak::untukSetiap(self::N, fn () => [Acak::teksUnicode(12), Acak::teksUnicode(12)], function (array $k) {
            [$a, $b] = $k;
            $na = K::angkaDariHasil($a);
            $this->assertSame(!preg_match('/\d/', $a), $na === null);
            if ($na !== null) {
                $this->assertGreaterThanOrEqual(0, $na);
            }
            // Gabungan dengan pemisah spasi: angka = max keduanya (batas atas rentang).
            $nb = K::angkaDariHasil($b);
            $gabung = K::angkaDariHasil($a . ' ' . $b);
            $harap = $na === null ? $nb : ($nb === null ? $na : max($na, $nb));
            if (!preg_match('/[.,]$/', $a)) { // "2," + " 5" tetap dua angka; "2." + "5" tidak terjadi karena ada spasi
                $this->assertSame($harap, $gabung);
            }
        });
    }

    // ---------------------------------------------------------------- normalisasi

    /** normalisasi idempoten, tanpa spasi/kurung/kutip, kebal pembungkus "( ... )". */
    public function test_normalisasi_idempoten(): void
    {
        Acak::untukSetiap(self::N * 2, fn () => Acak::teksUnicode(15), function (string $teks) {
            $n = K::normalisasi($teks);
            $this->assertSame($n, K::normalisasi($n));
            $this->assertDoesNotMatchRegularExpression('/[\s()\[\]"\']/u', $n);
            $this->assertSame($n, K::normalisasi(' ( ' . $teks . ' ) '));
            $this->assertSame($n, mb_strtoupper($n));
        });
    }

    /**
     * normalisasi() (dan cocokTeks/bakukanHasil/statusHasil di atasnya) tidak boleh melempar untuk
     * teks apa pun — termasuk byte non-UTF-8 (hasil Latin-1 dari alat/serial atau CLOB lama).
     * (Aman karena mb_strtoupper() lebih dulu mengganti byte rusak dengan '?' sebelum preg /u.)
     */
    public function test_normalisasi_tidak_melempar_untuk_byte_apa_pun(): void
    {
        Acak::untukSetiap(self::N, fn () => Acak::bytes(6), function (string $teks) {
            $this->assertIsString(K::normalisasi($teks));
            $this->assertIsBool(K::cocokTeks($teks, 'NEGATIF|*'));
        });
    }

    // ---------------------------------------------------------------- cocokTeks

    /** Hasil cocok dengan dirinya sendiri sebagai pola (selama tanpa '|' dan tidak kosong setelah dinormalkan). */
    public function test_cocok_teks_refleksif(): void
    {
        Acak::untukSetiap(self::N * 2, fn () => Acak::pilih([Acak::teksUnicode(10), Acak::pilih(self::KATA), Acak::teks(10, 'ab\\*.+?^$[]{}#/')]), function (string $hasil) {
            if (str_contains($hasil, '|') || K::normalisasi($hasil) === '') {
                $this->assertFalse(K::normalisasi($hasil) === '' && K::cocokTeks($hasil, '*'), 'hasil kosong cocok dengan *');

                return;
            }
            $this->assertTrue(K::cocokTeks($hasil, $hasil));
            $this->assertTrue(K::cocokTeks($hasil, '*'));
        });
    }

    /** Huruf besar/kecil, spasi, kurung, kutip tidak berpengaruh: "(+1)" = "+1", " negatif " = "NEGATIF". */
    public function test_cocok_teks_kebal_huruf_spasi_kurung(): void
    {
        Acak::untukSetiap(self::N, fn () => [Acak::pilih(self::KATA), mt_rand(0, 3)], function (array $k) {
            [$kata, $cara] = $k;
            $varian = match ($cara) {
                0 => strtolower($kata),
                1 => ' ' . $kata . ' ',
                2 => '(' . $kata . ')',
                default => '"' . str_replace(' ', '  ', $kata) . '"',
            };
            $this->assertTrue(K::cocokTeks($varian, $kata), "'$varian' vs '$kata'");
        });
    }

    /** cocokTeks(h, "a|b|c") ⇔ ada alternatif yang cocok sendiri-sendiri. */
    public function test_cocok_teks_alternatif_adalah_disjungsi(): void
    {
        Acak::untukSetiap(self::N, fn () => self::kasusAcak(3), function (array $k) {
            [$hasil, $daftar] = $k;
            foreach ($daftar as $kategori) {
                if ($kategori['nilaiTeks'] === '') {
                    continue;
                }
                $atau = false;
                foreach (explode('|', $kategori['nilaiTeks']) as $alt) {
                    $atau = $atau || K::cocokTeks($hasil, $alt);
                }
                $this->assertSame($atau, K::cocokTeks($hasil, $kategori['nilaiTeks']));
            }
        });
    }

    // ---------------------------------------------------------------- pilihanBaku / pilihanTertutup

    public function test_pilihan_baku_dan_tertutup(): void
    {
        Acak::untukSetiap(self::N, fn () => self::daftarAcak(), function (array $daftar) {
            $pilihan = K::pilihanBaku($daftar);
            $this->assertTrue(array_is_list($pilihan));
            $this->assertSame(array_values(array_unique($pilihan)), $pilihan);
            foreach ($pilihan as $p) {
                $this->assertNotSame('', $p);
                $this->assertStringNotContainsString('*', $p);
                $this->assertSame(mb_strtoupper($p), $p);
            }

            $harapTertutup = $daftar !== [];
            foreach ($daftar as $kategori) {
                $t = trim($kategori['nilaiTeks']);
                $harapTertutup = $harapTertutup && $t !== '' && $t !== '*';
            }
            $this->assertSame($harapTertutup, K::pilihanTertutup($daftar));
        });
    }

    // ---------------------------------------------------------------- bakukanHasil

    /** Keluaran huruf besar; kosong → ''; tanpa kategori → strtoupper(trim). */
    public function test_bakukan_hasil_bentuk_keluaran(): void
    {
        Acak::untukSetiap(self::N, fn () => self::kasusAcak(), function (array $k) {
            [$hasil, $daftar] = $k;
            $baku = K::bakukanHasil($hasil, $daftar);
            $this->assertSame(mb_strtoupper($baku), $baku);
            if (trim($hasil) === '') {
                $this->assertSame('', $baku);
            }
            $this->assertSame(mb_strtoupper(trim($hasil)), K::bakukanHasil($hasil, []));
        });
    }

    /**
     * Hasil tak kosong tidak pernah dibakukan menjadi kosong, dan hasil yang diubah selalu menjadi
     * salah satu pilihanBaku() (dropdown & isian ketik memakai kosakata yang sama).
     *
     * DULU TEMUAN (diperbaiki 1 Des 2026): pola dengan alternatif pertama kosong (mis. NILAI_TEKS "|NEG", salah ketik di master)
     * → bakukanHasil("neg") = "" — hasil yang diketik petugas HILANG saat dibakukan.
     */
    public function test_bakukan_hasil_tidak_menghilangkan_hasil(): void
    {
        Acak::untukSetiap(self::N, function () {
            $daftar = self::daftarAcak(3);
            if ($daftar !== [] && Acak::bool(30)) {
                $daftar[0]['nilaiTeks'] = Acak::pilih(['|', ' |', '()|', '""|']) . Acak::pilih(self::KATA);
                $daftar[0]['nilaiMin'] = $daftar[0]['nilaiMax'] = null;
            }

            return [self::hasilAcak($daftar), $daftar];
        }, function (array $k) {
            [$hasil, $daftar] = $k;
            $baku = K::bakukanHasil($hasil, $daftar);
            if (trim($hasil) !== '') {
                $this->assertNotSame('', $baku, 'hasil hilang');
            }
            if ($baku !== mb_strtoupper(trim($hasil))) {
                $this->assertContains($baku, K::pilihanBaku($daftar));
            }
        });
    }

    /**
     * bakukanHasil idempoten untuk daftar kategori yang tidak tumpang tindih (tiap kata hanya muncul
     * di satu baris — konfigurasi master yang sehat).
     */
    public function test_bakukan_hasil_idempoten_kategori_terpisah(): void
    {
        Acak::untukSetiap(self::N, function () {
            $kata = self::KATA;
            shuffle($kata); // shuffle() memakai mesin Mt19937 yang sama dengan mt_srand → terulang
            $daftar = [];
            $urut = 1;
            foreach (array_chunk(array_slice($kata, 0, mt_rand(0, 12)), mt_rand(1, 3)) as $potong) {
                $daftar[] = ['urut' => $urut++, 'nilaiMin' => null, 'nilaiMax' => null, 'nilaiTeks' => implode('|', $potong),
                    'label' => $potong[0], 'status' => 'N', 'kritis' => false];
            }

            return [self::hasilAcak($daftar), $daftar];
        }, function (array $k) {
            [$hasil, $daftar] = $k;
            // prasyarat: tidak ada dua alternatif lintas baris yang bentuk bakunya sama
            $baku = [];
            foreach ($daftar as $i => $kategori) {
                foreach (explode('|', $kategori['nilaiTeks']) as $alt) {
                    $n = K::normalisasi($alt);
                    if (isset($baku[$n]) && $baku[$n] !== $i) {
                        $this->addToAssertionCount(1);

                        return;
                    }
                    $baku[$n] = $i;
                }
            }
            $sekali = K::bakukanHasil($hasil, $daftar);
            $this->assertSame($sekali, K::bakukanHasil($sekali, $daftar));
        });
    }

    /**
     * bakukanHasil idempoten untuk daftar kategori SEMBARANG (wildcard, baris angka, urutan bebas) yang
     * lolos aturan master: tidak ada teks hasil persis yang dipakai dua baris (K::teksGanda).
     *
     * Dulu TEMUAN: bila sebuah kata muncul di dua baris, membakukan ulang bisa berpindah baris — mis.
     * baris1 "(+", baris2 "+|A": "A" → "+" → "(+". Sejak 2 Des 2026 Master Laboratorium menolak
     * konfigurasi seperti itu; data master saat itu tak punya satu pun item yang melanggar.
     */
    /** Contoh temuan lama ditolak; kata sama di SATU baris & wildcard boleh. */
    public function test_teks_ganda_contoh(): void
    {
        $baris = fn (string $teks) => ['nilaiTeks' => $teks];

        $this->assertSame(['teks' => '+', 'barisPertama' => 0, 'barisKedua' => 1],
            K::teksGanda([$baris('(+'), $baris('+|A')]));
        $this->assertNotNull(K::teksGanda([$baris('A|POSITIF'), $baris('positif|+')]));
        $this->assertNull(K::teksGanda([$baris('NEGATIF|NEG|-'), $baris('POSITIF|POS|+')]));
        $this->assertNull(K::teksGanda([$baris('NEG|neg'), $baris('POS*'), $baris('POSITIF')]));
        $this->assertNull(K::teksGanda([$baris(''), ['nilaiMin' => 1, 'nilaiMax' => 2]]));
    }

    public function test_bakukan_hasil_idempoten_kategori_sembarang(): void
    {
        Acak::untukSetiap(self::N * 2, fn () => self::kasusAcak(), function (array $k) {
            [$hasil, $daftar] = $k;
            if (K::teksGanda($daftar) !== null) {
                $this->addToAssertionCount(1); // ditolak master — tak mungkin tersimpan

                return;
            }
            $sekali = K::bakukanHasil($hasil, $daftar);
            $this->assertSame($sekali, K::bakukanHasil($sekali, $daftar));
        });
    }

    // ---------------------------------------------------------------- cocokkan / statusHasil

    /** cocokkan = baris PERTAMA (menurut urutan) yang cocok sendirian; null bila tak ada. */
    public function test_cocokkan_baris_pertama_yang_cocok(): void
    {
        Acak::untukSetiap(self::N * 2, fn () => self::kasusAcak(), function (array $k) {
            [$hasil, $daftar] = $k;
            $harap = null;
            foreach ($daftar as $kategori) {
                if (K::cocokkan($hasil, [$kategori]) !== null) {
                    $harap = $kategori;
                    break;
                }
            }
            $this->assertSame($harap, K::cocokkan($hasil, $daftar));
        });
    }

    /** statusHasil ∈ {null,'B','R'}; kosong → null; tanpa baris bertanda (A/B) → null; cocok → peta N/B/A. */
    public function test_status_hasil(): void
    {
        Acak::untukSetiap(self::N * 2, fn () => self::kasusAcak(), function (array $k) {
            [$hasil, $daftar] = $k;
            $status = K::statusHasil($hasil, $daftar);
            $this->assertContains($status, [null, 'B', 'R']);
            if (trim($hasil) === '') {
                $this->assertNull($status);

                return;
            }
            $bertanda = array_filter($daftar, fn ($kat) => in_array($kat['status'], ['A', 'B'], true));
            if ($bertanda === []) {
                $this->assertNull($status);
            }
            $cocok = K::cocokkan($hasil, $daftar);
            if ($cocok !== null) {
                $this->assertSame(['N' => null, 'B' => 'B', 'A' => 'R'][$cocok['status']], $status);
            } elseif ($bertanda !== [] && K::angkaDariHasil($hasil) !== null) {
                $this->assertSame('R', $status, 'hasil berangka di luar semua rentang harus ditandai');
            }
        });
    }

    /** Contoh docblock TUBEX TF: 0-2 NEGATIF, 3 BORDERLINE, >= 4 POSITIF. */
    public function test_contoh_tubex(): void
    {
        $tubex = [
            ['urut' => 1, 'nilaiMin' => 0.0, 'nilaiMax' => 2.0, 'nilaiTeks' => '', 'label' => 'NEGATIF', 'status' => 'N', 'kritis' => false],
            ['urut' => 2, 'nilaiMin' => 3.0, 'nilaiMax' => 3.0, 'nilaiTeks' => '', 'label' => 'BORDERLINE', 'status' => 'B', 'kritis' => false],
            ['urut' => 3, 'nilaiMin' => 4.0, 'nilaiMax' => null, 'nilaiTeks' => '', 'label' => 'POSITIF', 'status' => 'A', 'kritis' => false],
        ];
        $this->assertSame('0-2 NEGATIF ; 3 BORDERLINE ; >= 4 POSITIF', K::teksNormal($tubex));

        Acak::untukSetiap(self::N, fn () => mt_rand(0, 10), function (int $skor) use ($tubex) {
            $harap = $skor <= 2 ? null : ($skor === 3 ? 'B' : 'R');
            $this->assertSame($harap, K::statusHasil("SKOR : $skor", $tubex));
            $this->assertSame($harap, K::statusHasil((string) $skor, $tubex));
        });
        $this->assertNull(K::statusHasil('SKOR : -', $tubex));
    }

    // ---------------------------------------------------------------- teksNormal

    /** teksNormal: ASCII saja (charset Latin-1 Oracle), bagian unik, dipisah " ; ", tak lebih banyak dari baris. */
    public function test_teks_normal(): void
    {
        Acak::untukSetiap(self::N, fn () => self::daftarAcak(), function (array $daftar) {
            $teks = K::teksNormal($daftar);
            $this->assertTrue(mb_check_encoding($teks, 'ASCII'), "bukan ASCII: $teks");
            if ($daftar === []) {
                $this->assertSame('', $teks);

                return;
            }
            $bagian = explode(' ; ', $teks);
            $this->assertLessThanOrEqual(count($daftar), count($bagian));
            $this->assertSame(array_values(array_unique($bagian)), $bagian);
        });
    }
}
