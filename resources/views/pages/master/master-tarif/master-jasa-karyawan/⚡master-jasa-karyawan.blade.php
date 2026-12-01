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
    public string $statusFilter  = 'all'; // all|active|inactive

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
        Gate::authorize('master.jasa-karyawan.tambah');
        $this->dispatch('master.jasa-karyawan.openCreate');
    }

    public function openEdit(string $acteId): void
    {
        Gate::authorize('master.jasa-karyawan.ubah');
        $this->dispatch('master.jasa-karyawan.openEdit', acteId: $acteId);
    }

    public function requestDelete(string $acteId): void
    {
        Gate::authorize('master.jasa-karyawan.hapus');
        $this->dispatch('master.jasa-karyawan.requestDelete', acteId: $acteId);
    }

    public function toggleActive(string $acteId): void
    {
        Gate::authorize('master.jasa-karyawan.ubah');
        $this->dispatch('master.jasa-karyawan.toggleActive', acteId: $acteId);
    }

    #[On('master.jasa-karyawan.saved')]
    public function refreshAfterSaved(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function rows()
    {
        $q = DB::table('skmst_actemps')
            ->select('acte_id', 'acte_desc', 'acte_price', 'active_status')
            ->orderBy('acte_id');

        if (trim($this->searchKeyword) !== '') {
            $kw = mb_strtoupper(trim($this->searchKeyword));
            $q->where(function ($sub) use ($kw) {
                $sub->whereRaw('UPPER(acte_id) LIKE ?', ["%{$kw}%"])
                    ->orWhereRaw('UPPER(acte_desc) LIKE ?', ["%{$kw}%"]);
            });
        }

        if ($this->statusFilter === 'active')   $q->where('active_status', '1');
        if ($this->statusFilter === 'inactive') $q->where('active_status', '0');

        return $q->paginate($this->itemsPerPage);
    }
};
?>

<div>

    <x-page-title
        title="Master Jasa Karyawan"
        subtitle="Kelola tarif jasa karyawan (ACTE) untuk billing rawat jalan" />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-white dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-2 pb-6">

            <div class="sticky z-30 px-4 py-3 bg-white border-b border-gray-200 top-20 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">

                    <div class="flex flex-col w-full gap-2 lg:flex-row lg:max-w-2xl">
                        <div class="flex-1">
                            <x-input-label for="searchKeyword" value="Cari Jasa Karyawan" class="sr-only" />
                            <x-text-input id="searchKeyword" type="text"
                                wire:model.live.debounce.300ms="searchKeyword"
                                placeholder="Cari jasa karyawan..."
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
                        @can('master.jasa-karyawan.tambah')
                        <x-primary-button type="button" wire:click="openCreate">
                            + Tambah Jasa Karyawan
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
                                <th>DESKRIPSI</th>
                                <th class="text-right">TARIF</th>
                                <th>STATUS</th>
                                <th>AKSI</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($this->rows as $row)
                                <tr wire:key="jasa-karyawan-{{ $row->acte_id }}">

                                    <td class="ds-td-token">{{ $row->acte_id }}</td>
                                    <td class="ds-td-strong">{{ $row->acte_desc }}</td>
                                    <td class="ds-td-token text-right">
                                        Rp {{ number_format((float) $row->acte_price, 0, ',', '.') }}
                                    </td>
                                    <td>
                                        <x-toggle :disabled="auth()->user()?->cannot('master.jasa-karyawan.ubah')" :current="(string) $row->active_status" trueValue="1" falseValue="0"
                                            wireClick="toggleActive('{{ $row->acte_id }}')">
                                            {{ (string) $row->active_status === '1' ? 'AKTIF' : 'NONAKTIF' }}
                                        </x-toggle>
                                    </td>
                                    <td>
                                        <div class="flex flex-wrap gap-2">
                                            @can('master.jasa-karyawan.ubah')
                                            <x-action-edit wire:click="openEdit('{{ $row->acte_id }}')" />
                                            @endcan

                                            @can('master.jasa-karyawan.hapus')
                                            <x-action-delete :action="'requestDelete(\'' . $row->acte_id . '\')'"
                                                title="Hapus Jasa Karyawan"
                                                message="Yakin hapus jasa karyawan {{ $row->acte_desc }}?" />
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">
                                        Data jasa karyawan tidak ditemukan.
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

            <livewire:pages::master.master-tarif.master-jasa-karyawan.master-jasa-karyawan-actions wire:key="master-jasa-karyawan-actions" />

        </div>
    </div>
</div>
