<?php

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\WithPagination;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;
use App\Http\Traits\Txn\Rj\JsonKunjunganRJTrait;

new class extends Component {
    use WithPagination, WithRenderVersioningTrait, JsonKunjunganRJTrait;

    public array $renderVersions = [];
    protected array $renderAreas = ['antrian-apotek-toolbar'];

    /* -------------------------
     | Filter & Pagination state
     * ------------------------- */
    public string $searchKeyword = '';
    public string $filterTanggal = '';
    public string $filterStatus = 'A';
    public string $filterDokter = '';
    public int $itemsPerPage = 10;
    public string $autoRefresh = 'Ya';

    public function mount(): void
    {
        $this->registerAreas($this->renderAreas);
        $this->filterTanggal = Carbon::now()->format('d/m/Y');
    }

    /* -------------------------
     | Updated hooks — reset page & bump toolbar
     * ------------------------- */
    public function updatedSearchKeyword(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
        $this->incrementVersion('antrian-apotek-toolbar');
    }

    public function updatedFilterTanggal(): void
    {
        $this->resetPage();
    }

    public function updatedFilterDokter(): void
    {
        $this->resetPage();
        $this->incrementVersion('antrian-apotek-toolbar');
    }

    public function updatedItemsPerPage(): void
    {
        $this->resetPage();
        $this->incrementVersion('antrian-apotek-toolbar');
    }

    /* -------------------------
     | Reset filters
     * ------------------------- */
    public function resetFilters(): void
    {
        $this->reset(['searchKeyword', 'filterStatus', 'filterDokter']);
        $this->filterStatus = 'A';
        $this->filterTanggal = Carbon::now()->format('d/m/Y');
        $this->incrementVersion('antrian-apotek-toolbar');
        $this->resetPage();
    }

    /* -------------------------
     | Dispatch ke child actions
     * ------------------------- */

    #[Authorize('transaksi.rj.antrian-apotek-rj.bukaTelaah')]
    public function openTelaah(int $hasEresep, string $rjNo): void
    {
        if (!$hasEresep) {
            $this->dispatch('toast', type: 'error', message: 'E-Resep tidak ditemukan untuk pasien ini.');
            return;
        }
        $this->dispatch('antrian-apotek.telaah-resep.open', rjNo: $rjNo);
    }

    #[Authorize('transaksi.rj.antrian-apotek-rj.bukaAdministrasi')]
    public function openAdministrasiPasien(string $rjNo): void
    {
        $this->dispatch('emr-rj.administrasi.open', rjNo: $rjNo);
    }

    /* -------------------------
     | Refresh setelah child save
     * ------------------------- */
    #[On('refresh-after-apotek.saved')]
    public function refreshAfterSaved(): void
    {
        $this->incrementVersion('antrian-apotek-toolbar');
        $this->resetPage();
    }

    /* -------------------------
     | Date range helper
     * ------------------------- */
    private function dateRange(): array
    {
        try {
            $d = Carbon::createFromFormat('d/m/Y', trim($this->filterTanggal))->startOfDay();
        } catch (\Exception $e) {
            $d = now()->startOfDay();
        }
        return [$d, (clone $d)->endOfDay()];
    }

    /* -------------------------
     | Computed: main query
     * ------------------------- */
    #[Computed]
    public function rows()
    {
        [$start, $end] = $this->dateRange();

        $query = DB::table('sktxn_rjhdrs as h')
            ->join('skmst_pasiens as p', 'p.reg_no', '=', 'h.reg_no')
            ->leftJoin('skmst_polis as po', 'po.poli_id', '=', 'h.poli_id')
            ->leftJoin('skmst_doctors as d', 'd.dr_id', '=', 'h.dr_id')
            ->leftJoin('skmst_klaimtypes as k', 'k.klaim_id', '=', 'h.klaim_id')
            ->select(['h.rj_no', DB::raw("to_char(h.rj_date,'dd/mm/yyyy hh24:mi:ss') as rj_date_display"), 'h.reg_no', 'p.reg_name', 'p.sex', 'p.address', DB::raw("to_char(p.birth_date,'dd/mm/yyyy') as birth_date"), 'h.no_antrian', 'h.poli_id', 'po.poli_desc', 'h.dr_id', 'd.dr_name', 'h.klaim_id', 'h.shift', 'h.rj_status', 'h.vno_sep', 'h.nobooking', 'k.klaim_desc', 'k.klaim_status', 'h.waktu_masuk_apt', 'h.waktu_selesai_pelayanan'])
            ->whereBetween('h.rj_date', [$start, $end])
            ->where(DB::raw("NVL(h.rj_status,'A')"), $this->filterStatus);

        if ($this->filterDokter !== '') {
            $query->where('h.dr_id', $this->filterDokter);
        }

        $search = trim($this->searchKeyword);
        if ($search !== '' && mb_strlen($search) >= 2) {
            $kw = mb_strtoupper($search);
            $query->where(function ($q) use ($kw, $search) {
                if (ctype_digit($search)) {
                    $q->orWhere('h.rj_no', 'like', "%{$search}%")->orWhere('h.reg_no', 'like', "%{$search}%");
                }
                $q->orWhere(DB::raw('UPPER(p.reg_name)'), 'like', "%{$kw}%")
                    ->orWhere(DB::raw('UPPER(h.reg_no)'), 'like', "%{$kw}%")
                    ->orWhere(DB::raw('UPPER(d.dr_name)'), 'like', "%{$kw}%");
            });
        }

        // Ambil semua dulu untuk sorting custom (antrian apotek). Query besar ini TANPA CLOB:
        // CLOB di query besar memicu ORA-01555/ORA-22924 saat kunjungan lain disimpan.
        // Urutan antrean apotek butuh NILAI JSON tiap pasien (noAntrianApotek), jadi JSON
        // dibaca lewat statement terpisah per potongan 500 rj_no, di-decode sekali, dan
        // satu baris gagal tak menjatuhkan daftar.
        $all = $query->get();
        $jsonPerRjNo = array_map(fn($jsonRaw) => json_decode($jsonRaw ?: '{}', true) ?? [], $this->bacaJsonKunjunganRJ($all->pluck('rj_no')->all()));

        // Sort: pasien dengan antrian apotek diutamakan, lalu nomor antrian ascending
        $sorted = $all
            ->sortBy(function ($row) use ($jsonPerRjNo) {
                $json = $jsonPerRjNo[$row->rj_no] ?? [];
                $noAntrian = $json['noAntrianApotek']['noAntrian'] ?? 0;
                $hasAntrian = $noAntrian > 0 ? 0 : 1; // 0 = ada antrian (diatas)
                return [$hasAntrian, $noAntrian];
            })
            ->values();

        // Manual paginate
        $page = $this->getPage();
        $perPage = $this->itemsPerPage;
        $total = $sorted->count();
        $items = $sorted->slice(($page - 1) * $perPage, $perPage)->values();

        $paginator = new \Illuminate\Pagination\LengthAwarePaginator($items, $total, $perPage, $page, ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath()]);

        // Transform rows
        $paginator->getCollection()->transform(function ($row) use ($jsonPerRjNo) {
            $json = $jsonPerRjNo[$row->rj_no] ?? [];

            // Antrian apotek
            $row->no_antrian_apotek = $json['noAntrianApotek']['noAntrian'] ?? 0;
            $row->jenis_resep = $json['noAntrianApotek']['jenisResep'] ?? '-';

            // E-Resep
            $row->has_eresep = isset($json['eresep']) ? 1 : 0;
            $row->has_eresep_racikan = isset($json['eresepRacikan']) ? 1 : 0;
            $row->eresep_count = $row->has_eresep + $row->has_eresep_racikan;

            // Telaah status
            $row->telaah_resep_done = isset($json['telaahResep']['penanggungJawab']) && !empty($json['telaahResep']['penanggungJawab']);
            $row->telaah_obat_done = isset($json['telaahObat']['penanggungJawab']) && !empty($json['telaahObat']['penanggungJawab']);

            $row->telaah_resep_ttd = $json['telaahResep']['penanggungJawab']['userLog'] ?? null;
            $row->telaah_obat_ttd = $json['telaahObat']['penanggungJawab']['userLog'] ?? null;

            // Task IDs
            $row->task_id5 = $json['taskIdPelayanan']['taskId5'] ?? null;
            $row->task_id6 = $json['taskIdPelayanan']['taskId6'] ?? null;
            $row->task_id7 = $json['taskIdPelayanan']['taskId7'] ?? null;

            // Status resep
            $row->status_resep = $json['statusResep']['status'] ?? null;
            $row->status_resep_label = match ($row->status_resep) {
                'DITUNGGU' => 'Ditunggu',
                'DITINGGAL' => 'Ditinggal',
                default => '-',
            };
            $row->status_resep_color = match ($row->status_resep) {
                'DITUNGGU' => 'success',
                'DITINGGAL' => 'warning',
                default => 'alternative',
            };

            // Administrasi
            $row->admin_user = isset($json['AdministrasiRj']) ? $json['AdministrasiRj']['userLog'] ?? '✔' : '-';

            // Umur
            if (!empty($row->birth_date)) {
                try {
                    $tglLahir = Carbon::createFromFormat('d/m/Y', $row->birth_date);
                    $diff = $tglLahir->diff(now());
                    $row->umur_format = "{$diff->y} Thn {$diff->m} Bln {$diff->d} Hr";
                } catch (\Exception $e) {
                    $row->umur_format = '-';
                }
            } else {
                $row->umur_format = '-';
            }

            // Status badge
            $statusMap = ['A' => 'Antrian', 'L' => 'Selesai', 'F' => 'Batal', 'I' => 'Rujuk'];
            $statusVariant = ['A' => 'warning', 'L' => 'success', 'F' => 'danger', 'I' => 'brand'];
            $row->status_text = $statusMap[$row->rj_status] ?? '-';
            $row->status_variant = $statusVariant[$row->rj_status] ?? 'gray';

            // Klaim badge
            $row->klaim_label = match ($row->klaim_id) {
                'UM' => 'UMUM',
                'JM' => 'BPJS',
                default => 'Asuransi Lain',
            };
            $row->klaim_variant = match ($row->klaim_id) {
                'UM' => 'success',
                'JM' => 'brand',
                default => 'alternative',
            };

            return $row;
        });

        return $paginator;
    }

    /* -------------------------
     | Computed: dokter filter list
     * ------------------------- */
    #[Computed]
    public function dokterList()
    {
        [$start, $end] = $this->dateRange();

        return DB::table('sktxn_rjhdrs')
            ->join('skmst_doctors', 'skmst_doctors.dr_id', '=', 'sktxn_rjhdrs.dr_id')
            ->select('sktxn_rjhdrs.dr_id', DB::raw('MAX(skmst_doctors.dr_name) as dr_name'), DB::raw('COUNT(DISTINCT sktxn_rjhdrs.rj_no) as total_pasien'))
            ->whereBetween('sktxn_rjhdrs.rj_date', [$start, $end])
            ->groupBy('sktxn_rjhdrs.dr_id')
            ->orderBy('dr_name')
            ->get();
    }

    public function cetakEresep(string $rjNo): void
    {
        $this->dispatch('cetak-eresep-rj.open', rjNo: $rjNo);
    }
};
?>

<div>
    <x-page-title
        title="Antrian Apotek"
        subtitle="Telaah Resep & Pelayanan Kefarmasian Rawat Jalan" />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-white dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-2 pb-6">

            {{-- TOOLBAR --}}
            <div
                class="sticky z-30 px-4 py-3 bg-white border-b border-gray-200 top-20 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex flex-wrap items-end gap-3"
                    wire:key="{{ $this->renderKey('antrian-apotek-toolbar', []) }}">

                    {{-- SEARCH --}}
                    <div class="w-full sm:flex-1">
                        <x-input-label value="Pencarian" class="sr-only" />
                        <div class="relative mt-1">
                            <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none">
                                <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                </svg>
                            </div>
                            <x-text-input wire:model.live.debounce.300ms="searchKeyword" class="block w-full pl-10"
                                placeholder="Cari No RJ / No RM / Nama Pasien / Dokter..." />
                        </div>
                    </div>

                    {{-- TANGGAL --}}
                    <div class="w-full sm:w-auto">
                        <x-input-label value="Tanggal" />
                        <div class="relative mt-1">
                            <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none">
                                <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            </div>
                            <x-text-input type="text" wire:model.live="filterTanggal"
                                class="block w-full pl-10 sm:w-40" placeholder="dd/mm/yyyy" />
                        </div>
                    </div>

                    {{-- STATUS --}}
                    <div class="w-full sm:w-auto">
                        <x-input-label value="Status" />
                        <x-select-input wire:model.live="filterStatus" class="w-full mt-1 sm:w-36">
                            <option value="A">Antrian</option>
                            <option value="L">Selesai</option>
                            <option value="F">Batal</option>
                            <option value="I">Rujuk</option>
                        </x-select-input>
                    </div>

                    {{-- DOKTER --}}
                    <div class="w-full sm:w-auto">
                        <x-input-label value="Dokter" />
                        <x-select-input wire:model.live="filterDokter" class="w-full mt-1 sm:w-48">
                            <option value="">Semua Dokter</option>
                            @foreach ($this->dokterList as $dokter)
                                <option value="{{ $dokter->dr_id }}">
                                    {{ $dokter->dr_name }} ({{ $dokter->total_pasien }})
                                </option>
                            @endforeach
                        </x-select-input>
                    </div>

                    {{-- AUTO REFRESH --}}
                    <div class="w-full sm:w-auto">
                        <x-input-label value="Auto Refresh" />
                        <x-select-input wire:model.live="autoRefresh" class="w-full mt-1 sm:w-28">
                            <option value="Ya">Ya (20s)</option>
                            <option value="Tidak">Tidak</option>
                        </x-select-input>
                    </div>

                    {{-- RIGHT ACTIONS --}}
                    <div class="flex items-center gap-2 ml-auto">
                        <div class="w-28">
                            <x-select-input wire:model.live="itemsPerPage">
                                <option value="5">5</option>
                                <option value="10">10</option>
                                <option value="15">15</option>
                                <option value="20">20</option>
                                <option value="50">50</option>
                            </x-select-input>
                        </div>
                        <x-toolbar-refresh-reset :label="null" />
                    </div>

                </div>

                {{-- Timestamp refresh --}}
                <div class="mt-1 text-xs text-gray-500">
                    Data Terakhir: {{ now()->format('d/m/Y H:i:s') }}
                </div>
            </div>

            {{-- AUTO REFRESH WRAPPER --}}
            @if ($autoRefresh === 'Ya')
                <div wire:poll.20s class="mt-4 flex flex-col flex-1 min-h-0">
                @else
                    <div class="mt-4 flex flex-col flex-1 min-h-0">
            @endif

            {{-- TABLE --}}
            <div class="flex flex-col flex-1 min-h-0 bg-white border border-gray-200 shadow-sm rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                <div class="flex-1 min-h-0 overflow-x-auto overflow-y-auto rounded-t-2xl">
                    <table class="min-w-full text-base -mt-2 border-separate border-spacing-y-2">

                        <thead class="sticky top-0 z-10 [&_th]:px-4 [&_th]:py-3 [&_th]:bg-surface-card dark:[&_th]:bg-gray-800">
                            <tr
                                class="font-semibold text-left uppercase text-caption-up text-muted dark:text-gray-300">
                                <th>Antrian & Pasien</th>
                                <th>Poli / Dokter</th>
                                <th>Status Layanan</th>
                                <th>Waktu Apotek</th>
                                <th class="ds-c">Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse ($this->rows as $row)
                                <tr
                                    class="transition bg-white dark:bg-gray-900 hover:shadow-md hover:bg-green-50 dark:hover:bg-gray-800 rounded-xl
                                    {{ $row->no_antrian_apotek > 0 ? 'border-l-4 border-l-emerald-500' : '' }}">

                                    {{-- ANTRIAN & PASIEN --}}
                                    <td class="align-top">
                                        <div class="flex items-start gap-3">
                                            {{-- Nomor antrian apotek --}}
                                            <div
                                                class="flex flex-col items-center justify-center w-16 h-16 rounded-xl
                                                {{ $row->no_antrian_apotek > 0
                                                    ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300'
                                                    : 'bg-gray-100 text-gray-400 dark:bg-gray-700' }}">
                                                <span class="text-2xl font-bold leading-none">
                                                    {{ $row->no_antrian_apotek ?: '-' }}
                                                </span>
                                                <span class="text-[9px] font-medium mt-0.5 text-center leading-tight">
                                                    {{ $row->no_antrian_apotek > 0 ? 'apotek' : 'belum' }}
                                                </span>
                                            </div>

                                            <x-list.identitas-pasien class="min-w-0 max-w-[220px]" :regNo="$row->reg_no" :nama="$row->reg_name"
                                                :sex="$row->sex" :tglLahir="$row->birth_date" :alamat="$row->address">
                                                {{-- Jenis resep badge --}}
                                                @if ($row->no_antrian_apotek > 0)
                                                    <span
                                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium
                                                        {{ $row->jenis_resep === 'racikan'
                                                            ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300'
                                                            : 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300' }}">
                                                        {{ ucfirst($row->jenis_resep) }}
                                                    </span>
                                                @endif
                                            </x-list.identitas-pasien>
                                        </div>
                                    </td>

                                    {{-- POLI / DOKTER --}}
                                    <td class="space-y-1 align-top">
                                        <div class="text-sm font-semibold text-emerald-600 dark:text-emerald-400">
                                            {{ $row->poli_desc ?? '-' }}
                                        </div>
                                        <div class="text-sm text-gray-700 dark:text-gray-300">
                                            {{ $row->dr_name ?? '-' }}
                                        </div>
                                        <x-list.klaim-badge :status="$row->klaim_status" :desc="$row->klaim_desc" :id="$row->klaim_id" />
                                        @if ($row->vno_sep)
                                            <div class="font-mono text-xs text-gray-500 dark:text-gray-400">
                                                {{ $row->vno_sep }}
                                            </div>
                                        @endif
                                        <div class="text-xs text-gray-500 dark:text-gray-500">
                                            No RJ: {{ $row->rj_no }}
                                        </div>
                                    </td>

                                    {{-- STATUS LAYANAN --}}
                                    <td class="space-y-2 align-top">
                                        <div class="text-xs text-gray-500 dark:text-gray-400">
                                            {{ $row->rj_date_display }} | Shift {{ $row->shift ?? '-' }}
                                        </div>

                                        <x-badge :variant="$row->status_variant">
                                            {{ $row->status_text }}
                                        </x-badge>

                                        {{-- E-Resep indicator --}}
                                        <div class="flex gap-1.5">
                                            @if ($row->has_eresep)
                                                <span
                                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-medium bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-300">
                                                    <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                                                        <path fill-rule="evenodd"
                                                            d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z"
                                                            clip-rule="evenodd" />
                                                    </svg>
                                                    E-Resep
                                                </span>
                                            @else
                                                <span
                                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-red-100 text-red-600 dark:bg-red-900/30 dark:text-red-400">
                                                    Tanpa Resep
                                                </span>
                                            @endif

                                            @if ($row->has_eresep_racikan)
                                                <span
                                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">
                                                    Racikan
                                                </span>
                                            @endif
                                        </div>

                                        {{-- Status resep --}}
                                        @if ($row->status_resep)
                                            <x-badge :variant="$row->status_resep_color">
                                                {{ $row->status_resep_label }}
                                            </x-badge>
                                        @endif

                                        {{-- Telaah status --}}
                                        <div class="space-y-1 text-xs">
                                            <div class="flex items-center gap-1.5">
                                                <span
                                                    class="w-2 h-2 rounded-full {{ $row->telaah_resep_done ? 'bg-emerald-500' : 'bg-gray-300' }}"></span>
                                                <span
                                                    class="{{ $row->telaah_resep_done ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-500' }}">
                                                    Telaah Resep
                                                    @if ($row->telaah_resep_ttd)
                                                        &mdash; {{ $row->telaah_resep_ttd }}
                                                    @endif
                                                </span>
                                            </div>
                                            <div class="flex items-center gap-1.5">
                                                <span
                                                    class="w-2 h-2 rounded-full {{ $row->telaah_obat_done ? 'bg-emerald-500' : 'bg-gray-300' }}"></span>
                                                <span
                                                    class="{{ $row->telaah_obat_done ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-500' }}">
                                                    Telaah Obat
                                                    @if ($row->telaah_obat_ttd)
                                                        &mdash; {{ $row->telaah_obat_ttd }}
                                                    @endif
                                                </span>
                                            </div>
                                        </div>
                                    </td>

                                    {{-- WAKTU APOTEK --}}
                                    <td class="space-y-2 align-top">
                                        <div class="text-xs space-y-1">
                                            <div class="flex items-center gap-1.5">
                                                <span
                                                    class="w-2 h-2 rounded-full {{ $row->task_id5 ? 'bg-blue-500' : 'bg-gray-300' }}"></span>
                                                <span class="text-gray-600 dark:text-gray-400">
                                                    Keluar Poli:
                                                    <span class="font-medium">{{ $row->task_id5 ?? '—' }}</span>
                                                </span>
                                            </div>
                                            <div class="flex items-center gap-1.5">
                                                <span
                                                    class="w-2 h-2 rounded-full {{ $row->task_id6 ? 'bg-emerald-500' : 'bg-gray-300' }}"></span>
                                                <span class="text-gray-600 dark:text-gray-400">
                                                    Masuk Apotek:
                                                    <span class="font-medium">{{ $row->task_id6 ?? '—' }}</span>
                                                </span>
                                            </div>
                                            <div class="flex items-center gap-1.5">
                                                <span
                                                    class="w-2 h-2 rounded-full {{ $row->task_id7 ? 'bg-violet-500' : 'bg-gray-300' }}"></span>
                                                <span class="text-gray-600 dark:text-gray-400">
                                                    Keluar Apotek:
                                                    <span class="font-medium">{{ $row->task_id7 ?? '—' }}</span>
                                                </span>
                                            </div>
                                        </div>

                                        <div class="text-xs text-gray-500 dark:text-gray-500">
                                            Administrasi:
                                            <span
                                                class="font-medium {{ $row->admin_user !== '-' ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-400' }}">
                                                {{ $row->admin_user }}
                                            </span>
                                        </div>

                                        <div class="text-xs text-gray-500">
                                            Booking: {{ $row->nobooking ?? '-' }}
                                        </div>
                                    </td>

                                    {{-- AKSI --}}
                                    <td class="align-top">
                                        <div class="flex flex-col gap-2">

                                            {{-- Masuk / Keluar Apotek — tombol Blade (BUKAN komponen Livewire per baris).
                                                 wire:click="$dispatch(...)" = aksi Livewire → host tangkap via #[On]. --}}
                                            <div class="flex space-x-1">
                                                @can('transaksi.rj.antrian-apotek-rj.taskIdApotek')
                                                <x-primary-button type="button"
                                                    wire:click="$dispatch('task-id-apotek-proses-rj', { rjNo: {{ $row->rj_no }}, aksi: '6' })"
                                                    class="!px-2 !py-1 text-xs" title="Klik untuk mencatat TaskId6 (Masuk Apotek)">
                                                    TaskId6
                                                </x-primary-button>
                                                <x-primary-button type="button"
                                                    wire:click="$dispatch('task-id-apotek-proses-rj', { rjNo: {{ $row->rj_no }}, aksi: '7' })"
                                                    class="!px-2 !py-1 text-xs" title="Klik untuk mencatat TaskId7 (Keluar Apotek)">
                                                    TaskId7
                                                </x-primary-button>
                                                <x-primary-button type="button"
                                                    wire:click="$dispatch('task-id-apotek-proses-rj', { rjNo: {{ $row->rj_no }}, aksi: 'antrean' })"
                                                    class="!px-2 !py-1 text-xs" title="Klik untuk mengambil TaskId Antrean">
                                                    TaskId Antrean
                                                </x-primary-button>
                                                @endcan
                                                @can('antrean.batal')
                                                    <x-danger-button type="button"
                                                        wire:click="$dispatch('task-id-batal-proses-rj', { rjNo: {{ $row->rj_no }} })"
                                                        class="!px-2 !py-1 text-xs" title="Klik untuk membatalkan antrian (hanya bisa sebelum TaskId4/5)">
                                                        Batal
                                                    </x-danger-button>
                                                @endcan
                                            </div>

                                            {{-- Telaah Resep & Obat (unified) --}}
                                            @can('transaksi.rj.antrian-apotek-rj.bukaTelaah')
                                            @if ($row->telaah_resep_done && $row->telaah_obat_done)
                                                <x-success-button
                                                    wire:click="openTelaah({{ $row->has_eresep }}, '{{ $row->rj_no }}')"
                                                    class="text-xs whitespace-nowrap justify-center">
                                                    <svg class="w-3.5 h-3.5 mr-1" fill="none"
                                                        stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                    </svg>
                                                    Telaah Resep &amp; Obat ✓
                                                </x-success-button>
                                            @else
                                                <x-secondary-button
                                                    wire:click="openTelaah({{ $row->has_eresep }}, '{{ $row->rj_no }}')"
                                                    class="text-xs whitespace-nowrap justify-center">
                                                    <svg class="w-3.5 h-3.5 mr-1" fill="none"
                                                        stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                                                    </svg>
                                                    Telaah Resep &amp; Obat
                                                </x-secondary-button>
                                            @endif
                                            @endcan

                                            {{-- Menu aksi (titik-tiga) — kepala menu menyebut pasiennya sekali --}}
                                            <x-dropdown position="left" width="w-[320px]">
                                                <x-slot name="trigger">
                                                    <x-secondary-button type="button" class="p-2.5"
                                                        title="Menu aksi">
                                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                                            <path
                                                                d="M6 10a2 2 0 11-4 0 2 2 0 014 0zM12 10a2 2 0 11-4 0 2 2 0 014 0zM16 12a2 2 0 100-4 2 2 0 000 4z" />
                                                        </svg>
                                                    </x-secondary-button>
                                                </x-slot>

                                                <x-slot name="content">
                                                    <div class="p-2 space-y-2">

                                                        {{-- Kepala menu: pasien yang dituju aksi-aksi di bawah ini --}}
                                                        <x-list.identitas-aksi :regNo="$row->reg_no" :nama="$row->reg_name" :sex="$row->sex"
                                                            jalur="Apotek" />

                                                        {{-- Administrasi — Admin | Perawat | Apotek --}}
                                                        @can('transaksi.rj.antrian-apotek-rj.bukaAdministrasi')
                                                            <x-dropdown-link href="#"
                                                                wire:click.prevent="openAdministrasiPasien('{{ $row->rj_no }}')"
                                                                class="px-3 py-2 text-sm rounded-lg bg-purple-50 hover:bg-purple-100 dark:bg-purple-900/20 dark:hover:bg-purple-900/40">
                                                                <div class="flex items-start gap-2">
                                                                    <svg class="w-5 h-5 mt-0.5 shrink-0" fill="none"
                                                                        stroke="currentColor" viewBox="0 0 24 24"
                                                                        stroke-width="2">
                                                                        <path stroke-linecap="round"
                                                                            stroke-linejoin="round"
                                                                            d="M2 8h20v12a1 1 0 01-1 1H3a1 1 0 01-1-1V8zm0 0V6a1 1 0 011-1h18a1 1 0 011 1v2M12 14a2 2 0 100-4 2 2 0 000 4z" />
                                                                    </svg>
                                                                    <span class="min-w-0">
                                                                        <span
                                                                            class="block font-semibold">Administrasi</span>
                                                                        <span
                                                                            class="block text-xs font-normal text-muted dark:text-gray-400">Rincian
                                                                            biaya & pembayaran</span>
                                                                    </span>
                                                                </div>
                                                            </x-dropdown-link>
                                                        @endcan

                                                        <x-dropdown-link href="#"
                                                            wire:click.prevent="cetakEresep('{{ $row->rj_no }}')"
                                                            class="px-3 py-2 text-sm rounded-lg bg-blue-50 hover:bg-blue-100 dark:bg-blue-900/20 dark:hover:bg-blue-900/40">
                                                            <div class="flex items-start gap-2">
                                                                <svg class="w-5 h-5 mt-0.5 shrink-0" fill="none"
                                                                    stroke="currentColor" viewBox="0 0 24 24"
                                                                    stroke-width="2">
                                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                                        d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                                                </svg>
                                                                <span class="min-w-0">
                                                                    <span class="block font-semibold">Cetak
                                                                        E-Resep</span>
                                                                    <span
                                                                        class="block text-xs font-normal text-muted dark:text-gray-400">Siapkan
                                                                        PDF e-resep pasien</span>
                                                                </span>
                                                            </div>
                                                        </x-dropdown-link>

                                                    </div>
                                                </x-slot>
                                            </x-dropdown>

                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5"
                                        class="px-6 py-16 text-center text-gray-500 dark:text-gray-400">
                                        <div class="flex flex-col items-center gap-2">
                                            <svg class="w-10 h-10 text-gray-300" fill="none" stroke="currentColor"
                                                viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    stroke-width="1.5"
                                                    d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                                            </svg>
                                            <span>Tidak ada data antrian apotek</span>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                    {{-- Di luar loop, sekali saja (sejajar child actions lain) --}}
                    <livewire:pages::components.rekam-medis.rj.cetak-eresep.cetak-eresep wire:key="cetak-eresep-rj" />
                </div>

                {{-- PAGINATION --}}
                <div
                    class="sticky bottom-0 z-10 px-4 py-3 bg-canvas border-t border-hairline rounded-b-2xl dark:bg-gray-900 dark:border-gray-700">
                    {{ $this->rows->links() }}
                </div>
            </div>

        </div>{{-- end auto-refresh wrapper --}}

        {{-- Child action components --}}

        {{-- Host aksi Task ID apotek (T6/T7/Antrean) — mount 1×. Tombol tiap baris
             dispatch 'task-id-apotek-proses-rj' ke sini via wire:click. --}}
        <livewire:pages::transaksi.rj.task-id-pelayanan.task-id-apotek-actions
            wire:key="task-id-apotek-actions-rj-host" />

        {{-- Host aksi Batal antrian (task-id-99) — mount 1×, Admin only. --}}
        @can('antrean.batal')
            <livewire:pages::transaksi.rj.task-id-pelayanan.task-id-99
                wire:key="task-id-99-rj-host" />
        @endcan

        <livewire:pages::transaksi.rj.antrian-apotek-rj.antrian-apotek-rj-actions
            wire:key="antrian-apotek-rj-actions" />

        <livewire:pages::transaksi.rj.administrasi-rj.administrasi-rj wire:key="administrasi-rj-actions" />

    </div>
</div>
</div>
