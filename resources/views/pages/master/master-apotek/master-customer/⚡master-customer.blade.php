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
        Gate::authorize('master.customer.tambah');
        $this->dispatch('master.customer.openCreate');
    }

    public function openEdit(string $cmId): void
    {
        Gate::authorize('master.customer.ubah');
        $this->dispatch('master.customer.openEdit', cmId: $cmId);
    }

    public function requestDelete(string $cmId): void
    {
        Gate::authorize('master.customer.hapus');
        $this->dispatch('master.customer.requestDelete', cmId: $cmId);
    }

    public function toggleActive(string $cmId): void
    {
        Gate::authorize('master.customer.ubah');
        $this->dispatch('master.customer.toggleActive', cmId: $cmId);
    }

    #[On('master.customer.saved')]
    public function refreshAfterSaved(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function rows()
    {
        $q = DB::table('skmst_customers AS c')
            ->leftJoin('skmst_kotas AS kt', 'kt.kota_id', '=', 'c.kota_id')
            ->leftJoin('skmst_provs AS pv', 'pv.prov_id', '=', 'c.prov_id')
            ->select('c.cm_id', 'c.cm_name', 'c.cm_phone1', 'c.cm_email', 'c.active_status',
                     'kt.kota_name', 'pv.prov_name')
            ->orderBy('c.cm_name');

        if (trim($this->searchKeyword) !== '') {
            $kw = mb_strtoupper(trim($this->searchKeyword));
            $q->where(function ($sub) use ($kw) {
                $sub->whereRaw('UPPER(c.cm_id) LIKE ?', ["%{$kw}%"])
                    ->orWhereRaw('UPPER(c.cm_name) LIKE ?', ["%{$kw}%"])
                    ->orWhereRaw('UPPER(c.cm_phone1) LIKE ?', ["%{$kw}%"]);
            });
        }

        if ($this->statusFilter === 'active')   $q->where('c.active_status', '1');
        if ($this->statusFilter === 'inactive') $q->where('c.active_status', '0');

        return $q->paginate($this->itemsPerPage);
    }
};
?>

<div>

    <x-page-title
        title="Master Customer"
        subtitle="Customer modul toko/apotek" />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-white dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-2 pb-6">

            <div class="sticky z-30 px-4 py-3 bg-white border-b border-gray-200 top-20 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">

                    <div class="flex flex-col w-full gap-2 lg:flex-row lg:max-w-2xl">
                        <div class="flex-1">
                            <x-input-label for="searchKeyword" value="Cari Customer" class="sr-only" />
                            <x-text-input id="searchKeyword" type="text"
                                wire:model.live.debounce.300ms="searchKeyword"
                                placeholder="Cari customer..." class="block w-full" />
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
                            <x-select-input id="itemsPerPage" wire:model.live="itemsPerPage">
                                <option value="5">5</option>
                                <option value="10">10</option>
                                <option value="15">15</option>
                                <option value="20">20</option>
                                <option value="100">100</option>
                            </x-select-input>
                        </div>
                        @can('master.customer.tambah')
                        <x-primary-button type="button" wire:click="openCreate">+ Tambah Customer</x-primary-button>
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
                                <th>NAMA</th>
                                <th>KOTA / PROVINSI</th>
                                <th>KONTAK</th>
                                <th>STATUS</th>
                                <th>AKSI</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($this->rows as $row)
                                <tr wire:key="customer-{{ $row->cm_id }}">
                                    <td class="ds-td-token">{{ $row->cm_id }}</td>
                                    <td class="ds-td-strong">{{ $row->cm_name }}</td>
                                    <td class="text-xs">
                                        <div>{{ $row->kota_name ?? '-' }}</div>
                                        <div class="text-gray-500">{{ $row->prov_name ?? '-' }}</div>
                                    </td>
                                    <td class="text-xs">
                                        @if ($row->cm_phone1) <div>{{ $row->cm_phone1 }}</div> @endif
                                        @if ($row->cm_email)  <div class="text-gray-500">{{ $row->cm_email }}</div> @endif
                                    </td>
                                    <td>
                                        <x-toggle :disabled="auth()->user()?->cannot('master.customer.ubah')" :current="(string) $row->active_status" trueValue="1" falseValue="0"
                                            wireClick="toggleActive('{{ $row->cm_id }}')">
                                            {{ (string) $row->active_status === '1' ? 'AKTIF' : 'NONAKTIF' }}
                                        </x-toggle>
                                    </td>
                                    <td>
                                        <div class="flex flex-wrap gap-2">
                                            @can('master.customer.ubah')
                                            <x-action-edit wire:click="openEdit('{{ $row->cm_id }}')" />
                                            @endcan
                                            @can('master.customer.hapus')
                                            <x-action-delete
                                                :action="'requestDelete(\'' . $row->cm_id . '\')'"
                                                title="Hapus Customer"
                                                message="Yakin hapus customer {{ $row->cm_name }}?" />
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">
                                        Data customer tidak ditemukan.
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

            <livewire:pages::master.master-apotek.master-customer.master-customer-actions wire:key="master-customer-actions" />

        </div>
    </div>
</div>
