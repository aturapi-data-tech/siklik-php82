<?php

use App\Services\Bpjs\BatalLayananBpjsRj;
use App\Services\SatuSehat\BatalLayanan\LangkahBatalLayanan;
use App\Services\SatuSehat\BatalLayanan\LayananTerkirim;
use App\Services\SatuSehat\BatalLayanan\PencarianLayanan;
use App\Services\SatuSehat\Cek\RiwayatKunjunganSatuSehat;
use App\Services\SatuSehat\HasilKirim;
use App\Services\SatuSehat\Kirim\DaftarLangkahKirim;
use App\Services\SatuSehat\Kirim\MesinKirim;
use App\Services\SatuSehat\StatusKirimSatuSehat;
use App\Support\TaskIdAntrean;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/*
 * BATAL LAYANAN (RJ) — membereskan data BPJS & SATUSEHAT milik kunjungan yang sudah Batal di kasir.
 * Daftar = transaksi berstatus F, langsung dari sktxn_rjhdrs. Tombol Batal Layanan memakai komponen task-id-99
 * (sama dengan titik-3 Daftar RJ): hapus kunjungan & pendaftaran PCare, batal antrean, lalu SATUSEHAT. Masih ada layanan
 * SATUSEHAT yang terkirim -> petugas memilih mana yang dibatalkan; setelah semuanya beres, Encounter dibatalkan otomatis.
 * Jawaban BPJS yang tidak pasti -> dibereskan petugas di PCare web, lalu ditandai dengan alasan.
 */
new class extends Component {
    use WithPagination;

    private const NAMA_MODAL = 'batal-layanan';
    private const NAMA_MODAL_MANUAL = 'batal-layanan-manual';

    /** menunggu (belum selesai, termasuk yang belum Batal Layanan sama sekali) | selesai */
    #[Url(as: 'status', history: true)]
    public string $filterStatus = 'menunggu';

    #[Url(as: 'q', history: true)]
    public string $searchKeyword = '';

    /** harian | bulanan, menurut tanggal kunjungan. */
    #[Url(as: 'mode', history: true)]
    public string $filterMode = 'harian';

    #[Url(as: 'tgl', history: true)]
    public string $filterTanggal = ''; // dd/mm/yyyy

    #[Url(as: 'bln', history: true)]
    public string $filterBulan = ''; // mm/yyyy

    /** Kunjungan yang sedang dibuka di modal. */
    #[Locked]
    public string $noKunjunganDibuka = '';
    public string $namaPasienDibuka = '';

    /** Kunci "Resource/id" yang toggle-nya menyala = akan dibatalkan. */
    public array $kunciLayananDipilihList = [];

    /** Pencarian yang gagal / terpotong pada klik Cari terakhir. */
    public array $galatPencarianList = [];

    /** Isi layanan di SATUSEHAT (RiwayatKunjunganSatuSehat::baca, sama dengan Cek di SATUSEHAT); kosong = belum / tidak terbaca. */
    #[Locked]
    public array $riwayatSatuSehat = [];
    #[Locked]
    public string $pesanGalatRiwayat = '';

    /** Kunjungan yang ditandai "Sudah dibereskan di PCare web". */
    #[Locked]
    public string $noKunjunganManual = '';
    public string $namaPasienManual = '';
    public string $alasanManual = '';

    public function mount(): void
    {
        $this->filterStatus = $this->filterStatus === 'selesai' ? 'selesai' : 'menunggu';
        $this->filterTanggal = $this->filterTanggal ?: now()->format('d/m/Y');
        $this->filterBulan = $this->filterBulan ?: now()->format('m/Y');
    }

    public function updating($name): void
    {
        if (in_array($name, ['filterStatus', 'searchKeyword', 'filterMode', 'filterTanggal', 'filterBulan'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset(['filterStatus', 'searchKeyword', 'filterMode']);
        $this->filterTanggal = now()->format('d/m/Y');
        $this->filterBulan = now()->format('m/Y');
        $this->resetPage();
    }

    /**
     * Rentang tanggal kunjungan: harian = satu hari, bulanan = satu bulan (akhir eksklusif).
     * Isian tak valid / setengah diketik → hari ini / bulan ini.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function rentangTanggalKunjungan(): array
    {
        if ($this->filterMode === 'bulanan') {
            $awalBulan = preg_match('#^(\d{1,2})/(\d{4})$#', trim($this->filterBulan), $bagianBulan) && (int) $bagianBulan[1] >= 1 && (int) $bagianBulan[1] <= 12
                ? Carbon::create((int) $bagianBulan[2], (int) $bagianBulan[1], 1)->startOfDay()
                : now()->startOfMonth();

            return [$awalBulan, $awalBulan->copy()->addMonth()];
        }
        $awalHari = preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', trim($this->filterTanggal), $bagianTanggal) && checkdate((int) $bagianTanggal[2], (int) $bagianTanggal[1], (int) $bagianTanggal[3])
            ? Carbon::create((int) $bagianTanggal[3], (int) $bagianTanggal[2], (int) $bagianTanggal[1])->startOfDay()
            : now()->startOfDay();

        return [$awalHari, $awalHari->copy()->addDay()];
    }

    /* ---------------------------------- modal rincian ---------------------------------- */

    public function buka(int $noKunjungan, string $namaPasien): void
    {
        $this->noKunjunganDibuka = (string) $noKunjungan;
        $this->namaPasienDibuka = $namaPasien;
        $this->galatPencarianList = [];
        $this->riwayatSatuSehat = [];
        $this->pesanGalatRiwayat = '';
        $this->pilihLayananBawaan();
        $this->dispatch('open-modal', name: self::NAMA_MODAL);
        // Modal terbuka dulu dengan catatan SIKLIK; isi dari SATUSEHAT (belasan GET) menyusul.
        $this->js('$wire.muatRiwayat()');
    }

    /** Baca isi layanan dari SATUSEHAT (hanya GET). Gagal → daftar tetap tampil dari catatan SIKLIK. */
    public function muatRiwayat(): void
    {
        $this->riwayatSatuSehat = [];
        $this->pesanGalatRiwayat = '';
        $encounterId = (string) ($this->dataKunjunganDibuka()['satusehat']['encounterId'] ?? '');
        if ($encounterId === '') {
            return;
        }
        try {
            $this->riwayatSatuSehat = app(RiwayatKunjunganSatuSehat::class)->baca($encounterId);
        } catch (\Throwable $exception) {
            $this->pesanGalatRiwayat = str_contains($exception->getMessage(), 'resource not found: Encounter')
                ? 'Kunjungan ini tidak ditemukan di SATUSEHAT.'
                : 'Isi dari SATUSEHAT tidak terbaca: ' . mb_substr($exception->getMessage(), 0, 200);
        }
    }

    /**
     * Kartu modal, judul & urutan = Cek di SATUSEHAT. Isi baris dari SATUSEHAT bila terbaca; layanan yang tidak ada
     * di sana tetap tampil dari catatan SIKLIK, supaya tidak ada layanan terpilih yang tak terlihat petugas.
     *
     * @return array<string, array{judul: string, jumlah: int, kelompokList: list<array{waktu: string, barisList: list<array>}>}>
     */
    private function susunKartuLayanan(array $layananPerKunci): array
    {
        $judulPerKartu = [];
        foreach (RiwayatKunjunganSatuSehat::BAGIAN as $kunciBagian => $judulBagian) {
            // Obat dipecah per kartu, bukan tab: pilihan yang menyala tidak boleh tersembunyi di tab lain.
            $judulPerKartu += $kunciBagian === 'obat'
                ? ['MedicationRequest' => 'Peresepan Obat', 'MedicationDispense' => 'Penebusan Obat', 'obatLain' => 'Pemberian & Riwayat Obat']
                : [$kunciBagian => $judulBagian];
        }
        $judulPerKartu['alergi'] = 'Alergi';

        $kelompokPerKartu = [];
        $kunciTampilList = [];
        $tambahBaris = function (string $kunciKartu, string $waktuKelompok, array $isiBaris, array $kunciLayananList) use (&$kelompokPerKartu, &$kunciTampilList, $layananPerKunci): void {
            $layananBarisList = array_values(array_intersect_key($layananPerKunci, array_flip($kunciLayananList)));
            $kunciPilihanList = array_column(array_filter($layananBarisList, fn(array $layanan) => $layanan['bisaDibatalkan'] && $layanan['dibatalkanPada'] === ''), 'kunci');
            $kelompokPerKartu[$kunciKartu][$waktuKelompok][] = $isiBaris + [
                'kunciBaris' => implode('+', $kunciLayananList),
                'kunciPilihan' => implode(',', $kunciPilihanList),
                'dipilih' => $kunciPilihanList !== [] && array_diff($kunciPilihanList, $this->kunciLayananDipilihList) === [],
                'dibatalkanPada' => $kunciPilihanList === [] ? (string) (array_values(array_filter(array_column($layananBarisList, 'dibatalkanPada')))[0] ?? '') : '',
                'belumTercatat' => count($layananBarisList) < count($kunciLayananList),
                'temuan' => in_array(true, array_column($layananBarisList, 'temuan'), true),
                'perluDilihat' => in_array(true, array_column($layananBarisList, 'perluDilihat'), true),
            ];
            array_push($kunciTampilList, ...$kunciLayananList);
        };
        $tambahEntriSatuSehat = function (string $kunciKartu, string $waktuKelompok, array $entriSatuSehat) use ($tambahBaris): void {
            $tambahBaris($kunciKartu, $waktuKelompok, [
                'label' => $entriSatuSehat['label'],
                'nilai' => $entriSatuSehat['nilai'],
                'keterangan' => $entriSatuSehat['keterangan'],
                'statusBatal' => $entriSatuSehat['dibatalkan'] ? $entriSatuSehat['status'] : '',
                'detail' => trim(($entriSatuSehat['jam'] ?? '') . ' · ' . ($entriSatuSehat['status'] ?: '-') . ' · diperbarui ' . $entriSatuSehat['diperbarui'] . ' · ' . $entriSatuSehat['referensi'], ' ·'),
            ], explode(' + ', $entriSatuSehat['referensi']));   // Tekanan Darah = Sistolik + Diastolik
        };

        foreach ($this->riwayatSatuSehat['bagianList'] ?? [] as $kunciBagian => $bagianSatuSehat) {
            foreach ($bagianSatuSehat['kelompokList'] as $kelompokWaktu) {
                $waktuKelompok = trim("{$kelompokWaktu['tanggal']} {$kelompokWaktu['bulan']} {$kelompokWaktu['tahun']}" . ($kelompokWaktu['jam'] !== '' ? " · {$kelompokWaktu['jam']}" : ''));
                foreach ($kelompokWaktu['entriList'] as $entriSatuSehat) {
                    $tambahEntriSatuSehat($kunciBagian === 'obat' ? $entriSatuSehat['jenisResource'] : $kunciBagian, $waktuKelompok, $entriSatuSehat);
                }
            }
        }
        foreach ($this->riwayatSatuSehat['alergiList'] ?? [] as $alergiSatuSehat) {
            $tambahEntriSatuSehat('alergi', '', $alergiSatuSehat);
        }

        $jenisPenunjangPerResource = ['ServiceRequest' => 'Permintaan', 'Specimen' => 'Spesimen', 'Observation' => 'Hasil', 'DiagnosticReport' => 'Laporan', 'ImagingStudy' => 'Citra'];
        foreach (array_diff_key($layananPerKunci, array_flip($kunciTampilList)) as $kunciLayanan => $layanan) {
            $layananPenunjang = in_array($layanan['nama'], ['Laboratorium', 'Radiologi', 'Pemeriksaan Alat'], true);
            $kunciKartu = match (true) {
                $layananPenunjang, in_array($layanan['resource'], ['ServiceRequest', 'DiagnosticReport'], true) => 'penunjang',
                $layanan['resource'] === 'Observation' => str_starts_with($layanan['nama'], 'Tanda Vital') ? 'tandaVital' : 'keluhan',
                $layanan['resource'] === 'Condition' => str_starts_with($layanan['nama'], 'Diagnosa') ? 'diagnosa' : 'keluhan',
                $layanan['resource'] === 'Procedure' => 'tindakan',
                in_array($layanan['resource'], ['MedicationRequest', 'MedicationDispense'], true) => $layanan['resource'],
                in_array($layanan['resource'], ['MedicationAdministration', 'MedicationStatement'], true) => 'obatLain',
                $layanan['resource'] === 'Composition' => 'resume',
                $layanan['resource'] === 'AllergyIntolerance' => 'alergi',
                default => 'lainnya',
            };
            $tambahBaris($kunciKartu, 'Dari catatan SIKLIK', [
                'label' => $layanan['item'] !== '' ? $layanan['item'] : $layanan['nama'],
                'nilai' => '',
                'keterangan' => implode(' · ', array_filter([$layanan['item'] !== '' ? $layanan['nama'] : '', $layananPenunjang ? $jenisPenunjangPerResource[$layanan['resource']] ?? '' : ''])),
                'statusBatal' => '',
                'detail' => $kunciLayanan,
            ], [$kunciLayanan]);
        }

        $kartuLayananList = [];
        foreach ($judulPerKartu as $kunciKartu => $judulKartu) {
            if (!empty($kelompokPerKartu[$kunciKartu])) {
                $kartuLayananList[$kunciKartu] = [
                    'judul' => $judulKartu,
                    'jumlah' => array_sum(array_map('count', $kelompokPerKartu[$kunciKartu])),
                    'kelompokList' => array_map(fn(string $waktuKelompok, array $barisList) => ['waktu' => $waktuKelompok, 'barisList' => $barisList],
                        array_keys($kelompokPerKartu[$kunciKartu]), $kelompokPerKartu[$kunciKartu]),
                ];
            }
        }

        return $kartuLayananList;
    }

    /** Bawaan: semua dipilih kecuali riwayat pasien, temuan, dan yang pernah diputuskan dibiarkan. */
    private function pilihLayananBawaan(): void
    {
        $this->kunciLayananDipilihList = array_values(array_map(
            fn(array $layanan) => $layanan['kunci'],
            array_filter($this->layananKunjunganDibuka(), fn(array $layanan) => $layanan['bisaDibatalkan'] && $layanan['dibatalkanPada'] === ''
                && ($layanan['keputusan'] === LayananTerkirim::BATALKAN || ($layanan['keputusan'] === '' && !$layanan['perluDilihat'])))
        ));
    }

    /**
     * Toggle satu baris: menyala = dibatalkan, mati = dibiarkan. Baru tersimpan saat Batalkan ditekan.
     * Satu baris bisa memuat dua layanan dipisah koma (Tekanan Darah = Sistolik + Diastolik).
     */
    public function ubahPilihanLayanan(string $kunciPilihan): void
    {
        $kunciPilihanList = array_filter(explode(',', $kunciPilihan));
        $semuaSudahDipilih = array_diff($kunciPilihanList, $this->kunciLayananDipilihList) === [];
        $this->kunciLayananDipilihList = $semuaSudahDipilih
            ? array_values(array_diff($this->kunciLayananDipilihList, $kunciPilihanList))
            : array_values(array_unique([...$this->kunciLayananDipilihList, ...$kunciPilihanList]));
    }

    private function dataKunjunganDibuka(): array
    {
        if ($this->noKunjunganDibuka === '') {
            return [];
        }
        try {
            return DaftarLangkahKirim::sumberData('RJ')->baca($this->noKunjunganDibuka);
        } catch (\Throwable) {
            return [];
        }
    }

    private function layananKunjunganDibuka(): array
    {
        return LayananTerkirim::daftar((array) ($this->dataKunjunganDibuka()['satusehat'] ?? []));
    }

    private function hitungLayananBelumBeres(): int
    {
        return count(LayananTerkirim::layananBelumBeres((array) ($this->dataKunjunganDibuka()['satusehat'] ?? [])));
    }

    /** Cari layanan Encounter ini yang id-nya tidak tersimpan (hanya GET); temuan disimpan supaya ikut daftar. */
    #[Authorize('bridging.batal-layanan.batalkan')]
    public function cariDiSatuSehat(): void
    {
        $dataKunjungan = $this->dataKunjunganDibuka();
        $nodeSatuSehat = (array) ($dataKunjungan['satusehat'] ?? []);
        $encounterId = (string) ($nodeSatuSehat['encounterId'] ?? '');
        if ($encounterId === '' || TaskIdAntrean::waktuTask99($dataKunjungan) === '') {
            $this->dispatch('toast', type: 'error', message: 'Kunjungan ini tidak punya Encounter atau belum dibatalkan.');
            return;
        }
        try {
            $hasilPencarian = app(PencarianLayanan::class)->cari($encounterId);
            $kunciLayananTercatatList = array_keys(LayananTerkirim::daftar($nodeSatuSehat));
            $temuanBaruList = array_values(array_filter($hasilPencarian['temuanList'],
                fn(array $temuan) => !in_array("{$temuan['resource']}/{$temuan['id']}", $kunciLayananTercatatList, true)));
            if ($temuanBaruList !== []) {
                DaftarLangkahKirim::sumberData('RJ')->simpanKeySatuSehat($this->noKunjunganDibuka, [
                    LayananTerkirim::KEY_TEMUAN => [...array_values((array) ($nodeSatuSehat[LayananTerkirim::KEY_TEMUAN] ?? [])), ...$temuanBaruList],
                ]);
            }
        } catch (\Throwable $exception) {
            $this->dispatch('toast', type: 'error', message: str_contains($exception->getMessage(), 'resource not found: Encounter')
                ? 'Kunjungan ini tidak ditemukan di SATUSEHAT.'
                : 'Pencarian gagal: ' . mb_substr($exception->getMessage(), 0, 200));
            return;
        }
        $this->galatPencarianList = $hasilPencarian['galatList'];
        $this->dispatch('toast', type: 'info', message: $temuanBaruList === []
            ? 'Tidak ada layanan lain yang ditemukan.'
            : count($temuanBaruList) . ' layanan ditemukan, belum dipilih. Periksa dulu sebelum dibatalkan.');
    }

    /** Simpan pilihan petugas (toggle menyala = batalkan, mati = biarkan) lalu mulai membatalkan. */
    #[Authorize('bridging.batal-layanan.batalkan')]
    public function batalkanLayananDipilih(): void
    {
        $dataKunjungan = $this->dataKunjunganDibuka();
        if (TaskIdAntrean::waktuTask99($dataKunjungan) === '') {
            $this->dispatch('toast', type: 'error', message: 'Kunjungan ini belum dibatalkan (Batal Layanan).');
            return;
        }
        if (($dataKunjungan['rjStatus'] ?? '') !== 'F') {
            $this->dispatch('toast', type: 'error', message: 'Transaksi kunjungan ini belum berstatus Batal di kasir.');
            return;
        }
        $keputusanPerKunci = [];
        foreach ($this->layananKunjunganDibuka() as $kunci => $layanan) {
            if ($layanan['bisaDibatalkan']) {
                $keputusanPerKunci[$kunci] = in_array($kunci, $this->kunciLayananDipilihList, true) || $layanan['dibatalkanPada'] !== ''
                    ? LayananTerkirim::BATALKAN : LayananTerkirim::BIARKAN;
            }
        }
        try {
            DaftarLangkahKirim::sumberData('RJ')->simpanKeySatuSehat($this->noKunjunganDibuka, [LayananTerkirim::KEY_KEPUTUSAN => $keputusanPerKunci]);
        } catch (\Throwable $exception) {
            $this->dispatch('toast', type: 'error', message: 'Pilihan tidak tersimpan: ' . mb_substr($exception->getMessage(), 0, 200));
            return;
        }
        $this->lanjutkanPembatalan();
    }

    /** Satu putaran (±15 detik). Masih ada yang belum beres dan tidak gagal → browser memanggil lagi; semua beres → Encounter. */
    #[Authorize('bridging.batal-layanan.batalkan')]
    public function lanjutkanPembatalan(): void
    {
        if ($this->noKunjunganDibuka === '') {
            return;
        }
        $jumlahBelumBeresSebelumnya = $this->hitungLayananBelumBeres();
        $hasilBatalLayanan = app(MesinKirim::class)->jalankan('RJ', LangkahBatalLayanan::NAMA, $this->noKunjunganDibuka, kirimManual: true);
        $jumlahLayananBelumBeres = $this->hitungLayananBelumBeres();
        $this->dispatch('toast', type: $hasilBatalLayanan->tipe, message: $hasilBatalLayanan->pesan);
        if (!$hasilBatalLayanan->berhasil) {
            return;
        }
        if ($jumlahLayananBelumBeres > 0) {
            if ($jumlahLayananBelumBeres < $jumlahBelumBeresSebelumnya) {
                $this->js('$wire.lanjutkanPembatalan()');
            }
            return;
        }
        $hasilBatalEncounter = app(MesinKirim::class)->jalankan('RJ', 'encounter', $this->noKunjunganDibuka, kirimManual: true);
        $this->dispatch('toast', type: $hasilBatalEncounter->tipe, message: $hasilBatalEncounter->pesan);
        if ($hasilBatalEncounter->berhasil) {
            $this->dispatch('close-modal', name: self::NAMA_MODAL);
        }
    }

    /* ---------------------------------- daftar kunjungan ---------------------------------- */

    /** Selesai diproses tombol Batal Layanan (komponen task-id-99) → daftar dibaca ulang. */
    #[On('refresh-after-rj.saved')]
    public function muatUlangDaftar(): void {}

    /* ---------------------------------- sudah dibereskan di PCare web ---------------------------------- */

    #[Authorize('bridging.batal-layanan.batalkan')]
    public function bukaDibereskanManual(int $noKunjungan, string $namaPasien): void
    {
        $this->noKunjunganManual = (string) $noKunjungan;
        $this->namaPasienManual = $namaPasien;
        $this->alasanManual = '';
        $this->dispatch('open-modal', name: self::NAMA_MODAL_MANUAL);
    }

    /** Hanya untuk jawaban BPJS yang tidak pasti; syarat & alasan minimal diperiksa BatalLayananBpjsRj. */
    #[Authorize('bridging.batal-layanan.batalkan')]
    public function simpanDibereskanManual(): void
    {
        if ($this->noKunjunganManual === '') {
            return;
        }
        try {
            $hasilManual = app(BatalLayananBpjsRj::class)->tandaiDibereskan($this->noKunjunganManual, $this->alasanManual);
        } catch (\Throwable $exception) {
            report($exception);
            $hasilManual = HasilKirim::gagalSementara('Belum tersimpan. Coba lagi.');
        }
        $this->dispatch('toast', type: $hasilManual->tipe, message: "BPJS: {$hasilManual->pesan}");
        // Gagal sementara = tersimpan tapi masih ada langkah lain yang belum beres; keadaannya tampil di daftar.
        if ($hasilManual->berhasil || $hasilManual->bolehDiulang) {
            $this->dispatch('close-modal', name: self::NAMA_MODAL_MANUAL);
        }
    }

    /* ---------------------------------- isi daftar ---------------------------------- */

    /** Lengkapi satu baris halaman aktif dari JSON kunjungan: waktu Batal Layanan, No. Encounter, hasil BPJS, dan tombolnya. */
    private function lengkapiKeadaanKunjungan(object $row): object
    {
        try {
            $dataKunjungan = DaftarLangkahKirim::sumberData('RJ')->baca((string) $row->no_kunjungan);
        } catch (\Throwable) {
            $dataKunjungan = [];
        }
        $nodeSatuSehat = (array) ($dataKunjungan['satusehat'] ?? []);
        $waktuBatalLayanan = TaskIdAntrean::waktuTask99($dataKunjungan);

        $row->sudah_batal_layanan = $waktuBatalLayanan !== '';
        $row->satu_sehat_beres = (int) $row->satu_sehat_beres === 1;
        $row->perlu_pilih_layanan = $row->sudah_batal_layanan && !$row->satu_sehat_beres && LayananTerkirim::layananBelumBeres($nodeSatuSehat) !== [];
        $row->belum_dikirim = ($nodeSatuSehat['encounterId'] ?? '') === '';
        $row->keadaan = $row->sudah_batal_layanan ? ($row->pesan ?: "Batal Layanan tercatat {$waktuBatalLayanan}, belum diproses.") : 'Batal di kasir, belum Batal Layanan.';

        $row->bpjs_beres = $row->status_batal_bpjs === StatusKirimSatuSehat::BERHASIL;
        $row->bpjs_boleh_manual = $row->sudah_batal_layanan && !$row->bpjs_beres && BatalLayananBpjsRj::bolehDitandaiManual($dataKunjungan);
        $row->bpjs_per_langkah = BatalLayananBpjsRj::hasilTersimpan($dataKunjungan);
        $row->keadaan_bpjs = match (true) {
            !$row->sudah_batal_layanan => 'Belum Batal Layanan.',
            $row->status_batal_bpjs === null => 'Belum diproses. Klik Batal Layanan.',
            default => (string) $row->pesan_batal_bpjs,
        };
        $row->pesan_konfirmasi = "Batal Layanan {$row->reg_name} (RJ {$row->no_kunjungan})? Data yang sudah terkirim ke BPJS dan SATUSEHAT dibatalkan. "
            . 'TIDAK bisa dikembalikan, juga dari kasir. Yang sudah beres tidak dikirim ulang.';

        return $row;
    }

    private function tabelTerpasang(): bool
    {
        try {
            return (int) DB::selectOne("SELECT COUNT(*) AS jumlah FROM user_tables WHERE table_name = 'SKTXN_SATUSEHAT_KIRIMS'")->jumlah > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    public function with(): array
    {
        $dataKunjunganDibuka = $this->dataKunjunganDibuka();
        $layananPerKunci = LayananTerkirim::daftar((array) ($dataKunjunganDibuka['satusehat'] ?? []));
        $jumlahBelumDibatalkan = 0;
        foreach ($layananPerKunci as $layanan) {
            $jumlahBelumDibatalkan += $layanan['bisaDibatalkan'] && $layanan['dibatalkanPada'] === '' ? 1 : 0;
        }

        $dataModal = [
            'kartuLayananList' => $this->susunKartuLayanan($layananPerKunci),
            'encounterIdDibuka' => (string) ($dataKunjunganDibuka['satusehat']['encounterId'] ?? ''),
            'jumlahBelumDibatalkan' => $jumlahBelumDibatalkan,
            'waktuBatalKunjungan' => TaskIdAntrean::waktuTask99($dataKunjunganDibuka),
            'transaksiSudahBatal' => ($dataKunjunganDibuka['rjStatus'] ?? '') === 'F',
        ];
        if (!$this->tabelTerpasang()) {
            return $dataModal + ['tabelAda' => false, 'rows' => collect()];
        }

        // SATUSEHAT beres = Encounter sudah dibatalkan / memang tidak pernah dikirim, dan layanan lainnya selesai (baris
        // batal-layanan BERHASIL atau tidak ada). Tanpa baris Encounter: beres hanya bila tercatat "belum pernah dikirim".
        // Encounter yang dibatalkan sebelum menu ini ada ("(Task 99)") belum beres: layanan lainnya belum pernah dibereskan.
        $berhasil = StatusKirimSatuSehat::BERHASIL;
        $dilewati = StatusKirimSatuSehat::DILEWATI;
        $sqlSatuSehatBeres = "CASE WHEN enc.jalur IS NULL AND bl.status_kirim = '{$berhasil}' THEN 1
                WHEN enc.status_kirim IN ('{$berhasil}', '{$dilewati}') AND enc.pesan LIKE '%(Batal Layanan)%'
                    AND (bl.jalur IS NULL OR bl.status_kirim = '{$berhasil}') THEN 1
                ELSE 0 END";
        [$awalKunjungan, $akhirKunjungan] = $this->rentangTanggalKunjungan();

        // Patokan daftar = transaksi berstatus Batal di kasir, langsung dari tabel transaksi (keputusan user 2026-12-30):
        // yang belum pernah dikirim pun tetap tampil. Catatan kirim hanya menentukan sudah / belum selesai.
        $gabungCatatan = fn(string $alias, string $langkah) => fn($join) => $join->on("{$alias}.no_kunjungan", '=', 'rh.rj_no')
            ->where("{$alias}.jalur", '=', 'RJ')->where("{$alias}.langkah", '=', $langkah);
        $query = DB::table('sktxn_rjhdrs as rh')
            ->leftJoin(StatusKirimSatuSehat::TABEL . ' as bl', $gabungCatatan('bl', LangkahBatalLayanan::NAMA))
            ->leftJoin(StatusKirimSatuSehat::TABEL . ' as enc', $gabungCatatan('enc', 'encounter'))
            ->leftJoin(StatusKirimSatuSehat::TABEL . ' as bp', $gabungCatatan('bp', StatusKirimSatuSehat::BATAL_BPJS))
            ->leftJoin('skmst_pasiens as ps', 'ps.reg_no', '=', 'rh.reg_no')
            ->leftJoin('skmst_polis as pl', 'pl.poli_id', '=', 'rh.poli_id')
            ->select('rh.rj_no as no_kunjungan', 'rh.reg_no', 'ps.reg_name', 'ps.sex', 'ps.address', 'pl.poli_desc',
                DB::raw('COALESCE(bl.pesan, enc.pesan) as pesan'),
                DB::raw('COALESCE(bl.user_name, enc.user_name, bp.user_name) as user_name'),
                DB::raw("{$sqlSatuSehatBeres} as satu_sehat_beres"),
                'bp.status_kirim as status_batal_bpjs', 'bp.pesan as pesan_batal_bpjs',
                DB::raw("to_char(ps.birth_date,'dd/mm/yyyy') as birth_date"),
                DB::raw("to_char(COALESCE(bl.waktu_terakhir, enc.waktu_terakhir, bp.waktu_terakhir), 'DD/MM/YYYY HH24:MI') as waktu_terakhir_str"),
                DB::raw("to_char(rh.rj_date, 'DD/MM/YYYY HH24:MI') as tgl_kunjungan_str"))
            ->where('rh.rj_status', 'F')
            ->whereRaw("rh.rj_date >= to_date(?, 'YYYY-MM-DD')", [$awalKunjungan->format('Y-m-d')])
            ->whereRaw("rh.rj_date < to_date(?, 'YYYY-MM-DD')", [$akhirKunjungan->format('Y-m-d')])
            // Selesai = SATUSEHAT beres DAN BPJS beres. Tiap Batal Layanan menulis baris BPJS, jadi tanpa baris = belum diproses.
            ->whereRaw("CASE WHEN ({$sqlSatuSehatBeres}) = 1 AND bp.status_kirim = '{$berhasil}' THEN 1 ELSE 0 END = ?", [$this->filterStatus === 'selesai' ? 1 : 0]);

        if (filled(trim($this->searchKeyword))) {
            $keyword = '%' . mb_strtoupper(trim($this->searchKeyword)) . '%';
            $query->where(function ($subQuery) use ($keyword) {
                $subQuery->whereRaw('UPPER(ps.reg_name) LIKE ?', [$keyword])
                    ->orWhereRaw('UPPER(rh.reg_no) LIKE ?', [$keyword])
                    ->orWhereRaw('TO_CHAR(rh.rj_no) LIKE ?', [$keyword]);
            });
        }

        return $dataModal + [
            'tabelAda' => true,
            'rows' => $query->orderByDesc('rh.rj_date')->orderByDesc('rh.rj_no')->paginate(25)->through(fn(object $row) => $this->lengkapiKeadaanKunjungan($row)),
        ];
    }
};
?>

<div>
    <x-page-title title="Batal Layanan"
        subtitle="Kunjungan yang sudah Batal di kasir. Selesai = data di BPJS (PCare & antrean) dan SATUSEHAT sudah beres." />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-surface-soft dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-2 pb-6">

            {{-- TOOLBAR --}}
            <div class="flex flex-wrap items-end gap-3">
                <div class="w-full sm:flex-1 sm:min-w-[12rem]">
                    <x-input-label value="Pencarian" />
                    <x-text-input wire:model.live.debounce.300ms="searchKeyword" class="block w-full mt-1" placeholder="Cari Nama / No RM / No Kunjungan..." />
                </div>
                {{-- MODE: Harian / Bulanan — satu hari / satu bulan --}}
                <div class="w-full sm:w-auto">
                    <x-input-label value="Mode" />
                    <div class="inline-flex mt-1 overflow-hidden border border-gray-300 rounded-lg dark:border-gray-600">
                        <button type="button" wire:click="$set('filterMode', 'harian')"
                            class="px-3 py-1.5 text-xs font-medium transition-colors
                                {{ $filterMode === 'harian' ? 'bg-brand text-white dark:bg-brand-lime dark:text-gray-900' : 'bg-canvas text-muted hover:bg-surface-soft dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700' }}">
                            Harian
                        </button>
                        <button type="button" wire:click="$set('filterMode', 'bulanan')"
                            class="px-3 py-1.5 text-xs font-medium transition-colors border-l border-gray-300 dark:border-gray-600
                                {{ $filterMode === 'bulanan' ? 'bg-brand text-white dark:bg-brand-lime dark:text-gray-900' : 'bg-canvas text-muted hover:bg-surface-soft dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700' }}">
                            Bulanan
                        </button>
                    </div>
                </div>

                {{-- TANGGAL / BULAN kunjungan --}}
                @if ($filterMode === 'bulanan')
                    <div class="w-full sm:w-auto">
                        <x-input-label value="Bulan Kunjungan" />
                        <div class="relative mt-1">
                            <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none">
                                <svg class="w-4 h-4 text-body" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            </div>
                            <x-text-input type="text" wire:model.live.debounce.500ms="filterBulan" placeholder="mm/yyyy" maxlength="7" class="block w-full pl-10 sm:w-36" />
                        </div>
                    </div>
                @else
                    <div class="w-full sm:w-auto">
                        <x-input-label value="Tanggal Kunjungan" />
                        <div class="relative mt-1">
                            <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none">
                                <svg class="w-4 h-4 text-body" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            </div>
                            <x-text-input type="text" wire:model.live.debounce.500ms="filterTanggal" placeholder="dd/mm/yyyy" maxlength="10" class="block w-full pl-10 sm:w-40" />
                        </div>
                    </div>
                @endif

                <div class="w-full sm:w-72">
                    <x-input-label value="Status" />
                    <x-select-input wire:model.live="filterStatus" class="w-full mt-1">
                        <option value="menunggu">Belum selesai</option>
                        <option value="selesai">Sudah selesai</option>
                    </x-select-input>
                </div>
                <x-toolbar-refresh-reset :label="null" />
            </div>

            {{-- DAFTAR KUNJUNGAN --}}
            @if (!$tabelAda)
                <x-pesan-kosong class="mt-4" pesan="Tabel catatan kirim belum terpasang.">Jalankan skrip upgrade_siklik_php82.sql di database.</x-pesan-kosong>
            @else
            <div class="flex flex-col flex-1 min-h-0 mt-4 border shadow-sm bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                <div class="flex-1 min-h-0 overflow-x-auto overflow-y-auto rounded-t-2xl">
                    <table class="w-full min-w-[900px] text-sm">
                        <thead class="sticky top-0 z-10 [&_th]:bg-surface-card dark:[&_th]:bg-gray-800">
                            <tr class="text-xs font-semibold tracking-wide text-left uppercase text-muted dark:text-gray-300">
                                <th class="px-4 py-3">Pasien</th>
                                <th class="px-4 py-3">Kunjungan</th>
                                <th class="px-4 py-3">Keadaan</th>
                                <th class="px-4 py-3">Terakhir</th>
                                <th class="px-4 py-3 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-hairline dark:divide-gray-700">
                            @forelse ($rows as $row)
                                <tr wire:key="batal-layanan-{{ $row->no_kunjungan }}">
                                    <td class="px-4 py-3 align-top">
                                        <x-list.identitas-pasien :regNo="$row->reg_no" :nama="$row->reg_name" :sex="$row->sex" :tglLahir="$row->birth_date" :alamat="$row->address" />
                                    </td>
                                    <td class="px-4 py-3 align-top">
                                        <div class="font-semibold text-ink dark:text-gray-100">RJ {{ $row->no_kunjungan }}</div>
                                        <div class="text-body dark:text-gray-300">{{ $row->poli_desc ?? '-' }}</div>
                                        <div class="text-muted dark:text-gray-400">{{ $row->tgl_kunjungan_str ?? '-' }}</div>
                                    </td>
                                    <td class="px-4 py-3 align-top text-body dark:text-gray-300">
                                        <div><span class="font-semibold">SATUSEHAT:</span> {{ $row->keadaan }}</div>
                                        @if ($row->belum_dikirim)
                                            <div class="mt-1 font-medium text-red-700 dark:text-red-400">Belum pernah dikirim ke SATUSEHAT (tidak ada No. Encounter).</div>
                                        @endif
                                        <div class="mt-2"><span class="font-semibold">BPJS:</span>
                                            @if ($row->bpjs_per_langkah === [])
                                                {{ $row->keadaan_bpjs }}
                                            @endif
                                        </div>
                                        @foreach ($row->bpjs_per_langkah as $namaLangkah => $hasilLangkah)
                                            <div @class(['mt-0.5 break-words', 'font-medium text-red-700 dark:text-red-400' => empty($hasilLangkah['beres'])])>
                                                {{ BatalLayananBpjsRj::LABEL_LANGKAH[$namaLangkah] }}: {{ $hasilLangkah['pesan'] ?? '-' }}
                                            </div>
                                        @endforeach
                                    </td>
                                    <td class="px-4 py-3 align-top text-muted dark:text-gray-400">
                                        <div>{{ $row->waktu_terakhir_str ?? '-' }}</div>
                                        @if ($row->waktu_terakhir_str)
                                            <div>{{ $row->user_name ?? 'Otomatis' }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-center align-top">
                                        <div class="flex flex-col items-center gap-1">
                                            @if ($row->sudah_batal_layanan && $row->satu_sehat_beres && !$row->belum_dikirim)
                                                <x-secondary-button type="button" wire:click="buka({{ (int) $row->no_kunjungan }}, {{ \Illuminate\Support\Js::from((string) $row->reg_name) }})"><x-ikon nama="lihat" /> Lihat</x-secondary-button>
                                            @elseif ($row->perlu_pilih_layanan)
                                                <x-danger-button type="button" wire:click="buka({{ (int) $row->no_kunjungan }}, {{ \Illuminate\Support\Js::from((string) $row->reg_name) }})"><x-ikon nama="lihat" /> Pilih Layanan</x-danger-button>
                                            @endif
                                            @can('bridging.batal-layanan.batalkan')
                                                {{-- Belum Batal Layanan, atau perlu diulang. Dialognya ada di host task-id-99 di bawah. --}}
                                                @if (!$row->sudah_batal_layanan || !$row->bpjs_beres || (!$row->satu_sehat_beres && !$row->perlu_pilih_layanan))
                                                    <x-danger-button type="button" x-on:click="$dispatch('batal-layanan-konfirmasi-rj', { no: {{ (int) $row->no_kunjungan }}, pesan: {{ \Illuminate\Support\Js::from($row->pesan_konfirmasi) }} })"><x-ikon nama="batalkan" /> Batal Layanan</x-danger-button>
                                                @endif
                                                @if ($row->bpjs_boleh_manual)
                                                    <x-secondary-button type="button" wire:click="bukaDibereskanManual({{ (int) $row->no_kunjungan }}, {{ \Illuminate\Support\Js::from((string) $row->reg_name) }})"><x-ikon nama="setujui" /> Sudah dibereskan di PCare web</x-secondary-button>
                                                @endif
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <x-baris-kosong :kolom="5" pesan="Tidak ada kunjungan pada pilihan ini." />
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-4 py-3 border-t border-hairline dark:border-gray-700">{{ $rows->links() }}</div>
            </div>
            @endif
        </div>
    </div>

    {{-- Host aksi Batal Layanan, sama dengan yang dipakai titik-3 Daftar RJ. --}}
    @can('bridging.batal-layanan.batalkan')
        <livewire:pages::transaksi.rj.task-id-pelayanan.task-id-99 wire:key="batal-layanan-task-id-99-rj" />
    @endcan

    {{-- SUDAH DIBERESKAN DI PCARE WEB --}}
    <x-modal name="batal-layanan-manual" size="lg" focusable>
        <h3 class="text-base font-semibold text-ink dark:text-gray-100">Sudah dibereskan di PCare web</h3>
        <p class="mt-1 text-sm text-body dark:text-gray-300">
            RJ {{ $noKunjunganManual }} · {{ $namaPasienManual }}. Pakai hanya bila datanya sudah Anda periksa dan bereskan sendiri di PCare web.
            SIKLIK tidak mengirim apa pun ke BPJS untuk langkah yang ditandai.
        </p>
        <div class="mt-4">
            <x-input-label value="Alasan (wajib, minimal 10 huruf)" />
            <x-textarea wire:model="alasanManual" rows="3" maxlength="200" class="mt-1" placeholder="Contoh: kunjungan sudah dihapus lewat PCare web pukul 10.15" />
        </div>
        <div class="flex items-center justify-end gap-2 mt-4">
            <x-secondary-button type="button" x-on:click="$dispatch('close-modal', { name: 'batal-layanan-manual' })"><x-ikon nama="batal" /> Batal</x-secondary-button>
            <x-danger-button type="button" wire:click="simpanDibereskanManual" wire:loading.attr="disabled" wire:target="simpanDibereskanManual"><x-ikon nama="setujui" /> Tandai beres</x-danger-button>
        </div>
    </x-modal>

    {{-- RINCIAN LAYANAN — bingkai baku Modul Dokumen: header · display pasien · isi · footer --}}
    <x-modal name="batal-layanan" size="full" height="full">
        {{-- Bingkai & kartu = Cek di SATUSEHAT (cek-satu-sehat): kiri periode pemeriksaan, kanan display pasien + kartu per bagian. --}}
        <div class="flex flex-col min-h-full" x-data="{ detailTeknis: false }">
            <x-modul-dokumen.header judul="Batal Layanan SATUSEHAT" ikon="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"
                jalur="RJ" namaModal="batal-layanan">
                RJ {{ $noKunjunganDibuka }} · {{ $namaPasienDibuka }} · dibatalkan {{ $waktuBatalKunjungan ?: '-' }}
                <x-slot:badge>
                    @if ($jumlahBelumDibatalkan > 0)
                        <x-badge class="shrink-0 whitespace-nowrap" variant="warning">{{ count($kunciLayananDipilihList) }} dari {{ $jumlahBelumDibatalkan }} dipilih</x-badge>
                    @endif
                </x-slot:badge>
            </x-modul-dokumen.header>

            <div class="grid items-start flex-1 grid-cols-1 gap-4 px-4 py-3 bg-surface-soft lg:grid-cols-[18rem_minmax(0,1fr)] dark:bg-gray-950/20">
                {{-- KIRI: periode pemeriksaan --}}
                <div class="flex flex-col border rounded-2xl border-hairline bg-surface-elevated lg:sticky lg:top-3 dark:bg-gray-800/60 dark:border-gray-700">
                    <div class="flex items-center justify-between gap-2 px-4 py-2 border-b border-hairline dark:border-gray-700">
                        <span class="text-sm font-semibold text-ink dark:text-gray-100">Periode pemeriksaan</span>
                        <x-toolbar-refresh-reset refreshAction="muatRiwayat" resetAction="">
                            <button type="button" x-on:click="detailTeknis = !detailTeknis" title="Detail teknis (jam, status, diperbarui, id resource)"
                                :class="detailTeknis ? 'bg-blue-50 dark:bg-blue-900/20' : ''"
                                class="inline-flex items-center px-2.5 py-2.5 text-sm font-medium text-gray-600 transition-colors duration-150 hover:bg-gray-100 focus:outline-none dark:text-gray-300 dark:hover:bg-gray-800">
                                <span class="sr-only">Detail teknis</span>
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4" />
                                </svg>
                            </button>
                        </x-toolbar-refresh-reset>
                    </div>
                    <div class="p-3 space-y-3">
                        <div wire:loading wire:target="muatRiwayat" class="text-sm text-muted dark:text-gray-400">Membaca isi dari SATUSEHAT...</div>
                        @if ($riwayatSatuSehat !== [])
                            @php $encounterSatuSehat = $riwayatSatuSehat['encounter']; @endphp
                            <div class="flex items-center gap-2 text-sm font-semibold text-ink dark:text-gray-100">
                                <span class="w-2.5 h-2.5 rounded-full bg-brand-green dark:bg-brand-lime"></span> {{ $encounterSatuSehat['tanggal'] }}
                            </div>
                        @endif
                        <div class="p-3 border rounded-xl border-brand-lime/40 bg-brand-lime/10 dark:bg-brand-lime/5">
                            <x-badge variant="brand">Rawat Jalan</x-badge>
                            <div class="mt-2 text-sm text-ink dark:text-gray-100">{{ config('satusehat.organization_name') }}</div>
                        </div>
                        @if ($riwayatSatuSehat !== [])
                            <dl class="space-y-2 text-sm text-body dark:text-gray-300">
                                <div class="flex justify-between gap-2"><dt class="text-muted dark:text-gray-400">Status</dt><dd class="font-semibold">{{ $encounterSatuSehat['status'] }}</dd></div>
                                <div class="flex justify-between gap-2"><dt class="text-muted dark:text-gray-400">Mulai</dt><dd>{{ $encounterSatuSehat['mulai'] }}</dd></div>
                                <div class="flex justify-between gap-2"><dt class="text-muted dark:text-gray-400">Selesai</dt><dd>{{ $encounterSatuSehat['selesai'] }}</dd></div>
                                @foreach ($encounterSatuSehat['pesertaList'] as $pesertaEncounter)
                                    <div><dt class="text-muted dark:text-gray-400">Dokter</dt><dd>{{ $pesertaEncounter }}</dd></div>
                                @endforeach
                                @foreach ($encounterSatuSehat['lokasiList'] as $lokasiEncounter)
                                    <div><dt class="text-muted dark:text-gray-400">Lokasi</dt><dd>{{ $lokasiEncounter }}</dd></div>
                                @endforeach
                                @if ($encounterSatuSehat['caraKeluar'] !== '')
                                    <div><dt class="text-muted dark:text-gray-400">Cara keluar</dt><dd>{{ $encounterSatuSehat['caraKeluar'] }}</dd></div>
                                @endif
                                <div class="flex justify-between gap-2"><dt class="text-muted dark:text-gray-400">Diagnosa terkait</dt><dd>{{ $encounterSatuSehat['jumlahDiagnosa'] }}</dd></div>
                            </dl>
                        @endif
                        <div x-show="detailTeknis" x-cloak class="pt-2 space-y-1 text-xs border-t border-hairline dark:border-gray-700 text-muted dark:text-gray-400">
                            @if ($riwayatSatuSehat !== [])
                                <div>{{ implode(' → ', $encounterSatuSehat['riwayatStatusList']) ?: '-' }}</div>
                                <div class="font-mono">diperbarui {{ $encounterSatuSehat['diperbarui'] }}</div>
                            @endif
                            <div class="font-mono break-all">Encounter/{{ $encounterIdDibuka ?: '-' }}</div>
                        </div>
                    </div>
                </div>

                {{-- KANAN: display pasien · peringatan · kartu per bagian --}}
                <div class="min-w-0 space-y-4">
                @if ($noKunjunganDibuka !== '')
                    <livewire:pages::transaksi.rj.display-pasien-rj.display-pasien-rj :rjNo="$noKunjunganDibuka" wire:key="batal-layanan-display-pasien-rj-{{ $noKunjunganDibuka }}" />

                    @if (!$transaksiSudahBatal)
                        <div class="p-3 text-sm rounded-lg bg-warning-tint text-warning-deep dark:bg-amber-900/30 dark:text-amber-200">
                            Transaksi kunjungan ini belum berstatus Batal. Batalkan dulu di kasir, baru layanannya bisa dibatalkan di sini.
                        </div>
                    @endif
                @endif

                @if ($galatPencarianList !== [])
                    <div class="p-3 text-sm rounded-lg bg-warning-tint text-warning-deep dark:bg-amber-900/30 dark:text-amber-200">
                        <div class="font-semibold">Pencarian belum lengkap:</div>
                        @foreach ($galatPencarianList as $galatPencarian)
                            <div>{{ $galatPencarian }}</div>
                        @endforeach
                    </div>
                @endif

                @if ($pesanGalatRiwayat !== '')
                    <div class="p-3 text-sm rounded-lg bg-warning-tint text-warning-deep dark:bg-amber-900/30 dark:text-amber-200">
                        {{ $pesanGalatRiwayat }} Daftar di bawah memakai catatan SIKLIK.
                    </div>
                @elseif (($riwayatSatuSehat['galatList'] ?? []) !== [])
                    <div class="p-3 text-xs border rounded-xl border-amber-200 bg-amber-50 text-warning-deep dark:bg-amber-900/20 dark:border-amber-800 dark:text-amber-200">
                        Sebagian isi tidak terbaca dari SATUSEHAT (layanannya tetap tampil dari catatan SIKLIK):
                        @foreach ($riwayatSatuSehat['galatList'] as $galatRiwayat)
                            <div class="font-mono">{{ $galatRiwayat }}</div>
                        @endforeach
                    </div>
                @endif

                <div class="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @forelse ($kartuLayananList as $kunciKartu => $kartuLayanan)
                        <x-modul-dokumen.kartu :judul="$kartuLayanan['judul']" :tampilTombol="false" :jumlah="$kartuLayanan['jumlah']" satuan="data"
                            wire:key="batal-layanan-kartu-{{ $noKunjunganDibuka }}-{{ $kunciKartu }}">
                            <div class="space-y-4">
                                @foreach ($kartuLayanan['kelompokList'] as $kelompokLayanan)
                                    <div wire:key="kelompok-{{ $kunciKartu }}-{{ md5($kelompokLayanan['waktu']) }}">
                                        <div class="divide-y divide-hairline dark:divide-gray-800">
                                            @foreach ($kelompokLayanan['barisList'] as $barisLayanan)
                                                <div wire:key="layanan-{{ $barisLayanan['kunciBaris'] }}" class="py-1.5 text-sm">
                                                    <div class="flex items-start justify-between gap-3">
                                                        <div class="min-w-0">
                                                            <div @class(['text-ink dark:text-gray-100' => $barisLayanan['statusBatal'] === '' && $barisLayanan['dibatalkanPada'] === '', 'line-through text-muted dark:text-gray-500' => $barisLayanan['statusBatal'] !== '' || $barisLayanan['dibatalkanPada'] !== ''])>
                                                                <span class="font-medium">{{ $barisLayanan['label'] }}</span>@if ($barisLayanan['nilai'] !== ''): <span class="font-semibold">{{ $barisLayanan['nilai'] }}</span>@endif
                                                            </div>
                                                            @if ($barisLayanan['keterangan'] !== '')
                                                                <div class="pl-2 mt-0.5 text-xs border-l-2 border-hairline text-muted dark:border-gray-700 dark:text-gray-400">{{ $barisLayanan['keterangan'] }}</div>
                                                            @endif
                                                        </div>
                                                        @if ($barisLayanan['kunciPilihan'] !== '')
                                                            <div class="shrink-0">
                                                                <x-toggle :current="$barisLayanan['dipilih'] ? '1' : '0'" trueValue="1" falseValue="0"
                                                                    wireClick="ubahPilihanLayanan('{{ $barisLayanan['kunciPilihan'] }}')">{{ $barisLayanan['dipilih'] ? 'Batalkan' : 'Biarkan' }}</x-toggle>
                                                            </div>
                                                        @endif
                                                    </div>
                                                    @if ($barisLayanan['dibatalkanPada'] !== '')
                                                        <x-badge class="mt-0.5" variant="danger">dibatalkan {{ $barisLayanan['dibatalkanPada'] }}</x-badge>
                                                    @elseif ($barisLayanan['statusBatal'] !== '')
                                                        <x-badge class="mt-0.5" variant="danger">dibatalkan ({{ $barisLayanan['statusBatal'] }})</x-badge>
                                                    @elseif ($barisLayanan['temuan'] || $barisLayanan['belumTercatat'])
                                                        <x-badge class="mt-0.5" variant="warning">Tidak tercatat di SIKLIK</x-badge>
                                                    @elseif ($barisLayanan['kunciPilihan'] === '')
                                                        <x-badge class="mt-0.5" variant="gray">Tidak bisa dibatalkan dari sini</x-badge>
                                                    @elseif ($barisLayanan['perluDilihat'])
                                                        <x-badge class="mt-0.5" variant="info">Riwayat pasien, periksa dulu</x-badge>
                                                    @endif
                                                    <div x-show="detailTeknis" x-cloak class="mt-0.5 font-mono text-[11px] text-muted dark:text-gray-500 break-all">{{ $barisLayanan['detail'] }}</div>
                                                </div>
                                            @endforeach
                                        </div>
                                        @if ($kelompokLayanan['waktu'] !== '')
                                            <div class="mt-1 text-xs text-right text-muted dark:text-gray-400">{{ $kelompokLayanan['waktu'] }}</div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </x-modul-dokumen.kartu>
                    @empty
                        <x-pesan-kosong class="md:col-span-2 xl:col-span-3" pesan="Tidak ada layanan terkirim yang tercatat di SIKLIK.">Tekan Cari layanan yang belum tercatat bila ragu, atau Batalkan untuk menandai kunjungan ini selesai.</x-pesan-kosong>
                    @endforelse
                </div>
                </div>
            </div>

            {{-- Markup = x-modul-dokumen.footer; ditulis di sini karena tombolnya bukan Simpan (Cari layanan yang belum tercatat + konfirmasi Batalkan). --}}
            <div class="sticky bottom-0 z-10 px-6 py-4 border-t bg-canvas border-hairline dark:bg-gray-900 dark:border-gray-700">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm text-muted dark:text-gray-400">
                        <span wire:loading.remove wire:target="batalkanLayananDipilih, lanjutkanPembatalan, cariDiSatuSehat">Toggle menyala = dibatalkan di SATUSEHAT. Mati = dibiarkan. Encounter dibatalkan otomatis paling akhir.</span>
                        <span wire:loading wire:target="batalkanLayananDipilih, lanjutkanPembatalan, cariDiSatuSehat">Sedang diproses, jangan tutup halaman ini...</span>
                    </p>
                    <div class="flex flex-wrap items-center justify-end gap-3">
                        <x-secondary-button type="button" x-on:click="$dispatch('close-modal', { name: 'batal-layanan' })"><x-ikon nama="batal" ukuran="w-5 h-5" /> Tutup</x-secondary-button>
                        @can('bridging.batal-layanan.batalkan')
                            <x-secondary-button type="button" wire:click="cariDiSatuSehat" wire:loading.attr="disabled" wire:target="cariDiSatuSehat, batalkanLayananDipilih, lanjutkanPembatalan"><x-ikon nama="cari" ukuran="w-5 h-5" /> Cari layanan yang belum tercatat</x-secondary-button>
                            @if ($transaksiSudahBatal && ($filterStatus !== 'selesai' || $jumlahBelumDibatalkan > 0))
                                <x-confirm-button variant="danger" action="batalkanLayananDipilih()" wireTarget="batalkanLayananDipilih, lanjutkanPembatalan, cariDiSatuSehat" title="Batal Layanan SATUSEHAT"
                                    message="Layanan yang toggle-nya menyala dibatalkan di SATUSEHAT dan tidak bisa dikembalikan. Yang mati dibiarkan. Setelah itu Encounter ikut dibatalkan."
                                    confirmText="Ya, batalkan"><x-ikon nama="batalkan" ukuran="w-5 h-5" /> Batalkan</x-confirm-button>
                            @endif
                        @endcan
                    </div>
                </div>
            </div>
        </div>
    </x-modal>
</div>
