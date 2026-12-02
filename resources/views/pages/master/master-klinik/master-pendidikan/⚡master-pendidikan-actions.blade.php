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
        'edu_id'   => '',
        'edu_desc' => '',
    ];

    public function mount(): void
    {
        $this->registerAreas(['modal']);
    }

    // ─── Open Create ──────────────────────────────────────────────────────────
    #[On('master.pendidikan.openCreate')]
    #[Authorize('master.pendidikan.tambah')]
    public function openCreate(): void
    {
        $this->resetForm();
        $this->formMode   = 'create';
        $this->originalId = 0;
        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-pendidikan-actions');
        $this->dispatch('focus-edu-id');
    }

    // ─── Open Edit ────────────────────────────────────────────────────────────
    #[On('master.pendidikan.openEdit')]
    #[Authorize('master.pendidikan.ubah')]
    public function openEdit(int $eduId): void
    {
        $row = DB::table('skmst_educations')->where('edu_id', $eduId)->first();
        if (!$row) return;

        $this->resetForm();
        $this->formMode   = 'edit';
        $this->originalId = $eduId;
        $this->form = [
            'edu_id'   => (string) $row->edu_id,
            'edu_desc' => (string) ($row->edu_desc ?? ''),
        ];

        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-pendidikan-actions');
        $this->dispatch('focus-edu-desc');
    }

    // ─── Delete ───────────────────────────────────────────────────────────────
    #[On('master.pendidikan.requestDelete')]
    #[Authorize('master.pendidikan.hapus')]
    public function deletePendidikan(int $eduId): void
    {
        try {
            $isUsed = DB::table('skmst_pasiens')->where('edu_id', $eduId)->exists();
            if ($isUsed) {
                $this->dispatch('toast', type: 'error', message: 'Pendidikan tidak bisa dihapus karena masih dipakai pada data pasien.');
                return;
            }

            $deleted = DB::table('skmst_educations')->where('edu_id', $eduId)->delete();
            if ($deleted === 0) {
                $this->dispatch('toast', type: 'error', message: 'Data pendidikan tidak ditemukan.');
                return;
            }

            $this->dispatch('toast', type: 'success', message: 'Pendidikan berhasil dihapus.');
            $this->dispatch('master.pendidikan.saved');
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'ORA-02292')) {
                $this->dispatch('toast', type: 'error', message: 'Pendidikan tidak bisa dihapus karena masih dipakai di data lain.');
                return;
            }
            throw $e;
        }
    }

    // ─── Save ─────────────────────────────────────────────────────────────────
    public function save(): void
    {
        Gate::authorize($this->formMode === 'create' ? 'master.pendidikan.tambah' : 'master.pendidikan.ubah');
        $rules = [
            'form.edu_id'   => $this->formMode === 'create'
                ? 'required|integer|min:1|max:99|unique:skmst_educations,edu_id'
                : 'required|integer',
            'form.edu_desc' => 'required|string|max:25',
        ];

        $messages = [
            'form.edu_id.required' => 'ID Pendidikan wajib diisi.',
            'form.edu_id.integer'  => 'ID Pendidikan harus berupa angka.',
            'form.edu_id.min'      => 'ID Pendidikan minimal 1.',
            'form.edu_id.max'      => 'ID Pendidikan maksimal 99.',
            'form.edu_id.unique'   => 'ID Pendidikan sudah digunakan.',
            'form.edu_desc.required' => 'Nama Pendidikan wajib diisi.',
            'form.edu_desc.max'      => 'Nama Pendidikan maksimal 25 karakter.',
        ];

        $attributes = [
            'form.edu_id'   => 'ID Pendidikan',
            'form.edu_desc' => 'Nama Pendidikan',
        ];

        $this->validate($rules, $messages, $attributes);

        $payload = ['edu_desc' => mb_strtoupper($this->form['edu_desc'])];

        if ($this->formMode === 'create') {
            DB::table('skmst_educations')->insert(['edu_id' => (int) $this->form['edu_id'], ...$payload]);
        } else {
            DB::table('skmst_educations')->where('edu_id', $this->originalId)->update($payload);
        }

        $this->dispatch('toast', type: 'success', message: 'Data pendidikan berhasil disimpan.');
        $this->closeModal();
        $this->dispatch('master.pendidikan.saved');
    }

    // ─── Close ────────────────────────────────────────────────────────────────
    public function closeModal(): void
    {
        $this->resetForm();
        $this->dispatch('close-modal', name: 'master-pendidikan-actions');
        $this->resetVersion();
    }

    private function resetForm(): void
    {
        $this->form = ['edu_id' => '', 'edu_desc' => ''];
        $this->resetValidation();
    }
};
?>

<div>
    <x-modal name="master-pendidikan-actions" size="full" height="full" focusable>
        <x-dirty-modal-content
            name="master-pendidikan-actions"
            event="master.pendidikan.saved"
            label="Pendidikan"
            :wireKey="$this->renderKey('modal', [$formMode, $originalId])">

            {{-- HEADER --}}
            <x-modul-dokumen.header :judul="$formMode === 'edit' ? 'Ubah Data Pendidikan' : 'Tambah Data Pendidikan'"
                ikon="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"
                tutupAlpine="tryClose()">
                Lengkapi informasi pendidikan pasien.
                <x-slot:badge>
                    <x-badge :variant="$formMode === 'edit' ? 'warning' : 'success'">
                        {{ $formMode === 'edit' ? 'Mode: Edit' : 'Mode: Tambah' }}
                    </x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            {{-- BODY --}}
            <div class="flex-1 px-4 py-4 bg-gray-50/70 dark:bg-gray-950/20"
                 x-data
                 x-on:focus-edu-id.window="$nextTick(() => setTimeout(() => $refs.inputEduId?.focus(), 150))"
                 x-on:focus-edu-desc.window="$nextTick(() => setTimeout(() => $refs.inputEduDesc?.focus(), 150))">

                <x-border-form title="Data Pendidikan">
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <x-input-label value="ID Pendidikan" />
                                <x-text-input wire:model.live="form.edu_id" x-ref="inputEduId"
                                    type="number" min="1" max="99"
                                    :disabled="$formMode === 'edit'"
                                    :error="$errors->has('form.edu_id')"
                                    class="w-full mt-1"
                                    x-on:keydown.enter.prevent="$refs.inputEduDesc?.focus()" />
                                <x-input-error :messages="$errors->get('form.edu_id')" class="mt-1" />
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label value="Nama Pendidikan" />
                                <x-text-input wire:model.live="form.edu_desc" x-ref="inputEduDesc"
                                    maxlength="25"
                                    :error="$errors->has('form.edu_desc')"
                                    class="w-full mt-1 uppercase"
                                    x-on:keydown.enter.prevent="$wire.save()" />
                                <x-input-error :messages="$errors->get('form.edu_desc')" class="mt-1" />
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
