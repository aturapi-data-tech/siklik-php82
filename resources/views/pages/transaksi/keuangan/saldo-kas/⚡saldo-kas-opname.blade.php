<?php

// Opname Kas (App\Support\Keuangan\OpnameKas) — petugas mengisi uang fisik hasil hitung; selisih dengan saldo
// sistem dicatat sebagai Kas TU (lebih → 6101, kurang → 6102). Saldo awal tidak diubah. Hak: kas.opname.

use Livewire\Component;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;
use App\Support\Keuangan\OpnameKas;

new class extends Component {
    use WithRenderVersioningTrait;

    public array $renderVersions = [];
    protected array $renderAreas = ['modal'];

    #[Locked]
    public string $cbId = '';
    #[Locked]
    public string $cbDesc = '';
    #[Locked]
    public string $accLabel = '';
    #[Locked]
    public float $sistem = 0;
    public string $fisik = '';
    public string $catatan = '';

    public function mount(): void
    {
        $this->registerAreas(['modal']);
    }

    #[On('keuangan.saldo-kas.openOpname')]
    public function openOpname(string $cbId): void
    {
        Gate::authorize('kas.opname');
        if (!OpnameKas::siap()) {
            $this->dispatch('toast', type: 'error', message: 'Kategori opname kas belum ada — jalankan database/sql/upgrade-produksi/upgrade_siklik_php82.sql.');
            return;
        }
        $kas = OpnameKas::kas($cbId);
        if (!$kas) {
            $this->dispatch('toast', type: 'error', message: 'Kas tidak ditemukan / belum punya akun.');
            return;
        }
        $this->cbId = $kas['cbId'];
        $this->cbDesc = $kas['cbDesc'];
        $this->accLabel = $kas['accId'] . ' — ' . $kas['accDesc'];
        $this->sistem = round($kas['saldo'], 2);
        $this->fisik = '';
        $this->catatan = '';
        $this->resetValidation();
        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'saldo-kas-opname');
        $this->dispatch('focus-opname-fisik');
    }

    public function simpan(): void
    {
        Gate::authorize('kas.opname');
        $this->validate(['fisik' => 'required|numeric|min:0', 'catatan' => 'nullable|string|max:60'], [
            'fisik.required' => 'Isi jumlah uang fisik hasil hitung.',
            'fisik.numeric' => 'Uang fisik harus angka.',
            'fisik.min' => 'Uang fisik tidak boleh minus.',
        ]);

        $kasirId = auth()->user()->kasir_id ?? null;
        if (!$kasirId || !DB::table('skmst_kasirs')->where('kasir_id', $kasirId)->where('active_status', '1')->exists()) {
            $this->dispatch('toast', type: 'error', message: 'Profil kasir Anda belum di-mapping (kasir_id). Hubungi admin via User Control.');
            return;
        }

        try {
            $hasil = OpnameKas::catat($this->cbId, (float) $this->fisik, (string) $kasirId, trim($this->catatan));
        } catch (\DomainException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
            return;
        }

        $nominal = number_format(abs($hasil['selisih']), 0, ',', '.');
        $pesan = match ($hasil['jenis']) {
            'sama' => 'Uang fisik sama dengan saldo sistem — tidak ada selisih yang dicatat.',
            'lebih' => "Selisih LEBIH Rp {$nominal} dicatat sebagai Penerimaan Kas TU #{$hasil['nomor']} (6101 Pendapatan Lain-lain).",
            default => "Selisih KURANG Rp {$nominal} dicatat sebagai Pengeluaran Kas TU #{$hasil['nomor']} (6102 Biaya Lain-lain).",
        };
        $this->dispatch('toast', type: $hasil['jenis'] === 'sama' ? 'info' : 'success', message: $pesan);
        $this->closeModal();
        $this->dispatch('keuangan.saldo-kas.saved');
    }

    public function closeModal(): void
    {
        $this->reset(['cbId', 'cbDesc', 'accLabel', 'sistem', 'fisik', 'catatan']);
        $this->resetValidation();
        $this->dispatch('close-modal', name: 'saldo-kas-opname');
        $this->resetVersion();
    }
};
?>

<div>
    <x-modal name="saldo-kas-opname" focusable>
        <div wire:key="{{ $this->renderKey('modal', [$cbId]) }}">
            <x-modul-dokumen.header judul="Opname Kas" ikon="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z">
                {{ $cbId }} — {{ $cbDesc }} · akun {{ $accLabel }}
            </x-modul-dokumen.header>

            @php
                $fisikAngka = is_numeric($fisik) ? (float) $fisik : null;
                $selisih = $fisikAngka !== null ? round($fisikAngka - $sistem, 2) : null;
            @endphp
            <div class="p-6 space-y-5">
                <div>
                    <x-input-label for="fisik" value="Uang fisik hasil hitung (Rp)" :required="true" />
                    <x-text-input id="fisik" type="number" step="1" min="0" wire:model.live.debounce.400ms="fisik"
                        :error="$errors->has('fisik')" class="block w-full mt-1 font-mono"
                        x-on:focus-opname-fisik.window="setTimeout(() => $el.focus(), 150)"
                        x-on:keydown.enter.prevent="$wire.simpan()" />
                    <x-input-error :messages="$errors->get('fisik')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="catatanOpname" value="Catatan (opsional)" />
                    <x-text-input id="catatanOpname" type="text" maxlength="60" wire:model="catatan"
                        placeholder="mis. dihitung bersama kasir shift pagi" class="block w-full mt-1" />
                </div>

                <dl class="grid grid-cols-3 gap-2 p-3 text-sm border rounded-lg bg-surface-soft border-hairline dark:bg-gray-800 dark:border-gray-700">
                    <div>
                        <dt class="text-xs text-muted dark:text-gray-400">Saldo sistem</dt>
                        <dd class="font-mono">{{ number_format($sistem, 0, ',', '.') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted dark:text-gray-400">Uang fisik</dt>
                        <dd class="font-mono">{{ $fisikAngka !== null ? number_format($fisikAngka, 0, ',', '.') : '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted dark:text-gray-400">Selisih</dt>
                        <dd class="font-mono font-semibold">
                            @if ($selisih === null)
                                -
                            @elseif (abs($selisih) < 0.5)
                                <span class="text-emerald-700">0 (cocok)</span>
                            @elseif ($selisih > 0)
                                <span class="text-emerald-700">+{{ number_format($selisih, 0, ',', '.') }}</span>
                            @else
                                <span class="text-rose-700">{{ number_format($selisih, 0, ',', '.') }}</span>
                            @endif
                        </dd>
                    </div>
                </dl>

                @if ($selisih !== null && abs($selisih) >= 0.5)
                    <p class="px-3 py-2 text-xs border rounded-lg text-amber-900 bg-amber-50 border-amber-200 dark:text-amber-100 dark:bg-amber-900/20 dark:border-amber-700">
                        Akan dicatat sebagai
                        @if ($selisih > 0)
                            <strong>Penerimaan Kas TU</strong> "Selisih lebih kas (opname)" → akun 6101 Pendapatan Lain-lain
                        @else
                            <strong>Pengeluaran Kas TU</strong> "Selisih kurang kas (opname)" → akun 6102 Biaya Lain-lain
                        @endif
                        sebesar Rp {{ number_format(abs($selisih), 0, ',', '.') }}. Saldo kas menjadi sama dengan uang fisik; saldo awal tidak diubah.
                    </p>
                @endif

                <div class="flex justify-end gap-2 pt-2">
                    <x-secondary-button type="button" wire:click="closeModal"><x-ikon nama="batal" /> Batal</x-secondary-button>
                    <x-primary-button type="button" wire:click="simpan" wire:loading.attr="disabled" wire:target="simpan">
                        <span wire:loading.remove wire:target="simpan" class="inline-flex items-center gap-1.5"><x-ikon nama="simpan" /> Simpan Opname</span>
                        <span wire:loading wire:target="simpan">Menyimpan...</span>
                    </x-primary-button>
                </div>
            </div>
        </div>
    </x-modal>
</div>
