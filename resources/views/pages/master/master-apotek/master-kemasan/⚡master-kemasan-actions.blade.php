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
        'cont_id'   => '',
        'cont_desc' => '',
    ];

    public function mount(): void
    {
        $this->registerAreas(['modal']);
    }

    #[On('master.kemasan.openCreate')]
    #[Authorize('master.kemasan.tambah')]
    public function openCreate(): void
    {
        $this->resetForm();
        $this->formMode   = 'create';
        $this->originalId = '';
        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-kemasan-actions');
        $this->dispatch('focus-cont-id');
    }

    #[On('master.kemasan.openEdit')]
    #[Authorize('master.kemasan.ubah')]
    public function openEdit(string $contId): void
    {
        $row = DB::table('skmst_contents')->where('cont_id', $contId)->first();
        if (!$row) return;

        $this->resetForm();
        $this->formMode   = 'edit';
        $this->originalId = $contId;
        $this->form = [
            'cont_id'   => (string) $row->cont_id,
            'cont_desc' => (string) ($row->cont_desc ?? ''),
        ];

        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-kemasan-actions');
        $this->dispatch('focus-cont-desc');
    }

    #[On('master.kemasan.requestDelete')]
    #[Authorize('master.kemasan.hapus')]
    public function deleteKemasan(string $contId): void
    {
        try {
            $deleted = DB::table('skmst_contents')->where('cont_id', $contId)->delete();
            if ($deleted === 0) {
                $this->dispatch('toast', type: 'error', message: 'Data kemasan tidak ditemukan.');
                return;
            }

            $this->dispatch('toast', type: 'success', message: 'Kemasan berhasil dihapus.');
            $this->dispatch('master.kemasan.saved');
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'ORA-02292')) {
                $this->dispatch('toast', type: 'error', message: 'Kemasan tidak bisa dihapus karena masih dipakai di data lain.');
                return;
            }
            throw $e;
        }
    }

    public function save(): void
    {
        Gate::authorize($this->formMode === 'create' ? 'master.kemasan.tambah' : 'master.kemasan.ubah');
        $rules = [
            'form.cont_id'   => $this->formMode === 'create'
                ? 'required|string|max:5|regex:/^[A-Z0-9]+$/|unique:skmst_contents,cont_id'
                : 'required|string',
            'form.cont_desc' => 'required|string|max:50',
        ];

        $messages = [
            'form.cont_id.required' => 'ID Kemasan wajib diisi.',
            'form.cont_id.max'      => 'ID Kemasan maksimal 5 karakter.',
            'form.cont_id.regex'    => 'ID Kemasan hanya boleh huruf besar/angka.',
            'form.cont_id.unique'   => 'ID Kemasan sudah digunakan.',
            'form.cont_desc.required' => 'Deskripsi wajib diisi.',
            'form.cont_desc.max'      => 'Deskripsi maksimal 50 karakter.',
        ];

        $attributes = [
            'form.cont_id'   => 'ID Kemasan',
            'form.cont_desc' => 'Deskripsi',
        ];

        $this->validate($rules, $messages, $attributes);

        $payload = ['cont_desc' => mb_strtoupper($this->form['cont_desc'])];

        if ($this->formMode === 'create') {
            DB::table('skmst_contents')->insert([
                'cont_id' => mb_strtoupper($this->form['cont_id']),
                ...$payload,
            ]);
        } else {
            DB::table('skmst_contents')->where('cont_id', $this->originalId)->update($payload);
        }

        $this->dispatch('toast', type: 'success', message: 'Data kemasan berhasil disimpan.');
        $this->closeModal();
        $this->dispatch('master.kemasan.saved');
    }

    public function closeModal(): void
    {
        $this->resetForm();
        $this->dispatch('close-modal', name: 'master-kemasan-actions');
        $this->resetVersion();
    }

    private function resetForm(): void
    {
        $this->form = ['cont_id' => '', 'cont_desc' => ''];
        $this->resetValidation();
    }
};
?>

<div>
    <x-modal name="master-kemasan-actions" size="full" height="full" focusable>
        <x-dirty-modal-content
            name="master-kemasan-actions"
            event="master.kemasan.saved"
            label="Kemasan"
            :wireKey="$this->renderKey('modal', [$formMode, $originalId])">

            <x-modul-dokumen.header :judul="$formMode === 'edit' ? 'Ubah Kemasan' : 'Tambah Kemasan'"
                ikon="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"
                tutupAlpine="tryClose()">
                Kemasan/satuan dasar obat (Tab, Cap, Btl, Box).
                <x-slot:badge>
                    <x-badge :variant="$formMode === 'edit' ? 'warning' : 'success'">
                        {{ $formMode === 'edit' ? 'Mode: Edit' : 'Mode: Tambah' }}
                    </x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            <div class="flex-1 px-4 py-4 bg-gray-50/70 dark:bg-gray-950/20"
                 x-data
                 x-on:focus-cont-id.window="$nextTick(() => setTimeout(() => $refs.inputContId?.focus(), 150))"
                 x-on:focus-cont-desc.window="$nextTick(() => setTimeout(() => $refs.inputContDesc?.focus(), 150))">

                <x-border-form title="Data Kemasan">
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <x-input-label value="ID" />
                                <x-text-input wire:model.live="form.cont_id" x-ref="inputContId"
                                    maxlength="5"
                                    :disabled="$formMode === 'edit'"
                                    :error="$errors->has('form.cont_id')"
                                    class="w-full mt-1 uppercase"
                                    x-on:keydown.enter.prevent="$refs.inputContDesc?.focus()" />
                                <x-input-error :messages="$errors->get('form.cont_id')" class="mt-1" />
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label value="Deskripsi" />
                                <x-text-input wire:model.live="form.cont_desc" x-ref="inputContDesc"
                                    maxlength="50"
                                    :error="$errors->has('form.cont_desc')"
                                    class="w-full mt-1 uppercase"
                                    x-on:keydown.enter.prevent="$wire.save()" />
                                <x-input-error :messages="$errors->get('form.cont_desc')" class="mt-1" />
                            </div>
                        </div>
                    </div>
                </x-border-form>
            </div>

            <div class="sticky bottom-0 z-10 px-6 py-4 mt-auto bg-white border-t border-gray-200 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex items-center justify-between gap-3">
                    <div class="text-xs text-gray-500 dark:text-gray-400">
                        <kbd class="px-1.5 py-0.5 text-xs font-semibold bg-gray-100 border border-gray-300 rounded dark:bg-gray-800 dark:border-gray-600">Enter</kbd>
                        <span class="mx-0.5">untuk simpan</span>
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
