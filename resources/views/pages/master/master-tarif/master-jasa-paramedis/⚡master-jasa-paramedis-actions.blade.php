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
        'pact_id'     => '',
        'pact_desc'   => '',
        'pact_price'  => '0',
        'active_status' => '1',
    ];

    public function mount(): void
    {
        $this->registerAreas(['modal']);
    }

    #[On('master.jasa-paramedis.openCreate')]
    #[Authorize('master.jasa-paramedis.tambah')]
    public function openCreate(): void
    {
        $this->resetForm();
        $this->formMode   = 'create';
        $this->originalId = '';
        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-jasa-paramedis-actions');
        $this->dispatch('focus-pact-id');
    }

    #[On('master.jasa-paramedis.openEdit')]
    #[Authorize('master.jasa-paramedis.ubah')]
    public function openEdit(string $pactId): void
    {
        $row = DB::table('skmst_actparamedics')->where('pact_id', $pactId)->first();
        if (!$row) return;

        $this->resetForm();
        $this->formMode   = 'edit';
        $this->originalId = $pactId;
        $this->form = [
            'pact_id'     => (string) $row->pact_id,
            'pact_desc'   => (string) ($row->pact_desc ?? ''),
            'pact_price'  => (string) ($row->pact_price ?? '0'),
            'active_status' => (string) ($row->active_status ?? '1'),
        ];

        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-jasa-paramedis-actions');
        $this->dispatch('focus-pact-desc');
    }

    #[On('master.jasa-paramedis.toggleActive')]
    #[Authorize('master.jasa-paramedis.ubah')]
    public function toggleActive(string $pactId): void
    {
        $cur = (string) DB::table('skmst_actparamedics')->where('pact_id', $pactId)->value('active_status');
        $next = $cur === '1' ? '0' : '1';
        DB::table('skmst_actparamedics')->where('pact_id', $pactId)->update(['active_status' => $next]);
        $this->dispatch('toast', type: 'success',
            message: 'Status jasa paramedis → ' . ($next === '1' ? 'AKTIF' : 'NONAKTIF'));
        $this->dispatch('master.jasa-paramedis.saved');
    }

    #[On('master.jasa-paramedis.requestDelete')]
    #[Authorize('master.jasa-paramedis.hapus')]
    public function deleteJasaDokter(string $pactId): void
    {
        try {
            $isUsed = DB::table('sktxn_rjactparams')->where('pact_id', $pactId)->exists();
            if ($isUsed) {
                $this->dispatch('toast', type: 'error', message: 'Jasa dokter tidak bisa dihapus karena masih dipakai pada transaksi rawat jalan.');
                return;
            }

            $deleted = DB::table('skmst_actparamedics')->where('pact_id', $pactId)->delete();
            if ($deleted === 0) {
                $this->dispatch('toast', type: 'error', message: 'Data jasa paramedis tidak ditemukan.');
                return;
            }

            $this->dispatch('toast', type: 'success', message: 'Jasa dokter berhasil dihapus.');
            $this->dispatch('master.jasa-paramedis.saved');
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'ORA-02292')) {
                $this->dispatch('toast', type: 'error', message: 'Jasa dokter tidak bisa dihapus karena masih dipakai di data lain.');
                return;
            }
            throw $e;
        }
    }

    public function save(): void
    {
        Gate::authorize($this->formMode === 'create' ? 'master.jasa-paramedis.tambah' : 'master.jasa-paramedis.ubah');

        // ID tampil huruf besar (CSS) — samakan nilainya SEBELUM validasi regex [A-Z0-9_-] & unique.
        if ($this->formMode === 'create') {
            $this->form['pact_id'] = mb_strtoupper(trim((string) $this->form['pact_id']));
        }
        $rules = [
            'form.pact_id'     => $this->formMode === 'create'
                ? 'required|string|max:10|regex:/^[A-Z0-9_-]+$/|unique:skmst_actparamedics,pact_id'
                : 'required|string',
            'form.pact_desc'   => 'required|string|max:100',
            'form.pact_price'  => 'required|numeric|min:0|max:999999999',
            'form.active_status' => 'required|in:0,1',
        ];

        $messages = [
            'form.pact_id.required' => 'ID Jasa wajib diisi.',
            'form.pact_id.max'      => 'ID Jasa maksimal 10 karakter.',
            'form.pact_id.regex'    => 'ID Jasa hanya huruf besar / angka / "_" / "-".',
            'form.pact_id.unique'   => 'ID Jasa sudah digunakan.',
            'form.pact_desc.required' => 'Deskripsi wajib diisi.',
            'form.pact_desc.max'      => 'Deskripsi maksimal 100 karakter.',
            'form.pact_price.required' => 'Tarif wajib diisi.',
            'form.pact_price.numeric'  => 'Tarif harus berupa angka.',
            'form.pact_price.min'      => 'Tarif minimal 0.',
            'form.active_status.required' => 'Status wajib dipilih.',
            'form.active_status.in'       => 'Status tidak valid.',
        ];

        $attributes = [
            'form.pact_id'     => 'ID Jasa',
            'form.pact_desc'   => 'Deskripsi',
            'form.pact_price'  => 'Tarif',
            'form.active_status' => 'Status',
        ];

        $this->validate($rules, $messages, $attributes);

        $payload = [
            'pact_desc'   => mb_strtoupper($this->form['pact_desc']),
            'pact_price'  => (float) $this->form['pact_price'],
            'active_status' => $this->form['active_status'],
        ];

        if ($this->formMode === 'create') {
            DB::table('skmst_actparamedics')->insert([
                'pact_id' => mb_strtoupper($this->form['pact_id']),
                ...$payload,
            ]);
        } else {
            DB::table('skmst_actparamedics')->where('pact_id', $this->originalId)->update($payload);
        }

        $this->dispatch('toast', type: 'success', message: 'Data jasa paramedis berhasil disimpan.');
        $this->closeModal();
        $this->dispatch('master.jasa-paramedis.saved');
    }

    public function closeModal(): void
    {
        $this->resetForm();
        $this->dispatch('close-modal', name: 'master-jasa-paramedis-actions');
        $this->resetVersion();
    }

    private function resetForm(): void
    {
        $this->form = ['pact_id' => '', 'pact_desc' => '', 'pact_price' => '0', 'active_status' => '1'];
        $this->resetValidation();
    }
};
?>

<div>
    <x-modal name="master-jasa-paramedis-actions" size="full" height="full" focusable>
        <x-dirty-modal-content
            name="master-jasa-paramedis-actions"
            event="master.jasa-paramedis.saved"
            label="Jasa Paramedis"
            :wireKey="$this->renderKey('modal', [$formMode, $originalId])">

            <x-modul-dokumen.header :judul="$formMode === 'edit' ? 'Ubah Jasa Paramedis' : 'Tambah Jasa Paramedis'"
                ikon="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                tutupAlpine="tryClose()">
                Item jasa paramedis (PACT) untuk billing rawat jalan.
                <x-slot:badge>
                    <x-badge :variant="$formMode === 'edit' ? 'warning' : 'success'">
                        {{ $formMode === 'edit' ? 'Mode: Edit' : 'Mode: Tambah' }}
                    </x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            <div class="flex-1 px-4 py-4 bg-gray-50/70 dark:bg-gray-950/20"
                 x-data
                 x-on:focus-pact-id.window="$nextTick(() => setTimeout(() => $refs.inputPactId?.focus(), 150))"
                 x-on:focus-pact-desc.window="$nextTick(() => setTimeout(() => $refs.inputPactDesc?.focus(), 150))">

                <x-border-form title="Data Jasa Paramedis">
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <x-input-label value="ID Jasa" />
                                <x-text-input wire:model.live="form.pact_id" x-ref="inputPactId"
                                    maxlength="10"
                                    :disabled="$formMode === 'edit'"
                                    :error="$errors->has('form.pact_id')"
                                    class="w-full mt-1 uppercase"
                                    x-on:keydown.enter.prevent="$refs.inputPactDesc?.focus()" />
                                <x-input-error :messages="$errors->get('form.pact_id')" class="mt-1" />
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label value="Deskripsi" />
                                <x-text-input wire:model.live="form.pact_desc" x-ref="inputPactDesc"
                                    maxlength="50"
                                    :error="$errors->has('form.pact_desc')"
                                    class="w-full mt-1 uppercase"
                                    x-on:keydown.enter.prevent="$refs.inputPactPrice?.focus()" />
                                <x-input-error :messages="$errors->get('form.pact_desc')" class="mt-1" />
                            </div>
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <x-input-label value="Tarif (Rp)" />
                                <x-text-input wire:model.live="form.pact_price" x-ref="inputPactPrice"
                                    type="number" min="0" step="100"
                                    :error="$errors->has('form.pact_price')"
                                    class="w-full mt-1"
                                    x-on:keydown.enter.prevent="$wire.save()" />
                                <p class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">
                                    Format: angka tanpa titik/koma. Contoh: 50000
                                </p>
                                <x-input-error :messages="$errors->get('form.pact_price')" class="mt-1" />
                            </div>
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
