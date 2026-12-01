<?php

namespace App\Support\Api;

/**
 * JWT untuk API SIKEU (aplikasi keuangan: cutoff & pembanding versi jurnal) — di atas mesin App\Support\Api\Jwt.
 * Klaim: iss 'siklik', aud 'sikeu', sub (users.name akun API), iat, exp (TTL dari config), jti acak.
 * Rahasia di .env SIKEU_API_JWT_SECRET (≥ 32 karakter), terpisah dari BPJS_JWT_SECRET (antrean Mobile JKN).
 * Kontrak sama dengan sirus-php82 kecuali iss ('sirus' di sana).
 */
class JwtSikeu
{
    public const PENERBIT = 'siklik';

    public static function terbitkan(string $subjek): string
    {
        $kini = time();

        return Jwt::encode([
            'iss' => self::PENERBIT, 'aud' => 'sikeu', 'sub' => $subjek,
            'iat' => $kini, 'exp' => $kini + self::ttl(), 'jti' => bin2hex(random_bytes(8)),
        ], self::secret());
    }

    /** @return array<string, mixed>|null payload bila sah & belum kedaluwarsa */
    public static function verifikasi(?string $token): ?array
    {
        $payload = Jwt::decode($token, self::secret());
        if ($payload === null || ($payload['iss'] ?? '') !== self::PENERBIT || ($payload['aud'] ?? '') !== 'sikeu'
            || ! isset($payload['exp']) || (int) $payload['exp'] < time()) {
            return null;
        }

        return $payload;
    }

    public static function ttl(): int
    {
        return max(60, (int) config('services.sikeu.token_ttl', 3600));
    }

    public static function secret(): string
    {
        $secret = (string) config('services.sikeu.jwt_secret', '');

        return strlen($secret) >= 32 ? $secret : '';
    }
}
