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
    public int    $originalId = 0;
    public array  $renderVersions = [];
    protected array $renderAreas  = ['modal'];

    public array $form = [
        'prop_id'   => '',
        'prop_name' => '',
    ];

    public function mount(): void
    {
        $this->registerAreas(['modal']);
    }

    // ─── Open Create ──────────────────────────────────────────────────────────
    #[On('master.provinsi.openCreate')]
    #[Authorize('master.provinsi.tambah')]
    public function openCreate(): void
    {
        $this->resetForm();
        $this->formMode   = 'create';
        $this->originalId = 0;
        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-provinsi-actions');
        $this->dispatch('focus-prop-id');
    }

    // ─── Open Edit ────────────────────────────────────────────────────────────
    #[On('master.provinsi.openEdit')]
    #[Authorize('master.provinsi.ubah')]
    public function openEdit(int $propId): void
    {
        $row = DB::table('skmst_propinsis')->where('prop_id', $propId)->first();
        if (!$row) return;

        $this->resetForm();
        $this->formMode   = 'edit';
        $this->originalId = $propId;
        $this->form = [
            'prop_id'   => (string) $row->prop_id,
            'prop_name' => (string) ($row->prop_name ?? ''),
        ];

        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-provinsi-actions');
        $this->dispatch('focus-prop-name');
    }

    // ─── Delete ───────────────────────────────────────────────────────────────
    #[On('master.provinsi.requestDelete')]
    #[Authorize('master.provinsi.hapus')]
    public function deleteProvinsi(int $propId): void
    {
        try {
            $isUsed = DB::table('skmst_kabupatens')->where('prop_id', $propId)->exists();
            if ($isUsed) {
                $this->dispatch('toast', type: 'error', message: 'Provinsi tidak bisa dihapus karena masih dipakai pada data kabupaten.');
                return;
            }

            $deleted = DB::table('skmst_propinsis')->where('prop_id', $propId)->delete();
            if ($deleted === 0) {
                $this->dispatch('toast', type: 'error', message: 'Data provinsi tidak ditemukan.');
                return;
            }

            $this->dispatch('toast', type: 'success', message: 'Provinsi berhasil dihapus.');
            $this->dispatch('master.provinsi.saved');
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'ORA-02292')) {
                $this->dispatch('toast', type: 'error', message: 'Provinsi tidak bisa dihapus karena masih dipakai di data lain.');
                return;
            }
            throw $e;
        }
    }

    // ─── Save ─────────────────────────────────────────────────────────────────
    public function save(): void
    {
        Gate::authorize($this->formMode === 'create' ? 'master.provinsi.tambah' : 'master.provinsi.ubah');
        $rules = [
            'form.prop_id'   => $this->formMode === 'create'
                ? 'required|integer|min:1|max:99|unique:skmst_propinsis,prop_id'
                : 'required|integer',
            'form.prop_name' => 'required|string|max:50',
        ];

        $messages = [
            'form.prop_id.required' => 'ID Provinsi wajib diisi.',
            'form.prop_id.integer'  => 'ID Provinsi harus berupa angka.',
            'form.prop_id.min'      => 'ID Provinsi minimal 1.',
            'form.prop_id.max'      => 'ID Provinsi maksimal 99.',
            'form.prop_id.unique'   => 'ID Provinsi sudah digunakan.',
            'form.prop_name.required' => 'Nama Provinsi wajib diisi.',
            'form.prop_name.max'      => 'Nama Provinsi maksimal 50 karakter.',
        ];

        $attributes = [
            'form.prop_id'   => 'ID Provinsi',
            'form.prop_name' => 'Nama Provinsi',
        ];

        $this->validate($rules, $messages, $attributes);

        $payload = ['prop_name' => mb_strtoupper($this->form['prop_name'])];

        if ($this->formMode === 'create') {
            DB::table('skmst_propinsis')->insert(['prop_id' => (int) $this->form['prop_id'], ...$payload]);
        } else {
            DB::table('skmst_propinsis')->where('prop_id', $this->originalId)->update($payload);
        }

        $this->dispatch('toast', type: 'success', message: 'Data provinsi berhasil disimpan.');
        $this->closeModal();
        $this->dispatch('master.provinsi.saved');
    }

    // ─── Close ────────────────────────────────────────────────────────────────
    public function closeModal(): void
    {
        $this->resetForm();
        $this->dispatch('close-modal', name: 'master-provinsi-actions');
        $this->resetVersion();
    }

    private function resetForm(): void
    {
        $this->form = ['prop_id' => '', 'prop_name' => ''];
        $this->resetValidation();
    }
};
?>

<div>
    <x-modal name="master-provinsi-actions" size="full" height="full" focusable>
        <x-dirty-modal-content
            name="master-provinsi-actions"
            event="master.provinsi.saved"
            label="Provinsi"
            :wireKey="$this->renderKey('modal', [$formMode, $originalId])">

            {{-- HEADER --}}
            <x-modul-dokumen.header :judul="$formMode === 'edit' ? 'Ubah Data Provinsi' : 'Tambah Data Provinsi'"
                ikon="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0zM15 11a3 3 0 11-6 0 3 3 0 016 0z"
                tutupAlpine="tryClose()">
                Master provinsi — referensi wilayah alamat pasien.
                <x-slot:badge>
                    <x-badge :variant="$formMode === 'edit' ? 'warning' : 'success'">
                        {{ $formMode === 'edit' ? 'Mode: Edit' : 'Mode: Tambah' }}
                    </x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            {{-- BODY --}}
            <div class="flex-1 px-4 py-4 bg-gray-50/70 dark:bg-gray-950/20"
                 x-data
                 x-on:focus-prop-id.window="$nextTick(() => setTimeout(() => $refs.inputPropId?.focus(), 150))"
                 x-on:focus-prop-name.window="$nextTick(() => setTimeout(() => $refs.inputPropName?.focus(), 150))">

                <x-border-form title="Data Provinsi">
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <x-input-label value="ID Provinsi" />
                                <x-text-input wire:model.live="form.prop_id" x-ref="inputPropId"
                                    type="number" min="1" max="99"
                                    :disabled="$formMode === 'edit'"
                                    :error="$errors->has('form.prop_id')"
                                    class="w-full mt-1"
                                    x-on:keydown.enter.prevent="$refs.inputPropName?.focus()" />
                                <x-input-error :messages="$errors->get('form.prop_id')" class="mt-1" />
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label value="Nama Provinsi" />
                                <x-text-input wire:model.live="form.prop_name" x-ref="inputPropName"
                                    maxlength="50"
                                    :error="$errors->has('form.prop_name')"
                                    class="w-full mt-1 uppercase"
                                    x-on:keydown.enter.prevent="$wire.save()" />
                                <x-input-error :messages="$errors->get('form.prop_name')" class="mt-1" />
                            </div>
                        </div>
                    </div>
                </x-border-form>
            </div>

            {{-- FOOTER --}}
            <div class="sticky bottom-0 z-10 px-6 py-4 mt-auto bg-white border-t border-gray-200 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex items-center justify-between gap-3">
                    <div class="text-xs text-gray-500 dark:text-gray-400">
                        <kbd class="px-1.5 py-0.5 text-xs font-semibold bg-gray-100 border border-gray-300 rounded dark:bg-gray-800 dark:border-gray-600">Enter</kbd>
                        <span class="mx-0.5">di field terakhir untuk simpan</span>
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
