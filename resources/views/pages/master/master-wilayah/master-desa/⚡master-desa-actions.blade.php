<?php

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Computed;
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
        'des_id'   => '',
        'des_name' => '',
        'kec_id'  => '',
    ];

    public function mount(): void
    {
        $this->registerAreas(['modal']);
    }

    /** List kecamatan untuk parent select */
    #[Computed]
    public function parents()
    {
        return DB::table('skmst_kecamatans')
            ->select('kec_id', 'kec_name')
            ->orderBy('kec_name')
            ->get();
    }

    #[On('master.desa.openCreate')]
    #[Authorize('master.desa.tambah')]
    public function openCreate(): void
    {
        $this->resetForm();
        $this->formMode   = 'create';
        $this->originalId = 0;
        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-desa-actions');
        $this->dispatch('focus-des-id');
    }

    #[On('master.desa.openEdit')]
    #[Authorize('master.desa.ubah')]
    public function openEdit(int $desId): void
    {
        $row = DB::table('skmst_desas')->where('des_id', $desId)->first();
        if (!$row) return;

        $this->resetForm();
        $this->formMode   = 'edit';
        $this->originalId = $desId;
        $this->form = [
            'des_id'   => (string) $row->des_id,
            'des_name' => (string) ($row->des_name ?? ''),
            'kec_id'  => (string) $row->kec_id,
        ];

        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-desa-actions');
        $this->dispatch('focus-des-name');
    }

    #[On('master.desa.requestDelete')]
    #[Authorize('master.desa.hapus')]
    public function deleteDesa(int $desId): void
    {
        try {
            // Desa dipakai oleh data pasien (skmst_pasiens.des_id) — dulu salah mengecek skmst_kecamatans (ORA-00904).
            $isUsed = DB::table('skmst_pasiens')->where('des_id', $desId)->exists();
            if ($isUsed) {
                $this->dispatch('toast', type: 'error', message: 'Desa tidak bisa dihapus karena masih punya kecamatan turunannya.');
                return;
            }

            $deleted = DB::table('skmst_desas')->where('des_id', $desId)->delete();
            if ($deleted === 0) {
                $this->dispatch('toast', type: 'error', message: 'Data desa tidak ditemukan.');
                return;
            }

            $this->dispatch('toast', type: 'success', message: 'Desa berhasil dihapus.');
            $this->dispatch('master.desa.saved');
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'ORA-02292')) {
                $this->dispatch('toast', type: 'error', message: 'Desa tidak bisa dihapus karena masih dipakai di data lain.');
                return;
            }
            throw $e;
        }
    }

    public function save(): void
    {
        Gate::authorize($this->formMode === 'create' ? 'master.desa.tambah' : 'master.desa.ubah');
        $rules = [
            'form.des_id'   => $this->formMode === 'create'
                ? 'required|integer|min:1|max:9999999999|unique:skmst_desas,des_id'
                : 'required|integer',
            'form.des_name' => 'required|string|max:50',
            'form.kec_id'  => 'required|integer|exists:skmst_kecamatans,kec_id',
        ];

        $messages = [
            'form.des_id.required'  => 'ID Desa wajib diisi.',
            'form.des_id.unique'    => 'ID Desa sudah digunakan.',
            'form.des_name.required'=> 'Nama Desa wajib diisi.',
            'form.kec_id.required' => 'Kecamatan wajib dipilih.',
            'form.kec_id.exists'   => 'Kecamatan tidak valid.',
        ];

        $attributes = [
            'form.des_id'   => 'ID Desa',
            'form.des_name' => 'Nama Desa',
            'form.kec_id'  => 'Kecamatan',
        ];

        $this->validate($rules, $messages, $attributes);

        $payload = [
            'des_name' => mb_strtoupper($this->form['des_name']),
            'kec_id'  => (int) $this->form['kec_id'],
        ];

        if ($this->formMode === 'create') {
            DB::table('skmst_desas')->insert(['des_id' => (int) $this->form['des_id'], ...$payload]);
        } else {
            DB::table('skmst_desas')->where('des_id', $this->originalId)->update($payload);
        }

        $this->dispatch('toast', type: 'success', message: 'Data desa berhasil disimpan.');
        $this->closeModal();
        $this->dispatch('master.desa.saved');
    }

    public function closeModal(): void
    {
        $this->resetForm();
        $this->dispatch('close-modal', name: 'master-desa-actions');
        $this->resetVersion();
    }

    private function resetForm(): void
    {
        $this->form = ['des_id' => '', 'des_name' => '', 'kec_id' => ''];
        $this->resetValidation();
    }
};
?>

<div>
    <x-modal name="master-desa-actions" size="full" height="full" focusable>
        <x-dirty-modal-content
            name="master-desa-actions"
            event="master.desa.saved"
            label="Desa"
            :wireKey="$this->renderKey('modal', [$formMode, $originalId])">

            <x-modul-dokumen.header :judul="$formMode === 'edit' ? 'Ubah Desa' : 'Tambah Desa'"
                ikon="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0zM15 11a3 3 0 11-6 0 3 3 0 016 0z"
                tutupAlpine="tryClose()">
                Desa/Kota — anak dari Kecamatan.
                <x-slot:badge>
                    <x-badge :variant="$formMode === 'edit' ? 'warning' : 'success'">
                        {{ $formMode === 'edit' ? 'Mode: Edit' : 'Mode: Tambah' }}
                    </x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            <div class="flex-1 px-4 py-4 bg-gray-50/70 dark:bg-gray-950/20"
                 x-data
                 x-on:focus-des-id.window="$nextTick(() => setTimeout(() => $refs.inputDesId?.focus(), 150))"
                 x-on:focus-des-name.window="$nextTick(() => setTimeout(() => $refs.inputDesName?.focus(), 150))">

                <x-border-form title="Data Desa">
                    <div class="space-y-4">
                        <div>
                            <x-input-label value="Kecamatan (Parent)" />
                            <x-select-input wire:model.live="form.kec_id"
                                :error="$errors->has('form.kec_id')"
                                class="w-full mt-1">
                                <option value="">— Pilih Kecamatan —</option>
                                @foreach ($this->parents as $p)
                                    <option value="{{ $p->kec_id }}">{{ $p->kec_name }}</option>
                                @endforeach
                            </x-select-input>
                            <x-input-error :messages="$errors->get('form.kec_id')" class="mt-1" />
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <x-input-label value="ID Desa" />
                                <x-text-input wire:model.live="form.des_id" x-ref="inputDesId"
                                    type="number" min="1" max="9999"
                                    :disabled="$formMode === 'edit'"
                                    :error="$errors->has('form.des_id')"
                                    class="w-full mt-1"
                                    x-on:keydown.enter.prevent="$refs.inputDesName?.focus()" />
                                <p class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">
                                    Kode BPS 10 digit (e.g., 3471050001=Klitren)
                                </p>
                                <x-input-error :messages="$errors->get('form.des_id')" class="mt-1" />
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label value="Nama Desa/Kota" />
                                <x-text-input wire:model.live="form.des_name" x-ref="inputDesName"
                                    maxlength="50"
                                    :error="$errors->has('form.des_name')"
                                    class="w-full mt-1 uppercase"
                                    x-on:keydown.enter.prevent="$wire.save()" />
                                <x-input-error :messages="$errors->get('form.des_name')" class="mt-1" />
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
