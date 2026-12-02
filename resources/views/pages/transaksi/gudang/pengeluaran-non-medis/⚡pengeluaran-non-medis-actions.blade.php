<?php

/**
 * Form Pengeluaran Barang Non-Medis ke Ruangan (lihat ⚡pengeluaran-non-medis).
 *   Simpan  : header + detail status 'L', stok berkurang (MutasiStok cabang KLR) & SKMST_PRODUCTNONS.QTY_BOX dikurangi
 *             (pola Penerimaan Non-Medis — tabel non-medis tanpa trigger). Ditolak bila qty > stok saat ini.
 *   Lihat   : baca saja.
 *   Batal   : status 'F', QTY_BOX dikembalikan — hanya tahun berjalan (tahun lalu sudah ditutup buku).
 */

use Livewire\Component;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Computed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;
use App\Support\Keuangan\MutasiStok;

new class extends Component {
    use WithRenderVersioningTrait;

    public array $renderVersions = [];
    protected array $renderAreas = ['modal', 'entry'];

    #[Locked]
    public string $formMode = 'create';
    #[Locked]
    public ?int $keluarNo = null;
    #[Locked]
    public string $keluarStatus = '';

    public string $keluarDate = '';
    public string $ruanganId = '';
    public string $keluarDesc = '';

    // Baris isian barang
    public ?string $entryProductId = null;
    public ?string $entryProductName = null;
    public ?int $entryQty = 1;

    /** Keranjang: [{product_id, product_name, uom, qty}] */
    public array $details = [];

    public function mount(): void
    {
        $this->registerAreas(['modal', 'entry']);
    }

    #[Computed]
    public function ruanganList(): array
    {
        return DB::table('skmst_ruangans')->where('active_status', '1')->orderBy('ruangan_desc')
            ->get(['ruangan_id', 'ruangan_desc'])->all();
    }

    /** Stok saat ini per barang di keranjang + barang yang sedang dipilih. */
    #[Computed]
    public function stok(): array
    {
        $ids = array_column($this->details, 'product_id');
        if ($this->entryProductId) {
            $ids[] = $this->entryProductId;
        }

        return MutasiStok::saldoSekarang(MutasiStok::JENIS_NON_MEDIS, $ids);
    }

    #[On('pengeluaran-non-medis.openCreate')]
    public function openCreate(): void
    {
        Gate::authorize('gudang.pengeluaran-non-medis.tambah');
        $this->resetForm();
        $this->formMode = 'create';
        $this->keluarDate = Carbon::now()->format('d/m/Y H:i:s');
        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'pengeluaran-non-medis-actions');
    }

    #[On('pengeluaran-non-medis.openLihat')]
    public function openLihat(int $keluarNo): void
    {
        $hdr = DB::table('sktxn_keluarhdrnons')->where('keluar_no', $keluarNo)->first();
        if (!$hdr) {
            $this->dispatch('toast', type: 'error', message: 'Data tidak ditemukan.');
            return;
        }
        $this->resetForm();
        $this->formMode = 'lihat';
        $this->keluarNo = (int) $hdr->keluar_no;
        $this->keluarStatus = (string) $hdr->keluar_status;
        $this->keluarDate = Carbon::parse($hdr->keluar_date)->format('d/m/Y H:i:s');
        $this->ruanganId = (string) $hdr->ruangan_id;
        $this->keluarDesc = (string) ($hdr->keluar_desc ?? '');
        $this->details = DB::table('sktxn_keluardtlnons as d')
            ->leftJoin('skmst_productnons as p', 'p.product_id', '=', 'd.product_id')
            ->leftJoin('skmst_uoms as u', 'u.uom_id', '=', 'p.uom_id')
            ->where('d.keluar_no', $keluarNo)->orderBy('d.keluar_dtl')
            ->get(['d.product_id', 'p.product_name', 'u.uom_desc', 'd.qty'])
            ->map(fn ($r) => ['product_id' => (string) $r->product_id, 'product_name' => (string) $r->product_name,
                'uom' => (string) ($r->uom_desc ?? ''), 'qty' => (int) $r->qty])->all();
        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'pengeluaran-non-medis-actions');
    }

    #[On('lov.selected.product-non-klr')]
    public function onProductSelected(string $target, ?array $payload): void
    {
        $this->entryProductId = isset($payload['product_id']) ? (string) $payload['product_id'] : null;
        $this->entryProductName = $payload['product_name'] ?? null;
        $this->entryQty = 1;
        unset($this->stok);
        $this->dispatch('focus-klr-qty');
    }

    public function tambahBarang(): void
    {
        if ($this->formMode !== 'create') {
            return;
        }
        $this->validate(['entryProductId' => 'required', 'entryQty' => 'required|integer|min:1'],
            ['entryProductId.required' => 'Pilih barang dulu.', 'entryQty.min' => 'Qty minimal 1.']);

        $uom = (string) (DB::table('skmst_productnons as p')->leftJoin('skmst_uoms as u', 'u.uom_id', '=', 'p.uom_id')
            ->where('p.product_id', $this->entryProductId)->value('u.uom_desc') ?? '');
        $ada = false;
        foreach ($this->details as $i => $d) {
            if ($d['product_id'] === $this->entryProductId) {
                $this->details[$i]['qty'] += (int) $this->entryQty;
                $ada = true;
            }
        }
        if (!$ada) {
            $this->details[] = ['product_id' => $this->entryProductId, 'product_name' => (string) $this->entryProductName,
                'uom' => $uom, 'qty' => (int) $this->entryQty];
        }

        $this->entryProductId = null;
        $this->entryProductName = null;
        $this->entryQty = 1;
        unset($this->stok);
        $this->incrementVersion('entry');
    }

    public function hapusBarang(int $index): void
    {
        if ($this->formMode === 'create' && isset($this->details[$index])) {
            array_splice($this->details, $index, 1);
            unset($this->stok);
        }
    }

    public function simpan(): void
    {
        Gate::authorize('gudang.pengeluaran-non-medis.tambah');
        if ($this->formMode !== 'create') {
            return;
        }
        $this->validate([
            'keluarDate' => 'required|date_format:d/m/Y H:i:s',
            'ruanganId' => 'required|exists:skmst_ruangans,ruangan_id',
            'keluarDesc' => 'nullable|string|max:200',
        ], [
            'keluarDate.required' => 'Tanggal wajib diisi.',
            'keluarDate.date_format' => 'Format tanggal dd/mm/yyyy jj:mm:dd.',
            'ruanganId.required' => 'Ruangan wajib dipilih.',
        ]);

        $tanggal = Carbon::createFromFormat('d/m/Y H:i:s', $this->keluarDate);
        if ($tanggal->year !== (int) now()->year || $tanggal->isFuture()) {
            $this->addError('keluarDate', 'Tanggal harus di tahun berjalan dan tidak boleh lewat dari sekarang.');
            return;
        }
        if ($this->details === []) {
            $this->dispatch('toast', type: 'error', message: 'Tambahkan minimal satu barang.');
            return;
        }

        $kasirId = auth()->user()->kasir_id ?? null;
        try {
            DB::transaction(function () use ($kasirId) {
                $ids = array_column($this->details, 'product_id');
                // Kunci baris master supaya dua pengeluaran bersamaan tidak sama-sama lolos cek stok.
                DB::table('skmst_productnons')->whereIn('product_id', $ids)->lockForUpdate()->get(['product_id']);
                $stok = MutasiStok::saldoSekarang(MutasiStok::JENIS_NON_MEDIS, $ids);
                foreach ($this->details as $d) {
                    $tersedia = (float) ($stok[$d['product_id']] ?? 0);
                    if ($d['qty'] > $tersedia) {
                        throw new \DomainException("Stok {$d['product_name']} tinggal " . number_format($tersedia, 0, ',', '.')
                            . " — tidak cukup untuk {$d['qty']}. Catat penerimaannya dulu atau lakukan stock opname.");
                    }
                }

                $keluarNo = (int) DB::selectOne('SELECT keluarnon_seq.nextval AS val FROM dual')->val;
                DB::table('sktxn_keluarhdrnons')->insert([
                    'keluar_no' => $keluarNo,
                    'keluar_date' => DB::raw("TO_DATE('" . $this->keluarDate . "','dd/mm/yyyy hh24:mi:ss')"),
                    'ruangan_id' => $this->ruanganId,
                    'keluar_desc' => trim($this->keluarDesc) ?: null,
                    'keluar_status' => 'L',
                    'kasir_id' => $kasirId,
                    'user_code' => auth()->user()?->myuser_code,
                ]);
                foreach ($this->details as $d) {
                    DB::table('sktxn_keluardtlnons')->insert([
                        'keluar_dtl' => DB::raw('keluardtlnon_seq.nextval'),
                        'keluar_no' => $keluarNo,
                        'product_id' => $d['product_id'],
                        'qty' => $d['qty'],
                    ]);
                    DB::table('skmst_productnons')->where('product_id', $d['product_id'])->decrement('qty_box', $d['qty']);
                }
                $this->keluarNo = $keluarNo;
            });
        } catch (\DomainException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
            return;
        }

        $this->dispatch('toast', type: 'success', message: "Pengeluaran #{$this->keluarNo} tercatat — stok sudah berkurang.");
        $this->closeModal();
        $this->dispatch('pengeluaran-non-medis.saved');
    }

    #[On('pengeluaran-non-medis.requestBatal')]
    public function batal(int $keluarNo): void
    {
        Gate::authorize('gudang.pengeluaran-non-medis.hapus');
        $hasil = DB::transaction(function () use ($keluarNo) {
            $hdr = DB::table('sktxn_keluarhdrnons')->where('keluar_no', $keluarNo)->lockForUpdate()->first();
            if (!$hdr || $hdr->keluar_status !== 'L') {
                return 'Pengeluaran tidak ditemukan atau sudah dibatalkan.';
            }
            if ((int) Carbon::parse($hdr->keluar_date)->year !== (int) now()->year) {
                return 'Pengeluaran tahun lalu tidak bisa dibatalkan (sudah ditutup buku).';
            }
            DB::table('sktxn_keluarhdrnons')->where('keluar_no', $keluarNo)->update(['keluar_status' => 'F']);
            foreach (DB::table('sktxn_keluardtlnons')->where('keluar_no', $keluarNo)->get(['product_id', 'qty']) as $d) {
                DB::table('skmst_productnons')->where('product_id', $d->product_id)->increment('qty_box', (int) $d->qty);
            }

            return null;
        });

        if ($hasil !== null) {
            $this->dispatch('toast', type: 'error', message: $hasil);
            return;
        }
        Log::info('Batal pengeluaran non-medis', ['keluar_no' => $keluarNo, 'user' => auth()->user()?->myuser_code]);
        $this->dispatch('toast', type: 'success', message: "Pengeluaran #{$keluarNo} dibatalkan — stok dikembalikan.");
        $this->dispatch('pengeluaran-non-medis.saved');
    }

    public function closeModal(): void
    {
        $this->resetForm();
        $this->dispatch('close-modal', name: 'pengeluaran-non-medis-actions');
        $this->resetVersion();
    }

    private function resetForm(): void
    {
        $this->reset(['keluarNo', 'keluarStatus', 'keluarDate', 'ruanganId', 'keluarDesc', 'entryProductId', 'entryProductName', 'entryQty', 'details']);
        $this->formMode = 'create';
        unset($this->stok);
        $this->resetValidation();
    }
};
?>

<div>
    <x-modal name="pengeluaran-non-medis-actions" size="full" height="full" focusable>
        <div class="flex flex-col h-full" wire:key="{{ $this->renderKey('modal', [$formMode, $keluarNo]) }}">
            <x-modul-dokumen.header
                :judul="$formMode === 'lihat' ? 'Pengeluaran Barang #' . $keluarNo : 'Pengeluaran Barang Non-Medis'"
                ikon="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"
                tutup="closeModal">
                Barang diambil ruangan — stok gudang langsung berkurang.
                <x-slot:badge>
                    @if ($formMode === 'lihat')
                        <x-badge :variant="$keluarStatus === 'F' ? 'gray' : 'success'">{{ $keluarStatus === 'F' ? 'Dibatalkan' : 'Tercatat' }}</x-badge>
                    @else
                        <x-badge variant="success">Baru</x-badge>
                    @endif
                </x-slot:badge>
            </x-modul-dokumen.header>

            @php $ro = $formMode === 'lihat'; $stok = $this->stok; @endphp
            <div class="flex-1 px-4 py-4 space-y-4 overflow-y-auto bg-gray-50/70 dark:bg-gray-950/20">
                <x-border-form title="Data Pengeluaran">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div>
                            <x-input-label value="Tanggal" :required="!$ro" />
                            <x-text-input wire:model="keluarDate" :disabled="$ro" placeholder="dd/mm/yyyy jj:mm:dd"
                                :error="$errors->has('keluarDate')" class="w-full mt-1 font-mono" />
                            <x-input-error :messages="$errors->get('keluarDate')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label value="Ruangan" :required="!$ro" />
                            <x-select-input wire:model="ruanganId" :disabled="$ro" :error="$errors->has('ruanganId')" class="w-full mt-1">
                                <option value="">— pilih ruangan —</option>
                                @foreach ($this->ruanganList as $r)
                                    <option value="{{ $r->ruangan_id }}">{{ $r->ruangan_desc }}</option>
                                @endforeach
                                @if ($ro && $ruanganId !== '' && !collect($this->ruanganList)->contains('ruangan_id', $ruanganId))
                                    <option value="{{ $ruanganId }}">{{ $ruanganId }}</option>
                                @endif
                            </x-select-input>
                            <x-input-error :messages="$errors->get('ruanganId')" class="mt-1" />
                            @if (!$ro && count($this->ruanganList) === 0)
                                <p class="mt-1 text-xs text-rose-700">Belum ada ruangan — isi dulu di Master → Master Ruangan.</p>
                            @endif
                        </div>
                        <div>
                            <x-input-label value="Keterangan / penerima" />
                            <x-text-input wire:model="keluarDesc" :disabled="$ro" maxlength="200" placeholder="mis. diambil Bu Ani untuk poli"
                                class="w-full mt-1" />
                        </div>
                    </div>
                </x-border-form>

                <x-border-form title="Barang">
                    @if (!$ro)
                        <div class="grid items-start grid-cols-1 gap-3 mb-4 sm:grid-cols-[3fr_1fr_1fr_auto]"
                             x-data x-on:focus-klr-qty.window="$nextTick(() => $refs.qtyKlr?.focus())">
                            <div>
                                <livewire:lov.product-non.lov-product-non target="product-non-klr" label="Barang"
                                    wire:key="lov-klr-{{ $renderVersions['entry'] ?? 0 }}" />
                                <x-input-error :messages="$errors->get('entryProductId')" class="mt-1" />
                            </div>
                            <div>
                                <x-input-label value="Stok sekarang" />
                                <div class="px-3 py-2 mt-1 font-mono text-right border rounded-lg bg-surface-soft border-hairline dark:bg-gray-800 dark:border-gray-700">
                                    {{ $entryProductId ? number_format($stok[$entryProductId] ?? 0, 0, ',', '.') : '-' }}
                                </div>
                            </div>
                            <div>
                                <x-input-label value="Qty" />
                                <x-text-input type="number" min="1" wire:model="entryQty" x-ref="qtyKlr"
                                    x-on:keydown.enter.prevent="$wire.tambahBarang()" class="w-full mt-1 font-mono text-right" />
                                <x-input-error :messages="$errors->get('entryQty')" class="mt-1" />
                            </div>
                            <div class="pt-6">
                                <x-secondary-button type="button" wire:click="tambahBarang">+ Tambah</x-secondary-button>
                            </div>
                        </div>
                    @endif

                    <table class="ds-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>BARANG</th>
                                <th>SATUAN</th>
                                @if (!$ro)<th class="text-right">STOK SEKARANG</th>@endif
                                <th class="text-right">QTY KELUAR</th>
                                @if (!$ro)<th></th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($details as $i => $d)
                                @php $kurang = !$ro && $d['qty'] > ($stok[$d['product_id']] ?? 0); @endphp
                                <tr wire:key="klr-dtl-{{ $d['product_id'] }}">
                                    <td>{{ $i + 1 }}</td>
                                    <td class="ds-td-strong">{{ $d['product_name'] }}</td>
                                    <td>{{ $d['uom'] ?: '-' }}</td>
                                    @if (!$ro)
                                        <td class="font-mono text-right">{{ number_format($stok[$d['product_id']] ?? 0, 0, ',', '.') }}</td>
                                    @endif
                                    <td class="font-mono text-right">
                                        <span class="{{ $kurang ? 'text-rose-700 font-semibold' : '' }}">{{ number_format($d['qty'], 0, ',', '.') }}</span>
                                        @if ($kurang)<div class="text-xs text-rose-700">melebihi stok</div>@endif
                                    </td>
                                    @if (!$ro)
                                        <td class="text-right">
                                            <x-secondary-button type="button" wire:click="hapusBarang({{ $i }})" class="!px-2 !py-1 !text-xs">
                                                <x-ikon nama="hapus" />
                                            </x-secondary-button>
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-4 py-8 text-center text-muted dark:text-gray-400">Belum ada barang.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </x-border-form>
            </div>

            <div class="sticky bottom-0 z-10 px-6 py-4 mt-auto bg-white border-t border-gray-200 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex justify-end gap-2">
                    <x-secondary-button type="button" wire:click="closeModal"><x-ikon nama="batal" /> {{ $ro ? 'Tutup' : 'Batal' }}</x-secondary-button>
                    @if (!$ro)
                        <x-primary-button type="button" wire:click="simpan" wire:loading.attr="disabled" wire:target="simpan">
                            <span wire:loading.remove wire:target="simpan" class="inline-flex items-center gap-1.5"><x-ikon nama="simpan" /> Simpan &amp; Kurangi Stok</span>
                            <span wire:loading wire:target="simpan">Menyimpan...</span>
                        </x-primary-button>
                    @endif
                </div>
            </div>
        </div>
    </x-modal>
</div>
