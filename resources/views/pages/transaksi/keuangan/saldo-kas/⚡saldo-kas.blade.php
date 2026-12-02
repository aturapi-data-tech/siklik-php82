<?php

// Cek Saldo Kas — saldo per cara bayar (SKACC_CARABAYARS → acc_id) memakai rumus 6i
// App\Support\Keuangan\SaldoKas, yang membaca jurnal LANGSUNG dari tabel transaksi
// (App\Support\Keuangan\Jurnal), bukan view SKVIEW_ACCOUNTS. Pola sirus-php82.

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Illuminate\Support\Facades\DB;
use App\Support\Keuangan\SaldoKas;

new class extends Component {
    /** Ditanam di modal Cek Saldo Kas halaman Kasir: tanpa judul halaman, tinggi ikut modal. */
    public bool $embedded = false;

    public string $tanggal = '';
    public string $searchKeyword = '';

    /** Shift terakhir yang dihitung ('' = seluruh hari). Siklik: SKTXN_SHIFTCTLS kosong → selalu ''. */
    public string $shift = '';

    public function mount(): void
    {
        $this->tanggal = now()->toDateString();
        // Pemilih shift hanya relevan bila definisi shift memang ada.
        $this->shift = SaldoKas::daftarShift() === [] ? '' : SaldoKas::shiftSekarang();
    }

    public function updatedTanggal(): void { /* recompute saldo */ }
    public function updatedShift(): void { /* recompute saldo */ }
    public function updatedSearchKeyword(): void { /* refilter */ }

    // Reset filter (dipanggil tombol Reset di x-toolbar-refresh-reset).
    public function resetFilters(): void
    {
        $this->tanggal = now()->toDateString();
        $this->shift = SaldoKas::daftarShift() === [] ? '' : SaldoKas::shiftSekarang();
        $this->searchKeyword = '';
    }

    #[Authorize('keuangan.saldo-kas.ubah')]
    public function openEdit(string $cbId): void
    {
        $this->dispatch('keuangan.saldo-kas.openEdit', cbId: $cbId, tanggal: $this->tanggal, shift: $this->shift);
    }

    #[Authorize('kas.opname')]
    public function openOpname(string $cbId): void
    {
        $this->dispatch('keuangan.saldo-kas.openOpname', cbId: $cbId);
    }

    public function openHistory(string $cbId): void
    {
        $this->dispatch('keuangan.saldo-kas.openHistory', cbId: $cbId, tanggal: $this->tanggal);
    }

    #[On('keuangan.saldo-kas.saved')]
    public function refreshAfterSaved(): void { /* trigger re-render */ }

    /** Edit saldo awal = kolom Ubah halaman ini di Role Control (dulu literal role Admin). */
    public function bolehUbah(): bool
    {
        return (bool) auth()->user()?->can('keuangan.saldo-kas.ubah');
    }

    #[Computed]
    public function daftarShift(): array
    {
        return SaldoKas::daftarShift();
    }

    #[Computed]
    public function rows()
    {
        $query = DB::table('skacc_carabayars as cb')
            ->leftJoin('skacc_accountses as a', 'a.acc_id', '=', 'cb.acc_id')
            ->select('cb.cb_id', 'cb.cb_desc', 'cb.acc_id', 'cb.active_status',
                'a.acc_desc', 'a.acc_dk_status')
            ->where('cb.active_status', '1');

        if (trim($this->searchKeyword) !== '') {
            $keyword = mb_strtoupper(trim($this->searchKeyword));
            $query->where(function ($subQuery) use ($keyword) {
                $subQuery->whereRaw('UPPER(cb.cb_id) LIKE ?', ["%{$keyword}%"])
                    ->orWhereRaw('UPPER(cb.cb_desc) LIKE ?', ["%{$keyword}%"])
                    ->orWhereRaw('UPPER(cb.acc_id) LIKE ?', ["%{$keyword}%"])
                    ->orWhereRaw('UPPER(a.acc_desc) LIKE ?', ["%{$keyword}%"]);
            });
        }

        // Saldo Awal 1 Jan · Masuk · Keluar · Saldo per tanggal (SaldoKas::rincian — saldo = hitung()).
        return $query->orderBy('cb.cb_desc')->get()->map(function ($caraBayar) {
            $rincian = SaldoKas::rincian(
                (string) $caraBayar->acc_id,
                (string) ($caraBayar->acc_dk_status ?: 'D'),
                $this->tanggal,
                $this->shift !== '' ? $this->shift : null,
            );
            $caraBayar->awal = $rincian['awal'];
            $caraBayar->masuk = $rincian['masuk'];
            $caraBayar->keluar = $rincian['keluar'];
            $caraBayar->saldo = $rincian['saldo'];
            return $caraBayar;
        });
    }

    #[Computed]
    public function totalSaldo(): float
    {
        return (float) $this->rows->sum('saldo');
    }
};
?>

<div>
    @unless ($embedded)
    <x-page-title
        title="Saldo Kas Per Tanggal"
        :subtitle="'Isi tiap kas per tanggal yang dipilih — Riwayat = arus kas harian/bulanan.' . (!$this->bolehUbah() ? ' Mode tampilan saja — Anda tidak memiliki hak mengedit saldo.' : '')" />
    @endunless

    <div class="w-full {{ $embedded ? 'h-full' : 'h-[calc(100vh-5rem)]' }} flex flex-col bg-white dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-2 pb-6">

            <div class="sticky z-30 px-4 py-3 bg-white border-b border-gray-200 top-20 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-end">
                        <div class="w-full sm:w-52">
                            <x-input-label for="tanggal" value="Saldo Per Tanggal" class="mb-1 text-xs font-medium text-gray-500 dark:text-gray-400" />
                            <x-text-input id="tanggal" type="date"
                                wire:model.live="tanggal"
                                class="block w-full" />
                        </div>

                        {{-- Pemilih shift hanya muncul bila SKTXN_SHIFTCTLS terisi (siklik: kosong). --}}
                        @if (count($this->daftarShift) > 0)
                            <div class="w-full sm:w-36">
                                <x-input-label for="shift" value="s/d Shift" class="mb-1 text-xs font-medium text-gray-500 dark:text-gray-400" />
                                <x-select-input id="shift" wire:model.live="shift" class="block w-full">
                                    <option value="">Seluruh hari</option>
                                    @foreach ($this->daftarShift as $nomorShift)
                                        <option value="{{ $nomorShift }}">Shift {{ $nomorShift }}</option>
                                    @endforeach
                                </x-select-input>
                            </div>
                        @endif

                        <div class="w-full sm:w-72">
                            <x-input-label for="searchKeyword" value="Cari" class="mb-1 text-xs font-medium text-gray-500 dark:text-gray-400" />
                            <x-text-input id="searchKeyword" type="text"
                                wire:model.live.debounce.300ms="searchKeyword"
                                placeholder="Kode / nama cara bayar / akun..."
                                class="block w-full" />
                        </div>
                        <x-toolbar-refresh-reset :label="null" />
                    </div>

                    <div class="px-4 py-2 text-right border rounded-lg bg-emerald-50 border-emerald-200 dark:bg-emerald-900/20 dark:border-emerald-800">
                        <div class="text-[11px] font-medium tracking-wider text-emerald-700 uppercase dark:text-emerald-300">
                            Total Saldo
                        </div>
                        <div class="text-xl font-bold text-emerald-800 dark:text-emerald-200">
                            Rp {{ number_format($this->totalSaldo, 0, ',', '.') }}
                        </div>
                    </div>
                </div>

                <details class="mt-3 text-sm border rounded-lg bg-white border-gray-200 dark:bg-gray-800 dark:border-gray-700">
                    <summary class="px-3 py-2 font-semibold text-gray-700 cursor-pointer dark:text-gray-200">
                        Cara pakai
                    </summary>
                    {{-- Untuk petugas keuangan — rincian teknis (rumus 6i, sumber jurnal) ada di
                         App\Support\Keuangan\SaldoKas & docs/, bukan di layar. --}}
                    <div class="px-3 pb-3 space-y-1.5 text-xs text-gray-600 dark:text-gray-300">
                        <p>Satu baris = satu <b>kas</b> (cara bayar) beserta akunnya. Pilih tanggal untuk melihat isi kas
                            <b>per akhir hari</b> tanggal itu.</p>
                        <p><b>Saldo</b> = saldo awal tahun + semua uang masuk − keluar sejak 1 Januari: pembayaran pasien,
                            penjualan apotek, Penerimaan &amp; Pengeluaran Kas TU, pembayaran hutang/piutang.</p>
                        <p><b>Riwayat</b> menampilkan arus kas harian atau bulanan — tiap transaksi dengan lawan akun dan saldo
                            berjalannya — dan bisa diunduh Excel atau dicetak.</p>
                        <p>Saldo di layar berbeda dengan uang fisik? Cek dulu Riwayat hari itu (transaksi terlewat/salah
                            kas). Masih beda? <b>Opname</b>: isi uang fisik hasil hitung — selisihnya dicatat otomatis sebagai Penerimaan
                            (lebih → Pendapatan Lain-lain) atau Pengeluaran Kas TU (kurang → Biaya Lain-lain).
                            <b>Edit Saldo</b> (admin) hanya untuk menyetel saldo awal tahun saat mulai memakai siklik.</p>
                    </div>
                </details>
            </div>

            <div class="mt-4 flex flex-col flex-1 min-h-0 bg-white border border-gray-200 shadow-sm rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                <div class="flex-1 min-h-0 overflow-x-auto overflow-y-auto rounded-t-2xl">
                    <table class="ds-table">
                        <thead class="sticky top-0 z-10">
                            <tr>
                                <th class="w-20">CB ID</th>
                                <th>CARA BAYAR / AKUN</th>
                                <th class="text-right">SALDO AWAL 1 JAN {{ substr($tanggal, 0, 4) }}</th>
                                <th class="text-right">MASUK (D)</th>
                                <th class="text-right">KELUAR (K)</th>
                                <th class="text-right">
                                    SALDO {{ \Carbon\Carbon::parse($tanggal)->format('d/m/Y') }}{{ $shift !== '' ? ' / SHIFT ' . $shift : '' }}
                                </th>
                                <th class="{{ $this->bolehUbah() ? 'w-56' : 'w-32' }}">AKSI</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($this->rows as $row)
                                <tr wire:key="saldo-{{ $row->cb_id }}-{{ $tanggal }}-{{ $shift }}">
                                    <td class="ds-td-token align-middle">{{ $row->cb_id }}</td>
                                    <td class="align-middle">
                                        <div class="text-sm font-medium text-gray-900 dark:text-gray-100">
                                            {{ $row->cb_desc }}
                                        </div>
                                        <div class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">
                                            <span class="font-mono">{{ $row->acc_id }}</span>
                                            @if (!empty($row->acc_desc))
                                                — {{ $row->acc_desc }}
                                            @endif
                                        </div>
                                    </td>
                                    <td class="ds-td-token text-right align-middle">{{ number_format($row->awal, 0, ',', '.') }}</td>
                                    <td class="ds-td-token text-right align-middle">{{ number_format($row->masuk, 0, ',', '.') }}</td>
                                    <td class="ds-td-token text-right align-middle">{{ number_format($row->keluar, 0, ',', '.') }}</td>
                                    <td class="ds-td-token text-right align-middle">
                                        <span class="text-lg font-bold {{ $row->saldo < 0 ? 'text-red-600' : 'text-gray-900 dark:text-gray-100' }}">
                                            Rp {{ number_format($row->saldo, 0, ',', '.') }}
                                        </span>
                                    </td>
                                    <td class="align-middle">
                                        <div class="flex items-center gap-2 flex-nowrap">
                                            <x-outline-button type="button"
                                                wire:click="openHistory('{{ $row->cb_id }}')"
                                                class="whitespace-nowrap">
                                                <x-ikon nama="riwayat" /> Riwayat
                                            </x-outline-button>
                                            @can('kas.opname')
                                                <x-outline-button type="button"
                                                    wire:click="openOpname('{{ $row->cb_id }}')"
                                                    class="whitespace-nowrap">Opname</x-outline-button>
                                            @endcan
                                            @if ($this->bolehUbah())
                                                <x-action-edit
                                                    wire:click="openEdit('{{ $row->cb_id }}')"
                                                    class="whitespace-nowrap">Edit Saldo</x-action-edit>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-4 py-16 text-center text-gray-500 dark:text-gray-400">
                                        Tidak ada cara bayar aktif.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <livewire:pages::transaksi.keuangan.saldo-kas.saldo-kas-history wire:key="saldo-kas-history" />
            @if ($this->bolehUbah())
                <livewire:pages::transaksi.keuangan.saldo-kas.saldo-kas-actions wire:key="saldo-kas-actions" />
            @endif
            @can('kas.opname')
                <livewire:pages::transaksi.keuangan.saldo-kas.saldo-kas-opname wire:key="saldo-kas-opname" />
            @endcan
        </div>
    </div>
</div>
