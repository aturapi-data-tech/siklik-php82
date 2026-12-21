<?php

namespace App\Support\Terminologi;

// ┌─ SATUSEHAT ─────────────────────────────────────────────────────────────
// │ Peta        : 2. Encounter → Encounter.hospitalization.dischargeDisposition
// │               (HL7 discharge-disposition; RI: SNOMED dari status pulang)
// │ Jalur       : RJ
// │ Arah data   : perencanaan.tindakLanjut (RJ/UGD) · perencanaan.tindakLanjut.tindakLanjutKode (RI)
// │               · transfer kasir RJ→UGD → cara keluar saat PUT finished
// │ Dipakai oleh: langkah encounter RJ/UGD/RI (Kirim/*), langkah resume-medis RI (Kirim/Ri),
// │               coding-perencanaan-rj|ugd|ri, rm-perencanaan-ri, daftar-ri, resume/ringkasan pulang RI
// │ Catatan     : OPTIONS = sumber tunggal status pulang RI; LEGACY_FIX menambal kode lama salah arti
// └─────────────────────────────────────────────────────────────────────────

/**
 * Tindak Lanjut Rawat Jalan siklik (`perencanaan.tindakLanjut.tindakLanjut`, kode "Status Pulang
 * RJ" BPJS PCare) → `Encounter.hospitalization.dischargeDisposition` SATUSEHAT.
 *
 * CodeSystem HL7 discharge-disposition, sama dengan sirus (App\Support\Terminologi\DischargeDisposition::
 * rawatJalan, kode diverifikasi di tx.fhir.org 28 Okt 2026). Bedanya hanya kunci masukannya: siklik
 * menyimpan kode BPJS, sirus menyimpan label.
 *
 * Rujukan (4 vertikal, 6 horizontal, A atas permintaan sendiri) → `other-hcf`. Untuk RBKP, nomor
 * rujukan SATUSEHAT & faskes tujuan ikut di `text`, supaya Encounter menjelaskan ServiceRequest
 * rujukan yang dibuat BPJS atas Encounter ini.
 */
final class B02EncounterDischargeDisposition
{
    private const PETA = [
        '0' => ['code' => 'home',      'display' => 'Home',                      'teks' => 'Pulang, sembuh'],
        '1' => ['code' => 'exp',       'display' => 'Expired',                   'teks' => 'Meninggal'],
        '2' => ['code' => 'aadvice',   'display' => 'Left against advice',       'teks' => 'Pulang paksa'],
        '3' => ['code' => 'home',      'display' => 'Home',                      'teks' => 'Berobat jalan'],
        '4' => ['code' => 'other-hcf', 'display' => 'Other healthcare facility', 'teks' => 'Dirujuk vertikal'],
        '6' => ['code' => 'other-hcf', 'display' => 'Other healthcare facility', 'teks' => 'Dirujuk horizontal'],
        '9' => ['code' => 'oth',       'display' => 'Other',                     'teks' => 'Lain-lain'],
        'A' => ['code' => 'other-hcf', 'display' => 'Other healthcare facility', 'teks' => 'Dirujuk atas permintaan sendiri (APS)'],
    ];

    /**
     * Cara keluar satu kunjungan: Rujukan IGD / Rawat Inap jalur FHIR SATUSEHAT yang SUDAH terbit
     * (node rujukanKompetensiFhir.hasil.noRujukanSatuSehat) didahulukan — pasien jelas meninggalkan
     * klinik ke RS lain apa pun Status Pulang BPJS-nya; selain itu dari Status Pulang + hasil RBKP.
     */
    public static function dariKunjungan(array $dataRJ): ?array
    {
        $fhir = (array) ($dataRJ['rujukanKompetensiFhir'] ?? []);
        $nomorFhir = trim((string) ($fhir['hasil']['noRujukanSatuSehat'] ?? ''));
        if ($nomorFhir !== '') {
            $jalur = ($fhir['jalur'] ?? '') === 'ranap' ? 'rawat inap' : 'IGD';

            return [
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/discharge-disposition',
                    'code' => 'other-hcf',
                    'display' => 'Other healthcare facility',
                ]],
                'text' => 'Dirujuk ke ' . $jalur . ' ' . trim((string) ($fhir['hasil']['tujuanNama'] ?? 'RS')) . ' — No. Rujukan SATUSEHAT ' . $nomorFhir,
            ];
        }

        return self::dariStatusPulang(
            \App\Support\Pcare\EmrPcare::statusPulang($dataRJ),
            (array) ($dataRJ['rujukanKompetensi']['hasil'] ?? []),
        );
    }

    /**
     * @param  string|null $kdStatusPulang  kode BPJS dari Tindak Lanjut EMR
     * @param  array       $rujukan         node rujukanKompetensi.hasil (boleh kosong)
     * @return array|null  CodeableConcept; null bila kode kosong/tak dikenal (jangan menebak)
     */
    public static function dariStatusPulang(?string $kdStatusPulang, array $rujukan = []): ?array
    {
        $kode = strtoupper(trim((string) $kdStatusPulang));
        if (!isset(self::PETA[$kode])) {
            return null;
        }

        $peta = self::PETA[$kode];
        $teks = $peta['teks'];
        $noRujukan = trim((string) ($rujukan['noRujukanSatuSehat'] ?? ''));
        if ($noRujukan !== '') {
            $teks .= ' ke ' . trim((string) ($rujukan['tujuanNama'] ?? '-')) . ' — No. Rujukan SATUSEHAT ' . $noRujukan;
        }

        return [
            'coding' => [[
                'system' => 'http://terminology.hl7.org/CodeSystem/discharge-disposition',
                'code' => $peta['code'],
                'display' => $peta['display'],
            ]],
            'text' => $teks,
        ];
    }
}
