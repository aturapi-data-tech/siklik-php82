<?php

/**
 * Tutup Buku — Saldo Akun (Kas & Neraca) → SKTXN_SALDOAWALAKUNS tahun T+1. Port sirus-php82.
 * Rumus = form Oracle tktxn_pros_001 (App\Support\Keuangan\TutupBukuAkun): akun neraca saldo awal + arus jurnal
 * setahun, laba (rugi) tahun itu masuk akun LABA BERJALAN (conf 10). Dihitung otomatis (± 1 detik) — tanpa tombol
 * Hitung; tahun diketik (bukan dropdown), keputusan user 2026-12-02.
 * Tampilan: Saldo Awal · Debit · Kredit · Saldo Akhir (keputusan user 2026-12-02). Tab ini HANYA menampilkan
 * angka; Proses & Batal satu klik untuk semua buku ada di ⚡tutup-buku (keputusan user 2027-01-01, TutupBukuTahunan).
 */

use Livewire\Component;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use App\Support\Keuangan\TutupBukuAkun;
use App\Support\Keuangan\TutupBukuTahunan;

new class extends Component
{
    /** Tahun yang ditutup, dari halaman induk. */
    #[Locked]
    public int $tahun = 0;

    /** Dari halaman induk: saldo awal T+1 sudah ada → bandingkan dengan hitungan sekarang. */
    #[Locked]
    public bool $sudahDiproses = false;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('keuangan.tutup-buku.lihat'), 403, 'Anda tidak memiliki akses ke Tutup Buku.');
    }

    /** Jumlah baris yang hitungannya sekarang beda dengan saldo awal tersimpan (0 = masih sesuai). */
    #[Computed]
    public function jumlahSaldoBerbeda(): int
    {
        return $this->sudahDiproses
            ? TutupBukuTahunan::jumlahSaldoBerbeda(TutupBukuTahunan::AKUN, $this->tahun, TutupBukuAkun::barisSaldoAwal($this->saldoAkunRows, $this->tahun))
            : 0;
    }

    #[Computed]
    public function saldoAkunRows(): array
    {
        return TutupBukuAkun::hitungSaldoAwalAkunBerikutnya($this->tahun);
    }

    /** Σ akun D − Σ akun K saldo akhir — 0 bila jurnal seimbang. */
    public function selisihDebitKredit(): float
    {
        $saldoAkunRows = collect($this->saldoAkunRows);

        return $saldoAkunRows->where('sisiDebitKredit', 'D')->sum('saldoHitung') - $saldoAkunRows->where('sisiDebitKredit', 'K')->sum('saldoHitung');
    }
};
?>

<div class="space-y-4">
    <x-tutup-buku.catatan-berubah :tahun="$tahun" :jumlah-berbeda="$this->jumlahSaldoBerbeda" />

    @php $saldoAkunRows = $this->saldoAkunRows; @endphp
        @php $selisihDebitKredit = $this->selisihDebitKredit(); @endphp
        @if (abs($selisihDebitKredit) >= 1)
            <div class="px-4 py-2 text-sm border rounded-xl text-rose-800 bg-rose-50 border-rose-200 dark:text-rose-200 dark:bg-rose-900/20 dark:border-rose-700">
                Saldo akhir belum seimbang: Σ akun Debit − Σ akun Kredit = <span class="font-mono">{{ number_format($selisihDebitKredit, 0, ',', '.') }}</span>.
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
                    @foreach ($saldoAkunRows as $row)
                        <tr wire:key="tb-akun-{{ $row['accId'] }}" class="hover:bg-surface-soft dark:hover:bg-gray-800/60">
                            <td class="px-4 py-2">
                                <span class="font-mono text-xs text-muted dark:text-gray-400">{{ $row['accId'] }}</span>
                                <span class="ml-1 text-ink dark:text-gray-100">{{ $row['namaAkun'] }}</span>
                                <span class="ml-1 text-xs text-muted dark:text-gray-400">(saldo normal {{ $row['sisiDebitKredit'] === 'D' ? 'Debit' : 'Kredit' }})</span>
                                @if ($row['akunLaba'])
                                    <div class="text-xs text-violet-700 dark:text-violet-300">+ laba (rugi) tahun {{ $tahun }}: {{ number_format($row['laba'], 0, ',', '.') }}</div>
                                @endif
                            </td>
                            <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['saldoAwal'], 0, ',', '.') }}</td>
                            <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['debit'], 0, ',', '.') }}</td>
                            <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['kredit'], 0, ',', '.') }}</td>
                            <td class="px-3 py-2 font-mono font-semibold text-right whitespace-nowrap">{{ number_format($row['saldoHitung'], 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
</div>
