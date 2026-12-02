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
        'entry_id'   => '',
        'entry_desc' => '',
    ];

    public function mount(): void
    {
        $this->registerAreas(['modal']);
    }

    #[On('master.cara-masuk.openCreate')]
    #[Authorize('master.cara-masuk.tambah')]
    public function openCreate(): void
    {
        $this->resetForm();
        $this->formMode   = 'create';
        $this->originalId = '';
        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-cara-masuk-actions');
        $this->dispatch('focus-entry-id');
    }

    #[On('master.cara-masuk.openEdit')]
    #[Authorize('master.cara-masuk.ubah')]
    public function openEdit(string $entryId): void
    {
        $row = DB::table('skmst_entrytypes')->where('entry_id', $entryId)->first();
        if (!$row) return;

        $this->resetForm();
        $this->formMode   = 'edit';
        $this->originalId = $entryId;
        $this->form = [
            'entry_id'   => (string) $row->entry_id,
            'entry_desc' => (string) ($row->entry_desc ?? ''),
        ];

        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-cara-masuk-actions');
        $this->dispatch('focus-entry-desc');
    }

    #[On('master.cara-masuk.requestDelete')]
    #[Authorize('master.cara-masuk.hapus')]
    public function deleteCaraMasuk(string $entryId): void
    {
        try {
            $deleted = DB::table('skmst_entrytypes')->where('entry_id', $entryId)->delete();
            if ($deleted === 0) {
                $this->dispatch('toast', type: 'error', message: 'Data cara masuk tidak ditemukan.');
                return;
            }

            $this->dispatch('toast', type: 'success', message: 'Cara masuk berhasil dihapus.');
            $this->dispatch('master.cara-masuk.saved');
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'ORA-02292')) {
                $this->dispatch('toast', type: 'error', message: 'Cara masuk tidak bisa dihapus karena masih dipakai di data lain.');
                return;
            }
            throw $e;
        }
    }

    public function save(): void
    {
        Gate::authorize($this->formMode === 'create' ? 'master.cara-masuk.tambah' : 'master.cara-masuk.ubah');
        $rules = [
            'form.entry_id'   => $this->formMode === 'create'
                ? 'required|string|max:3|regex:/^[A-Z0-9]+$/|unique:skmst_entrytypes,entry_id'
                : 'required|string',
            'form.entry_desc' => 'required|string|max:50',
        ];

        $messages = [
            'form.entry_id.required' => 'ID Cara Masuk wajib diisi.',
            'form.entry_id.max'      => 'ID Cara Masuk maksimal 3 karakter.',
            'form.entry_id.regex'    => 'ID Cara Masuk hanya boleh huruf besar/angka.',
            'form.entry_id.unique'   => 'ID Cara Masuk sudah digunakan.',
            'form.entry_desc.required' => 'Deskripsi wajib diisi.',
            'form.entry_desc.max'      => 'Deskripsi maksimal 50 karakter.',
        ];

        $attributes = [
            'form.entry_id'   => 'ID Cara Masuk',
            'form.entry_desc' => 'Deskripsi',
        ];

        $this->validate($rules, $messages, $attributes);

        $payload = ['entry_desc' => mb_strtoupper($this->form['entry_desc'])];

        if ($this->formMode === 'create') {
            DB::table('skmst_entrytypes')->insert([
                'entry_id' => mb_strtoupper($this->form['entry_id']),
                ...$payload,
            ]);
        } else {
            DB::table('skmst_entrytypes')->where('entry_id', $this->originalId)->update($payload);
        }

        $this->dispatch('toast', type: 'success', message: 'Data cara masuk berhasil disimpan.');
        $this->closeModal();
        $this->dispatch('master.cara-masuk.saved');
    }

    public function closeModal(): void
    {
        $this->resetForm();
        $this->dispatch('close-modal', name: 'master-cara-masuk-actions');
        $this->resetVersion();
    }

    private function resetForm(): void
    {
        $this->form = ['entry_id' => '', 'entry_desc' => ''];
        $this->resetValidation();
    }
};
?>

<div>
    <x-modal name="master-cara-masuk-actions" size="full" height="full" focusable>
        <x-dirty-modal-content
            name="master-cara-masuk-actions"
            event="master.cara-masuk.saved"
            label="Cara Masuk"
            :wireKey="$this->renderKey('modal', [$formMode, $originalId])">

            <x-modul-dokumen.header :judul="$formMode === 'edit' ? 'Ubah Cara Masuk' : 'Tambah Cara Masuk'"
                ikon="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                tutupAlpine="tryClose()">
                Tipe cara masuk pasien (datang sendiri, rujukan, dll).
                <x-slot:badge>
                    <x-badge :variant="$formMode === 'edit' ? 'warning' : 'success'">
                        {{ $formMode === 'edit' ? 'Mode: Edit' : 'Mode: Tambah' }}
                    </x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            <div class="flex-1 px-4 py-4 bg-gray-50/70 dark:bg-gray-950/20"
                 x-data
                 x-on:focus-entry-id.window="$nextTick(() => setTimeout(() => $refs.inputEntryId?.focus(), 150))"
                 x-on:focus-entry-desc.window="$nextTick(() => setTimeout(() => $refs.inputEntryDesc?.focus(), 150))">

                <x-border-form title="Data Cara Masuk">
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <x-input-label value="ID" />
                                <x-text-input wire:model.live="form.entry_id" x-ref="inputEntryId"
                                    maxlength="3"
                                    :disabled="$formMode === 'edit'"
                                    :error="$errors->has('form.entry_id')"
                                    class="w-full mt-1 uppercase"
                                    x-on:keydown.enter.prevent="$refs.inputEntryDesc?.focus()" />
                                <x-input-error :messages="$errors->get('form.entry_id')" class="mt-1" />
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label value="Deskripsi" />
                                <x-text-input wire:model.live="form.entry_desc" x-ref="inputEntryDesc"
                                    maxlength="50"
                                    :error="$errors->has('form.entry_desc')"
                                    class="w-full mt-1 uppercase"
                                    x-on:keydown.enter.prevent="$wire.save()" />
                                <x-input-error :messages="$errors->get('form.entry_desc')" class="mt-1" />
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
