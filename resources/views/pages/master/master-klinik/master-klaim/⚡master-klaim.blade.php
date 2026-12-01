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

    public function updatedSearchKeyword(): void { $this->resetPage(); }
    public function updatedItemsPerPage(): void  { $this->resetPage(); }

    // Reset filter (dipanggil tombol Reset di x-toolbar-refresh-reset).
    public function resetFilters(): void
    {
        $this->searchKeyword = '';
        $this->resetPage();
    }

    public function openCreate(): void
    {
        Gate::authorize('master.klaim.tambah');
        $this->dispatch('master.klaim.openCreate');
    }

    public function openEdit(string $klaimId): void
    {
        Gate::authorize('master.klaim.ubah');
        $this->dispatch('master.klaim.openEdit', klaimId: $klaimId);
    }

    public function requestDelete(string $klaimId): void
    {
        Gate::authorize('master.klaim.hapus');
        $this->dispatch('master.klaim.requestDelete', klaimId: $klaimId);
    }

    #[On('master.klaim.saved')]
    public function refreshAfterSaved(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function rows()
    {
        $q = DB::table('skmst_klaimtypes')
            ->select('klaim_id', 'klaim_desc', 'klaim_status')
            ->orderBy('klaim_id');

        if (trim($this->searchKeyword) !== '') {
            $kw = mb_strtoupper(trim($this->searchKeyword));
            $q->where(function ($sub) use ($kw) {
                $sub->whereRaw('UPPER(klaim_id) LIKE ?', ["%{$kw}%"])
                    ->orWhereRaw('UPPER(klaim_desc) LIKE ?', ["%{$kw}%"]);
            });
        }

        return $q->paginate($this->itemsPerPage);
    }
};
?>

<div>

    <x-page-title
        title="Master Tipe Klaim"
        subtitle="Kelola data tipe klaim (BPJS, Umum, Asuransi, dll)" />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-white dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-2 pb-6">

            {{-- TOOLBAR --}}
            <div class="sticky z-30 px-4 py-3 bg-white border-b border-gray-200 top-20 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">

                    <div class="w-full lg:max-w-md">
                        <x-input-label for="searchKeyword" value="Cari Tipe Klaim" class="sr-only" />
                        <x-text-input id="searchKeyword" type="text"
                            wire:model.live.debounce.300ms="searchKeyword"
                            placeholder="Cari tipe klaim..."
                            class="block w-full" />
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
                        @can('master.klaim.tambah')
                        <x-primary-button type="button" wire:click="openCreate">
                            + Tambah Tipe Klaim Baru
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
                                <th>STATUS</th>
                                <th>AKSI</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($this->rows as $row)
                                <tr wire:key="klaim-{{ $row->klaim_id }}">

                                    <td class="ds-td-token">
                                        {{ $row->klaim_id }}
                                    </td>

                                    <td class="ds-td-strong">
                                        {{ $row->klaim_desc }}
                                    </td>

                                    <td>
                                        <x-badge :variant="strtoupper((string) $row->klaim_status) === 'AKTIF' ? 'success' : 'gray'">
                                            {{ $row->klaim_status ?: '-' }}
                                        </x-badge>
                                    </td>

                                    <td>
                                        <div class="flex flex-wrap gap-2">
                                            @can('master.klaim.ubah')
                                            <x-action-edit wire:click="openEdit('{{ $row->klaim_id }}')" />
                                            @endcan

                                            @can('master.klaim.hapus')
                                            <x-action-delete :action="'requestDelete(\'' . $row->klaim_id . '\')'" title="Hapus Tipe Klaim"
                                                message="Yakin hapus tipe klaim {{ $row->klaim_desc }}?" />
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">
                                        Data tipe klaim tidak ditemukan.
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

            <livewire:pages::master.master-klinik.master-klaim.master-klaim-actions wire:key="master-klaim-actions" />

        </div>
    </div>
</div>
