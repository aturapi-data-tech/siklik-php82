<?php

/**
 * Tutup Buku — Saldo Akun (Kas & Neraca) → SKTXN_SALDOAWALAKUNS tahun T+1. Port sirus-php82.
 * Rumus = form Oracle tktxn_pros_001 (App\Support\Keuangan\TutupBukuAkun): akun neraca saldo awal + arus jurnal
 * setahun, laba (rugi) tahun itu masuk akun LABA BERJALAN (conf 10). Dihitung otomatis (± 1 detik) — tanpa tombol
 * Hitung; tahun diketik (bukan dropdown), keputusan user 2026-12-02.
 * Tampilan disederhanakan (keputusan user 2026-12-02): Saldo Awal · Debit · Kredit · Saldo Akhir; Proses selalu
 * menulis saldo akhir sebagai saldo awal tahun berikutnya (tanpa pilihan timpa / status sama-beda).
 */

use Livewire\Component;
use Livewire\Attributes\Computed;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\QueryException;
use App\Support\Keuangan\TutupBukuAkun;

new class extends Component
{
    public int $tahun = 0;
    /** Isian tahun (teks) — dipakai bila 4 digit & dalam rentang. */
    public string $tahunTeks = '';
    public bool $konfirmasi = false;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('keuangan.tutup-buku.lihat'), 403, 'Anda tidak memiliki akses ke Tutup Buku.');
        $this->tahun = (int) Carbon::now()->year - 1;
        $this->tahunTeks = (string) $this->tahun;
    }

    public function updatedTahunTeks(): void
    {
        if (preg_match('/^\d{4}$/', $this->tahunTeks) && (int) $this->tahunTeks >= 2020 && (int) $this->tahunTeks <= (int) Carbon::now()->year) {
            $this->tahun = (int) $this->tahunTeks;
            $this->konfirmasi = false;
            unset($this->baris);
        }
    }

    #[Computed]
    public function baris(): array
    {
        return TutupBukuAkun::pratinjau($this->tahun);
    }

    /** Σ akun D − Σ akun K saldo akhir — 0 bila jurnal seimbang. */
    public function selisihDK(): float
    {
        $b = collect($this->baris);

        return $b->where('dk', 'D')->sum('baru') - $b->where('dk', 'K')->sum('baru');
    }

    public function siapkanProses(): void
    {
        if (!auth()->user()?->can('keuangan.tutup-buku.ubah')) {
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
        if (!auth()->user()?->can('keuangan.tutup-buku.ubah')) {
            $this->dispatch('toast', type: 'error', message: 'Anda tidak memiliki akses untuk memproses tutup buku.');
            return;
        }

        try {
            // Hitung ulang di server — properti publik tidak dipakai menulis.
            $hasil = TutupBukuAkun::proses($this->tahun);
        } catch (QueryException $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal tutup buku akun: ' . $e->getMessage());
            return;
        }

        Log::info('Tutup buku saldo akun', ['tahun_ditutup' => $this->tahun, 'user' => auth()->user()?->myuser_code] + $hasil);
        unset($this->baris);
        $this->dispatch('toast', type: 'success', message: "Saldo akhir {$this->tahun} sudah menjadi saldo awal akun {$hasil['tahunBaru']}.");
    }
};
?>

<div class="space-y-4">
    {{-- Toolbar --}}
    <div class="flex flex-wrap items-end gap-4 p-4 border shadow-sm bg-canvas border-hairline rounded-2xl dark:bg-gray-900 dark:border-gray-700">
        <div class="w-36 shrink-0">
            <x-input-label value="Tahun yang ditutup" />
            <x-text-input type="text" inputmode="numeric" maxlength="4" wire:model.live.debounce.600ms="tahunTeks" class="mt-1 font-mono text-center" />
        </div>
        <div class="pb-2 text-sm text-muted dark:text-gray-400">→ saldo awal akun <strong class="text-ink dark:text-gray-100">{{ $tahun + 1 }}</strong></div>
        <span wire:loading wire:target="tahunTeks" class="pb-2 text-sm text-muted"><x-loading /> Menghitung jurnal setahun...</span>
        <div class="ml-auto">
            @can('keuangan.tutup-buku.ubah')
            <x-primary-button type="button" wire:click="siapkanProses" class="h-11">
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

    @php $baris = $this->baris; @endphp
        @php $selisihDK = $this->selisihDK(); @endphp
        @if (abs($selisihDK) >= 1)
            <div class="px-4 py-2 text-sm border rounded-xl text-rose-800 bg-rose-50 border-rose-200 dark:text-rose-200 dark:bg-rose-900/20 dark:border-rose-700">
                Saldo akhir belum seimbang: Σ akun Debit − Σ akun Kredit = <span class="font-mono">{{ number_format($selisihDK, 0, ',', '.') }}</span>.
                Biasanya karena saldo awal {{ $tahun }} belum lengkap — periksa dulu sebelum diproses.
            </div>
        @endif

        <div class="overflow-auto border shadow-sm max-h-[60vh] bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900">
            <table class="w-full min-w-full text-sm">
                <thead class="sticky top-0 z-10 text-left text-muted bg-surface-card dark:bg-gray-800 dark:text-gray-300">
                    <tr class="text-xs font-semibold tracking-wide uppercase">
                        <th class="px-4 py-2">Akun</th>
                        <th class="px-3 py-2 text-right">Saldo Awal {{ $tahun }}</th>
                        <th class="px-3 py-2 text-right">Debit (D)</th>
                        <th class="px-3 py-2 text-right">Kredit (K)</th>
                        <th class="px-3 py-2 text-right">Saldo Akhir {{ $tahun }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y text-body divide-hairline dark:divide-gray-700 dark:text-gray-200">
                    @foreach ($baris as $row)
                        <tr wire:key="tb-akun-{{ $row['accId'] }}" class="hover:bg-surface-soft dark:hover:bg-gray-800/60">
                            <td class="px-4 py-2">
                                <span class="font-mono text-xs text-muted dark:text-gray-400">{{ $row['accId'] }}</span>
                                <span class="ml-1 text-ink dark:text-gray-100">{{ $row['nama'] }}</span>
                                <span class="ml-1 text-xs text-muted dark:text-gray-400">(saldo normal {{ $row['dk'] === 'D' ? 'Debit' : 'Kredit' }})</span>
                                @if ($row['akunLaba'])
                                    <div class="text-xs text-violet-700 dark:text-violet-300">+ laba (rugi) tahun {{ $tahun }}: {{ number_format($row['laba'], 0, ',', '.') }}</div>
                                @endif
                            </td>
                            <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['awal'], 0, ',', '.') }}</td>
                            <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['debit'], 0, ',', '.') }}</td>
                            <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['kredit'], 0, ',', '.') }}</td>
                            <td class="px-3 py-2 font-mono font-semibold text-right whitespace-nowrap">{{ number_format($row['baru'], 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

    @if ($konfirmasi)
        <div class="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-gray-900/50" x-data x-init="$nextTick(() => $refs.btnYaAkun?.focus())">
            <div class="w-full max-w-md overflow-hidden border shadow-xl bg-canvas rounded-2xl border-hairline dark:bg-gray-900 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-hairline dark:border-gray-700">
                    <h3 class="text-base font-semibold text-ink dark:text-gray-100">Tutup Buku Saldo Akun {{ $tahun }}</h3>
                </div>
                <div class="px-5 py-4 space-y-2 text-sm text-body dark:text-gray-300">
                    <p><strong>Saldo akhir {{ $tahun }}</strong> semua akun ({{ count($baris) }}) akan menjadi <strong>saldo awal {{ $tahun + 1 }}</strong>.</p>
                    <p class="text-xs text-muted dark:text-gray-400">Saldo awal {{ $tahun + 1 }} yang sudah ada — termasuk yang diisi manual lewat Edit Saldo Awal —
                        diganti dengan angka ini; angka lama dicatat di log sistem. Neraca & Saldo Kas {{ $tahun + 1 }} ikut menyesuaikan.</p>
                </div>
                <div class="flex justify-end gap-2 px-5 py-4 border-t border-hairline bg-surface-soft dark:bg-gray-800/50 dark:border-gray-700">
                    <x-secondary-button type="button" wire:click="batalProses">Batal</x-secondary-button>
                    <x-primary-button type="button" wire:click="proses" x-ref="btnYaAkun" wire:loading.attr="disabled" wire:target="proses">
                        <span wire:loading.remove wire:target="proses">Ya, proses</span>
                        <span wire:loading wire:target="proses"><x-loading /> Memproses...</span>
                    </x-primary-button>
                </div>
            </div>
        </div>
    @endif
</div>
