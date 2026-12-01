<?php

namespace Tests\Unit\Properti;

use App\Support\Api\Jwt;
use PHPUnit\Framework\TestCase;
use Tests\Support\Acak;

/**
 * Properti App\Support\Api\Jwt (HS256, dipakai API SIKEU).
 */
class JwtTest extends TestCase
{
    private const N = 400;

    private static function payloadAcak(): array
    {
        $payload = Acak::bersarang(['sub', 'iss', 'aud', 'exp', 'nbf', 'iat', 'role', 'data', 'id', 'nama'], 2);
        if (Acak::bool()) {
            $payload['exp'] = 1796000000 + mt_rand(-100000, 100000); // konstan: token bisa diulang persis
        }

        return $payload;
    }

    private static function rahasia(): string
    {
        return Acak::teks(40, Acak::ALFABET_BASE64URL . '!@#$%^&*', 1);
    }

    /** encode → decode memulangkan payload yang sama persis (tipe & urutan kunci). */
    public function test_encode_decode_round_trip(): void
    {
        Acak::untukSetiap(self::N, fn () => [self::payloadAcak(), self::rahasia()], function (array $kasus) {
            [$payload, $rahasia] = $kasus;
            $token = Jwt::encode($payload, $rahasia);
            $this->assertSame(2, substr_count($token, '.'));
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]*\.[A-Za-z0-9_\-]+$/', $token, 'base64url standar');
            $this->assertSame($payload, Jwt::decode($token, $rahasia));
        });
    }

    /** Rahasia lain / rahasia kosong / token null → null. */
    public function test_rahasia_salah_ditolak(): void
    {
        Acak::untukSetiap(self::N, fn () => [self::payloadAcak(), self::rahasia(), self::rahasia()], function (array $kasus) {
            [$payload, $rahasia, $lain] = $kasus;
            $token = Jwt::encode($payload, $rahasia);
            if ($lain !== $rahasia) {
                $this->assertNull(Jwt::decode($token, $lain));
            }
            $this->assertNull(Jwt::decode($token, ''));
            $this->assertNull(Jwt::decode(null, $rahasia));
            $this->assertNull(Jwt::decode(Jwt::encode($payload, ''), ''));
        });
    }

    /** Header alg selain HS256 (mis. "none") ditolak walau tanda tangannya cocok. */
    public function test_alg_selain_hs256_ditolak(): void
    {
        Acak::untukSetiap(self::N, fn () => [self::payloadAcak(), self::rahasia(), Acak::pilih(['none', 'HS512', 'hs256', 'RS256', ''])], function (array $kasus) {
            [$payload, $rahasia, $alg] = $kasus;
            $this->assertNull(Jwt::decode(Jwt::encode($payload, $rahasia, ['typ' => 'JWT', 'alg' => $alg]), $rahasia));
            $this->assertNull(Jwt::decode(Jwt::encode($payload, $rahasia, ['typ' => 'JWT']), $rahasia));
        });
    }

    /**
     * Docblock: decode() hanya memeriksa bentuk & tanda tangan; klaim (exp, nbf, iss, aud) diperiksa
     * PEMANGGIL. Jadi token kedaluwarsa / belum berlaku tetap terbaca — dikunci di sini supaya
     * pemanggil tidak mengira decode() sudah menolak token basi.
     */
    public function test_decode_tidak_memeriksa_exp_nbf(): void
    {
        Acak::untukSetiap(self::N, fn () => [
            ['sub' => Acak::teks(6), 'exp' => time() - mt_rand(1, 10 ** 8), 'nbf' => time() + mt_rand(1, 10 ** 8)],
            self::rahasia(),
        ], function (array $kasus) {
            [$payload, $rahasia] = $kasus;
            $this->assertSame($payload, Jwt::decode(Jwt::encode($payload, $rahasia), $rahasia));
        });
    }

    /** Docblock: decode() menerima base64 biasa ('+', '/') selain base64url. */
    public function test_decode_menerima_base64_biasa(): void
    {
        Acak::untukSetiap(self::N, fn () => [self::payloadAcak(), self::rahasia()], function (array $kasus) {
            [$payload, $rahasia] = $kasus;
            $token = strtr(Jwt::encode($payload, $rahasia), '-_', '+/');
            // Segmen kepala & isi ikut ditandatangani dalam bentuk teks; hanya tanda tangan yang boleh berubah alfabet.
            [$kepala, $isi, $tanda] = explode('.', Jwt::encode($payload, $rahasia));
            $this->assertSame($payload, Jwt::decode("{$kepala}.{$isi}." . strtr($tanda, '-_', '+/'), $rahasia));
            unset($token);
        });
    }

    /**
     * Mengganti SATU karakter token (selain pasangan alfabet setara '-'↔'+', '_'↔'/' yang didokumentasikan)
     * harus membuat decode() null.
     *
     * DULU TEMUAN (diperbaiki 1 Des 2026): tanda tangan HMAC-SHA256 = 32 byte = 43 karakter base64url; 2 bit terbawah karakter
     * terakhir hanya padding dan DIABAIKAN base64_decode → 3 varian token lain lolos verifikasi
     * (malleability; tidak memalsukan isi, tapi token "berbeda" diterima — masalah bila token
     * dipakai sebagai kunci cache/blacklist/replay).
     */
    public function test_ubah_satu_karakter_token_ditolak(): void
    {
        Acak::untukSetiap(self::N, function () {
            $token = Jwt::encode(self::payloadAcak(), 'rahasia-sikeu');
            $posisi = mt_rand(0, strlen($token) - 1);
            if (Acak::bool(40)) {
                $posisi = strlen($token) - 1; // perbanyak percobaan di ekor tanda tangan
            }

            return [$token, $posisi, Acak::pilih(str_split(Acak::ALFABET_BASE64URL))];
        }, function (array $kasus) {
            [$token, $posisi, $ganti] = $kasus;
            if (strlen($ganti) !== 1 || $posisi >= strlen($token)) {
                $this->addToAssertionCount(1); // prasyarat

                return;
            }
            $asli = $token[$posisi];
            $setara = ['-' => '+', '_' => '/'];
            if ($ganti === $asli || ($setara[$asli] ?? null) === $ganti || $asli === '.') {
                $this->addToAssertionCount(1);

                return;
            }
            $palsu = $token;
            $palsu[$posisi] = $ganti;
            $this->assertNull(Jwt::decode($palsu, 'rahasia-sikeu'), "token diubah di posisi $posisi ('$asli'→'$ganti') masih diterima");
        });
    }

    /**
     * Menyisipkan SATU karakter non-alfabet (spasi, '=', '!') ke dalam tanda tangan harus ditolak.
     *
     * DULU TEMUAN (diperbaiki 1 Des 2026): base64_decode() mode longgar membuang karakter di luar alfabet, jadi token dengan
     * spasi/'='/'!' tersisip di segmen tanda tangan tetap lolos.
     */
    public function test_sisip_karakter_asing_di_tanda_tangan_ditolak(): void
    {
        Acak::untukSetiap(self::N, function () {
            $token = Jwt::encode(self::payloadAcak(), 'rahasia-sikeu');

            return [$token, mt_rand(0, 43), Acak::pilih([' ', '=', '!', "\n", '*'])];
        }, function (array $kasus) {
            [$token, $posisi, $sisip] = $kasus;
            if (strlen($sisip) !== 1 || substr_count($token, '.') !== 2) {
                $this->addToAssertionCount(1); // prasyarat (juga menjaga shrink tetap bermakna)

                return;
            }
            [$kepala, $isi, $tanda] = explode('.', $token);
            if ($sisip === '=' && $posisi === strlen($tanda)) {
                $this->addToAssertionCount(1); // '=' di ujung = padding base64 baku, ejaan sah (docblock Jwt)

                return;
            }
            $tanda = substr($tanda, 0, $posisi) . $sisip . substr($tanda, $posisi);
            $this->assertNull(Jwt::decode("{$kepala}.{$isi}.{$tanda}", 'rahasia-sikeu'));
        });
    }

    /** Teks sembarang (bukan token) tidak melempar dan → null. */
    public function test_teks_sampah_null_tanpa_galat(): void
    {
        Acak::untukSetiap(self::N * 2, fn () => Acak::pilih([Acak::teks(30), Acak::bytes(30), Acak::teks(10) . '.' . Acak::teks(10) . '.' . Acak::teks(10), '..', '.']), function (string $sampah) {
            $this->assertNull(Jwt::decode($sampah, 'rahasia'));
        });
    }
}
