<?php

namespace Tests\Feature;

use App\Http\Traits\SATUSEHAT\SatuSehatRujukanTrait;
use App\Support\Rujukan\RujukanFhirOptions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Alur rujukan IGD / Rawat Inap jalur FHIR SATUSEHAT dalam mode SIMULASI — tanpa jaringan
 * (Http::preventStrayRequests memastikan tidak ada satu pun panggilan keluar). Log
 * web_log_status ditulis di dalam transaksi yang di-rollback.
 */
class RujukanFhirSimulasiTest extends TestCase
{
    private object $rujukan;

    protected function setUp(): void
    {
        parent::setUp();
        config(['satusehat.rujukan_simulasi' => true, 'satusehat.organization_id' => '100000000']);
        Cache::forget('satusehat-rujukan-simulasi:state');
        Http::preventStrayRequests();
        DB::beginTransaction();

        $this->rujukan = new class {
            use SatuSehatRujukanTrait {
                rujukanTaskPraPermintaan as public;
                rujukanKriteriaRanapDariPraPermintaan as public;
                rujukanPertanyaanIgdDariPraPermintaan as public;
                rujukanGetTask as public;
                rujukanTaskDariResponse as public;
                rujukanParseKandidat as public;
                rujukanBundleApproval as public;
                rujukanIdDariBundleResponse as public;
                rujukanEntriBundleGagal as public;
                rujukanKeputusanDariTask as public;
                rujukanServiceRequest as public;
                rujukanNomorDariServiceRequest as public;
                rujukanTaskCancel as public;
            }
        };
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_pra_permintaan_igd_berisi_lima_pertanyaan_resmi(): void
    {
        $respon = $this->rujukan->rujukanTaskPraPermintaan([
            'jalur' => 'igd', 'identifier' => 'uji', 'encounterId' => 'enc', 'diagnosaKode' => 'J18.9', 'diagnosaDesc' => 'Pneumonia',
        ]);

        $this->assertSame(201, $respon['code']);
        $this->assertSame(RujukanFhirOptions::PERTANYAAN_IGD, $this->rujukan->rujukanPertanyaanIgdDariPraPermintaan($respon['body']));
    }

    public function test_pra_permintaan_ranap_memberi_tiga_kriteria_dengan_linkid_per_diagnosa(): void
    {
        $konteks = ['jalur' => 'ranap', 'identifier' => 'uji', 'encounterId' => 'enc', 'diagnosaDesc' => '-'];
        $a = $this->rujukan->rujukanKriteriaRanapDariPraPermintaan($this->rujukan->rujukanTaskPraPermintaan($konteks + ['diagnosaKode' => 'K56.7'])['body']);
        $b = $this->rujukan->rujukanKriteriaRanapDariPraPermintaan($this->rujukan->rujukanTaskPraPermintaan($konteks + ['diagnosaKode' => 'J18.9'])['body']);

        $this->assertSame(['terapi', 'tindakan', 'upaya'], array_keys($a));
        $this->assertNotSame($a['terapi']['linkId'], $b['terapi']['linkId']);
    }

    public function test_bundle_tugas_diterima_lalu_servicerequest_menerbitkan_nomor(): void
    {
        $bundle = $this->rujukan->rujukanBundleApproval([
            'identifierTask' => 'uji-task', 'identifierCarePlan' => 'uji-cp', 'taskKandidatId' => 'kand',
            'encounterId' => 'enc-1', 'patientUuid' => 'P1', 'patientName' => 'Pasien', 'practitionerUuid' => 'N1',
            'practitionerName' => 'Dokter', 'orgTujuanId' => '100900001', 'orgTujuanNama' => 'RSUD CONTOH TULUNGAGUNG',
            'jalur' => 'igd', 'deskripsi' => 'uji', 'specialityCode' => 'L03', 'specialityDisplay' => 'Pelayanan Gawat Darurat',
        ]);
        $this->assertSame('', $this->rujukan->rujukanEntriBundleGagal($bundle['body']));
        $taskId = $this->rujukan->rujukanIdDariBundleResponse($bundle['body'], 'Task');
        $carePlanId = $this->rujukan->rujukanIdDariBundleResponse($bundle['body'], 'CarePlan');
        $this->assertNotSame('', $taskId);
        $this->assertNotSame('', $carePlanId);

        $task = $this->rujukan->rujukanTaskDariResponse($this->rujukan->rujukanGetTask($taskId)['body']);
        $this->assertSame('accepted', $this->rujukan->rujukanKeputusanDariTask($task));

        $serviceRequest = $this->rujukan->rujukanServiceRequest([
            'identifier' => 'uji-sr', 'carePlanId' => $carePlanId, 'jalur' => 'igd', 'deskripsi' => 'uji',
            'patientUuid' => 'P1', 'encounterId' => 'enc-1', 'orgTujuanId' => '100900001',
            'orgTujuanNama' => 'RSUD CONTOH TULUNGAGUNG', 'taskApprovalId' => $taskId, 'taskKandidatId' => 'kand',
        ]);
        $this->assertSame(201, $serviceRequest['code']);
        $this->assertStringStartsWith('999', $this->rujukan->rujukanNomorDariServiceRequest($serviceRequest['body']));

        $this->rujukan->rujukanTaskCancel($taskId);
        $task = $this->rujukan->rujukanTaskDariResponse($this->rujukan->rujukanGetTask($taskId)['body']);
        $this->assertSame('cancelled', $task['status']);
    }
}
