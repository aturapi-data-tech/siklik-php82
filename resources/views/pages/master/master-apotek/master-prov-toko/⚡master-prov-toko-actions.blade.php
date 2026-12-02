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
        'prov_id'   => '',
        'prov_name' => '',
    ];

    public function mount(): void
    {
        $this->registerAreas(['modal']);
    }

    #[On('master.prov-toko.openCreate')]
    #[Authorize('master.prov-toko.tambah')]
    public function openCreate(): void
    {
        $this->resetForm();
        $this->formMode   = 'create';
        $this->originalId = '';
        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-prov-toko-actions');
        $this->dispatch('focus-prov-id');
    }

    #[On('master.prov-toko.openEdit')]
    #[Authorize('master.prov-toko.ubah')]
    public function openEdit(string $provId): void
    {
        $row = DB::table('skmst_provs')->where('prov_id', $provId)->first();
        if (!$row) return;

        $this->resetForm();
        $this->formMode   = 'edit';
        $this->originalId = $provId;
        $this->form = [
            'prov_id'   => (string) $row->prov_id,
            'prov_name' => (string) ($row->prov_name ?? ''),
        ];

        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-prov-toko-actions');
        $this->dispatch('focus-prov-name');
    }

    #[On('master.prov-toko.requestDelete')]
    #[Authorize('master.prov-toko.hapus')]
    public function deleteProvToko(string $provId): void
    {
        try {
            $deleted = DB::table('skmst_provs')->where('prov_id', $provId)->delete();
            if ($deleted === 0) {
                $this->dispatch('toast', type: 'error', message: 'Data provinsi toko tidak ditemukan.');
                return;
            }

            $this->dispatch('toast', type: 'success', message: 'Provinsi toko berhasil dihapus.');
            $this->dispatch('master.prov-toko.saved');
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'ORA-02292')) {
                $this->dispatch('toast', type: 'error', message: 'Provinsi toko tidak bisa dihapus karena masih dipakai di data lain.');
                return;
            }
            throw $e;
        }
    }

    public function save(): void
    {
        Gate::authorize($this->formMode === 'create' ? 'master.prov-toko.tambah' : 'master.prov-toko.ubah');
        $rules = [
            'form.prov_id'   => $this->formMode === 'create'
                ? 'required|string|max:15|regex:/^[A-Z0-9]+$/|unique:skmst_provs,prov_id'
                : 'required|string',
            'form.prov_name' => 'required|string|max:100',
        ];

        $messages = [
            'form.prov_id.required' => 'ID Provinsi Toko wajib diisi.',
            'form.prov_id.max'      => 'ID Provinsi Toko maksimal 15 karakter.',
            'form.prov_id.regex'    => 'ID Provinsi Toko hanya boleh huruf besar/angka.',
            'form.prov_id.unique'   => 'ID Provinsi Toko sudah digunakan.',
            'form.prov_name.required' => 'Deskripsi wajib diisi.',
            'form.prov_name.max'      => 'Deskripsi maksimal 100 karakter.',
        ];

        $attributes = [
            'form.prov_id'   => 'ID Provinsi Toko',
            'form.prov_name' => 'Deskripsi',
        ];

        $this->validate($rules, $messages, $attributes);

        $payload = ['prov_name' => mb_strtoupper($this->form['prov_name'])];

        if ($this->formMode === 'create') {
            DB::table('skmst_provs')->insert([
                'prov_id' => mb_strtoupper($this->form['prov_id']),
                ...$payload,
            ]);
        } else {
            DB::table('skmst_provs')->where('prov_id', $this->originalId)->update($payload);
        }

        $this->dispatch('toast', type: 'success', message: 'Data provinsi toko berhasil disimpan.');
        $this->closeModal();
        $this->dispatch('master.prov-toko.saved');
    }

    public function closeModal(): void
    {
        $this->resetForm();
        $this->dispatch('close-modal', name: 'master-prov-toko-actions');
        $this->resetVersion();
    }

    private function resetForm(): void
    {
        $this->form = ['prov_id' => '', 'prov_name' => ''];
        $this->resetValidation();
    }
};
?>

<div>
    <x-modal name="master-prov-toko-actions" size="full" height="full" focusable>
        <x-dirty-modal-content
            name="master-prov-toko-actions"
            event="master.prov-toko.saved"
            label="Provinsi Toko"
            :wireKey="$this->renderKey('modal', [$formMode, $originalId])">

            <x-modul-dokumen.header :judul="$formMode === 'edit' ? 'Ubah Provinsi Toko' : 'Tambah Provinsi Toko'"
                ikon="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"
                tutupAlpine="tryClose()">
                Provinsi untuk alamat customer & supplier apotek.
                <x-slot:badge>
                    <x-badge :variant="$formMode === 'edit' ? 'warning' : 'success'">
                        {{ $formMode === 'edit' ? 'Mode: Edit' : 'Mode: Tambah' }}
                    </x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            <div class="flex-1 px-4 py-4 bg-gray-50/70 dark:bg-gray-950/20"
                 x-data
                 x-on:focus-prov-id.window="$nextTick(() => setTimeout(() => $refs.inputProvId?.focus(), 150))"
                 x-on:focus-prov-name.window="$nextTick(() => setTimeout(() => $refs.inputProvName?.focus(), 150))">

                <x-border-form title="Data Provinsi Toko">
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <x-input-label value="ID" />
                                <x-text-input wire:model.live="form.prov_id" x-ref="inputProvId"
                                    maxlength="15"
                                    :disabled="$formMode === 'edit'"
                                    :error="$errors->has('form.prov_id')"
                                    class="w-full mt-1 uppercase"
                                    x-on:keydown.enter.prevent="$refs.inputProvName?.focus()" />
                                <x-input-error :messages="$errors->get('form.prov_id')" class="mt-1" />
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label value="Deskripsi" />
                                <x-text-input wire:model.live="form.prov_name" x-ref="inputProvName"
                                    maxlength="100"
                                    :error="$errors->has('form.prov_name')"
                                    class="w-full mt-1 uppercase"
                                    x-on:keydown.enter.prevent="$wire.save()" />
                                <x-input-error :messages="$errors->get('form.prov_name')" class="mt-1" />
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
