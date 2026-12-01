<?php

use Livewire\Component;
use Illuminate\Support\Facades\Gate;
use Livewire\WithPagination;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Illuminate\Support\Facades\DB;

new class extends Component {
    use WithPagination;

    /* -------------------------
     | Filter & Pagination state
     * ------------------------- */
    public string $searchKeyword = '';
    public int $itemsPerPage = 7;

    public function updatedSearchKeyword(): void
    {
        $this->resetPage();
    }

    public function updatedItemsPerPage(): void
    {
        $this->resetPage();
    }

    // Reset filter (dipanggil tombol Reset di x-toolbar-refresh-reset).
    public function resetFilters(): void
    {
        $this->searchKeyword = '';
        $this->resetPage();
    }

    /* -------------------------
     | Child modal triggers
     * ------------------------- */
    public function openCreate(): void
    {
        Gate::authorize('master.others.tambah');
        $this->dispatch('master.others.openCreate');
    }

    public function openEdit(string $otherId): void
    {
        Gate::authorize('master.others.ubah');
        $this->dispatch('master.others.openEdit', otherId: $otherId);
    }

    /* -------------------------
    | Request Delete (delegate ke actions)
    * ------------------------- */
    public function requestDelete(string $otherId): void
    {
        Gate::authorize('master.others.hapus');
        $this->dispatch('master.others.requestDelete', otherId: $otherId);
    }

    /* -------------------------
     | Refresh after child save
     * ------------------------- */
    #[On('master.others.saved')]
    public function refreshAfterSaved(): void
    {
        $this->resetPage();
    }

    /* -------------------------
     | Computed queries
     * ------------------------- */
    #[Computed]
    public function baseQuery()
    {
        $searchKeyword = trim($this->searchKeyword);

        $queryBuilder = DB::table('skmst_others')->select('other_id', 'other_desc', 'other_price', 'active_status')->orderBy('other_desc', 'asc');

        if ($searchKeyword !== '') {
            $uppercaseKeyword = mb_strtoupper($searchKeyword);

            $queryBuilder->where(function ($subQuery) use ($uppercaseKeyword, $searchKeyword) {
                if (ctype_digit($searchKeyword)) {
                    $subQuery->orWhere('other_id', $searchKeyword);
                }

                $subQuery->orWhereRaw('UPPER(other_desc) LIKE ?', ["%{$uppercaseKeyword}%"])->orWhereRaw('UPPER(other_price) LIKE ?', ["%{$uppercaseKeyword}%"]);
            });
        }

        return $queryBuilder;
    }

    #[Computed]
    public function rows()
    {
        return $this->baseQuery()->paginate($this->itemsPerPage);
    }

    // Helper untuk format harga
    public function formatRupiah($price)
    {
        return 'Rp ' . number_format($price, 0, ',', '.');
    }
};
?>

<div>

    <x-page-title
        title="Master Lain-lain"
        subtitle="Kelola data lain-lain (administrasi, ambulans, dll) untuk aplikasi" />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-white dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-2 pb-6">

            {{-- TOOLBAR: Search + Filter + Action --}}
            <div
                class="sticky z-30 px-4 py-3 bg-white border-b border-gray-200 top-20 dark:bg-gray-900 dark:border-gray-700">

                <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    {{-- SEARCH --}}
                    <div class="w-full lg:max-w-md">
                        <x-input-label for="searchKeyword" value="Cari Lain-lain" class="sr-only" />
                        <x-text-input id="searchKeyword" type="text" wire:model.live.debounce.300ms="searchKeyword"
                            placeholder="Cari lain-lain (ID, nama, harga)..." class="block w-full"
                            wire:key="search-input-{{ now() }}" />
                    </div>

                    {{-- RIGHT ACTIONS --}}
                    <div class="flex items-center justify-end gap-2">
                        <div class="w-28">
                            <x-input-label for="itemsPerPage" value="Per halaman" class="sr-only" />
                            <x-select-input id="itemsPerPage" wire:model.live="itemsPerPage">
                                <option value="5">5</option>
                                <option value="7">7</option>
                                <option value="10">10</option>
                                <option value="15">15</option>
                                <option value="20">20</option>
                                <option value="100">100</option>
                            </x-select-input>
                        </div>

                        @can('master.others.tambah')
                        <x-primary-button type="button" wire:click="openCreate">
                            + Tambah Data Lain-lain Baru
                        </x-primary-button>
                        @endcan
                        <x-toolbar-refresh-reset :label="null" />
                    </div>
                </div>
            </div>

            {{-- TABLE WRAPPER: card --}}
            <div
                class="mt-4 flex flex-col flex-1 min-h-0 bg-white border border-gray-200 shadow-sm rounded-2xl dark:border-gray-700 dark:bg-gray-900">

                {{-- TABLE SCROLL AREA --}}
                <div class="flex-1 min-h-0 overflow-x-auto overflow-y-auto rounded-t-2xl">
                    <table class="ds-table">
                        {{-- TABLE HEAD --}}
                        <thead class="sticky top-0 z-10">
                            <tr>
                                <th>ID</th>
                                <th>NAMA</th>
                                <th>HARGA</th>
                                <th>STATUS</th>
                                <th>AKSI</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse($this->rows as $row)
                                <tr wire:key="others-row-{{ $row->other_id }}">
                                    <td>{{ $row->other_id }}</td>
                                    <td class="ds-td-strong">{{ $row->other_desc }}</td>
                                    <td>
                                        <span class="font-mono text-gray-600 dark:text-green-400">
                                            {{ $this->formatRupiah($row->other_price) }}
                                        </span>
                                    </td>
                                    <td>
                                        <x-badge :variant="(string) $row->active_status === '1' ? 'success' : 'danger'">
                                            {{ (string) $row->active_status === '1' ? 'Aktif' : 'Tidak Aktif' }}
                                        </x-badge>
                                    </td>
                                    <td>
                                        <div class="flex flex-wrap gap-2">
                                            @can('master.others.ubah')
                                            <x-action-edit wire:click="openEdit('{{ $row->other_id }}')" />
                                            @endcan

                                            @can('master.others.hapus')
                                            <x-action-delete :action="'requestDelete(\'' . $row->other_id . '\')'" title="Hapus Data"
                                                message="Yakin hapus data {{ $row->other_desc }}?" />
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">
                                        Data belum ada.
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

            {{-- Child actions component --}}
            <livewire:pages::master.master-klinik.master-others.master-others-actions wire:key="master-others-actions" />
        </div>
    </div>
</div>
