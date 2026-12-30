<?php

namespace App\Http\Traits\Txn\Rj;

use App\Support\HariIndonesia;
use App\Support\TaskIdAntrean;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Antrean FKTP BPJS (WS Antrean FKTP / Mobile JKN) untuk satu kunjungan RJ — tambah antrean dan
 * status panggil Hadir / Tidak Hadir. Dipindah dari ⚡daftar-rj-actions (2 Des 2026): pendaftaran
 * di siklik HANYA menyimpan; pengiriman ke BPJS lewat panel Kirim BPJS (⚡bpjs-rj-actions), tombol
 * per langkah seperti panel SATUSEHAT. Otomatisasi nanti cukup listener yang memanggil method ini.
 *
 * Hasil disimpan di JSON kunjungan: taskIdPelayanan.antreanFktp = [
 *     'tambah'  => {ok, code, message, sentAt, nomorAntrean},
 *     'panggil' => {status 1=Hadir|2=Tidak Hadir, ok, code, message, sentAt},
 * ]
 * Pembatalan antrean ada di App\Services\Bpjs\BatalLayananBpjsRj (Batal Layanan).
 * TaskId 3–7 & 99 TIDAK dikirim (milik Antrean RS) — tetap dicatat lokal untuk evaluasi waktu per pos.
 *
 * Pemakai wajib memakai EmrRJTrait (findDataRJ, lockRJRow, updateJsonRJ) dan AntrianTrait.
 */
trait AntreanFktpRJTrait
{
    /** Kunjungan dari Mobile JKN: antreannya sudah dibuat BPJS (Mobile JKN = tambah antrean). */
    protected function antreanDariMobileJkn(string $rjNo): bool
    {
        // sl_codefrom TIDAK bisa dipakai (pendaftaran loket juga menulis '02'): cocokkan nobooking
        // kunjungan dengan booking Mobile JKN yang masuk lewat WS antrean.
        $nobooking = DB::table('sktxn_rjhdrs')->where('rj_no', $rjNo)->value('nobooking');

        return filled($nobooking) && DB::table('referensi_mobilejkn_bpjs')->where('nobooking', $nobooking)->exists();
    }

    /**
     * Data antrean kunjungan + kekurangannya. Murni baca — dipakai pratinjau panel & pengirim.
     *
     * @return array{payload: array, kurang: list<string>, tanggalperiksa: string, rjDate: ?Carbon}
     */
    protected function siapkanAntreanFktp(array $data): array
    {
        $kurang = [];
        $pasien = DB::table('skmst_pasiens')->select('reg_no', 'nokartu_bpjs', 'nik_bpjs', 'phone')->where('reg_no', $data['regNo'] ?? '')->first();
        $poli = DB::table('skmst_polis')->select('poli_id', 'poli_desc', 'kd_poli_bpjs')->where('poli_id', $data['poliId'] ?? '')->first();
        $dokter = DB::table('skmst_doctors')->select('dr_id', 'dr_name', 'kd_dr_bpjs')->where('dr_id', $data['drId'] ?? '')->first();

        if (empty($pasien?->nokartu_bpjs)) {
            $kurang[] = 'No. kartu BPJS pasien';
        }
        if (empty($poli?->kd_poli_bpjs)) {
            $kurang[] = 'Kode Poli BPJS';
        }
        if (empty($dokter?->kd_dr_bpjs)) {
            $kurang[] = 'Kode Dokter BPJS';
        }

        $rjDate = null;
        try {
            $rjDate = Carbon::createFromFormat('d/m/Y H:i:s', (string) ($data['rjDate'] ?? ''));
        } catch (\Throwable) {
            $kurang[] = 'Tanggal kunjungan';
        }
        $tanggalperiksa = $rjDate?->format('Y-m-d') ?? '';

        $hari = $rjDate ? HariIndonesia::dari($rjDate) : null;
        $jampraktek = (string) (DB::table('skview_scpolis')->where('poli_id', $poli?->poli_id)->where('dr_id', $dokter?->dr_id)
            ->where('day_desc', $hari)->where('shift', $data['shift'] ?? '')->where('sc_poli_status_', '1')->value('sc_poli_ket') ?? '');

        $noAntrian = (int) ($data['noAntrian'] ?? 0);

        return [
            'payload' => [
                'nomorkartu' => (string) ($pasien?->nokartu_bpjs ?? ''),
                'nik' => (string) ($pasien?->nik_bpjs ?? ''),
                'nohp' => (string) ($pasien?->phone ?? ''),
                'kodepoli' => (string) ($poli?->kd_poli_bpjs ?? ''),
                'namapoli' => (string) ($poli?->poli_desc ?? ''),
                'norm' => (string) ($pasien?->reg_no ?? ''),
                'tanggalperiksa' => $tanggalperiksa,
                'kodedokter' => (string) ($dokter?->kd_dr_bpjs ?? ''),
                'namadokter' => (string) ($dokter?->dr_name ?? ''),
                'jampraktek' => $jampraktek,
                'nomorantrean' => ($poli?->kd_poli_bpjs ?? '') . '-' . $noAntrian,
                'angkaantrean' => $noAntrian,
                'keterangan' => 'Pendaftaran loket',
            ],
            'kurang' => $kurang,
            'tanggalperiksa' => $tanggalperiksa,
            'rjDate' => $rjDate,
        ];
    }

    /** Tambah antrean ke BPJS (kunjungan loket). Kunjungan Mobile JKN tak perlu — antreannya sudah ada. */
    protected function kirimTambahAntreanFktp(string $rjNo): void
    {
        $data = $this->findDataRJ($rjNo) ?: [];
        $alasanTolak = TaskIdAntrean::tolakKirimBpjs($data);
        if ($alasanTolak !== '') {
            $this->dispatch('toast', type: 'warning', message: $alasanTolak, title: 'Antrean BPJS');
            return;
        }
        if (($data['klaimId'] ?? '') !== 'JM') {
            $this->dispatch('toast', type: 'info', message: 'Bukan pasien BPJS — antrean BPJS tidak dikirim.');
            return;
        }
        if ($this->antreanDariMobileJkn($rjNo)) {
            $this->dispatch('toast', type: 'info', message: 'Pasien dari Mobile JKN — antreannya sudah dibuat BPJS, cukup kirim status Hadir.');
            return;
        }
        if (!empty($data['taskIdPelayanan']['antreanFktp']['tambah']['ok'])) {
            $this->dispatch('toast', type: 'info', message: 'Antrean sudah pernah terkirim.');
            return;
        }

        $siap = $this->siapkanAntreanFktp($data);
        if ($siap['kurang'] !== []) {
            $this->dispatch('toast', type: 'warning', title: 'Antrean BPJS', message: 'Belum bisa dikirim, kurang: ' . implode(', ', $siap['kurang']) . '.');
            return;
        }

        $hasil = self::tambah_antrean($siap['payload']);
        $this->simpanHasilAntreanFktp($rjNo, 'tambah', [
            'ok' => (bool) $hasil['ok'], 'code' => $hasil['code'] ?? 0, 'message' => (string) ($hasil['msg'] ?? ''),
            'nomorAntrean' => $siap['payload']['nomorantrean'],
        ]);
        $this->dispatch('toast', type: $hasil['ok'] ? 'success' : 'warning', title: 'Antrean BPJS',
            message: $hasil['ok'] ? 'Antrean ' . $siap['payload']['nomorantrean'] . ' terkirim.' : "Ditolak: {$hasil['code']} / {$hasil['msg']}");
    }

    /** Status panggil: 1 = Hadir, 2 = Tidak Hadir. Waktu = jam kunjungan (Hadir) / sekarang (Tidak Hadir). */
    protected function kirimPanggilAntreanFktp(string $rjNo, int $status): void
    {
        if (!in_array($status, [1, 2], true)) {
            return;
        }
        $data = $this->findDataRJ($rjNo) ?: [];
        $alasanTolak = TaskIdAntrean::tolakKirimBpjs($data);
        if ($alasanTolak !== '') {
            $this->dispatch('toast', type: 'warning', message: $alasanTolak, title: 'Antrean BPJS');
            return;
        }
        if (($data['klaimId'] ?? '') !== 'JM') {
            $this->dispatch('toast', type: 'info', message: 'Bukan pasien BPJS — status antrean tidak dikirim.');
            return;
        }
        $dariMobileJkn = $this->antreanDariMobileJkn($rjNo);
        if (!$dariMobileJkn && empty($data['taskIdPelayanan']['antreanFktp']['tambah']['ok'])) {
            $this->dispatch('toast', type: 'warning', title: 'Antrean BPJS', message: 'Kirim Tambah Antrean dulu.');
            return;
        }

        $siap = $this->siapkanAntreanFktp($data);
        if ($siap['payload']['nomorkartu'] === '' || $siap['payload']['kodepoli'] === '') {
            $this->dispatch('toast', type: 'warning', title: 'Antrean BPJS', message: 'Belum bisa dikirim, kurang: ' . implode(', ', $siap['kurang']) . '.');
            return;
        }

        $waktu = $status === 1 && $siap['rjDate'] ? $siap['rjDate'] : Carbon::now(config('app.timezone'));
        $hasil = self::panggil_antrean($siap['tanggalperiksa'], $siap['payload']['kodepoli'], $siap['payload']['nomorkartu'], $status, $waktu->timestamp * 1000);
        $this->simpanHasilAntreanFktp($rjNo, 'panggil', [
            'status' => $status, 'ok' => (bool) $hasil['ok'], 'code' => $hasil['code'] ?? 0, 'message' => (string) ($hasil['msg'] ?? ''),
        ]);
        $label = $status === 1 ? 'Hadir' : 'Tidak Hadir';
        $this->dispatch('toast', type: $hasil['ok'] ? 'success' : 'warning', title: 'Antrean BPJS',
            message: $hasil['ok'] ? "Status {$label} terkirim." : "Status {$label} ditolak: {$hasil['code']} / {$hasil['msg']}");
    }

    private function simpanHasilAntreanFktp(string $rjNo, string $jenis, array $hasil): void
    {
        DB::transaction(function () use ($rjNo, $jenis, $hasil) {
            $this->lockRJRow($rjNo);
            $data = $this->findDataRJ($rjNo) ?: [];
            if ($data === []) {
                return;
            }
            $data['taskIdPelayanan'] ??= [];
            $data['taskIdPelayanan']['antreanFktp'] ??= [];
            $data['taskIdPelayanan']['antreanFktp'][$jenis] = $hasil + ['sentAt' => now()->format('Y-m-d H:i:s')];
            $this->updateJsonRJ($rjNo, $data);
        });
    }
}
