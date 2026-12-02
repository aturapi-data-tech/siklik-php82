<?php

namespace App\Support\Terminologi;

/**
 * Tingkat kesadaran — SUMBER TUNGGAL pilihan EMR (pemeriksaan.tandaVital.tingkatKesadaran) dan kdSadar PCare.
 *
 * Nilai yang disimpan = KODE referensi Kesadaran BPJS PCare (cache ref_bpjs_table "Kesadaran"):
 *   01 Compos mentis · 02 Somnolence · 03 Sopor · 04 Coma
 * Data nyata (2 Des 2026): 14.360 kunjungan menyimpan '01', 945 menyimpan teks AVPU dari form sementara
 * ("Sadar Baik / Alert" dst.). Teks lama itu dipetakan ke kode setara (AVPU ≈ GCS kasar):
 *   Alert → 01, Voice → 02, Pain → 03, Unresponsive → 04.
 * "Gelisah Atau Bingung" / "Acute Confusional States" (delirium) TIDAK punya padanan di 4 kode BPJS →
 * null (pemanggil memutuskan; PCare tetap '01' seperti sebelumnya, dengan catatan di kartu).
 */
final class KesadaranPcare
{
    /** kode BPJS => label EMR (bahasa awam + istilah medis). */
    public const PILIHAN = [
        '01' => 'Compos mentis — sadar penuh',
        '02' => 'Somnolen — mengantuk, bangun bila dipanggil',
        '03' => 'Sopor — bangun hanya dengan rangsang nyeri',
        '04' => 'Koma — tidak ada respons',
    ];

    private const TEKS_LAMA = [
        'Sadar Baik / Alert' => '01',
        'Berespon Dengan Kata-Kata / Voice' => '02',
        'Hanya Beresponse Jika Dirangsang Nyeri / Pain' => '03',
        'Pasien Tidak Sadar / Unresponsive' => '04',
    ];

    /** Kode BPJS 2 digit dari nilai tersimpan (kode atau teks AVPU lama); null bila tak bisa dipetakan. */
    public static function kode(?string $nilai): ?string
    {
        $nilai = trim((string) $nilai);
        if (isset(self::PILIHAN[$nilai])) {
            return $nilai;
        }

        return self::TEKS_LAMA[$nilai] ?? null;
    }

    /** Label tampil; teks yang tak dikenal dikembalikan apa adanya. */
    public static function label(?string $nilai): string
    {
        $nilai = trim((string) $nilai);
        $kode = self::kode($nilai);

        return $kode !== null && isset(self::PILIHAN[$nilai]) ? self::PILIHAN[$kode] : $nilai;
    }
}
