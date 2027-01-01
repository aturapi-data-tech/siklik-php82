<?php

/**
 * Tutup Buku — Saldo Stok gudang (medis & non-medis) → SKTXN_SALDOAWALSTOCKS[NON] T+1. Port sirus-php82.
 * Rumus = form Oracle tktxn_pros_001 (App\Support\Keuangan\TutupBukuStok): saldo awal + masuk − keluar setahun,
 * semua produk master; HPP = harga beli master saat diproses.
 * Tampilan: Saldo Awal · Masuk (D) · Keluar (K) · Saldo Akhir (keputusan user 2026-12-02). Tab ini HANYA menampilkan
 * angka; Proses & Batal satu klik untuk semua buku ada di ⚡tutup-buku (keputusan user 2027-01-01, TutupBukuTahunan).
 * Produk tanpa saldo & tanpa mutasi disembunyikan dari tabel (tetap ikut diproses), maks. 500 baris tampil.
 */

use Livewire\Component;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use App\Support\Keuangan\TutupBukuStok;
use App\Support\Keuangan\TutupBukuTahunan;

new class extends Component
{
    /** Tahun yang ditutup, dari halaman induk. */
    #[Locked]
    public int $tahun = 0;

    /** Dari halaman induk: saldo awal T+1 sudah ada → bandingkan dengan hitungan sekarang. */
    #[Locked]
    public bool $sudahDiproses = false;

    private const MAKS_BARIS = 500;

    public string $jenis = TutupBukuStok::JENIS_MEDIS;
    public string $cari = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('keuangan.tutup-buku.lihat'), 403, 'Anda tidak memiliki akses ke Tutup Buku.');
    }

    public function updatedJenis(): void
    {
        $this->jenis = $this->jenis === TutupBukuStok::JENIS_NON_MEDIS ? TutupBukuStok::JENIS_NON_MEDIS : TutupBukuStok::JENIS_MEDIS;
        unset($this->stokProdukRows, $this->ringkasan, $this->jumlahStokBerbeda);
    }

    /** Jumlah baris yang hitungannya sekarang beda dengan saldo awal tersimpan (0 = masih sesuai). */
    #[Computed]
    public function jumlahStokBerbeda(): int
    {
        return $this->sudahDiproses
            ? TutupBukuTahunan::jumlahSaldoBerbeda($this->jenis === TutupBukuStok::JENIS_NON_MEDIS ? TutupBukuTahunan::STOK_NON_MEDIS : TutupBukuTahunan::STOK_MEDIS, $this->tahun,
                TutupBukuStok::barisSaldoAwal($this->jenis, $this->stokProdukRows, $this->tahun))
            : 0;
    }

    #[Computed]
    public function stokProdukRows(): array
    {
        return TutupBukuStok::hitungStokAwalBerikutnya($this->jenis, $this->tahun);
    }

    #[Computed]
    public function ringkasan(): array
    {
        $stokProdukRows = collect($this->stokProdukRows);

        return [
            'jumlahProduk' => $stokProdukRows->count(),
            'totalStokAwal' => $stokProdukRows->sum('stokGudangAwal'),
            'totalMasuk' => $stokProdukRows->sum('masuk'),
            'totalKeluar' => $stokProdukRows->sum('keluar'),
            'totalStokAkhir' => $stokProdukRows->sum('stokGudangHitung'),
            'jumlahStokMinus' => $stokProdukRows->where('stokGudangHitung', '<', 0)->count(),
        ];
    }

    /** Baris yang ditampilkan: punya saldo/mutasi, cocok pencarian, maks. 500 — proses tetap memakai semua produk. */
    public function stokProdukTampilRows(): array
    {
        $kataKunci = mb_strtoupper(trim($this->cari));

        return collect($this->stokProdukRows)
            ->filter(fn ($row) => abs($row['stokGudangAwal']) > 0 || abs($row['masuk']) > 0 || abs($row['keluar']) > 0)
            ->when($kataKunci !== '', fn ($stokProdukRows) => $stokProdukRows->filter(fn ($row) => str_contains(mb_strtoupper($row['namaProduk']), $kataKunci) || str_contains(mb_strtoupper($row['productId']), $kataKunci)))
            ->take(self::MAKS_BARIS)->values()->all();
    }
};
?>

<div class="space-y-4">
    <div class="flex flex-wrap items-end gap-4 p-4 border shadow-sm bg-canvas border-hairline rounded-2xl dark:bg-gray-900 dark:border-gray-700">
        <div>
            <x-input-label value="Jenis" />
            <x-tabs variant="pill" class="mt-1">
                <x-tab :active="$jenis === 'medis'" wire:click="$set('jenis', 'medis')">Medis</x-tab>
                <x-tab :active="$jenis === 'non-medis'" wire:click="$set('jenis', 'non-medis')">Non-Medis</x-tab>
            </x-tabs>
        </div>
        <div class="w-56 shrink-0">
            <x-input-label value="Cari produk" />
            <x-text-input type="text" wire:model.live.debounce.400ms="cari" placeholder="Nama / kode..." class="mt-1 text-sm" />
        </div>
    </div>

    <x-tutup-buku.catatan-berubah :tahun="$tahun" :jumlah-berbeda="$this->jumlahStokBerbeda" />

    @php $ringkasan = $this->ringkasan; $stokProdukTampilRows = $this->stokProdukTampilRows(); @endphp
    @if ($ringkasan['jumlahStokMinus'] > 0)
        <div class="px-4 py-2 text-sm border rounded-xl text-rose-800 bg-rose-50 border-rose-200 dark:text-rose-200 dark:bg-rose-900/20 dark:border-rose-700">
            {{ $ringkasan['jumlahStokMinus'] }} produk saldo akhirnya <strong>minus</strong> — ada barang keluar tanpa penerimaan tercatat. Periksa penerimaannya
            atau lakukan stock opname sebelum diproses.
        </div>
    @endif

    <div class="overflow-auto border shadow-sm max-h-[60vh] bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900">
        <table class="w-full min-w-full text-sm">
            <thead class="sticky top-0 z-10 text-left text-muted bg-surface-card dark:bg-gray-800 dark:text-gray-300">
                <tr class="text-xs font-semibold tracking-wide uppercase">
                    <th class="px-4 py-2">Produk</th>
                    <th class="px-3 py-2 text-right">Saldo Awal {{ $tahun }}</th>
                    <th class="px-3 py-2 text-right">Masuk (D)</th>
                    <th class="px-3 py-2 text-right">Keluar (K)</th>
                    <th class="px-3 py-2 text-right">Saldo Akhir {{ $tahun }}</th>
                </tr>
            </thead>
            <tbody class="divide-y text-body divide-hairline dark:divide-gray-700 dark:text-gray-200">
                @forelse ($stokProdukTampilRows as $row)
                    <tr wire:key="tb-stok-{{ $row['productId'] }}" class="hover:bg-surface-soft dark:hover:bg-gray-800/60">
                        <td class="px-4 py-2">
                            <div class="text-ink dark:text-gray-100">{{ $row['namaProduk'] }}</div>
                            <div class="font-mono text-xs text-muted dark:text-gray-400">{{ $row['productId'] }}{{ $row['aktif'] ? '' : ' · nonaktif' }}</div>
                        </td>
                        <td class="px-3 py-2 font-mono text-right">{{ number_format($row['stokGudangAwal'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono text-right">{{ number_format($row['masuk'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono text-right">{{ number_format($row['keluar'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono font-semibold text-right">
                            <span class="{{ $row['stokGudangHitung'] < 0 ? 'text-rose-700 dark:text-rose-300' : '' }}">{{ number_format($row['stokGudangHitung'], 0, ',', '.') }}</span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-6 py-12 text-center text-muted dark:text-gray-400">Tidak ada produk bersaldo / bermutasi.</td></tr>
                @endforelse
            </tbody>
            <tfoot class="sticky bottom-0 font-semibold bg-surface-card dark:bg-gray-800">
                <tr>
                    <td class="px-4 py-2 text-ink dark:text-gray-100">Total {{ number_format($ringkasan['jumlahProduk'], 0, ',', '.') }} produk</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($ringkasan['totalStokAwal'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($ringkasan['totalMasuk'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($ringkasan['totalKeluar'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($ringkasan['totalStokAkhir'], 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
        @if (count($stokProdukTampilRows) >= 500)
            <div class="px-4 py-2 text-xs text-muted dark:text-gray-400">Ditampilkan 500 baris pertama — pakai pencarian untuk produk lain. Proses tetap mencakup semua produk.</div>
        @endif
    </div>
</div>
