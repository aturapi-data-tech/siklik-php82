<?php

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
        'uom_id'        => '',
        'uom_desc'      => '',
        'active_status' => '1',
    ];

    public function mount(): void
    {
        $this->registerAreas(['modal']);
    }

    #[On('master.uom.openCreate')]
    #[Authorize('master.uom.tambah')]
    public function openCreate(): void
    {
        $this->resetForm();
        $this->formMode   = 'create';
        $this->originalId = '';
        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-uom-actions');
        $this->dispatch('focus-uom-id');
    }

    #[On('master.uom.openEdit')]
    #[Authorize('master.uom.ubah')]
    public function openEdit(string $uomId): void
    {
        $row = DB::table('skmst_uoms')->where('uom_id', $uomId)->first();
        if (!$row) return;

        $this->resetForm();
        $this->formMode   = 'edit';
        $this->originalId = $uomId;
        $this->form = [
            'uom_id'        => (string) $row->uom_id,
            'uom_desc'      => (string) ($row->uom_desc ?? ''),
            'active_status' => (string) ($row->active_status ?? '1'),
        ];

        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-uom-actions');
        $this->dispatch('focus-uom-desc');
    }

    #[On('master.uom.toggleActive')]
    #[Authorize('master.uom.ubah')]
    public function toggleActive(string $uomId): void
    {
        $cur = (string) DB::table('skmst_uoms')->where('uom_id', $uomId)->value('active_status');
        $next = $cur === '1' ? '0' : '1';
        DB::table('skmst_uoms')->where('uom_id', $uomId)->update(['active_status' => $next]);
        $this->dispatch('toast', type: 'success',
            message: 'Status UoM → ' . ($next === '1' ? 'AKTIF' : 'NONAKTIF'));
        $this->dispatch('master.uom.saved');
    }

    #[On('master.uom.requestDelete')]
    #[Authorize('master.uom.hapus')]
    public function deleteUom(string $uomId): void
    {
        try {
            $isUsed = DB::table('skmst_products')->where('uom_id', $uomId)->exists();
            if ($isUsed) {
                $this->dispatch('toast', type: 'error', message: 'Satuan tidak bisa dihapus karena masih dipakai pada data produk.');
                return;
            }

            $deleted = DB::table('skmst_uoms')->where('uom_id', $uomId)->delete();
            if ($deleted === 0) {
                $this->dispatch('toast', type: 'error', message: 'Data satuan tidak ditemukan.');
                return;
            }

            $this->dispatch('toast', type: 'success', message: 'Satuan berhasil dihapus.');
            $this->dispatch('master.uom.saved');
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'ORA-02292')) {
                $this->dispatch('toast', type: 'error', message: 'Satuan tidak bisa dihapus karena masih dipakai di data lain.');
                return;
            }
            throw $e;
        }
    }

    public function save(): void
    {
        Gate::authorize($this->formMode === 'create' ? 'master.uom.tambah' : 'master.uom.ubah');

        // ID tampil huruf besar (CSS) — samakan nilainya SEBELUM validasi regex [A-Z0-9_-] & unique.
        if ($this->formMode === 'create') {
            $this->form['uom_id'] = mb_strtoupper(trim((string) $this->form['uom_id']));
        }
        $rules = [
            'form.uom_id'        => $this->formMode === 'create'
                ? 'required|string|max:25|regex:/^[A-Z0-9_-]+$/|unique:skmst_uoms,uom_id'
                : 'required|string',
            'form.uom_desc'      => 'required|string|max:100',
            'form.active_status' => 'required|in:0,1',
        ];

        $messages = [
            'form.uom_id.required' => 'ID Satuan wajib diisi.',
            'form.uom_id.max'      => 'ID Satuan maksimal 25 karakter.',
            'form.uom_id.regex'    => 'ID Satuan hanya huruf besar / angka / "_" / "-".',
            'form.uom_id.unique'   => 'ID Satuan sudah digunakan.',
            'form.uom_desc.required' => 'Nama Satuan wajib diisi.',
            'form.uom_desc.max'      => 'Nama Satuan maksimal 100 karakter.',
            'form.active_status.required' => 'Status wajib dipilih.',
        ];

        $attributes = [
            'form.uom_id'        => 'ID Satuan',
            'form.uom_desc'      => 'Nama Satuan',
            'form.active_status' => 'Status',
        ];

        $this->validate($rules, $messages, $attributes);

        $payload = [
            'uom_desc'      => mb_strtoupper($this->form['uom_desc']),
            'active_status' => $this->form['active_status'],
        ];

        if ($this->formMode === 'create') {
            DB::table('skmst_uoms')->insert([
                'uom_id' => mb_strtoupper($this->form['uom_id']),
                ...$payload,
            ]);
        } else {
            DB::table('skmst_uoms')->where('uom_id', $this->originalId)->update($payload);
        }

        $this->dispatch('toast', type: 'success', message: 'Data uom berhasil disimpan.');
        $this->closeModal();
        $this->dispatch('master.uom.saved');
    }

    public function closeModal(): void
    {
        $this->resetForm();
        $this->dispatch('close-modal', name: 'master-uom-actions');
        $this->resetVersion();
    }

    private function resetForm(): void
    {
        $this->form = ['uom_id' => '', 'uom_desc' => '', 'active_status' => '1'];
        $this->resetValidation();
    }
};
?>

<div>
    <x-modal name="master-uom-actions" size="full" height="full" focusable>
        <x-dirty-modal-content
            name="master-uom-actions"
            event="master.uom.saved"
            label="UOM"
            :wireKey="$this->renderKey('modal', [$formMode, $originalId])">

            <x-modul-dokumen.header :judul="$formMode === 'edit' ? 'Ubah Satuan' : 'Tambah Satuan'"
                ikon="M3 6l3 1m0 0l-3 9a5.002 5.002 0 006.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 006.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3"
                tutupAlpine="tryClose()">
                Uom produk apotek/toko (CAT).
                <x-slot:badge>
                    <x-badge :variant="$formMode === 'edit' ? 'warning' : 'success'">
                        {{ $formMode === 'edit' ? 'Mode: Edit' : 'Mode: Tambah' }}
                    </x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            <div class="flex-1 px-4 py-4 bg-gray-50/70 dark:bg-gray-950/20"
                 x-data
                 x-on:focus-uom-id.window="$nextTick(() => setTimeout(() => $refs.inputUomId?.focus(), 150))"
                 x-on:focus-uom-desc.window="$nextTick(() => setTimeout(() => $refs.inputUomDesc?.focus(), 150))">

                <x-border-form title="Data Satuan">
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <x-input-label value="ID Satuan" />
                                <x-text-input wire:model.live="form.uom_id" x-ref="inputUomId"
                                    maxlength="25"
                                    :disabled="$formMode === 'edit'"
                                    :error="$errors->has('form.uom_id')"
                                    class="w-full mt-1 uppercase"
                                    x-on:keydown.enter.prevent="$refs.inputUomDesc?.focus()" />
                                <x-input-error :messages="$errors->get('form.uom_id')" class="mt-1" />
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label value="Nama Satuan" />
                                <x-text-input wire:model.live="form.uom_desc" x-ref="inputUomDesc"
                                    maxlength="100"
                                    :error="$errors->has('form.uom_desc')"
                                    class="w-full mt-1 uppercase"
                                    x-on:keydown.enter.prevent="$wire.save()" />
                                <x-input-error :messages="$errors->get('form.uom_desc')" class="mt-1" />
                            </div>
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <x-input-label value="Status" />
                                <x-select-input wire:model.live="form.active_status"
                                    :error="$errors->has('form.active_status')"
                                    class="w-full mt-1">
                                    <option value="1">AKTIF</option>
                                    <option value="0">NONAKTIF</option>
                                </x-select-input>
                                <x-input-error :messages="$errors->get('form.active_status')" class="mt-1" />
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
