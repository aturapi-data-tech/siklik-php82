<?php

// Form Master Ruangan (SKMST_RUANGANS). Pola Master Satuan. Hapus ditolak bila ruangan sudah dipakai pengeluaran.

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;

new class extends Component {
    use WithRenderVersioningTrait;

    #[Locked]
    public string $formMode   = 'create';
    #[Locked]
    public string $originalId = '';
    public array  $renderVersions = [];
    protected array $renderAreas  = ['modal'];

    public array $form = [
        'ruangan_id'    => '',
        'ruangan_desc'  => '',
        'active_status' => '1',
    ];

    public function mount(): void
    {
        $this->registerAreas(['modal']);
    }

    #[On('master.ruangan.openCreate')]
    #[Authorize('master.ruangan.tambah')]
    public function openCreate(): void
    {
        $this->resetForm();
        $this->formMode   = 'create';
        $this->originalId = '';
        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-ruangan-actions');
        $this->dispatch('focus-ruangan-id');
    }

    #[On('master.ruangan.openEdit')]
    #[Authorize('master.ruangan.ubah')]
    public function openEdit(string $ruanganId): void
    {
        $row = DB::table('skmst_ruangans')->where('ruangan_id', $ruanganId)->first();
        if (!$row) return;

        $this->resetForm();
        $this->formMode   = 'edit';
        $this->originalId = $ruanganId;
        $this->form = [
            'ruangan_id'    => (string) $row->ruangan_id,
            'ruangan_desc'  => (string) ($row->ruangan_desc ?? ''),
            'active_status' => (string) ($row->active_status ?? '1'),
        ];

        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-ruangan-actions');
        $this->dispatch('focus-ruangan-desc');
    }

    #[On('master.ruangan.toggleActive')]
    #[Authorize('master.ruangan.ubah')]
    public function toggleActive(string $ruanganId): void
    {
        $cur = (string) DB::table('skmst_ruangans')->where('ruangan_id', $ruanganId)->value('active_status');
        $next = $cur === '1' ? '0' : '1';
        DB::table('skmst_ruangans')->where('ruangan_id', $ruanganId)->update(['active_status' => $next]);
        $this->dispatch('toast', type: 'success', message: 'Status ruangan → ' . ($next === '1' ? 'AKTIF' : 'NONAKTIF'));
        $this->dispatch('master.ruangan.saved');
    }

    #[On('master.ruangan.requestDelete')]
    #[Authorize('master.ruangan.hapus')]
    public function deleteRuangan(string $ruanganId): void
    {
        try {
            if (DB::table('sktxn_keluarhdrnons')->where('ruangan_id', $ruanganId)->exists()) {
                $this->dispatch('toast', type: 'error', message: 'Ruangan sudah dipakai di pengeluaran barang — nonaktifkan saja.');
                return;
            }

            $deleted = DB::table('skmst_ruangans')->where('ruangan_id', $ruanganId)->delete();
            if ($deleted === 0) {
                $this->dispatch('toast', type: 'error', message: 'Data ruangan tidak ditemukan.');
                return;
            }

            $this->dispatch('toast', type: 'success', message: 'Ruangan berhasil dihapus.');
            $this->dispatch('master.ruangan.saved');
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'ORA-02292')) {
                $this->dispatch('toast', type: 'error', message: 'Ruangan tidak bisa dihapus karena masih dipakai di data lain.');
                return;
            }
            throw $e;
        }
    }

    public function save(): void
    {
        Gate::authorize($this->formMode === 'create' ? 'master.ruangan.tambah' : 'master.ruangan.ubah');

        // Kode tampil huruf besar — samakan nilainya SEBELUM validasi regex & unique.
        if ($this->formMode === 'create') {
            $this->form['ruangan_id'] = mb_strtoupper(trim((string) $this->form['ruangan_id']));
        }

        $this->validate([
            'form.ruangan_id'    => $this->formMode === 'create'
                ? 'required|string|max:10|regex:/^[A-Z0-9_-]+$/|unique:skmst_ruangans,ruangan_id'
                : 'required|string',
            'form.ruangan_desc'  => 'required|string|max:100',
            'form.active_status' => 'required|in:0,1',
        ], [
            'form.ruangan_id.required'   => 'Kode ruangan wajib diisi.',
            'form.ruangan_id.max'        => 'Kode ruangan maksimal 10 karakter.',
            'form.ruangan_id.regex'      => 'Kode ruangan hanya huruf besar / angka / "_" / "-".',
            'form.ruangan_id.unique'     => 'Kode ruangan sudah digunakan.',
            'form.ruangan_desc.required' => 'Nama ruangan wajib diisi.',
            'form.ruangan_desc.max'      => 'Nama ruangan maksimal 100 karakter.',
        ], [
            'form.ruangan_id'    => 'Kode Ruangan',
            'form.ruangan_desc'  => 'Nama Ruangan',
            'form.active_status' => 'Status',
        ]);

        $payload = [
            'ruangan_desc'  => mb_strtoupper(trim($this->form['ruangan_desc'])),
            'active_status' => $this->form['active_status'],
        ];

        if ($this->formMode === 'create') {
            DB::table('skmst_ruangans')->insert(['ruangan_id' => $this->form['ruangan_id'], ...$payload]);
        } else {
            DB::table('skmst_ruangans')->where('ruangan_id', $this->originalId)->update($payload);
        }

        $this->dispatch('toast', type: 'success', message: 'Data ruangan berhasil disimpan.');
        $this->closeModal();
        $this->dispatch('master.ruangan.saved');
    }

    public function closeModal(): void
    {
        $this->resetForm();
        $this->dispatch('close-modal', name: 'master-ruangan-actions');
        $this->resetVersion();
    }

    private function resetForm(): void
    {
        $this->form = ['ruangan_id' => '', 'ruangan_desc' => '', 'active_status' => '1'];
        $this->resetValidation();
    }
};
?>

<div>
    <x-modal name="master-ruangan-actions" size="full" height="full" focusable>
        <x-dirty-modal-content
            name="master-ruangan-actions"
            event="master.ruangan.saved"
            label="Ruangan"
            :wireKey="$this->renderKey('modal', [$formMode, $originalId])">

            <x-modul-dokumen.header :judul="$formMode === 'edit' ? 'Ubah Ruangan' : 'Tambah Ruangan'"
                ikon="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"
                tutupAlpine="tryClose()">
                Ruangan tujuan pengeluaran barang non-medis.
                <x-slot:badge>
                    <x-badge :variant="$formMode === 'edit' ? 'warning' : 'success'">
                        {{ $formMode === 'edit' ? 'Mode: Edit' : 'Mode: Tambah' }}
                    </x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            <div class="flex-1 px-4 py-4 bg-gray-50/70 dark:bg-gray-950/20"
                 x-data
                 x-on:focus-ruangan-id.window="$nextTick(() => setTimeout(() => $refs.inputRuanganId?.focus(), 150))"
                 x-on:focus-ruangan-desc.window="$nextTick(() => setTimeout(() => $refs.inputRuanganDesc?.focus(), 150))">

                <x-border-form title="Data Ruangan">
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <x-input-label value="Kode Ruangan" />
                                <x-text-input wire:model.live="form.ruangan_id" x-ref="inputRuanganId"
                                    maxlength="10" placeholder="mis. IPS"
                                    :disabled="$formMode === 'edit'"
                                    :error="$errors->has('form.ruangan_id')"
                                    class="w-full mt-1 uppercase"
                                    x-on:keydown.enter.prevent="$refs.inputRuanganDesc?.focus()" />
                                <x-input-error :messages="$errors->get('form.ruangan_id')" class="mt-1" />
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label value="Nama Ruangan" />
                                <x-text-input wire:model.live="form.ruangan_desc" x-ref="inputRuanganDesc"
                                    maxlength="100" placeholder="mis. INSTALASI PEMELIHARAAN SARANA"
                                    :error="$errors->has('form.ruangan_desc')"
                                    class="w-full mt-1 uppercase"
                                    x-on:keydown.enter.prevent="$wire.save()" />
                                <x-input-error :messages="$errors->get('form.ruangan_desc')" class="mt-1" />
                            </div>
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <x-input-label value="Status" />
                                <x-select-input wire:model.live="form.active_status" class="w-full mt-1">
                                    <option value="1">AKTIF</option>
                                    <option value="0">NONAKTIF</option>
                                </x-select-input>
                            </div>
                        </div>
                    </div>
                </x-border-form>
            </div>

            <div class="sticky bottom-0 z-10 px-6 py-4 mt-auto bg-white border-t border-gray-200 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex items-center justify-between gap-3">
                    <div class="text-xs text-gray-500 dark:text-gray-400">
                        <kbd class="px-1.5 py-0.5 text-xs font-semibold bg-gray-100 border border-gray-300 rounded dark:bg-gray-800 dark:border-gray-600">Enter</kbd>
                        <span class="mx-0.5">untuk pindah field</span>
                    </div>
                    <div class="flex justify-end gap-2">
                        <x-secondary-button type="button" x-on:click="tryClose()"><x-ikon nama="batal" /> Batal</x-secondary-button>
                        <x-primary-button type="button" wire:click="save" wire:loading.attr="disabled">
                            <span wire:loading.remove class="inline-flex items-center gap-1.5"><x-ikon nama="simpan" /> Simpan</span>
                            <span wire:loading>Saving...</span>
                        </x-primary-button>
                    </div>
                </div>
            </div>

        </x-dirty-modal-content>
    </x-modal>
</div>
