<?php

namespace App\Support;

/**
 * Pembaca node e-resep di JSON EMR Rawat Jalan.
 *
 * siklik = klinik pratama RAWAT JALAN saja: satu kunjungan, satu lembar resep. Cabang
 * berlembar milik rawat inap sirus (`eresepHdr[]`) SENGAJA tidak diport — tidak ada
 * modul RI/UGD di sini, dan menyalinnya hanya menambah cabang mati.
 *
 *   eresep[]        → obat non-racikan
 *                     { productId, productName, qty, signaX, signaHari, catatanKhusus,
 *                       jenisKeterangan, productPrice, rjObatDtl, rjNo }
 *   eresepRacikan[] → baris BAHAN racikan (satu obat racikan = beberapa baris)
 *                     { productId, productName, dosis, takar, qty, catatan, noRacikan, catatanKhusus, … }
 *                     Jml / Bentuk / Signa satu per racikan — cukup di salah satu barisnya.
 *
 * Racikan dikelompokkan per `noRacikan` ("R1", "R2"): satu grup = satu obat racikan,
 * anggotanya = bahan-bahannya. Baris tanpa noRacikan dikumpulkan ke grup '-'.
 *
 * CATATAN DATA: racikan sebelum 21/12/2026 TIDAK menyimpan `productId` — hanya `productName`
 * berupa teks. Pemetaan ke KFA untuk data lama itu bertumpu pada pencocokan nama ke master obat
 * (lihat [[E02MedicationCompoundKfa]]), dan bahan yang tak terpetakan WAJIB dilaporkan pemanggil,
 * jangan dibuang diam-diam.
 */
class EresepJson
{
    /** true bila ada minimal satu obat (non-racikan atau racikan). */
    public static function adaObat(array $data): bool
    {
        foreach (self::lembar($data) as $lembarResep) {
            if (!empty($lembarResep['nonRacikan']) || !empty($lembarResep['racikan'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalkan node e-resep jadi satu lembar seragam.
     *
     * Memulangkan array lembar (0 atau 1 elemen) supaya pemanggil berbentuk sama dengan
     * sirus dan tidak perlu cabang khusus saat resepnya kosong.
     *
     * @return array<int, array{resepNo: null, resepDate: null, taskIdPelayanan: array, nonRacikan: array, racikan: array<string, array<int, array>>}>
     */
    public static function lembar(array $data): array
    {
        $nonRacikan = $data['eresep'] ?? [];
        $racikan = $data['eresepRacikan'] ?? [];

        if (empty($nonRacikan) && empty($racikan)) {
            return [];
        }

        return [[
            'resepNo' => null,
            'resepDate' => null,
            'taskIdPelayanan' => [],
            'nonRacikan' => array_values(array_filter(is_array($nonRacikan) ? $nonRacikan : [], 'is_array')),
            'racikan' => self::kelompokkanRacikan($racikan),
        ]];
    }

    /**
     * Kelompokkan baris bahan per noRacikan.
     *
     * @return array<string, array<int, array>>
     */
    private static function kelompokkanRacikan(mixed $barisList): array
    {
        if (!is_array($barisList)) {
            return [];
        }

        $grup = [];
        foreach ($barisList as $bahan) {
            if (!is_array($bahan)) {
                continue;
            }
            $noRacikan = trim((string) ($bahan['noRacikan'] ?? ''));
            $grup[$noRacikan !== '' ? $noRacikan : '-'][] = $bahan;
        }

        return $grup;
    }

    /** Total grup racikan (= jumlah obat racikan) di resep kunjungan ini. */
    public static function jumlahRacikan(array $data): int
    {
        $jumlah = 0;
        foreach (self::lembar($data) as $lembar) {
            $jumlah += count($lembar['racikan']);
        }

        return $jumlah;
    }
}
