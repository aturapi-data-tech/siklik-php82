<?php
// resources/views/pages/transaksi/rj/emr-rj/pemeriksaan/penunjang/radiologi/rm-radiologi-rj-actions.blade.php

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\WithPagination;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;
use App\Http\Traits\WithValidationToast\WithValidationToastTrait;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Support\KolomOpsional;

new class extends Component {
    use WithPagination, WithRenderVersioningTrait, WithValidationToastTrait, EmrRJTrait;

    public array $renderVersions = [];
    protected array $renderAreas = ['radiologi-order-modal'];

    /* =======================
     | Props dari parent
     * ======================= */
    #[Locked] // prop dari EMR; dipakai WHERE simpan
    public string $rjNo = '';
    public bool $disabled = false;

    /* =======================
     | State Modal
     * ======================= */
    public string $searchItem = '';
    public array $selectedItems = []; // [ rad_id => [...item] ]
    public string $klinisDesc = ''; // Diagnosis/Keterangan Klinis — wajib diisi

    protected function rules(): array
    {
        return [
            'klinisDesc' => 'required|string|max:500',
        ];
    }

    protected function messages(): array
    {
        return [
            'klinisDesc.required' => 'Diagnosis/Keterangan Klinis harus diisi.',
            'klinisDesc.max' => 'Diagnosis/Keterangan Klinis maksimal 500 karakter.',
        ];
    }

    /* ===============================
     | MOUNT
     =============================== */
    public function mount(string $rjNo = '', bool $disabled = false): void
    {
        $this->rjNo = $rjNo;
        $this->disabled = $disabled;
        $this->registerAreas($this->renderAreas);
    }

    /* ===============================
     | OPEN / CLOSE MODAL
     =============================== */
    public function openModal(): void
    {
        if ($this->disabled) {
            return;
        }

        $this->selectedItems = [];
        $this->searchItem = '';
        $this->klinisDesc = '';
        $this->resetValidation();
        $this->resetPage();
        $this->incrementVersion('radiologi-order-modal');

        $this->dispatch('open-modal', name: "radiologi-order-rj-{$this->rjNo}");
    }

    public function closeModal(): void
    {
        $this->dispatch('close-modal', name: "radiologi-order-rj-{$this->rjNo}");
        $this->reset(['selectedItems', 'searchItem', 'klinisDesc']);
        $this->resetValidation();
    }

    /* ===============================
     | QUERY ITEM RADIOLOGI (paginated)
     =============================== */
    #[Computed]
    public function items()
    {
        $search = trim($this->searchItem);

        return DB::table('skmst_radiologis')->select('rad_id', 'rad_desc', 'rad_price')->whereNotNull('rad_desc')->when($search, fn($q) => $q->whereRaw('UPPER(rad_desc) LIKE ?', ['%' . mb_strtoupper($search) . '%']))->orderBy('rad_desc', 'asc')->paginate(15);
    }

    /* ===============================
     | TOGGLE / REMOVE SELECTED ITEM
     =============================== */
    public function toggleItem(string $id, string $desc, ?float $price): void
    {
        if (isset($this->selectedItems[$id])) {
            unset($this->selectedItems[$id]);
        } else {
            $this->selectedItems[$id] = [
                'rad_id' => $id,
                'rad_desc' => $desc,
                'rad_price' => $price,
            ];
        }
    }

    public function isSelected(string $id): bool
    {
        return isset($this->selectedItems[$id]);
    }

    public function removeSelected(string $id): void
    {
        unset($this->selectedItems[$id]);
    }

    /* ===============================
     | KIRIM ORDER RADIOLOGI
     =============================== */
    #[Authorize('pintu.emr-rj.rekam-medis.open')]
    public function kirimRadiologi(): void
    {
        // 1. Guard: tidak ada item dipilih
        if (empty($this->selectedItems)) {
            $this->dispatch('toast', type: 'warning', message: 'Pilih minimal satu item pemeriksaan.');
            return;
        }

        // 2. Guard: Diagnosis/Keterangan Klinis wajib diisi (rules + toast)
        //    Dilempar SEBELUM sentuhan DB apa pun — order gagal tanpa menulis baris.
        $this->klinisDesc = trim($this->klinisDesc);
        $this->validateWithToast();

        // 3. Guard: pasien sudah pulang
        if ($this->checkRJStatus($this->rjNo)) {
            $this->dispatch('toast', type: 'error', message: 'Pasien sudah pulang, tidak dapat menambah pemeriksaan.');
            return;
        }

        // 4. Ambil reg_no & dr_id
        $rjData = $this->getRjData();
        if (!$rjData) {
            $this->dispatch('toast', type: 'error', message: 'Data RJ tidak ditemukan.');
            return;
        }

        try {
            DB::transaction(function () {
                // 5. Lock row JSON dulu — cegah race condition update JSON bersamaan
                $this->lockRJRow($this->rjNo);

                $now = Carbon::now(config('app.timezone'))->format('d/m/Y H:i:s');

                // Kolom klinis_desc datang dari database/sql/2026_09_11_alter_penunjang_add_klinis_desc.sql.
                // Selama SQL itu belum dijalankan DBA, key-nya tidak ikut di-insert (cegah ORA-00904)
                // — order tetap terkirim, keterangan klinisnya saja yang belum tersimpan.
                $simpanKlinisDesc = KolomOpsional::radiologiRjPunyaKlinisDesc();

                // 6. Insert detail ke sktxn_rjrads (radiologi tidak punya header tersendiri)
                foreach ($this->selectedItems as $item) {
                    $radDtlNo = DB::scalar('SELECT NVL(MAX(TO_NUMBER(rad_dtl)) + 1, 1) FROM sktxn_rjrads');

                    $baris = [
                        'rad_dtl' => $radDtlNo,
                        'rad_id' => $item['rad_id'],
                        'rj_no' => $this->rjNo,
                        'rad_price' => $item['rad_price'],
                        'dr_radiologi' => 'dr. M.A. Budi Purwito, Sp.Rad.',
                        'waktu_entry' => DB::raw("TO_DATE('{$now}','dd/mm/yyyy hh24:mi:ss')"),
                    ];

                    if ($simpanKlinisDesc) {
                        $baris[KolomOpsional::KLINIS_DESC] = $this->klinisDesc;
                    }

                    DB::table('sktxn_rjrads')->insert($baris);
                }

                // 7. Ambil data terkini dari DB (setelah lock) + patch key rad
                $data = $this->findDataRJ($this->rjNo) ?? [];

                if (empty($data)) {
                    throw new \RuntimeException('Data RJ tidak ditemukan saat akan disimpan.');
                }

                $radList = $data['pemeriksaan']['pemeriksaanPenunjang']['rad'] ?? [];
                $radList[] = [
                    'radHdr' => [
                        'radHdrNo' => $this->rjNo,
                        'radHdrDate' => $now,
                        'radDtl' => array_values($this->selectedItems),
                    ],
                ];

                $data['pemeriksaan']['pemeriksaanPenunjang']['rad'] = $radList;

                $this->updateJsonRJ($this->rjNo, $data);

                // Audit log (kategori Rekam Medis)
                $this->appendAdminLogRJ((int) $this->rjNo, 'Order Radiologi — ' . collect($this->selectedItems)->pluck('rad_desc')->implode(', '), 'MR');
            });

            // 8. Notify parent agar refresh dataDaftarPoliRJ — DI LUAR transaksi
            $this->dispatch('radiologi-order-terkirim');
            $this->dispatch('toast', type: 'success', message: count($this->selectedItems) . ' item radiologi berhasil dikirim.');
            $this->closeModal();
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal mengirim: ' . $e->getMessage());
        }
    }

    /* ===============================
     | HELPERS
     =============================== */

    /**
     * Ambil reg_no & dr_id dari DB.
     */
    private function getRjData(): ?object
    {
        return DB::table('sktxn_rjhdrs')->select('reg_no', 'dr_id')->where('rj_no', $this->rjNo)->first();
    }
};
?>

<div>
    <div class="grid grid-cols-1 my-2">
        {{-- Tombol trigger --}}
        <x-primary-button type="button" wire:click="openModal" wire:loading.attr="disabled" wire:target="openModal"
            :disabled="$disabled">
            <span wire:loading.remove wire:target="openModal" class="flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                Order Radiologi
            </span>
            <span wire:loading wire:target="openModal" class="flex items-center gap-1.5">
                <x-loading /> Memuat...
            </span>
        </x-primary-button>
    </div>

    {{-- Modal Order Radiologi --}}
    <x-modal name="radiologi-order-rj-{{ $rjNo }}" size="full" height="full"
        focusable>
        <div class="flex flex-col h-full"
            wire:key="{{ $this->renderKey('radiologi-order-modal', [$rjNo ?: 'empty']) }}">

            {{-- Modal Header --}}
            <div class="relative px-6 py-4 border-b border-gray-200 dark:border-gray-700">
                <div class="absolute inset-0 opacity-[0.05]"
                    style="background-image: radial-gradient(currentColor 1px, transparent 1px); background-size: 14px 14px;">
                </div>
                <div class="relative flex items-center justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <div
                            class="flex items-center justify-center w-10 h-10 rounded-xl bg-brand-blue/10 dark:bg-brand-blue/15">
                            <svg class="w-5 h-5 text-brand-blue dark:text-brand-blue" fill="none"
                                stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M7 4v16M17 4v16M3 8h4m10 0h4M3 12h18M3 16h4m10 0h4M4 20h16a1 1 0 001-1V5a1 1 0 00-1-1H4a1 1 0 00-1 1v14a1 1 0 001 1z" />
                            </svg>
                        </div>
                        <div>
                            <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                                Order Pemeriksaan Radiologi
                            </h2>
                            <p class="text-xs text-gray-500">No. RJ: <span
                                    class="font-mono font-medium">{{ $rjNo }}</span></p>
                        </div>
                    </div>
                    <x-icon-button color="gray" type="button" wire:click="closeModal">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd"
                                d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                                clip-rule="evenodd" />
                        </svg>
                    </x-icon-button>
                </div>
            </div>

            {{-- Display Pasien --}}
            <div class="border-b border-gray-200 dark:border-gray-700">
                <livewire:pages::transaksi.rj.display-pasien-rj.display-pasien-rj :rjNo="$rjNo"
                    wire:key="display-pasien-rj-{{ $rjNo }}" />
            </div>

            {{-- Selected Items Chips --}}
            @if (!empty($selectedItems))
                <div class="flex flex-wrap items-center gap-1.5 px-6 py-2 border-b border-gray-100 dark:border-gray-700 bg-info-tint/40 dark:bg-blue-900/10">
                    <p class="text-xs font-semibold text-info-deep dark:text-blue-300 shrink-0">
                        {{ count($selectedItems) }} item dipilih:
                    </p>
                    @foreach ($selectedItems as $id => $sel)
                            <x-badge variant="info" class="gap-1 !rounded-full border border-info/20">
                                {{ $sel['rad_desc'] }}
                                @if ($sel['rad_price'])
                                    <span class="text-info-deep/60 dark:text-blue-300">· {{ number_format($sel['rad_price']) }}</span>
                                @endif
                                <button type="button" wire:click="removeSelected('{{ $id }}')"
                                    class="ml-0.5 hover:text-red-500 transition-colors" title="Hapus item">
                                    <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd"
                                            d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                                            clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </x-badge>
                    @endforeach
                </div>
            @endif

            {{-- Diagnosis/Keterangan Klinis — wajib, dibaca petugas radiologi --}}
            <div class="px-6 py-3 border-b border-gray-100 dark:border-gray-700">
                <x-input-label for="klinisDescRadiologi" value="Diagnosis/Keterangan Klinis" required />
                <x-textarea id="klinisDescRadiologi" wire:model="klinisDesc" rows="2" maxlength="500"
                    class="mt-1 text-sm" placeholder="Diagnosis kerja / keterangan klinis pasien..."
                    :error="$errors->has('klinisDesc')" />
                <x-input-error :messages="$errors->get('klinisDesc')" class="mt-1" />
            </div>

            {{-- Search --}}
            <div class="px-6 py-3 border-b border-gray-100 dark:border-gray-700">
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none">
                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>
                    <input type="text" wire:model.live.debounce.300ms="searchItem"
                        placeholder="Cari item pemeriksaan radiologi..."
                        class="w-full py-2 pl-10 pr-4 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-blue/30 focus:border-brand-blue dark:bg-gray-800 dark:border-gray-600 dark:text-gray-100" />
                </div>
            </div>

            {{-- Item Grid --}}
            <div class="flex-1 p-5 overflow-y-auto bg-gray-50/70 dark:bg-gray-950/20">
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5">
                    @forelse ($this->items as $item)
                        @php $selected = $this->isSelected($item->rad_id); @endphp
                        <button type="button"
                            wire:click="toggleItem('{{ $item->rad_id }}', '{{ addslashes($item->rad_desc) }}', {{ $item->rad_price ?? 'null' }})"
                            class="relative flex flex-col items-center justify-center p-3 rounded-xl border-2 text-center transition-all
                                {{ $selected
                                    ? 'border-brand-blue bg-brand-blue/10 text-brand-blue shadow-sm'
                                    : 'border-gray-200 bg-white hover:border-brand-blue/40 hover:bg-brand-blue/5 text-gray-700 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-300' }}">

                            {{-- Checkmark --}}
                            @if ($selected)
                                <span
                                    class="absolute top-1.5 right-1.5 flex items-center justify-center w-4 h-4 bg-brand-blue rounded-full">
                                    <svg class="w-2.5 h-2.5 text-white" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3"
                                            d="M5 13l4 4L19 7" />
                                    </svg>
                                </span>
                            @endif

                            {{-- Icon Xray --}}
                            <svg class="w-6 h-6 mb-1.5 {{ $selected ? 'text-brand-blue' : 'text-gray-300 dark:text-gray-600' }}"
                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                    d="M7 4v16M17 4v16M3 8h4m10 0h4M3 12h18M3 16h4m10 0h4M4 20h16a1 1 0 001-1V5a1 1 0 00-1-1H4a1 1 0 00-1 1v14a1 1 0 001 1z" />
                            </svg>

                            <p class="text-xs font-medium leading-tight">{{ $item->rad_desc }}</p>

                            @if ($item->rad_price)
                                <p class="mt-1 text-[10px] {{ $selected ? 'text-brand-blue/70' : 'text-gray-400' }}">
                                    {{ number_format($item->rad_price) }}
                                </p>
                            @endif
                        </button>
                    @empty
                        <div class="py-12 text-center text-gray-400 col-span-full">
                            <svg class="w-10 h-10 mx-auto mb-2 text-gray-300" fill="none" stroke="currentColor"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M7 4v16M17 4v16M3 8h4m10 0h4M3 12h18M3 16h4m10 0h4M4 20h16a1 1 0 001-1V5a1 1 0 00-1-1H4a1 1 0 00-1 1v14a1 1 0 001 1z" />
                            </svg>
                            <p class="text-sm">Tidak ada item ditemukan</p>
                        </div>
                    @endforelse
                </div>

                {{-- Pagination --}}
                @if ($this->items->hasPages())
                    <div class="mt-4">
                        {{ $this->items->links() }}
                    </div>
                @endif
            </div>

            {{-- Modal Footer --}}
            <div
                class="sticky bottom-0 z-10 px-6 py-4 bg-white border-t border-gray-200 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex items-center justify-between gap-3">

                    {{-- Kiri: info --}}
                    <div>
                        @if (!empty($selectedItems))
                            <span
                                class="inline-flex items-center gap-1.5 px-3 py-1 text-sm font-medium text-brand-blue bg-brand-blue/10 border border-brand-blue/30 rounded-full">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M5 13l4 4L19 7" />
                                </svg>
                                {{ count($selectedItems) }} item dipilih
                            </span>
                        @else
                            <span class="text-xs italic text-gray-400">Klik item untuk memilih pemeriksaan</span>
                        @endif
                    </div>

                    {{-- Kanan: buttons --}}
                    <div class="flex items-center gap-3">
                        <x-secondary-button wire:click="closeModal">
                            Batal
                        </x-secondary-button>

                        @if (!empty($selectedItems))
                            <x-primary-button type="button" wire:click="kirimRadiologi" wire:loading.attr="disabled"
                                wire:target="kirimRadiologi">
                                <span wire:loading.remove wire:target="kirimRadiologi"
                                    class="flex items-center gap-1.5">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M6 12L3.269 3.126A59.768 59.768 0 0121.485 12 59.77 59.77 0 013.27 20.876L5.999 12zm0 0h7.5" />
                                    </svg>
                                    Kirim Order
                                </span>
                                <span wire:loading wire:target="kirimRadiologi" class="flex items-center gap-1.5">
                                    <x-loading /> Mengirim...
                                </span>
                            </x-primary-button>
                        @endif
                    </div>
                </div>
            </div>

        </div>
    </x-modal>
</div>
