<?php

/**
 * Tutup Buku Tahunan — satu menu, tiga tab (hak keuangan.tutup-buku di Role Control). Port sirus-php82:
 *   - Saldo Akun (Kas & Neraca) → SKTXN_SALDOAWALAKUNS          (⚡tutup-buku-akun)
 *   - Stok                      → SKTXN_SALDOAWALSTOCKS[NON]    (⚡tutup-buku-stok)
 *   - Hutang & DP Supplier PBF  → SKTXN_SALDOAWALHUTANGS        (⚡tutup-buku-supplier)
 * Rumus meniru form Oracle siklik tktxn_pros_001 (lihat kelas App\Support\Keuangan\TutupBuku*).
 * Tahun hanya Belum / Sudah diproses; salah → Batal lalu Proses ulang (keputusan user 2027-01-01, TutupBukuTahunan).
 */

use Livewire\Component;
use Livewire\Attributes\Computed;
use App\Support\Keuangan\TutupBukuAkun;
use App\Support\Keuangan\TutupBukuStok;
use App\Support\Keuangan\TutupBukuSupplier;
use App\Support\Keuangan\TutupBukuTahunan;

new class extends Component
{
    public string $tab = 'ringkasan';

    /** Tahun yang ditutup untuk tab Ringkasan (bawaan: tahun lalu). */
    public int $tahunRingkasan = 0;

    /** Isian tahun (teks, bukan dropdown). */
    public string $tahunRingkasanTeks = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('keuangan.tutup-buku.lihat'), 403, 'Anda tidak memiliki akses ke Tutup Buku.');
        $this->tahunRingkasan = (int) now()->year - 1;
        $this->tahunRingkasanTeks = (string) $this->tahunRingkasan;
    }

    /** Tahun diketik — dipakai bila 4 digit & dalam rentang 2020..tahun ini. */
    public function updatedTahunRingkasanTeks(): void
    {
        $teks = $this->tahunRingkasanTeks;
        if (preg_match('/^\d{4}$/', $teks) && (int) $teks >= 2020 && (int) $teks <= (int) now()->year) {
            $this->tahunRingkasan = (int) $teks;
            unset($this->ringkasan);
        }
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['ringkasan', 'akun', 'stok', 'supplier'], true)) {
            $this->tab = $tab;
        }
    }

    /**
     * Ringkasan per bagian: status tahun itu, jumlah baris, dan catatan bila ada yang perlu diperiksa dulu (stok minus /
     * neraca tak seimbang) atau datanya berubah sesudah diproses. Hanya membaca (tidak menulis).
     *
     * @return list<array{tab: string, nama: string, isi: string, total: int, sudah: bool, berubah: int, catatan: string}>
     */
    #[Computed]
    public function ringkasan(): array
    {
        $tahun = max(2020, min($this->tahunRingkasan, (int) now()->year));
        $akun = TutupBukuAkun::pratinjau($tahun);
        $selisihDK = collect($akun)->where('dk', 'D')->sum('baru') - collect($akun)->where('dk', 'K')->sum('baru');
        $stokMedis = TutupBukuStok::pratinjau(TutupBukuStok::JENIS_MEDIS, $tahun);
        $stokNonMedis = TutupBukuStok::pratinjau(TutupBukuStok::JENIS_NON_MEDIS, $tahun);

        return [
            ['tab' => 'akun', 'nama' => 'Saldo Akun (Kas & Neraca)', 'isi' => 'kas, piutang, persediaan, uang muka, hutang, modal, laba berjalan',
                'catatan' => abs($selisihDK) >= 1 ? 'Debit − Kredit belum seimbang: '.number_format($selisihDK, 0, ',', '.') : '']
                + $this->keadaan(TutupBukuTahunan::AKUN, $tahun, TutupBukuAkun::barisSaldoAwal($akun, $tahun)),
            ['tab' => 'stok', 'nama' => 'Stok Medis', 'isi' => 'saldo stok per obat/BMHP', 'catatan' => $this->catatanStokMinus($stokMedis)]
                + $this->keadaan(TutupBukuTahunan::STOK_MEDIS, $tahun, TutupBukuStok::barisSaldoAwal(TutupBukuStok::JENIS_MEDIS, $stokMedis, $tahun)),
            ['tab' => 'stok', 'nama' => 'Stok Non-Medis', 'isi' => 'saldo stok per barang non-medis', 'catatan' => $this->catatanStokMinus($stokNonMedis)]
                + $this->keadaan(TutupBukuTahunan::STOK_NON_MEDIS, $tahun, TutupBukuStok::barisSaldoAwal(TutupBukuStok::JENIS_NON_MEDIS, $stokNonMedis, $tahun)),
            ['tab' => 'supplier', 'nama' => 'Hutang & DP Supplier PBF', 'isi' => 'sisa hutang & saldo uang muka (DP) per supplier', 'catatan' => '']
                + $this->keadaan(TutupBukuTahunan::HUTANG_PBF, $tahun, TutupBukuSupplier::barisSaldoAwal(TutupBukuSupplier::pratinjau($tahun), $tahun)),
        ];
    }

    /** @return array{total: int, sudah: bool, berubah: int} */
    private function keadaan(string $jenis, int $tahun, array $barisSaldoAwal): array
    {
        $sudah = TutupBukuTahunan::status($jenis, $tahun)['sudah'];

        return [
            'total' => count($barisSaldoAwal),
            'sudah' => $sudah,
            'berubah' => $sudah ? TutupBukuTahunan::jumlahBerubah($jenis, $tahun, $barisSaldoAwal) : 0,
        ];
    }

    private function catatanStokMinus(array $pratinjau): string
    {
        $minus = count(array_filter($pratinjau, fn ($produk) => $produk['whBaru'] < 0));

        return $minus > 0 ? "{$minus} produk saldo akhirnya minus" : '';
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
                    <li><strong>Stok</strong>: semua produk master, saldo awal + masuk − keluar kartu stok gudang setahun. Saldo akhir <strong>minus</strong> berarti ada barang keluar tanpa penerimaan tercatat — betulkan penerimaan atau lakukan stock opname dulu.</li>
                    <li><strong>Hutang</strong>: saldo awal + total nota penerimaan − pembayaran hutang setahun, per supplier. Ikut disimpan <strong>saldo DP</strong>: DP awal + setor − dipakai bayar (opname DP dihitung terpisah), supaya saldo DP tahun depan tidak menghitung ulang semua tahun.</li>
                    <li>Tiap tab menampilkan <strong>Saldo Awal · Masuk/Debit · Keluar/Kredit · Saldo Akhir</strong>. <strong>Proses</strong> memindahkan saldo akhir <strong>semua baris sekaligus</strong> menjadi saldo awal tahun berikutnya. Selama saldo awal itu sudah ada, tidak bisa diproses lagi.</li>
                    <li><strong>Ada yang salah?</strong> Tekan <strong>Batal Tutup Buku</strong> (semua saldo awal tahun berikutnya di tab itu dihapus, termasuk koreksi manual; transaksi tidak disentuh), betulkan transaksinya, lalu <strong>Proses</strong> ulang. Bila tahun sesudahnya sudah diproses, batalkan tahun itu dulu.</li>
                    <li>Catatan: jurnal web memuat pembayaran hutang non-medis yang tidak ada di Forms, sehingga saldo akun hasil web bisa berbeda dari Forms sebesar transaksi itu.</li>
                </ul>
            </div>
        </div>

        @if ($tab === 'ringkasan')
            {{-- Apa saja yang dipindahkan saldo akhir → saldo awal, dan mana yang sudah/belum diproses (hanya membaca) --}}
            <div class="flex flex-wrap items-end gap-3">
                <div class="w-36">
                    <x-input-label value="Tahun yang ditutup" />
                    <x-text-input type="text" inputmode="numeric" maxlength="4" wire:model.live.debounce.600ms="tahunRingkasanTeks" class="w-full mt-1 font-mono text-center" />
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
                            <th>Status</th>
                            <th class="text-right">Jumlah</th>
                            <th>Catatan</th>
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
                                <td>
                                    <x-badge :variant="$r['sudah'] ? 'success' : 'gray'">{{ $r['sudah'] ? 'Sudah diproses' : 'Belum diproses' }}</x-badge>
                                </td>
                                <td class="font-mono text-right">{{ number_format($r['total'], 0, ',', '.') }}</td>
                                <td>
                                    @if ($r['total'] === 0)
                                        <x-badge variant="gray">Tidak ada data</x-badge>
                                    @elseif ($r['berubah'] > 0)
                                        <x-badge variant="warning">Data berubah — Batal lalu Proses ulang</x-badge>
                                    @elseif ($r['catatan'] !== '')
                                        <x-badge variant="danger">Periksa dulu — {{ $r['catatan'] }}</x-badge>
                                    @else
                                        <span class="text-xs text-muted dark:text-gray-400">—</span>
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
