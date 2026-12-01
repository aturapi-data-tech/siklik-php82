<?php

namespace Tests\Support;

use PHPUnit\Framework\Assert;

/**
 * Generator acak + pengecek properti mini (tanpa paket luar).
 *
 * Semua generator memakai mt_rand(), dan untukSetiap() menyemai mt_srand($seed) sebelum
 * iterasi pertama — jadi kegagalan SELALU bisa diulang: jalankan tes yang sama, input yang
 * sama keluar. Saat gagal, input diperkecil (shrink) sebisanya lalu dicetak lengkap.
 *
 * Warning/notice PHP ("Array to string conversion", "Undefined array key") dijadikan
 * exception selama pengecekan: properti "tidak melempar" juga berarti "tidak berisik".
 */
final class Acak
{
    public const SEED = 20261201;

    /** Huruf yang sering muncul di isian EMR/lab (termasuk tanda yang dinormalkan). */
    public const ALFABET = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789 ()|*+-.,:/"\'';

    public const ALFABET_BASE64URL = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';

    /** Sampel multibyte (UTF-8 valid) untuk mengusik mb_* / preg /u. */
    private const UNICODE = ['é', 'ß', 'İ', 'ı', 'ŉ', 'Ω', '中', '😀', "\u{00A0}", 'ﬁ', 'Ǆ'];

    public static function int(int $min, int $max): int
    {
        return mt_rand($min, $max);
    }

    public static function bool(int $peluangPersen = 50): bool
    {
        return mt_rand(1, 100) <= $peluangPersen;
    }

    public static function pilih(array $pilihan): mixed
    {
        $pilihan = array_values($pilihan);

        return $pilihan[mt_rand(0, count($pilihan) - 1)];
    }

    /** Teks acak dari alfabet (ASCII). */
    public static function teks(int $maks = 12, string $alfabet = self::ALFABET, int $min = 0): string
    {
        $panjang = mt_rand($min, $maks);
        $hasil = '';
        for ($i = 0; $i < $panjang; $i++) {
            $hasil .= $alfabet[mt_rand(0, strlen($alfabet) - 1)];
        }

        return $hasil;
    }

    /** Teks UTF-8 valid, campuran ASCII & multibyte. */
    public static function teksUnicode(int $maks = 12): string
    {
        $panjang = mt_rand(0, $maks);
        $hasil = '';
        for ($i = 0; $i < $panjang; $i++) {
            $hasil .= self::bool(20) ? self::pilih(self::UNICODE) : self::ALFABET[mt_rand(0, strlen(self::ALFABET) - 1)];
        }

        return $hasil;
    }

    /** Byte acak — sering BUKAN UTF-8 valid. */
    public static function bytes(int $maks = 8): string
    {
        $panjang = mt_rand(0, $maks);
        $hasil = '';
        for ($i = 0; $i < $panjang; $i++) {
            $hasil .= chr(mt_rand(0, 255));
        }

        return $hasil;
    }

    /** Spasi pembungkus acak (ASCII whitespace yang dibuang trim()). */
    public static function spasi(): string
    {
        return self::teks(3, " \t\n\r");
    }

    /** Teks angka: "12", "-3", "4.5", "4,5", " 7 ", "1e3", "0". */
    public static function teksAngka(): string
    {
        return match (mt_rand(0, 6)) {
            0 => (string) mt_rand(0, 300),
            1 => (string) -mt_rand(1, 50),
            2 => mt_rand(0, 300) . '.' . mt_rand(0, 99),
            3 => mt_rand(0, 300) . ',' . mt_rand(0, 99),
            4 => self::spasi() . mt_rand(1, 300) . self::spasi(),
            5 => mt_rand(1, 9) . 'e' . mt_rand(0, 3),
            default => '0',
        };
    }

    /** Nilai skalar JSON apa saja (bentuk yang keluar dari json_decode). */
    public static function skalar(): mixed
    {
        return match (mt_rand(0, 9)) {
            0 => null,
            1 => self::bool(),
            2 => mt_rand(-1000, 1000),
            3 => mt_rand(-100000, 100000) / 100,
            4 => self::teksAngka(),
            5 => '',
            6 => self::spasi(),
            7 => self::teksUnicode(),
            default => self::teks(),
        };
    }

    /**
     * Array bersarang mirip JSON EMR: kunci diambil dari kosakata (supaya generator benar-benar
     * menyentuh jalur yang dibaca kode), daunnya skalar acak; kadang deret (list).
     */
    public static function bersarang(array $kosakata, int $kedalaman = 3, int $lebarMaks = 4): array
    {
        $hasil = [];
        $lebar = mt_rand(0, $lebarMaks);
        $list = self::bool(15);
        for ($i = 0; $i < $lebar; $i++) {
            $nilai = ($kedalaman > 0 && self::bool(45))
                ? self::bersarang($kosakata, $kedalaman - 1, $lebarMaks)
                : self::skalar();
            if ($list) {
                $hasil[] = $nilai;
            } else {
                $hasil[self::pilih($kosakata)] = $nilai;
            }
        }

        return $hasil;
    }

    /** Pasang $nilai di jalur "a.b.c" (membuat simpul bila perlu, menimpa skalar di jalan). */
    public static function pasang(array $data, string $jalur, mixed $nilai): array
    {
        $kunciList = explode('.', $jalur);
        $acuan = &$data;
        foreach ($kunciList as $kunci) {
            if (!is_array($acuan)) {
                $acuan = [];
            }
            $acuan = &$acuan[$kunci];
        }
        $acuan = $nilai;
        unset($acuan);

        return $data;
    }

    /** Buang jalur "a.b.c" bila ada. */
    public static function buang(array $data, string $jalur): array
    {
        $kunciList = explode('.', $jalur);
        $terakhir = array_pop($kunciList);
        $acuan = &$data;
        foreach ($kunciList as $kunci) {
            if (!is_array($acuan) || !array_key_exists($kunci, $acuan)) {
                return $data;
            }
            $acuan = &$acuan[$kunci];
        }
        if (is_array($acuan)) {
            unset($acuan[$terakhir]);
        }
        unset($acuan);

        return $data;
    }

    /**
     * Jalankan $cek pada $n input dari $gen. Gagal → input diperkecil lalu dilaporkan.
     *
     * @param  callable(): mixed  $gen
     * @param  callable(mixed): void  $cek  pakai assertion PHPUnit; boleh melempar
     */
    public static function untukSetiap(int $n, callable $gen, callable $cek, int $seed = self::SEED): void
    {
        mt_srand($seed);
        for ($i = 0; $i < $n; $i++) {
            $input = $gen();
            $galat = self::coba($cek, $input);
            if ($galat === null) {
                continue;
            }

            [$kecil, $galatKecil] = self::perkecil($cek, $input, $galat);
            Assert::fail(sprintf(
                "Properti gagal pada iterasi %d (seed %d).\nInput (diperkecil):\n%s\nGalat: %s\n\nInput asli:\n%s",
                $i,
                $seed,
                self::tampil($kecil),
                self::pesan($galatKecil),
                self::tampil($input),
            ));
        }
        Assert::assertTrue(true); // tes tanpa assertion tidak dianggap risky
    }

    private static function coba(callable $cek, mixed $input): ?\Throwable
    {
        set_error_handler(static function (int $no, string $pesan, string $file = '', int $baris = 0): bool {
            throw new \ErrorException($pesan, 0, $no, $file, $baris);
        });
        try {
            $cek($input);

            return null;
        } catch (\Throwable $e) {
            return $e;
        } finally {
            restore_error_handler();
        }
    }

    /** Shrink rakus: buang elemen array / potong teks selama masih gagal. */
    private static function perkecil(callable $cek, mixed $input, \Throwable $galat): array
    {
        $anggaran = 400;
        $maju = true;
        while ($maju && $anggaran > 0) {
            $maju = false;
            foreach (self::calonKecil($input) as $calon) {
                if (--$anggaran <= 0) {
                    break;
                }
                $g = self::coba($cek, $calon);
                if ($g !== null && self::galatSejenis($galat, $g)) {
                    [$input, $galat, $maju] = [$calon, $g, true];
                    break;
                }
            }
        }

        return [$input, $galat];
    }

    /**
     * Shrink hanya sah bila gagalnya SEJENIS: assertion tetap assertion; galat PHP harus kelas &
     * pesan yang sama (jangan sampai memperkecil tuple sampai "Undefined array key" milik tesnya sendiri).
     */
    private static function galatSejenis(\Throwable $asal, \Throwable $calon): bool
    {
        if ($asal instanceof \PHPUnit\Framework\AssertionFailedError) {
            // assertion yang SAMA (baris pemanggil yang sama di berkas tes)
            return $calon instanceof \PHPUnit\Framework\AssertionFailedError && self::asal($asal) === self::asal($calon);
        }

        return get_class($asal) === get_class($calon) && $asal->getMessage() === $calon->getMessage()
            && $asal->getFile() === $calon->getFile() && $asal->getLine() === $calon->getLine();
    }

    /** Berkas:baris pertama di luar vendor/ — tempat assertion dipanggil. */
    private static function asal(\Throwable $e): string
    {
        foreach ($e->getTrace() as $frame) {
            $file = $frame['file'] ?? '';
            if ($file !== '' && !str_contains($file, DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR) && $file !== __FILE__) {
                return $file . ':' . ($frame['line'] ?? 0);
            }
        }

        return '';
    }

    private static function calonKecil(mixed $x): \Generator
    {
        if (is_array($x)) {
            foreach (array_keys($x) as $k) {
                $tanpa = $x;
                unset($tanpa[$k]);
                yield array_is_list($x) ? array_values($tanpa) : $tanpa;
            }
            foreach ($x as $k => $v) {
                foreach (self::calonKecil($v) as $vKecil) {
                    $salinan = $x;
                    $salinan[$k] = $vKecil;
                    yield $salinan;
                }
            }
        } elseif (is_string($x) && $x !== '') {
            yield '';
            if (strlen($x) > 1) {
                yield substr($x, 0, intdiv(strlen($x), 2));
                yield substr($x, 1);
                yield substr($x, 0, -1);
            }
        } elseif (is_int($x) && $x !== 0) {
            yield 0;
            yield intdiv($x, 2);
        }
    }

    private static function pesan(\Throwable $e): string
    {
        return get_class($e) . ': ' . $e->getMessage();
    }

    /** Bentuk tercetak yang presisi (membedakan int/float/string, byte non-UTF-8 dalam heksa). */
    public static function tampil(mixed $x, int $indent = 0): string
    {
        $pad = str_repeat('  ', $indent);
        if (is_array($x)) {
            if ($x === []) {
                return '[]';
            }
            $baris = [];
            foreach ($x as $k => $v) {
                $baris[] = $pad . '  ' . var_export($k, true) . ' => ' . self::tampil($v, $indent + 1);
            }

            return "[\n" . implode(",\n", $baris) . "\n{$pad}]";
        }
        if (is_string($x)) {
            return mb_check_encoding($x, 'UTF-8')
                ? '"' . addcslashes($x, "\0..\37\"\\") . '"'
                : 'hex"' . bin2hex($x) . '"';
        }

        return var_export($x, true);
    }
}
