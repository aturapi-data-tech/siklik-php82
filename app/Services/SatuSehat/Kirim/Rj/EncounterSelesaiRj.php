<?php

namespace App\Services\SatuSehat\Kirim\Rj;

// ┌─ SATUSEHAT ─────────────────────────────────────────────────────────────
// │ Peta        : 2. Encounter → PUT finished (diagnosis DD/CC, dischargeDisposition, period.end)
// │ Jalur       : RJ
// │ Arah data   : taskId7 → taskId5 → rjDate (period.end) · Status Pulang BPJS / rujukan RBKP & FHIR
// │               (cara keluar) · satusehat.conditionIds / chiefComplaintId (diagnosis)
// │ Urutan kirim: sesudah Condition (Rule 10457), sebelum resume medis
// │ Dipakai oleh: kartu umum (kartu penutup modal), Finish Harian — MANUAL, sengaja tidak dipicu antrean.
// │ Sidik       : encounterSelesaiSidik (jam selesai + cara keluar) — dikoreksi sesudah finished → GET, perbaiki, PUT.
// │ Catatan     : DITAHAN selama rujukan RBKP belum terbit (BPJS membuat ServiceRequest atas Encounter ini).
// └─────────────────────────────────────────────────────────────────────────

use App\Services\SatuSehat\HasilKirim;
use App\Services\SatuSehat\Kirim\KeadaanKartu;
use App\Services\SatuSehat\Kirim\KonteksKirim;
use App\Support\Pcare\EmrPcare;
use App\Services\SatuSehat\Kirim\SidikEncounterSelesaiTrait;
use App\Support\Terminologi\B01EncounterNovelty;
use App\Support\Terminologi\B02EncounterDischargeDisposition;

/** Selesaikan Encounter RJ. Turunan EncounterRj: memakai kunci, key, dan kirimMasukRuang yang sama. */
class EncounterSelesaiRj extends EncounterRj
{
    use SidikEncounterSelesaiTrait;

    public function nama(): string
    {
        return 'encounter-selesai';
    }

    public function judul(): string
    {
        return 'Selesaikan Encounter';
    }

    public function keterangan(): string
    {
        return 'Update status encounter menjadi finished.';
    }

    public function kirim(KonteksKirim $konteks): HasilKirim
    {
        $encounterId = (string) $konteks->satuSehat('encounterId', '');
        if ($encounterId === '') {
            throw new \DomainException('Encounter belum dibuat.');
        }
        if ($konteks->satuSehat('encounterFinished')) {
            // Sudah finished: jam selesai / cara keluar yang dikoreksi di EMR dikirim ulang (sidik).
            $waktuSelesaiTerkini = (string) $this->sumberDataRj->jamSelesaiLayanan($konteks->dataKunjungan)['waktu'];
            if ($waktuSelesaiTerkini === '') {
                return HasilKirim::sudahTerkirim('Encounter sudah finished.');
            }

            return $this->perbaruiEncounterSelesai($konteks, $encounterId, $waktuSelesaiTerkini,
                $this->sumberDataRj->tanggal($waktuSelesaiTerkini, 'Jam selesai layanan')->toIso8601String(),
                B02EncounterDischargeDisposition::dariKunjungan($konteks->dataKunjungan));
        }
        // Encounter.diagnosis wajib (Rule 10457) — tolak lebih dulu, jangan kirim lalu pasti ditolak.
        $conditionIdList = $konteks->satuSehat('conditionIds', []);
        if (empty($conditionIdList)) {
            throw new \DomainException('Kirim Diagnosa (Condition) dulu — SATUSEHAT mewajibkan Encounter.diagnosis saat finish.');
        }

        $dataKunjunganRj = $konteks->dataKunjungan;
        // RBKP: rujukan dibuat BPJS atas Encounter ini — jangan ditutup sebelum nomor rujukannya terbit.
        if ($this->statusRujukan($dataKunjunganRj) === 'menunggu') {
            throw new \DomainException('Encounter belum ditutup: Tindak Lanjut = Rujuk Vertikal tapi rujukan RBKP belum terbit. Kirim rujukan dulu (EMR → Tindak Lanjut → Rujukan Kompetensi).');
        }
        $jamSelesai = $this->sumberDataRj->jamSelesaiLayanan($dataKunjunganRj);

        // Belum masuk ruang periksa: lengkapi dulu.
        if (!$konteks->satuSehat('encounterInProgress')) {
            $this->kirimMasukRuang($konteks, $this->sumberDataRj->jamMasukRuang($dataKunjunganRj),
                $this->sumberDataRj->tanggal((string) ($dataKunjunganRj['rjDate'] ?? ''), 'Tanggal kunjungan (rj_date)'),
                $this->sumberDataRj->ihsPoli($dataKunjunganRj));
        }

        // statusHistory tiap entri wajib start+end (Rule 10122) — dirapikan di trait.
        $encounter = $this->siapkanFinishEncounter(
            $this->getEncounter($encounterId),
            $this->sumberDataRj->tanggal($jamSelesai['waktu'], 'Jam selesai layanan')->toIso8601String(),
            $conditionIdList,
            $konteks->satuSehat('chiefComplaintId')
        );
        $caraKeluar = B02EncounterDischargeDisposition::dariKunjungan($dataKunjunganRj);
        if ($caraKeluar !== null) {
            $encounter['hospitalization']['dischargeDisposition'] = $caraKeluar;
        }
        $statusPasienBaruLama = $konteks->satuSehat('statusPasienBaruLama') ?? B01EncounterNovelty::rawatJalan($dataKunjunganRj);
        $this->makeRequest('put', "Encounter/{$encounterId}", $this->pasangStatusPasienBaruLama($encounter, $statusPasienBaruLama));
        $konteks->simpan(['encounterFinished' => true, 'statusPasienBaruLama' => $statusPasienBaruLama,
            'encounterSelesaiSidik' => $this->sidikIsianSelesai($jamSelesai['waktu'], $caraKeluar)]);

        if ($caraKeluar === null) {
            return HasilKirim::peringatan('Encounter finished, tapi TANPA cara keluar: Tindak Lanjut di Perencanaan belum diisi.');
        }

        return HasilKirim::sukses('Encounter finished — cara keluar: ' . $caraKeluar['text'] . '.'
            . ($jamSelesai['dariKunjungan'] ? ' Jam selesai = jam kunjungan (TaskId 5/7 tidak tercatat).' : ''));
    }

    public function pratinjau(KonteksKirim $konteks): array
    {
        $dataKunjunganRj = $konteks->dataKunjungan;
        $jamSelesai = $this->sumberDataRj->jamSelesaiLayanan($dataKunjunganRj);
        $caraKeluar = B02EncounterDischargeDisposition::dariKunjungan($dataKunjunganRj);

        return [
            ['label' => 'Jam selesai (period.end)', 'nilai' => $jamSelesai['waktu'] ?: '(KOSONG — Finish akan ditolak)',
             'ket' => $jamSelesai['dariKunjungan'] ? 'TaskId 5/7 kosong → jam kunjungan' : 'TaskId 7 (obat diserahkan) / TaskId 5 (keluar poli)'],
            ['label' => 'Diagnosa (Encounter.diagnosis)', 'nilai' => count($konteks->satuSehat('conditionIds', [])) . ' Condition terkirim'],
            ['label' => 'Cara keluar', 'nilai' => $caraKeluar['text'] ?? '(kosong — isi Tindak Lanjut di Perencanaan EMR)'],
        ];
    }

    public function keadaan(KonteksKirim $konteks): KeadaanKartu
    {
        $encounterSudahFinished = (bool) $konteks->satuSehat('encounterFinished');
        $caraKeluar = B02EncounterDischargeDisposition::dariKunjungan($konteks->dataKunjungan);
        $statusRujukan = $this->statusRujukan($konteks->dataKunjungan);
        $menungguRujukan = !$encounterSudahFinished && $statusRujukan === 'menunggu';

        return new KeadaanKartu(
            tampil: (string) $konteks->satuSehat('encounterId', '') !== '',   // baru muncul setelah Encounter ada
            terkirim: $encounterSudahFinished,
            bisaDikirim: !$menungguRujukan,
            labelTombol: $encounterSudahFinished ? 'Selesai' : 'Finish',
            catatanList: [...($menungguRujukan ? [KeadaanKartu::catatan('Rujukan RBKP belum terbit — Encounter ditahan sampai nomor rujukan ada.', 'peringatan')] : []), $caraKeluar !== null
                ? KeadaanKartu::catatan('Cara keluar: ' . $caraKeluar['text'])
                : KeadaanKartu::catatan('Cara keluar kosong — isi Tindak Lanjut di Perencanaan EMR dulu.', 'peringatan')],
        );
    }

    /** Rujukan RBKP kunjungan ini: '' (tidak dirujuk) · 'menunggu' (nomor belum terbit) · 'terbit'. */
    private function statusRujukan(array $dataKunjunganRj): string
    {
        if (EmrPcare::rujukanTerbit($dataKunjunganRj)) {
            return 'terbit';
        }

        return EmrPcare::statusPulang($dataKunjunganRj) === EmrPcare::STATUS_RUJUK_VERTIKAL ? 'menunggu' : '';
    }
}
