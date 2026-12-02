<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Tanda tangan pasien / wali / saksi (hasil signature-pad) — pasangan TtdUser
 * yang mengurus TTD petugas. Diport dari sirus-php82 (RSTXN_TTDS → SKTXN_TTDS).
 *
 * Field JSON dokumen EMR (signature, signatureSaksi, ...) di
 * SKTXN_RJHDRS.DATADAFTARPOLIRJ_JSON menampung DUA format:
 *   - Warisan: data-URL utuh ("data:image/png;base64,...") tersimpan inline.
 *     Tidak dimigrasi; dipakai apa adanya.
 *   - Baru: REFERENSI "TTD:<TTD_NO>" ke tabel SKTXN_TTDS
 *     (database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 2)).
 *
 * Kenapa dipindah: satu TTD ±27.000 karakter. Disimpan inline, ia membengkakkan
 * CLOB kunjungan (dibaca SEMUA komponen EMR lewat findDataRJ) dan ikut snapshot
 * Livewire tiap request — Inform Consent 5 entri × 2 TTD ≈ 264 KB bolak-balik.
 *
 * Tabel belum dipasang? simpan() mengembalikan data-URL-nya lagi, jadi perilaku
 * lama (inline) berlaku otomatis — kode ini aman naik sebelum DDL dijalankan.
 */
class TtdPasien
{
    /** Awalan referensi di dalam JSON dokumen. */
    public const AWALAN_REFERENSI = 'TTD:';

    /** Nama tabel penyimpan gambar (huruf kecil: konvensi query repo ini). */
    public const TABEL = 'sktxn_ttds';

    /** Gambar yang sudah dibaca di request ini — satu form bisa menampilkan TTD yang sama berulang. */
    private static array $gambarTermuat = [];

    /** true bila nilai field adalah referensi ke SKTXN_TTDS, bukan gambar inline. */
    public static function adalahReferensi(?string $nilai): bool
    {
        return is_string($nilai)
            && str_starts_with($nilai, self::AWALAN_REFERENSI)
            && ctype_digit(substr($nilai, strlen(self::AWALAN_REFERENSI)));
    }

    /**
     * Simpan hasil signature-pad, kembalikan NILAI UNTUK FIELD JSON.
     *
     * Dipanggil dari setSignature*() begitu data-URL diterima. Baris tabel tidak
     * pernah diubah: TTD ulang = baris baru. Bila tabel belum ada atau penyimpanan
     * gagal, data-URL dikembalikan apa adanya supaya TTD pasien tidak pernah hilang
     * — lebih baik berat daripada pasien diminta tanda tangan ulang.
     */
    public static function simpan(string $dataUrl, ?string $regNo = null): string
    {
        if (!str_starts_with($dataUrl, 'data:image/') || !self::tabelTersedia()) {
            return $dataUrl;
        }

        try {
            $ttdNo = (int) DB::selectOne('select SEQ_TTDS.NEXTVAL as ttd_no from dual')->ttd_no;

            DB::table(self::TABEL)->insert([
                'ttd_no' => $ttdNo,
                'reg_no' => filled($regNo) ? (string) $regNo : null,
                'ttd_date' => DB::raw('SYSDATE'),
                'ttd_data' => $dataUrl,
            ]);

            self::$gambarTermuat[$ttdNo] = $dataUrl;

            return self::AWALAN_REFERENSI . $ttdNo;
        } catch (\Throwable $e) {
            report($e);

            return $dataUrl;
        }
    }

    /**
     * Nilai untuk <img src="..."> — di layar maupun dompdf (keduanya menerima data-URL).
     * '' bila kosong, atau referensinya tak ditemukan.
     */
    public static function sumberGambar(?string $nilai): string
    {
        $nilai = (string) $nilai;

        if ($nilai === '') {
            return '';
        }

        // TTD warisan siklik-lite bisa tersimpan sebagai markup <svg ...> mentah.
        if (str_starts_with($nilai, '<svg')) {
            return 'data:image/svg+xml;base64,' . base64_encode($nilai);
        }

        if (!self::adalahReferensi($nilai)) {
            return $nilai;
        }

        $ttdNo = (int) substr($nilai, strlen(self::AWALAN_REFERENSI));

        if (!array_key_exists($ttdNo, self::$gambarTermuat)) {
            self::$gambarTermuat[$ttdNo] = self::bacaGambar($ttdNo);
        }

        return self::$gambarTermuat[$ttdNo];
    }

    /** Tabel SKTXN_TTDS sudah dipasang? Di-cache 5 menit supaya tak query tiap goresan. */
    public static function tabelTersedia(): bool
    {
        return Cache::remember('ttd-pasien.tabel.ada', 300, function () {
            try {
                DB::table(self::TABEL)->limit(1)->exists();

                return true;
            } catch (\Throwable) {
                return false;
            }
        });
    }

    /** Baca TTD_DATA lewat OracleLob (anti ORA-01555 / CLOB terpotong). '' bila baris tak ada. */
    private static function bacaGambar(int $ttdNo): string
    {
        try {
            $row = DB::table(self::TABEL)->select('ttd_data')->where('ttd_no', $ttdNo)->first();

            return $row ? OracleLob::read($row->ttd_data ?? null, self::TABEL, 'ttd_no', $ttdNo, 'ttd_data') : '';
        } catch (\Throwable $e) {
            report($e);

            return '';
        }
    }
}
