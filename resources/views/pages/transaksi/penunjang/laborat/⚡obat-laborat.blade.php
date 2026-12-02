<?php

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\DB;

new class extends Component {

    #[Locked]
    public string $checkupNo = '';
    #[Reactive]
    public string $labStatus = 'P';
    public array $obatRows = [];
    public array $formObat = [
        'productId' => '',
        'productName' => '',
        'qty' => '',
        'price' => '',
    ];

    /* =======================
     | Mount
     * ======================= */
    public function mount(): void
    {
        if ($this->checkupNo) {
            $this->loadObatRows();
        }
    }

    /* =======================
     | Refresh from parent
     * ======================= */
    #[On('obat-lab.refresh')]
    public function onRefresh(string $checkupNo = ''): void
    {
        if ($checkupNo) {
            $this->checkupNo = $checkupNo;
        }
        $this->loadObatRows();
    }

    /* =======================
     | LOAD OBAT ROWS
     * ======================= */
    private function loadObatRows(): void
    {
        $rows = DB::table('sktxn_checkupobats as a')
            ->leftJoin('skmst_products as b', 'a.product_id', '=', 'b.product_id')
            ->select('a.id', 'a.product_id', 'b.product_name', 'a.qty', 'a.price')
            ->where('a.checkup_no', $this->checkupNo)
            ->orderBy('a.id', 'asc')
            ->get();

        $this->obatRows = $rows->map(fn($r) => (array) $r)->toArray();
    }

    /* =======================
     | LOV OBAT SELECTED
     * ======================= */
    #[On('lov.selected.labObatItem')]
    public function labObatSelected(?array $payload): void
    {
        if (!$payload) {
            $this->formObat['productId'] = '';
            $this->formObat['productName'] = '';
            $this->formObat['price'] = '';
            return;
        }

        $this->formObat['productId'] = $payload['product_id'] ?? '';
        $this->formObat['productName'] = $payload['product_name'] ?? '';
        $this->formObat['price'] = $payload['sales_price'] ?? '';
        $this->formObat['qty'] = '1';
    }

    /* =======================
     | ADD OBAT
     * ======================= */
    #[Authorize('transaksi.penunjang.laborat.ubah')]
    public function addObat(): void
    {

        if ($this->labStatus !== 'P') {
            $this->dispatch('toast', type: 'warning', message: 'Tidak bisa menambah obat, pemeriksaan sudah diproses.');
            return;
        }

        $this->validate([
            'formObat.productId' => 'required',
            'formObat.qty' => 'required|numeric|min:0.01',
        ], [
            'formObat.productId.required' => 'Pilih obat terlebih dahulu.',
            'formObat.qty.required' => 'Jumlah harus diisi.',
            'formObat.qty.min' => 'Jumlah minimal 0.01.',
        ]);

        try {
            $id = DB::scalar('SELECT NVL(TO_NUMBER(MAX(id)) + 1, 1) FROM sktxn_checkupobats');

            DB::table('sktxn_checkupobats')->insert([
                'id' => $id,
                'checkup_no' => $this->checkupNo,
                'product_id' => $this->formObat['productId'],
                'qty' => (float) $this->formObat['qty'],
                'price' => !empty($this->formObat['price']) ? (float) $this->formObat['price'] : null,
            ]);

            $this->resetObatForm();
            $this->loadObatRows();
            $this->dispatch('lab-tab.updated');
            $this->dispatch('toast', type: 'success', message: 'Obat berhasil ditambahkan.');
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal menambah obat: ' . $e->getMessage());
        }
    }

    /* =======================
     | DELETE OBAT
     * ======================= */
    #[Authorize('transaksi.penunjang.laborat.ubah')]
    public function deleteObatRow(int $id): void
    {

        if ($this->labStatus !== 'P') {
            $this->dispatch('toast', type: 'warning', message: 'Tidak bisa menghapus obat, pemeriksaan sudah diproses.');
            return;
        }

        DB::table('sktxn_checkupobats')
            ->where('checkup_no', $this->checkupNo)
            ->where('id', $id)
            ->delete();

        $this->loadObatRows();
        $this->dispatch('lab-tab.updated');
        $this->dispatch('toast', type: 'success', message: 'Obat berhasil dihapus.');
    }

    /* =======================
     | RESET FORM
     * ======================= */
    private function resetObatForm(): void
    {
        $this->formObat = [
            'productId' => '',
            'productName' => '',
            'qty' => '',
            'price' => '',
        ];
        $this->resetValidation();
    }
};
?>

<div>
    @php $bolehUbah = (bool) auth()->user()?->can('transaksi.penunjang.laborat.ubah'); @endphp
    <div class="space-y-4">

        @if ($labStatus !== 'P')
            <div class="p-3 text-sm border rounded-lg {{ $labStatus === 'H' ? 'bg-green-50 border-green-200 text-green-700' : 'bg-amber-50 border-amber-200 text-amber-700' }}">
                Status: <strong>{{ $labStatus === 'H' ? 'Selesai' : 'Proses Entry Hasil' }}</strong> — Data obat dan bahan terkunci.
            </div>
        @endif

        {{-- FORM ADD OBAT --}}
        @if ($labStatus === 'P')
        <div class="p-4 border rounded-lg bg-gray-50 dark:bg-gray-800 dark:border-gray-700">
            <h4 class="mb-3 text-sm font-semibold text-gray-700 dark:text-gray-200">Tambah Obat dan Bahan</h4>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-4">
                <div class="sm:col-span-2">
                    <livewire:lov.product.lov-product target="labObatItem" label="Cari Obat"
                        wire:key="lov-lab-obat-child" />
                    @if (!empty($formObat['productName']))
                        <div class="mt-1 text-xs text-brand-green">
                            Dipilih: {{ $formObat['productName'] }}
                        </div>
                    @endif
                    @error('formObat.productId')
                        <span class="text-xs text-red-500">{{ $message }}</span>
                    @enderror
                </div>
                <div>
                    <x-input-label value="Jumlah" />
                    <x-text-input type="number" wire:model="formObat.qty" class="w-full mt-1"
                        placeholder="Qty" step="0.01" min="0.01" />
                    @error('formObat.qty')
                        <span class="text-xs text-red-500">{{ $message }}</span>
                    @enderror
                </div>
                <div>
                    <x-input-label value="Harga" />
                    <x-text-input type="number" wire:model="formObat.price" class="w-full mt-1"
                        placeholder="Harga" readonly />
                </div>
            </div>
            <div class="flex justify-end mt-3">
                <x-primary-button type="button" wire:click="addObat" :disabled="!$bolehUbah" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="addObat"
                        class="flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 4v16m8-8H4" />
                        </svg>
                        Tambah Obat dan Bahan
                    </span>
                    <span wire:loading wire:target="addObat" class="flex items-center gap-1.5">
                        <x-loading /> Menyimpan...
                    </span>
                </x-primary-button>
            </div>
        </div>

        @endif

        {{-- OBAT TABLE --}}
        <div class="overflow-x-auto border rounded-lg border-gray-200 dark:border-gray-700">
            <table class="ds-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Kode Obat</th>
                        <th>Nama Obat</th>
                        <th class="text-right">Qty</th>
                        <th class="text-right">Harga</th>
                        <th class="text-right">Subtotal</th>
                        <th class="ds-c">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @php $totalObat = 0; @endphp
                    @forelse ($obatRows as $idx => $ob)
                        @php
                            $subtotal = ($ob['qty'] ?? 0) * ($ob['price'] ?? 0);
                            $totalObat += $subtotal;
                        @endphp
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
                            <td class="text-muted dark:text-gray-400">{{ $idx + 1 }}</td>
                            <td class="ds-td-meta">{{ $ob['product_id'] ?? '-' }}</td>
                            <td>{{ $ob['product_name'] ?? '-' }}</td>
                            <td class="text-right">{{ number_format($ob['qty'] ?? 0, 2) }}</td>
                            <td class="text-right">{{ number_format($ob['price'] ?? 0, 0, ',', '.') }}</td>
                            <td class="ds-td-strong text-right">{{ number_format($subtotal, 0, ',', '.') }}</td>
                            <td class="ds-c">
                                @if ($labStatus === 'P' && $bolehUbah)
                                    <x-hapus-button :action="'deleteObatRow(' . $ob['id'] . ')'" title="Hapus Obat"
                                        message="Yakin hapus obat ini?" />
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-3 py-8 text-center text-gray-400">
                                Belum ada obat
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if (count($obatRows))
                    <tfoot class="bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <td colspan="5"
                                class="px-3 py-2 text-right text-sm font-semibold text-gray-700 dark:text-gray-300">
                                Total:</td>
                            <td class="ds-td-strong text-right text-brand">
                                {{ number_format($totalObat, 0, ',', '.') }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>
