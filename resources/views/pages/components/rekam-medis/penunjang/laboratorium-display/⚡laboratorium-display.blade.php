<?php

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\WithPagination;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Reactive;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Carbon\Carbon;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;
use App\Support\HasilLab;

new class extends Component {
    use WithPagination, WithRenderVersioningTrait;

    public array $renderVersions = [];
    protected array $renderAreas = ['laborat-modal'];

    /* =======================
     | Filter & Pagination
     * ======================= */
    #[Reactive]
    public string $regNo = '';
    public string $searchKeyword = '';
    public string $filterTahun = '';
    public string $filterStatus = '';
    public int $itemsPerPage = 3;

    /* =======================
     | Modal Detail
     * ======================= */
    public string $selectedCheckupNo = '';
    public string $detailLayanan = ''; // RJ / UGD / RI
    public array $selectedRows = []; // baris yang dicentang
    public array $detailTxn = [];
    public array $detailTxnLuar = [];
    public array $detailHeader = [];

    /* =======================
     | Mount
     * ======================= */
    public function mount($regNo = ''): void
    {
        $this->regNo = $regNo;
        $this->registerAreas($this->renderAreas);
    }

    /* =======================
     | Load Pasien dari luar
     * ======================= */
    public function loadPasien($regNo): void
    {
        $this->regNo = $regNo;
        $this->resetPage();
    }

    /* =======================
     | Reset filters
     * ======================= */
    public function resetFilters(): void
    {
        $this->reset(['searchKeyword', 'filterTahun', 'filterStatus']);
        $this->resetPage();
    }

    /* =======================
     | Updated hooks
     * ======================= */
    public function updatedSearchKeyword(): void
    {
        $this->resetPage();
    }
    public function updatedFilterTahun(): void
    {
        $this->resetPage();
    }
    public function updatedFilterStatus(): void
    {
        $this->resetPage();
    }
    public function updatedItemsPerPage(): void
    {
        $this->resetPage();
    }

    /* =======================
     | Daftar tahun filter
     * ======================= */
    #[Computed]
    public function tahunList()
    {
        if (!$this->regNo) {
            return collect();
        }

        return DB::table('skview_checkups')->select(DB::raw('DISTINCT EXTRACT(YEAR FROM checkup_date) as tahun'))->where('reg_no', $this->regNo)->orderBy('tahun', 'desc')->pluck('tahun');
    }

    /* =======================
     | Base Query
     * ======================= */
    #[Computed]
    public function baseQuery()
    {
        if (!$this->regNo) {
            return collect();
        }

        $searchKeyword = trim($this->searchKeyword);

        $query = DB::table('skview_checkups')
            ->select(
                DB::raw("to_char(checkup_date,'dd/mm/yyyy hh24:mi:ss') AS checkup_date"),
                DB::raw("to_char(checkup_date,'yyyymmddhh24miss') AS checkup_date1"),
                'checkup_no',
                'reg_no',
                'reg_name',
                'sex',
                'birth_date',
                'address',
                'checkup_status',
                'checkup_rjri',
                DB::raw("(
                    SELECT string_agg(clabitem_desc)
                    FROM sktxn_checkupdtls a
                    JOIN skmst_clabitems b ON a.clabitem_id = b.clabitem_id
                    WHERE checkup_no = skview_checkups.checkup_no
                    AND a.price IS NOT NULL
                ) AS checkup_dtl_pasien"),
            )
            ->where('reg_no', $this->regNo)
            ->where('checkup_status', '!=', 'F'); // Sembunyikan transaksi yang dibatalkan

        if ($this->filterTahun) {
            $query->whereYear('checkup_date', $this->filterTahun);
        }

        if ($this->filterStatus) {
            $query->where('checkup_status', $this->filterStatus);
        }

        if ($searchKeyword !== '') {
            $upper = mb_strtoupper($searchKeyword);
            $query->where(function ($q) use ($searchKeyword, $upper) {
                if (ctype_digit($searchKeyword)) {
                    $q->orWhere('checkup_no', 'like', "%{$searchKeyword}%");
                }
                $q->orWhereRaw('UPPER(checkup_dtl_pasien) LIKE ?', ["%{$upper}%"])->orWhereRaw('UPPER(checkup_rjri) LIKE ?', ["%{$upper}%"]);
            });
        }

        return $query->orderBy('checkup_date1', 'desc');
    }

    /* =======================
     | Rows dengan Pagination
     * ======================= */
    #[Computed]
    public function rows()
    {
        if (!$this->regNo) {
            return collect();
        }
        return $this->baseQuery()->paginate($this->itemsPerPage);
    }

    /* =======================
     | Stats Pemeriksaan
     * ======================= */
    #[Computed]
    public function statsPemeriksaan()
    {
        if (!$this->regNo) {
            return ['total' => 0, 'selesai' => 0, 'proses' => 0, 'terdaftar' => 0];
        }

        $stats = DB::table('skview_checkups')->select(DB::raw('COUNT(*) as total'), DB::raw("SUM(CASE WHEN checkup_status = 'H' THEN 1 ELSE 0 END) as selesai"), DB::raw("SUM(CASE WHEN checkup_status = 'C' THEN 1 ELSE 0 END) as proses"), DB::raw("SUM(CASE WHEN checkup_status = 'P' THEN 1 ELSE 0 END) as terdaftar"))->where('reg_no', $this->regNo)->where('checkup_status', '!=', 'F')->first();

        return [
            'total' => $stats->total ?? 0,
            'selesai' => $stats->selesai ?? 0,
            'proses' => $stats->proses ?? 0,
            'terdaftar' => $stats->terdaftar ?? 0,
        ];
    }

    /* =======================
     | Open Detail Modal
     * ======================= */
    #[Authorize('lab.lihatHasil')]
    public function openDetail($checkupNo, $layanan = ''): void
    {

        $this->selectedCheckupNo = $checkupNo;
        $this->detailLayanan = strtoupper($layanan);
        $this->selectedRows = [];

        $header = collect(
            DB::select(
                "
            SELECT DISTINCT a.kasir_id, a.checkup_no,
                   to_char(checkup_date,'dd/mm/yyyy hh24:mi:ss') AS checkup_date,
                   a.reg_no, reg_name,
                   a.dr_id, dr_name, sex, to_char(birth_date,'dd/mm/yyyy') AS birth_date, c.address, kasir_name,
                   waktu_selesai_pelayanan, checkup_kesimpulan
            FROM sktxn_checkuphdrs a
            JOIN skmst_pasiens c ON a.reg_no = c.reg_no
            JOIN skmst_doctors f ON a.dr_id = f.dr_id
            LEFT JOIN skmst_kasirs g ON a.kasir_id = g.kasir_id
            WHERE a.checkup_no = :cno
        ",
                ['cno' => $checkupNo],
            ),
        )->first();

        $this->detailHeader = collect($header)->toArray();

        $this->detailTxn = DB::select(
            "
            SELECT a.kasir_id, a.checkup_no, checkup_date, a.reg_no, reg_name, a.dr_id, dr_name,
                   sex, birth_date, c.address, kasir_name, app_seq, clab_desc,
                   b.clabitem_id, ('  ' || clabitem_desc) AS clabitem_desc, checkup_kesimpulan,
                   normal_f, normal_m, lab_result, item_seq,
                   unit_desc, unit_convert, item_code,
                   high_limit_m, high_limit_f, low_limit_m, low_limit_f,
                   lowhigh_status, lab_result_status,
                   to_char(checkup_date,'dd/mm/yyyy') AS checkup_date1x,
                   WAKTU_SELESAI_PELAYANAN
            FROM sktxn_checkuphdrs a
            JOIN sktxn_checkupdtls b ON a.checkup_no = b.checkup_no
            JOIN skmst_pasiens c ON a.reg_no = c.reg_no
            JOIN skmst_clabitems d ON b.clabitem_id = d.clabitem_id
            JOIN skmst_clabs e ON d.clab_id = e.clab_id
            JOIN skmst_doctors f ON a.dr_id = f.dr_id
            LEFT JOIN skmst_kasirs g ON a.kasir_id = g.kasir_id
            WHERE a.checkup_no = :cno
              AND nvl(hidden_status,'N') = 'N'
            ORDER BY app_seq, item_seq, clabitem_desc
        ",
            ['cno' => $checkupNo],
        );

        $this->detailTxnLuar = DB::select(
            "
            SELECT a.kasir_id, a.checkup_no, checkup_date, a.reg_no, reg_name, a.dr_id, dr_name,
                   sex, birth_date, kasir_name,
                   ('  ' || labout_desc) AS labout_desc, labout_result, labout_normal
            FROM sktxn_checkuphdrs a
            JOIN sktxn_checkupoutdtls b ON a.checkup_no = b.checkup_no
            JOIN skmst_pasiens c ON a.reg_no = c.reg_no
            JOIN skmst_doctors d ON a.dr_id = d.dr_id
            LEFT JOIN skmst_kasirs e ON a.kasir_id = e.kasir_id
            WHERE a.checkup_no = :cno
            ORDER BY checkup_no, labout_dtl, labout_desc
        ",
            ['cno' => $checkupNo],
        );

        $this->incrementVersion('laborat-modal');
        $version = $this->renderVersions['laborat-modal'] ?? 0;
        $this->dispatch('open-modal', name: "laborat-detail-{$version}");
    }

    public function closeDetail(): void
    {
        $version = $this->renderVersions['laborat-modal'] ?? 0;
        $this->dispatch('close-modal', name: "laborat-detail-{$version}");
        $this->reset(['selectedCheckupNo', 'detailLayanan', 'selectedRows', 'detailTxn', 'detailTxnLuar', 'detailHeader']);
    }

    /* =======================
     | Row Selection
     * ======================= */
    public function rowSelected(string $id): void
    {
        if ($id === '') {
            return;
        }

        $index = collect($this->selectedRows)->search(fn($r) => $r['id'] === $id);

        if ($index !== false) {
            unset($this->selectedRows[$index]);
            $this->selectedRows = array_values($this->selectedRows);
        } else {
            // Lookup data dari detailTxn yang sudah ada di state
            $item = collect($this->detailTxn)->first(fn($r) => trim($r->clabitem_id ?? '') === $id);

            if ($item) {
                $this->selectedRows[] = [
                    'id' => $id,
                    'desc' => trim($item->clabitem_desc ?? ''),
                    'hasil' => HasilLab::teksTampil($item->lab_result ?? '', $item->unit_convert ?? null, $item->lowhigh_status ?? null),
                    'unit' => $item->unit_desc ?? '',
                    // Penanda ikut terbawa ke EMR supaya "210" tak terbaca normal (Normal = NULL, tak ditulis).
                    'penanda' => ($item->lowhigh_status ?? '') === \App\Support\KategoriNilaiRujukanLab::JENIS
                        ? \App\Support\KategoriNilaiRujukanLab::labelHasil($id, (string) ($item->lab_result ?? ''))
                        : (\App\Support\StatusOrderLab::PENANDA[strtoupper(trim((string) ($item->lab_result_status ?? '')))] ?? ''),
                ];
            }
        }
    }

    public function isRowSelected(string $id): bool
    {
        return collect($this->selectedRows)->contains('id', $id);
    }

    /* =======================
     | Kirim ke Penunjang
     * ======================= */
    #[Authorize('lab.lihatHasil')]
    public function kirimKePenunjang(): void
    {

        if (empty($this->selectedRows)) {
            $this->dispatch('toast', type: 'warning', message: 'Pilih minimal satu item pemeriksaan.');
            return;
        }

        // Format teks: tanggal sekali di baris pertama, item terpilih di bawahnya (sama dengan daftar
        // order di EMR): "Hasil Lab 09/11/2026 09:17:21\nGULA DARAH SEWAKTU: 210 (Tinggi)\nHEMOGLOBIN: 13.2 g/dl"
        $daftarItem = collect($this->selectedRows)
            ->map(function ($r) {
                $desc = trim($r['desc']);
                $hasil = trim((string) ($r['hasil'] ?? ''));
                if ($hasil === '') {
                    return "{$desc}: -";
                }
                $penanda = trim((string) ($r['penanda'] ?? ''));

                return trim("{$desc}: {$hasil} " . trim((string) $r['unit'])) . ($penanda !== '' ? " ({$penanda})" : '');
            })
            ->implode("\n");

        // checkup_date sudah dd/mm/yyyy hh24:mi:ss dari query openDetail()
        $text = 'Hasil Lab ' . ($this->detailHeader['checkup_date'] ?? '-') . "\n" . $daftarItem;

        // Kirim event ke parent saja (->up() agar tidak broadcast global dan tidak double)
        // Langsung ke komponen EMR Pemeriksaan (pendengarnya satu-satunya). Event ini teramati sampai
        // dua kali di penerima; penerima menolak blok yang sama (terimaPenunjangLaborat) supaya tak ganda.
        $this->dispatch('laborat-kirim-penunjang', text: $text)
            ->to('pages::transaksi.rj.emr-rj.pemeriksaan.rm-pemeriksaan-rj-actions');
        $this->dispatch('toast', type: 'success', message: count($this->selectedRows) . ' item dikirim ke Penunjang.');
        $this->closeDetail();
    }

    /* =======================
     | Cetak PDF
     * ======================= */
    public function cetakLaborat(string $checkupNo): mixed
    {
        // Tombol cetak ada di baris daftar (lab.lihatHasil) & di modal detail (lab.cetak).
        if (!Gate::any(['lab.lihatHasil', 'lab.cetak'])) {
            abort(403);
        }

        $header = collect(
            DB::select(
                "
                SELECT DISTINCT a.kasir_id, a.checkup_no,
                       to_char(checkup_date,'dd/mm/yyyy hh24:mi:ss') AS checkup_date,
                       a.reg_no, reg_name, a.dr_id, dr_name,
                       sex, birth_date, c.address, kasir_name,
                       waktu_selesai_pelayanan, checkup_kesimpulan
                FROM sktxn_checkuphdrs a
                JOIN skmst_pasiens c ON a.reg_no = c.reg_no
                JOIN skmst_doctors f ON a.dr_id = f.dr_id
                LEFT JOIN skmst_kasirs g ON a.kasir_id = g.kasir_id
                WHERE a.checkup_no = :cno
            ",
                ['cno' => $checkupNo],
            ),
        )->first();

        if (!$header) {
            $this->dispatch('toast', type: 'error', message: 'Data pemeriksaan tidak ditemukan.');
            return null;
        }

        $txn = DB::select(
            "
            SELECT b.clabitem_id, clabitem_desc, clab_desc, app_seq, item_seq,
                   lab_result, unit_desc, unit_convert, item_code,
                   normal_f, normal_m, high_limit_m, high_limit_f,
                   low_limit_m, low_limit_f, lowhigh_status, lab_result_status,
                   sex, a.dr_id, dr_name, a.kasir_id, kasir_name
            FROM sktxn_checkuphdrs a
            JOIN sktxn_checkupdtls b ON a.checkup_no = b.checkup_no
            JOIN skmst_pasiens c ON a.reg_no = c.reg_no
            JOIN skmst_clabitems d ON b.clabitem_id = d.clabitem_id
            JOIN skmst_clabs e ON d.clab_id = e.clab_id
            JOIN skmst_doctors f ON a.dr_id = f.dr_id
            LEFT JOIN skmst_kasirs g ON a.kasir_id = g.kasir_id
            WHERE a.checkup_no = :cno
              AND nvl(hidden_status,'N') = 'N'
            ORDER BY app_seq, item_seq, clabitem_desc
        ",
            ['cno' => $checkupNo],
        );

        $txnLuar = DB::select(
            "
            SELECT ('  ' || labout_desc) AS labout_desc, labout_result, labout_normal
            FROM sktxn_checkuphdrs a
            JOIN sktxn_checkupoutdtls b ON a.checkup_no = b.checkup_no
            WHERE a.checkup_no = :cno
            ORDER BY labout_dtl, labout_desc
        ",
            ['cno' => $checkupNo],
        );

        $pdf = Pdf::loadView('pages.components.rekam-medis.penunjang.laboratorium-display.laboratorium-display-print', compact('header', 'txn', 'txnLuar'))->setPaper('a4', 'portrait');

        $filename = 'laborat-' . $checkupNo . '.pdf';

        return response()->streamDownload(fn() => print $pdf->output(), $filename);
    }
};

?>

<div>
    <div class="flex flex-col w-full">
        <div class="w-full mx-auto">
            <div
                class="w-full p-4 space-y-4 bg-white border border-gray-200 shadow-sm rounded-2xl dark:bg-gray-900 dark:border-gray-700">

                {{-- Tabel Pemeriksaan Laboratorium --}}
                <div class="flex flex-col my-2">
                    <div class="overflow-x-auto rounded-lg">
                        <div class="w-full">
                            <div class="mb-2 overflow-hidden shadow sm:rounded-lg">
                                <table class="w-full text-sm text-left text-gray-500 table-auto dark:text-gray-400">
                                    <thead
                                        class="text-sm text-gray-700 uppercase bg-gray-100 dark:bg-gray-700 dark:text-gray-400">
                                        <tr>
                                            <th scope="col" class="px-4 py-3">
                                                <div class="flex items-center space-x-2">
                                                    <span>Riwayat Pemeriksaan Laboratorium</span>
                                                    @if ($regNo && $this->rows->total() > 0)
                                                        <span
                                                            class="px-2 py-0.5 text-sm bg-blue-100 rounded-full text-brand">
                                                            {{ $this->rows->total() }} Pemeriksaan
                                                        </span>
                                                    @endif
                                                </div>
                                            </th>
                                        </tr>
                                    </thead>

                                    <tbody class="bg-white dark:bg-gray-800">
                                        @forelse ($this->rows as $row)
                                            <tr class="border-b group dark:border-gray-700">
                                                @php
                                                    // Status: P=Terdaftar, C=Proses, H=Selesai
                                                    $statusCode = $row->checkup_status ?? '';
                                                    $isSelesai = $statusCode === 'H';
                                                    $isProses = $statusCode === 'C';
                                                    $isTerdaftar = $statusCode === 'P';

                                                    $statusText = $isSelesai
                                                        ? 'Selesai'
                                                        : ($isProses
                                                            ? 'Proses'
                                                            : ($isTerdaftar
                                                                ? 'Terdaftar'
                                                                : '-'));
                                                    $statusClass = $isSelesai
                                                        ? 'text-green-700 bg-green-100'
                                                        : ($isProses
                                                            ? 'text-amber-700 bg-amber-100'
                                                            : 'text-gray-600 bg-gray-100');
                                                    $statusIcon = $isSelesai ? '✓' : ($isProses ? '⏳' : '📋');

                                                    // Layanan: RJ, UGD, RI (exact match)
                                                    $layanan = $row->checkup_rjri ?? '';
                                                    $isRI = $layanan === 'RI';
                                                    $isUGD = $layanan === 'UGD';
                                                    $isRJ = $layanan === 'RJ';

                                                    $layananIcon = $isRI ? '🏥' : ($isUGD ? '🚑' : '🔬');
                                                    $layananClass = $isRI
                                                        ? 'text-purple-600'
                                                        : ($isUGD
                                                            ? 'text-red-600'
                                                            : 'text-teal-600');
                                                    $layananText = $isRI
                                                        ? 'Rawat Inap'
                                                        : ($isUGD
                                                            ? 'UGD'
                                                            : ($isRJ
                                                                ? 'Rawat Jalan'
                                                                : '-'));

                                                    // Pisah list item lab
                                                    $itemList = collect(explode(',', $row->checkup_dtl_pasien ?? ''))
                                                        ->map(fn($i) => trim($i))
                                                        ->filter()
                                                        ->values();
                                                @endphp

                                                <td
                                                    class="px-4 py-4 text-gray-900 transition-colors group-hover:bg-gray-50 dark:text-gray-100 dark:group-hover:bg-gray-750">

                                                    {{-- Header Row --}}
                                                    <div class="flex items-start justify-between gap-2 flex-wrap">
                                                        <div class="flex items-center space-x-2 min-w-0 flex-1">
                                                            <span class="text-2xl">{{ $layananIcon }}</span>
                                                            <div>
                                                                <div class="flex flex-wrap items-center gap-2">
                                                                    <span
                                                                        class="font-bold {{ $layananClass }}">{{ $layananText }}</span>
                                                                    <span class="text-gray-400">|</span>
                                                                    <span
                                                                        class="font-medium">{{ $row->reg_name }}</span>

                                                                    @if ($isSelesai || $isProses || $isTerdaftar)
                                                                        <span
                                                                            class="px-2 py-0.5 text-xs font-medium rounded-full {{ $statusClass }}">
                                                                            {{ $statusIcon }} {{ $statusText }}
                                                                        </span>
                                                                    @endif
                                                                </div>
                                                                <div class="mt-0.5 text-xs text-gray-400 font-mono">
                                                                    No: {{ $row->checkup_no }}
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="text-sm text-right text-gray-500">
                                                            <div>{{ $row->checkup_date }}</div>
                                                        </div>
                                                    </div>

                                                    {{-- Daftar Item Pemeriksaan --}}
                                                    <div class="p-2 mt-3 rounded bg-gray-50 dark:bg-gray-700">
                                                        <div class="flex items-center mb-1.5 space-x-1">
                                                            <svg class="w-3 h-3 text-brand-green" fill="none"
                                                                stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                                                            </svg>
                                                            <span
                                                                class="text-xs font-semibold text-gray-600 dark:text-gray-300">Item
                                                                Pemeriksaan:</span>
                                                        </div>

                                                        @if ($itemList->isNotEmpty())
                                                            <div class="flex flex-wrap gap-1">
                                                                @foreach ($itemList->take(6) as $item)
                                                                    <span
                                                                        class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-brand-green/10 text-brand-green border border-brand-green/20">
                                                                        {{ $item }}
                                                                    </span>
                                                                @endforeach
                                                                @if ($itemList->count() > 6)
                                                                    <span
                                                                        class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-500">
                                                                        +{{ $itemList->count() - 6 }} lainnya
                                                                    </span>
                                                                @endif
                                                            </div>
                                                        @else
                                                            <span class="text-xs italic text-gray-400">Tidak ada item
                                                                pemeriksaan</span>
                                                        @endif
                                                    </div>

                                                    {{-- Actions — hanya tampil jika status Selesai (H) --}}
                                                    @can('lab.lihatHasil')
                                                        @if ($isSelesai)
                                                            <div class="flex items-center gap-2 mt-3">
                                                                {{-- Tombol Hasil Laboratorium --}}
                                                                <x-info-button type="button"
                                                                    wire:click="openDetail('{{ $row->checkup_no }}', '{{ $row->checkup_rjri }}')"
                                                                    wire:loading.attr="disabled"
                                                                    wire:target="openDetail('{{ $row->checkup_no }}', '{{ $row->checkup_rjri }}')">
                                                                    <span wire:loading.remove
                                                                        wire:target="openDetail('{{ $row->checkup_no }}', '{{ $row->checkup_rjri }}')"
                                                                        class="flex items-center gap-1">
                                                                        <svg class="w-4 h-4" fill="none"
                                                                            stroke="currentColor" viewBox="0 0 24 24">
                                                                            <path stroke-linecap="round"
                                                                                stroke-linejoin="round" stroke-width="2"
                                                                                d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                                            <path stroke-linecap="round"
                                                                                stroke-linejoin="round" stroke-width="2"
                                                                                d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                                        </svg>
                                                                        Hasil Laboratorium
                                                                    </span>
                                                                    <span wire:loading
                                                                        wire:target="openDetail('{{ $row->checkup_no }}', '{{ $row->checkup_rjri }}')"
                                                                        class="flex items-center gap-1">
                                                                        <x-loading /> Memuat...
                                                                    </span>
                                                                </x-info-button>

                                                                {{-- Tombol Cetak --}}
                                                                    <x-primary-button type="button"
                                                                        wire:click="cetakLaborat('{{ $row->checkup_no }}')"
                                                                        wire:loading.attr="disabled"
                                                                        wire:target="cetakLaborat('{{ $row->checkup_no }}')"
                                                                        class="text-sm px-3 py-1.5">
                                                                        <span wire:loading.remove
                                                                            wire:target="cetakLaborat('{{ $row->checkup_no }}')"
                                                                            class="flex items-center gap-1">
                                                                            <svg class="w-4 h-4" fill="none"
                                                                                stroke="currentColor" viewBox="0 0 24 24">
                                                                                <path stroke-linecap="round"
                                                                                    stroke-linejoin="round" stroke-width="2"
                                                                                    d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                                                            </svg>
                                                                            Cetak
                                                                        </span>
                                                                        <span wire:loading
                                                                            wire:target="cetakLaborat('{{ $row->checkup_no }}')"
                                                                            class="flex items-center gap-1">
                                                                            <x-loading /> Mencetak...
                                                                        </span>
                                                                </x-primary-button>
                                                            </div>
                                                        @endif
                                                    @endcan

                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td class="px-4 py-8 text-center">
                                                    @if ($regNo)
                                                        <svg class="w-12 h-12 mx-auto text-gray-300" fill="none"
                                                            stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2"
                                                                d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                                                        </svg>
                                                        <p class="mt-2 text-gray-500">Tidak ada data pemeriksaan
                                                            laboratorium</p>
                                                    @else
                                                        <p class="text-gray-500">Silakan pilih pasien terlebih dahulu
                                                        </p>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>

                            {{-- Pagination --}}
                            @if ($regNo && $this->rows->hasPages())
                                <div class="mt-4 overflow-hidden w-full">
                                    <div class="overflow-x-auto">
                                        {{ $this->rows->links() }}
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Toolbar Stats --}}
                <div
                    class="flex flex-wrap items-center justify-between gap-3 p-3 mb-3 bg-white border border-gray-200 rounded-lg dark:bg-gray-800 dark:border-gray-700">
                    <div class="flex items-center space-x-3">
                        <div class="flex items-center space-x-2">
                            <svg class="w-5 h-5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                            </svg>
                            <span class="text-sm font-medium">No. RM: <span
                                    class="font-semibold text-brand">{{ $regNo ?: '-' }}</span></span>
                        </div>

                        @if ($regNo)
                            <div class="flex flex-wrap gap-2">
                                <span class="px-2 py-1 text-sm rounded-full text-brand bg-brand-green/10">
                                    {{ $this->statsPemeriksaan['total'] }} Total
                                </span>
                                <span class="px-2 py-1 text-sm text-gray-600 bg-gray-100 rounded-full">
                                    📋 Terdaftar: {{ $this->statsPemeriksaan['terdaftar'] }}
                                </span>
                                <span class="px-2 py-1 text-sm rounded-full text-amber-700 bg-amber-100">
                                    ⏳ Proses: {{ $this->statsPemeriksaan['proses'] }}
                                </span>
                                <span class="px-2 py-1 text-sm rounded-full text-brand-green bg-brand-green/10">
                                    ✓ Selesai: {{ $this->statsPemeriksaan['selesai'] }}
                                </span>
                            </div>
                        @endif
                    </div>
                </div>

            </div>
        </div>
    </div>

    {{-- =============================================
         Modal Detail Hasil Laboratorium
         ============================================= --}}
    <x-modal name="laborat-detail-{{ $renderVersions['laborat-modal'] ?? 0 }}" size="full" height="full"
        focusable>
        <div class="flex flex-col"
            wire:key="{{ $this->renderKey('laborat-modal', [$selectedCheckupNo ?: 'empty']) }}">

            {{-- Modal Header --}}
            <div class="relative px-6 py-5 border-b border-gray-200 dark:border-gray-700">
                {{-- Background pattern --}}
                <div class="absolute inset-0 opacity-[0.06] dark:opacity-[0.10]"
                    style="background-image: radial-gradient(currentColor 1px, transparent 1px); background-size: 14px 14px;">
                </div>

                <div class="relative flex items-start justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-3">
                            <div
                                class="flex items-center justify-center w-10 h-10 rounded-xl bg-brand-green/10 dark:bg-brand-green/15">
                                <svg class="w-5 h-5 text-brand-green dark:text-brand-lime" fill="none"
                                    stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                                </svg>
                            </div>
                            <div>
                                <h2 class="text-xl font-semibold text-gray-900 dark:text-gray-100">
                                    🔬 Hasil Laboratorium
                                </h2>
                                @if (!empty($detailHeader))
                                    <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                                        No: <span
                                            class="font-mono font-medium">{{ $detailHeader['checkup_no'] ?? '-' }}</span>
                                        &nbsp;|&nbsp; {{ $detailHeader['reg_name'] ?? '-' }}
                                        &nbsp;|&nbsp; {{ $detailHeader['checkup_date'] ?? '-' }}
                                    </p>
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- Close button --}}
                    <x-secondary-button type="button" wire:click="closeDetail" class="!p-2">
                        <span class="sr-only">Close</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 20 20"
                            fill="currentColor">
                            <path fill-rule="evenodd"
                                d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                                clip-rule="evenodd" />
                        </svg>
                    </x-secondary-button>
                </div>
            </div>

            {{-- Modal Body --}}
            <div class="flex-1 p-5 overflow-y-auto max-h-[65vh] bg-gray-50/70 dark:bg-gray-950/20">
              <div class="max-w-4xl mx-auto">

                {{-- Identitas Pasien (mirip cetak) --}}
                @if (!empty($detailHeader))
                    @php
                        $sexDisplay = ($detailHeader['sex'] ?? '') === 'L' ? 'Laki-laki' : (($detailHeader['sex'] ?? '') === 'P' ? 'Perempuan' : '-');
                    @endphp
                    <div class="p-4 mb-4 border rounded-lg bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700">
                        <div class="grid grid-cols-2 gap-4">
                            {{-- KIRI: Pasien --}}
                            <table class="text-sm" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td class="py-0.5 text-gray-500 whitespace-nowrap">Nama Pasien</td>
                                    <td class="py-0.5 px-2">:</td>
                                    <td class="py-0.5 font-bold text-gray-800 dark:text-gray-200">{{ strtoupper($detailHeader['reg_name'] ?? '-') }}</td>
                                </tr>
                                <tr>
                                    <td class="py-0.5 text-gray-500 whitespace-nowrap">No. Rekam Medis</td>
                                    <td class="py-0.5 px-2">:</td>
                                    <td class="py-0.5 font-mono font-bold text-gray-800 dark:text-gray-200">{{ $detailHeader['reg_no'] ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td class="py-0.5 text-gray-500 whitespace-nowrap">Jenis Kelamin</td>
                                    <td class="py-0.5 px-2">:</td>
                                    <td class="py-0.5 text-gray-800 dark:text-gray-200">{{ $sexDisplay }}</td>
                                </tr>
                                <tr>
                                    <td class="py-0.5 text-gray-500 whitespace-nowrap">Tanggal Lahir</td>
                                    <td class="py-0.5 px-2">:</td>
                                    <td class="py-0.5 text-gray-800 dark:text-gray-200">{{ $detailHeader['birth_date'] ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td class="py-0.5 text-gray-500 whitespace-nowrap align-top">Alamat</td>
                                    <td class="py-0.5 px-2 align-top">:</td>
                                    <td class="py-0.5 text-gray-800 dark:text-gray-200">{{ $detailHeader['address'] ?? '-' }}</td>
                                </tr>
                            </table>
                            {{-- KANAN: Pemeriksaan --}}
                            <table class="text-sm" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td class="py-0.5 text-gray-500 whitespace-nowrap">Tanggal Pemeriksaan</td>
                                    <td class="py-0.5 px-2">:</td>
                                    <td class="py-0.5 text-gray-800 dark:text-gray-200">{{ $detailHeader['checkup_date'] ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td class="py-0.5 text-gray-500 whitespace-nowrap">Dokter Pengirim</td>
                                    <td class="py-0.5 px-2">:</td>
                                    <td class="py-0.5 font-semibold text-brand dark:text-emerald-400">{{ $detailHeader['dr_name'] ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td class="py-0.5 text-gray-500 whitespace-nowrap">Pemeriksa</td>
                                    <td class="py-0.5 px-2">:</td>
                                    <td class="py-0.5 font-semibold text-gray-800 dark:text-gray-200">{{ $detailHeader['kasir_name'] ?? '-' }}</td>
                                </tr>
                            </table>
                        </div>
                        @if (!empty($detailHeader['checkup_kesimpulan']))
                            <div class="mt-3 pt-2 border-t border-gray-100 dark:border-gray-700">
                                <span class="text-sm text-gray-500">Kesimpulan:</span>
                                <span class="ml-1 text-sm text-gray-800 dark:text-gray-200">{{ $detailHeader['checkup_kesimpulan'] }}</span>
                            </div>
                        @endif
                    </div>
                @endif

                {{-- Hasil Lab Internal --}}
                @if (!empty($detailTxn))
                    @php
                        $groupedByPanel = collect($detailTxn)->groupBy('clab_desc');
                    @endphp

                    @foreach ($groupedByPanel as $panelName => $items)
                        <div class="mb-4">
                            {{-- Panel Header --}}
                            <div class="px-3 py-1.5 text-xs font-bold text-white uppercase tracking-wide bg-gray-800 dark:bg-gray-600 rounded-t-lg">
                                {{ $panelName }}
                            </div>

                            {{-- Items Table --}}
                            <table class="w-full text-sm border-collapse">
                                <thead>
                                    <tr class="bg-gray-100 dark:bg-gray-800">
                                        <th class="border border-gray-200 dark:border-gray-700 px-3 py-1.5 text-left text-xs font-semibold text-gray-600 w-[45%]">Pemeriksaan</th>
                                        <th class="border border-gray-200 dark:border-gray-700 px-3 py-1.5 text-center text-xs font-semibold text-gray-600 w-[20%]">Hasil</th>
                                        <th class="border border-gray-200 dark:border-gray-700 px-3 py-1.5 text-center text-xs font-semibold text-gray-600 w-[25%]">Nilai Normal</th>
                                        <th class="border border-gray-200 dark:border-gray-700 px-3 py-1.5 text-center text-xs font-semibold text-gray-600 w-[10%]">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                        @foreach ($items as $item)
                                            @php
                                                $flagStatus = strtoupper(trim($item->lab_result_status ?? ''));
                                                $isHigh = in_array($flagStatus, ['H', 'HH', 'HIGH']);
                                                $isLow = in_array($flagStatus, ['L', 'LL', 'LOW']);

                                                // Semikuantitatif (lowhigh_status 'K'): kritis dari centang kategori yang cocok,
                                                // label status = label kategori (NEGATIF / BORDERLINE / POSITIF).
                                                $isKritis = false;
                                                $labelKategori = '';
                                                if (($item->lowhigh_status ?? '') === \App\Support\KategoriNilaiRujukanLab::JENIS) {
                                                    $isKritis = \App\Support\KategoriNilaiRujukanLab::kritis((string) ($item->clabitem_id ?? ''), (string) ($item->lab_result ?? ''));
                                                    $labelKategori = \App\Support\KategoriNilaiRujukanLab::labelHasil((string) ($item->clabitem_id ?? ''), (string) ($item->lab_result ?? ''));
                                                }

                                                $rowClass = $isKritis
                                                    ? 'bg-rose-100 dark:bg-rose-900/30 ring-1 ring-rose-300 dark:ring-rose-700'
                                                    : ($isHigh
                                                    ? 'bg-red-50 dark:bg-red-900/10'
                                                    : ($isLow
                                                        ? 'bg-blue-50 dark:bg-blue-900/10'
                                                        : 'bg-white dark:bg-gray-800'));

                                                $hasilClass = $isHigh
                                                    ? 'font-bold text-red-600'
                                                    : ($isLow
                                                        ? 'font-bold text-blue-600'
                                                        : 'text-gray-800 dark:text-gray-200');

                                                $sex = strtoupper($item->sex ?? 'L');
                                                $useConvert = ($item->lowhigh_status ?? '') === 'Y';
                                                $unitConvert = $useConvert ? (floatval($item->unit_convert ?? 1) ?: 1) : 1;
                                                $unitDesc = $item->unit_desc ?? '';

                                                // Hasil * unit_convert + satuan
                                                $labResult = $item->lab_result ?? '';
                                                if ($labResult !== '' && $labResult !== null && $useConvert && is_numeric($labResult)) {
                                                    $displayVal = floatval($labResult) * $unitConvert;
                                                    $hasilDisplay = ($unitConvert >= 1000)
                                                        ? number_format($displayVal, 0, ',', ',')
                                                        : rtrim(rtrim(number_format(round($displayVal, 2), 2, '.', ''), '0'), '.');
                                                } else {
                                                    $hasilDisplay = $labResult !== '' ? $labResult : '-';
                                                }
                                                $hasilFull = $hasilDisplay !== '-' ? trim($hasilDisplay . '  ' . $unitDesc) : '-';

                                                // Nilai Normal * unit_convert + satuan
                                                $normalLow = $sex === 'P' ? $item->low_limit_f ?? '' : $item->low_limit_m ?? '';
                                                $normalHigh = $sex === 'P' ? $item->high_limit_f ?? '' : $item->high_limit_m ?? '';

                                                $fmtLimit = function ($val) use ($unitConvert) {
                                                    $r = floatval($val) * $unitConvert;
                                                    return $unitConvert >= 1000
                                                        ? number_format($r, 0, ',', ',')
                                                        : rtrim(rtrim(number_format(round($r, 2), 2, '.', ''), '0'), '.');
                                                };

                                                if ($useConvert && $normalLow !== '' && $normalHigh !== '') {
                                                    $normalRange = $fmtLimit($normalLow) . ' – ' . $fmtLimit($normalHigh) . '  ' . $unitDesc;
                                                } elseif ($useConvert && $normalLow === '' && $normalHigh !== '') {
                                                    $normalRange = '> ' . $fmtLimit($normalHigh) . '  ' . $unitDesc;
                                                } elseif ($useConvert && $normalLow !== '' && $normalHigh === '') {
                                                    $normalRange = '< ' . $fmtLimit($normalLow) . '  ' . $unitDesc;
                                                } else {
                                                    $normalVal = $sex === 'P' ? ($item->normal_f ?? '') : ($item->normal_m ?? '');
                                                    $normalRange = $normalVal !== '' ? trim($normalVal . '  ' . $unitDesc) : '-';
                                                }

                                                // Status label
                                                $statusLabel = $isHigh ? 'Tinggi' : ($isLow ? 'Rendah' : ($labelKategori !== '' ? $labelKategori : ($flagStatus === 'R' ? 'Abnormal' : ($flagStatus === 'B' ? 'Borderline' : ''))));
                                            @endphp
                                            @php
                                                $itemId = trim($item->clabitem_id ?? '');
                                                $itemDesc = trim($item->clabitem_desc ?? '');
                                                $isChecked = $itemId ? $this->isRowSelected($itemId) : false;
                                                $isHeader = $itemId === '' || str_starts_with($itemDesc, '*');
                                            @endphp
                                            @if ($isHeader)
                                                <tr class="bg-gray-50 dark:bg-gray-700/60 font-semibold">
                                                    <td class="border border-gray-200 dark:border-gray-700 px-3 py-1.5 text-gray-700 dark:text-gray-300">
                                                        {{ $itemDesc }}
                                                    </td>
                                                    <td colspan="3" class="border border-gray-200 dark:border-gray-700 px-3 py-1.5"></td>
                                                </tr>
                                            @else
                                                <tr wire:key="lab-row-{{ $itemId }}"
                                                    wire:click="rowSelected('{{ $itemId }}')"
                                                    class="{{ $rowClass }} {{ $isChecked ? 'ring-2 ring-inset ring-brand-lime bg-brand-green/5 dark:bg-brand-green/10' : 'hover:bg-gray-50 dark:hover:bg-gray-700/50' }} cursor-pointer select-none transition-colors">
                                                    <td class="border border-gray-200 dark:border-gray-700 px-3 py-1.5 text-gray-700 dark:text-gray-300">
                                                        {{ $itemDesc }}
                                                    </td>
                                                    <td class="border border-gray-200 dark:border-gray-700 px-3 py-1.5 text-center {{ $hasilClass }}">
                                                        {{ $hasilFull }}
                                                    </td>
                                                    <td class="border border-gray-200 dark:border-gray-700 px-3 py-1.5 text-xs text-center text-gray-500">
                                                        {{ $normalRange }}
                                                    </td>
                                                    <td class="border border-gray-200 dark:border-gray-700 px-3 py-1.5 text-center text-xs">
                                                        @if ($isHigh)
                                                            <span class="font-bold text-red-600">Tinggi</span>
                                                        @elseif ($isLow)
                                                            <span class="font-bold text-blue-600">Rendah</span>
                                                        @elseif ($labelKategori !== '')
                                                            <span @class([
                                                                'font-bold',
                                                                'text-orange-600' => $flagStatus === 'R',
                                                                'text-amber-700 dark:text-amber-400' => $flagStatus === 'B',
                                                                'text-green-700 dark:text-green-400' => $flagStatus === '',
                                                            ])>{{ $labelKategori }}</span>
                                                        @elseif ($flagStatus === 'R')
                                                            <span class="font-bold text-orange-600">Abnormal</span>
                                                        @elseif ($flagStatus === 'B')
                                                            <span class="font-bold text-amber-700 dark:text-amber-400">Borderline</span>
                                                        @elseif (trim((string) ($item->lab_result ?? '')) !== '')
                                                            {{-- Normal disimpan NULL: hasil terisi tanpa penanda = Normal --}}
                                                            <span class="text-green-700 dark:text-green-400">Normal</span>
                                                        @endif
                                                        @if ($isKritis)
                                                            <div class="mt-1"><x-badge variant="danger">KRITIS</x-badge></div>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endif
                                        @endforeach
                                    </tbody>
                                </table>
                        </div>
                    @endforeach
                @endif

                {{-- Hasil Lab Luar --}}
                @if (!empty($detailTxnLuar))
                    <div class="mt-4">
                        <div class="px-3 py-1.5 text-xs font-bold text-white uppercase tracking-wide bg-orange-700 rounded-t-lg">
                            Laboratorium Luar / Rujukan
                        </div>
                        <table class="w-full text-sm border-collapse">
                            <thead>
                                <tr class="bg-gray-100 dark:bg-gray-800">
                                    <th class="border border-gray-200 dark:border-gray-700 px-3 py-1.5 text-left text-xs font-semibold text-gray-600 w-[45%]">Pemeriksaan</th>
                                    <th class="border border-gray-200 dark:border-gray-700 px-3 py-1.5 text-center text-xs font-semibold text-gray-600 w-[30%]">Hasil</th>
                                    <th class="border border-gray-200 dark:border-gray-700 px-3 py-1.5 text-left text-xs font-semibold text-gray-600 w-[25%]">Nilai Normal</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($detailTxnLuar as $luar)
                                    <tr class="bg-white dark:bg-gray-800">
                                        <td class="border border-gray-200 dark:border-gray-700 px-3 py-1.5 text-gray-700 dark:text-gray-300">
                                            {{ trim($luar->labout_desc) }}</td>
                                        <td class="border border-gray-200 dark:border-gray-700 px-3 py-1.5 font-medium text-center text-gray-800 dark:text-gray-200">
                                            {{ $luar->labout_result ?? '-' }}</td>
                                        <td class="border border-gray-200 dark:border-gray-700 px-3 py-1.5 text-xs text-gray-500">
                                            {{ $luar->labout_normal ?? '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if (empty($detailTxn) && empty($detailTxnLuar))
                    <div class="py-8 text-center text-gray-400">
                        <svg class="w-12 h-12 mx-auto mb-2 text-gray-300" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                        </svg>
                        <p>Belum ada data hasil pemeriksaan</p>
                    </div>
                @endif
              </div>
            </div>

            {{-- Modal Footer --}}
            <div
                class="sticky bottom-0 z-10 px-6 py-4 bg-white border-t border-gray-200 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex items-center justify-between gap-3">

                    {{-- Kiri: info selected rows --}}
                    <div>
                        @if (count($selectedRows) > 0)
                            <span
                                class="inline-flex items-center gap-1.5 px-3 py-1 text-sm font-medium text-brand-green bg-brand-green/10 border border-brand-green/30 rounded-full">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M5 13l4 4L19 7" />
                                </svg>
                                {{ count($selectedRows) }} item dipilih
                            </span>
                        @else
                            <span class="text-xs italic text-gray-400">Klik baris untuk memilih item</span>
                        @endif
                    </div>

                    {{-- Kanan: action buttons --}}
                    <div class="flex items-center gap-3">
                        <x-secondary-button wire:click="closeDetail">
                            <x-ikon nama="batal" /> Tutup
                        </x-secondary-button>

                        {{-- Kirim ke Penunjang — tampil jika ada yang dipilih --}}
                        @if (count($selectedRows) > 0)
                            <x-info-button type="button" wire:click="kirimKePenunjang" wire:loading.attr="disabled"
                                wire:target="kirimKePenunjang">
                                <span wire:loading.remove wire:target="kirimKePenunjang"
                                    class="flex items-center gap-1">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M13 10V3L4 14h7v7l9-11h-7z" />
                                    </svg>
                                    Kirim ke Penunjang
                                </span>
                                <span wire:loading wire:target="kirimKePenunjang" class="flex items-center gap-1">
                                    <x-loading /> Mengirim...
                                </span>
                            </x-info-button>
                        @endif

                        @can('lab.cetak')
                            @if (!empty($selectedCheckupNo))
                                <x-primary-button type="button" wire:click="cetakLaborat('{{ $selectedCheckupNo }}')"
                                    wire:loading.attr="disabled">
                                    <span wire:loading.remove wire:target="cetakLaborat" class="flex items-center gap-1">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                        </svg>
                                        Cetak Hasil
                                    </span>
                                    <span wire:loading wire:target="cetakLaborat" class="flex items-center gap-1">
                                        <x-loading /> Mencetak...
                                    </span>
                                </x-primary-button>
                            @endif
                        @endcan
                    </div>
                </div>
            </div>

        </div>
    </x-modal>

</div>
