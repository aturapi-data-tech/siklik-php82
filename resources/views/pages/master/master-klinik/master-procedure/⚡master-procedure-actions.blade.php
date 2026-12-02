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
        'proc_id'   => '',
        'proc_desc' => '',
    ];

    public function mount(): void
    {
        $this->registerAreas(['modal']);
    }

    #[On('master.procedure.openCreate')]
    #[Authorize('master.procedure.tambah')]
    public function openCreate(): void
    {
        $this->resetForm();
        $this->formMode   = 'create';
        $this->originalId = '';
        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-procedure-actions');
        $this->dispatch('focus-proc-id');
    }

    #[On('master.procedure.openEdit')]
    #[Authorize('master.procedure.ubah')]
    public function openEdit(string $procId): void
    {
        $row = DB::table('skmst_mstprocedures')->where('proc_id', $procId)->first();
        if (!$row) return;

        $this->resetForm();
        $this->formMode   = 'edit';
        $this->originalId = $procId;
        $this->form = [
            'proc_id'   => (string) $row->proc_id,
            'proc_desc' => (string) ($row->proc_desc ?? ''),
        ];

        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-procedure-actions');
        $this->dispatch('focus-proc-desc');
    }

    #[On('master.procedure.requestDelete')]
    #[Authorize('master.procedure.hapus')]
    public function deleteProsedur(string $procId): void
    {
        try {
            $deleted = DB::table('skmst_mstprocedures')->where('proc_id', $procId)->delete();
            if ($deleted === 0) {
                $this->dispatch('toast', type: 'error', message: 'Data prosedur tidak ditemukan.');
                return;
            }

            $this->dispatch('toast', type: 'success', message: 'Prosedur berhasil dihapus.');
            $this->dispatch('master.procedure.saved');
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'ORA-02292')) {
                $this->dispatch('toast', type: 'error', message: 'Prosedur tidak bisa dihapus karena masih dipakai di data lain.');
                return;
            }
            throw $e;
        }
    }

    public function save(): void
    {
        Gate::authorize($this->formMode === 'create' ? 'master.procedure.tambah' : 'master.procedure.ubah');
        $rules = [
            'form.proc_id'   => $this->formMode === 'create'
                ? 'required|string|max:15|regex:/^[A-Z0-9]+$/|unique:skmst_mstprocedures,proc_id'
                : 'required|string',
            'form.proc_desc' => 'required|string|max:250',
        ];

        $messages = [
            'form.proc_id.required' => 'ID Prosedur wajib diisi.',
            'form.proc_id.max'      => 'ID Prosedur maksimal 15 karakter.',
            'form.proc_id.regex'    => 'ID Prosedur hanya boleh huruf besar/angka.',
            'form.proc_id.unique'   => 'ID Prosedur sudah digunakan.',
            'form.proc_desc.required' => 'Deskripsi wajib diisi.',
            'form.proc_desc.max'      => 'Deskripsi maksimal 250 karakter.',
        ];

        $attributes = [
            'form.proc_id'   => 'ID Prosedur',
            'form.proc_desc' => 'Deskripsi',
        ];

        $this->validate($rules, $messages, $attributes);

        $payload = ['proc_desc' => mb_strtoupper($this->form['proc_desc'])];

        if ($this->formMode === 'create') {
            DB::table('skmst_mstprocedures')->insert([
                'proc_id' => mb_strtoupper($this->form['proc_id']),
                ...$payload,
            ]);
        } else {
            DB::table('skmst_mstprocedures')->where('proc_id', $this->originalId)->update($payload);
        }

        $this->dispatch('toast', type: 'success', message: 'Data prosedur berhasil disimpan.');
        $this->closeModal();
        $this->dispatch('master.procedure.saved');
    }

    public function closeModal(): void
    {
        $this->resetForm();
        $this->dispatch('close-modal', name: 'master-procedure-actions');
        $this->resetVersion();
    }

    private function resetForm(): void
    {
        $this->form = ['proc_id' => '', 'proc_desc' => ''];
        $this->resetValidation();
    }
};
?>

<div>
    <x-modal name="master-procedure-actions" size="full" height="full" focusable>
        <x-dirty-modal-content
            name="master-procedure-actions"
            event="master.procedure.saved"
            label="Prosedur"
            :wireKey="$this->renderKey('modal', [$formMode, $originalId])">

            <x-modul-dokumen.header :judul="$formMode === 'edit' ? 'Ubah Prosedur' : 'Tambah Prosedur'"
                ikon="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                tutupAlpine="tryClose()">
                Prosedur medis (ICD-9).
                <x-slot:badge>
                    <x-badge :variant="$formMode === 'edit' ? 'warning' : 'success'">
                        {{ $formMode === 'edit' ? 'Mode: Edit' : 'Mode: Tambah' }}
                    </x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            <div class="flex-1 px-4 py-4 bg-gray-50/70 dark:bg-gray-950/20"
                 x-data
                 x-on:focus-proc-id.window="$nextTick(() => setTimeout(() => $refs.inputProcId?.focus(), 150))"
                 x-on:focus-proc-desc.window="$nextTick(() => setTimeout(() => $refs.inputProcDesc?.focus(), 150))">

                <x-border-form title="Data Prosedur">
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <x-input-label value="ID" />
                                <x-text-input wire:model.live="form.proc_id" x-ref="inputProcId"
                                    maxlength="15"
                                    :disabled="$formMode === 'edit'"
                                    :error="$errors->has('form.proc_id')"
                                    class="w-full mt-1 uppercase"
                                    x-on:keydown.enter.prevent="$refs.inputProcDesc?.focus()" />
                                <x-input-error :messages="$errors->get('form.proc_id')" class="mt-1" />
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label value="Deskripsi" />
                                <x-text-input wire:model.live="form.proc_desc" x-ref="inputProcDesc"
                                    maxlength="250"
                                    :error="$errors->has('form.proc_desc')"
                                    class="w-full mt-1 uppercase"
                                    x-on:keydown.enter.prevent="$wire.save()" />
                                <x-input-error :messages="$errors->get('form.proc_desc')" class="mt-1" />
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
