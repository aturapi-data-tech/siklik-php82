<?php

// Edit Saldo Awal 1 Januari (akun kas satu cara bayar) → SKTXN_SALDOAWALAKUNS (sa_acc_d akun D / sa_acc_k akun K).
// Disederhanakan 2026-12-02 (keputusan user): petugas mengisi SALDO AWAL langsung — bukan lagi "saldo target per
// tanggal" yang dihitung mundur — supaya sama dengan kolom layar Saldo Awal · Masuk · Keluar · Saldo.
// Masuk/keluar dari App\Support\Keuangan\SaldoKas::rincian (jurnal langsung dari tabel transaksi). Pola sirus-php82.

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;
use App\Support\Keuangan\SaldoKas;

new class extends Component {
    use WithRenderVersioningTrait;

    public string $cbId         = '';
    public string $cbDesc       = '';
    #[Locked] // akun & tahun yang ditulis save() — diisi server dari openEdit
    public string $accId        = '';
    public string $accDesc      = '';
    #[Locked]
    public string $accDkStatus  = 'D';
    #[Locked]
    public string $tanggal      = '';
    #[Locked]
    public string $tahun        = '';
    #[Locked]
    public float $masuk         = 0;
    #[Locked]
    public float $keluar        = 0;
    public string $saldoAwal    = '0';

    public array $renderVersions = [];
    protected array $renderAreas = ['modal'];

    public function mount(): void
    {
        $this->registerAreas(['modal']);
    }

    #[On('keuangan.saldo-kas.openEdit')]
    #[Authorize('keuangan.saldo-kas.ubah')]
    public function openEdit(string $cbId, string $tanggal, string $shift = ''): void
    {
        $caraBayar = DB::table('skacc_carabayars as cb')
            ->leftJoin('skacc_accountses as a', 'a.acc_id', '=', 'cb.acc_id')
            ->select('cb.cb_id', 'cb.cb_desc', 'cb.acc_id', 'a.acc_desc', 'a.acc_dk_status')
            ->where('cb.cb_id', $cbId)
            ->first();

        if (!$caraBayar) {
            $this->dispatch('toast', type: 'error', message: 'Cara bayar tidak ditemukan.');
            return;
        }

        $this->cbId        = (string) $caraBayar->cb_id;
        $this->cbDesc      = (string) ($caraBayar->cb_desc ?? '');
        $this->accId       = (string) $caraBayar->acc_id;
        $this->accDesc     = (string) ($caraBayar->acc_desc ?? '');
        $this->accDkStatus = (string) ($caraBayar->acc_dk_status ?: 'D');
        $this->tanggal     = $tanggal;
        $this->tahun       = substr($tanggal, 0, 4);

        // Seluruh hari (tanpa shift) — saldo awal berlaku untuk semua shift.
        $rincian = SaldoKas::rincian($this->accId, $this->accDkStatus, $tanggal);
        $this->saldoAwal = (string) round($rincian['awal'], 2);
        $this->masuk = $rincian['masuk'];
        $this->keluar = $rincian['keluar'];

        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'saldo-kas-actions');
    }

    #[Authorize('keuangan.saldo-kas.ubah')]
    public function save(): void
    {
        // Sifat akun menentukan KOLOM tujuan (sa_acc_d vs sa_acc_k) — guard whitelist.
        if (!in_array($this->accDkStatus, ['D', 'K'], true)) {
            $this->dispatch('toast', type: 'error', message: 'Sifat akun (D/K) tidak dikenali — saldo tidak disimpan.');
            return;
        }

        if ($this->accId === '' || $this->tahun === '') {
            $this->dispatch('toast', type: 'error', message: 'Konteks akun/tahun kosong — saldo tidak disimpan.');
            return;
        }

        $this->validate([
            'saldoAwal' => 'required|numeric',
        ], [
            'saldoAwal.required' => 'Saldo awal wajib diisi.',
            'saldoAwal.numeric'  => 'Saldo awal harus berupa angka.',
        ]);

        $nilai = round((float) $this->saldoAwal, 2);
        $lama = DB::table('sktxn_saldoawalakuns')->where('acc_id', $this->accId)->where('sa_year', $this->tahun)->first();
        $kolom = $this->accDkStatus === 'D' ? ['sa_acc_d' => $nilai, 'sa_acc_k' => 0] : ['sa_acc_d' => 0, 'sa_acc_k' => $nilai];

        if ($lama) {
            DB::table('sktxn_saldoawalakuns')->where('acc_id', $this->accId)->where('sa_year', $this->tahun)->update($kolom);
        } else {
            DB::table('sktxn_saldoawalakuns')->insert(['acc_id' => $this->accId, 'sa_year' => $this->tahun] + $kolom);
        }

        Log::info('Edit saldo awal kas', ['acc_id' => $this->accId, 'tahun' => $this->tahun, 'baru' => $nilai,
            'lama' => $lama ? ($this->accDkStatus === 'D' ? $lama->sa_acc_d : $lama->sa_acc_k) : null,
            'user' => auth()->user()?->myuser_code]);
        $this->dispatch('toast', type: 'success', message: "Saldo awal 1 Januari {$this->tahun} akun {$this->accId} disimpan.");
        $this->closeModal();
        $this->dispatch('keuangan.saldo-kas.saved');
    }

    public function closeModal(): void
    {
        $this->reset(['cbId', 'cbDesc', 'accId', 'accDesc', 'accDkStatus', 'tanggal', 'tahun', 'masuk', 'keluar', 'saldoAwal']);
        $this->resetValidation();
        $this->dispatch('close-modal', name: 'saldo-kas-actions');
        $this->resetVersion();
    }
};
?>

<div>
    <x-modal name="saldo-kas-actions" focusable>
        <div wire:key="{{ $this->renderKey('modal', [$cbId, $tanggal]) }}">
            <x-modul-dokumen.header judul="Edit Saldo Awal" ikon="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                {{ $cbId }} — {{ $cbDesc }} · akun {{ $accId }} {{ $accDesc }}
            </x-modul-dokumen.header>

        @php
            $awal = is_numeric($saldoAwal) ? (float) $saldoAwal : 0;
            $tglLabel = $tanggal ? \Carbon\Carbon::parse($tanggal)->format('d/m/Y') : '';
        @endphp
        <div class="p-6 space-y-5">
            <div>
                <x-input-label for="saldoAwal" value="Saldo Awal 1 Januari {{ $tahun }}" :required="true" />
                <x-text-input id="saldoAwal" type="number" step="0.01"
                    wire:model.live.debounce.400ms="saldoAwal"
                    :error="$errors->has('saldoAwal')"
                    class="block w-full mt-1 font-mono" />
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    Isi kas pada 1 Januari {{ $tahun }} — hanya saat mulai memakai siklik. Transaksi tidak diubah.
                </p>
                <p class="px-3 py-2 mt-2 text-xs border rounded-lg text-amber-900 bg-amber-50 border-amber-200 dark:text-amber-100 dark:bg-amber-900/20 dark:border-amber-700">
                    Uang fisik hari ini beda dengan sistem? Jangan ubah saldo awal — pakai tombol <strong>Opname</strong>,
                    supaya selisihnya tercatat bertanggal (seperti opname stok).
                </p>
                <x-input-error :messages="$errors->get('saldoAwal')" class="mt-1" />
            </div>

            <dl class="grid grid-cols-4 gap-2 p-3 text-sm border rounded-lg bg-surface-soft border-hairline dark:bg-gray-800 dark:border-gray-700">
                <div>
                    <dt class="text-xs text-muted dark:text-gray-400">Saldo Awal</dt>
                    <dd class="font-mono">{{ number_format($awal, 0, ',', '.') }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted dark:text-gray-400">Masuk (D)</dt>
                    <dd class="font-mono">{{ number_format($masuk, 0, ',', '.') }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted dark:text-gray-400">Keluar (K)</dt>
                    <dd class="font-mono">{{ number_format($keluar, 0, ',', '.') }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted dark:text-gray-400">Saldo {{ $tglLabel }}</dt>
                    <dd class="font-mono font-semibold">{{ number_format($awal + $masuk - $keluar, 0, ',', '.') }}</dd>
                </div>
            </dl>

            <div class="flex justify-end gap-2 pt-2">
                <x-secondary-button type="button" wire:click="closeModal"><x-ikon nama="batal" /> Batal</x-secondary-button>
                <x-primary-button type="button" wire:click="save" wire:loading.attr="disabled">
                    <span wire:loading.remove class="inline-flex items-center gap-1.5"><x-ikon nama="simpan" /> Simpan Saldo</span>
                    <span wire:loading>Saving...</span>
                </x-primary-button>
            </div>
        </div>
        </div>
    </x-modal>
</div>
