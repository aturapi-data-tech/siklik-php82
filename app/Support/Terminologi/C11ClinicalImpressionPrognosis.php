<?php

namespace App\Support\Terminologi;

// ┌─ SATUSEHAT ─────────────────────────────────────────────────────────────
// │ Peta        : 3. Klinis → ClinicalImpression.prognosisCodeableConcept (SNOMED; code 20481000)
// │ Jalur       : RJ
// │ Arah data   : perencanaan.prognosis.prognosis → kode SNOMED prognosis
// │ Dipakai oleh: langkah prognosis RJ/RI (Kirim/*), rm-perencanaan-rj|ri (pilihan EMR),
// │               coding-perencanaan-rj|ri
// └─────────────────────────────────────────────────────────────────────────

use Illuminate\Support\Facades\DB;

/**
 * Prognosis — SUMBER TUNGGAL untuk EMR (Perencanaan → Tindak Lanjut), payload PCare (kdPrognosa) dan
 * SATUSEHAT (Playbook RJ bab 22: ClinicalImpression 20481000 + prognosisCodeableConcept SNOMED).
 *
 * siklik = FKTP: dokter memilih SEKALI dari referensi Prognosa PCare (01–05, cache ref_bpjs_table
 * "Prognosa"); SNOMED untuk SATUSEHAT diturunkan dari kode itu. Disimpan di
 * perencanaan.prognosis.{kdPrognosa, keteranganPrognosis}. Dulu PCare membaca perencanaan.kdPrognosa
 * yang tak pernah ditulis form → semua kunjungan BPJS terkirim '01' Sanam (Sembuh) diam-diam.
 *
 * Pemetaan PCARE → SNOMED (kode diverifikasi aktif di tx.fhir.org 2026-12-02):
 *   01 Sanam / 02 Bonam → 170968001 Prognosis good; 03 Malam → 170969009 Prognosis bad;
 *   04 Dubia ad Sanam/Bonam (ragu, cenderung baik) → 65872000 Fair prognosis;
 *   05 Dubia ad Malam (ragu, cenderung buruk) → 67334001 Guarded prognosis.
 * ⚠️ JANGAN memakai kode alur apikesehatan.com (3 dari 4 salah — lihat riwayat sirus 2026-10-28).
 */
final class C11ClinicalImpressionPrognosis
{
    public const CODE = ['system' => 'http://snomed.info/sct', 'code' => '20481000', 'display' => 'Determination of prognosis'];

    /** kdPrognosa PCare => [label cadangan bila cache ref BPJS kosong, SNOMED, display resmi]. */
    public const PCARE = [
        '01' => ['label' => 'Sanam (Sembuh)', 'code' => '170968001', 'display' => 'Prognosis good'],
        '02' => ['label' => 'Bonam (Baik)', 'code' => '170968001', 'display' => 'Prognosis good'],
        '03' => ['label' => 'Malam (Buruk/Jelek)', 'code' => '170969009', 'display' => 'Prognosis bad'],
        '04' => ['label' => 'Dubia ad Sanam/Bonam (ragu-ragu, cenderung sembuh/baik)', 'code' => '65872000', 'display' => 'Fair prognosis'],
        '05' => ['label' => 'Dubia ad Malam (ragu-ragu, cenderung buruk)', 'code' => '67334001', 'display' => 'Guarded prognosis'],
    ];

    /** Label sirus lama (perencanaan.prognosis.prognosis) — hanya dibaca bila kdPrognosa kosong. */
    public const OPTIONS = [
        'Baik'                   => ['code' => '170968001', 'display' => 'Prognosis good'],
        'Sedang'                 => ['code' => '65872000',  'display' => 'Fair prognosis'],
        'Buruk'                  => ['code' => '170969009', 'display' => 'Prognosis bad'],
        'Belum Dapat Ditentukan' => ['code' => '170970005', 'display' => 'Prognosis uncertain'],
    ];

    /**
     * Pilihan untuk form EMR: kode yang ADA di cache referensi Prognosa PCare (ref BPJS), dengan label
     * siklik (PCARE) — bukan nama dari BPJS: nama resmi kode 05 di referensi BPJS keliru ("Dubia Ad Malam
     * … Cenderung Sembuh/Baik", padahal ad malam = cenderung buruk). Cache kosong → semua kode PCARE.
     *
     * @return array<string, string> kdPrognosa => label
     */
    public static function pilihan(): array
    {
        $daftar = [];
        try {
            $json = DB::table('ref_bpjs_table')->whereRaw('upper(ref_keterangan) = ?', ['PROGNOSA'])->value('ref_json');
            foreach ((array) json_decode((string) $json, true) as $baris) {
                $kd = trim((string) ($baris['kdPrognosa'] ?? ''));
                if (isset(self::PCARE[$kd])) {
                    $daftar[$kd] = self::PCARE[$kd]['label'];
                }
            }
        } catch (\Throwable) {
            // cache tak terbaca → pakai daftar bawaan
        }

        return $daftar ?: array_map(fn ($p) => $p['label'], self::PCARE);
    }

    /** kdPrognosa kunjungan ('' bila belum diisi). Key lama perencanaan.kdPrognosa tetap dibaca. */
    public static function kodePcare(array $dataRJ): string
    {
        $perencanaan = $dataRJ['perencanaan'] ?? [];

        return trim((string) (($perencanaan['prognosis']['kdPrognosa'] ?? '') ?: ($perencanaan['kdPrognosa'] ?? '')));
    }

    /**
     * SNOMED prognosis kunjungan: dari kdPrognosa PCare; bila kosong, dari label sirus lama.
     *
     * @return array{code: string, display: string, label: string}|null
     */
    public static function snomed(array $dataRJ): ?array
    {
        $kd = self::kodePcare($dataRJ);
        if (isset(self::PCARE[$kd])) {
            return ['code' => self::PCARE[$kd]['code'], 'display' => self::PCARE[$kd]['display'], 'label' => $kd . ' ' . self::PCARE[$kd]['label']];
        }
        $label = trim((string) ($dataRJ['perencanaan']['prognosis']['prognosis'] ?? ''));
        $lama = self::kode($label);

        return $lama ? $lama + ['label' => $label] : null;
    }

    /** @return array{code: string, display: string}|null */
    public static function kode(?string $label): ?array
    {
        return self::OPTIONS[trim((string) $label)] ?? null;
    }
}
