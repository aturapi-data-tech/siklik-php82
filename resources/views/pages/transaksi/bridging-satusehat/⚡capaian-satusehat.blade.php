<?php

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Support\SatuSehatMonitor;
use App\Services\SatuSehat\AntreanSatuSehat;
use App\Services\SatuSehat\StatusKirimSatuSehat;
use App\Services\SatuSehat\Kirim\DaftarLangkahKirim;
use App\Services\SatuSehat\Kirim\KonteksKirim;
use Carbon\Carbon;

/*
 * CAPAIAN KIRIM (harian & bulanan) — tab di Bridging SATUSEHAT (port sirus, hanya Rawat Jalan).
 * Kolom = kelompok langkah model kirim (DaftarLangkahKirim::RJ); keadaannya dibaca per HALAMAN AKTIF — query
 * daftar tidak menyentuh CLOB. Rekap per resource (pemindaian CLOB sebulan) baru dihitung saat panelnya dibuka.
 * Skor capaian akreditasi RS (kelengkapan 40% + konsistensi 60%) milik sirus sengaja tidak dibawa: itu penilaian
 * rumah sakit, bukan klinik.
 */
new class extends Component {
    use WithPagination;

    /** harian | bulanan — bawaan harian (hari ini). */
    #[Url(as: 'mode', history: true)]
    public string $filterMode = 'harian';

    #[Url(as: 'tgl', history: true)]
    public string $filterTanggal = '';      // dd/mm/yyyy

    #[Url(as: 'bulan', history: true)]
    public string $filterBulan = '';        // mm/yyyy

    public string $searchKeyword = '';
    public bool $filterBelumSaja = false;

    /** Panel rekap per resource — pemindaian CLOB sebulan, hanya dihitung saat terbuka. */
    public bool $tampilRincian = false;
    public int $itemsPerPage = 25;

    public function mount(): void
    {
        $this->filterTanggal = $this->filterTanggal ?: Carbon::now()->format('d/m/Y');
        $this->filterBulan = $this->filterBulan ?: Carbon::now()->format('m/Y');
    }

    public function updating($name): void
    {
        if (in_array($name, ['filterMode', 'filterTanggal', 'filterBulan', 'searchKeyword', 'filterBelumSaja', 'itemsPerPage'], true)) {
            $this->resetPage();
        }
    }

    /**
     * Rentang tanggal kunjungan: harian = satu hari, bulanan = satu bulan (akhir eksklusif).
     * Isian tak valid / setengah diketik → hari ini / bulan ini.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function rentangTanggal(): array
    {
        if ($this->filterMode === 'bulanan') {
            $isianBulan = trim($this->filterBulan);
            $awalBulan = preg_match('#^(\d{1,2})/(\d{4})$#', $isianBulan, $bagianBulan) && (int) $bagianBulan[1] >= 1 && (int) $bagianBulan[1] <= 12
                ? Carbon::create((int) $bagianBulan[2], (int) $bagianBulan[1], 1)->startOfDay()
                : Carbon::now()->startOfMonth();

            return [$awalBulan, $awalBulan->copy()->addMonth()];
        }

        $isianTanggal = trim($this->filterTanggal);
        $awalHari = preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $isianTanggal, $bagianTanggal) && checkdate((int) $bagianTanggal[2], (int) $bagianTanggal[1], (int) $bagianTanggal[3])
            ? Carbon::create((int) $bagianTanggal[3], (int) $bagianTanggal[2], (int) $bagianTanggal[1])->startOfDay()
            : Carbon::now()->startOfDay();

        return [$awalHari, $awalHari->copy()->addDay()];
    }

    /** 'YYYY-MM' bulan yang memuat rentang — rincian per resource tetap per bulan (mode harian = bulan tanggal itu). */
    private function bulanIso(): string
    {
        return $this->rentangTanggal()[0]->format('Y-m');
    }

    public function rentangLabelBulan(): string
    {
        return $this->rentangTanggal()[0]->format('m/Y');
    }

    /** Rekap per resource bulan terpilih — hanya saat panel Rincian dibuka (pemindaian CLOB sebulan). */
    #[Computed]
    public function rekap(): ?array
    {
        return $this->tampilRincian ? SatuSehatMonitor::rekapBulan($this->bulanIso()) : null;
    }

    /**
     * Daftar kunjungan — kolom identitas ala Pelayanan RJ (identitas pasien, poli, dokter, klaim).
     * TANPA CLOB: keadaan kirim dibaca per halaman aktif di keadaanLangkah().
     */
    #[Computed]
    public function daftarKunjungan()
    {
        [$dari, $sampai] = $this->rentangTanggal();
        $query = DB::table('sktxn_rjhdrs as h')
            ->join('skmst_pasiens as p', 'p.reg_no', '=', 'h.reg_no')
            ->leftJoin('skmst_doctors as d', 'd.dr_id', '=', 'h.dr_id')
            ->leftJoin('skmst_klaimtypes as k', 'k.klaim_id', '=', 'h.klaim_id')
            ->leftJoin('skmst_polis as po', 'po.poli_id', '=', 'h.poli_id')
            ->select([
                'h.rj_no as no_kunjungan',
                DB::raw("to_char(h.rj_date,'dd/mm/yyyy hh24:mi') as tgl_display"),
                'h.reg_no', 'p.reg_name', 'p.sex', 'p.address', DB::raw("to_char(p.birth_date,'dd/mm/yyyy') as birth_date"),
                'd.dr_name', 'h.klaim_id', 'k.klaim_desc', 'k.klaim_status', 'po.poli_desc',
                DB::raw("NVL(h.rj_status, 'A') as status_kunjungan"),
            ])
            // Rentang (bukan to_char) supaya indeks tanggal kunjungan terpakai.
            ->whereRaw("h.rj_date >= TO_DATE(?, 'YYYY-MM-DD') AND h.rj_date < TO_DATE(?, 'YYYY-MM-DD')", [$dari->format('Y-m-d'), $sampai->format('Y-m-d')]);

        if (trim($this->searchKeyword) !== '') {
            $keyword = '%' . strtoupper(trim($this->searchKeyword)) . '%';
            $query->where(function ($subQuery) use ($keyword) {
                $subQuery->whereRaw('UPPER(p.reg_name) like ?', [$keyword])
                    ->orWhereRaw('UPPER(h.reg_no) like ?', [$keyword])
                    ->orWhereRaw('TO_CHAR(h.rj_no) like ?', [$keyword]);
            });
        }

        if ($this->filterBelumSaja) {
            // Satu-satunya filter yang membaca CLOB — hanya saat toggle dinyalakan.
            $query->whereRaw(SatuSehatMonitor::ekspresiTerkirim('encounter') . ' = 0');
        }

        return $query->orderByDesc('h.rj_date')->paginate($this->itemsPerPage);
    }

    public function resetFilters(): void
    {
        $this->reset(['searchKeyword', 'filterBelumSaja', 'tampilRincian']);
        $this->filterMode = 'harian';
        $this->filterTanggal = Carbon::now()->format('d/m/Y');
        $this->filterBulan = Carbon::now()->format('m/Y');
        $this->resetPage();
    }

    /**
     * No kunjungan pada tanggal terpilih yang Encounter-nya sudah ada tapi BELUM finished.
     * Batal (rj_status F) tidak ikut. Satu hari saja (Finish Harian) — INSTR atas CLOB tak dipakai untuk rentang besar.
     *
     * @return list<string>
     */
    private function kunjunganBelumFinish(): array
    {
        [$awalHari, $akhirHari] = $this->rentangTanggal();

        return DB::table('sktxn_rjhdrs')
            ->whereRaw("rj_date >= TO_DATE(?, 'YYYY-MM-DD') AND rj_date < TO_DATE(?, 'YYYY-MM-DD')", [$awalHari->format('Y-m-d'), $akhirHari->format('Y-m-d')])
            ->whereRaw("NVL(rj_status, 'A') <> 'F'")
            ->whereRaw("INSTR(datadaftarpolirj_json, '\"encounterId\":\"') > 0")
            ->whereRaw("INSTR(datadaftarpolirj_json, '\"encounterFinished\":true') = 0")
            ->orderBy('rj_no')
            ->pluck('rj_no')
            ->map(fn ($rjNo) => (string) $rjNo)
            ->all();
    }

    /** Kolom tabel = alur kirim RJ (DaftarLangkahKirim::RJ), dikelompokkan supaya muat selebar layar. Urutan = urutan pelayanan. */
    public const KELOMPOK_LANGKAH_RJ = [
        'kunjungan' => ['label' => 'Kunjungan', 'langkah' => ['encounter']],
        'anamnesa' => ['label' => 'Anamnesa', 'langkah' => ['chief-complaint', 'keluhan-penyerta', 'riwayat-penyakit', 'riwayat-keluarga', 'riwayat-pengobatan', 'riwayat-perjalanan', 'allergy']],
        'pemeriksaan' => ['label' => 'Pemeriksaan', 'langkah' => ['observation', 'head-to-toe', 'nyeri-kesadaran', 'penilaian', 'status-psikologis']],
        'diagnosa' => ['label' => 'Diagnosa', 'langkah' => ['condition']],
        'tindakan' => ['label' => 'Tindakan', 'langkah' => ['procedure']],
        'laborat' => ['label' => 'Laborat', 'langkah' => ['lab']],
        'radiologi' => ['label' => 'Radiologi', 'langkah' => ['radiologi']],
        'asesmen' => ['label' => 'Asesmen & Rencana', 'langkah' => ['clinical-impression', 'prognosis', 'rencana-rawat', 'rencana-tindak-lanjut', 'kondisi-pulang']],
        'resep' => ['label' => 'Resep', 'langkah' => ['medication-request']],
        'telaah' => ['label' => 'Telaah Resep', 'langkah' => ['telaah-resep']],
        'obat' => ['label' => 'Obat Diserahkan', 'langkah' => ['medication-dispense']],
        'finish' => ['label' => 'Finish', 'langkah' => ['encounter-selesai']],
        'resume' => ['label' => 'Resume', 'langkah' => ['resume-medis']],
    ];

    private function kunciCacheBelumFinish(): string
    {
        return 'satusehat-capaian:belum-finish:' . $this->rentangTanggal()[0]->format('Y-m-d');
    }

    /**
     * Keadaan tiap langkah untuk kunjungan di HALAMAN AKTIF saja (CLOB dibaca per halaman, bukan sebulan):
     * terkirim = keadaan() langkah (sumber yang sama dengan kartu modal); terkirim tapi isi EMR berubah sesudahnya
     * (LangkahKirim::periksaPerubahan, tanpa mengirim) = perluUpdate; selain itu status terakhir di
     * sktxn_satusehat_kirims (gagal/menunggu/dilewati), sisanya belum.
     *
     * @return array<string, array<string, array{status: string, judul: string, pesan: string}>>
     */
    #[Computed]
    public function keadaanLangkah(): array
    {
        $rjNoList = collect($this->daftarKunjungan->items())->map(fn ($row) => (string) $row->no_kunjungan)->all();
        if ($rjNoList === []) {
            return [];
        }

        $statusTercatat = [];
        foreach (DB::table(StatusKirimSatuSehat::TABEL)->where('jalur', 'RJ')->whereIn('no_kunjungan', array_map('intval', $rjNoList))
            ->get(['no_kunjungan', 'langkah', 'status_kirim', 'pesan']) as $row) {
            $statusTercatat[(string) $row->no_kunjungan][$row->langkah] = $row;
        }

        $sumberData = DaftarLangkahKirim::sumberData('RJ');
        $langkahPerNama = [];
        foreach (array_keys(DaftarLangkahKirim::RJ) as $namaLangkah) {
            $langkahPerNama[$namaLangkah] = DaftarLangkahKirim::buat('RJ', $namaLangkah);
        }

        $keadaanPerKunjungan = [];
        foreach ($rjNoList as $rjNo) {
            try {
                $dataKunjungan = $sumberData->baca($rjNo);
            } catch (\Throwable) {
                continue;   // JSON rusak/tak terbaca: sel tampil "–", jangan jatuhkan halaman
            }
            foreach ($langkahPerNama as $namaLangkah => $langkah) {
                $terkirim = false;
                $perubahan = null;
                try {
                    $konteks = new KonteksKirim($rjNo, $dataKunjungan, $sumberData, $langkah->keyMilik());
                    $keadaanKartu = $langkah->keadaan($konteks);
                    $terkirim = $keadaanKartu->terkirim;
                    $perubahan = $keadaanKartu->perluUpdate
                        ? ['jumlah' => 1, 'teks' => $keadaanKartu->teksBadge]   // mis. Encounter perlu dibatalkan (Task 99)
                        : ($terkirim ? $langkah->periksaPerubahan($konteks) : null);
                } catch (\Throwable) {
                }
                $tercatat = $statusTercatat[$rjNo][$namaLangkah] ?? null;
                $status = match (true) {
                    $terkirim && ($perubahan['jumlah'] ?? 0) > 0 => 'perluUpdate',
                    $terkirim => 'terkirim',
                    $tercatat?->status_kirim === StatusKirimSatuSehat::GAGAL => 'gagal',
                    $tercatat?->status_kirim === StatusKirimSatuSehat::MENUNGGU => 'menunggu',
                    $tercatat?->status_kirim === StatusKirimSatuSehat::DILEWATI => 'dilewati',
                    default => 'belum',
                };
                $keadaanPerKunjungan[$rjNo][$namaLangkah] = [
                    'status' => $status,
                    'judul' => $langkah->judul(),
                    'pesan' => match ($status) {
                        'terkirim' => '',
                        'perluUpdate' => (string) $perubahan['teks'],
                        default => (string) ($tercatat->pesan ?? ''),
                    },
                ];
            }
        }

        return $keadaanPerKunjungan;
    }

    /**
     * Ringkas satu sel kelompok: jumlah selesai (terkirim + dilewati) dari total, warna = status terburuk.
     *
     * @return array{selesai: int, total: int, nada: string, rincian: string}
     */
    public function ringkasKelompok(string $rjNo, array $daftarLangkah): array
    {
        $keadaanKunjungan = $this->keadaanLangkah[$rjNo] ?? [];
        $hitungPerStatus = ['terkirim' => 0, 'perluUpdate' => 0, 'dilewati' => 0, 'gagal' => 0, 'menunggu' => 0, 'belum' => 0];
        $rincianList = [];
        foreach ($daftarLangkah as $namaLangkah) {
            $keadaan = $keadaanKunjungan[$namaLangkah] ?? ['status' => 'belum', 'judul' => $namaLangkah, 'pesan' => ''];
            $hitungPerStatus[$keadaan['status']]++;
            $namaStatus = $keadaan['status'] === 'perluUpdate' ? 'Perlu update' : ucfirst($keadaan['status']);
            $rincianList[] = $keadaan['judul'] . ': ' . $namaStatus . ($keadaan['pesan'] !== '' ? ' — ' . mb_substr($keadaan['pesan'], 0, 120) : '');
        }
        // Perlu update = sudah terkirim (dihitung selesai), tapi selnya diwarnai oranye supaya terlihat.
        $selesai = $hitungPerStatus['terkirim'] + $hitungPerStatus['perluUpdate'] + $hitungPerStatus['dilewati'];

        return [
            'selesai' => $selesai,
            'total' => count($daftarLangkah),
            'nada' => match (true) {
                $hitungPerStatus['gagal'] > 0 => 'gagal',
                $hitungPerStatus['perluUpdate'] > 0 => 'perluUpdate',
                $hitungPerStatus['menunggu'] > 0 => 'menunggu',
                $selesai === count($daftarLangkah) && $hitungPerStatus['terkirim'] > 0 => 'terkirim',
                $selesai === count($daftarLangkah) => 'dilewati',
                $selesai > 0 => 'sebagian',
                default => 'belum',
            },
            'rincian' => implode("\n", $rincianList),
        ];
    }

    #[Computed]
    public function jumlahBelumFinish(): int
    {
        if ($this->filterMode !== 'harian') {
            return 0;
        }

        // Label tombol saja — INSTR atas CLOB sehari (±0,5 detik) tak perlu diulang tiap ketik/pindah halaman.
        // Daftar sebenarnya dihitung ulang saat Finish Harian dijalankan.
        return Cache::remember($this->kunciCacheBelumFinish(), now()->addMinutes(2),
            fn () => count($this->kunjunganBelumFinish()));
    }

    /**
     * FINISH HARIAN — tiap kunjungan ditaruh ke antrean sebagai langkah encounter-selesai. Jam selesai = TaskId 7 →
     * TaskId 5 → jam kunjungan (EncounterSelesaiRj); rujukan RBKP yang belum terbit ditahan. Hasil per pasien di tab
     * Status Kirim. Manual per hari, bukan otomatis (sama dengan sirus).
     */
    #[Authorize('satusehat.kirim')]
    public function finishHarian(): void
    {
        if ($this->filterMode !== 'harian') {
            $this->dispatch('toast', type: 'warning', message: 'Finish harian hanya untuk mode Harian.');

            return;
        }
        if (!config('satusehat.antrean')) {
            $this->dispatch('toast', type: 'error', message: 'Antrean SATUSEHAT belum dinyalakan (SATUSEHAT_ANTREAN) — Finish harian butuh antrean. Finish lewat kartu per pasien.');

            return;
        }

        $rjNoList = $this->kunjunganBelumFinish();
        if ($rjNoList === []) {
            $this->dispatch('toast', type: 'info', message: 'Tidak ada kunjungan yang perlu di-Finish pada tanggal ini.');

            return;
        }

        $jumlahDitaruh = 0;
        foreach ($rjNoList as $rjNo) {
            if (!AntreanSatuSehat::jadwalkanKirimRj($rjNo, 'encounter-selesai')) {
                $this->dispatch('toast', type: 'error', message: "Antrean tidak terjangkau setelah {$jumlahDitaruh} kunjungan — sisanya belum ditaruh. Coba lagi nanti.");

                return;
            }
            $jumlahDitaruh++;
        }

        Cache::forget($this->kunciCacheBelumFinish());
        unset($this->jumlahBelumFinish);
        $this->dispatch('toast', type: 'success', message: "{$jumlahDitaruh} kunjungan ditaruh ke antrean Finish. Hasilnya di tab Status Kirim (yang belum ada diagnosa akan tercatat gagal data).");
    }
};
?>

<div class="flex flex-col flex-1 min-h-0">
    {{-- TOOLBAR — pola Pelayanan RJ: cari (sisa ruang) · filter · aksi kanan --}}
    <div class="px-4 pt-2 pb-2 border-b bg-surface-soft border-hairline dark:bg-gray-900 dark:border-gray-700">
        <div class="flex flex-wrap items-end gap-3">
            <div class="w-full sm:flex-1 sm:min-w-[12rem]">
                <x-input-label value="Pencarian" class="sr-only" />
                <div class="relative mt-1">
                    <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none">
                        <svg class="w-4 h-4 text-body" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>
                    <x-text-input wire:model.live.debounce.300ms="searchKeyword" class="block w-full pl-10"
                        placeholder="Cari Nama / No RM / No Kunjungan..." />
                </div>
            </div>

            {{-- MODE: Harian / Bulanan — sama dengan tab Status Kirim --}}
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

            <div class="w-full sm:w-auto">
                <x-input-label :value="$filterMode === 'bulanan' ? 'Bulan' : 'Tanggal'" />
                <div class="relative mt-1">
                    <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none">
                        <svg class="w-4 h-4 text-body" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                    </div>
                    @if ($filterMode === 'bulanan')
                        <x-text-input type="text" wire:model.live.debounce.500ms="filterBulan" placeholder="mm/yyyy" maxlength="7" class="block w-full pl-10 sm:w-32" />
                    @else
                        <x-text-input type="text" wire:model.live.debounce.500ms="filterTanggal" placeholder="dd/mm/yyyy" maxlength="10" class="block w-full pl-10 sm:w-36" />
                    @endif
                </div>
            </div>

            <div class="w-full pb-2 sm:w-auto">
                <x-toggle wire:model.live="filterBelumSaja" :trueValue="true" :falseValue="false" label="Belum terkirim saja" />
            </div>

            <div class="flex items-center gap-2 ml-auto">
                @if ($filterMode === 'harian' && auth()->user()?->can('satusehat.kirim'))
                    <x-confirm-button variant="primary" action="finishHarian()"
                        title="Finish Encounter semua kunjungan RJ tanggal {{ $filterTanggal }}?"
                        message="{{ $this->jumlahBelumFinish }} kunjungan yang Encounter-nya sudah terkirim tapi belum finished ditaruh ke antrean. Jam selesai = TaskId 7 → TaskId 5 → jam kunjungan. Kunjungan yang belum lengkap (diagnosa belum ada, rujukan RBKP belum terbit) akan tercatat gagal data di tab Status Kirim. Finish yang sudah berangkat TIDAK bisa dibatalkan."
                        confirmText="Ya, Finish"
                        wire:key="finish-harian-{{ $filterTanggal }}">
                        <span class="inline-flex items-center gap-1.5">
                            <x-satu-sehat.ikon-tombol jenis="finish" />
                            Finish Harian ({{ $this->jumlahBelumFinish }})
                        </span>
                    </x-confirm-button>
                @endif
                <x-toolbar-refresh-reset :label="null" />
                <div class="w-20">
                    <x-select-input wire:model.live="itemsPerPage" class="text-sm" title="Per halaman">
                        <option value="25">25</option>
                        <option value="50">50</option>
                        <option value="100">100</option>
                    </x-select-input>
                </div>
            </div>
        </div>

    </div>

    {{-- REKAP PER RESOURCE — pola buka-tutup laporan (laporan-kunjungan-rj): bar ringkas + detail di bawahnya.
         Status buka di server (tampilRincian) karena rekap per resource = pemindaian CLOB, hanya dihitung saat dibuka. --}}
    <div class="mx-4 mt-3 border bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900 shrink-0">
        <button type="button" wire:click="$toggle('tampilRincian')" wire:loading.attr="disabled" wire:target="tampilRincian"
            class="flex items-center w-full gap-3 px-4 py-2 text-left transition-colors rounded-2xl
                   hover:bg-surface-soft dark:hover:bg-gray-800 focus:outline-none focus:ring-1 focus:ring-gray-300">
            <div class="flex-1 min-w-0">
                <div class="text-sm font-semibold text-body dark:text-gray-200">
                    {{ number_format($this->daftarKunjungan->total()) }} kunjungan
                </div>
                <div class="text-xs text-muted dark:text-gray-400">Rekap per resource sebulan — buka untuk menghitung</div>
            </div>
            <div class="hidden lg:flex items-center gap-x-3 text-xs text-muted dark:text-gray-400">
                @foreach ([
                    ['bg-emerald-500', 'Terkirim', 'Semua langkah di kelompok terkirim'],
                    ['bg-sky-500', 'Sebagian', 'Sebagian langkah selesai'],
                    ['bg-orange-500', 'Perlu update', 'EMR berubah sesudah terkirim'],
                    ['bg-amber-500', 'Antre', 'Menunggu dicoba ulang antrean'],
                    ['bg-red-500', 'Gagal', 'Ada langkah yang gagal'],
                    ['bg-gray-400', 'Dilewati', 'Data opsional kosong'],
                ] as [$warna, $label, $keterangan])
                    <span class="inline-flex items-center gap-1" title="{{ $keterangan }}"><span class="w-2 h-2 rounded-full {{ $warna }}"></span>{{ $label }}</span>
                @endforeach
            </div>
            <span class="hidden text-xs sm:inline text-muted dark:text-gray-400">
                <span wire:loading.remove wire:target="tampilRincian">{{ $tampilRincian ? 'Sembunyikan' : 'Lihat detail' }}</span>
                <span wire:loading wire:target="tampilRincian">Menghitung…</span>
            </span>
            <svg class="w-4 h-4 transition-transform duration-200 text-muted-soft shrink-0 {{ $tampilRincian ? 'rotate-180' : '' }}"
                fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
            </svg>
        </button>

        @if ($tampilRincian && $this->rekap !== null)
            <div class="px-4 pt-3 pb-4 border-t border-hairline dark:border-gray-700 overflow-y-auto max-h-[40vh]">
                <p class="mb-3 text-xs text-muted dark:text-gray-400">
                    Jumlah kunjungan bulan {{ $this->rentangLabelBulan() }} yang tiap resource-nya sudah pernah terkirim, dari {{ number_format($this->rekap['total']) }} kunjungan.
                </p>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
                    @foreach (SatuSehatMonitor::RESOURCE as $kunci => $meta)
                        @php $persen = round($this->rekap['terkirim'][$kunci] / max($this->rekap['total'], 1) * 100, 1); @endphp
                        <div class="px-3 py-2 border bg-canvas border-hairline rounded-xl dark:border-gray-700 dark:bg-gray-900">
                            <div class="text-xs truncate text-muted dark:text-gray-400" title="{{ $meta['fhir'] }}">{{ $meta['label'] }}</div>
                            <div class="font-semibold tabular-nums text-ink dark:text-gray-100">
                                {{ number_format($this->rekap['terkirim'][$kunci]) }}<span class="text-xs font-normal text-muted dark:text-gray-400"> / {{ number_format($this->rekap['total']) }}</span>
                            </div>
                            <div class="text-xs {{ $persen > 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-400' }}">{{ $persen }}%</div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    {{-- TABLE WRAPPER — pola Pelayanan RJ: kartu tinggi penuh, thead menempel, baris kartu,
         kolom Pasien = x-list.identitas-pasien, kolom Layanan = poli · dokter · klaim · tanggal --}}
    <div class="flex flex-col flex-1 min-h-0 mt-4 border shadow-sm bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900">
        <div class="flex-1 min-h-0 overflow-x-auto overflow-y-auto rounded-t-2xl">
            {{-- table-fixed + judul kelompok TEGAK: 13 kolom langkah muat selebar layar tanpa geser ke kanan --}}
            <table class="w-full min-w-[1000px] -mt-2 text-sm border-separate border-spacing-y-2 table-fixed">
                <thead class="sticky top-0 z-10 [&_th]:bg-surface-card dark:[&_th]:bg-gray-800">
                    <tr class="text-xs font-semibold tracking-wide text-left uppercase text-muted dark:text-gray-300">
                        <th class="px-4 py-3 align-bottom w-[19%]">Pasien</th>
                        <th class="px-4 py-3 align-bottom w-[15%]">Poli / Dokter</th>
                        @foreach ($this::KELOMPOK_LANGKAH_RJ as $kelompok)
                            <th class="px-0.5 pt-2 pb-3 text-center align-bottom normal-case border-l border-hairline dark:border-gray-700" title="{{ $kelompok['label'] }} — {{ count($kelompok['langkah']) }} langkah">
                                <span class="inline-block h-24 text-xs leading-tight text-left [writing-mode:vertical-rl] rotate-180">{{ $kelompok['label'] }}</span>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->daftarKunjungan as $row)
                        @php $kunjunganBatal = ($row->status_kunjungan ?? '') === 'F'; @endphp
                        <tr wire:key="capaian-{{ $row->no_kunjungan }}"
                            class="transition shadow-sm rounded-2xl ring-1 ring-hairline dark:ring-gray-700
                            {{ $kunjunganBatal
                                ? 'bg-error/5 dark:bg-red-900/10 hover:bg-error/10 dark:hover:bg-red-900/20 border-l-4 border-error'
                                : 'bg-canvas dark:bg-gray-900 hover:shadow-lg hover:bg-surface-soft dark:hover:bg-gray-800' }}">
                            {{-- PASIEN --}}
                            <td class="px-4 py-2 align-middle">
                                <x-list.identitas-pasien :regNo="$row->reg_no" :nama="$row->reg_name" :sex="$row->sex"
                                    :tglLahir="$row->birth_date" :alamat="$row->address" />
                            </td>
                            {{-- LAYANAN --}}
                            <td class="px-4 py-2 space-y-0.5 align-middle">
                                <div class="font-semibold leading-tight text-brand dark:text-emerald-400">{{ $row->poli_desc ?? '-' }}</div>
                                <div class="leading-tight text-muted dark:text-gray-400">{{ $row->dr_name ?? '-' }}</div>
                                <div class="flex flex-wrap items-center gap-1 leading-tight">
                                    <x-list.klaim-badge :status="$row->klaim_status" :desc="$row->klaim_desc" :id="$row->klaim_id" />
                                    @if ($kunjunganBatal)
                                        <x-badge variant="danger">Batal</x-badge>
                                    @endif
                                </div>
                                <div class="font-mono text-xs leading-tight text-muted dark:text-gray-500">
                                    RJ {{ $row->no_kunjungan }} · {{ $row->tgl_display }}
                                </div>
                            </td>
                            @foreach ($this::KELOMPOK_LANGKAH_RJ as $kelompok)
                                @php $sel = $this->ringkasKelompok((string) $row->no_kunjungan, $kelompok['langkah']); @endphp
                                <td class="px-0.5 py-2 text-center align-middle border-l border-hairline-soft dark:border-gray-800">
                                    @if ($sel['nada'] === 'belum')
                                        <span class="text-muted-soft dark:text-gray-600" title="{{ $sel['rincian'] }}">–</span>
                                    @elseif ($sel['total'] === 1 && $sel['nada'] === 'terkirim')
                                        <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400" title="{{ $sel['rincian'] }}">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                                        </span>
                                    @else
                                        <span title="{{ $sel['rincian'] }}"
                                            class="inline-flex items-center justify-center min-w-8 px-1.5 py-0.5 text-xs font-semibold rounded-full tabular-nums
                                            {{ match ($sel['nada']) {
                                                'terkirim' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400',
                                                'gagal' => 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
                                                'menunggu' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-400',
                                                'perluUpdate' => 'bg-orange-100 text-orange-800 dark:bg-orange-900/30 dark:text-orange-300',
                                                'sebagian' => 'bg-sky-100 text-sky-800 dark:bg-sky-900/30 dark:text-sky-300',
                                                default => 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
                                            } }}">
                                            {{ $sel['total'] === 1 ? match ($sel['nada']) { 'gagal' => 'Gagal', 'menunggu' => 'Antre', 'perluUpdate' => 'Update', default => 'Lewat' } : $sel['selesai'] . '/' . $sel['total'] }}
                                        </span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <x-baris-kosong :kolom="2 + count($this::KELOMPOK_LANGKAH_RJ)" pesan="Tidak ada kunjungan pada periode ini." />
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="sticky bottom-0 z-10 px-4 py-3 border-t bg-canvas border-hairline rounded-b-2xl dark:bg-gray-900 dark:border-gray-700">
            {{ $this->daftarKunjungan->links() }}
        </div>
    </div>
</div>
