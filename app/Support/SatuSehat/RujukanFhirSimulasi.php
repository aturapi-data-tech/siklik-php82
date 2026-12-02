<?php

namespace App\Support\SatuSehat;

use App\Support\Rujukan\RujukanFhirOptions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Mode SIMULASI rujukan FHIR langsung SATUSEHAT (rujuk IGD / Rawat Inap, App\Http\Traits\SATUSEHAT\
 * SatuSehatRujukanTrait) — latihan & uji panel TANPA jaringan. Dinyalakan lewat config
 * `satusehat.rujukan_simulasi` (env SATUSEHAT_RUJUKAN_SIMULASI / Pengaturan Integrasi).
 *
 * Bentuk jawaban meniru balasan staging yang terekam di grup "SATUSEHAT Rujukan X PCare X VClaim"
 * (Postman V30062026, Playbook v6.1): Task Pra Permintaan berisi contained Questionnaire kriteria
 * (ranap: Terapi/Tindakan Medis/Upaya Diagnosis dengan linkId per diagnosa; IGD: grup "0"
 * pertanyaan 000001–000005), Task kandidat dengan output[] Organization + providerAtribute,
 * Bundle transaction-response (Task + CarePlan), dan ServiceRequest ber-identifier
 * referral-number-satusehat. Tugas rujukan yang dikirim otomatis DITERIMA (accepted) RS contoh.
 *
 * Semua nama/kode faskes DUMMY berawalan "CONTOH"; nomor rujukan berawalan 999.
 */
final class RujukanFhirSimulasi
{
    private const KUNCI = 'satusehat-rujukan-simulasi:state';

    private const KANDIDAT = [
        ['orgId' => '100900001', 'nama' => 'RSUD CONTOH TULUNGAGUNG', 'jarak' => '3.2', 'waktu' => '10', 'strata' => 'Dasar', 'bpjs' => '3504R901',
            'alamat' => 'JL. CONTOH NO. 1', 'kota' => 'TULUNGAGUNG'],
        ['orgId' => '100900002', 'nama' => 'RS CONTOH MADYA TRENGGALEK', 'jarak' => '28.7', 'waktu' => '45', 'strata' => 'Madya', 'bpjs' => '3503R902',
            'alamat' => 'JL. CONTOH NO. 2', 'kota' => 'TRENGGALEK'],
        ['orgId' => '100900003', 'nama' => 'RS CONTOH UTAMA SURABAYA', 'jarak' => '154.9', 'waktu' => '180', 'strata' => 'Utama', 'bpjs' => '3578R903',
            'alamat' => 'JL. CONTOH NO. 3', 'kota' => 'SURABAYA'],
    ];


    /**
     * @return array{code: int, body: array|string}
     */
    public static function jawab(string $method, string $endpoint, ?array $data): array
    {
        $method = strtoupper($method);
        $state = Cache::get(self::KUNCI, ['tugas' => []]);
        $endpoint = ltrim($endpoint, '/');

        $hasil = match (true) {
            $method === 'POST' && $endpoint === 'Task' => self::postTask($data ?? [], $state),
            $method === 'GET' && str_starts_with($endpoint, 'Task?_id=') => self::getTask(urldecode(substr($endpoint, 9)), $state),
            $method === 'GET' && str_starts_with($endpoint, 'Task?code=referral-approval-request') => self::taskByRequester($endpoint, $state),
            $method === 'POST' && $endpoint === '' => self::postBundle($data ?? [], $state),
            $method === 'POST' && $endpoint === 'ServiceRequest' => self::postServiceRequest($data ?? []),
            $method === 'PATCH' && str_starts_with($endpoint, 'Task/') => self::cancelTask(substr($endpoint, 5), $state),
            $method === 'GET' && str_starts_with($endpoint, 'Organization/') => self::organisasi(urldecode(substr($endpoint, 13))),
            default => ['code' => 404, 'body' => ['resourceType' => 'OperationOutcome', 'issue' => [[
                'severity' => 'error', 'code' => 'not-found', 'diagnostics' => '[SIMULASI] endpoint tidak dikenal: ' . $method . ' ' . $endpoint,
            ]]]],
        };

        Cache::put(self::KUNCI, $state, now()->addDay());

        return $hasil;
    }

    private static function postTask(array $task, array &$state): array
    {
        $kode = (string) ($task['code']['coding'][0]['code'] ?? '');
        $id = 'sim-' . Str::uuid();

        if ($kode === 'referral-pre-request') {
            $igd = collect($task['input'] ?? [])->contains(fn ($in) => ($in['valueCoding']['code'] ?? '') === '385868005');
            $diagnosa = (string) collect($task['input'] ?? [])->firstWhere('type.coding.0.code', 'primary-diagnosis')['valueCoding']['code'] ?? '';
            $kuesioner = $igd
                ? ['resourceType' => 'Questionnaire', 'id' => 'q100-igd', 'status' => 'active', 'title' => 'Kriteria Rujukan Gawat Darurat',
                    'item' => [['linkId' => '0', 'text' => 'GAWAT DARURAT', 'type' => 'group',
                        'item' => collect(RujukanFhirOptions::PERTANYAAN_IGD)->map(fn ($teks, $linkId) => ['linkId' => $linkId, 'text' => $teks, 'type' => 'boolean'])->values()->all()]]]
                : ['resourceType' => 'Questionnaire', 'id' => 'q100-ranap', 'status' => 'active', 'title' => 'Kriteria Rujukan',
                    // linkId dinamis per diagnosa (aturan asli) — dibuat dari hash kode diagnosa.
                    'item' => [
                        ['linkId' => self::linkId($diagnosa, 1), 'text' => 'Terapi', 'type' => 'boolean'],
                        ['linkId' => self::linkId($diagnosa, 2), 'text' => 'Tindakan Medis', 'type' => 'string'],
                        ['linkId' => self::linkId($diagnosa, 3), 'text' => 'Upaya Diagnosis', 'type' => 'boolean'],
                    ]];

            return ['code' => 201, 'body' => array_merge($task, ['id' => $id, 'contained' => [$kuesioner]])];
        }

        if ($kode === 'request-referral-candidate') {
            $state['tugas'][$id] = ['jenis' => 'kandidat'];

            return ['code' => 201, 'body' => array_merge($task, ['id' => $id, 'status' => 'requested'])];
        }

        return ['code' => 400, 'body' => ['resourceType' => 'OperationOutcome', 'issue' => [[
            'severity' => 'error', 'code' => 'invalid', 'diagnostics' => '[SIMULASI] Task code tidak dikenal: ' . $kode,
        ]]]];
    }

    private static function getTask(string $taskId, array $state): array
    {
        $tugas = $state['tugas'][$taskId] ?? null;
        if (!$tugas) {
            return ['code' => 200, 'body' => ['resourceType' => 'Bundle', 'type' => 'searchset', 'total' => 0, 'entry' => []]];
        }

        $task = $tugas['jenis'] === 'kandidat'
            ? ['resourceType' => 'Task', 'id' => $taskId, 'status' => 'completed', 'output' => array_map(fn ($rs) => [
                'type' => ['coding' => [['system' => 'http://terminology.kemkes.go.id', 'code' => 'referral-candidate']]],
                'valueReference' => [
                    'reference' => 'Organization/' . $rs['orgId'],
                    'display' => $rs['nama'],
                    'extension' => [['url' => 'https://fhir.kemkes.go.id/r4/StructureDefinition/providerAtribute', 'extension' => [
                        ['url' => 'distance', 'valueDecimal' => (float) $rs['jarak']],
                        ['url' => 'estimated-time', 'valueDecimal' => (float) $rs['waktu']],
                        ['url' => 'strata', 'valueString' => $rs['strata']],
                        ['url' => 'bpjs-code', 'valueString' => $rs['bpjs']],
                        ['url' => 'bed-availability', 'extension' => [
                            ['url' => 'category', 'valueString' => 'Non Intensif'],
                            ['url' => 'name', 'valueString' => 'Kelas III'],
                            ['url' => 'total', 'valueInteger' => 20],
                            ['url' => 'occupied', 'valueInteger' => 15],
                            ['url' => 'available', 'valueInteger' => 5],
                        ]],
                    ]]],
                ],
            ], self::KANDIDAT)]
            : self::taskTugas($taskId, $tugas);

        return ['code' => 200, 'body' => ['resourceType' => 'Bundle', 'type' => 'searchset', 'total' => 1, 'entry' => [['resource' => $task]]]];
    }

    /** Task tugas rujukan — RS contoh langsung MENERIMA (status completed + output accepted). */
    private static function taskTugas(string $taskId, array $tugas): array
    {
        $task = [
            'resourceType' => 'Task',
            'id' => $taskId,
            'status' => $tugas['batal'] ?? false ? 'cancelled' : 'completed',
            'authoredOn' => $tugas['authoredOn'] ?? now('UTC')->format('Y-m-d\TH:i:sP'),
            'basedOn' => [['reference' => 'CarePlan/' . ($tugas['carePlanId'] ?? '')]],
            'owner' => ['reference' => 'Organization/' . ($tugas['owner'] ?? '')],
            'encounter' => ['reference' => 'Encounter/' . ($tugas['encounterId'] ?? '')],
        ];
        if (!($tugas['batal'] ?? false)) {
            $task['output'] = [[
                'type' => ['coding' => [['system' => 'http://terminology.kemkes.go.id', 'code' => 'referral-approval-response']]],
                'valueCoding' => ['system' => 'http://terminology.kemkes.go.id', 'code' => 'accepted', 'display' => 'Accepted'],
            ]];
        }

        return $task;
    }

    private static function taskByRequester(string $endpoint, array $state): array
    {
        parse_str((string) parse_url('http://x/?' . substr($endpoint, 5), PHP_URL_QUERY), $param);
        $encounter = (string) ($param['encounter'] ?? '');
        $entry = collect($state['tugas'])
            ->filter(fn ($tugas) => ($tugas['jenis'] ?? '') === 'approval' && ($encounter === '' || ($tugas['encounterId'] ?? '') === $encounter))
            ->map(fn ($tugas, $id) => ['resource' => self::taskTugas($id, $tugas)])
            ->values()->all();

        return ['code' => 200, 'body' => ['resourceType' => 'Bundle', 'type' => 'searchset', 'total' => count($entry), 'entry' => $entry]];
    }

    private static function postBundle(array $bundle, array &$state): array
    {
        $entri = [];
        $task = null;
        $carePlanId = '';
        foreach ($bundle['entry'] ?? [] as $entry) {
            $resource = $entry['resource'] ?? [];
            if (($resource['resourceType'] ?? '') === 'CarePlan') {
                $carePlanId = 'sim-cp-' . Str::uuid();
                $entri[] = ['response' => ['status' => '201 Created', 'location' => 'CarePlan/' . $carePlanId . '/_history/1']];
            } elseif (($resource['resourceType'] ?? '') === 'Task') {
                $task = $resource;
            }
        }
        if (!$task) {
            return ['code' => 400, 'body' => ['resourceType' => 'OperationOutcome', 'issue' => [[
                'severity' => 'error', 'code' => 'invalid', 'diagnostics' => '[SIMULASI] Bundle tanpa Task',
            ]]]];
        }

        // CarePlan lama dipakai ulang (Task menunjuk CarePlan/<id> yang sudah ada).
        if ($carePlanId === '') {
            $carePlanId = str_replace('CarePlan/', '', (string) ($task['basedOn'][0]['reference'] ?? ''));
        }

        $taskId = 'sim-tugas-' . Str::uuid();
        $state['tugas'][$taskId] = [
            'jenis' => 'approval',
            'owner' => str_replace('Organization/', '', (string) ($task['owner']['reference'] ?? '')),
            'carePlanId' => $carePlanId,
            'encounterId' => str_replace('Encounter/', '', (string) ($task['encounter']['reference'] ?? '')),
            'authoredOn' => now('UTC')->format('Y-m-d\TH:i:sP'),
        ];
        $entri[] = ['response' => ['status' => '201 Created', 'location' => 'Task/' . $taskId . '/_history/1']];

        return ['code' => 200, 'body' => ['resourceType' => 'Bundle', 'type' => 'transaction-response', 'entry' => $entri]];
    }

    private static function postServiceRequest(array $serviceRequest): array
    {
        $id = 'sim-sr-' . Str::uuid();
        $nomor = '999' . str_pad((string) random_int(0, 99999999999999), 14, '0', STR_PAD_LEFT);

        return ['code' => 201, 'body' => array_merge($serviceRequest, [
            'id' => $id,
            'identifier' => array_merge($serviceRequest['identifier'] ?? [], [[
                'system' => 'http://sys-ids.kemkes.go.id/referral-number-satusehat',
                'value' => $nomor,
            ]]),
        ])];
    }

    private static function cancelTask(string $taskId, array &$state): array
    {
        if (isset($state['tugas'][$taskId])) {
            $state['tugas'][$taskId]['batal'] = true;
        }

        return ['code' => 200, 'body' => ['resourceType' => 'Task', 'id' => $taskId, 'status' => 'cancelled']];
    }

    private static function organisasi(string $orgId): array
    {
        $rs = collect(self::KANDIDAT)->firstWhere('orgId', $orgId);
        if (!$rs) {
            return ['code' => 404, 'body' => ['resourceType' => 'OperationOutcome', 'issue' => [['severity' => 'error', 'code' => 'not-found']]]];
        }

        return ['code' => 200, 'body' => [
            'resourceType' => 'Organization', 'id' => $orgId, 'name' => $rs['nama'],
            'address' => [['line' => [$rs['alamat']], 'city' => $rs['kota'], 'country' => 'ID']],
        ]];
    }

    private static function linkId(string $diagnosa, int $urut): string
    {
        return (string) (10000 + (crc32($diagnosa . '#' . $urut) % 89999));
    }
}
