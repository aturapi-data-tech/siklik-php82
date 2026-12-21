<?php

namespace App\Http\Traits\Txn\Rj;

use App\Support\Terminologi\C11ClinicalImpressionPrognosis;
use App\Support\Pcare\EmrPcare;
use App\Support\Terminologi\AlergiPcare;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Perakit payload kunjungan PCare (endpoint `kunjungan` maupun
 * `Sisrute/postKunjungan`) untuk satu kunjungan Rawat Jalan.
 *
 * Dipindah dari ⚡daftar-rj-actions supaya DUA pemakai memakai bentuk yang sama:
 *   - Daftar Kunjungan RJ  → kunjungan biasa (PcareTrait::addKunjungan)
 *   - Panel Rujukan Kompetensi (EMR, tab Tindak Lanjut) → kunjungan + rujukLanjut
 *     + satuSehatRujukan lewat Sisrute/postKunjungan
 *
 * Dua jalur itu mengirim ISI KUNJUNGAN YANG SAMA (tanda vital, diagnosa, terapi,
 * alergi, prognosa). Menyalinnya ke panel berarti satu hari nanti keduanya
 * berbeda diam-diam; karena itu dipusatkan di sini.
 *
 * Pemanggil boleh menyuplai data yang sudah dipegangnya ($dataRJ/$dataPasien)
 * supaya tidak ada query ulang; bila tidak, trait ini membacanya sendiri —
 * sehingga panel tak perlu ikut memakai MasterPasienTrait.
 */
trait KunjunganPcarePayloadTrait
{
    /**
     * @param  string      $rjNo        nomor kunjungan RJ
     * @param  array|null  $dataRJ      isi node JSON kunjungan; null = baca sendiri
     * @param  array|null  $dataPasien  hasil MasterPasienTrait::findDataMasterPasien; null = baca sendiri
     * @param  string|null $kdStatusPulang  paksa status pulang (panel RBKP: '4'); null = dari Tindak Lanjut EMR
     * @return array|null  null bila prasyarat kurang (sudah diberi toast)
     */
    protected function buildKunjunganPayload(string $rjNo, ?array $dataRJ = null, ?array $dataPasien = null, ?string $kdStatusPulang = null): ?array
    {
        $dataRJ = $dataRJ ?? ($this->dataDaftarPoliRJ ?? []);
        if (empty($dataRJ) || (string) ($dataRJ['rjNo'] ?? '') !== (string) $rjNo) {
            $dataRJ = $this->findDataRJ($rjNo);
        }
        if (empty($dataRJ)) {
            return null;
        }

        $diagnosa = $dataRJ['diagnosis'] ?? [];
        $kdDiag1 = $diagnosa[0]['icdX'] ?? '';
        $kdDiag2 = $diagnosa[1]['icdX'] ?? null;
        $kdDiag3 = $diagnosa[2]['icdX'] ?? null;

        if (!$kdDiag1) {
            $this->dispatch('toast', type: 'warning', message: 'Diagnosa primer wajib diisi sebelum kirim Kunjungan.', title: 'Diagnosa Belum');
            return null;
        }

        // Status pulang dari Tindak Lanjut EMR. Dulu dibaca dari key yang tak pernah ada lalu
        // jatuh ke default '4' (Rujuk Vertikal) untuk semua pasien — jangan menebak lagi.
        $kdStatusPulang = $kdStatusPulang ?? EmrPcare::statusPulang($dataRJ);
        if ($kdStatusPulang === '') {
            $this->dispatch('toast', type: 'warning', message: 'Tindak Lanjut (status pulang) belum diisi di EMR → Perencanaan.', title: 'Status Pulang Belum');
            return null;
        }

        // Prognosa dari EMR → Tindak Lanjut (referensi Prognosa PCare). Dulu dibaca dari key yang tak pernah
        // ditulis lalu jatuh ke '01' Sanam (Sembuh) untuk semua pasien — jangan menebak lagi.
        $kdPrognosa = C11ClinicalImpressionPrognosis::kodePcare($dataRJ);
        if ($kdPrognosa === '') {
            $this->dispatch('toast', type: 'warning', message: 'Prognosa belum diisi di EMR → Perencanaan → Tindak Lanjut.', title: 'Prognosa Belum');
            return null;
        }

        $tandaVital = EmrPcare::tandaVital($dataRJ);
        $anamnesa = $dataRJ['anamnesa'] ?? [];
        $keluhan = EmrPcare::keluhan($dataRJ);

        $rjDate = Carbon::createFromFormat('d/m/Y H:i:s', $dataRJ['rjDate']);
        $noKartu = $this->noKartuBpjsKunjungan($dataRJ, $dataPasien);
        $noKunjungan = EmrPcare::noKunjungan($dataRJ);

        return [
            // null = kunjungan baru (BPJS yang menerbitkan nomornya); terisi = edit.
            'noKunjungan' => $noKunjungan !== '' ? $noKunjungan : null,
            'noKartu' => $noKartu,
            'tglDaftar' => $rjDate->format('d-m-Y'),
            'kdPoli' => $dataRJ['kdpolibpjs'] ?? '',
            'keluhan' => $keluhan,
            'kdSadar' => $tandaVital['kdSadar'],
            'sistole' => $tandaVital['sistole'],
            'diastole' => $tandaVital['diastole'],
            'beratBadan' => $tandaVital['beratBadan'],
            'tinggiBadan' => $tandaVital['tinggiBadan'],
            'respRate' => $tandaVital['respRate'],
            'heartRate' => $tandaVital['heartRate'],
            'lingkarPerut' => $tandaVital['lingkarPerut'],
            'kdStatusPulang' => $kdStatusPulang,
            // Rawat jalan pulang di hari yang sama — jangan now(): kirim besok = tanggal salah.
            'tglPulang' => $rjDate->format('d-m-Y'),
            'kdDokter' => $dataRJ['kddrbpjs'] ?? '',
            'kdDiag1' => $kdDiag1,
            'kdDiag2' => $kdDiag2,
            'kdDiag3' => $kdDiag3,
            'kdPoliRujukInternal' => null,
            'rujukLanjut' => null,
            'kdTacc' => -1,
            'alasanTacc' => '',
            'anamnesa' => $keluhan,
            // Terima key legacy siklik-lite `alergiMakanan` (App\Support\Terminologi\AlergiPcare)
            'alergiMakan' => isset($anamnesa['alergi']) && is_array($anamnesa['alergi']) ? AlergiPcare::kodeMakan($anamnesa['alergi']) : ($anamnesa['alergiMakan'] ?? '00'),
            'alergiUdara' => $anamnesa['alergi']['alergiUdara'] ?? ($anamnesa['alergiUdara'] ?? '00'),
            'alergiObat' => $anamnesa['alergi']['alergiObat'] ?? ($anamnesa['alergiObat'] ?? '00'),
            'kdPrognosa' => $kdPrognosa,
            'terapiObat' => EmrPcare::terapiObat($dataRJ),
            'terapiNonObat' => EmrPcare::terapiNonObat($dataRJ),
            'bmhp' => $dataRJ['perencanaan']['bmhp'] ?? '',
            'suhu' => $tandaVital['suhu'],
        ];
    }

    /**
     * Nomor kartu BPJS 13 digit, dipakai SEMUA payload PCare (pendaftaran, kunjungan, riwayat).
     *
     * Urutan: JSON master `identitas.idbpjs` (key yang ditulis MasterPasienTrait) → `nokartuBpjs`
     * (key lama — 0 dari 300 pasien berisi, 1 Des 2026) → kolom skmst_pasiens.nokartu_bpjs
     * (selalu terisi untuk pasien BPJS). Dulu hanya `nokartuBpjs` yang dibaca → noKartu kosong.
     */
    protected function noKartuBpjsKunjungan(array $dataRJ, ?array $dataPasien = null): string
    {
        $dataPasien = $dataPasien ?? ($this->dataPasien ?? []);
        $identitas = $dataPasien['pasien']['identitas'] ?? [];
        $noKartu = (string) (($identitas['idbpjs'] ?? '') ?: ($identitas['nokartuBpjs'] ?? ''));

        if (preg_replace('/\D/', '', $noKartu) === '') {
            $regNo = (string) ($dataRJ['regNo'] ?? ($dataPasien['pasien']['regNo'] ?? ''));
            if ($regNo !== '') {
                $noKartu = (string) (DB::table('skmst_pasiens')->where('reg_no', $regNo)->value('nokartu_bpjs') ?? '');
            }
        }

        return (string) preg_replace('/\D/', '', $noKartu);
    }
}
