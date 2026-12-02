<?php

/**
 * Kartu Stock Non-Medis (Read-only + opname).
 *
 * Equivalent dgn form Oracle Forms SKVIEW_SALDOAWALSTOCKSNON + tab IOSTOCKWHSNON:
 *   - Pilih tahun & produk non-medis (ATK / RT — stok tunggal, no transfer)
 *   - Tampilkan saldo awal (SKTXN_SALDOAWALSTOCKSNON.sa_stockwh) +
 *     mutasi tahun berjalan (qty_d - qty_k, App\Support\Keuangan\MutasiStok) = saldo akhir
 *   - List history mutasi: txn_status RCV=BELI SUPPLIER, SO=OPNAME
 *
 * Sumber tabel (klinik pratama, lokasi GUDANG NON-MEDIS):
 *   - SKMST_PRODUCTNONS           (master barang non-medis)
 *   - SKTXN_SALDOAWALSTOCKSNON    (saldo awal per tahun: SA_YEAR+PRODUCT_ID)
 *   - SKTXN_RCVHDRNONS/RCVDTLNONS, SOWHSNON (mutasi in/out lewat MutasiStok — dulu view SKVIEW_IOSTOCKWHSNON)
 *   - SKTXN_SOWHSNON              (insert mutasi stock opname non-medis, pakai kasir_id)
 *
 * Catatan stok: tabel non-medis TIDAK punya trigger legacy (beda dari medis).
 * Maka saat insert SO, aplikasi WAJIB ikut menyesuaikan SKMST_PRODUCTNONS.qty_box
 * dalam transaksi yang sama (lihat simpanOpname()).
 */

use Livewire\Component;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Support\Keuangan\MutasiStok;

new class extends Component {
    use WithPagination;

    public string $year;
    public string $searchProduct = '';      // filter master list (kode/nama)
    public int    $itemsPerPage  = 25;
    #[Locked] // dipilih lewat selectProduct(); kunci produk yang ditulis stock opname
    public ?string $productId = null;
    public ?array $product = null;

    /* ── Stock Opname (port Oracle Forms edit_saldo flow) ── */
    public string $editSaldo = '0';
    public ?int $stockFisik = null;

    public function mount(): void
    {
        $this->year = (string) Carbon::now()->year;
    }

    public function updatedYear(): void
    {
        unset($this->mutations, $this->saldo, $this->productList);
        $this->resetPage();
    }

    public function updatedSearchProduct(): void
    {
        $this->resetPage();
        unset($this->productList);
    }

    public function updatedItemsPerPage(): void
    {
        $this->resetPage();
    }

    public function selectProduct(string $productId): void
    {
        $this->productId = $productId;
        $this->loadProduct();
        $this->reset(['editSaldo', 'stockFisik']);
        unset($this->mutations, $this->mutationsWithBalance, $this->saldo);
    }

    public function clearProduct(): void
    {
        $this->reset(['productId', 'product', 'editSaldo', 'stockFisik']);
    }

    /* ── Master list semua produk non-medis dengan saldo per year ── */
    #[Computed]
    public function productList()
    {
        $query = DB::table('skmst_productnons as p')
            ->leftJoin('sktxn_saldoawalstocksnon as s', function ($j) {
                $j->on('s.product_id', '=', 'p.product_id')
                  ->where('s.sa_year', '=', $this->year);
            })
            ->select([
                'p.product_id',
                'p.product_name',
                'p.qty_box',
                'p.limit_stock',
                'p.active_status',
                DB::raw('NVL(s.sa_stockwh,0) as saldo_awal'),
            ])
            ->where('p.active_status', '1');

        if ($this->searchProduct !== '') {
            $kw = mb_strtoupper(trim($this->searchProduct));
            $query->where(function ($q) use ($kw) {
                $q->whereRaw('UPPER(p.product_id) LIKE ?', ["%{$kw}%"])
                  ->orWhereRaw('UPPER(p.product_name) LIKE ?', ["%{$kw}%"]);
            });
        }

        $halaman = $query->orderBy('p.product_name')->paginate($this->itemsPerPage);

        // Masuk/keluar tahun itu hanya untuk produk di halaman ini — dari tabel transaksi langsung
        // (MutasiStok, pengganti view SKVIEW_IOSTOCKWHSNON, 2026-12-02).
        $mutasi = MutasiStok::perProduk(MutasiStok::JENIS_NON_MEDIS, "{$this->year}-01-01", ((int) $this->year + 1) . '-01-01',
            $halaman->getCollection()->pluck('product_id')->all());
        $halaman->getCollection()->transform(function ($p) use ($mutasi) {
            $m = $mutasi[(string) $p->product_id] ?? ['masuk' => 0.0, 'keluar' => 0.0];
            $p->masuk = $m['masuk'];
            $p->keluar = $m['keluar'];
            $p->saldo_akhir = (float) $p->saldo_awal + $m['masuk'] - $m['keluar'];

            return $p;
        });

        return $halaman;
    }

    /* ── Stock Opname (port Oracle Forms NEW logic) ──
     * Tidak adjust saldo awal — INSERT mutasi opname ke SKTXN_SOWHSNON:
     *   updatestock := mutasi + saldo_awal - stock_fisik   (= saldo_akhir_db - stock_fisik)
     *   updatestock > 0 → stock fisik kurang → INSERT (so_d=0, so_k=updatestock)   [keluar]
     *   updatestock < 0 → stock fisik lebih → INSERT (so_d=|updatestock|, so_k=0)  [masuk]
     *   updatestock = 0 → no-op (tidak ada selisih)
     * Hanya boleh opname tahun berjalan.
     *
     * PENTING: tabel non-medis TIDAK punya trigger legacy → qty_box di master
     * SKMST_PRODUCTNONS WAJIB ikut disesuaikan di transaksi yang sama.
     */
    public function simpanOpname(): void
    {
        if (!auth()->user()?->can('gudang.nonMedis')) {
            $this->dispatch('toast', type: 'error', message: 'Anda tidak memiliki akses untuk menyimpan stock opname.');
            return;
        }

        if ($this->editSaldo !== '1') {
            $this->dispatch('toast', type: 'error', message: 'Aktifkan toggle "Edit Saldo" terlebih dahulu sebelum menyimpan.');
            return;
        }

        if (!$this->productId) {
            $this->dispatch('toast', type: 'error', message: 'Pilih produk terlebih dahulu.');
            return;
        }

        if ($this->stockFisik === null || $this->stockFisik < 0) {
            $this->dispatch('toast', type: 'error', message: 'Stock fisik wajib diisi (≥ 0).');
            return;
        }

        // Hanya boleh opname tahun berjalan
        $currentYear = (string) Carbon::now()->year;
        if ($this->year !== $currentYear) {
            $this->dispatch('toast', type: 'error',
                message: "Data terkunci. Opname hanya boleh dilakukan untuk tahun berjalan ({$currentYear}).");
            return;
        }

        // Resolve kasir_id (konvensi klinik — sktxn_sowhsnon pakai kasir_id, bukan emp_id)
        $kasirId = auth()->user()->kasir_id ?? null;
        if (!$kasirId) {
            $this->dispatch('toast', type: 'error',
                message: 'Profil kasir Anda belum di-mapping (kasir_id). Hubungi admin via User Control.');
            return;
        }

        $selisih = $this->saldo['akhir'] - (int) $this->stockFisik;

        if ($selisih === 0) {
            $this->dispatch('toast', type: 'info', message: 'Stock fisik sama dengan catatan — tidak ada selisih untuk dicatat.');
            $this->editSaldo = '0';
            $this->stockFisik = null;
            return;
        }

        try {
            DB::transaction(function () use ($selisih, $kasirId) {
                // Generate so_no = NVL(MAX(so_no),0)+1
                $soNo = (int) (DB::table('sktxn_sowhsnon')->max('so_no') ?? 0) + 1;

                $payload = [
                    'product_id' => $this->productId,
                    'so_no'      => $soNo,
                    'so_date'    => DB::raw('SYSDATE'),
                    'kasir_id'   => $kasirId,
                    'so_desc'    => 'SO',
                ];

                if ($selisih > 0) {
                    // Stock fisik KURANG dari catatan → keluar (so_k)
                    $payload['so_d'] = 0;
                    $payload['so_k'] = $selisih;
                } else {
                    // Stock fisik LEBIH dari catatan → masuk (so_d)
                    $payload['so_d'] = abs($selisih);
                    $payload['so_k'] = 0;
                }

                DB::table('sktxn_sowhsnon')->insert($payload);

                // ── SYNC qty_box master (no legacy trigger di non-medis) ──
                // selisih > 0 → fisik KURANG → stok berkurang → decrement qty_box
                // selisih < 0 → fisik LEBIH  → stok bertambah → increment qty_box
                if ($selisih > 0) {
                    DB::table('skmst_productnons')
                        ->where('product_id', $this->productId)
                        ->decrement('qty_box', $selisih);
                } else {
                    DB::table('skmst_productnons')
                        ->where('product_id', $this->productId)
                        ->increment('qty_box', abs($selisih));
                }
            });

            $arah = $selisih > 0 ? 'kurang ' . number_format($selisih, 0, ',', '.') : 'lebih ' . number_format(abs($selisih), 0, ',', '.');
            $this->dispatch('toast', type: 'success',
                message: "Opname disimpan. Stock fisik {$arah} dari catatan — selisih dicatat sebagai mutasi SO.");

            $this->stockFisik = null;
            $this->editSaldo = '0';
            $this->loadProduct(); // refresh qty_box master yang baru disesuaikan
            unset($this->saldo, $this->mutations, $this->mutationsWithBalance);
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal simpan opname: ' . $e->getMessage());
        }
    }

    protected function loadProduct(): void
    {
        if (!$this->productId) return;

        $row = DB::table('skmst_productnons as p')
            ->leftJoin('skmst_uoms as u', 'p.uom_id', '=', 'u.uom_id')
            ->select([
                'p.product_id', 'p.product_name',
                'p.cost_price', 'p.qty_box', 'p.limit_stock',
                'p.uom_id', 'u.uom_desc',
            ])
            ->where('p.product_id', $this->productId)
            ->first();

        $this->product = $row ? (array) $row : null;
    }

    /* ── Saldo summary utk product+year terpilih ── */
    #[Computed]
    public function saldo(): array
    {
        if (!$this->productId) {
            return ['awal' => 0, 'masuk' => 0, 'keluar' => 0, 'akhir' => 0];
        }

        $awal = (int) (DB::table('sktxn_saldoawalstocksnon')
            ->where('product_id', $this->productId)
            ->where('sa_year', $this->year)
            ->sum('sa_stockwh') ?? 0);

        $mut = MutasiStok::perProduk(MutasiStok::JENIS_NON_MEDIS, "{$this->year}-01-01", ((int) $this->year + 1) . '-01-01',
            [$this->productId])[(string) $this->productId] ?? ['masuk' => 0, 'keluar' => 0];

        $masuk  = (int) $mut['masuk'];
        $keluar = (int) $mut['keluar'];

        return [
            'awal'   => $awal,
            'masuk'  => $masuk,
            'keluar' => $keluar,
            'akhir'  => $awal + $masuk - $keluar,
        ];
    }

    /* ── List mutasi (history) per product+year ──
     * Query ASC dulu (utk hitung running balance dari saldo awal),
     * di mutationsWithBalance dibalik jadi DESC supaya tampil terbaru di atas.
     */
    #[Computed]
    public function mutations()
    {
        if (!$this->productId) return collect();

        // Dari tabel transaksi langsung (MutasiStok, pengganti view SKVIEW_IOSTOCKWHSNON, 2026-12-02).
        return MutasiStok::riwayat(MutasiStok::JENIS_NON_MEDIS, (string) $this->productId,
            "{$this->year}-01-01", ((int) $this->year + 1) . '-01-01');
    }

    /**
     * Mapping txn_status → keterangan (non-medis: hanya RCV + SO).
     */
    public static function statusLabel(string $status): array
    {
        return match ($status) {
            'RCV' => ['Beli Supplier', 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300'],
            'SO'  => ['Stock Opname', 'bg-purple-100 text-purple-800 dark:bg-purple-900/30 dark:text-purple-300'],
            'KLR' => ['Keluar ke Ruangan', 'bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-300'],
            default => [$status ?: '—', 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300'],
        };
    }

    /* ── Saldo berjalan per row (running balance) ──
     * Compute pakai urut ASC (oldest first) supaya saldo benar,
     * lalu reverse jadi DESC utk display (terbaru di atas).
     */
    #[Computed]
    public function mutationsWithBalance()
    {
        $running = $this->saldo['awal'];
        $rows = $this->mutations->map(function ($r) use (&$running) {
            $running += (int) $r->qty_d - (int) $r->qty_k;
            return (object) [
                ...((array) $r),
                'saldo' => $running,
            ];
        });

        return $rows->reverse()->values();
    }
};
?>

<div>
    <x-page-title
        title="Kartu Stock — Non-Medis"
        subtitle="Riwayat mutasi stok barang non-medis per produk per tahun (stok tunggal)" />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-white dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-4 pb-6 space-y-4">

            {{-- TOOLBAR: tahun + search produk + per page --}}
            <div class="sticky z-30 px-4 py-3 bg-white border border-gray-200 shadow-sm rounded-2xl top-20 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex flex-wrap items-end gap-3">
                    <div class="w-28">
                        <x-input-label value="Tahun" :required="true" />
                        <x-text-input type="number" wire:model.live.debounce.500ms="year"
                            class="mt-1" min="2020" max="2099" />
                    </div>
                    <div class="flex-1 min-w-[200px]">
                        <x-input-label value="Cari Produk" />
                        <x-text-input wire:model.live.debounce.300ms="searchProduct"
                            placeholder="Ketik kode / nama produk..." class="w-full mt-1" />
                    </div>
                    <div class="w-24">
                        <x-input-label value="Per hal." />
                        <x-select-input wire:model.live="itemsPerPage" class="mt-1">
                            <option value="10">10</option>
                            <option value="25">25</option>
                            <option value="50">50</option>
                            <option value="100">100</option>
                        </x-select-input>
                    </div>
                </div>
            </div>

            {{-- MAIN GRID: KIRI = list produk (col-4) | KANAN = detail (col-8) --}}
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-12">

                {{-- KIRI: LIST PRODUK --}}
                <div class="lg:col-span-4 bg-white border border-gray-200 shadow-sm rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                    <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                        <h3 class="text-base font-semibold text-gray-900 dark:text-gray-100">
                            Daftar Barang Non-Medis
                        </h3>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Klik baris untuk lihat detail kartu stock {{ $year }}
                        </p>
                    </div>

                    <div class="overflow-x-auto max-h-[calc(100dvh-300px)] overflow-y-auto">
                        <table class="ds-table">
                            <thead class="sticky top-0 z-10">
                                <tr>
                                    <th>Produk</th>
                                    <th class="text-right">Saldo {{ $year }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($this->productList as $row)
                                    @php
                                        $isActive = $productId === $row->product_id;
                                        $belowMin = ($row->limit_stock ?? 0) > 0 && $row->saldo_akhir < $row->limit_stock;
                                    @endphp
                                    <tr wire:key="prod-non-{{ $row->product_id }}"
                                        wire:click="selectProduct('{{ $row->product_id }}')"
                                        class="cursor-pointer transition-colors
                                            {{ $isActive ? 'bg-brand/10 dark:bg-brand-lime/15' : 'hover:bg-gray-50 dark:hover:bg-gray-800/60' }}">
                                        <td>
                                            <div class="font-medium text-gray-900 dark:text-gray-100 line-clamp-1">{{ $row->product_name }}</div>
                                            <div class="font-mono text-xs text-gray-400">{{ $row->product_id }}</div>
                                        </td>
                                        <td class="text-right whitespace-nowrap">
                                            <div class="font-mono font-semibold {{ $belowMin ? 'text-rose-600 dark:text-rose-400' : 'text-gray-900 dark:text-gray-100' }}">
                                                {{ number_format($row->saldo_akhir, 0, ',', '.') }}
                                            </div>
                                            @if ($belowMin)
                                                <div class="text-[10px] text-rose-600 dark:text-rose-400">⚠ &lt; {{ number_format($row->limit_stock, 0, ',', '.') }}</div>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="2" class="px-4 py-12 text-center text-gray-500 dark:text-gray-400">
                                            Tidak ada produk yang cocok.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="sticky bottom-0 z-10 px-3 py-2 text-xs bg-white border-t border-gray-200 rounded-b-2xl dark:bg-gray-900 dark:border-gray-700">
                        {{ $this->productList->links() }}
                    </div>
                </div>

                {{-- KANAN: DETAIL --}}
                <div class="lg:col-span-8">
                    @if ($productId && $product)
                        {{-- Sub-grid dalam kanan: history (col-7) + info+opname (col-5) --}}
                        <div class="grid grid-cols-1 gap-4 lg:grid-cols-12">

                    {{-- HISTORY MUTASI (kiri dlm panel kanan) --}}
                    <div class="lg:col-span-7 bg-white border border-gray-200 shadow-sm rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                        <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                            <h3 class="text-base font-semibold text-gray-900 dark:text-gray-100">
                                History Mutasi {{ $year }}
                            </h3>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                Saldo Awal: <span class="font-mono text-gray-700 dark:text-gray-300">{{ number_format($this->saldo['awal'], 0, ',', '.') }}</span>
                                &middot; Total Mutasi: {{ $this->mutations->count() }} transaksi
                            </p>
                        </div>

                        <div class="overflow-x-auto max-h-[calc(100dvh-380px)] overflow-y-auto">
                            {{-- Tanggal + jenis + keterangan disatukan supaya Masuk/Keluar/Saldo tak terdorong ke
                                 luar layar (panel tengah sempit) — tanpa scroll samping. --}}
                            <table class="ds-table ds-table-rapat">
                                <thead class="sticky top-0 z-10">
                                    <tr>
                                        <th>Transaksi</th>
                                        <th class="text-right text-emerald-700">Masuk</th>
                                        <th class="text-right text-rose-700">Keluar</th>
                                        <th class="text-right">Saldo</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($this->mutationsWithBalance as $row)
                                        @php
                                            [$label, $badgeClass] = $this::statusLabel($row->txn_status);
                                            $ket = match ($row->txn_status) {
                                                'RCV' => 'BELI SUPPLIER ' . $row->txn_no,
                                                'SO'  => 'OPNAME #' . $row->txn_no,
                                                'KLR' => 'PENGELUARAN #' . $row->txn_no,
                                                default => $row->txn_status . ' ' . $row->txn_no,
                                            };
                                        @endphp
                                        <tr wire:key="kartu-stock-non-mut-{{ $row->txn_status }}-{{ $row->txn_no ?? $loop->index }}" class="hover:bg-gray-50 dark:hover:bg-gray-800/60">
                                            <td>
                                                <div class="font-mono text-xs text-muted">{{ $row->txn_date_display }}</div>
                                                <div class="mt-0.5 flex flex-wrap items-center gap-1.5">
                                                    <span class="px-2 py-0.5 text-xs rounded-full whitespace-nowrap {{ $badgeClass }}">{{ $label }}</span>
                                                    <span class="text-sm">{{ $ket }}</span>
                                                </div>
                                            </td>
                                            <td class="ds-td-token text-right text-emerald-700">
                                                {{ $row->qty_d > 0 ? number_format($row->qty_d, 0, ',', '.') : '-' }}
                                            </td>
                                            <td class="ds-td-token text-right text-rose-700">
                                                {{ $row->qty_k > 0 ? number_format($row->qty_k, 0, ',', '.') : '-' }}
                                            </td>
                                            <td class="ds-td-strong ds-td-token text-right">{{ number_format($row->saldo, 0, ',', '.') }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="px-4 py-12 text-center text-gray-500 dark:text-gray-400">
                                                Tidak ada mutasi di tahun {{ $year }}.
                                            </td>
                                        </tr>
                                    @endforelse

                                    {{-- Row penutup: saldo awal (paling bawah karena urut DESC) --}}
                                    <tr class="bg-gray-50/50 dark:bg-gray-800/30">
                                        <td>
                                            <div class="font-mono text-xs text-muted">01/01/{{ $year }}</div>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-1.5">
                                                <span class="px-2 py-0.5 text-xs rounded-full bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-200">SALDO AWAL</span>
                                                <span class="text-sm italic text-gray-500">Saldo awal tahun {{ $year }}</span>
                                            </div>
                                        </td>
                                        <td class="ds-td-meta text-right">-</td>
                                        <td class="ds-td-meta text-right">-</td>
                                        <td class="ds-td-strong ds-td-token text-right">{{ number_format($this->saldo['awal'], 0, ',', '.') }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- DATA BARANG + SALDO + OPNAME (kanan dlm panel kanan) --}}
                    <div class="lg:col-span-5 space-y-4">
                        {{-- Card: Data Barang --}}
                        <div class="bg-white border border-gray-200 shadow-sm rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                                <h3 class="text-base font-semibold text-gray-900 dark:text-gray-100">Data Barang</h3>
                            </div>
                            <div class="px-5 py-4 space-y-3 text-sm">
                                <div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">Kode Produk</div>
                                    <div class="font-mono font-semibold text-gray-900 dark:text-gray-100">{{ $product['product_id'] ?? '-' }}</div>
                                </div>
                                <div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">Nama Produk</div>
                                    <div class="font-semibold text-gray-900 dark:text-gray-100">{{ $product['product_name'] ?? '-' }}</div>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <div class="text-xs text-gray-500 dark:text-gray-400">Satuan</div>
                                        <div class="text-gray-700 dark:text-gray-200">{{ $product['uom_desc'] ?? ($product['uom_id'] ?? '-') }}</div>
                                    </div>
                                    <div>
                                        <div class="text-xs text-gray-500 dark:text-gray-400">Stok Master (qty_box)</div>
                                        <div class="font-mono text-gray-700 dark:text-gray-200">{{ number_format($product['qty_box'] ?? 0, 0, ',', '.') }}</div>
                                    </div>
                                    <div>
                                        <div class="text-xs text-gray-500 dark:text-gray-400">Min Stock</div>
                                        <div class="font-mono text-gray-700 dark:text-gray-200">{{ number_format($product['limit_stock'] ?? 0, 0, ',', '.') }}</div>
                                    </div>
                                    <div>
                                        <div class="text-xs text-gray-500 dark:text-gray-400">Harga Beli</div>
                                        <div class="font-mono text-gray-700 dark:text-gray-200">Rp {{ number_format($product['cost_price'] ?? 0, 0, ',', '.') }}</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Card: Saldo Stock --}}
                        <div class="bg-white border border-gray-200 shadow-sm rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                                <h3 class="text-base font-semibold text-gray-900 dark:text-gray-100">Saldo Stock {{ $year }}</h3>
                            </div>
                            <div class="px-5 py-4 space-y-3 text-sm">
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-500 dark:text-gray-400">Saldo Awal</span>
                                    <span class="font-mono font-semibold text-gray-900 dark:text-gray-100">{{ number_format($this->saldo['awal'], 0, ',', '.') }}</span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-500 dark:text-gray-400">Total Masuk</span>
                                    <span class="font-mono font-semibold text-emerald-600 dark:text-emerald-400">+ {{ number_format($this->saldo['masuk'], 0, ',', '.') }}</span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-500 dark:text-gray-400">Total Keluar</span>
                                    <span class="font-mono font-semibold text-rose-600 dark:text-rose-400">− {{ number_format($this->saldo['keluar'], 0, ',', '.') }}</span>
                                </div>
                                <hr class="border-gray-200 dark:border-gray-700" />
                                <div class="flex items-center justify-between p-3 -mx-2 rounded-xl bg-brand/5 dark:bg-brand-lime/10">
                                    <span class="font-semibold text-gray-900 dark:text-gray-100">Saldo Akhir</span>
                                    <span class="font-mono text-2xl font-bold {{ $this->saldo['akhir'] < ($product['limit_stock'] ?? 0) ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-700 dark:text-emerald-400' }}">
                                        {{ number_format($this->saldo['akhir'], 0, ',', '.') }}
                                    </span>
                                </div>
                                @if (($product['limit_stock'] ?? 0) > 0 && $this->saldo['akhir'] < $product['limit_stock'])
                                    <div class="px-3 py-2 text-xs border rounded-lg border-rose-200 bg-rose-50 text-rose-700 dark:bg-rose-950/30 dark:border-rose-700 dark:text-rose-400">
                                        ⚠ Stock di bawah minimum ({{ number_format($product['limit_stock'], 0, ',', '.') }})
                                    </div>
                                @endif
                            </div>
                        </div>

                        {{-- Card: Stock Opname --}}
                        @can('gudang.nonMedis')
                            @php $isCurrentYear = $year === (string) now()->year; @endphp
                            <div class="bg-white border-2 border-amber-200 shadow-sm rounded-2xl dark:border-amber-700 dark:bg-gray-900">
                                <div class="px-5 py-4 border-b border-amber-200 dark:border-amber-700 bg-amber-50/50 dark:bg-amber-950/20">
                                    <div class="flex items-center justify-between gap-3">
                                        <h3 class="text-base font-semibold text-amber-900 dark:text-amber-200">
                                            Stock Opname
                                        </h3>
                                        <x-toggle wire:model.live="editSaldo" trueValue="1" falseValue="0"
                                            :disabled="!$isCurrentYear">
                                            {{ $editSaldo === '1' ? 'Edit Aktif' : 'Edit Terkunci' }}
                                        </x-toggle>
                                    </div>
                                    @if (!$isCurrentYear)
                                        <p class="mt-1 text-xs text-rose-700 dark:text-rose-400">
                                            ⛔ Data terkunci. Opname hanya boleh tahun berjalan ({{ now()->year }}).
                                        </p>
                                    @else
                                        <p class="mt-1 text-xs text-amber-800/80 dark:text-amber-300/80">
                                            Selisih dicatat sebagai mutasi <strong>SO</strong> di history & stok master ikut disesuaikan. Saldo awal tidak diubah.
                                        </p>
                                    @endif
                                </div>
                                <div class="px-5 py-4 space-y-3">
                                    <div>
                                        <x-input-label value="Stock Fisik (hasil hitung)" />
                                        <x-text-input-number wire:model="stockFisik"
                                            :disabled="$editSaldo !== '1'" class="mt-1" />
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            Masukkan jumlah stock fisik hasil opname.
                                        </p>
                                    </div>

                                    @if ($editSaldo === '1' && $stockFisik !== null)
                                        @php
                                            // delta: stock fisik - saldo akhir saat ini
                                            //   delta > 0 → fisik LEBIH → mutasi MASUK (so_d)
                                            //   delta < 0 → fisik KURANG → mutasi KELUAR (so_k)
                                            $delta = (int) $stockFisik - $this->saldo['akhir'];
                                        @endphp
                                        <div class="p-3 space-y-1 text-xs border rounded-lg bg-gray-50 border-gray-200 dark:bg-gray-800/40 dark:border-gray-700">
                                            <div class="flex items-center justify-between">
                                                <span class="text-gray-500">Saldo akhir saat ini</span>
                                                <span class="font-mono">{{ number_format($this->saldo['akhir'], 0, ',', '.') }}</span>
                                            </div>
                                            <div class="flex items-center justify-between">
                                                <span class="text-gray-500">Stock fisik (input)</span>
                                                <span class="font-mono">{{ number_format($stockFisik, 0, ',', '.') }}</span>
                                            </div>
                                            <div class="flex items-center justify-between font-semibold">
                                                <span class="{{ $delta > 0 ? 'text-emerald-700' : ($delta < 0 ? 'text-rose-700' : 'text-gray-500') }}">
                                                    Selisih
                                                </span>
                                                <span class="font-mono {{ $delta > 0 ? 'text-emerald-700' : ($delta < 0 ? 'text-rose-700' : 'text-gray-500') }}">
                                                    {{ $delta > 0 ? '+' : '' }}{{ number_format($delta, 0, ',', '.') }}
                                                </span>
                                            </div>
                                            <hr class="my-1 border-gray-200 dark:border-gray-700" />
                                            @if ($delta !== 0)
                                                <div class="flex items-center justify-between text-purple-800 dark:text-purple-300">
                                                    <span>Akan dicatat sebagai mutasi</span>
                                                    <span class="font-semibold">
                                                        SO {{ $delta > 0 ? '(MASUK)' : '(KELUAR)' }}
                                                    </span>
                                                </div>
                                                <div class="text-xs text-gray-500">
                                                    Saldo awal tetap. Mutasi opname ditambahkan ke history & qty_box master disesuaikan.
                                                </div>
                                            @else
                                                <div class="text-xs text-gray-500">Tidak ada selisih — tidak akan ditulis ke history.</div>
                                            @endif
                                        </div>
                                    @endif

                                    <x-confirm-button variant="primary"
                                        action="simpanOpname()"
                                        title="Simpan Stock Opname"
                                        message="Yakin menyimpan? Selisih akan ditulis ke history sebagai mutasi SO."
                                        confirmText="Ya, Simpan"
                                        cancelText="Batal"
                                        :disabled="!$isCurrentYear || $editSaldo !== '1' || $stockFisik === null"
                                        class="w-full justify-center">
                                        <x-ikon nama="simpan" /> Simpan Opname
                                    </x-confirm-button>
                                </div>
                            </div>
                        @endcan
                    </div>
                </div>
            @else
                <div class="px-6 py-16 text-center bg-white border border-gray-200 border-dashed rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                    <svg class="w-16 h-16 mx-auto text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4" />
                    </svg>
                    <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                        Klik salah satu barang di tabel kiri untuk melihat detail kartu stock.
                    </p>
                </div>
            @endif
                </div> {{-- close: KANAN col-span-8 wrapper --}}
            </div> {{-- close: MAIN GRID lg:grid-cols-12 --}}
        </div>
    </div>
</div>
