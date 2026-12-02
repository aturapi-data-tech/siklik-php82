<?php

// Master Ruangan (SKMST_RUANGANS) — tujuan pengeluaran barang non-medis, termasuk ruangan non-poli (IPS, TU, Lab).
// Ruangan TIDAK punya stok sendiri (konsep klinik: satu stok gudang langsung dipakai). Pola Master Satuan.

use Livewire\Component;
use Livewire\Attributes\Authorize;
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

    #[Authorize('master.ruangan.tambah')]
    public function openCreate(): void
    {
        $this->dispatch('master.ruangan.openCreate');
    }

    #[Authorize('master.ruangan.ubah')]
    public function openEdit(string $ruanganId): void
    {
        $this->dispatch('master.ruangan.openEdit', ruanganId: $ruanganId);
    }

    #[Authorize('master.ruangan.hapus')]
    public function requestDelete(string $ruanganId): void
    {
        $this->dispatch('master.ruangan.requestDelete', ruanganId: $ruanganId);
    }

    #[Authorize('master.ruangan.ubah')]
    public function toggleActive(string $ruanganId): void
    {
        $this->dispatch('master.ruangan.toggleActive', ruanganId: $ruanganId);
    }

    #[On('master.ruangan.saved')]
    public function refreshAfterSaved(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function rows()
    {
        $q = DB::table('skmst_ruangans')
            ->select('ruangan_id', 'ruangan_desc', 'active_status')
            ->orderBy('ruangan_desc');

        if (trim($this->searchKeyword) !== '') {
            $kw = mb_strtoupper(trim($this->searchKeyword));
            $q->where(function ($sub) use ($kw) {
                $sub->whereRaw('UPPER(ruangan_id) LIKE ?', ["%{$kw}%"])
                    ->orWhereRaw('UPPER(ruangan_desc) LIKE ?', ["%{$kw}%"]);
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
        title="Master Ruangan"
        subtitle="Ruangan tujuan pengeluaran barang non-medis — poli maupun non-poli (IPS, TU, Lab, dll)" />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-white dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-2 pb-6">

            <div class="sticky z-30 px-4 py-3 bg-white border-b border-gray-200 top-20 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">

                    <div class="flex flex-col w-full gap-2 lg:flex-row lg:max-w-2xl">
                        <div class="flex-1">
                            <x-input-label for="searchKeyword" value="Cari Ruangan" class="sr-only" />
                            <x-text-input id="searchKeyword" type="text"
                                wire:model.live.debounce.300ms="searchKeyword"
                                placeholder="Cari ruangan..."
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
                                <option value="10">10</option>
                                <option value="20">20</option>
                                <option value="100">100</option>
                            </x-select-input>
                        </div>
                        @can('master.ruangan.tambah')
                        <x-primary-button type="button" wire:click="openCreate">
                            + Tambah Ruangan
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
                                <th>KODE</th>
                                <th>NAMA RUANGAN</th>
                                <th>STATUS</th>
                                <th>AKSI</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($this->rows as $row)
                                <tr wire:key="ruangan-{{ $row->ruangan_id }}">
                                    <td class="ds-td-token">{{ $row->ruangan_id }}</td>
                                    <td class="ds-td-strong">{{ $row->ruangan_desc }}</td>
                                    <td>
                                        <x-toggle :disabled="auth()->user()?->cannot('master.ruangan.ubah')" :current="(string) $row->active_status" trueValue="1" falseValue="0"
                                            wireClick="toggleActive('{{ $row->ruangan_id }}')">
                                            {{ (string) $row->active_status === '1' ? 'AKTIF' : 'NONAKTIF' }}
                                        </x-toggle>
                                    </td>
                                    <td>
                                        <div class="flex flex-wrap gap-2">
                                            @can('master.ruangan.ubah')
                                            <x-action-edit wire:click="openEdit('{{ $row->ruangan_id }}')" />
                                            @endcan

                                            @can('master.ruangan.hapus')
                                            <x-action-delete
                                                :action="'requestDelete(\'' . $row->ruangan_id . '\')'"
                                                title="Hapus Ruangan"
                                                message="Yakin hapus ruangan {{ $row->ruangan_desc }}?" />
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">
                                        Belum ada ruangan. Tambahkan ruangan yang biasa mengambil barang (poli, lab, IPS, TU, dll).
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

            <livewire:pages::master.master-klinik.master-ruangan.master-ruangan-actions wire:key="master-ruangan-actions" />

        </div>
    </div>
</div>
