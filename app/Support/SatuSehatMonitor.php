<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Rekap pengiriman SATUSEHAT per bulan — berapa kunjungan yang tiap resource-nya sudah terkirim.
 *
 * Sumbernya node `satusehat` di JSON EMR tiap kunjungan, jadi deteksinya memakai INSTR pada CLOB — bukan
 * JSON_VALUE, yang tak ada di Oracle 10g. Penanda sengaja memakai `"kunci":["` sehingga array KOSONG (`[]`)
 * tidak ikut terhitung. Keadaan per langkah dibaca dari kelas langkahnya (tab Capaian), bukan dari sini.
 */
class SatuSehatMonitor
{
    /** `penanda` = potongan teks yang HARUS ada di JSON bila resource itu sudah terkirim (daftar = salah satu). */
    public const RESOURCE = [
        'encounter' => ['label' => 'Kunjungan', 'fhir' => 'Encounter', 'penanda' => ['"encounterId":"']],
        'condition' => ['label' => 'Diagnosis', 'fhir' => 'Condition', 'penanda' => ['"conditionIds":["']],
        'observation' => ['label' => 'Observasi', 'fhir' => 'Observation', 'penanda' => ['"observationIds":["']],
        'procedure' => ['label' => 'Tindakan', 'fhir' => 'Procedure', 'penanda' => ['"procedureIds":["']],
        'medicationRequest' => ['label' => 'Peresepan', 'fhir' => 'MedicationRequest', 'penanda' => ['"medicationRequestIds":["']],
        'medicationDispense' => ['label' => 'Obat diserahkan', 'fhir' => 'MedicationDispense', 'penanda' => ['"medicationDispenseIds":["']],
        'serviceRequest' => ['label' => 'Permintaan penunjang', 'fhir' => 'ServiceRequest', 'penanda' => ['"labServiceRequestIds":["', '"radServiceRequestIds":["']],
        'specimen' => ['label' => 'Spesimen lab', 'fhir' => 'Specimen', 'penanda' => ['"labSpecimenIds":["']],
        'diagnosticReport' => ['label' => 'Hasil penunjang', 'fhir' => 'DiagnosticReport', 'penanda' => ['"labDiagnosticReportIds":["', '"radDiagnosticReportIds":["']],
        'composition' => ['label' => 'Resume medis', 'fhir' => 'Composition', 'penanda' => ['"compositionId":"']],
    ];

    /** Ekspresi SQL 1/0 "resource ini sudah terkirim" untuk satu baris sktxn_rjhdrs. */
    public static function ekspresiTerkirim(string $resource): string
    {
        // Penanda = konstanta kelas ini (bukan ketikan) dan tak memuat kutip tunggal → aman sebagai literal.
        $syaratList = array_map(fn(string $penanda) => "INSTR(datadaftarpolirj_json, '{$penanda}') > 0", self::RESOURCE[$resource]['penanda']);

        return 'CASE WHEN ' . implode(' OR ', $syaratList) . ' THEN 1 ELSE 0 END';
    }

    /**
     * Satu bulan: total kunjungan + jumlah terkirim per resource. Satu pemindaian CLOB sebulan → di-cache (bulan
     * lewat 60 menit, bulan berjalan 5 menit).
     *
     * @param  string $bulan 'YYYY-MM'
     * @return array{total: int, terkirim: array<string, int>}
     */
    public static function rekapBulan(string $bulan): array
    {
        return Cache::remember("satusehat-monitor:{$bulan}", now()->addMinutes($bulan < date('Y-m') ? 60 : 5), function () use ($bulan) {
            $kolomList = ['count(*) as total'];
            foreach (array_keys(self::RESOURCE) as $resource) {
                $kolomList[] = 'sum(' . self::ekspresiTerkirim($resource) . ') as ' . strtolower($resource);
            }
            $baris = DB::table('sktxn_rjhdrs')
                ->selectRaw(implode(', ', $kolomList))
                ->whereRaw("rj_date >= TO_DATE(?, 'YYYY-MM') AND rj_date < ADD_MONTHS(TO_DATE(?, 'YYYY-MM'), 1)", [$bulan, $bulan])
                ->first();

            $terkirim = [];
            foreach (array_keys(self::RESOURCE) as $resource) {
                $terkirim[$resource] = (int) ($baris->{strtolower($resource)} ?? 0);
            }

            return ['total' => (int) ($baris->total ?? 0), 'terkirim' => $terkirim];
        });
    }
}
