<?php

/**
 * Tutup Buku Tahunan — satu menu, tiga tab (hak keuangan.tutup-buku di Role Control). Port sirus-php82:
 *   - Saldo Akun (Kas & Neraca) → SKTXN_SALDOAWALAKUNS          (⚡tutup-buku-akun)
 *   - Stok                      → SKTXN_SALDOAWALSTOCKS[NON]    (⚡tutup-buku-stok)
 *   - Hutang & DP Supplier PBF  → SKTXN_SALDOAWALHUTANGS        (⚡tutup-buku-supplier)
 * Rumus meniru form Oracle siklik tktxn_pros_001 (lihat kelas App\Support\Keuangan\TutupBuku*).
 */

use Livewire\Component;
use Livewire\Attributes\Computed;
use App\Support\Keuangan\TutupBukuAkun;
use App\Support\Keuangan\TutupBukuStok;
use App\Support\Keuangan\TutupBukuSupplier;

new class extends Component
{
    public string $tab = 'ringkasan';

    /** Tahun yang ditutup untuk tab Ringkasan (bawaan: tahun lalu). */
    public int $tahunRingkasan = 0;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('keuangan.tutup-buku.lihat'), 403, 'Anda tidak memiliki akses ke Tutup Buku.');
        $this->tahunRingkasan = (int) now()->year - 1;
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['ringkasan', 'akun', 'stok', 'supplier'], true)) {
            $this->tab = $tab;
        }
    }

    /**
     * Ringkasan semua yang dipindahkan saldo akhir T → saldo awal T+1: jumlah baris Sama / Beda / Baru per bagian.
     * Hanya membaca pratinjau (tidak menulis). Bagian "perlu diproses" bila ada Beda atau Baru.
     *
     * @return list<array{tab: string, nama: string, isi: string, total: int, sama: int, beda: int, baru: int}>
     */
    #[Computed]
    public function ringkasan(): array
    {
        $tahun = max(2020, min($this->tahunRingkasan, (int) now()->year - 1));
        $hitung = fn (array $baris) => [
            'total' => count($baris),
            'sama' => count(array_filter($baris, fn ($b) => $b['status'] === 'sama')),
            'beda' => count(array_filter($baris, fn ($b) => $b['status'] === 'beda')),
            'baru' => count(array_filter($baris, fn ($b) => $b['status'] === 'baru')),
        ];
        // Baris akun tidak membawa status — diturunkan dengan pembanding yang sama dengan tab Saldo Akun.
        $akun = array_map(fn ($b) => ['status' => !$b['ada'] ? 'baru' : (TutupBukuAkun::sama($b['lama'], $b['baru']) ? 'sama' : 'beda')],
            TutupBukuAkun::pratinjau($tahun));

        return [
            ['tab' => 'akun', 'nama' => 'Saldo Akun (Kas & Neraca)', 'isi' => 'kas, piutang, persediaan, uang muka, hutang, modal, laba berjalan'] + $hitung($akun),
            ['tab' => 'stok', 'nama' => 'Stok Medis', 'isi' => 'saldo stok per obat/BMHP'] + $hitung(TutupBukuStok::pratinjau(TutupBukuStok::JENIS_MEDIS, $tahun)),
            ['tab' => 'stok', 'nama' => 'Stok Non-Medis', 'isi' => 'saldo stok per barang non-medis'] + $hitung(TutupBukuStok::pratinjau(TutupBukuStok::JENIS_NON_MEDIS, $tahun)),
            ['tab' => 'supplier', 'nama' => 'Hutang & DP Supplier PBF', 'isi' => 'sisa hutang & saldo uang muka (DP) per supplier'] + $hitung(TutupBukuSupplier::pratinjau($tahun)),
        ];
    }
};
?>

<div>
    <x-page-title title="Tutup Buku Tahunan"
        subtitle="Saldo awal tahun berikutnya — akun (Kas & Neraca), stok, dan hutang supplier PBF" />

    <div class="px-6 pt-2 pb-6 space-y-4 bg-surface-soft dark:bg-gray-800 min-h-[calc(100vh-5rem)]">
        <x-tabs variant="underline" class="flex-wrap">
            <x-tab :active="$tab === 'ringkasan'" color="brand" wire:click="setTab('ringkasan')">Ringkasan</x-tab>
            <x-tab :active="$tab === 'akun'" color="emerald" wire:click="setTab('akun')">Saldo Akun (Kas &amp; Neraca)</x-tab>
            <x-tab :active="$tab === 'stok'" color="blue" wire:click="setTab('stok')">Stok</x-tab>
            <x-tab :active="$tab === 'supplier'" color="purple" wire:click="setTab('supplier')">Hutang & DP Supplier PBF</x-tab>
        </x-tabs>

        <div x-data="{ open: false }" class="overflow-hidden border rounded-2xl bg-blue-50 border-blue-200 dark:bg-blue-900/20 dark:border-blue-700">
            <button type="button" @click="open = !open"
                class="flex items-center justify-between w-full px-3 py-2 text-sm font-semibold text-blue-900 transition-colors hover:bg-blue-100 dark:text-blue-200 dark:hover:bg-blue-900/30">
                <span>Cara Pakai — Tutup Buku Tahunan</span>
                <svg class="w-4 h-4 text-blue-600 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" /></svg>
            </button>
            <div x-show="open" x-collapse class="px-3 pb-3 text-xs text-blue-900 dark:text-blue-200">
                <ul class="ml-4 space-y-1 list-disc">
                    <li>Jalankan awal Januari untuk tahun yang baru berakhir, urutan bebas: Saldo Akun, Stok, Hutang Supplier.</li>
                    <li>Rumus sama dengan form Oracle "Proses Stock Awal Tahun" (tktxn_pros_001), jadi hasilnya tidak bentrok bila sebagian masih ditutup dari Forms.</li>
                    <li><strong>Saldo Akun</strong>: akun neraca = saldo awal + debit − kredit setahun (akun K: + kredit − debit). Laba (rugi) tahun itu (Σ pendapatan − beban, termasuk HPP) masuk ke akun <strong>LABA BERJALAN</strong> (konfigurasi akun no. 10), sama seperti view neraca Forms.</li>
                    <li><strong>Stok</strong>: semua produk master, saldo awal + mutasi kartu stok gudang setahun. HPP baris baru = harga beli master saat diproses; HPP baris yang sudah ada dipertahankan.</li>
                    <li><strong>Hutang</strong>: saldo awal + total nota penerimaan − pembayaran hutang setahun, per supplier. Ikut disimpan <strong>saldo DP</strong>: DP awal + setor − dipakai bayar (opname DP dihitung terpisah), supaya saldo DP tahun depan tidak menghitung ulang semua tahun.</li>
                    <li><strong>Status</strong>: Sama = baris tahun depan sudah sesuai · Beda = sudah ada tapi lain (koreksi manual / transaksi berubah setelah tutup buku) · Baru = belum ada.</li>
                    <li>Default baris <em>Beda</em> TIDAK ditimpa (Saldo Akun &amp; Stok) — nyalakan "Timpa" hanya bila yakin hitungan ulang yang benar. Angka lama dicatat di log.</li>
                    <li>Catatan: jurnal web memuat pembayaran hutang non-medis yang tidak ada di Forms, sehingga saldo akun hasil web bisa berbeda dari Forms sebesar transaksi itu.</li>
                </ul>
            </div>
        </div>

        @if ($tab === 'ringkasan')
            {{-- Apa saja yang dipindahkan saldo akhir → saldo awal, dan mana yang perlu diproses (hanya membaca) --}}
            <div class="flex flex-wrap items-end gap-3">
                <div class="w-36">
                    <x-input-label value="Tahun yang ditutup" />
                    <x-select-input wire:model.live="tahunRingkasan" class="w-full mt-1">
                        @for ($th = (int) now()->year - 1; $th >= 2023; $th--)
                            <option value="{{ $th }}">{{ $th }}</option>
                        @endfor
                    </x-select-input>
                </div>
                <p class="pb-2 text-sm text-muted dark:text-gray-400">
                    → saldo akhir {{ $tahunRingkasan }} dipindahkan menjadi <strong>saldo awal {{ $tahunRingkasan + 1 }}</strong>.
                </p>
            </div>

            <div class="overflow-x-auto border bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                <table class="ds-table">
                    <thead>
                        <tr>
                            <th>Yang dipindahkan</th>
                            <th class="text-right">Baris</th>
                            <th class="text-right">Sama</th>
                            <th class="text-right">Beda</th>
                            <th class="text-right">Baru</th>
                            <th>Status</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->ringkasan as $r)
                            <tr wire:key="tb-ringkasan-{{ $loop->index }}">
                                <td>
                                    <div class="font-medium text-ink dark:text-gray-100">{{ $r['nama'] }}</div>
                                    <div class="text-xs text-muted dark:text-gray-400">{{ $r['isi'] }}</div>
                                </td>
                                <td class="font-mono text-right">{{ $r['total'] }}</td>
                                <td class="font-mono text-right"><span class="text-emerald-700 dark:text-emerald-400">{{ $r['sama'] }}</span></td>
                                <td class="font-mono text-right"><span class="{{ $r['beda'] ? 'text-rose-700 dark:text-rose-300 font-semibold' : '' }}">{{ $r['beda'] }}</span></td>
                                <td class="font-mono text-right"><span class="{{ $r['baru'] ? 'text-blue-700 dark:text-blue-300 font-semibold' : '' }}">{{ $r['baru'] }}</span></td>
                                <td>
                                    @if ($r['total'] === 0)
                                        <x-badge variant="gray">Tidak ada data</x-badge>
                                    @elseif ($r['beda'] > 0)
                                        <x-badge variant="danger">Periksa dulu — ada yang beda</x-badge>
                                    @elseif ($r['baru'] > 0)
                                        <x-badge variant="warning">Perlu diproses</x-badge>
                                    @else
                                        <x-badge variant="success">Sudah sesuai</x-badge>
                                    @endif
                                </td>
                                <td class="text-right">
                                    <x-secondary-button wire:click="setTab('{{ $r['tab'] }}')" class="!px-3 !py-1.5 !text-xs">
                                        <x-ikon nama="lihat" /> Buka
                                    </x-secondary-button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="px-4 py-3 text-sm border rounded-2xl bg-canvas border-hairline text-body dark:bg-gray-900 dark:border-gray-700 dark:text-gray-300">
                <div class="mb-1 font-semibold text-ink dark:text-gray-100">Tidak perlu diproses di sini</div>
                <ul class="ml-5 space-y-0.5 list-disc">
                    <li><strong>Piutang pasien RJ</strong> — dihitung langsung dari kunjungan yang belum lunas, tidak memakai saldo awal.</li>
                    <li><strong>HPP</strong> — tidak dihitung ulang di tutup buku. HPP baru benar setelah <strong>stock opname</strong> dilakukan; sebelum itu
                        gunakan Override HPP manual di Laba Rugi.</li>
                    <li><strong>Piutang pelanggan apotek &amp; hutang non-medis</strong> — belum dipakai di klinik ini.</li>
                </ul>
            </div>
        @elseif ($tab === 'akun')
            <livewire:pages::transaksi.keuangan.tutup-buku.tutup-buku-akun wire:key="tb-akun" />
        @elseif ($tab === 'stok')
            <livewire:pages::transaksi.keuangan.tutup-buku.tutup-buku-stok wire:key="tb-stok" />
        @else
            <livewire:pages::transaksi.keuangan.tutup-buku.tutup-buku-supplier wire:key="tb-supplier" />
        @endif
    </div>
</div>
