<?php

/**
 * Tutup Buku — Hutang & saldo DP Supplier PBF → SKTXN_SALDOAWALHUTANGS (sah_value, sah_value_top) tahun T+1.
 * Port sirus-php82 (tanpa non-medis: siklik tidak punya tabel saldo awal hutang non-medis).
 * Rumus = form Oracle tktxn_pros_001 PROSES_HUTANG (App\Support\Keuangan\TutupBukuSupplier).
 * Tampilan disederhanakan (keputusan user 2026-12-02): Saldo Awal · masuk · keluar · Saldo Akhir; Proses selalu
 * menulis saldo akhir sebagai saldo awal tahun berikutnya (angka lama dicatat di log). Supplier tanpa saldo &
 * tanpa transaksi disembunyikan dari tabel (tetap ikut diproses).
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

    /** Isian tahun (teks, bukan dropdown). */
    public string $tahunTeks = '';

    public bool $konfirmasi = false;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('keuangan.tutup-buku.lihat'), 403, 'Anda tidak memiliki akses ke Tutup Buku.');
        $this->tahun = (int) Carbon::now()->year - 1;
        $this->tahunTeks = (string) $this->tahun;
    }

    /** Tahun diketik — dipakai bila 4 digit & dalam rentang 2020..tahun ini. */
    public function updatedTahunTeks(): void
    {
        if (preg_match('/^\d{4}$/', $this->tahunTeks) && (int) $this->tahunTeks >= 2020 && (int) $this->tahunTeks <= (int) Carbon::now()->year) {
            $this->tahun = (int) $this->tahunTeks;
            $this->konfirmasi = false;
            unset($this->baris, $this->total);
        }
    }

    #[Computed]
    public function baris(): array
    {
        return TutupBukuSupplier::pratinjau($this->tahun);
    }

    /** Baris yang ditampilkan: supplier yang punya saldo atau transaksi. */
    public function tampil(): array
    {
        return array_values(array_filter($this->baris, fn ($r) => abs($r['hutangAwal']) + abs($r['beli']) + abs($r['bayar'])
            + abs($r['dpAwal']) + abs($r['setor']) + abs($r['pakaiDp']) >= 0.5));
    }

    #[Computed]
    public function total(): array
    {
        $b = collect($this->baris);

        return [
            'supplier' => $b->count(),
            'hutangAwal' => $b->sum('hutangAwal'), 'beli' => $b->sum('beli'), 'bayar' => $b->sum('bayar'), 'hutangBaru' => $b->sum('hutangBaru'),
            'dpAwal' => $b->sum('dpAwal'), 'setor' => $b->sum('setor'), 'pakaiDp' => $b->sum('pakaiDp'), 'dpBaru' => $b->sum('dpBaru'),
        ];
    }

    public function siapkanProses(): void
    {
        if (! auth()->user()?->can('keuangan.tutup-buku.ubah')) {
            $this->dispatch('toast', type: 'error', message: 'Anda tidak memiliki akses untuk memproses tutup buku.');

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
        unset($this->baris, $this->total);
        $this->dispatch('toast', type: 'success', message: "Saldo akhir {$this->tahun} sudah menjadi saldo awal hutang & DP {$hasil['tahunBaru']}.");
    }
};
?>

<div class="space-y-4">
    <div class="flex flex-wrap items-end gap-4 p-4 border shadow-sm bg-canvas border-hairline rounded-2xl dark:bg-gray-900 dark:border-gray-700">
        <div class="w-36 shrink-0">
            <x-input-label value="Tahun yang ditutup" />
            <x-text-input type="text" inputmode="numeric" maxlength="4" wire:model.live.debounce.600ms="tahunTeks" class="mt-1 font-mono text-center" />
        </div>
        <div class="pb-2 text-sm text-muted dark:text-gray-400">→ saldo awal hutang &amp; DP <strong class="text-ink dark:text-gray-100">{{ $tahun + 1 }}</strong></div>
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

    @php $tot = $this->total; $tampil = $this->tampil(); @endphp
    <div class="overflow-auto border shadow-sm max-h-[60vh] bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900">
        <table class="w-full min-w-full text-sm">
            <thead class="sticky top-0 z-10 text-left text-muted bg-surface-card dark:bg-gray-800 dark:text-gray-300">
                <tr class="text-xs font-semibold tracking-wide uppercase">
                    <th rowspan="2" class="px-4 py-2 align-bottom">Supplier</th>
                    <th colspan="4" class="px-3 py-2 text-center border-l border-hairline dark:border-gray-700">Hutang</th>
                    <th colspan="4" class="px-3 py-2 text-center border-l border-hairline dark:border-gray-700">Uang Muka (DP)</th>
                </tr>
                <tr class="text-xs font-semibold tracking-wide uppercase">
                    <th class="px-3 py-2 text-right border-l border-hairline dark:border-gray-700">Saldo Awal</th>
                    <th class="px-3 py-2 text-right">+ Beli</th>
                    <th class="px-3 py-2 text-right">− Bayar</th>
                    <th class="px-3 py-2 text-right">Saldo Akhir</th>
                    <th class="px-3 py-2 text-right border-l border-hairline dark:border-gray-700">Saldo Awal</th>
                    <th class="px-3 py-2 text-right">+ Setor</th>
                    <th class="px-3 py-2 text-right">− Pakai</th>
                    <th class="px-3 py-2 text-right">Saldo Akhir</th>
                </tr>
            </thead>
            <tbody class="divide-y text-body divide-hairline dark:divide-gray-700 dark:text-gray-200">
                @forelse ($tampil as $row)
                    <tr wire:key="tb-supp-{{ $row['suppId'] }}" class="hover:bg-surface-soft dark:hover:bg-gray-800/60">
                        <td class="px-4 py-2">
                            <div class="font-medium text-ink dark:text-gray-100">{{ $row['nama'] }}</div>
                            <div class="font-mono text-xs text-muted dark:text-gray-400">{{ $row['suppId'] }}</div>
                        </td>
                        <td class="px-3 py-2 font-mono text-right whitespace-nowrap border-l border-hairline dark:border-gray-700">{{ number_format($row['hutangAwal'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['beli'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['bayar'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono font-semibold text-right whitespace-nowrap">{{ number_format($row['hutangBaru'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono text-right whitespace-nowrap border-l border-hairline dark:border-gray-700">{{ number_format($row['dpAwal'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['setor'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['pakaiDp'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono font-semibold text-right whitespace-nowrap">{{ number_format($row['dpBaru'], 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-6 py-12 text-center text-muted dark:text-gray-400">Tidak ada supplier bersaldo / bertransaksi.</td></tr>
                @endforelse
            </tbody>
            <tfoot class="sticky bottom-0 font-semibold bg-surface-card dark:bg-gray-800">
                <tr>
                    <td class="px-4 py-2 text-ink dark:text-gray-100">Total</td>
                    <td class="px-3 py-2 font-mono text-right border-l border-hairline dark:border-gray-700">{{ number_format($tot['hutangAwal'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($tot['beli'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($tot['bayar'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($tot['hutangBaru'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right border-l border-hairline dark:border-gray-700">{{ number_format($tot['dpAwal'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($tot['setor'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($tot['pakaiDp'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($tot['dpBaru'], 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

    @if ($konfirmasi)
        <div class="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-gray-900/50" x-data x-init="$nextTick(() => $refs.btnYaSupp?.focus())">
            <div class="w-full max-w-md overflow-hidden border shadow-xl bg-canvas rounded-2xl border-hairline dark:bg-gray-900 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-hairline dark:border-gray-700">
                    <h3 class="text-base font-semibold text-ink dark:text-gray-100">Tutup Buku Hutang &amp; DP Supplier {{ $tahun }}</h3>
                </div>
                <div class="px-5 py-4 space-y-2 text-sm text-body dark:text-gray-300">
                    <p><strong>Saldo akhir hutang &amp; DP {{ $tahun }}</strong> semua supplier ({{ $tot['supplier'] }}) akan menjadi
                        <strong>saldo awal {{ $tahun + 1 }}</strong>.</p>
                    <p class="text-xs text-muted dark:text-gray-400">Saldo awal {{ $tahun + 1 }} yang sudah ada diganti dengan angka ini; angka lama dicatat di log sistem.</p>
                </div>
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
