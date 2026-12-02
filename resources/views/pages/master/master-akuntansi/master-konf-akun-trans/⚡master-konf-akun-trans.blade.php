<?php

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

    public function updatedSearchKeyword(): void { $this->resetPage(); }
    public function updatedItemsPerPage(): void  { $this->resetPage(); }

    // Reset filter (dipanggil tombol Reset di x-toolbar-refresh-reset).
    public function resetFilters(): void
    {
        $this->searchKeyword = '';
        $this->resetPage();
    }

    #[Authorize('master.konf-akun-trans.tambah')]
    public function openCreate(): void
    {
        $this->dispatch('master.konf-akun-trans.openCreate');
    }

    #[Authorize('master.konf-akun-trans.ubah')]
    public function openEdit(string $confId): void
    {
        $this->dispatch('master.konf-akun-trans.openEdit', confId: $confId);
    }

    #[Authorize('master.konf-akun-trans.hapus')]
    public function requestDelete(string $confId): void
    {
        $this->dispatch('master.konf-akun-trans.requestDelete', confId: $confId);
    }

    #[On('master.konf-akun-trans.saved')]
    public function refreshAfterSaved(): void { $this->resetPage(); }

    #[Computed]
    public function rows()
    {
        $q = DB::table('skacc_confacctxns as c')
            ->leftJoin('skacc_accountses as a', 'a.acc_id', '=', 'c.acc_id')
            ->select('c.conf_id', 'c.conf_desc', 'c.acc_id', 'a.acc_desc')
            ->orderByRaw("lpad(c.conf_id, 30, '0')");   // urut angka: 1, 2, … 10, 11 (bukan 1, 10, 11, 2)

        if (trim($this->searchKeyword) !== '') {
            $kw = mb_strtoupper(trim($this->searchKeyword));
            $q->where(function ($sub) use ($kw) {
                $sub->whereRaw('UPPER(c.conf_id) LIKE ?', ["%{$kw}%"])
                    ->orWhereRaw('UPPER(c.conf_desc) LIKE ?', ["%{$kw}%"])
                    ->orWhereRaw('UPPER(c.acc_id) LIKE ?', ["%{$kw}%"])
                    ->orWhereRaw('UPPER(a.acc_desc) LIKE ?', ["%{$kw}%"]);
            });
        }

        return $q->paginate($this->itemsPerPage);
    }
};
?>

<div>
    <x-page-title
        title="Master Konfigurasi Akun Transaksi"
        subtitle="Mapping akun-default per jenis transaksi. Sumber: skacc_confacctxns. Tiap CONF_ID menunjuk ke satu ACC_ID di skacc_accountses." />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-white dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-2 pb-6">

            <div class="sticky z-30 px-4 py-3 bg-white border-b border-gray-200 top-20 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <div class="flex flex-1 gap-2">
                        <x-text-input type="text"
                            wire:model.live.debounce.300ms="searchKeyword"
                            placeholder="Cari konfigurasi (kode/desc/akun)..." class="flex-1 max-w-md" />
                    </div>
                    <div class="flex items-center justify-end gap-2">
                        <div class="w-28">
                            <x-select-input wire:model.live="itemsPerPage">
                                <option value="5">5</option>
                                <option value="10">10</option>
                                <option value="15">15</option>
                                <option value="20">20</option>
                                <option value="100">100</option>
                            </x-select-input>
                        </div>
                        @can('master.konf-akun-trans.tambah')
                        <x-primary-button type="button" wire:click="openCreate">
                            + Tambah Konfigurasi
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
                                <th>CONF ID</th>
                                <th>DESKRIPSI</th>
                                <th>ACC ID</th>
                                <th>NAMA AKUN</th>
                                <th class="w-44">AKSI</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($this->rows as $row)
                                <tr wire:key="conf-{{ $row->conf_id }}">
                                    <td class="ds-td-token">{{ $row->conf_id }}</td>
                                    <td>{{ $row->conf_desc ?: '—' }}</td>
                                    <td class="ds-td-token">{{ $row->acc_id }}</td>
                                    <td class="text-xs text-muted dark:text-gray-400">
                                        {{ $row->acc_desc ?: '—' }}
                                    </td>
                                    <td>
                                        <div class="flex flex-wrap gap-1">
                                            @can('master.konf-akun-trans.ubah')
                                            <x-action-edit wire:click="openEdit('{{ $row->conf_id }}')" />
                                            @endcan
                                            @can('master.konf-akun-trans.hapus')
                                            <x-action-delete
                                                :action="'requestDelete(\'' . $row->conf_id . '\')'"
                                                title="Hapus Konfigurasi"
                                                message="Yakin hapus konfigurasi {{ $row->conf_id }}?" />
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">
                                        Konfigurasi tidak ditemukan.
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

            <livewire:pages::master.master-akuntansi.master-konf-akun-trans.master-konf-akun-trans-actions wire:key="master-konf-akun-trans-actions" />
        </div>
    </div>
</div>
