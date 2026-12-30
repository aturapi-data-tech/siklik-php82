<?php

namespace App\Services\Bpjs;

use App\Http\Traits\BPJS\AntrianTrait;
use App\Http\Traits\BPJS\PcareTrait;
use App\Http\Traits\Master\MasterPasien\MasterPasienTrait;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Http\Traits\Txn\Rj\KunjunganPcarePayloadTrait;
use App\Services\SatuSehat\HasilKirim;
use App\Services\SatuSehat\StatusKirimSatuSehat;
use App\Support\LogText;
use App\Support\Pcare\EmrPcare;
use App\Support\Rujukan\RujukanKompetensiStatus;
use App\Support\TaskIdAntrean;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Batal Layanan sisi BPJS untuk satu kunjungan RJ klinik (FKTP): PCare + Antrean FKTP.
 *
 * Urutan = kebalikan urutan kirim:
 *   1. kunjungan   — hapus kunjungan PCare (nomor asli terbitan BPJS)
 *   2. pendaftaran — hapus pendaftaran PCare, hanya sesudah langkah 1 beres
 *   3. antrean     — batal antrean FKTP; tetap dicoba walau langkah 1-2 belum beres
 * Langkah yang tidak pernah dikirim ke BPJS dilewati. Yang sudah beres tidak dikirim ulang.
 *
 * Kunjungan yang rujukannya masih ada DITAHAN: dibatalkan dulu di panel Rujukan Kompetensi. Kelas ini
 * tidak pernah memanggil Sisrute.
 *
 * Hasil per langkah: taskIdPelayanan.batalBpjs.{kunjungan|pendaftaran|antrean} =
 *   {beres, jenis: beres|ragu|terputus|menunggu|manual, kode, pesan, nomor, waktu, user}
 * dan satu baris StatusKirimSatuSehat::BATAL_BPJS (dibaca menu Batal Layanan).
 */
class BatalLayananBpjsRj
{
    use EmrRJTrait, KunjunganPcarePayloadTrait, MasterPasienTrait, PcareTrait, AntrianTrait;

    public const LABEL_LANGKAH = [
        'kunjungan' => 'Kunjungan PCare',
        'pendaftaran' => 'Pendaftaran PCare',
        'antrean' => 'Antrean BPJS',
    ];

    public const PESAN_TERPUTUS = 'BPJS tidak bisa dihubungi. Klik Batal Layanan lagi.';

    /** Alasan yang dikirim ke BPJS saat membatalkan antrean. */
    private const ALASAN_ANTREAN = 'Kunjungan dibatalkan klinik';

    /** Detik. Lebih lama dari waktu terburuk tiga langkah + pencarian nomor. */
    private const DURASI_KUNCI = 180;

    private const PANJANG_ALASAN_MINIMAL = 10;

    /* ───────────────────────────── aturan murni (tanpa DB & HTTP) ───────────────────────────── */

    /** Alasan kunjungan ini harus ditahan karena rujukannya masih ada; '' = boleh lanjut. */
    public static function alasanDitahanRujukan(array $dataKunjungan): string
    {
        $kunjunganPcare = $dataKunjungan['taskIdPelayanan']['pcareKunjungan'] ?? [];
        if (RujukanKompetensiStatus::rujukanPoliSudahAda($dataKunjungan['rujukanKompetensi'] ?? [])
            || (($kunjunganPcare['jalur'] ?? '') === 'sisrute' && EmrPcare::terkirim($dataKunjungan, 'pcareKunjungan'))) {
            return 'Rujukan kunjungan ini masih terbit di BPJS. Batalkan dulu di panel Rujukan Kompetensi (EMR, tab Tindak Lanjut), lalu klik Batal Layanan lagi.';
        }
        if (RujukanKompetensiStatus::rujukanIgdRanapSudahAda($dataKunjungan['rujukanKompetensiFhir'] ?? [])) {
            return 'Rujukan ke IGD / Rawat Inap kunjungan ini masih ada. Batalkan dulu di panelnya (EMR, tab Tindak Lanjut; bila EMR terkunci, buka kunci TTD-E dulu), lalu klik Batal Layanan lagi.';
        }

        return '';
    }

    /**
     * Langkah ini pernah sampai ke BPJS? Balasan terputus (408 / 5xx) juga dianggap mungkin sampai.
     * Kode 0 = tidak pernah dikirim, atau sudah dihapus lewat tombol lain.
     */
    public static function pernahDikirim(array $dataKunjungan, string $langkah, bool $dariMobileJkn = false): bool
    {
        $task = (array) ($dataKunjungan['taskIdPelayanan'] ?? []);
        if ($langkah === 'antrean') {
            $tambah = (array) ($task['antreanFktp']['tambah'] ?? []);

            return $dariMobileJkn || !empty($tambah['ok']) || self::kodeTerputus((int) ($tambah['code'] ?? 0));
        }
        $node = (array) ($task[$langkah === 'kunjungan' ? 'pcareKunjungan' : 'pcarePendaftaran'] ?? []);
        $kode = (int) ($node['code'] ?? 0);
        if ($kode === 0) {
            return false;
        }
        // Ubah kunjungan yang ditolak menimpa kodenya, padahal kunjungannya tetap ada di PCare → nomornya jadi bukti.
        $nomor = $langkah === 'kunjungan' ? EmrPcare::noKunjungan($dataKunjungan) : EmrPcare::noUrut($dataKunjungan);

        return in_array($kode, [200, 201], true) || $nomor !== '' || self::kodeTerputus($kode);
    }

    private static function kodeTerputus(int $kode): bool
    {
        return $kode === 408 || $kode >= 500;
    }

    /**
     * Golongkan jawaban BPJS atas satu pembatalan. Hanya kode sukses yang dianggap beres; jawaban lain
     * (mis. "data tidak ada", "sudah dilayani") belum pasti dan diserahkan ke petugas.
     *
     * @param  list<int> $kodeSuksesList
     * @return array{beres: bool, jenis: string, kode: int, pesan: string}
     */
    public static function nilaiJawaban(int $kode, string $pesanBpjs, array $kodeSuksesList): array
    {
        if (in_array($kode, $kodeSuksesList, true)) {
            return ['beres' => true, 'jenis' => 'beres', 'kode' => $kode, 'pesan' => 'Pembatalan diterima BPJS.'];
        }
        if ($kode === 0 || $kode === 408) {
            return ['beres' => false, 'jenis' => 'terputus', 'kode' => $kode, 'pesan' => self::PESAN_TERPUTUS];
        }

        return self::ragu("BPJS menjawab \"" . mb_strimwidth(trim($pesanBpjs) ?: 'tanpa keterangan', 0, 200, '...') . "\" (kode {$kode}).", $kode);
    }

    /** @return array{beres: bool, jenis: string, kode: int, pesan: string} */
    private static function ragu(string $pesan, int $kode = 0): array
    {
        return ['beres' => false, 'jenis' => 'ragu', 'kode' => $kode, 'pesan' => "{$pesan} Periksa di PCare web."];
    }

    /** @return array{beres: bool, jenis: string, kode: int, pesan: string} */
    private static function beres(string $pesan): array
    {
        return ['beres' => true, 'jenis' => 'beres', 'kode' => 0, 'pesan' => $pesan];
    }

    /** Hasil semua langkah → satu hasil untuk toast & baris status. Kosong = tidak ada yang perlu dilaporkan. */
    public static function rangkum(array $hasilPerLangkah): HasilKirim
    {
        if ($hasilPerLangkah === []) {
            return HasilKirim::sukses('Belum pernah dikirim ke BPJS, tidak ada yang dibatalkan.');
        }
        $belumBeresList = array_filter($hasilPerLangkah, fn(array $hasil) => empty($hasil['beres']));
        if ($belumBeresList === []) {
            $labelList = array_map(fn(string $langkah) => self::LABEL_LANGKAH[$langkah] ?? $langkah, array_keys($hasilPerLangkah));

            return HasilKirim::sukses('Sudah beres di BPJS: ' . implode(', ', $labelList) . '.');
        }
        $pesanList = [];
        foreach ($belumBeresList as $langkah => $hasil) {
            $pesanList[] = (self::LABEL_LANGKAH[$langkah] ?? $langkah) . ': ' . ($hasil['pesan'] ?? '');
        }

        return HasilKirim::gagalSementara(implode(' | ', $pesanList));
    }

    /** Ada jawaban BPJS yang tidak pasti → tombol "Sudah dibereskan di PCare web" boleh dipakai. */
    public static function bolehDitandaiManual(array $dataKunjungan): bool
    {
        return in_array('ragu', array_column(self::hasilTersimpan($dataKunjungan), 'jenis'), true);
    }

    /** @return array<string, array> hasil per langkah yang tersimpan di JSON kunjungan, urut langkah */
    public static function hasilTersimpan(array $dataKunjungan): array
    {
        $tersimpan = (array) ($dataKunjungan['taskIdPelayanan']['batalBpjs'] ?? []);

        return array_filter(array_replace(array_fill_keys(array_keys(self::LABEL_LANGKAH), null),
            array_intersect_key($tersimpan, self::LABEL_LANGKAH)), 'is_array');
    }

    /* ───────────────────────────── aksi ───────────────────────────── */

    /** Jalankan pembatalan yang belum beres. Aman diklik ulang. Kunjungan harus sudah F dan ber-Task 99. */
    public function jalankan(string $rjNo): HasilKirim
    {
        return $this->denganKunci($rjNo, function () use ($rjNo): HasilKirim {
            $dataKunjungan = $this->bacaKunjungan($rjNo);
            $alasanTolak = $this->alasanTolak($dataKunjungan);
            if ($alasanTolak !== '') {
                return HasilKirim::gagal($alasanTolak);
            }

            return $this->catat($rjNo, self::rangkum($this->prosesLangkah($rjNo, $dataKunjungan)));
        });
    }

    /**
     * Petugas sudah membereskan sendiri di PCare web: hanya langkah yang jawabannya tidak pasti ditandai
     * beres. Yang terputus jaringan atau masih menunggu langkah lain TIDAK ikut — itu cukup klik Batal Layanan lagi.
     */
    public function tandaiDibereskan(string $rjNo, string $alasan): HasilKirim
    {
        $alasan = trim(LogText::sanitize($alasan));
        if (mb_strlen($alasan) < self::PANJANG_ALASAN_MINIMAL) {
            return HasilKirim::gagal('Alasan wajib diisi, minimal ' . self::PANJANG_ALASAN_MINIMAL . ' huruf.');
        }

        return $this->denganKunci($rjNo, function () use ($rjNo, $alasan): HasilKirim {
            $dataKunjungan = $this->bacaKunjungan($rjNo);
            $alasanTolak = $this->alasanTolak($dataKunjungan);
            if ($alasanTolak !== '') {
                return HasilKirim::gagal($alasanTolak);
            }
            if (!self::bolehDitandaiManual($dataKunjungan)) {
                return HasilKirim::gagal('Tidak ada jawaban BPJS yang perlu dibereskan manual. Klik Batal Layanan dulu.');
            }
            $hasilPerLangkah = self::hasilTersimpan($dataKunjungan);
            foreach ($hasilPerLangkah as $langkah => $hasil) {
                if (empty($hasil['beres']) && ($hasil['jenis'] ?? '') === 'ragu') {
                    $hasilPerLangkah[$langkah] = $this->simpanHasil($rjNo, $langkah, [
                        'beres' => true, 'jenis' => 'manual', 'kode' => (int) ($hasil['kode'] ?? 0),
                        'pesan' => "Dibereskan di PCare web: {$alasan}", 'nomor' => (string) ($hasil['nomor'] ?? ''),
                    ]);
                }
            }

            return $this->catat($rjNo, self::rangkum($hasilPerLangkah));
        });
    }

    /** @return array<string, array> hasil semua langkah yang relevan (termasuk yang sudah beres sebelumnya) */
    protected function prosesLangkah(string $rjNo, array $dataKunjungan): array
    {
        $bookingMobileJkn = $this->bookingMobileJkn($dataKunjungan);
        $hasilPerLangkah = self::hasilTersimpan($dataKunjungan);

        foreach (array_keys(self::LABEL_LANGKAH) as $langkah) {
            if (!empty($hasilPerLangkah[$langkah]['beres'])) {
                continue;
            }
            if (!self::pernahDikirim($dataKunjungan, $langkah, $bookingMobileJkn !== null)) {
                // Tadinya belum beres, sekarang catatan kirimnya sudah kosong = dihapus lewat tombol lain.
                if (isset($hasilPerLangkah[$langkah])) {
                    $hasilPerLangkah[$langkah] = $this->simpanHasil($rjNo, $langkah, self::beres('Sudah dihapus lewat tombol lain.'));
                }
                continue;
            }
            $hasil = match ($langkah) {
                'kunjungan' => $this->batalKunjungan($dataKunjungan),
                'pendaftaran' => isset($hasilPerLangkah['kunjungan']) && empty($hasilPerLangkah['kunjungan']['beres'])
                    ? ['beres' => false, 'jenis' => 'menunggu', 'kode' => 0, 'pesan' => 'Dihapus sesudah kunjungan PCare beres. Klik Batal Layanan lagi.']
                    : $this->batalPendaftaran($dataKunjungan),
                'antrean' => $this->batalAntrean($dataKunjungan, $bookingMobileJkn),
            };
            $hasilPerLangkah[$langkah] = $this->simpanHasil($rjNo, $langkah, $hasil);
        }

        return self::hasilTersimpan(['taskIdPelayanan' => ['batalBpjs' => $hasilPerLangkah]]);
    }

    /* ───────────────────────────── langkah ───────────────────────────── */

    private function batalKunjungan(array $dataKunjungan): array
    {
        $noKunjungan = EmrPcare::noKunjungan($dataKunjungan);
        if ($noKunjungan === '') {
            [$noKunjungan, $hasilCari] = $this->cariNomorDiPcare($dataKunjungan, 'kunjungan');
            if ($noKunjungan === '') {
                return $hasilCari;
            }
        }
        $jawaban = $this->panggil(fn() => $this->kirimHapusKunjungan($noKunjungan));

        return self::nilaiJawaban($jawaban['kode'], $jawaban['pesan'], [200]) + ['nomor' => $noKunjungan];
    }

    private function batalPendaftaran(array $dataKunjungan): array
    {
        $noUrut = EmrPcare::noUrut($dataKunjungan);
        if ($noUrut === '') {
            [$noUrut, $hasilCari] = $this->cariNomorDiPcare($dataKunjungan, 'pendaftaran');
            if ($noUrut === '') {
                return $hasilCari;
            }
        }
        $tglDaftar = $this->tanggalKunjungan($dataKunjungan)->format('d-m-Y');
        $kodePoli = (string) ($dataKunjungan['kdpolibpjs'] ?? '');
        // Hanya 200: PcareTrait memakai 201 untuk isian yang tidak lengkap, bukan untuk hapus yang berhasil.
        $jawaban = $this->panggil(fn() => $this->kirimHapusPendaftaran($this->noKartuPcare($dataKunjungan), $tglDaftar, $noUrut, $kodePoli));

        return self::nilaiJawaban($jawaban['kode'], $jawaban['pesan'], [200]) + ['nomor' => $noUrut];
    }

    private function batalAntrean(array $dataKunjungan, ?object $bookingMobileJkn): array
    {
        if ($bookingMobileJkn !== null && $bookingMobileJkn->status === 'Batal') {
            return self::beres('Sudah dibatalkan pasien dari Mobile JKN.');
        }
        // Antrean BPJS dikenali dari kartu + poli + tanggal saja: kunjungan lain yang masih aktif tidak boleh ikut batal.
        $kunjunganAktifLain = $this->kunjunganAktifLain($dataKunjungan);
        if ($kunjunganAktifLain !== '') {
            return self::beres("Tidak dibatalkan: pasien punya kunjungan aktif lain di poli dan tanggal yang sama (No. RJ {$kunjunganAktifLain}).");
        }
        $antrean = $this->isianBatalAntrean($dataKunjungan, $bookingMobileJkn);
        $jawaban = $this->panggil(fn() => $this->kirimBatalAntrean($antrean['tanggalperiksa'], $antrean['kodepoli'], $antrean['nomorkartu']));

        return self::nilaiJawaban($jawaban['kode'], $jawaban['pesan'], [200, 1]);
    }

    /**
     * Nomor yang tidak tersimpan (balasan kirim terputus) dicari dulu di PCare, hanya baca. Dipakai hanya bila
     * tepat satu yang cocok (kartu + tanggal + poli, faskes sendiri) dan pasien tak punya kunjungan aktif lain.
     *
     * @return array{0: string, 1: array} nomor ('' = tidak dapat) dan hasil langkah bila tidak dapat
     */
    private function cariNomorDiPcare(array $dataKunjungan, string $langkah): array
    {
        if ($this->kunjunganAktifLain($dataKunjungan) !== '') {
            return ['', self::ragu('Nomornya tidak tersimpan dan pasien punya kunjungan aktif lain di poli dan tanggal yang sama.')];
        }
        $noKartu = $this->noKartuPcare($dataKunjungan);
        $tanggal = $this->tanggalKunjungan($dataKunjungan)->format('d-m-Y');
        $kodePoli = (string) ($dataKunjungan['kdpolibpjs'] ?? '');

        $jawaban = $this->panggil(fn() => $langkah === 'kunjungan' ? $this->bacaRiwayatPcare($noKartu) : $this->bacaPendaftaranPcare($tanggal));
        if ($jawaban['kode'] === 0 || $jawaban['kode'] === 408) {
            return ['', self::nilaiJawaban($jawaban['kode'], '', [])];
        }
        $daftar = $jawaban['kode'] === 200 && is_array($jawaban['isi']['list'] ?? null) ? $jawaban['isi']['list'] : [];

        $nomorCocokList = [];
        foreach ($daftar as $baris) {
            $poliCocok = (string) ($baris['poli']['kdPoli'] ?? '') === $kodePoli;
            if ($langkah === 'kunjungan') {
                $cocok = $poliCocok && ($baris['tglKunjungan'] ?? '') === $tanggal
                    && (string) ($baris['providerPelayanan']['kdProvider'] ?? '') === (string) config('bpjs.pcare.provider');
                $nomor = (string) ($baris['noKunjungan'] ?? '');
            } else {
                $cocok = $poliCocok && (string) ($baris['peserta']['noKartu'] ?? '') === $noKartu;
                $nomor = (string) ($baris['noUrut'] ?? '');
            }
            if ($cocok && $nomor !== '') {
                $nomorCocokList[$nomor] = $nomor;
            }
        }

        return count($nomorCocokList) === 1
            ? [(string) array_values($nomorCocokList)[0], []]
            : ['', self::ragu(self::LABEL_LANGKAH[$langkah] . ' tidak punya nomor tersimpan dan '
                . ($nomorCocokList === [] ? 'tidak ditemukan' : 'ada lebih dari satu') . ' di PCare.', $jawaban['kode'])];
    }

    /**
     * Jalankan satu panggilan BPJS. Galat apa pun (jaringan, balasan kosong) → kode 0, tidak pernah melempar.
     *
     * @return array{kode: int, pesan: string, isi: mixed}
     */
    private function panggil(callable $panggilanBpjs): array
    {
        try {
            $balasan = (array) $panggilanBpjs();

            return [
                'kode' => (int) ($balasan['metadata']['code'] ?? 0),
                'pesan' => (string) ($balasan['metadata']['message'] ?? ''),
                'isi' => $balasan['response'] ?? null,
            ];
        } catch (\Throwable $exception) {
            report($exception);

            return ['kode' => 0, 'pesan' => $exception->getMessage(), 'isi' => null];
        }
    }

    private function alasanTolak(array $dataKunjungan): string
    {
        return match (true) {
            empty($dataKunjungan['rjNo']) => 'Data RJ tidak ditemukan.',
            ($dataKunjungan['rjStatus'] ?? '') !== 'F' => 'Transaksi belum berstatus Batal. Batalkan dulu di kasir (Administrasi RJ).',
            TaskIdAntrean::waktuTask99($dataKunjungan) === '' => 'Kunjungan ini belum Batal Layanan.',
            default => self::alasanDitahanRujukan($dataKunjungan),
        };
    }

    private function tanggalKunjungan(array $dataKunjungan): Carbon
    {
        return Carbon::createFromFormat('d/m/Y H:i:s', (string) ($dataKunjungan['rjDate'] ?? ''));
    }

    /* ───────────────────── pintu ke BPJS & Oracle (ditimpa di tes) ───────────────────── */

    protected function kirimHapusKunjungan(string $noKunjungan): array
    {
        return $this->deleteKunjungan($noKunjungan)->getOriginalContent();
    }

    protected function kirimHapusPendaftaran(string $noKartu, string $tglDaftar, string $noUrut, string $kodePoli): array
    {
        return $this->deletePedaftaran($noKartu, $tglDaftar, $noUrut, $kodePoli)->getOriginalContent();
    }

    protected function kirimBatalAntrean(string $tanggalPeriksa, string $kodePoli, string $noKartu): array
    {
        $hasil = self::batal_antrean($tanggalPeriksa, $kodePoli, $noKartu, self::ALASAN_ANTREAN);

        return ['metadata' => ['code' => $hasil['code'], 'message' => $hasil['msg']]];
    }

    protected function bacaRiwayatPcare(string $noKartu): array
    {
        return $this->getRiwayatKunjungan($noKartu)->getOriginalContent();
    }

    protected function bacaPendaftaranPcare(string $tglDaftar): array
    {
        return $this->getPendaftaranProvider($tglDaftar, 0, 500)->getOriginalContent();
    }

    protected function bacaKunjungan(string $rjNo): array
    {
        return $this->findDataRJ($rjNo) ?: [];
    }

    /** Kartu yang dipakai saat mengirim ke PCare (KunjunganPcarePayloadTrait, sama dengan tombol kirim). */
    protected function noKartuPcare(array $dataKunjungan): string
    {
        return $this->noKartuBpjsKunjungan($dataKunjungan, $this->findDataMasterPasien((string) ($dataKunjungan['regNo'] ?? '')) ?: []);
    }

    /** Booking Mobile JKN kunjungan ini, atau null bila pasien loket. */
    protected function bookingMobileJkn(array $dataKunjungan): ?object
    {
        $noBooking = (string) ($dataKunjungan['noBooking'] ?? '');

        return $noBooking === '' ? null : DB::table('referensi_mobilejkn_bpjs')
            ->select('nomorkartu', 'kodepoli', 'tanggalperiksa', 'status')->where('nobooking', $noBooking)->first();
    }

    /** No. RJ lain milik pasien yang sama, poli & tanggal sama, dan belum Batal; '' bila tidak ada. */
    protected function kunjunganAktifLain(array $dataKunjungan): string
    {
        return (string) (DB::table('sktxn_rjhdrs')
            ->where('reg_no', $dataKunjungan['regNo'] ?? '')
            ->where('poli_id', $dataKunjungan['poliId'] ?? '')
            ->where('rj_no', '!=', $dataKunjungan['rjNo'] ?? 0)
            ->whereRaw("NVL(rj_status,'A') != 'F'")
            ->whereRaw("to_char(rj_date,'dd/mm/yyyy') = ?", [$this->tanggalKunjungan($dataKunjungan)->format('d/m/Y')])
            ->value('rj_no') ?? '');
    }

    /** @return array{tanggalperiksa: string, kodepoli: string, nomorkartu: string} sama dengan isian saat antrean dibuat */
    protected function isianBatalAntrean(array $dataKunjungan, ?object $bookingMobileJkn): array
    {
        if ($bookingMobileJkn !== null) {
            return [
                'tanggalperiksa' => Carbon::parse((string) $bookingMobileJkn->tanggalperiksa)->format('Y-m-d'),
                'kodepoli' => (string) $bookingMobileJkn->kodepoli,
                'nomorkartu' => (string) $bookingMobileJkn->nomorkartu,
            ];
        }

        return [
            'tanggalperiksa' => $this->tanggalKunjungan($dataKunjungan)->format('Y-m-d'),
            'kodepoli' => (string) DB::table('skmst_polis')->where('poli_id', $dataKunjungan['poliId'] ?? '')->value('kd_poli_bpjs'),
            'nomorkartu' => (string) DB::table('skmst_pasiens')->where('reg_no', $dataKunjungan['regNo'] ?? '')->value('nokartu_bpjs'),
        ];
    }

    /** Simpan hasil satu langkah SEGERA (terputus di tengah tidak mengulang yang sudah beres) + log aktivitas. */
    protected function simpanHasil(string $rjNo, string $langkah, array $hasil): array
    {
        $hasil += ['nomor' => ''];
        $hasil['pesan'] = LogText::sanitize($hasil['pesan']);
        $hasil += [
            'waktu' => Carbon::now(config('app.timezone'))->format('d/m/Y H:i:s'),
            'user' => auth()->user()->myuser_name ?? (auth()->user()->name ?? 'SYSTEM'),
        ];
        DB::transaction(function () use ($rjNo, $langkah, $hasil) {
            $this->lockRJRow($rjNo);
            $dataKunjungan = $this->findDataRJ($rjNo) ?: [];
            if (empty($dataKunjungan['rjNo'])) {
                throw new \RuntimeException('Data RJ tidak ditemukan saat akan disimpan.');
            }
            $dataKunjungan['taskIdPelayanan'] = self::terapkanHasil((array) ($dataKunjungan['taskIdPelayanan'] ?? []), $langkah, $hasil);
            $this->updateJsonRJ((int) $rjNo, $dataKunjungan);
            $this->appendAdminLogRJ((int) $rjNo, 'Batal Layanan BPJS - ' . self::LABEL_LANGKAH[$langkah] . ': ' . $hasil['pesan']);
        });

        return $hasil;
    }

    /** Catat hasil; PCare yang sudah terhapus ditandai kode 0 seperti tombol Hapus Kunjungan, supaya layar lain tidak menganggapnya terkirim. */
    public static function terapkanHasil(array $taskIdPelayanan, string $langkah, array $hasil): array
    {
        $taskIdPelayanan['batalBpjs'][$langkah] = $hasil;
        $node = ['kunjungan' => 'pcareKunjungan', 'pendaftaran' => 'pcarePendaftaran'][$langkah] ?? null;
        if ($node !== null && $hasil['beres']) {
            $taskIdPelayanan[$node] = [
                'code' => 0,
                'message' => 'Dibatalkan lewat Batal Layanan pada ' . $hasil['waktu'],
                'sentAt' => (string) ($taskIdPelayanan[$node]['sentAt'] ?? ''),
            ];
        }

        return $taskIdPelayanan;
    }

    protected function catat(string $rjNo, HasilKirim $hasilBatal): HasilKirim
    {
        StatusKirimSatuSehat::catat('RJ', $rjNo, StatusKirimSatuSehat::BATAL_BPJS, $hasilBatal);

        return $hasilBatal;
    }

    /** Satu kunjungan hanya diproses satu petugas pada satu waktu. */
    protected function denganKunci(string $rjNo, callable $proses): HasilKirim
    {
        $kunci = Cache::store('database')->lock("bpjs-batal:RJ:{$rjNo}", self::DURASI_KUNCI);
        if (!$kunci->get()) {
            return HasilKirim::terkunci('Pembatalan BPJS kunjungan ini sedang diproses petugas lain. Tunggu sebentar lalu muat ulang.');
        }
        try {
            return $proses();
        } finally {
            $kunci->release();
        }
    }
}
