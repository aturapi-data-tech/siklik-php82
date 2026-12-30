<?php

namespace App\Http\Traits\Txn\Rj;

use App\Support\Pcare\EmrPcare;
use App\Support\TaskIdAntrean;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Kirim / edit / hapus PCare untuk satu kunjungan Rawat Jalan (pendaftaran & kunjungan).
 *
 * Dipindah dari ⚡daftar-rj-actions (1 Des 2026) supaya layar Bridging PCare memakai logika
 * yang SAMA. Wrapper ber-#[On('rj.pcare.*')] SENGAJA tetap di komponen masing-masing: kalau
 * atribut event ikut di trait, dua komponen yang terpasang di satu halaman sama-sama menangkap
 * event dan mengirim dua kali.
 *
 * Komponen pemakai wajib punya: $rjNo, $dataDaftarPoliRJ, $dataPasien, dan memakai
 * EmrRJTrait (findDataRJ, lockRJRow, updateJsonRJ), KunjunganPcarePayloadTrait, PcareTrait.
 * Isi EMR dibaca lewat App\Support\Pcare\EmrPcare — jangan langsung dari CLOB.
 */
trait PcareKirimRJTrait
{
    /** Kunjungan yang sudah Batal Layanan tidak boleh dikirim lagi. Dibaca ulang dari DB: layar bisa sudah basi. */
    private function ditolakBatalLayanan(string|int $rjNo): bool
    {
        $alasanTolak = TaskIdAntrean::tolakKirimBpjs($this->findDataRJ($rjNo) ?: []);
        if ($alasanTolak === '') {
            return false;
        }
        $this->dispatch('toast', type: 'warning', message: $alasanTolak, title: 'BPJS');

        return true;
    }

    protected function pushPendaftaranBPJS(bool $manual = false): void
    {
        if (($this->dataDaftarPoliRJ['klaimId'] ?? '') !== 'JM') {
            return; // Bukan BPJS, skip
        }

        $rjNo = $this->dataDaftarPoliRJ['rjNo'] ?? null;
        if (!$rjNo || $this->ditolakBatalLayanan($rjNo)) {
            return;
        }

        // Skip kalau sudah pernah berhasil
        $sentCode = $this->dataDaftarPoliRJ['taskIdPelayanan']['pcarePendaftaran']['code'] ?? '';
        if ($sentCode == 200 || $sentCode == 201) {
            \Log::info('PCare addPedaftaran skipped — already sent', ['rjNo' => $rjNo, 'code' => $sentCode]);
            return;
        }

        // Pendaftaran dikirim DI AWAL (pola siklik-lite): pasien dapat no. urut PCare sebelum diperiksa.
        // Tanda vital boleh masih 0 — nilai sebenarnya dikirim ulang lewat Kunjungan PCare saat
        // pelayanan selesai (PCare tak punya edit pendaftaran). Yang terisi tetap ikut.
        $tandaVital = EmrPcare::tandaVital($this->dataDaftarPoliRJ);

        $rjDate = Carbon::createFromFormat('d/m/Y H:i:s', $this->dataDaftarPoliRJ['rjDate']);
        $noKartu = $this->noKartuBpjsKunjungan($this->dataDaftarPoliRJ, $this->dataPasien);
        $keluhan = EmrPcare::keluhan($this->dataDaftarPoliRJ);

        $payload = [
            'kdProviderPeserta' => config('bpjs.pcare.provider'),
            'tglDaftar' => $rjDate->format('d-m-Y'),
            'noKartu' => $noKartu,
            'kdPoli' => $this->dataDaftarPoliRJ['kdpolibpjs'] ?? '',
            'keluhan' => $keluhan,
            'kunjSakit' => (int) ($this->dataDaftarPoliRJ['kunjSakit'] ?? 1), // 1=sakit, 0=sehat
            'sistole' => $tandaVital['sistole'],
            'diastole' => $tandaVital['diastole'],
            'beratBadan' => $tandaVital['beratBadan'],
            'tinggiBadan' => $tandaVital['tinggiBadan'],
            'respRate' => $tandaVital['respRate'],
            'lingkarPerut' => $tandaVital['lingkarPerut'],
            'heartRate' => $tandaVital['heartRate'],
            'rujukBalik' => 'N',
            'kdTkp' => (string) ($this->dataDaftarPoliRJ['kdTkp'] ?? '10'), // 10=RJTP, 50=Promotif
        ];

        try {
            \Log::info('PCare addPedaftaran request', ['rjNo' => $rjNo, 'payload' => $payload]);
            $response = $this->addPedaftaran($payload)->getOriginalContent();
            $code = $response['metadata']['code'] ?? 0;
            $msg = $response['metadata']['message'] ?? '';

            // Simpan status ke JSON
            $rjData = $this->findDataRJ($rjNo) ?: [];
            $rjData['taskIdPelayanan'] ??= [];
            $rjData['taskIdPelayanan']['pcarePendaftaran'] = [
                'code' => $code,
                'message' => $msg,
                'sentAt' => now()->format('Y-m-d H:i:s'),
                'response' => $response['response'] ?? null,
                // No. urut terbitan BPJS — wajib untuk hapus pendaftaran.
                'noUrut' => EmrPcare::nomorDariRespons($response['response'] ?? null, 'noUrut'),
            ];
            DB::transaction(function () use ($rjNo, $rjData) {
                $this->lockRJRow($rjNo);
                $this->updateJsonRJ($rjNo, $rjData);
            });

            $isOk = $code == 200 || $code == 201;
            $this->dispatch('toast', type: $isOk ? 'success' : 'warning', message: 'PCare Pendaftaran: ' . $msg, title: $isOk ? 'BPJS Berhasil' : 'BPJS Gagal', duration: 6000);
        } catch (\Exception $e) {
            \Log::error('PCare addPedaftaran exception', ['rjNo' => $rjNo, 'error' => $e->getMessage()]);
            $this->dispatch('toast', type: 'error', message: 'Error PCare: ' . $e->getMessage(), title: 'BPJS Error');
        }
    }

    protected function pushKunjunganBPJS(): void
    {
        if (($this->dataDaftarPoliRJ['klaimId'] ?? '') !== 'JM') {
            return;
        }

        $rjNo = $this->dataDaftarPoliRJ['rjNo'] ?? null;
        if (!$rjNo || $this->ditolakBatalLayanan($rjNo)) {
            return;
        }

        // Wajib: pendaftaran sudah sukses dulu
        $pendaftaranCode = $this->dataDaftarPoliRJ['taskIdPelayanan']['pcarePendaftaran']['code'] ?? '';
        if ($pendaftaranCode != 200 && $pendaftaranCode != 201) {
            $this->dispatch('toast', type: 'warning', message: 'Kirim Pendaftaran BPJS dulu sebelum kirim Kunjungan.', title: 'BPJS Pendaftaran Belum');
            return;
        }

        // Skip kalau sudah berhasil
        $kunjunganCode = $this->dataDaftarPoliRJ['taskIdPelayanan']['pcareKunjungan']['code'] ?? '';
        if ($kunjunganCode == 200 || $kunjunganCode == 201) {
            \Log::info('PCare addKunjungan skipped — already sent', ['rjNo' => $rjNo]);
            return;
        }

        // Pasien yang DIRUJUK (Tindak Lanjut '4' = Rujuk Vertikal, atau rujukan RBKP sudah
        // terbit) kunjungannya TIDAK boleh lewat endpoint `kunjungan` biasa: rujukan FKTP
        // terbit dari satu panggilan Sisrute/postKunjungan yang membawa rujukLanjut +
        // satuSehatRujukan sekaligus. Mengirim dua-duanya menghasilkan kunjungan ganda di
        // PCare, dan yang pertama terkirim mengunci yang kedua.
        if (EmrPcare::dirujukVertikal($this->dataDaftarPoliRJ)) {
            $this->dispatch('toast', type: 'info', message: 'Kunjungan pasien dirujuk dikirim lewat panel Rujukan Kompetensi di EMR (tab Tindak Lanjut).', title: 'Lewat Panel Rujukan', duration: 7000);
            return;
        }

        // Rujuk Horizontal / APS butuh tujuan rujukan (rujukLanjut) yang belum didukung — jangan kirim
        // kunjungan tanpa tujuan. Sementara rujukan lewat Rujukan Kompetensi (status 4).
        if (EmrPcare::rujukBelumDidukung($this->dataDaftarPoliRJ)) {
            $this->dispatch('toast', type: 'error', message: 'Status pulang Rujuk Horizontal / APS belum didukung. Ubah Status Pulang di EMR ke "4 — Rujuk Vertikal" dan kirim lewat panel Rujukan Kompetensi.', title: 'Rujukan Belum Didukung', duration: 8000);
            return;
        }

        // Tanda vital sebenarnya dikirim DI SINI (pendaftaran boleh 0) — jadi wajib lengkap.
        $kurangTtv = EmrPcare::tandaVitalKurang($this->dataDaftarPoliRJ);
        if ($kurangTtv !== []) {
            $this->dispatch('toast', type: 'warning', message: 'Tanda vital belum lengkap: ' . implode(', ', $kurangTtv) . ' (EMR → Pemeriksaan).', title: 'Kunjungan PCare');
            return;
        }

        $payload = $this->buildKunjunganPayload($rjNo);
        if ($payload === null) {
            return;
        }

        try {
            \Log::info('PCare addKunjungan request', ['rjNo' => $rjNo, 'payload' => $payload]);
            $response = $this->addKunjungan($payload)->getOriginalContent();
            $code = $response['metadata']['code'] ?? 0;
            $msg = $response['metadata']['message'] ?? '';

            $rjData = $this->findDataRJ($rjNo) ?: [];
            $rjData['taskIdPelayanan'] ??= [];
            $rjData['taskIdPelayanan']['pcareKunjungan'] = [
                'code' => $code,
                'message' => $msg,
                'sentAt' => now()->format('Y-m-d H:i:s'),
                'response' => $response['response'] ?? null,
                // No. kunjungan terbitan BPJS — dipakai edit/hapus kunjungan, tindakan, MCU.
                'noKunjungan' => EmrPcare::nomorDariRespons($response['response'] ?? null, 'noKunjungan'),
                'jalur' => 'kunjungan',
            ];
            DB::transaction(function () use ($rjNo, $rjData) {
                $this->lockRJRow($rjNo);
                $this->updateJsonRJ($rjNo, $rjData);
            });

            $isOk = $code == 200 || $code == 201;
            $this->dispatch('toast', type: $isOk ? 'success' : 'warning', message: 'PCare Kunjungan: ' . $msg, title: $isOk ? 'BPJS Berhasil' : 'BPJS Gagal', duration: 6000);
        } catch (\Exception $e) {
            \Log::error('PCare addKunjungan exception', ['rjNo' => $rjNo, 'error' => $e->getMessage()]);
            $this->dispatch('toast', type: 'error', message: 'Error PCare: ' . $e->getMessage(), title: 'BPJS Error');
        }
    }

    protected function editKunjunganBPJS(): void
    {
        if (($this->dataDaftarPoliRJ['klaimId'] ?? '') !== 'JM') {
            return;
        }

        $rjNo = $this->dataDaftarPoliRJ['rjNo'] ?? null;
        if (!$rjNo || $this->ditolakBatalLayanan($rjNo)) {
            return;
        }

        // Pasien dirujuk: kunjungan hidup di Sisrute/postKunjungan, jangan diedit lewat endpoint biasa.
        if (EmrPcare::dirujukVertikal($this->dataDaftarPoliRJ)) {
            $this->dispatch('toast', type: 'info', message: 'Kunjungan pasien dirujuk dikelola lewat panel Rujukan Kompetensi di EMR (tab Tindak Lanjut).', title: 'Lewat Panel Rujukan', duration: 7000);
            return;
        }

        $kunjunganCode = $this->dataDaftarPoliRJ['taskIdPelayanan']['pcareKunjungan']['code'] ?? '';
        if ($kunjunganCode != 200 && $kunjunganCode != 201) {
            $this->dispatch('toast', type: 'warning', message: 'Kunjungan belum pernah dikirim sukses. Pakai "Kirim Kunjungan BPJS" dulu.', title: 'BPJS Edit');
            return;
        }

        if (EmrPcare::noKunjungan($this->dataDaftarPoliRJ) === '') {
            $this->dispatch('toast', type: 'warning', message: 'No. kunjungan PCare tidak tersimpan (kiriman lama). Hapus & kirim ulang dari PCare web, atau isi lewat layar Bridging PCare.', title: 'BPJS Edit');
            return;
        }

        $payload = $this->buildKunjunganPayload($rjNo);
        if ($payload === null) {
            return;
        } // toast sudah di-dispatch

        try {
            \Log::info('PCare editKunjungan request', ['rjNo' => $rjNo, 'payload' => $payload]);
            $response = $this->editKunjungan($payload)->getOriginalContent();
            $code = $response['metadata']['code'] ?? 0;
            $msg = $response['metadata']['message'] ?? '';

            $rjData = $this->findDataRJ($rjNo) ?: [];
            $rjData['taskIdPelayanan'] ??= [];
            $rjData['taskIdPelayanan']['pcareKunjungan'] = [
                'code' => $code,
                'message' => $msg,
                'sentAt' => now()->format('Y-m-d H:i:s'),
                'response' => $response['response'] ?? null,
                'noKunjungan' => $payload['noKunjungan'],
                'jalur' => 'kunjungan',
                'editedAt' => now()->format('Y-m-d H:i:s'),
            ];
            DB::transaction(function () use ($rjNo, $rjData) {
                $this->lockRJRow($rjNo);
                $this->updateJsonRJ($rjNo, $rjData);
            });

            $isOk = $code == 200 || $code == 201;
            $this->dispatch('toast', type: $isOk ? 'success' : 'warning', message: 'PCare Edit Kunjungan: ' . $msg, title: $isOk ? 'BPJS Berhasil' : 'BPJS Gagal', duration: 6000);
        } catch (\Exception $e) {
            \Log::error('PCare editKunjungan exception', ['rjNo' => $rjNo, 'error' => $e->getMessage()]);
            $this->dispatch('toast', type: 'error', message: 'Error PCare: ' . $e->getMessage(), title: 'BPJS Error');
        }
    }

    protected function deleteKunjunganBPJS(): void
    {
        $rjNo = $this->dataDaftarPoliRJ['rjNo'] ?? $this->rjNo;

        $kunjunganCode = $this->dataDaftarPoliRJ['taskIdPelayanan']['pcareKunjungan']['code'] ?? '';
        if ($kunjunganCode != 200 && $kunjunganCode != 201) {
            $this->dispatch('toast', type: 'warning', message: 'Kunjungan belum pernah dikirim sukses, tidak bisa dihapus.', title: 'BPJS Hapus');
            return;
        }

        // Pasien dirujuk: hapus kunjungan = batalkan rujukan (Sisrute/deleteKunjungan) di panel EMR.
        if (($this->dataDaftarPoliRJ['taskIdPelayanan']['pcareKunjungan']['jalur'] ?? '') === 'sisrute' || EmrPcare::rujukanTerbit($this->dataDaftarPoliRJ)) {
            $this->dispatch('toast', type: 'info', message: 'Kunjungan ini terbit bersama rujukan RBKP — batalkan lewat panel Rujukan Kompetensi (EMR, tab Tindak Lanjut).', title: 'Lewat Panel Rujukan', duration: 7000);
            return;
        }

        // Nomor ASLI terbitan BPJS — dulu dikarang 'RJ-' . rjNo sehingga hapus selalu gagal.
        $noKunjungan = EmrPcare::noKunjungan($this->dataDaftarPoliRJ);
        if ($noKunjungan === '') {
            $this->dispatch('toast', type: 'warning', message: 'No. kunjungan PCare tidak tersimpan untuk kunjungan ini — hapus dari PCare web.', title: 'BPJS Hapus');
            return;
        }

        try {
            \Log::info('PCare deleteKunjungan request', ['rjNo' => $rjNo, 'noKunjungan' => $noKunjungan]);
            $response = $this->deleteKunjungan($noKunjungan)->getOriginalContent();
            $code = $response['metadata']['code'] ?? 0;
            $msg = $response['metadata']['message'] ?? '';

            $rjData = $this->findDataRJ($rjNo) ?: [];
            $rjData['taskIdPelayanan'] ??= [];
            $rjData['taskIdPelayanan']['pcareKunjunganDelete'] = [
                'code' => $code,
                'message' => $msg,
                'sentAt' => now()->format('Y-m-d H:i:s'),
                'response' => $response['response'] ?? null,
            ];
            // Reset pcareKunjungan code supaya bisa Kirim ulang
            if ($code == 200 || $code == 201) {
                $rjData['taskIdPelayanan']['pcareKunjungan']['code'] = 0;
                $rjData['taskIdPelayanan']['pcareKunjungan']['message'] = 'Deleted on ' . now()->format('Y-m-d H:i:s');
                // Nomor lama tak berlaku lagi; kirim ulang = kunjungan baru dengan nomor baru.
                $rjData['taskIdPelayanan']['pcareKunjungan']['noKunjungan'] = '';
                $rjData['taskIdPelayanan']['pcareKunjungan']['response'] = null;
            }
            DB::transaction(function () use ($rjNo, $rjData) {
                $this->lockRJRow($rjNo);
                $this->updateJsonRJ($rjNo, $rjData);
            });

            $isOk = $code == 200 || $code == 201;
            $this->dispatch('toast', type: $isOk ? 'success' : 'warning', message: 'PCare Hapus Kunjungan: ' . $msg, title: $isOk ? 'BPJS Berhasil' : 'BPJS Gagal', duration: 6000);
        } catch (\Exception $e) {
            \Log::error('PCare deleteKunjungan exception', ['rjNo' => $rjNo, 'error' => $e->getMessage()]);
            $this->dispatch('toast', type: 'error', message: 'Error PCare: ' . $e->getMessage(), title: 'BPJS Error');
        }
    }
}
