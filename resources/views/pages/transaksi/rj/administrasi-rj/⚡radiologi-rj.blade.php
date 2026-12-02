<?php

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\DB;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;
use App\Support\KolomOpsional;

new class extends Component {
    use EmrRJTrait, WithRenderVersioningTrait;

    public array $renderVersions = [];
    protected array $renderAreas = ['modal-radiologi-rj'];

    #[Locked]
    public bool $isFormLocked = false;
    #[Locked] // prop dari modal Administrasi; dipakai WHERE simpan
    public ?int $rjNo = null;
    public array $rjRad = [];

    // Inline editing (tarif saja yang bisa diedit)
    #[Locked] // diisi server saat mulai edit baris
    public ?int $editingDtl = null;
    public array $editRow = [];

    public array $formEntryRad = [
        'radId' => '',
        'radDesc' => '',
        'radPrice' => '',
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
        // Diagnosis/Keterangan Klinis ditulis dokter di form order EMR. Kolomnya datang dari
        // database/sql/2026_09_11_alter_penunjang_add_klinis_desc.sql — selama belum dijalankan
        // kolom ini tidak ikut di-SELECT (cegah ORA-00904) dan barisnya menampilkan "-".
        $punyaKlinisDesc = KolomOpsional::radiologiRjPunyaKlinisDesc();

        $this->rjRad = DB::table('sktxn_rjrads')
            ->join('skmst_radiologis', 'skmst_radiologis.rad_id', 'sktxn_rjrads.rad_id')
            ->select('sktxn_rjrads.rad_dtl', 'sktxn_rjrads.rad_id', 'skmst_radiologis.rad_desc', 'sktxn_rjrads.rad_price')
            ->when($punyaKlinisDesc, fn($query) => $query->addSelect('sktxn_rjrads.klinis_desc'))
            ->where('rj_no', $rjNo)
            ->orderBy('sktxn_rjrads.rad_dtl')
            ->get()
            ->map(
                fn($r) => [
                    'radDtl' => (int) $r->rad_dtl,
                    'radId' => $r->rad_id,
                    'radDesc' => $r->rad_desc,
                    'radPrice' => $r->rad_price,
                    'klinisDesc' => $r->klinis_desc ?? null,
                ],
            )
            ->toArray();
    }

    /* ===============================
     | REFRESH — event dari parent
     =============================== */
    #[On('administrasi-rad-rj.updated')]
    public function onAdministrasiUpdated(): void
    {
        if ($this->rjNo) {
            $this->findData($this->rjNo);
        }
    }

    /* ===============================
     | LOV SELECTED — RADIOLOGI
     =============================== */
    #[On('lov.selected.radiologi-rj')]
    public function onRadiologiSelected(?array $payload): void
    {
        if ($this->isFormLocked) {
            $this->dispatch('toast', type: 'error', message: 'Form dalam mode read-only.');
            return;
        }

        if (!$payload) {
            $this->formEntryRad['radId'] = '';
            $this->formEntryRad['radDesc'] = '';
            $this->formEntryRad['radPrice'] = '';
            return;
        }

        $this->formEntryRad['radId'] = $payload['rad_id'];
        $this->formEntryRad['radDesc'] = $payload['rad_desc'];
        $this->formEntryRad['radPrice'] = $payload['rad_price'];

        $this->dispatch('focus-input-tarif-rad');
    }

    /* ===============================
     | INSERT RADIOLOGI
     =============================== */
    #[Authorize('pintu.emr-rj.administrasi.open')]
    public function insertRad(): void
    {
        if ($this->isFormLocked) {
            $this->dispatch('toast', type: 'error', message: 'Pasien sudah pulang, transaksi terkunci.');
            return;
        }

        $this->validate(
            [
                'formEntryRad.radId' => 'bail|required|exists:skmst_radiologis,rad_id',
                'formEntryRad.radDesc' => 'bail|required',
                'formEntryRad.radPrice' => 'bail|required|numeric|min:0',
            ],
            [
                'formEntryRad.radId.required' => 'Radiologi harus dipilih.',
                'formEntryRad.radId.exists' => 'Radiologi tidak valid.',
                'formEntryRad.radDesc.required' => 'Deskripsi radiologi harus diisi.',
                'formEntryRad.radPrice.required' => 'Tarif harus diisi.',
                'formEntryRad.radPrice.numeric' => 'Tarif harus berupa angka.',
            ],
        );

        try {
            DB::transaction(function () {
                // Lock row RJ — cegah race condition sequence rad_dtl
                $this->lockRJRow($this->rjNo);

                $last = DB::table('sktxn_rjrads')->select(DB::raw('nvl(max(rad_dtl)+1,1) as rad_dtl_max'))->first();

                DB::table('sktxn_rjrads')->insert([
                    'rad_dtl' => $last->rad_dtl_max,
                    'rj_no' => $this->rjNo,
                    'rad_id' => $this->formEntryRad['radId'],
                    'rad_price' => $this->formEntryRad['radPrice'],
                ]);

                $this->rjRad[] = [
                    'radDtl' => (int) $last->rad_dtl_max,
                    'radId' => $this->formEntryRad['radId'],
                    'radDesc' => $this->formEntryRad['radDesc'],
                    'radPrice' => $this->formEntryRad['radPrice'],
                    'klinisDesc' => null,
                ];

                $this->appendAdminLogRJ($this->rjNo, 'Tambah Radiologi: ' . $this->formEntryRad['radDesc']);
            });

            $this->resetFormEntry();
            $this->dispatch('focus-lov-radiologi-rj');
            $this->dispatch('administrasi-rj.updated');
            $this->dispatch('toast', type: 'success', message: 'Radiologi berhasil ditambahkan.');
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal: ' . $e->getMessage());
        }
    }

    /* ===============================
     | INLINE EDIT — START / CANCEL
     =============================== */
    public function startEdit(int $radDtl): void
    {
        if ($this->isFormLocked) {
            return;
        }

        $row = collect($this->rjRad)->firstWhere('radDtl', $radDtl);
        if (!$row) {
            return;
        }

        $this->editingDtl = $radDtl;
        $this->editRow = ['radPrice' => $row['radPrice']];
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
            ['editRow.radPrice' => 'bail|required|numeric|min:0'],
            [
                'editRow.radPrice.required' => 'Tarif harus diisi.',
                'editRow.radPrice.numeric' => 'Tarif harus berupa angka.',
            ],
        );

        try {
            DB::transaction(function () {
                // Lock row RJ — update + array lokal harus atomik
                $this->lockRJRow($this->rjNo);

                DB::table('sktxn_rjrads')
                    ->where('rad_dtl', $this->editingDtl)->where('rj_no', $this->rjNo)
                    ->update(['rad_price' => $this->editRow['radPrice']]);

                $this->rjRad = collect($this->rjRad)
                    ->map(function ($item) {
                        if ($item['radDtl'] !== $this->editingDtl) {
                            return $item;
                        }
                        return array_merge($item, ['radPrice' => $this->editRow['radPrice']]);
                    })
                    ->toArray();

                $this->appendAdminLogRJ($this->rjNo, 'Edit Radiologi #' . $this->editingDtl . ' tarif jadi ' . $this->editRow['radPrice']);
            });

            $this->editingDtl = null;
            $this->editRow = [];
            $this->dispatch('administrasi-rj.updated');
            $this->dispatch('toast', type: 'success', message: 'Radiologi berhasil diperbarui.');
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal: ' . $e->getMessage());
        }
    }

    /* ===============================
     | REMOVE RADIOLOGI
     =============================== */
    #[Authorize('pintu.emr-rj.administrasi.open')]
    public function removeRad(int $radDtl): void
    {
        // ID detail dikirim dari klien → wajib milik kunjungan yang sedang dibuka (sebelum hapus berantai).
        abort_unless(DB::table('sktxn_rjrads')->where('rad_dtl', $radDtl)->where('rj_no', $this->rjNo)->exists(), 403);
        if ($this->isFormLocked) {
            $this->dispatch('toast', type: 'error', message: 'Pasien sudah pulang, transaksi terkunci.');
            return;
        }

        try {
            DB::transaction(function () use ($radDtl) {
                // Lock row RJ dulu
                $this->lockRJRow($this->rjNo);

                DB::table('sktxn_rjrads')->where('rad_dtl', $radDtl)->where('rj_no', $this->rjNo)->delete();

                $this->rjRad = collect($this->rjRad)->where('radDtl', '!=', $radDtl)->values()->toArray();

                $this->appendAdminLogRJ($this->rjNo, 'Hapus Radiologi #' . $radDtl);
            });

            if ($this->editingDtl === $radDtl) {
                $this->cancelEdit();
            }

            $this->dispatch('administrasi-rj.updated');
            $this->dispatch('toast', type: 'success', message: 'Radiologi berhasil dihapus.');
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
        $this->reset(['formEntryRad']);
        $this->resetValidation();
        $this->incrementVersion('modal-radiologi-rj');
    }
};
?>

<div class="space-y-4" wire:key="{{ $this->renderKey('modal-radiologi-rj', [$rjNo ?? 'new']) }}">

    {{-- LOCKED BANNER --}}
    @if ($isFormLocked)
        <div
            class="flex items-center gap-2 px-4 py-2.5 text-sm font-medium text-amber-700 bg-amber-50 border border-amber-200 rounded-xl dark:bg-amber-900/20 dark:border-amber-600 dark:text-amber-300">
            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
            </svg>
            Pasien sudah pulang — data radiologi terkunci, tidak dapat diubah.
        </div>
    @endif

    {{-- Pola sirus (2 Des 2026): kiri form entri · kanan daftar --}}
    <div class="grid items-start grid-cols-1 gap-4 lg:grid-cols-2">
    {{-- FORM INPUT --}}
    <div class="p-4 border border-gray-200 rounded-2xl dark:border-gray-700 bg-gray-50 dark:bg-gray-800/40" x-data
        x-on:focus-lov-radiologi-rj.window="$nextTick(() => $refs.lovRadiologiRj?.querySelector('input')?.focus())"
        x-on:focus-input-tarif-rad.window="$nextTick(() => $refs.inputTarifRad?.focus())">

        @if ($isFormLocked)
            <p class="text-sm italic text-gray-400 dark:text-gray-600">Form input dinonaktifkan.</p>
        @elseif (empty($formEntryRad['radId']))
            {{-- Enter saat pencarian kosong = selesai di tab ini → lompat ke Lain-Lain --}}
            <div x-ref="lovRadiologiRj"
                x-on:keydown.enter="if (!$event.target.value?.trim()) $dispatch('administrasi-rj-goto-tab', { tab: 'LainLain', focus: 'focus-lov-lainlain-rj' })">
                <livewire:lov.radiologi.lov-radiologi target="radiologi-rj" label="Cari Radiologi"
                    placeholder="Ketik kode/nama radiologi..."
                    wire:key="lov-rad-rj-{{ $rjNo }}-{{ $renderVersions['modal-radiologi-rj'] ?? 0 }}" />
            </div>
        @else
            <div class="flex flex-wrap items-end gap-3">
                {{-- Kode --}}
                <div class="w-28">
                    <x-input-label value="Kode" class="mb-1" />
                    <x-text-input wire:model="formEntryRad.radId" disabled class="w-full text-sm" />
                </div>

                {{-- Deskripsi --}}
                <div class="flex-1">
                    <x-input-label value="Radiologi" class="mb-1" />
                    <x-text-input wire:model="formEntryRad.radDesc" disabled class="w-full text-sm" />
                    @error('formEntryRad.radId')
                        <x-input-error :messages="$message" class="mt-1" />
                    @enderror
                </div>

                {{-- Tarif --}}
                <div class="w-44">
                    <x-input-label value="Tarif" class="mb-1" />
                    <x-text-input wire:model="formEntryRad.radPrice" placeholder="Tarif" class="w-full text-sm"
                        x-ref="inputTarifRad" x-init="$nextTick(() => $refs.inputTarifRad?.focus())" x-on:keydown.enter.prevent="$el.blur(); $wire.insertRad()" />
                    @error('formEntryRad.radPrice')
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
                <span wire:loading wire:target="insertRad" class="ml-1"><x-loading class="inline w-3 h-3" /> menyimpan…</span>
            </p>
        @endif
    </div>

    {{-- TABEL DATA --}}
    <div class="overflow-hidden bg-white border border-gray-200 rounded-2xl dark:border-gray-700 dark:bg-gray-900">
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-200 dark:border-gray-700">
            <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300">Daftar Radiologi</h3>
            <x-badge variant="gray">{{ count($rjRad) }} item</x-badge>
        </div>

        <div class="overflow-x-auto">
            <table class="ds-table">
                <thead
                    class="text-xs font-semibold text-gray-500 uppercase dark:text-gray-400 bg-gray-50 dark:bg-gray-800/50">
                    <tr>
                        <th>Kode</th>
                        <th>Keterangan</th>
                        <th class="text-right">Tarif Radiologi</th>
                        @if (!$isFormLocked)
                            <th class="ds-c w-28">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rjRad as $item)
                        @php $isEditing = $editingDtl === $item['radDtl']; @endphp
                        <tr wire:key="rad-row-{{ $item['radDtl'] }}-{{ $isEditing ? 'edit' : 'view' }}" x-data
                            class="{{ $isEditing ? 'bg-blue-50 dark:bg-blue-900/20' : 'hover:bg-gray-50 dark:hover:bg-gray-800/40' }} transition">

                            {{-- Kode --}}
                            <td class="ds-td-meta whitespace-nowrap">
                                {{ $item['radId'] }}
                            </td>

                            {{-- Deskripsi + Diagnosis/Ket. Klinis dari dokter pengirim --}}
                            <td class="align-top">
                                <div class="whitespace-nowrap">{{ $item['radDesc'] }}</div>
                                <div class="text-xs max-w-xs truncate" title="{{ $item['klinisDesc'] ?? '' }}">
                                    <span class="text-gray-500">Klinis:</span>
                                    <span
                                        class="ml-1 font-medium text-amber-700 dark:text-amber-400">{{ ($item['klinisDesc'] ?? null) ?: '-' }}</span>
                                </div>
                            </td>

                            {{-- Tarif --}}
                            <td class="whitespace-nowrap">
                                @if ($isEditing)
                                    <div class="flex justify-end">
                                        <x-text-input wire:model="editRow.radPrice" placeholder="Tarif"
                                            class="text-sm text-right w-44" x-ref="editRadPrice" x-init="$el.focus();
                                            $el.select()"
                                            x-on:keydown.enter.prevent="$el.blur(); $wire.saveEdit()" />
                                    </div>
                                    @error('editRow.radPrice')
                                        <x-input-error :messages="$message" class="mt-1 text-right" />
                                    @enderror
                                @else
                                    <span class="block font-semibold text-right text-gray-800 dark:text-gray-200">
                                        Rp {{ number_format($item['radPrice']) }}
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
                                                wire:click="startEdit({{ $item['radDtl'] }})" title="Edit baris ini">
                                                <x-ikon nama="ubah" />
                                            </x-icon-button>
                                            <x-hapus-button :action="'removeRad(' . $item['radDtl'] . ')'"
                                                title="Hapus Radiologi" message="Hapus data radiologi ini?" />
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
                                Belum ada data radiologi
                            </td>
                        </tr>
                    @endforelse
                </tbody>

                @if (!empty($rjRad))
                    <tfoot class="border-t border-gray-200 bg-gray-50 dark:bg-gray-800/50 dark:border-gray-700">
                        <tr>
                            <td colspan="{{ $isFormLocked ? 2 : 3 }}"
                                class="px-4 py-3 text-sm font-semibold text-gray-600 dark:text-gray-400">Total</td>
                            <td class="ds-td-strong text-right">
                                Rp {{ number_format(collect($rjRad)->sum('radPrice')) }}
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
