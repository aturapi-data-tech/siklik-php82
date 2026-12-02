<?php

namespace App\Support\Rujukan;

/**
 * Jejaring Wilayah Rujukan (kode BPS: provinsi 2 digit, kab/kota 4 digit) untuk Q101 rujukan FHIR.
 *
 * Master wilayah siklik (skmst_propinsis / skmst_kabupatens) memakai id lokal, BUKAN kode BPS
 * (Tulungagung = 1), jadi tidak bisa dipakai. Daftar diambil dari Questionnaire JejaringWilayah
 * di koleksi Postman resmi "Satu Sehat Rujukan FKTP (PCARE)" → resources/data/jejaring-wilayah.json.
 */
final class JejaringWilayah
{
    private static ?array $data = null;

    private static function data(): array
    {
        return self::$data ??= json_decode((string) file_get_contents(resource_path('data/jejaring-wilayah.json')), true) ?: ['propinsi' => [], 'kabupaten' => []];
    }

    /** @return array<int, array{kode: string, nama: string}> */
    public static function propinsi(): array
    {
        return self::data()['propinsi'];
    }

    /** @return array<int, array{kode: string, nama: string, kodePropinsi: string}> */
    public static function kabupaten(string $kodePropinsi): array
    {
        return array_values(array_filter(self::data()['kabupaten'], fn ($kab) => $kab['kodePropinsi'] === $kodePropinsi));
    }

    public static function namaPropinsi(string $kode): string
    {
        return (string) (collect(self::propinsi())->firstWhere('kode', $kode)['nama'] ?? '');
    }

    public static function namaKabupaten(string $kode): string
    {
        return (string) (collect(self::data()['kabupaten'])->firstWhere('kode', $kode)['nama'] ?? '');
    }
}
