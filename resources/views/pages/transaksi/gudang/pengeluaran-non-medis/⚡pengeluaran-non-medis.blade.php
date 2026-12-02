<?php

/**
 * Pengeluaran Barang Non-Medis ke Ruangan (SKTXN_KELUARHDRNONS / SKTXN_KELUARDTLNONS) — keputusan user 2026-12-02.
 * Konsep klinik: satu stok gudang langsung dipakai; ruangan (SKMST_RUANGANS) hanya tujuan pemakaian, tanpa stok
 * sendiri. Padanan sirus Transfer Stock Non-Medis, disederhanakan: Simpan = stok langsung berkurang (status 'L'),
 * Batalkan = status 'F' & stok kembali (hanya tahun berjalan). Form ada di ⚡pengeluaran-non-medis-actions.
 */

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Authorize;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

new class extends Component {
    use WithPagination;

    public string $searchKeyword = '';
    public string $filterBulan = '';
    public string $filterStatus = 'L';
    public int $itemsPerPage = 10;

    public function mount(): void
    {
        $this->filterBulan = Carbon::now()->format('m/Y');
    }

    public function updatedSearchKeyword(): void { $this->resetPage(); }
    public function updatedFilterBulan(): void { $this->resetPage(); }
    public function updatedFilterStatus(): void { $this->resetPage(); }
    public function updatedItemsPerPage(): void { $this->resetPage(); }

    public function resetFilters(): void
    {
        $this->searchKeyword = '';
        $this->filterBulan = Carbon::now()->format('m/Y');
        $this->filterStatus = 'L';
        $this->resetPage();
    }

    #[Authorize('gudang.pengeluaran-non-medis.tambah')]
    public function openCreate(): void
    {
        $this->dispatch('pengeluaran-non-medis.openCreate');
    }

    public function openLihat(int $keluarNo): void
    {
        $this->dispatch('pengeluaran-non-medis.openLihat', keluarNo: $keluarNo);
    }

    #[Authorize('gudang.pengeluaran-non-medis.hapus')]
    public function requestBatal(int $keluarNo): void
    {
        $this->dispatch('pengeluaran-non-medis.requestBatal', keluarNo: $keluarNo);
    }

    #[On('pengeluaran-non-medis.saved')]
    public function refreshAfterSaved(): void
    {
        unset($this->rows);
    }

    #[Computed]
    public function rows()
    {
        $q = DB::table('sktxn_keluarhdrnons as h')
            ->leftJoin('skmst_ruangans as r', 'r.ruangan_id', '=', 'h.ruangan_id')
            ->select('h.keluar_no', 'h.keluar_desc', 'h.keluar_status', 'h.ruangan_id', 'r.ruangan_desc', 'h.user_code',
                DB::raw("TO_CHAR(h.keluar_date,'dd/mm/yyyy hh24:mi') AS tgl"),
                DB::raw("TO_CHAR(h.keluar_date,'YYYY') AS tahun"),
                DB::raw('(SELECT COUNT(*) FROM sktxn_keluardtlnons d WHERE d.keluar_no = h.keluar_no) AS jml_barang'),
                DB::raw('(SELECT NVL(SUM(d.qty),0) FROM sktxn_keluardtlnons d WHERE d.keluar_no = h.keluar_no) AS jml_qty'))
            ->orderByDesc('h.keluar_date')->orderByDesc('h.keluar_no');

        if (preg_match('/^(\d{2})\/(\d{4})$/', trim($this->filterBulan), $m)) {
            $q->whereRaw("TO_CHAR(h.keluar_date,'MM/YYYY') = ?", ["{$m[1]}/{$m[2]}"]);
        }
        if (in_array($this->filterStatus, ['L', 'F'], true)) {
            $q->where('h.keluar_status', $this->filterStatus);
        }
        if (trim($this->searchKeyword) !== '') {
            $kw = mb_strtoupper(trim($this->searchKeyword));
            $q->where(function ($sub) use ($kw) {
                $sub->whereRaw('UPPER(r.ruangan_desc) LIKE ?', ["%{$kw}%"])
                    ->orWhereRaw('UPPER(h.keluar_desc) LIKE ?', ["%{$kw}%"])
                    ->orWhereRaw('TO_CHAR(h.keluar_no) = ?', [$kw]);
            });
        }

        return $q->paginate($this->itemsPerPage);
    }
};
?>

<div>
    <x-page-title title="Pengeluaran Barang Non-Medis"
        subtitle="Barang non-medis (ATK, kebersihan) yang diambil ruangan — stok gudang langsung berkurang" />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-white dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-2 pb-6">

            <div class="sticky z-30 px-4 py-3 bg-white border-b border-gray-200 top-20 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-end">
                        <div class="w-full sm:w-72">
                            <x-input-label value="Cari" class="mb-1 text-xs font-medium text-gray-500 dark:text-gray-400" />
                            <x-text-input type="text" wire:model.live.debounce.300ms="searchKeyword"
                                placeholder="Ruangan / keterangan / no..." class="block w-full" />
                        </div>
                        <div class="w-32">
                            <x-input-label value="Bulan" class="mb-1 text-xs font-medium text-gray-500 dark:text-gray-400" />
                            <x-text-input type="text" wire:model.live.debounce.500ms="filterBulan" placeholder="mm/yyyy" maxlength="7"
                                class="block w-full font-mono text-center" />
                        </div>
                        <div class="w-40">
                            <x-input-label value="Status" class="mb-1 text-xs font-medium text-gray-500 dark:text-gray-400" />
                            <x-select-input wire:model.live="filterStatus">
                                <option value="L">Tercatat</option>
                                <option value="F">Dibatalkan</option>
                                <option value="">Semua</option>
                            </x-select-input>
                        </div>
                        <x-toolbar-refresh-reset :label="null" />
                    </div>
                    @can('gudang.pengeluaran-non-medis.tambah')
                        <x-primary-button type="button" wire:click="openCreate">+ Pengeluaran Barang</x-primary-button>
                    @endcan
                </div>
            </div>

            <div class="mt-4 flex flex-col flex-1 min-h-0 bg-white border border-gray-200 shadow-sm rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                <div class="flex-1 min-h-0 overflow-x-auto overflow-y-auto rounded-t-2xl">
                    <table class="ds-table">
                        <thead class="sticky top-0 z-10">
                            <tr>
                                <th>NO</th>
                                <th>TANGGAL</th>
                                <th>RUANGAN</th>
                                <th>KETERANGAN / PENERIMA</th>
                                <th class="text-right">BARANG</th>
                                <th>STATUS</th>
                                <th>AKSI</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($this->rows as $row)
                                <tr wire:key="keluar-{{ $row->keluar_no }}">
                                    <td class="ds-td-token">{{ $row->keluar_no }}</td>
                                    <td class="font-mono text-xs">{{ $row->tgl }}</td>
                                    <td class="ds-td-strong">{{ $row->ruangan_desc ?? $row->ruangan_id }}</td>
                                    <td>{{ $row->keluar_desc ?: '-' }}</td>
                                    <td class="text-right">{{ $row->jml_barang }} barang · {{ number_format((float) $row->jml_qty, 0, ',', '.') }} qty</td>
                                    <td>
                                        @if ($row->keluar_status === 'F')
                                            <x-badge variant="gray">Dibatalkan</x-badge>
                                        @else
                                            <x-badge variant="success">Tercatat</x-badge>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="flex flex-wrap gap-2">
                                            <x-secondary-button type="button" wire:click="openLihat({{ $row->keluar_no }})" class="!px-3 !py-1.5 !text-xs">
                                                <x-ikon nama="lihat" /> Lihat
                                            </x-secondary-button>
                                            @if ($row->keluar_status === 'L' && (int) $row->tahun === (int) now()->year)
                                                @can('gudang.pengeluaran-non-medis.hapus')
                                                    <x-confirm-button variant="danger" :action="'requestBatal(' . $row->keluar_no . ')'"
                                                        title="Batalkan Pengeluaran" message="Batalkan pengeluaran #{{ $row->keluar_no }}? Stok barangnya dikembalikan."
                                                        confirmText="Ya, batalkan" cancelText="Tidak" class="px-2.5 py-1.5 text-xs">
                                                        Batalkan
                                                    </x-confirm-button>
                                                @endcan
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">Belum ada pengeluaran barang pada filter ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="sticky bottom-0 z-10 px-4 py-3 bg-canvas border-t border-hairline rounded-b-2xl dark:bg-gray-900 dark:border-gray-700">
                    {{ $this->rows->links() }}
                </div>
            </div>

            <livewire:pages::transaksi.gudang.pengeluaran-non-medis.pengeluaran-non-medis-actions wire:key="pengeluaran-non-medis-actions" />
        </div>
    </div>
</div>
