<?php

namespace App\Support\Clause;

/**
 * Registry TEKS KLAUSUL General Consent per-VERSI — SUMBER TUNGGAL layar & cetak.
 * Diport dari sirus-php82 (pola clause-versioning, docs/clause-versioning.md);
 * klinik pratama hanya punya konteks 'rj'.
 *
 * Tujuan: dokumen bertanda tangan harus bisa dicetak ulang dengan redaksi
 * SAAT DITANDATANGANI, walau klausul diubah karena kebijakan baru kemudian.
 *
 * Riwayat versi:
 *   v1 — redaksi cetakan lama (sebelum 21 Sep 2026): intro + pernyataan SETUJU/TIDAK
 *        + 6 butir "Saya memahami bahwa". Tanpa daftar Hak/Tanggung Jawab. Dipakai
 *        untuk record LEGACY (tanpa stempel clauseVersion) supaya cetak ulang persis
 *        seperti yang pernah dicetak. Catatan: layar lama memakai teks berbeda
 *        (redaksi rumah sakit, komponen general-consent-body yang sudah dihapus).
 *   v2 — redaksi klinik terpadu (layar = cetak): butir tumpang tindih dipindah ke
 *        daftar Hak & Tanggung Jawab Pasien (HPK), 'points' tinggal yang tidak
 *        terwakili (persetujuan tindakan terpisah).
 *
 * Cara pakai saat kebijakan/teks berubah:
 *   1. TAMBAH key versi baru (mis. 'v3') di registry() dengan teks baru.
 *   2. JANGAN ubah/hapus versi lama (arsip legal record yang sudah TTD).
 *   3. Naikkan konstanta CURRENT ke versi baru.
 * Record baru menstempel CURRENT; record lama tetap render versi tersimpannya.
 *
 * Placeholder introTemplate: %WALI%, %HUB%, %RS% (di-escape & diisi komponen).
 */
class GeneralConsentClause
{
    /** Versi teks yang distempel untuk record BARU. */
    public const CURRENT = 'v2';

    /** Versi tertua — fallback record legacy tanpa stempel (JANGAN null: null = CURRENT). */
    public const LEGACY = 'v1';

    public static function get(string $context, ?string $version = null): array
    {
        $reg = self::registry();
        $ver = $version && isset($reg[$version]) ? $version : self::CURRENT;

        return $reg[$ver][$context] ?? ($reg[self::CURRENT][$context] ?? []);
    }

    /**
     * Versi yang harus dipakai sebuah record saat dimuat ke form:
     * sudah berstempel → stempelnya; record lama yang sudah berisi TTD/petugas
     * tanpa stempel → LEGACY (jangan diam-diam naik ke CURRENT); kosong/baru → CURRENT.
     */
    public static function versiUntukRecord(array $record): string
    {
        if (filled($record['clauseVersion'] ?? null)) {
            return (string) $record['clauseVersion'];
        }

        $sudahAdaIsi = filled($record['signature'] ?? null) || filled($record['petugasPemeriksa'] ?? null) || filled($record['signatureDate'] ?? null);

        return $sudahAdaIsi ? self::LEGACY : self::CURRENT;
    }

    private static function registry(): array
    {
        $introTpl = 'Saya yang bertanda tangan di bawah ini, <strong>%WALI%</strong> (sebagai <strong>%HUB%</strong> pasien), menyatakan bahwa saya telah mendapat penjelasan yang cukup mengenai tujuan, prosedur, risiko, dan manfaat dari pelayanan medis yang akan diberikan di <strong>%RS%</strong>, dengan bahasa yang saya pahami.';
        $agreePre = 'Dengan ini saya menyatakan ';
        $agreePost = ' untuk menerima pelayanan kesehatan, pemeriksaan, dan tindakan yang diperlukan sesuai dengan standar pelayanan medis yang berlaku di klinik ini.';
        $pointICTerpisah = 'Untuk tindakan invasif, pembedahan, anestesi, transfusi darah, dan tindakan berisiko tinggi akan diminta <em>persetujuan tindakan (informed consent)</em> tersendiri.';

        return [
            // ── v1: redaksi cetakan lama, apa adanya (arsip legal) ──
            'v1' => [
                'rj' => [
                    'subtitle' => 'Pelayanan Rawat Jalan',
                    'introTemplate' => $introTpl,
                    'agreePre' => $agreePre,
                    'agreePost' => $agreePost,
                    'points' => [
                        'Saya berhak mendapat informasi yang jelas mengenai kondisi kesehatan, diagnosis, prosedur, risiko, dan alternatif tindakan.',
                        'Saya berhak menolak/menghentikan tindakan, termasuk pelayanan resusitasi, setelah mendapat penjelasan.',
                        'Saya berhak meminta konsultasi dokter lain (<em>second opinion</em>) bila diperlukan.',
                        'Klinik menjaga kerahasiaan informasi medis saya sesuai ketentuan yang berlaku.',
                        'Saya bertanggung jawab atas biaya pelayanan sesuai ketentuan klinik.',
                        $pointICTerpisah,
                    ],
                    'hakPasien' => [],
                    'tanggungJawabPasien' => [],
                ],
            ],

            // ── v2: redaksi klinik terpadu (layar = cetak), HPK Hak & Tanggung Jawab ──
            'v2' => [
                'rj' => [
                    'subtitle' => 'Pelayanan Rawat Jalan',
                    'introTemplate' => $introTpl,
                    'agreePre' => $agreePre,
                    'agreePost' => $agreePost,
                    'points' => [
                        $pointICTerpisah,
                    ],
                    'hakPasien' => [
                        'Mendapatkan informasi yang jelas tentang peraturan klinik serta hak dan tanggung jawab saya sebagai pasien.',
                        'Mendapatkan layanan kesehatan yang baik, tanpa diskriminasi dan sesuai dengan standar profesional.',
                        'Memilih dokter dan jenis pelayanan yang saya inginkan, sesuai ketentuan klinik.',
                        'Mendapatkan informasi tentang diagnosis, prosedur medis, tujuan, risiko, dan alternatif tindakan medis.',
                        'Memberikan persetujuan atau menolak tindakan medis yang akan dilakukan oleh tenaga kesehatan, termasuk hak untuk menolak/menghentikan terapi serta menolak pelayanan resusitasi.',
                        'Mendapatkan privasi dan kerahasiaan terkait penyakit dan data medis saya.',
                        'Mengajukan keluhan atau saran mengenai pelayanan klinik yang saya terima.',
                        'Meminta konsultasi (<em>second opinion</em>) dengan dokter lain yang berizin jika diperlukan.',
                    ],
                    'tanggungJawabPasien' => [
                        'Mematuhi peraturan klinik dan menggunakan fasilitas dengan bertanggung jawab.',
                        'Memberikan informasi yang akurat dan lengkap tentang kondisi kesehatan saya.',
                        'Mematuhi rencana terapi yang disarankan oleh tenaga medis setelah mendapatkan penjelasan.',
                        'Menanggung biaya pengobatan yang saya terima sesuai ketentuan yang berlaku.',
                        'Menghormati hak pasien lain dan petugas medis yang memberikan pelayanan.',
                    ],
                ],
            ],
        ];
    }
}
