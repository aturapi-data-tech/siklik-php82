<?php

namespace App\Http\Traits\BPJS;

use App\Support\Bpjs\BpjsHttp;
use App\Support\Pcare\PcareSimulasi;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Layanan PCare TAMBAHAN di luar pendaftaran/kunjungan: Tindakan, MCU, Kegiatan Kelompok
 * (Prolanis), dan referensi tindakan. Lihat checklist UAT "WS PCare 4.0" bagian 11–14.
 *
 * Dipakai BERSAMA PcareTrait (signature(), response_decrypt()) — komponen wajib memakai keduanya.
 * Semua method berawalan `pcare` dan mengembalikan bentuk yang sama dengan PcareSisruteTrait:
 *
 *     ['ok' => bool, 'code' => int, 'message' => string, 'response' => mixed]
 *
 * Path endpoint dikumpulkan di konstanta ENDPOINT supaya mudah dicocokkan dengan katalog BPJS
 * saat uji di server dev (pcare-rest-dev). Body POST/PUT dikirim `text/plain` seperti endpoint
 * PCare lain di repo ini.
 *
 * Mode simulasi: config bpjs.pcare.simulasi (PCARE_SIMULASI=true) → PcareSimulasi, tanpa jaringan.
 */
trait PcareLayananTrait
{
    private const ENDPOINT = [
        'refTindakan' => 'tindakan/kdTkp/{kdTkp}/{start}/{limit}',
        'tindakanKunjungan' => 'tindakan/kunjungan/{noKunjungan}',
        'tindakan' => 'tindakan',
        'hapusTindakan' => 'tindakan/{kdTindakanSK}/kunjungan/{noKunjungan}',
        'mcuKunjungan' => 'MCU/kunjungan/{noKunjungan}',
        'mcu' => 'MCU',
        'hapusMcu' => 'MCU/{kdMCU}/kunjungan/{noKunjungan}',
        'club' => 'kelompok/club/{kdProgram}',
        'kegiatanBulan' => 'kelompok/kegiatan/{tanggal}',
        'pesertaKegiatan' => 'kelompok/peserta/{eduId}',
        'kegiatan' => 'kelompok/kegiatan',
        'pesertaTambah' => 'kelompok/peserta',
        'hapusKegiatan' => 'kelompok/kegiatan/{eduId}',
        'hapusPeserta' => 'kelompok/peserta/{eduId}/{noKartu}',
    ];

    /* ═══════════════════ TINDAKAN ═══════════════════ */

    /** Referensi tindakan per jenis pelayanan (kdTkp 10 = RJTP, 20 = RITP, 50 = Promotif). */
    public function pcareRefTindakan(string $kdTkp = '10', int $start = 0, int $limit = 100): array
    {
        return $this->pcarePanggil('get', 'refTindakan', ['kdTkp' => $kdTkp, 'start' => $start, 'limit' => $limit]);
    }

    public function pcareTindakanKunjungan(string $noKunjungan): array
    {
        return $this->pcarePanggil('get', 'tindakanKunjungan', ['noKunjungan' => $noKunjungan]);
    }

    /**
     * Tambah (kdTindakanSK 0) atau edit (kdTindakanSK terisi) satu tindakan kunjungan.
     * `hasil` hanya bermakna untuk tindakan bernilai (referensi withValue = true).
     */
    public function pcareSimpanTindakan(string $noKunjungan, string $kdTindakan, int $biaya = 0, string $keterangan = '', int $hasil = 0, int $kdTindakanSK = 0): array
    {
        $badan = [
            'kdTindakanSK' => $kdTindakanSK,
            'noKunjungan' => $noKunjungan,
            'kdTindakan' => $kdTindakan,
            'biaya' => $biaya,
            'keterangan' => $keterangan !== '' ? $keterangan : null,
            'hasil' => $hasil,
        ];

        return $this->pcarePanggil($kdTindakanSK > 0 ? 'put' : 'post', 'tindakan', [], $badan);
    }

    public function pcareHapusTindakan(string $kdTindakanSK, string $noKunjungan): array
    {
        return $this->pcarePanggil('delete', 'hapusTindakan', ['kdTindakanSK' => $kdTindakanSK, 'noKunjungan' => $noKunjungan]);
    }

    /* ═══════════════════ MCU ═══════════════════ */

    public function pcareMcuKunjungan(string $noKunjungan): array
    {
        return $this->pcarePanggil('get', 'mcuKunjungan', ['noKunjungan' => $noKunjungan]);
    }

    /** @param array $badan bentuk lengkap dari App\Support\Pcare\McuPcare::badan() */
    public function pcareSimpanMcu(array $badan): array
    {
        return $this->pcarePanggil((int) ($badan['kdMCU'] ?? 0) > 0 ? 'put' : 'post', 'mcu', [], $badan);
    }

    public function pcareHapusMcu(string $kdMcu, string $noKunjungan): array
    {
        return $this->pcarePanggil('delete', 'hapusMcu', ['kdMCU' => $kdMcu, 'noKunjungan' => $noKunjungan]);
    }

    /* ═══════════════════ KELOMPOK / PROLANIS ═══════════════════ */

    /** Club Prolanis milik faskes per program (01 = Diabetes Melitus, 02 = Hipertensi). */
    public function pcareClubProlanis(string $kdProgram): array
    {
        return $this->pcarePanggil('get', 'club', ['kdProgram' => $kdProgram]);
    }

    /** Kegiatan kelompok pada BULAN dari tanggal (dd-mm-yyyy) yang diberikan. */
    public function pcareKegiatanBulan(string $tanggal): array
    {
        return $this->pcarePanggil('get', 'kegiatanBulan', ['tanggal' => $tanggal]);
    }

    public function pcarePesertaKegiatan(string $eduId): array
    {
        return $this->pcarePanggil('get', 'pesertaKegiatan', ['eduId' => $eduId]);
    }

    /** @param array $badan clubId, tglPelayanan (dd-mm-yyyy), kdKegiatan, kdKelompok, materi, pembicara, lokasi, keterangan, biaya */
    public function pcareTambahKegiatan(array $badan): array
    {
        return $this->pcarePanggil('post', 'kegiatan', [], ['eduId' => null] + $badan);
    }

    public function pcareTambahPesertaKegiatan(string $eduId, string $noKartu): array
    {
        return $this->pcarePanggil('post', 'pesertaTambah', [], ['eduId' => $eduId, 'noKartu' => $noKartu]);
    }

    public function pcareHapusKegiatan(string $eduId): array
    {
        return $this->pcarePanggil('delete', 'hapusKegiatan', ['eduId' => $eduId]);
    }

    public function pcareHapusPesertaKegiatan(string $eduId, string $noKartu): array
    {
        return $this->pcarePanggil('delete', 'hapusPeserta', ['eduId' => $eduId, 'noKartu' => $noKartu]);
    }

    /* ═══════════════════ INTI ═══════════════════ */

    /**
     * Satu pintu panggilan layanan tambahan. Parameter path di-urlencode; kegagalan jaringan
     * dikembalikan sebagai ok=false (bukan exception) supaya layar cukup menampilkan pesan.
     */
    private function pcarePanggil(string $metode, string $kunci, array $param = [], ?array $badan = null): array
    {
        $path = self::ENDPOINT[$kunci];
        foreach ($param as $nama => $nilai) {
            $path = str_replace('{' . $nama . '}', rawurlencode((string) $nilai), $path);
        }

        if (config('bpjs.pcare.simulasi')) {
            $hasil = PcareSimulasi::jawab($metode, $kunci, $param, $badan);
            $this->pcareCatatSimulasi($metode, $path, $badan, $hasil);

            return $hasil;
        }

        $url = rtrim((string) config('bpjs.pcare.url'), '/') . '/' . $path;

        try {
            $signature = $this->signature();
            $signature['Content-Type'] = $metode === 'get' ? 'application/json; charset=utf-8' : 'text/plain';

            $permintaan = BpjsHttp::mulai()->withHeaders($signature);
            $response = match ($metode) {
                'get' => $permintaan->get($url),
                'delete' => $permintaan->delete($url),
                'put' => $permintaan->put($url, $badan ?? []),
                default => $permintaan->post($url, $badan ?? []),
            };

            $isi = $this->response_decrypt($response, $signature, $url, $response->transferStats?->getTransferTime())->getOriginalContent();
        } catch (\Throwable $e) {
            return ['ok' => false, 'code' => 408, 'message' => 'Gagal terhubung ke PCare: ' . $e->getMessage(), 'response' => null];
        }

        $code = (int) ($isi['metadata']['code'] ?? 0);

        return [
            'ok' => $code === 200 || $code === 201,
            'code' => $code,
            'message' => (string) ($isi['metadata']['message'] ?? ''),
            'response' => $isi['response'] ?? null,
        ];
    }

    private function pcareCatatSimulasi(string $metode, string $path, ?array $badan, array $hasil): void
    {
        try {
            DB::table('web_log_status')->insert([
                'code' => $hasil['code'],
                'date_ref' => Carbon::now(config('app.timezone')),
                // WEB_LOG_STATUS siklik tak punya kolom http_payload — payload ikut di response.
                'response' => json_encode(['metadata' => ['code' => $hasil['code'], 'message' => $hasil['message']], 'response' => $hasil['response'], 'payload' => $badan]),
                'http_req' => '[SIMULASI] ' . strtoupper($metode) . ' ' . $path,
                'requestTransferTime' => 0,
            ]);
        } catch (\Throwable) {
            // Log gagal tak boleh menggagalkan simulasi.
        }
    }

    /** Daftar `list` dari respons PCare (bentuk {count, list} atau array polos). */
    public function pcareDaftar(mixed $response): array
    {
        if (!is_array($response)) {
            return [];
        }
        $daftar = $response['list'] ?? $response;

        return is_array($daftar) && array_is_list($daftar) ? $daftar : [];
    }
}
