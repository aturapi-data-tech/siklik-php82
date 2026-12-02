<?php

/**
 * Tutup Buku — Hutang & saldo DP Supplier PBF → SKTXN_SALDOAWALHUTANGS (sah_value, sah_value_top) tahun T+1.
 * Port sirus-php82 (tanpa non-medis: siklik tidak punya tabel saldo awal hutang non-medis).
 * Rumus = form Oracle tktxn_pros_001 PROSES_HUTANG (App\Support\Keuangan\TutupBukuSupplier). Boleh dijalankan
 * ulang: baris beda diperbarui, yang belum ada dibuat; angka lama dicatat di log.
 */

use App\Support\Keuangan\TutupBukuSupplier;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    /** Tahun yang ditutup — menghasilkan saldo awal tahun berikutnya. */
    public int $tahun = 0;

    public bool $hanyaBerubah = false;

    public bool $konfirmasi = false;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('keuangan.tutup-buku.lihat'), 403, 'Anda tidak memiliki akses ke Tutup Buku.');
        $this->tahun = (int) Carbon::now()->year - 1;
    }

    public function updatedTahun(): void
    {
        $this->tahun = max(2020, min((int) $this->tahun, (int) Carbon::now()->year));
        $this->konfirmasi = false;
        unset($this->baris);
    }

    #[Computed]
    public function baris(): array
    {
        return TutupBukuSupplier::pratinjau($this->tahun);
    }

    #[Computed]
    public function ringkasan(): array
    {
        $barisList = collect($this->baris);

        return [
            'supplier' => $barisList->count(),
            'hutangBaru' => $barisList->sum('hutangBaru'),
            'dpBaru' => $barisList->sum('dpBaru'),
            'sama' => $barisList->where('status', 'sama')->count(),
            'beda' => $barisList->where('status', 'beda')->count(),
            'baru' => $barisList->where('status', 'baru')->count(),
        ];
    }

    public function siapkanProses(): void
    {
        if (! auth()->user()?->can('keuangan.tutup-buku.ubah')) {
            $this->dispatch('toast', type: 'error', message: 'Anda tidak memiliki akses untuk memproses tutup buku.');

            return;
        }
        if ($this->ringkasan['beda'] + $this->ringkasan['baru'] === 0) {
            $this->dispatch('toast', type: 'info', message: 'Saldo awal hutang & DP '.($this->tahun + 1).' sudah sesuai semua — tidak ada yang perlu ditulis.');

            return;
        }
        $this->konfirmasi = true;
    }

    public function batalProses(): void
    {
        $this->konfirmasi = false;
    }

    public function proses(): void
    {
        $this->konfirmasi = false;
        if (! auth()->user()?->can('keuangan.tutup-buku.ubah')) {
            $this->dispatch('toast', type: 'error', message: 'Anda tidak memiliki akses untuk memproses tutup buku.');

            return;
        }

        try {
            $hasil = TutupBukuSupplier::proses($this->tahun);
        } catch (QueryException $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal tutup buku hutang: '.$e->getMessage());

            return;
        }

        Log::info('Tutup buku hutang supplier PBF', ['tahun_ditutup' => $this->tahun, 'user' => auth()->user()?->myuser_code] + $hasil);
        unset($this->baris, $this->ringkasan);
        $this->dispatch('toast', type: 'success', message: "Saldo awal hutang & DP {$hasil['tahunBaru']}: {$hasil['dibuat']} dibuat, {$hasil['diubah']} diperbarui, {$hasil['sama']} sudah sesuai.");
    }
};
?>

<div class="space-y-4">
    <div class="flex flex-wrap items-end gap-4 p-4 border shadow-sm bg-canvas border-hairline rounded-2xl dark:bg-gray-900 dark:border-gray-700">
        <div class="w-36 shrink-0">
            <x-input-label value="Tahun yang ditutup" />
            <x-select-input wire:model.live="tahun" class="mt-1">
                @for ($th = (int) now()->year; $th >= 2020; $th--)
                    <option value="{{ $th }}">{{ $th }}</option>
                @endfor
            </x-select-input>
        </div>
        <div class="pb-2 text-sm text-muted dark:text-gray-400">→ saldo awal hutang <strong class="text-ink dark:text-gray-100">{{ $tahun + 1 }}</strong></div>
        <div class="pb-1.5">
            <x-toggle wire:model.live="hanyaBerubah" :trueValue="true" :falseValue="false" label="Hanya yang berubah / baru" />
        </div>
        <div class="ml-auto">
            @can('keuangan.tutup-buku.ubah')
                <x-primary-button type="button" wire:click="siapkanProses" class="h-11" wire:loading.attr="disabled" wire:target="siapkanProses">
                    Proses Tutup Buku {{ $tahun }}
                </x-primary-button>
            @endcan
        </div>
    </div>

    @if ($tahun >= (int) now()->year)
        <div class="px-4 py-2 text-sm border rounded-xl text-amber-800 bg-amber-50 border-amber-200 dark:text-amber-200 dark:bg-amber-900/20 dark:border-amber-700">
            Tahun {{ $tahun }} belum berakhir — angka masih akan berubah. Boleh diproses, tetapi jalankan ulang setelah 31 Desember.
        </div>
    @endif

    @php $rk = $this->ringkasan; @endphp
    <div class="flex flex-wrap items-baseline px-5 py-2.5 text-sm border gap-x-6 gap-y-1 border-hairline rounded-xl bg-canvas dark:bg-gray-900 dark:border-gray-700">
        <span class="text-muted dark:text-gray-400">Supplier <span class="ml-1 font-medium text-ink dark:text-gray-100">{{ $rk['supplier'] }}</span></span>
        <span class="text-muted dark:text-gray-400">Σ Hutang awal {{ $tahun + 1 }} <span class="ml-1 font-mono font-medium text-ink dark:text-gray-100">Rp {{ number_format($rk['hutangBaru'], 0, ',', '.') }}</span></span>
        <span class="text-muted dark:text-gray-400">Σ DP awal {{ $tahun + 1 }} <span class="ml-1 font-mono font-medium text-ink dark:text-gray-100">Rp {{ number_format($rk['dpBaru'], 0, ',', '.') }}</span></span>
        <span class="text-muted dark:text-gray-400">Sama <span class="ml-1 font-medium text-emerald-700 dark:text-emerald-400">{{ $rk['sama'] }}</span></span>
        <span class="text-muted dark:text-gray-400">Beda <span class="ml-1 font-medium text-rose-700 dark:text-rose-300">{{ $rk['beda'] }}</span></span>
        <span class="text-muted dark:text-gray-400">Baru <span class="ml-1 font-medium text-blue-700 dark:text-blue-300">{{ $rk['baru'] }}</span></span>
    </div>

    <div class="overflow-auto border shadow-sm max-h-[60vh] bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900">
        <table class="w-full min-w-full text-sm">
            <thead class="sticky top-0 z-10 text-left text-muted bg-surface-card dark:bg-gray-800 dark:text-gray-300">
                <tr class="text-xs font-semibold tracking-wide uppercase">
                    <th class="px-4 py-2">Supplier</th>
                    <th class="px-3 py-2 text-right">Hutang awal {{ $tahun }}</th>
                    <th class="px-3 py-2 text-right">+ Beli</th>
                    <th class="px-3 py-2 text-right">− Bayar</th>
                    <th class="px-3 py-2 text-right">Hutang awal {{ $tahun + 1 }}</th>
                    <th class="px-3 py-2 text-right border-l border-hairline dark:border-gray-700">DP awal {{ $tahun }}</th>
                    <th class="px-3 py-2 text-right">+ Setor</th>
                    <th class="px-3 py-2 text-right">− Pakai</th>
                    <th class="px-3 py-2 text-right">DP awal {{ $tahun + 1 }}</th>
                    <th class="px-3 py-2 text-center">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y text-body divide-hairline dark:divide-gray-700 dark:text-gray-200">
                @forelse ($this->baris as $row)
                    @continue($hanyaBerubah && $row['status'] === 'sama')
                    <tr wire:key="tb-supp-{{ $row['suppId'] }}" class="hover:bg-surface-soft dark:hover:bg-gray-800/60">
                        <td class="px-4 py-2">
                            <div class="font-medium text-ink dark:text-gray-100">{{ $row['nama'] }}</div>
                            <div class="font-mono text-xs text-muted dark:text-gray-400">{{ $row['suppId'] }}</div>
                        </td>
                        <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['hutangAwal'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['beli'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['bayar'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono font-semibold text-right whitespace-nowrap">
                            {{ number_format($row['hutangBaru'], 0, ',', '.') }}
                            @if ($row['status'] === 'beda' && ! \App\Support\Keuangan\TutupBukuSupplier::sama($row['hutangLama'], $row['hutangBaru']))
                                <div class="text-xs font-normal text-rose-700 dark:text-rose-300">tersimpan {{ number_format($row['hutangLama'], 0, ',', '.') }}</div>
                            @endif
                        </td>
                        <td class="px-3 py-2 font-mono text-right whitespace-nowrap border-l border-hairline dark:border-gray-700">{{ number_format($row['dpAwal'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['setor'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['pakaiDp'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono font-semibold text-right whitespace-nowrap">
                            {{ number_format($row['dpBaru'], 0, ',', '.') }}
                            @if ($row['status'] === 'beda' && ! \App\Support\Keuangan\TutupBukuSupplier::sama($row['dpLama'] ?? 0.0, $row['dpBaru']))
                                <div class="text-xs font-normal text-rose-700 dark:text-rose-300">tersimpan {{ number_format($row['dpLama'] ?? 0, 0, ',', '.') }}</div>
                            @endif
                        </td>
                        <td class="px-3 py-2 text-center">
                            @if ($row['status'] === 'sama')
                                <x-badge variant="success">Sama</x-badge>
                            @elseif ($row['status'] === 'beda')
                                <x-badge variant="danger">Beda</x-badge>
                            @else
                                <x-badge variant="info">Baru</x-badge>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="px-6 py-12 text-center text-muted dark:text-gray-400">Tidak ada supplier.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($konfirmasi)
        <div class="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-gray-900/50" x-data x-init="$nextTick(() => $refs.btnYaSupp?.focus())">
            <div class="w-full max-w-md overflow-hidden border shadow-xl bg-canvas rounded-2xl border-hairline dark:bg-gray-900 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-hairline dark:border-gray-700">
                    <h3 class="text-base font-semibold text-ink dark:text-gray-100">Tutup Buku Hutang Supplier {{ $tahun }}</h3>
                    <p class="mt-0.5 text-sm text-muted dark:text-gray-400">Saldo awal hutang &amp; saldo DP {{ $tahun + 1 }} per supplier akan ditulis.</p>
                </div>
                <dl class="px-5 py-4 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-muted dark:text-gray-400">Baris baru dibuat</dt><dd class="font-medium text-ink dark:text-gray-100">{{ $rk['baru'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted dark:text-gray-400">Baris diperbarui (angka beda)</dt><dd class="font-medium text-rose-700 dark:text-rose-300">{{ $rk['beda'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted dark:text-gray-400">Sudah sesuai (dilewati)</dt><dd class="font-medium text-ink dark:text-gray-100">{{ $rk['sama'] }}</dd></div>
                    @if ($rk['beda'] > 0)
                        <p class="px-3 py-2 text-xs border rounded-lg text-amber-800 bg-amber-50 border-amber-200 dark:text-amber-200 dark:bg-amber-900/20 dark:border-amber-700">
                            Baris yang beda akan DITIMPA dengan angka hitungan sekarang. Angka lama dicatat di log.
                        </p>
                    @endif
                </dl>
                <div class="flex justify-end gap-2 px-5 py-4 border-t border-hairline bg-surface-soft dark:bg-gray-800/50 dark:border-gray-700">
                    <x-secondary-button type="button" wire:click="batalProses">Batal</x-secondary-button>
                    <x-primary-button type="button" wire:click="proses" x-ref="btnYaSupp" wire:loading.attr="disabled" wire:target="proses">
                        <span wire:loading.remove wire:target="proses">Ya, proses</span>
                        <span wire:loading wire:target="proses"><x-loading /> Memproses...</span>
                    </x-primary-button>
                </div>
            </div>
        </div>
    @endif
</div>
