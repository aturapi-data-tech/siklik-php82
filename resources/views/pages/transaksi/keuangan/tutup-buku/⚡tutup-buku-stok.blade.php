<?php

/**
 * Tutup Buku — Saldo Stok gudang (medis & non-medis) → SKTXN_SALDOAWALSTOCKS[NON] T+1. Port sirus-php82.
 * Rumus = form Oracle tktxn_pros_001 (App\Support\Keuangan\TutupBukuStok): saldo awal + masuk − keluar setahun,
 * semua produk master; HPP = harga beli master saat diproses.
 * Tampilan: Saldo Awal · Masuk (D) · Keluar (K) · Saldo Akhir (keputusan user 2026-12-02). Satu status per tahun & jenis,
 * Proses sekali untuk semua produk, salah → Batal lalu Proses ulang (keputusan user 2027-01-01, lihat TutupBukuTahunan).
 * Produk tanpa saldo & tanpa mutasi disembunyikan dari tabel (tetap ikut diproses), maks. 500 baris tampil.
 */

use Livewire\Component;
use Livewire\Attributes\Computed;
use App\Http\Traits\Concerns\WithTutupBukuTahunanTrait;
use App\Support\Keuangan\TutupBukuStok;
use App\Support\Keuangan\TutupBukuTahunan;

new class extends Component
{
    use WithTutupBukuTahunanTrait;

    private const MAKS_BARIS = 500;

    public string $jenis = TutupBukuStok::JENIS_MEDIS;
    public string $cari = '';

    public function updatedJenis(): void
    {
        $this->jenis = $this->jenis === TutupBukuStok::JENIS_NON_MEDIS ? TutupBukuStok::JENIS_NON_MEDIS : TutupBukuStok::JENIS_MEDIS;
        $this->segarkan();
    }

    protected function jenisTutupBuku(): string
    {
        return $this->jenis === TutupBukuStok::JENIS_NON_MEDIS ? TutupBukuTahunan::STOK_NON_MEDIS : TutupBukuTahunan::STOK_MEDIS;
    }

    protected function barisSaldoAwal(): array
    {
        return TutupBukuStok::barisSaldoAwal($this->jenis, $this->semua, $this->tahun);
    }

    protected function bersihkanHitungan(): void
    {
        unset($this->semua, $this->total);
    }

    #[Computed]
    public function semua(): array
    {
        return TutupBukuStok::pratinjau($this->jenis, $this->tahun);
    }

    #[Computed]
    public function total(): array
    {
        $b = collect($this->semua);

        return [
            'produk' => $b->count(),
            'awal' => $b->sum('whAwal'),
            'masuk' => $b->sum('masuk'),
            'keluar' => $b->sum('keluar'),
            'akhir' => $b->sum('whBaru'),
            'minus' => $b->where('whBaru', '<', 0)->count(),
        ];
    }

    /** Baris yang ditampilkan: punya saldo/mutasi, cocok pencarian, maks. 500 — proses tetap memakai semua produk. */
    public function tampil(): array
    {
        $cari = mb_strtoupper(trim($this->cari));

        return collect($this->semua)
            ->filter(fn ($r) => abs($r['whAwal']) > 0 || abs($r['masuk']) > 0 || abs($r['keluar']) > 0)
            ->when($cari !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtoupper($r['nama']), $cari) || str_contains(mb_strtoupper($r['productId']), $cari)))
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
        <div class="w-36 shrink-0">
            <x-input-label value="Tahun yang ditutup" />
            <x-text-input type="text" inputmode="numeric" maxlength="4" wire:model.live.debounce.600ms="tahunTeks" class="mt-1 font-mono text-center" />
        </div>
        <div class="pb-2 text-sm text-muted dark:text-gray-400">→ saldo awal stok <strong class="text-ink dark:text-gray-100">{{ $tahun + 1 }}</strong></div>
        <div class="w-56 shrink-0">
            <x-input-label value="Cari produk" />
            <x-text-input type="text" wire:model.live.debounce.400ms="cari" placeholder="Nama / kode..." class="mt-1 text-sm" />
        </div>
    </div>

    <x-tutup-buku.status :tahun="$tahun" :status="$this->statusTutupBuku" :jumlah-berubah="$this->jumlahBerubah" />

    @if ($tahun >= (int) now()->year)
        <div class="px-4 py-2 text-sm border rounded-xl text-amber-800 bg-amber-50 border-amber-200 dark:text-amber-200 dark:bg-amber-900/20 dark:border-amber-700">
            Tahun {{ $tahun }} belum berakhir — angka masih akan berubah. Sebaiknya diproses awal Januari; bila diproses sekarang, Batal lalu proses ulang setelah 31 Desember.
        </div>
    @endif

    @php $tot = $this->total; $tampil = $this->tampil(); @endphp
    @if ($tot['minus'] > 0)
        <div class="px-4 py-2 text-sm border rounded-xl text-rose-800 bg-rose-50 border-rose-200 dark:text-rose-200 dark:bg-rose-900/20 dark:border-rose-700">
            {{ $tot['minus'] }} produk saldo akhirnya <strong>minus</strong> — ada barang keluar tanpa penerimaan tercatat. Periksa penerimaannya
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
                @forelse ($tampil as $row)
                    <tr wire:key="tb-stok-{{ $row['productId'] }}" class="hover:bg-surface-soft dark:hover:bg-gray-800/60">
                        <td class="px-4 py-2">
                            <div class="text-ink dark:text-gray-100">{{ $row['nama'] }}</div>
                            <div class="font-mono text-xs text-muted dark:text-gray-400">{{ $row['productId'] }}{{ $row['aktif'] ? '' : ' · nonaktif' }}</div>
                        </td>
                        <td class="px-3 py-2 font-mono text-right">{{ number_format($row['whAwal'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono text-right">{{ number_format($row['masuk'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono text-right">{{ number_format($row['keluar'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 font-mono font-semibold text-right">
                            <span class="{{ $row['whBaru'] < 0 ? 'text-rose-700 dark:text-rose-300' : '' }}">{{ number_format($row['whBaru'], 0, ',', '.') }}</span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-6 py-12 text-center text-muted dark:text-gray-400">Tidak ada produk bersaldo / bermutasi.</td></tr>
                @endforelse
            </tbody>
            <tfoot class="sticky bottom-0 font-semibold bg-surface-card dark:bg-gray-800">
                <tr>
                    <td class="px-4 py-2 text-ink dark:text-gray-100">Total {{ number_format($tot['produk'], 0, ',', '.') }} produk</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($tot['awal'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($tot['masuk'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($tot['keluar'], 0, ',', '.') }}</td>
                    <td class="px-3 py-2 font-mono text-right">{{ number_format($tot['akhir'], 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
        @if (count($tampil) >= 500)
            <div class="px-4 py-2 text-xs text-muted dark:text-gray-400">Ditampilkan 500 baris pertama — pakai pencarian untuk produk lain. Proses tetap mencakup semua produk.</div>
        @endif
    </div>

    <x-tutup-buku.konfirmasi :konfirmasi="$konfirmasi" :judul="$jenis === 'medis' ? 'Stok Medis' : 'Stok Non-Medis'" :tahun="$tahun" :jumlah-proses="$tot['produk']"
        :jumlah-batal="$this->statusTutupBuku['jumlah']">
        <x-slot:catatanBatal>
            <p>Sampai diproses ulang, Kartu Stock{{ $jenis === 'medis' ? ' dan stok tersedia di administrasi obat' : '' }} {{ $tahun + 1 }}
                berjalan tanpa saldo awal — <strong>jangan Stock Opname</strong> dulu.</p>
            @if ($jenis === 'medis')
                <p>Harga HPP per barang ikut terhapus. Proses ulang memakai <strong>harga beli master terbaru</strong>, bukan harga
                    saat proses pertama — HPP {{ $tahun + 1 }} bisa berbeda.</p>
            @endif
        </x-slot:catatanBatal>
    </x-tutup-buku.konfirmasi>
</div>
