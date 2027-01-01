<?php

/**
 * Tutup Buku — Hutang & saldo DP Supplier PBF → SKTXN_SALDOAWALHUTANGS (sah_value, sah_value_top) tahun T+1.
 * Port sirus-php82 (tanpa non-medis: siklik tidak punya tabel saldo awal hutang non-medis).
 * Rumus = form Oracle tktxn_pros_001 PROSES_HUTANG (App\Support\Keuangan\TutupBukuSupplier).
 * Tampilan: Saldo Awal · masuk · keluar · Saldo Akhir (keputusan user 2026-12-02). Tab ini HANYA menampilkan
 * angka; Proses & Batal satu klik untuk semua buku ada di ⚡tutup-buku (keputusan user 2027-01-01, TutupBukuTahunan).
 * Supplier tanpa saldo & tanpa transaksi disembunyikan dari tabel (tetap ikut diproses).
 */

use App\Support\Keuangan\TutupBukuSupplier;
use App\Support\Keuangan\TutupBukuTahunan;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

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
            ? TutupBukuTahunan::jumlahSaldoBerbeda(TutupBukuTahunan::HUTANG_PBF, $this->tahun, TutupBukuSupplier::barisSaldoAwal($this->saldoSupplierRows, $this->tahun))
            : 0;
    }

    #[Computed]
    public function saldoSupplierRows(): array
    {
        return TutupBukuSupplier::hitungSaldoAwalSupplierBerikutnya($this->tahun);
    }

    /** Baris yang ditampilkan: supplier yang punya saldo atau transaksi. */
    public function saldoSupplierTampilRows(): array
    {
        return array_values(array_filter($this->saldoSupplierRows, fn ($row) => abs($row['hutangAwal']) + abs($row['beli']) + abs($row['bayar'])
            + abs($row['dpAwal']) + abs($row['setor']) + abs($row['pakaiDp']) >= 0.5));
    }

    #[Computed]
    public function ringkasan(): array
    {
        $saldoSupplierRows = collect($this->saldoSupplierRows);

        return [
            'jumlahSupplier' => $saldoSupplierRows->count(),
            'totalHutangAwal' => $saldoSupplierRows->sum('hutangAwal'), 'totalBeli' => $saldoSupplierRows->sum('beli'), 'totalBayar' => $saldoSupplierRows->sum('bayar'), 'totalHutangAkhir' => $saldoSupplierRows->sum('hutangHitung'),
            'totalDpAwal' => $saldoSupplierRows->sum('dpAwal'), 'totalSetor' => $saldoSupplierRows->sum('setor'), 'totalPakaiDp' => $saldoSupplierRows->sum('pakaiDp'), 'totalDpAkhir' => $saldoSupplierRows->sum('dpHitung'),
        ];
    }
};
?>

<div class="space-y-4">
    <x-tutup-buku.catatan-berubah :tahun="$tahun" :jumlah-berbeda="$this->jumlahSaldoBerbeda" />

    @php $ringkasan = $this->ringkasan; $saldoSupplierTampilRows = $this->saldoSupplierTampilRows(); @endphp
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
                @forelse ($saldoSupplierTampilRows as $row)
                    <tr wire:key="tb-supp-{{ $row['suppId'] }}" class="hover:bg-surface-soft dark:hover:bg-gray-800/60">
                        <td class="px-4 py-2">
                            <div class="font-medium text-ink dark:text-gray-100">{{ $row['namaSupplier'] }}</div>
                            <div class="font-mono text-xs text-muted dark:text-gray-400">{{ $row['suppId'] }}</div>
                        </td>
                        <td class="px-3 py-2 font-mono text-right whitespace-nowrap border-l border-hairline dark:border-gray-700">{{ number_format($row['hutangAwal'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['beli'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['bayar'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono font-semibold text-right whitespace-nowrap">{{ number_format($row['hutangHitung'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono text-right whitespace-nowrap border-l border-hairline dark:border-gray-700">{{ number_format($row['dpAwal'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['setor'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono text-right whitespace-nowrap">{{ number_format($row['pakaiDp'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono font-semibold text-right whitespace-nowrap">{{ number_format($row['dpHitung'], 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-6 py-12 text-center text-muted dark:text-gray-400">Tidak ada supplier bersaldo / bertransaksi.</td></tr>
                @endforelse
            </tbody>
            <tfoot class="sticky bottom-0 font-semibold bg-surface-card dark:bg-gray-800">
                <tr>
                    <td class="px-4 py-2 text-ink dark:text-gray-100">Total</td>
                    <td class="px-3 py-2 font-mono text-right border-l border-hairline dark:border-gray-700">{{ number_format($ringkasan['totalHutangAwal'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($ringkasan['totalBeli'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($ringkasan['totalBayar'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($ringkasan['totalHutangAkhir'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right border-l border-hairline dark:border-gray-700">{{ number_format($ringkasan['totalDpAwal'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($ringkasan['totalSetor'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($ringkasan['totalPakaiDp'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($ringkasan['totalDpAkhir'], 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
