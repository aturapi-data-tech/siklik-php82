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
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Support\OracleLob;
use App\Support\TaskIdAntrean;

new class extends Component {
    use WithPagination, WithRenderVersioningTrait, JsonKunjunganRJTrait, EmrRJTrait;

    public array $renderVersions = [];
    protected array $renderAreas = ['antrian-kasir-toolbar'];

    /* -------------------------
     | Filter & Pagination state
     * ------------------------- */
    public string $searchKeyword = '';
    public string $filterTanggal = '';
    public string $filterStatus = 'A';
    public string $filterKlaim = ''; // '' | 'BPJS' | 'UMUM' — pakai klaim_status di skmst_klaimtypes (JM dianggap BPJS)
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
        $this->incrementVersion('antrian-kasir-toolbar');
    }

    public function updatedFilterTanggal(): void
    {
        $this->resetPage();
    }

    public function updatedFilterDokter(): void
    {
        $this->resetPage();
        $this->incrementVersion('antrian-kasir-toolbar');
    }

    public function updatedFilterKlaim(): void
    {
        $this->resetPage();
        $this->incrementVersion('antrian-kasir-toolbar');
    }

    public function updatedItemsPerPage(): void
    {
        $this->resetPage();
        $this->incrementVersion('antrian-kasir-toolbar');
    }

    /* -------------------------
     | Reset filters
     * ------------------------- */
    public function resetFilters(): void
    {
        $this->reset(['searchKeyword', 'filterStatus', 'filterKlaim', 'filterDokter']);
        $this->filterStatus = 'A';
        $this->filterTanggal = Carbon::now()->format('d/m/Y');
        $this->incrementVersion('antrian-kasir-toolbar');
        $this->resetPage();
    }

    /* -------------------------
     | Dispatch ke child actions
     * ------------------------- */

    #[Authorize('transaksi.rj.antrian-kasir-rj.bukaAdministrasi')]
    public function openAdministrasiPasien(string $rjNo): void
    {
        $this->dispatch('emr-rj.administrasi.open', rjNo: $rjNo);
    }

    /* -------------------------
     | Kembalikan Batal → Antrian (F → A) — kebalikan kasir-rj::batalKunjungan (port sirus).
     | Data layanan memang tak pernah dihapus saat batal. Sesudah Batal Layanan (Task ID 99) DITOLAK: datanya
     | di BPJS & SATUSEHAT sudah dibatalkan dan tidak bisa dihidupkan lagi (keputusan user 2026-12-30).
     * ------------------------- */
    #[Authorize('administrasi.kembalikanBatal')]
    public function kembalikanKeAntrian(string $rjNo): void
    {
        try {
            DB::transaction(function () use ($rjNo) {
                $this->lockRJRow($rjNo);

                $hdr = DB::table('sktxn_rjhdrs')
                    ->select('reg_no', 'dr_id', 'rj_status', DB::raw("to_char(rj_date,'ddmmyyyy') as rj_tgl"))
                    ->where('rj_no', $rjNo)->first();
                if (!$hdr || $hdr->rj_status !== 'F') {
                    throw new \RuntimeException('Kunjungan tidak berstatus Batal.');
                }
                if (TaskIdAntrean::waktuTask99($this->findDataRJ($rjNo) ?: []) !== '') {
                    throw new \RuntimeException('Kunjungan ini sudah Batal Layanan (BPJS & SATUSEHAT), tidak bisa dikembalikan. Daftarkan pasien sebagai kunjungan baru.');
                }

                // Jangan sampai pasien punya dua kunjungan aktif di dokter yang sama pada hari yang sama.
                $ganda = DB::table('sktxn_rjhdrs')
                    ->where('reg_no', $hdr->reg_no)->where('dr_id', $hdr->dr_id)->where('rj_no', '!=', $rjNo)
                    ->whereRaw("NVL(rj_status,'A') != 'F'")
                    ->whereRaw("to_char(rj_date,'ddmmyyyy') = ?", [$hdr->rj_tgl])
                    ->value('rj_no');
                if ($ganda) {
                    throw new \RuntimeException("Pasien sudah punya kunjungan aktif di dokter yang sama hari itu (No. RJ {$ganda}).");
                }

                DB::table('sktxn_rjhdrs')->where('rj_no', $rjNo)->update(['rj_status' => 'A', 'txn_status' => 'A']);
                $this->appendAdminLogRJ((int) $rjNo, 'Kembalikan ke Antrian (Batal F → Aktif A)');
            });

            $this->dispatch('toast', type: 'success', message: 'Kunjungan dikembalikan ke antrian.');
            $this->refreshAfterSaved();
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    /* -------------------------
     | Refresh setelah child save
     * ------------------------- */
    #[On('refresh-after-kasir.saved')]
    public function refreshAfterSaved(): void
    {
        $this->incrementVersion('antrian-kasir-toolbar');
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

        // Query besar ini mencakup seluruh pasien di tanggal itu: CLOB JSON utuh dan hitungan
        // lab/rad TIDAK diambil di sini (CLOB di query besar memicu ORA-01555/ORA-22924 saat
        // kunjungan lain disimpan). Penanda urut dari JSON juga tidak (DBMS_LOB.INSTR tetap
        // membaca LOB) → dihitung terpisah per potongan lewat OracleLob::penandaMany, dan
        // JSON + lab/rad dibaca hanya untuk baris halaman aktif.
        $query = DB::table('sktxn_rjhdrs as h')
            ->join('skmst_pasiens as p', 'p.reg_no', '=', 'h.reg_no')
            ->leftJoin('skmst_polis as po', 'po.poli_id', '=', 'h.poli_id')
            ->leftJoin('skmst_doctors as d', 'd.dr_id', '=', 'h.dr_id')
            ->leftJoin('skmst_klaimtypes as k', 'k.klaim_id', '=', 'h.klaim_id')
            ->select(['h.rj_no', DB::raw("to_char(h.rj_date,'dd/mm/yyyy hh24:mi:ss') as rj_date_display"), 'h.reg_no', 'p.reg_name', 'p.sex', 'p.address', DB::raw("to_char(p.birth_date,'dd/mm/yyyy') as birth_date"), 'h.no_antrian', 'h.poli_id', 'po.poli_desc', 'h.dr_id', 'd.dr_name', 'h.klaim_id', 'h.shift', 'h.rj_status', 'h.vno_sep', 'h.nobooking', 'k.klaim_desc', 'k.klaim_status', 'h.waktu_masuk_apt', 'h.waktu_selesai_pelayanan'])
            ->whereBetween('h.rj_date', [$start, $end])
            ->where(DB::raw("NVL(h.rj_status,'A')"), $this->filterStatus);

        // Filter Klaim BPJS / UMUM
        // BPJS = klaim_status='BPJS' (di skmst_klaimtypes) ATAU klaim_id='JM' (JKN Mobile)
        // UMUM = bukan keduanya
        if ($this->filterKlaim === 'BPJS') {
            $query->where(function ($q) {
                $q->where('k.klaim_status', 'BPJS')->orWhere('h.klaim_id', 'JM');
            });
        } elseif ($this->filterKlaim === 'UMUM') {
            $query->where(function ($q) {
                $q->where(function ($w) {
                    $w->where('k.klaim_status', '!=', 'BPJS')->orWhereNull('k.klaim_status');
                })->where('h.klaim_id', '!=', 'JM');
            });
        }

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

        // Ambil semua dulu untuk sorting custom (antrian kasir)
        $all = $query->get();

        // Penanda urut dari JSON. taskId5 dibuat '' saat pendaftaran, jadi "terisi" = ada
        // kunci bernilai string dan bukan string kosong. Baris gagal dibaca → urut bawah (1).
        $penandaPerRjNo = OracleLob::penandaMany('sktxn_rjhdrs', 'rj_no', $all->pluck('rj_no')->all(), [
            'urut_administrasi' => "CASE WHEN DBMS_LOB.INSTR(datadaftarpolirj_json, '\"AdministrasiRj\"') > 0 THEN 0 ELSE 1 END",
            'urut_keluar_poli' => "CASE WHEN DBMS_LOB.INSTR(datadaftarpolirj_json, '\"taskId5\":\"') > 0 AND DBMS_LOB.INSTR(datadaftarpolirj_json, '\"taskId5\":\"\"') = 0 THEN 0 ELSE 1 END",
        ]);

        // Sort: pasien yang sudah Administrasi paling atas (siap dibayar),
        // lalu yang sudah keluar poli (taskId5), tie-breaker no_antrian poli asc.
        $sorted = $all
            ->sortBy(fn($row) => [
                $penandaPerRjNo[$row->rj_no]['urut_administrasi'] ?? 1, // 0 = sudah administrasi (atas)
                $penandaPerRjNo[$row->rj_no]['urut_keluar_poli'] ?? 1, // 0 = sudah keluar poli
                (int) ($row->no_antrian ?? 0),
            ])
            ->values();

        // Manual paginate
        $page = $this->getPage();
        $perPage = $this->itemsPerPage;
        $total = $sorted->count();
        $items = $sorted->slice(($page - 1) * $perPage, $perPage)->values();

        $paginator = new \Illuminate\Pagination\LengthAwarePaginator($items, $total, $perPage, $page, ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath()]);

        // CLOB JSON + hitungan lab/rad hanya untuk baris halaman ini. Gagal sekaligus →
        // ambil ulang per baris; satu baris gagal tak menjatuhkan daftar.
        $rjNoHalaman = $items->pluck('rj_no')->all();
        $jsonPerRjNo = $this->bacaJsonKunjunganRJ($rjNoHalaman);

        $labPerRjNo = DB::table('sktxn_checkuphdrs')
            ->whereIn('ref_no', $rjNoHalaman)
            ->where('status_rjri', 'RJ')
            ->where('checkup_status', '!=', 'B')
            ->groupBy('ref_no')
            ->selectRaw('ref_no, COUNT(*) as jumlah')
            ->pluck('jumlah', 'ref_no')
            ->all();

        $radPerRjNo = DB::table('sktxn_rjrads')
            ->whereIn('rj_no', $rjNoHalaman)
            ->groupBy('rj_no')
            ->selectRaw('rj_no, COUNT(*) as jumlah')
            ->pluck('jumlah', 'rj_no')
            ->all();

        // Transform rows
        $paginator->getCollection()->transform(function ($row) use ($jsonPerRjNo, $labPerRjNo, $radPerRjNo) {
            $row->lab_status = (int) ($labPerRjNo[$row->rj_no] ?? 0);
            $row->rad_status = (int) ($radPerRjNo[$row->rj_no] ?? 0);

            $json = json_decode(($jsonPerRjNo[$row->rj_no] ?? '') ?: '{}', true) ?? [];

            // Antrian kasir
            $row->no_antrian_apotek = $json['noAntrianApotek']['noAntrian'] ?? 0;
            $row->jenis_resep = $json['noAntrianApotek']['jenisResep'] ?? '-';

            // E-Resep
            $row->has_eresep = isset($json['eresep']) ? 1 : 0;
            $row->has_eresep_racikan = isset($json['eresepRacikan']) ? 1 : 0;
            $row->eresep_count = $row->has_eresep + $row->has_eresep_racikan;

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

            // Status badge — unified berdasarkan urutan Task ID flow
            // BATAL HANYA DARI rj_status='F' (Batal Kunjungan di Administrasi). taskId99 = laporan batal
            // antrean BPJS, tidak mengubah status kunjungan (konsep sirus).
            $tasks = $json['taskIdPelayanan'] ?? [];
            if ($row->rj_status === 'F') {
                $row->status_text = 'Batal';
                $row->status_variant = 'danger';
            } elseif (!empty($tasks['taskId7'])) {
                $row->status_text = 'Pasien Menerima Resep';
                $row->status_variant = 'success';
            } elseif (!empty($tasks['taskId6'])) {
                $row->status_text = 'Menunggu Resep';
                $row->status_variant = 'warning';
            } elseif (!empty($tasks['taskId5'])) {
                $row->status_text = 'Keluar Poli';
                $row->status_variant = 'brand';
            } elseif (!empty($tasks['taskId4'])) {
                $row->status_text = 'Masuk Poli';
                $row->status_variant = 'warning';
            } elseif (!empty($tasks['taskId3'])) {
                $row->status_text = 'Pendaftaran';
                $row->status_variant = 'alternative';
            } else {
                $row->status_text = 'Belum Dilayani';
                $row->status_variant = 'gray';
            }

            // Klaim badge — selaras dgn filter Klaim: BPJS = klaim_status='BPJS' atau klaim_id='JM'
            $isBpjs = $row->klaim_id === 'JM' || $row->klaim_status === 'BPJS';
            if ($isBpjs) {
                $row->klaim_label = 'BPJS';
                $row->klaim_variant = 'info';
            } else {
                $row->klaim_label = match ($row->klaim_id) {
                    'UM' => 'UMUM',
                    default => 'Asuransi Lain',
                };
                $row->klaim_variant = match ($row->klaim_id) {
                    'UM' => 'success',
                    default => 'alternative',
                };
            }

            return $row;
        });

        return $paginator;
    }

    /* -------------------------
     | Peringatan kunjungan tertunda: masih Antrian ('A') padahal tanggalnya sudah lewat.
     | Stok obat RJ baru berkurang saat kasir memposting (MutasiStok rj_status 'L') — kunjungan yang
     | tertinggal membuat stok siklik lebih besar dari rak bila obatnya sudah diserahkan.
     | Sama dengan siklik:cek-invarian S2 (yang ber-obat).
     * ------------------------- */
    #[Computed]
    public function tertunda(): array
    {
        $baris = DB::select(
            "SELECT TO_CHAR(TRUNC(h.rj_date),'dd/mm/yyyy') tgl, COUNT(*) n,
                    SUM(CASE WHEN EXISTS (SELECT 1 FROM sktxn_rjobats o WHERE o.rj_no = h.rj_no) THEN 1 ELSE 0 END) n_obat
               FROM sktxn_rjhdrs h
              WHERE NVL(h.rj_status,'A') = 'A' AND h.rj_date < TRUNC(SYSDATE)
              GROUP BY TRUNC(h.rj_date)
              ORDER BY TRUNC(h.rj_date) DESC"
        );

        return [
            'jumlah' => (int) collect($baris)->sum('n'),
            'obat' => (int) collect($baris)->sum('n_obat'),
            'hari' => count($baris),
            // tanggal terbaru dulu — yang paling mungkin masih bisa diselesaikan
            'tanggal' => collect($baris)->take(6)->map(fn ($r) => ['tgl' => $r->tgl, 'n' => (int) $r->n, 'obat' => (int) $r->n_obat])->all(),
        ];
    }

    /** Buka antrian tanggal tertunda (status Antrian). */
    public function lihatTanggal(string $tanggal): void
    {
        $this->filterTanggal = $tanggal;
        $this->filterStatus = 'A';
        $this->resetPage();
        $this->incrementVersion('antrian-kasir-toolbar'); // input Tanggal & Status ikut berganti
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
};
?>

<div>
    <x-page-title
        title="Kasir Rawat Jalan"
        subtitle="Kelola administrasi & pembayaran pasien rawat jalan" />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-white dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-2 pb-6">

            {{-- TOOLBAR --}}
            <div
                class="sticky z-30 px-4 py-3 bg-white border-b border-gray-200 top-20 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex flex-wrap items-end gap-3"
                    wire:key="{{ $this->renderKey('antrian-kasir-toolbar', []) }}">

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
                        </x-select-input>
                    </div>

                    {{-- FILTER KLAIM — BPJS / UMUM --}}
                    <div class="w-full sm:w-auto">
                        <x-input-label value="Klaim" />
                        <x-select-input wire:model.live="filterKlaim" class="w-full mt-1 sm:w-32">
                            <option value="">Semua</option>
                            <option value="BPJS">BPJS</option>
                            <option value="UMUM">UMUM</option>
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

                    <div class="w-full sm:w-auto">
                        <x-input-label value="Per Hal." />
                        <x-select-input wire:model.live="itemsPerPage" class="w-full mt-1 sm:w-28">
                            <option value="10">10</option>
                            <option value="25">25</option>
                            <option value="50">50</option>
                            <option value="100">100</option>
                        </x-select-input>
                    </div>

                    {{-- AKSI — Refresh + Reset standar di kanan sendiri --}}
                    <x-toolbar-refresh-reset class="ml-auto" />

                </div>

                {{-- Timestamp refresh --}}
                <div class="mt-1 text-xs text-gray-500">
                    Data Terakhir: {{ now()->format('d/m/Y H:i:s') }}
                </div>

                {{-- Peringatan kunjungan tertunda dari hari sebelumnya (masih Antrian) --}}
                @php $tertunda = $this->tertunda; @endphp
                @if ($tertunda['jumlah'] > 0)
                    {{-- Buka-tutup (default tertutup) — ringkasan satu baris selalu tampil --}}
                    <div x-data="{ open: false }" wire:key="kasir-rj-tertunda"
                        class="mt-3 overflow-hidden text-sm border rounded-xl bg-warning-tint border-amber-300 text-warning-deep dark:bg-amber-900/20 dark:border-amber-700 dark:text-amber-200">
                        <button type="button" @click="open = !open"
                            class="flex items-center justify-between w-full gap-3 px-4 py-2.5 text-left hover:bg-amber-100/60 dark:hover:bg-amber-900/30">
                            <span class="flex items-center gap-2">
                                <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                                </svg>
                                <span>
                                    <span class="font-semibold">{{ $tertunda['jumlah'] }} kunjungan dari {{ $tertunda['hari'] }} hari sebelumnya masih di Antrian</span>
                                    @if ($tertunda['obat'] > 0)
                                        · {{ $tertunda['obat'] }} sudah ada obat (stok belum berkurang)
                                    @endif
                                </span>
                            </span>
                            <svg class="w-4 h-4 transition-transform shrink-0" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>
                        <div x-show="open" x-collapse>
                            <div class="px-4 pb-3 space-y-2">
                                <p>
                                    Stok obat kunjungan RJ baru berkurang saat dibayar di kasir. Buka tanggalnya, lalu
                                    <strong>selesaikan pembayaran</strong> kunjungan yang sudah dilayani, atau
                                    <strong>batalkan</strong> kunjungan yang tidak jadi.
                                </p>
                                <div class="flex flex-wrap items-center gap-2">
                                    @foreach ($tertunda['tanggal'] as $t)
                                        <x-secondary-button wire:click="lihatTanggal('{{ $t['tgl'] }}')" class="!px-3 !py-1.5 !text-xs"
                                            title="Buka antrian tanggal ini">
                                            <x-ikon nama="waktu" />
                                            {{ $t['tgl'] }} <span class="font-mono">({{ $t['n'] }})</span>
                                        </x-secondary-button>
                                    @endforeach
                                    @if ($tertunda['hari'] > count($tertunda['tanggal']))
                                        <span class="text-xs">+{{ $tertunda['hari'] - count($tertunda['tanggal']) }} hari lain — pilih lewat kolom Tanggal</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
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
                                <th>Pasien</th>
                                <th>Poli / Dokter</th>
                                <th>Status Layanan</th>
                                <th>Waktu Kasir</th>
                                <th class="ds-c">Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse ($this->rows as $row)
                                <tr wire:key="antrian-kasir-rj-{{ $row->rj_no ?? $loop->index }}"
                                    class="transition bg-white dark:bg-gray-900 hover:shadow-md hover:bg-green-50 dark:hover:bg-gray-800 rounded-2xl shadow-sm ring-1 ring-gray-200 dark:ring-gray-700">

                                    {{-- PASIEN --}}
                                    <td class="space-y-3 align-top">
                                        <x-list.identitas-pasien :regNo="$row->reg_no" :nama="$row->reg_name" :sex="$row->sex"
                                            :tglLahir="$row->birth_date" :alamat="$row->address" />
                                    </td>

                                    {{-- POLI / DOKTER --}}
                                    <td class="space-y-1 align-top">
                                        <div class="text-sm font-semibold text-emerald-600 dark:text-emerald-400">
                                            {{ $row->poli_desc ?? '-' }}
                                        </div>
                                        <div class="text-sm text-gray-700 dark:text-gray-300">
                                            {{ $row->dr_name ?? '-' }}
                                        </div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <x-list.klaim-badge :status="$row->klaim_status" :desc="$row->klaim_desc" :id="$row->klaim_id" />
                                            @if ($row->vno_sep)
                                                <span class="font-mono text-xs text-gray-500 dark:text-gray-400">
                                                    {{ $row->vno_sep }}
                                                </span>
                                            @endif
                                            <div>
                                                @if ($row->lab_status)
                                                    <x-badge variant="alternative">Laborat</x-badge>
                                                @endif
                                                @if ($row->rad_status)
                                                    <x-badge variant="brand">Radiologi</x-badge>
                                                @endif
                                            </div>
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
                                            @if ($row->eresep_count)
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

                                    </td>

                                    {{-- WAKTU KASIR --}}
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
                                            @php
                                                $rjLabel = match ($row->rj_status) {
                                                    'A' => 'Belum Bayar',
                                                    'L' => 'Selesai Pembayaran',
                                                    'F' => 'Batal',
                                                    default => null,
                                                };
                                                $rjTextColor = match ($row->rj_status) {
                                                    'A' => 'text-amber-600 dark:text-amber-400',
                                                    'L' => 'text-emerald-600 dark:text-emerald-400',
                                                    'F' => 'text-red-600 dark:text-red-400',
                                                    default => 'text-gray-400',
                                                };
                                            @endphp
                                            @if ($rjLabel)
                                                <div class="text-xs text-gray-500 dark:text-gray-500">
                                                    Kasir:
                                                    <span
                                                        class="font-medium {{ $rjTextColor }}">{{ $rjLabel }}</span>
                                                </div>
                                            @endif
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
                                    </td>

                                    {{-- AKSI --}}
                                    <td class="align-top">
                                        @if ($row->status_text === 'Batal')
                                            {{-- Batal: actions tidak diakses, konfirmasi ke Pendaftaran --}}
                                            <div
                                                class="flex flex-col items-center gap-2 p-3 text-center border border-red-200 rounded-lg bg-red-50 dark:bg-red-900/10 dark:border-red-800">
                                                <div class="text-red-500 dark:text-red-400">
                                                    <svg class="w-8 h-8 mx-auto" fill="none" stroke="currentColor"
                                                        viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="1.5"
                                                            d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4a2 2 0 00-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z" />
                                                    </svg>
                                                </div>
                                                <span class="text-xs font-semibold text-red-600 dark:text-red-400">
                                                    Pasien Batal
                                                </span>
                                                @can('administrasi.kembalikanBatal')
                                                    <x-confirm-button variant="warning-soft" :action="'kembalikanKeAntrian(\'' . $row->rj_no . '\')'"
                                                        wire:key="kembalikan-batal-{{ $row->rj_no }}" class="!px-3 !py-1.5 !text-xs"
                                                        title="Kembalikan ke Antrian"
                                                        message="Kembalikan kunjungan {{ $row->reg_name }} ({{ $row->reg_no }}) dari Batal ke antrian? Tindakan ini dicatat di log."
                                                        confirmText="Ya, kembalikan" cancelText="Tidak">
                                                        Kembalikan ke Antrian
                                                    </x-confirm-button>
                                                @else
                                                    <span class="text-xs text-gray-500 dark:text-gray-400">
                                                        Hubungi Admin bila<br>pembatalan keliru
                                                    </span>
                                                @endcan
                                            </div>
                                        @else
                                            <div class="flex flex-col items-center gap-2">

                                                {{-- Menu aksi (titik-tiga) — kepala menu menyebut pasiennya sekali --}}
                                                <x-dropdown position="left" width="w-[320px]">
                                                    <x-slot name="trigger">
                                                        <x-secondary-button type="button" class="p-2.5"
                                                            title="Menu aksi">
                                                            <svg class="w-5 h-5" fill="currentColor"
                                                                viewBox="0 0 20 20">
                                                                <path
                                                                    d="M6 10a2 2 0 11-4 0 2 2 0 014 0zM12 10a2 2 0 11-4 0 2 2 0 014 0zM16 12a2 2 0 100-4 2 2 0 000 4z" />
                                                            </svg>
                                                        </x-secondary-button>
                                                    </x-slot>

                                                    <x-slot name="content">
                                                        <div class="p-2 space-y-2">

                                                            {{-- Kepala menu: pasien yang dituju aksi-aksi di bawah ini --}}
                                                            <x-list.identitas-aksi :regNo="$row->reg_no" :nama="$row->reg_name" :sex="$row->sex"
                                                                jalur="Kasir" />

                                                            {{-- Administrasi — Admin | Tu | Kasir --}}
                                                            @can('transaksi.rj.antrian-kasir-rj.bukaAdministrasi')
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

                                                        </div>
                                                    </x-slot>
                                                </x-dropdown>

                                            </div>
                                        @endif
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
                                            <span>Tidak ada data antrian kasir</span>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- PAGINATION --}}
                <div
                    class="sticky bottom-0 z-10 px-4 py-3 bg-canvas border-t border-hairline rounded-b-2xl dark:bg-gray-900 dark:border-gray-700">
                    {{ $this->rows->links() }}
                </div>
            </div>

        </div>{{-- end auto-refresh wrapper --}}

        {{-- Child action components --}}
        <livewire:pages::transaksi.rj.administrasi-rj.administrasi-rj wire:key="administrasi-rj-actions" />

    </div>
</div>
</div>
