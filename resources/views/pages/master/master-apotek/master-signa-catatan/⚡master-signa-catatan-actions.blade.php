<?php

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use Illuminate\Validation\Rule;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;

new class extends Component {
    use WithRenderVersioningTrait;

    #[Locked]
    public string $formMode      = 'create';
    #[Locked]
    public string $originalCatatan = '';
    public array  $renderVersions = [];
    protected array $renderAreas  = ['modal'];

    public array $form = [
        'catatan'       => '',
        'active_status' => '1',
    ];

    public function mount(): void
    {
        $this->registerAreas(['modal']);
    }

    #[On('master.signa-catatan.openCreate')]
    #[Authorize('master.signa-catatan.tambah')]
    public function openCreate(): void
    {
        $this->resetForm();
        $this->formMode        = 'create';
        $this->originalCatatan = '';
        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-signa-catatan-actions');
    }

    #[On('master.signa-catatan.openEdit')]
    #[Authorize('master.signa-catatan.ubah')]
    public function openEdit(string $catatan): void
    {
        $row = DB::table('skmst_signa_catatans')
            ->where('catatan', $catatan)
            ->first();
        if (!$row) {
            $this->dispatch('toast', type: 'error', message: 'Data catatan tidak ditemukan.');
            return;
        }

        $this->resetForm();
        $this->formMode        = 'edit';
        $this->originalCatatan = (string) $row->catatan;
        $this->form = [
            'catatan'       => (string) $row->catatan,
            'active_status' => (string) ($row->active_status ?? '1'),
        ];

        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-signa-catatan-actions');
    }

    #[On('master.signa-catatan.requestDelete')]
    #[Authorize('master.signa-catatan.hapus')]
    public function deleteCatatan(string $catatan): void
    {
        try {
            $deleted = DB::table('skmst_signa_catatans')->where('catatan', $catatan)->delete();
        } catch (QueryException $e) {
            // Lapis kedua standar master: FK Oracle menolak hapus master yang masih dirujuk.
            if (str_contains($e->getMessage(), 'ORA-02292')) {
                $this->dispatch('toast', type: 'error', message: 'Catatan tidak bisa dihapus karena masih dipakai di resep.');
                return;
            }
            throw $e;
        }
        if ($deleted === 0) {
            $this->dispatch('toast', type: 'error', message: 'Data catatan tidak ditemukan.');
            return;
        }
        $this->dispatch('toast', type: 'success', message: 'Catatan berhasil dihapus.');
        $this->dispatch('master.signa-catatan.saved');
    }

    public function save(): void
    {
        Gate::authorize($this->formMode === 'create' ? 'master.signa-catatan.tambah' : 'master.signa-catatan.ubah');
        $rules = [
            'form.catatan' => [
                'required', 'string', 'max:255',
                $this->formMode === 'create'
                    ? Rule::unique('skmst_signa_catatans', 'catatan')
                    : Rule::unique('skmst_signa_catatans', 'catatan')->ignore($this->originalCatatan, 'catatan'),
            ],
            'form.active_status' => 'required|in:0,1',
        ];

        $messages = [
            'form.catatan.required' => 'Teks catatan wajib diisi.',
            'form.catatan.max'      => 'Teks catatan maksimal 255 karakter.',
            'form.catatan.unique'   => 'Catatan ini sudah terdaftar.',
            'form.active_status.in' => 'Status tidak valid.',
        ];

        $attributes = [
            'form.catatan'       => 'Catatan',
            'form.active_status' => 'Status',
        ];

        $this->validate($rules, $messages, $attributes);

        $catatan       = trim($this->form['catatan']);
        $activeStatus  = $this->form['active_status'] === '0' ? '0' : '1';

        if ($this->formMode === 'create') {
            DB::table('skmst_signa_catatans')->insert([
                'catatan'       => $catatan,
                'active_status' => $activeStatus,
            ]);
        } else {
            DB::table('skmst_signa_catatans')
                ->where('catatan', $this->originalCatatan)
                ->update([
                    'catatan'       => $catatan,
                    'active_status' => $activeStatus,
                ]);
        }

        $this->dispatch('toast', type: 'success', message: 'Catatan berhasil disimpan.');
        $this->closeModal();
        $this->dispatch('master.signa-catatan.saved');
    }

    public function closeModal(): void
    {
        $this->resetForm();
        $this->dispatch('close-modal', name: 'master-signa-catatan-actions');
        $this->resetVersion();
    }

    private function resetForm(): void
    {
        $this->form = [
            'catatan'       => '',
            'active_status' => '1',
        ];
        $this->resetValidation();
    }
};
?>

<div>
    <x-modal name="master-signa-catatan-actions" size="md" focusable>
        <x-dirty-modal-content
            name="master-signa-catatan-actions"
            event="master.signa-catatan.saved"
            label="Catatan Khusus Signa"
            :wireKey="$this->renderKey('modal', [$formMode, $originalCatatan])">

            <x-modul-dokumen.header :judul="$formMode === 'edit' ? 'Ubah Catatan Khusus Signa' : 'Tambah Catatan Khusus Signa'"
                ikon="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"
                tutupAlpine="tryClose()">
                LOV catatan khusus signa untuk e-resep.
                <x-slot:badge>
                    <x-badge :variant="$formMode === 'edit' ? 'warning' : 'success'">
                        {{ $formMode === 'edit' ? 'Mode: Edit' : 'Mode: Tambah' }}
                    </x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            <div class="flex-1 px-4 py-4 bg-gray-50/70 dark:bg-gray-950/20">
                <x-border-form title="Data Catatan">
                    <div class="space-y-4">
                        <div>
                            <x-input-label for="form.catatan" value="Catatan" />
                            <x-text-input id="form.catatan" type="text"
                                wire:model.live="form.catatan"
                                maxlength="255"
                                placeholder="cth: Habiskan, Untuk obat luar, Sesudah makan..."
                                class="w-full mt-1" />
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                Maks 255 karakter. Teks ini yang akan muncul di dropdown e-resep.
                            </p>
                            <x-input-error :messages="$errors->get('form.catatan')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label value="Status" />
                            <div class="mt-2">
                                <x-toggle wire:model.live="form.active_status" trueValue="1" falseValue="0">
                                    {{ $form['active_status'] === '1' ? 'Aktif' : 'Nonaktif' }}
                                </x-toggle>
                            </div>
                            <x-input-error :messages="$errors->get('form.active_status')" class="mt-1" />
                        </div>
                    </div>
                </x-border-form>
            </div>

            <div class="sticky bottom-0 z-10 px-6 py-4 mt-auto bg-white border-t border-gray-200 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex justify-end gap-2">
                    <x-secondary-button type="button" x-on:click="tryClose()"><x-ikon nama="batal" /> Batal</x-secondary-button>
                    <x-primary-button type="button" wire:click="save" wire:loading.attr="disabled">
                        <span wire:loading.remove class="inline-flex items-center gap-1.5"><x-ikon nama="simpan" /> Simpan</span>
                        <span wire:loading>Saving...</span>
                    </x-primary-button>
                </div>
            </div>

        </x-dirty-modal-content>
    </x-modal>
</div>
