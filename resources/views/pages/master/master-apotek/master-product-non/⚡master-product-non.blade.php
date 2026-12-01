<?php

use Livewire\Component;
use Illuminate\Support\Facades\Gate;
use Livewire\WithPagination;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Illuminate\Support\Facades\DB;

new class extends Component {
    use WithPagination;

    public string $searchKeyword = '';
    public int    $itemsPerPage  = 10;
    public string $statusFilter  = 'all';

    public function updatedSearchKeyword(): void { $this->resetPage(); }
    public function updatedItemsPerPage(): void  { $this->resetPage(); }
    public function updatedStatusFilter(): void  { $this->resetPage(); }

    // Reset filter (dipanggil tombol Reset di x-toolbar-refresh-reset).
    public function resetFilters(): void
    {
        $this->searchKeyword = '';
        $this->statusFilter  = 'all';
        $this->resetPage();
    }

    public function openCreate(): void
    {
        Gate::authorize('master.product-non.tambah');
        $this->dispatch('master.product-non.openCreate');
    }

    public function openEdit(string $productId): void
    {
        Gate::authorize('master.product-non.ubah');
        $this->dispatch('master.product-non.openEdit', productId: $productId);
    }

    public function requestDelete(string $productId): void
    {
        Gate::authorize('master.product-non.hapus');
        $this->dispatch('master.product-non.requestDelete', productId: $productId);
    }

    public function toggleActive(string $productId): void
    {
        Gate::authorize('master.product-non.ubah');
        $this->dispatch('master.product-non.toggleActive', productId: $productId);
    }

    #[On('master.product-non.saved')]
    public function refreshAfterSaved(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function rows()
    {
        $q = DB::table('skmst_productnons as p')
            ->leftJoin('skmst_uoms as u', 'p.uom_id', '=', 'u.uom_id')
            ->select(
                'p.product_id', 'p.product_name', 'p.uom_id', 'u.uom_desc',
                'p.cost_price', 'p.qty_box', 'p.limit_stock', 'p.active_status'
            )
            ->orderBy('p.product_name');

        if (trim($this->searchKeyword) !== '') {
            $kw = mb_strtoupper(trim($this->searchKeyword));
            $q->where(function ($sub) use ($kw) {
                $sub->whereRaw('UPPER(p.product_name) LIKE ?', ["%{$kw}%"]);
                if (ctype_digit(trim($this->searchKeyword))) {
                    $sub->orWhere('p.product_id', trim($this->searchKeyword));
                }
            });
        }

        if ($this->statusFilter === 'active')   $q->where('p.active_status', '1');
        if ($this->statusFilter === 'inactive') $q->where('p.active_status', '0');

        return $q->paginate($this->itemsPerPage);
    }
};
?>

<div>

    <x-page-title
        title="Master Produk Non-Medis"
        subtitle="Kelola barang non-medis (ATK/Rumah Tangga) — stok tunggal di qty_box" />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-white dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-2 pb-6">

            <div class="sticky z-30 px-4 py-3 bg-white border-b border-gray-200 top-20 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">

                    <div class="flex flex-col w-full gap-2 lg:flex-row lg:max-w-2xl">
                        <div class="flex-1">
                            <x-input-label for="searchKeyword" value="Cari Barang" class="sr-only" />
                            <x-text-input id="searchKeyword" type="text"
                                wire:model.live.debounce.300ms="searchKeyword"
                                placeholder="Cari barang non-medis..."
                                class="block w-full" />
                        </div>
                        <div class="w-full lg:w-40">
                            <x-input-label for="statusFilter" value="Status" class="sr-only" />
                            <x-select-input id="statusFilter" wire:model.live="statusFilter">
                                <option value="all">Semua Status</option>
                                <option value="active">Hanya Aktif</option>
                                <option value="inactive">Hanya Nonaktif</option>
                            </x-select-input>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2">
                        <div class="w-28">
                            <x-input-label for="itemsPerPage" value="Per halaman" class="sr-only" />
                            <x-select-input id="itemsPerPage" wire:model.live="itemsPerPage">
                                <option value="5">5</option>
                                <option value="10">10</option>
                                <option value="15">15</option>
                                <option value="20">20</option>
                                <option value="100">100</option>
                            </x-select-input>
                        </div>
                        @can('master.product-non.tambah')
                        <x-primary-button type="button" wire:click="openCreate">
                            + Tambah Barang
                        </x-primary-button>
                        @endcan
                        <x-toolbar-refresh-reset :label="null" />
                    </div>
                </div>
            </div>

            <div class="mt-4 flex flex-col flex-1 min-h-0 bg-white border border-gray-200 shadow-sm rounded-2xl dark:border-gray-700 dark:bg-gray-900">

                <div class="flex-1 min-h-0 overflow-x-auto overflow-y-auto rounded-t-2xl">
                    <table class="ds-table">
                        <thead class="sticky top-0 z-10">
                            <tr>
                                <th>ID</th>
                                <th>NAMA BARANG</th>
                                <th>SATUAN</th>
                                <th class="text-right">HARGA BELI</th>
                                <th class="text-right">STOK</th>
                                <th>STATUS</th>
                                <th>AKSI</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($this->rows as $row)
                                @php
                                    $qty   = (int) ($row->qty_box ?? 0);
                                    $limit = (int) ($row->limit_stock ?? 0);
                                    $low   = $limit > 0 && $qty <= $limit;
                                @endphp
                                <tr wire:key="product-non-{{ $row->product_id }}">

                                    <td class="ds-td-token">{{ $row->product_id }}</td>
                                    <td class="ds-td-strong">{{ $row->product_name }}</td>
                                    <td>{{ $row->uom_desc ?? '-' }}</td>
                                    <td class="text-right tabular-nums">
                                        {{ number_format((int) ($row->cost_price ?? 0), 0, ',', '.') }}
                                    </td>
                                    <td class="text-right tabular-nums">
                                        @if ($low)
                                            <span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold text-red-700 bg-red-100 rounded-full dark:bg-red-900/40 dark:text-red-300">
                                                {{ number_format($qty, 0, ',', '.') }}
                                            </span>
                                        @else
                                            {{ number_format($qty, 0, ',', '.') }}
                                        @endif
                                    </td>
                                    <td>
                                        <x-toggle :disabled="auth()->user()?->cannot('master.product-non.ubah')" :current="(string) $row->active_status" trueValue="1" falseValue="0"
                                            wireClick="toggleActive('{{ $row->product_id }}')">
                                            {{ (string) $row->active_status === '1' ? 'AKTIF' : 'NONAKTIF' }}
                                        </x-toggle>
                                    </td>
                                    <td>
                                        <div class="flex flex-wrap gap-2">
                                            @can('master.product-non.ubah')
                                            <x-action-edit wire:click="openEdit('{{ $row->product_id }}')" />
                                            @endcan

                                            @can('master.product-non.hapus')
                                            <x-action-delete
                                                :action="'requestDelete(\'' . $row->product_id . '\')'"
                                                title="Hapus Barang"
                                                message="Yakin hapus barang {{ $row->product_name }}?" />
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">
                                        Data barang non-medis tidak ditemukan.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="sticky bottom-0 z-10 px-4 py-3 bg-canvas border-t border-hairline rounded-b-2xl dark:bg-gray-900 dark:border-gray-700">
                    {{ $this->rows->links() }}
                </div>
            </div>

            <livewire:pages::master.master-apotek.master-product-non.master-product-non-actions wire:key="master-product-non-actions" />

        </div>
    </div>
</div>
