<?php

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Database\QueryException;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;

new class extends Component {
    use WithRenderVersioningTrait;
    #[Locked]
    public string $formMode = 'create'; // create|edit
    public array $renderVersions = [];
protected array $renderAreas = ['modal'];

    public ?string $diagId = null;
    public string $diagDesc = '';
    public ?string $icdx = null;

    public function mount(): void
{
    $this->registerAreas(['modal']);
}

    #[On('master.diagnosa.openCreate')]
    #[Authorize('master.diagnosa.tambah')]
    public function openCreate(): void
    {
        $this->resetFormFields();
        $this->formMode = 'create';
        $this->resetValidation();

$this->incrementVersion('modal');

        $this->dispatch('open-modal', name: 'master-diagnosa-actions');
    }

    #[On('master.diagnosa.openEdit')]
    #[Authorize('master.diagnosa.ubah')]
    public function openEdit(string $diagId): void
    {
        $row = DB::table('skmst_mstdiags')->where('diag_id', $diagId)->first();
        if (!$row) {
            return;
        }

        $this->resetFormFields();
        $this->formMode = 'edit';
        $this->fillFormFromRow($row);
    
$this->incrementVersion('modal');

        $this->dispatch('open-modal', name: 'master-diagnosa-actions');
    }

    public function closeModal(): void
    {
        $this->resetFormFields();
        $this->dispatch('close-modal', name: 'master-diagnosa-actions');
    }

    protected function resetFormFields(): void
    {
        $this->reset(['diagId', 'diagDesc', 'icdx']);

        $this->resetVersion();

        $this->resetValidation();
    }

    protected function fillFormFromRow(object $row): void
    {
        $this->diagId = (string) $row->diag_id;
        $this->diagDesc = (string) ($row->diag_desc ?? '');
        $this->icdx = $row->icdx;
    }

    protected function rules(): array
    {
        return [
            'diagId' => ['required', 'numeric', $this->formMode === 'create' ? Rule::unique('skmst_mstdiags', 'diag_id') : Rule::unique('skmst_mstdiags', 'diag_id')->ignore($this->diagId, 'diag_id')],
            'diagDesc' => ['required', 'string', 'max:255'],
            'icdx' => ['required', 'string', 'max:20'],
        ];
    }

    protected function messages(): array
    {
        return [
            'diagId.required' => ':attribute wajib diisi.',
            'diagId.numeric' => ':attribute harus berupa angka.',
            'diagId.unique' => ':attribute sudah digunakan, silakan pilih ID lain.',

            'diagDesc.required' => ':attribute wajib diisi.',
            'diagDesc.max' => ':attribute maksimal :max karakter.',

            'icdx.required' => ':attribute wajib diisi.',
            'icdx.max' => ':attribute maksimal :max karakter.',
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'diagId' => 'ID Diagnosa',
            'diagDesc' => 'Nama Diagnosa',
            'icdx' => 'Kode ICD X',
        ];
    }

    /**
     * Celah ID record: `diagId` dipakai sebagai WHERE update di save(), jadi saat edit tak boleh
     * diubah dari klien (inputnya disabled). Saat Tambah tetap bisa diketik.
     */
    public function updatingDiagId($value): void
    {
        abort_if($this->formMode !== 'create', 403, 'Kunci record tidak boleh diubah.');
    }

    public function save(): void
    {
        Gate::authorize($this->formMode === 'create' ? 'master.diagnosa.tambah' : 'master.diagnosa.ubah');
        $data = $this->validate();

        $payload = [
            'diag_desc' => $data['diagDesc'],
            'icdx' => $data['icdx'],
        ];

        if ($this->formMode === 'create') {
            DB::table('skmst_mstdiags')->insert([
                'diag_id' => $data['diagId'],
                ...$payload,
            ]);
        } else {
            DB::table('skmst_mstdiags')->where('diag_id', $data['diagId'])->update($payload);
        }

        $this->dispatch('toast', type: 'success', message: 'Data diagnosa berhasil disimpan.');
        $this->closeModal();

        $this->dispatch('master.diagnosa.saved');
    }

    #[On('master.diagnosa.requestDelete')]
    #[Authorize('master.diagnosa.hapus')]
    public function deleteFromGrid(string $diagId): void
    {
        try {
            // Cek apakah diagnosa sudah dipakai di tabel transaksi (Rekam Medis)
            $isUsed = DB::table('sktxn_rjhdrs')->where('diag_id', $diagId)->exists();

            if ($isUsed) {
                $this->dispatch('toast', type: 'error', message: 'Data diagnosa sudah dipakai pada transaksi Rawat Jalan.');
                return;
            }

            $deleted = DB::table('skmst_mstdiags')->where('diag_id', $diagId)->delete();

            if ($deleted === 0) {
                $this->dispatch('toast', type: 'error', message: 'Data diagnosa tidak ditemukan.');
                return;
            }

            $this->dispatch('toast', type: 'success', message: 'Data diagnosa berhasil dihapus.');
            $this->dispatch('master.diagnosa.saved');
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'ORA-02292')) {
                $this->dispatch('toast', type: 'error', message: 'Diagnosa tidak bisa dihapus karena masih dipakai di data lain.');
                return;
            }

            throw $e;
        }
    }
};
?>

<div>
    <x-modal name="master-diagnosa-actions" size="full" height="full" focusable>
        <x-dirty-modal-content
            name="master-diagnosa-actions"
            event="master.diagnosa.saved"
            label="Diagnosa"
            :wireKey="$this->renderKey('modal', [$formMode, $diagId ?? 'new'])">

            {{-- HEADER --}}
            <x-modul-dokumen.header :judul="$formMode === 'edit' ? 'Ubah Data Diagnosa' : 'Tambah Data Diagnosa'"
                ikon="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                tutupAlpine="tryClose()">
                Lengkapi informasi diagnosa sesuai standar ICD-10.
                <x-slot:badge>
                    <x-badge :variant="$formMode === 'edit' ? 'warning' : 'success'">
                        {{ $formMode === 'edit' ? 'Mode: Edit' : 'Mode: Tambah' }}
                    </x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            {{-- BODY --}}
            <div class="flex-1 px-4 py-4 bg-gray-50/70 dark:bg-gray-950/20">
                <div class="max-w-4xl">
                    <x-border-form title="Informasi Dasar">
                        <div class="space-y-5">
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                {{-- Diagnosa ID --}}
                                <div>
                                    <x-input-label value="ID Diagnosa" />
                                    <x-text-input wire:model.live="diagId" :disabled="$formMode === 'edit'"
                                        :error="$errors->has('diagId')" class="w-full mt-1" />
                                    <x-input-error :messages="$errors->get('diagId')" class="mt-1" />
                                </div>

                                {{-- Kode ICD X --}}
                                <div>
                                    <x-input-label value="Kode ICD X" />
                                    <x-text-input wire:model.live="icdx" :error="$errors->has('icdx')"
                                        class="w-full mt-1" placeholder="Contoh: E11, I10, A09" />
                                    <p class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">
                                        Kode diagnosa sesuai standar ICD-10.
                                    </p>
                                    <x-input-error :messages="$errors->get('icdx')" class="mt-1" />
                                </div>
                            </div>

                            {{-- Nama Diagnosa --}}
                            <div>
                                <x-input-label value="Nama Diagnosa" />
                                <x-text-input wire:model.live="diagDesc" :error="$errors->has('diagDesc')"
                                    class="w-full mt-1" placeholder="Contoh: Diabetes Mellitus Tipe 2" />
                                <x-input-error :messages="$errors->get('diagDesc')" class="mt-1" />
                            </div>
                        </div>
                    </x-border-form>
                </div>
            </div>

            {{-- FOOTER --}}
            <div
                class="sticky bottom-0 z-10 px-6 py-4 mt-auto bg-white border-t border-gray-200 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex items-center justify-between gap-3">
                    <div class="text-xs text-gray-500 dark:text-gray-400">
                        Pastikan data sudah benar sebelum menyimpan.
                    </div>

                    <div class="flex justify-end gap-2">
                        <x-secondary-button type="button" x-on:click="tryClose()">
                            <x-ikon nama="batal" /> Batal
                        </x-secondary-button>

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