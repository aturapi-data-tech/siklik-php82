<?php

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\DB;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;

new class extends Component {
    use EmrRJTrait, WithRenderVersioningTrait;

    public array $renderVersions = [];
    protected array $renderAreas = ['modal-lainlain-rj'];

    #[Locked]
    public bool $isFormLocked = false;
    #[Locked] // prop dari modal Administrasi; dipakai WHERE simpan
    public ?int $rjNo = null;
    public array $rjLainLain = [];

    // Inline editing (tarif saja yang bisa diedit)
    #[Locked] // diisi server saat mulai edit baris
    public ?int $editingDtl = null;
    public array $editRow = [];

    public array $formEntryLainLain = [
        'lainLainId' => '',
        'lainLainDesc' => '',
        'lainLainPrice' => '',
    ];

    /* ===============================
     | LISTENER — sync lock saat parent broadcast (post/batal transaksi)
     =============================== */
    #[On('rj.administrasi-selesai')]
    public function onAdministrasiSelesai(int $rjNo): void
    {
        // Re-check status DB — lock kalau completed, unlock kalau di-batal-kan.
        if ((int) ($this->rjNo ?? 0) === $rjNo) {
            $this->isFormLocked = $this->checkRJStatus($this->rjNo);
        }
    }

    /* ===============================
     | MOUNT
     =============================== */
    public function mount(): void
    {
        $this->registerAreas($this->renderAreas);

        if ($this->rjNo) {
            $this->findData($this->rjNo);
            $this->isFormLocked = $this->checkRJStatus($this->rjNo);
        }
    }

    /* ===============================
     | FIND DATA
     =============================== */
    private function findData(int $rjNo): void
    {
        $this->rjLainLain = DB::table('sktxn_rjothers')
            ->join('skmst_others', 'skmst_others.other_id', 'sktxn_rjothers.other_id')
            ->select('sktxn_rjothers.rjo_dtl', 'sktxn_rjothers.other_id', 'skmst_others.other_desc', 'sktxn_rjothers.other_price')
            ->where('sktxn_rjothers.rj_no', $rjNo)
            ->orderBy('sktxn_rjothers.rjo_dtl')
            ->get()
            ->map(
                fn($r) => [
                    'rjotherDtl' => (int) $r->rjo_dtl,
                    'lainLainId' => $r->other_id,
                    'lainLainDesc' => $r->other_desc,
                    'lainLainPrice' => $r->other_price,
                ],
            )
            ->toArray();
    }

    /* ===============================
     | REFRESH — event dari parent
     =============================== */
    #[On('administrasi-lain-lain-rj.updated')]
    public function onAdministrasiUpdated(): void
    {
        if ($this->rjNo) {
            $this->findData($this->rjNo);
        }
    }

    /* ===============================
     | LOV SELECTED — LAIN LAIN
     =============================== */
    #[On('lov.selected.lain-lain-rj')]
    public function onLainLainSelected(?array $payload): void
    {
        if ($this->isFormLocked) {
            $this->dispatch('toast', type: 'error', message: 'Form dalam mode read-only.');
            return;
        }

        if (!$payload) {
            $this->formEntryLainLain['lainLainId'] = '';
            $this->formEntryLainLain['lainLainDesc'] = '';
            $this->formEntryLainLain['lainLainPrice'] = '';
            return;
        }

        $this->formEntryLainLain['lainLainId'] = $payload['other_id'];
        $this->formEntryLainLain['lainLainDesc'] = $payload['other_desc'];
        $this->formEntryLainLain['lainLainPrice'] = $payload['other_price'];

        $this->dispatch('focus-input-tarif-lainlain');
    }

    /* ===============================
     | INSERT LAIN-LAIN
     =============================== */
    #[Authorize('pintu.emr-rj.administrasi.open')]
    public function insertLainLain(): void
    {
        if ($this->isFormLocked) {
            $this->dispatch('toast', type: 'error', message: 'Pasien sudah pulang, transaksi terkunci.');
            return;
        }

        $this->validate(
            [
                'formEntryLainLain.lainLainId' => 'bail|required|exists:skmst_others,other_id',
                'formEntryLainLain.lainLainDesc' => 'bail|required',
                'formEntryLainLain.lainLainPrice' => 'bail|required|numeric|min:0',
            ],
            [
                'formEntryLainLain.lainLainId.required' => 'Lain-lain harus dipilih.',
                'formEntryLainLain.lainLainId.exists' => 'Lain-lain tidak valid.',
                'formEntryLainLain.lainLainDesc.required' => 'Deskripsi harus diisi.',
                'formEntryLainLain.lainLainPrice.required' => 'Tarif harus diisi.',
                'formEntryLainLain.lainLainPrice.numeric' => 'Tarif harus berupa angka.',
            ],
        );

        try {
            DB::transaction(function () {
                // Lock row RJ — cegah race condition sequence rjo_dtl
                $this->lockRJRow($this->rjNo);

                $last = DB::table('sktxn_rjothers')->select(DB::raw('nvl(max(rjo_dtl)+1,1) as rjo_dtl_max'))->first();

                DB::table('sktxn_rjothers')->insert([
                    'rjo_dtl' => $last->rjo_dtl_max,
                    'rj_no' => $this->rjNo,
                    'other_id' => $this->formEntryLainLain['lainLainId'],
                    'other_price' => $this->formEntryLainLain['lainLainPrice'],
                ]);

                $this->rjLainLain[] = [
                    'rjotherDtl' => (int) $last->rjo_dtl_max,
                    'lainLainId' => $this->formEntryLainLain['lainLainId'],
                    'lainLainDesc' => $this->formEntryLainLain['lainLainDesc'],
                    'lainLainPrice' => $this->formEntryLainLain['lainLainPrice'],
                ];

                $this->appendAdminLogRJ($this->rjNo, 'Tambah Lain-Lain: ' . $this->formEntryLainLain['lainLainDesc']);
            });

            $this->resetFormEntry();
            $this->dispatch('focus-lov-lainlain-rj');
            $this->dispatch('administrasi-rj.updated');
            $this->dispatch('toast', type: 'success', message: 'Lain-lain berhasil ditambahkan.');
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal: ' . $e->getMessage());
        }
    }

    /* ===============================
     | INLINE EDIT — START / CANCEL
     =============================== */
    public function startEdit(int $rjotherDtl): void
    {
        if ($this->isFormLocked) {
            return;
        }

        $row = collect($this->rjLainLain)->firstWhere('rjotherDtl', $rjotherDtl);
        if (!$row) {
            return;
        }

        $this->editingDtl = $rjotherDtl;
        $this->editRow = ['lainLainPrice' => $row['lainLainPrice']];
    }

    public function cancelEdit(): void
    {
        $this->editingDtl = null;
        $this->editRow = [];
        $this->resetValidation();
    }

    /* ===============================
     | INLINE EDIT — SAVE
     =============================== */
    #[Authorize('pintu.emr-rj.administrasi.open')]
    public function saveEdit(): void
    {
        if ($this->isFormLocked || !$this->editingDtl) {
            return;
        }

        $this->validate(
            ['editRow.lainLainPrice' => 'bail|required|numeric|min:0'],
            [
                'editRow.lainLainPrice.required' => 'Tarif harus diisi.',
                'editRow.lainLainPrice.numeric' => 'Tarif harus berupa angka.',
            ],
        );

        try {
            DB::transaction(function () {
                // Lock row RJ — update + array lokal harus atomik
                $this->lockRJRow($this->rjNo);

                DB::table('sktxn_rjothers')
                    ->where('rjo_dtl', $this->editingDtl)->where('rj_no', $this->rjNo)
                    ->update(['other_price' => $this->editRow['lainLainPrice']]);

                $this->rjLainLain = collect($this->rjLainLain)
                    ->map(function ($item) {
                        if ($item['rjotherDtl'] !== $this->editingDtl) {
                            return $item;
                        }
                        return array_merge($item, ['lainLainPrice' => $this->editRow['lainLainPrice']]);
                    })
                    ->toArray();

                $this->appendAdminLogRJ($this->rjNo, 'Edit Lain-Lain #' . $this->editingDtl . ' tarif jadi ' . $this->editRow['lainLainPrice']);
            });

            $this->editingDtl = null;
            $this->editRow = [];
            $this->dispatch('administrasi-rj.updated');
            $this->dispatch('toast', type: 'success', message: 'Lain-lain berhasil diperbarui.');
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal: ' . $e->getMessage());
        }
    }

    /* ===============================
     | REMOVE LAIN-LAIN
     =============================== */
    #[Authorize('pintu.emr-rj.administrasi.open')]
    public function removeLainLain(int $rjotherDtl): void
    {
        // ID detail dikirim dari klien → wajib milik kunjungan yang sedang dibuka (sebelum hapus berantai).
        abort_unless(DB::table('sktxn_rjothers')->where('rjo_dtl', $rjotherDtl)->where('rj_no', $this->rjNo)->exists(), 403);
        if ($this->isFormLocked) {
            $this->dispatch('toast', type: 'error', message: 'Pasien sudah pulang, transaksi terkunci.');
            return;
        }

        try {
            DB::transaction(function () use ($rjotherDtl) {
                // Lock row RJ dulu
                $this->lockRJRow($this->rjNo);

                DB::table('sktxn_rjothers')->where('rjo_dtl', $rjotherDtl)->where('rj_no', $this->rjNo)->delete();

                $this->rjLainLain = collect($this->rjLainLain)->where('rjotherDtl', '!=', $rjotherDtl)->values()->toArray();

                $this->appendAdminLogRJ($this->rjNo, 'Hapus Lain-Lain #' . $rjotherDtl);
            });

            if ($this->editingDtl === $rjotherDtl) {
                $this->cancelEdit();
            }

            $this->dispatch('administrasi-rj.updated');
            $this->dispatch('toast', type: 'success', message: 'Lain-lain berhasil dihapus.');
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal: ' . $e->getMessage());
        }
    }

    /* ===============================
     | RESET FORM ENTRY
     =============================== */
    public function resetFormEntry(): void
    {
        $this->reset(['formEntryLainLain']);
        $this->resetValidation();
        $this->incrementVersion('modal-lainlain-rj');
    }
};
?>

<div class="space-y-4" wire:key="{{ $this->renderKey('modal-lainlain-rj', [$rjNo ?? 'new']) }}">

    {{-- LOCKED BANNER --}}
    @if ($isFormLocked)
        <div
            class="flex items-center gap-2 px-4 py-2.5 text-sm font-medium text-amber-700 bg-amber-50 border border-amber-200 rounded-xl dark:bg-amber-900/20 dark:border-amber-600 dark:text-amber-300">
            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
            </svg>
            Pasien sudah pulang — data lain-lain terkunci, tidak dapat diubah.
        </div>
    @endif

    {{-- Pola sirus (2 Des 2026): kiri form entri · kanan daftar --}}
    <div class="grid items-start grid-cols-1 gap-4 lg:grid-cols-2">
    {{-- FORM INPUT --}}
    <div class="p-4 border border-gray-200 rounded-2xl dark:border-gray-700 bg-gray-50 dark:bg-gray-800/40" x-data
        x-on:focus-lov-lainlain-rj.window="$nextTick(() => $refs.lovLainLainRj?.querySelector('input')?.focus())"
        x-on:focus-input-tarif-lainlain.window="$nextTick(() => $refs.inputTarifLainLain?.focus())">

        @if ($isFormLocked)
            <p class="text-sm italic text-gray-400 dark:text-gray-600">Form input dinonaktifkan.</p>
        @elseif (empty($formEntryLainLain['lainLainId']))
            {{-- Enter saat pencarian kosong = selesai di tab ini → lompat ke Kasir --}}
            <div x-ref="lovLainLainRj"
                x-on:keydown.enter="if (!$event.target.value?.trim()) $dispatch('administrasi-rj-goto-tab', { tab: 'Kasir' })">
                <livewire:lov.lain-lain.lov-lain-lain target="lain-lain-rj" label="Cari Lain-lain"
                    placeholder="Ketik kode/nama lain-lain..."
                    wire:key="lov-lainlain-rj-{{ $rjNo }}-{{ $renderVersions['modal-lainlain-rj'] ?? 0 }}" />
            </div>
        @else
            <div class="flex flex-wrap items-end gap-3">
                {{-- Kode --}}
                <div class="w-28">
                    <x-input-label value="Kode" class="mb-1" />
                    <x-text-input wire:model="formEntryLainLain.lainLainId" disabled class="w-full text-sm" />
                </div>

                {{-- Deskripsi --}}
                <div class="flex-1">
                    <x-input-label value="Lain-lain" class="mb-1" />
                    <x-text-input wire:model="formEntryLainLain.lainLainDesc" disabled class="w-full text-sm" />
                    @error('formEntryLainLain.lainLainId')
                        <x-input-error :messages="$message" class="mt-1" />
                    @enderror
                </div>

                {{-- Tarif --}}
                <div class="w-44">
                    <x-input-label value="Tarif" class="mb-1" />
                    <x-text-input wire:model="formEntryLainLain.lainLainPrice" placeholder="Tarif"
                        class="w-full text-sm" x-ref="inputTarifLainLain" x-init="$nextTick(() => $refs.inputTarifLainLain?.focus())"
                        x-on:keydown.enter.prevent="$el.blur(); $wire.insertLainLain()" />
                    @error('formEntryLainLain.lainLainPrice')
                        <x-input-error :messages="$message" class="mt-1" />
                    @enderror
                </div>

                {{-- Tombol --}}
                <div class="flex items-center gap-2 pb-0.5">
                    <x-icon-button color="gray" type="button" wire:click.prevent="resetFormEntry"
                        title="Batal — kosongkan form entri">
                        <x-ikon nama="batal" />
                    </x-icon-button>
                </div>
            </div>
            <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                Tekan <span class="px-1.5 py-0.5 font-semibold rounded border border-gray-200 bg-white text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">Enter</span>
                di Tarif untuk menyimpan.
                <span wire:loading wire:target="insertLainLain" class="ml-1"><x-loading class="inline w-3 h-3" /> menyimpan…</span>
            </p>
        @endif
    </div>

    {{-- TABEL DATA --}}
    <div class="overflow-hidden bg-white border border-gray-200 rounded-2xl dark:border-gray-700 dark:bg-gray-900">
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-200 dark:border-gray-700">
            <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300">Daftar Lain-lain</h3>
            <x-badge variant="gray">{{ count($rjLainLain) }} item</x-badge>
        </div>

        <div class="overflow-x-auto">
            <table class="ds-table">
                <thead
                    class="text-xs font-semibold text-gray-500 uppercase dark:text-gray-400 bg-gray-50 dark:bg-gray-800/50">
                    <tr>
                        <th>Kode</th>
                        <th>Keterangan</th>
                        <th class="text-right">Tarif</th>
                        @if (!$isFormLocked)
                            <th class="ds-c w-28">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rjLainLain as $item)
                        @php $isEditing = $editingDtl === $item['rjotherDtl']; @endphp
                        <tr wire:key="lainlain-row-{{ $item['rjotherDtl'] }}-{{ $isEditing ? 'edit' : 'view' }}" x-data
                            class="{{ $isEditing ? 'bg-blue-50 dark:bg-blue-900/20' : 'hover:bg-gray-50 dark:hover:bg-gray-800/40' }} transition">

                            {{-- Kode --}}
                            <td class="ds-td-meta whitespace-nowrap">
                                {{ $item['lainLainId'] }}
                            </td>

                            {{-- Deskripsi --}}
                            <td class="whitespace-nowrap">
                                {{ $item['lainLainDesc'] }}
                            </td>

                            {{-- Tarif --}}
                            <td class="whitespace-nowrap">
                                @if ($isEditing)
                                    <div class="flex justify-end">
                                        <x-text-input wire:model="editRow.lainLainPrice" placeholder="Tarif"
                                            class="text-sm text-right w-44" x-ref="editLainLainPrice"
                                            x-init="$el.focus();
                                            $el.select()" x-on:keydown.enter.prevent="$el.blur(); $wire.saveEdit()" />
                                    </div>
                                    @error('editRow.lainLainPrice')
                                        <x-input-error :messages="$message" class="mt-1 text-right" />
                                    @enderror
                                @else
                                    <span class="block font-semibold text-right text-gray-800 dark:text-gray-200">
                                        Rp {{ number_format($item['lainLainPrice']) }}
                                    </span>
                                @endif
                            </td>

                            {{-- Aksi --}}
                            @if (!$isFormLocked)
                                <td class="whitespace-nowrap">
                                    @if ($isEditing)
                                        <div class="flex items-center justify-center gap-1">
                                            <x-secondary-button type="button" wire:click="saveEdit"
                                                wire:loading.attr="disabled" wire:target="saveEdit"
                                                class="gap-1 px-3 py-1 text-xs text-green-700 border-green-300 hover:bg-green-50 dark:text-green-400 dark:border-green-600 dark:hover:bg-green-900/20">
                                                <x-ikon nama="simpan" ukuran="w-3.5 h-3.5" /> Simpan
                                            </x-secondary-button>
                                            <x-icon-button color="gray" type="button" wire:click="cancelEdit"
                                                title="Batal — tutup baris edit">
                                                <x-ikon nama="batal" />
                                            </x-icon-button>
                                        </div>
                                    @else
                                        <div class="flex items-center justify-center gap-1">
                                            <x-icon-button color="gray" type="button"
                                                wire:click="startEdit({{ $item['rjotherDtl'] }})" title="Edit baris ini">
                                                <x-ikon nama="ubah" />
                                            </x-icon-button>
                                            <x-hapus-button :action="'removeLainLain(' . $item['rjotherDtl'] . ')'"
                                                title="Hapus Lain-Lain" message="Hapus lain-lain ini?" />
                                        </div>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $isFormLocked ? 3 : 4 }}"
                                class="px-4 py-10 text-sm text-center text-gray-400 dark:text-gray-600">
                                <svg class="w-8 h-8 mx-auto mb-2 opacity-40" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                                </svg>
                                Belum ada data lain-lain
                            </td>
                        </tr>
                    @endforelse
                </tbody>

                @if (!empty($rjLainLain))
                    <tfoot class="border-t border-gray-200 bg-gray-50 dark:bg-gray-800/50 dark:border-gray-700">
                        <tr>
                            <td colspan="{{ $isFormLocked ? 2 : 3 }}"
                                class="px-4 py-3 text-sm font-semibold text-gray-600 dark:text-gray-400">Total</td>
                            <td class="ds-td-strong text-right">
                                Rp {{ number_format(collect($rjLainLain)->sum('lainLainPrice')) }}
                            </td>
                            @if (!$isFormLocked)
                                <td></td>
                            @endif
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
    </div>

</div>
