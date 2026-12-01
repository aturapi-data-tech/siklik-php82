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
        Gate::authorize('master.jasa-paramedis.tambah');
        $this->dispatch('master.jasa-paramedis.openCreate');
    }

    public function openEdit(string $pactId): void
    {
        Gate::authorize('master.jasa-paramedis.ubah');
        $this->dispatch('master.jasa-paramedis.openEdit', pactId: $pactId);
    }

    public function requestDelete(string $pactId): void
    {
        Gate::authorize('master.jasa-paramedis.hapus');
        $this->dispatch('master.jasa-paramedis.requestDelete', pactId: $pactId);
    }

    public function toggleActive(string $pactId): void
    {
        Gate::authorize('master.jasa-paramedis.ubah');
        $this->dispatch('master.jasa-paramedis.toggleActive', pactId: $pactId);
    }

    #[On('master.jasa-paramedis.saved')]
    public function refreshAfterSaved(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function rows()
    {
        $q = DB::table('skmst_actparamedics')
            ->select('pact_id', 'pact_desc', 'pact_price', 'active_status')
            ->orderBy('pact_id');

        if (trim($this->searchKeyword) !== '') {
            $kw = mb_strtoupper(trim($this->searchKeyword));
            $q->where(function ($sub) use ($kw) {
                $sub->whereRaw('UPPER(pact_id) LIKE ?', ["%{$kw}%"])
                    ->orWhereRaw('UPPER(pact_desc) LIKE ?', ["%{$kw}%"]);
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
        title="Master Jasa Paramedis"
        subtitle="Kelola tarif jasa paramedis (PACT) untuk billing rawat jalan" />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-white dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-2 pb-6">

            <div class="sticky z-30 px-4 py-3 bg-white border-b border-gray-200 top-20 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">

                    <div class="flex flex-col w-full gap-2 lg:flex-row lg:max-w-2xl">
                        <div class="flex-1">
                            <x-input-label for="searchKeyword" value="Cari Jasa Paramedis" class="sr-only" />
                            <x-text-input id="searchKeyword" type="text"
                                wire:model.live.debounce.300ms="searchKeyword"
                                placeholder="Cari jasa paramedis..."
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
                        @can('master.jasa-paramedis.tambah')
                        <x-primary-button type="button" wire:click="openCreate">
                            + Tambah Jasa Paramedis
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
                                <tr wire:key="jasa-paramedis-{{ $row->pact_id }}">

                                    <td class="ds-td-token">{{ $row->pact_id }}</td>
                                    <td class="ds-td-strong">{{ $row->pact_desc }}</td>
                                    <td class="ds-td-token text-right">
                                        Rp {{ number_format((float) $row->pact_price, 0, ',', '.') }}
                                    </td>
                                    <td>
                                        <x-toggle :disabled="auth()->user()?->cannot('master.jasa-paramedis.ubah')" :current="(string) $row->active_status" trueValue="1" falseValue="0"
                                            wireClick="toggleActive('{{ $row->pact_id }}')">
                                            {{ (string) $row->active_status === '1' ? 'AKTIF' : 'NONAKTIF' }}
                                        </x-toggle>
                                    </td>
                                    <td>
                                        <div class="flex flex-wrap gap-2">
                                            @can('master.jasa-paramedis.ubah')
                                            <x-action-edit wire:click="openEdit('{{ $row->pact_id }}')" />
                                            @endcan

                                            @can('master.jasa-paramedis.hapus')
                                            <x-action-delete :action="'requestDelete(\'' . $row->pact_id . '\')'"
                                                title="Hapus Jasa Paramedis"
                                                message="Yakin hapus jasa paramedis {{ $row->pact_desc }}?" />
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">
                                        Data jasa paramedis tidak ditemukan.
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

            <livewire:pages::master.master-tarif.master-jasa-paramedis.master-jasa-paramedis-actions wire:key="master-jasa-paramedis-actions" />

        </div>
    </div>
</div>
