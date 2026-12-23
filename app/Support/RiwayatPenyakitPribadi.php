<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * SUMBER TUNGGAL bentuk baris kode SNOMED Riwayat Penyakit Pribadi (Playbook RJ bab 3d) —
 * pola sama dengan [[RekonsiliasiObat]] & [[KeluhanPenyerta]]. Diisi di layar Coding SATUSEHAT.
 *
 * Kode menempel pada teks EMR-nya masing-masing:
 *   anamnesa.riwayatPenyakitSekarangUmum.snomedList[] → jenis SEKARANG (masih berjalan):
 *       Condition clinicalStatus active + onsetPeriod.start = tglMulai (dd/mm/yyyy)
 *   anamnesa.riwayatPenyakitDahulu.snomedList[]       → jenis DAHULU (sudah sembuh):
 *       Condition clinicalStatus inactive + onsetAge = usiaTahun
 * Category kemkes `previous-condition` — disamakan dengan alur Rawat Jalan apikesehatan.com.
 */
final class RiwayatPenyakitPribadi
{
    public const JENIS_SEKARANG = 'sekarang';
    public const JENIS_DAHULU = 'dahulu';

    /** Node anamnesa tempat daftar kode tiap jenis. */
    public const NODE = [
        self::JENIS_SEKARANG => 'riwayatPenyakitSekarangUmum',
        self::JENIS_DAHULU => 'riwayatPenyakitDahulu',
    ];

    /** Baris BARU + stempel pencatat. $keterangan = tglMulai (sekarang) / usiaTahun (dahulu). */
    public static function barisBaru(string $jenis, string $snomedCode, string $snomedDisplayEn, string $snomedDisplayId, string $keterangan, string $idEmr = ''): array
    {
        $riwayatPenyakit = [
            'idEmr' => $idEmr,
            'snomedCode' => trim($snomedCode),
            'snomedDisplayEn' => trim($snomedDisplayEn),
            'snomedDisplayId' => trim($snomedDisplayId),
        ];
        $riwayatPenyakit += $jenis === self::JENIS_SEKARANG
            ? ['tglMulai' => trim($keterangan)]
            : ['usiaTahun' => (int) $keterangan];

        return $riwayatPenyakit + [
            'tglCatat' => Carbon::now(config('app.timezone'))->format('d/m/Y H:i:s'),
            'petugasCatat' => auth()->user()?->myuser_name ?? '',
            'petugasCatatCode' => auth()->user()?->myuser_code ?? '',
        ];
    }

    /**
     * Baris ENTRY EMR (teks klinis berstruktur, belum berkode) — anamnesa.<node>.daftar[]. Diisi dokter/perawat
     * di EMR; layar Coding SATUSEHAT lalu mengodenya jadi baris snomedList ber-`idEmr` = id baris ini.
     */
    public static function barisEmr(string $jenis, string $penyakit, string $keterangan): array
    {
        $baris = ['id' => (string) \Illuminate\Support\Str::uuid(), 'penyakit' => trim($penyakit)];
        $baris += $jenis === self::JENIS_SEKARANG
            ? ['tglMulai' => trim($keterangan)]
            : ['usiaTahun' => $keterangan === '' ? '' : (int) $keterangan];

        return $baris + [
            'tglCatat' => Carbon::now(config('app.timezone'))->format('d/m/Y H:i:s'),
            'petugasCatat' => auth()->user()?->myuser_name ?? '',
            'petugasCatatCode' => auth()->user()?->myuser_code ?? '',
        ];
    }

    /** Teks ringkas daftar EMR (untuk cetak / surat / master pasien): "TBC (usia 20 th); Hipertensi (mulai 01/02/2024)". */
    public static function teksDaftar(array $daftar): string
    {
        return collect($daftar)->map(function ($baris) {
            $ket = self::keteranganBaris($baris);
            return trim((string) ($baris['penyakit'] ?? '')) . ($ket !== '-' ? ' (' . $ket . ')' : '');
        })->filter()->implode('; ');
    }

    /** Baris kode yang mengode baris EMR $idEmr (null bila belum dikode). */
    public static function kodeUntuk(array $snomedList, string $idEmr): ?array
    {
        return collect($snomedList)->first(fn($baris) => ($baris['idEmr'] ?? '') === $idEmr);
    }

    public static function sudahAda(array $snomedList, string $snomedCode): bool
    {
        return collect($snomedList)->contains(fn($riwayatPenyakit) => ($riwayatPenyakit['snomedCode'] ?? '') === trim($snomedCode));
    }

    public static function namaBaris(array $riwayatPenyakit): string
    {
        return trim((string) (($riwayatPenyakit['snomedDisplayId'] ?? '') ?: ($riwayatPenyakit['snomedDisplayEn'] ?? ($riwayatPenyakit['snomedCode'] ?? ''))));
    }

    /** Teks keterangan baris untuk tabel: "mulai 01/02/2024" / "usia 12 tahun". */
    public static function keteranganBaris(array $riwayatPenyakit): string
    {
        if (filled($riwayatPenyakit['tglMulai'] ?? null)) {
            return 'mulai ' . $riwayatPenyakit['tglMulai'];
        }

        return isset($riwayatPenyakit['usiaTahun']) && $riwayatPenyakit['usiaTahun'] !== '' ? 'usia ' . $riwayatPenyakit['usiaTahun'] . ' tahun' : '-';
    }
}
