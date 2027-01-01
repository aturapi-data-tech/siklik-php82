<?php

/**
 * Tutup Buku — Saldo Akun (Kas & Neraca) → SKTXN_SALDOAWALAKUNS tahun T+1. Port sirus-php82.
 * Rumus = form Oracle tktxn_pros_001 (App\Support\Keuangan\TutupBukuAkun): akun neraca saldo awal + arus jurnal
 * setahun, laba (rugi) tahun itu masuk akun LABA BERJALAN (conf 10). Dihitung otomatis (± 1 detik) — tanpa tombol
 * Hitung; tahun diketik (bukan dropdown), keputusan user 2026-12-02.
 * Tampilan: Saldo Awal · Debit · Kredit · Saldo Akhir (keputusan user 2026-12-02). Satu status per tahun, Proses sekali
 * untuk semua akun, salah → Batal lalu Proses ulang (keputusan user 2027-01-01, lihat TutupBukuTahunan).
 */

use Livewire\Component;
use Livewire\Attributes\Computed;
use App\Http\Traits\Concerns\WithTutupBukuTahunanTrait;
use App\Support\Keuangan\TutupBukuAkun;
use App\Support\Keuangan\TutupBukuTahunan;

new class extends Component
{
    use WithTutupBukuTahunanTrait;

    protected function jenisTutupBuku(): string
    {
        return TutupBukuTahunan::AKUN;
    }

    protected function barisSaldoAwal(): array
    {
        return TutupBukuAkun::barisSaldoAwal($this->baris, $this->tahun);
    }

    protected function bersihkanHitungan(): void
    {
        unset($this->baris);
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
    </div>

    <x-tutup-buku.status :tahun="$tahun" :status="$this->statusTutupBuku" :jumlah-berubah="$this->jumlahBerubah" />

    @if ($tahun >= (int) now()->year)
        <div class="px-4 py-2 text-sm border rounded-xl text-amber-800 bg-amber-50 border-amber-200 dark:text-amber-200 dark:bg-amber-900/20 dark:border-amber-700">
            Tahun {{ $tahun }} belum berakhir — angka masih akan berubah. Sebaiknya diproses awal Januari; bila diproses sekarang, Batal lalu proses ulang setelah 31 Desember.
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

    <x-tutup-buku.konfirmasi :konfirmasi="$konfirmasi" judul="Saldo Akun" :tahun="$tahun" :jumlah-proses="count($baris)"
        :jumlah-batal="$this->statusTutupBuku['jumlah']">
        <x-slot:catatanBatal>
            <p>Edit Saldo di Saldo Kas untuk 1 Januari {{ $tahun + 1 }} ikut terhapus. Sampai diproses ulang,
                Neraca, Buku Besar, dan Saldo Kas {{ $tahun + 1 }} berjalan tanpa saldo awal — <strong>jangan Opname Kas</strong> dulu.</p>
        </x-slot:catatanBatal>
    </x-tutup-buku.konfirmasi>
</div>
