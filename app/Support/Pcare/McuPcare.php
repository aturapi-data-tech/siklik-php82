<?php

namespace App\Support\Pcare;

/**
 * Bentuk & label isian MCU PCare (endpoint `MCU`). Satu sumber untuk form, payload, dan tampilan.
 *
 * Nilai numerik kosong dikirim 0 (konvensi PCare: 0 = tidak diperiksa); teks kosong → null.
 * Pra-isi dari EMR hanya untuk yang memang tercatat (tensi & GDS di tanda vital) — sisanya
 * diketik petugas dari hasil lab, tidak ditebak.
 */
final class McuPcare
{
    /** grup => [field => label]; field berakhiran '*' = teks (bukan angka). */
    public const GRUP = [
        'Tekanan Darah' => ['tekananDarahSistole' => 'Sistole (mmHg)', 'tekananDarahDiastole' => 'Diastole (mmHg)'],
        'Darah Rutin' => [
            'darahRutinHemo' => 'Hemoglobin', 'darahRutinLeu' => 'Leukosit', 'darahRutinErit' => 'Eritrosit',
            'darahRutinLaju' => 'Laju Endap Darah', 'darahRutinHema' => 'Hematokrit', 'darahRutinTrom' => 'Trombosit',
        ],
        'Lemak Darah' => ['lemakDarahHDL' => 'HDL', 'lemakDarahLDL' => 'LDL', 'lemakDarahChol' => 'Kolesterol Total', 'lemakDarahTrigli' => 'Trigliserida'],
        'Gula Darah' => ['gulaDarahSewaktu' => 'Sewaktu', 'gulaDarahPuasa' => 'Puasa', 'gulaDarahPostPrandial' => 'Post Prandial', 'gulaDarahHbA1c' => 'HbA1c'],
        'Fungsi Hati' => [
            'fungsiHatiSGOT' => 'SGOT', 'fungsiHatiSGPT' => 'SGPT', 'fungsiHatiGamma' => 'Gamma GT',
            'fungsiHatiProtKual' => 'Protein Kualitatif', 'fungsiHatiAlbumin' => 'Albumin',
        ],
        'Fungsi Ginjal' => ['fungsiGinjalCrea' => 'Kreatinin', 'fungsiGinjalUreum' => 'Ureum', 'fungsiGinjalAsam' => 'Asam Urat'],
        'Fungsi Jantung' => ['fungsiJantungABI' => 'ABI', 'fungsiJantungEKG*' => 'EKG', 'fungsiJantungEcho*' => 'Echo'],
        'Lain-lain' => ['radiologiFoto*' => 'Radiologi Foto', 'funduskopi*' => 'Funduskopi', 'pemeriksaanLain*' => 'Pemeriksaan Lain', 'keterangan*' => 'Keterangan'],
    ];

    /** Isian kosong + pra-isi dari EMR. Kunci tanpa '*'. */
    public static function isianAwal(array $dataRJ): array
    {
        $isian = [];
        foreach (self::GRUP as $field) {
            foreach (array_keys($field) as $nama) {
                $isian[rtrim($nama, '*')] = '';
            }
        }

        $tv = EmrPcare::tandaVital($dataRJ);
        $isian['tekananDarahSistole'] = $tv['sistole'] ?: '';
        $isian['tekananDarahDiastole'] = $tv['diastole'] ?: '';
        $gds = $dataRJ['pemeriksaan']['tandaVital']['gda'] ?? '';
        $isian['gulaDarahSewaktu'] = is_numeric($gds) ? $gds : '';

        return $isian;
    }

    /** Isian dari satu baris respons `MCU/kunjungan` (untuk edit). */
    public static function isianDariRespons(array $baris): array
    {
        $isian = [];
        foreach (self::GRUP as $field) {
            foreach (array_keys($field) as $nama) {
                $kunci = rtrim($nama, '*');
                $nilai = $baris[$kunci] ?? '';
                // 0 = "tidak diperiksa" hanya untuk field ANGKA; teks "0" adalah isian sah (temuan tes properti).
                $kosong = $nilai === null || (!str_ends_with($nama, '*') && is_numeric($nilai) && (float) $nilai == 0);
                $isian[$kunci] = $kosong ? '' : (string) $nilai;
            }
        }

        return $isian;
    }

    public static function badan(array $isian, string $noKunjungan, string $tglPelayanan, int $kdMcu = 0): array
    {
        $badan = [
            'kdMCU' => $kdMcu,
            'noKunjungan' => $noKunjungan,
            'kdProvider' => (string) config('bpjs.pcare.provider'),
            'tglPelayanan' => $tglPelayanan,
        ];
        foreach (self::GRUP as $field) {
            foreach (array_keys($field) as $nama) {
                $kunci = rtrim($nama, '*');
                $nilai = trim((string) ($isian[$kunci] ?? ''));
                $badan[$kunci] = str_ends_with($nama, '*')
                    ? ($nilai !== '' ? $nilai : null)
                    : (is_numeric(str_replace(',', '.', $nilai)) ? (float) str_replace(',', '.', $nilai) : 0.0);   // selalu float: kosong & "0" sama persis
            }
        }

        return $badan;
    }
}
