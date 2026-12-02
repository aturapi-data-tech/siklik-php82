<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Nama hari jadwal poli (SKMST_SCPOLIS.day_desc: SENIN … MINGGU) dari tanggal.
 *
 * JANGAN memetakan dari `->dayName`: nilainya mengikuti locale aplikasi (APP_LOCALE=id → "Rabu"),
 * sehingga peta ber-kunci Inggris ('Wednesday') selalu gagal — API Mobile JKN sempat menolak semua
 * permintaan ("Tanggal tidak valid" / jadwal tak ditemukan). Pakai dayOfWeek (0 = Minggu).
 */
final class HariIndonesia
{
    private const HARI = ['MINGGU', 'SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU'];

    public static function dari(CarbonInterface $tanggal): string
    {
        return self::HARI[$tanggal->dayOfWeek];
    }
}
