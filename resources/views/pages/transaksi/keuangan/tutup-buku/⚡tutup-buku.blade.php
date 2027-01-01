<?php

/**
 * Tutup Buku Tahunan — satu menu, tiga tab (hak keuangan.tutup-buku di Role Control). Port sirus-php82:
 *   - Saldo Akun (Kas & Neraca) → SKTXN_SALDOAWALAKUNS          (⚡tutup-buku-akun)
 *   - Stok                      → SKTXN_SALDOAWALSTOCKS[NON]    (⚡tutup-buku-stok)
 *   - Hutang & DP Supplier PBF  → SKTXN_SALDOAWALHUTANGS        (⚡tutup-buku-supplier)
 * Rumus meniru form Oracle siklik tktxn_pros_001 (lihat kelas App\Support\Keuangan\TutupBuku*).
 * Satu tombol Proses / Batal untuk SEMUA buku sekaligus (TutupBukuTahunan); tab hanya menampilkan angka
 * (keputusan user 2027-01-01, sama dengan sirus). Tahun diketik sekali di atas, berlaku untuk semua tab.
 */

use Livewire\Component;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use App\Support\Keuangan\TutupBukuAkun;
use App\Support\Keuangan\TutupBukuStok;
use App\Support\Keuangan\TutupBukuSupplier;
use App\Support\Keuangan\TutupBukuTahunan;

new class extends Component
{
    public string $tab = 'ringkasan';

    /** Tahun yang ditutup (bawaan: tahun lalu) — menghasilkan saldo awal tahun berikutnya. Diisi server dari tahunTeks. */
    #[Locked]
    public int $tahun = 0;

    /** Isian tahun (teks, bukan dropdown). */
    public string $tahunTeks = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('keuangan.tutup-buku.lihat'), 403, 'Anda tidak memiliki akses ke Tutup Buku.');
        $this->tahun = (int) now()->year - 1;
        $this->tahunTeks = (string) $this->tahun;
    }

    /** Tahun diketik — dipakai bila 4 digit & dalam rentang 2020..tahun ini. */
    public function updatedTahunTeks(): void
    {
        $tahunDiketik = $this->tahunTeks;
        if (preg_match('/^\d{4}$/', $tahunDiketik) && (int) $tahunDiketik >= 2020 && (int) $tahunDiketik <= (int) now()->year) {
            $this->tahun = (int) $tahunDiketik;
            $this->muatUlangRingkasan();
        }
    }

    private function muatUlangRingkasan(): void
    {
        unset($this->jumlahSaldoAwalTahunBerikutnya, $this->jumlahSaldoAwalDuaTahunLagi, $this->ringkasan);
    }

    /** Nama buku => jumlah baris saldo awal T+1. Ada satu baris saja = tahun ini sudah diproses. */
    #[Computed]
    public function jumlahSaldoAwalTahunBerikutnya(): array
    {
        return TutupBukuTahunan::jumlahPerBuku($this->tahun + 1);
    }

    /** Nama buku => jumlah baris saldo awal T+2. Bila ada, tahun ini tidak boleh dibatalkan. */
    #[Computed]
    public function jumlahSaldoAwalDuaTahunLagi(): array
    {
        return TutupBukuTahunan::jumlahPerBuku($this->tahun + 2);
    }

    /** $tahunDikonfirmasi = tahun yang tertulis di dialog. */
    public function proses(int $tahunDikonfirmasi): void
    {
        $this->jalankanTutupBuku('proses', $tahunDikonfirmasi);
    }

    public function batalTutupBuku(int $tahunDikonfirmasi): void
    {
        $this->jalankanTutupBuku('batal', $tahunDikonfirmasi);
    }

    /** $aksiTutupBuku: 'proses' | 'batal'; nilai lain ditolak match, tidak pernah jatuh ke batal. */
    private function jalankanTutupBuku(string $aksiTutupBuku, int $tahunDikonfirmasi): void
    {
        if (! auth()->user()?->can('keuangan.tutup-buku.ubah')) {
            $this->dispatch('toast', type: 'error', message: 'Anda tidak memiliki akses untuk memproses atau membatalkan tutup buku.');

            return;
        }
        // Isian tahun yang baru diketik bisa ikut terkirim bersama klik "Ya" — jangan menjalankan tahun yang tak dikonfirmasi.
        if ($tahunDikonfirmasi !== $this->tahun) {
            $this->dispatch('toast', type: 'warning', message: "Tahun berubah menjadi {$this->tahun}. Tidak ada yang dijalankan, silakan ulangi.");

            return;
        }

        $konteksLog = ['aksi' => $aksiTutupBuku, 'tahun_ditutup' => $this->tahun, 'user' => auth()->user()?->myuser_code];
        set_time_limit(300); // keempat buku dihitung berurutan
        try {
            $jumlahPerBuku = match ($aksiTutupBuku) {
                'proses' => TutupBukuTahunan::proses($this->tahun),
                'batal' => TutupBukuTahunan::batal($this->tahun),
            };
        } catch (\DomainException $e) {
            $this->muatUlangRingkasan();
            $this->dispatch('toast', type: 'warning', message: $e->getMessage());

            return;
        } catch (QueryException $e) {
            Log::warning('Tutup buku tahunan gagal, tidak ada yang berubah', $konteksLog + ['pesan' => $e->getMessage()]);
            $this->dispatch('toast', type: 'error', message: "Tutup buku {$this->tahun} gagal, tidak ada yang berubah: ".$e->getMessage());

            return;
        }

        Log::info('Tutup buku tahunan', $konteksLog + ['baris' => $jumlahPerBuku]);
        $this->muatUlangRingkasan();
        $teksJumlahBaris = number_format(array_sum($jumlahPerBuku), 0, ',', '.');
        $this->dispatch('toast', type: 'success', message: match ($aksiTutupBuku) {
            'proses' => "Tutup buku {$this->tahun} selesai: {$teksJumlahBaris} baris saldo awal ".($this->tahun + 1).' tersimpan.',
            'batal' => "Tutup buku {$this->tahun} dibatalkan: {$teksJumlahBaris} baris saldo awal ".($this->tahun + 1).' dihapus. Betulkan datanya, lalu proses ulang.',
        });
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['ringkasan', 'akun', 'stok', 'supplier'], true)) {
            $this->tab = $tab;
        }
    }

    /**
     * Ringkasan per buku: jumlah baris dan catatan bila ada yang perlu diperiksa dulu (stok minus /
     * neraca tak seimbang) atau datanya berubah sesudah diproses. Hanya membaca (tidak menulis).
     *
     * @return list<array{tab: string, namaBuku: string, keterangan: string, jumlahBaris: int, jumlahBerbeda: int, catatan: string}>
     */
    #[Computed]
    public function ringkasan(): array
    {
        $tahun = $this->tahun;
        $saldoAkunRows = TutupBukuAkun::hitungSaldoAwalAkunBerikutnya($tahun);
        $selisihDebitKredit = collect($saldoAkunRows)->where('sisiDebitKredit', 'D')->sum('saldoHitung') - collect($saldoAkunRows)->where('sisiDebitKredit', 'K')->sum('saldoHitung');
        $stokMedisRows = TutupBukuStok::hitungStokAwalBerikutnya(TutupBukuStok::JENIS_MEDIS, $tahun);
        $stokNonMedisRows = TutupBukuStok::hitungStokAwalBerikutnya(TutupBukuStok::JENIS_NON_MEDIS, $tahun);

        return [
            ['tab' => 'akun', 'namaBuku' => 'Saldo Akun (Kas & Neraca)', 'keterangan' => 'kas, piutang, persediaan, uang muka, hutang, modal, laba berjalan',
                'catatan' => abs($selisihDebitKredit) >= 1 ? 'Debit − Kredit belum seimbang: '.number_format($selisihDebitKredit, 0, ',', '.') : '']
                + $this->hitungJumlahBaris(TutupBukuTahunan::AKUN, $tahun, TutupBukuAkun::barisSaldoAwal($saldoAkunRows, $tahun)),
            ['tab' => 'stok', 'namaBuku' => 'Stok Medis', 'keterangan' => 'saldo stok per obat/BMHP', 'catatan' => $this->catatanStokMinus($stokMedisRows)]
                + $this->hitungJumlahBaris(TutupBukuTahunan::STOK_MEDIS, $tahun, TutupBukuStok::barisSaldoAwal(TutupBukuStok::JENIS_MEDIS, $stokMedisRows, $tahun)),
            ['tab' => 'stok', 'namaBuku' => 'Stok Non-Medis', 'keterangan' => 'saldo stok per barang non-medis', 'catatan' => $this->catatanStokMinus($stokNonMedisRows)]
                + $this->hitungJumlahBaris(TutupBukuTahunan::STOK_NON_MEDIS, $tahun, TutupBukuStok::barisSaldoAwal(TutupBukuStok::JENIS_NON_MEDIS, $stokNonMedisRows, $tahun)),
            ['tab' => 'supplier', 'namaBuku' => 'Hutang & DP Supplier PBF', 'keterangan' => 'sisa hutang & saldo uang muka (DP) per supplier', 'catatan' => '']
                + $this->hitungJumlahBaris(TutupBukuTahunan::HUTANG_PBF, $tahun, TutupBukuSupplier::barisSaldoAwal(TutupBukuSupplier::hitungSaldoAwalSupplierBerikutnya($tahun), $tahun)),
        ];
    }

    /** @return array{jumlahBaris: int, jumlahBerbeda: int} */
    private function hitungJumlahBaris(string $namaBuku, int $tahun, array $saldoAwalRows): array
    {
        return [
            'jumlahBaris' => count($saldoAwalRows),
            'jumlahBerbeda' => array_sum($this->jumlahSaldoAwalTahunBerikutnya) > 0 ? TutupBukuTahunan::jumlahSaldoBerbeda($namaBuku, $tahun, $saldoAwalRows) : 0,
        ];
    }

    private function catatanStokMinus(array $stokProdukRows): string
    {
        $jumlahStokMinus = count(array_filter($stokProdukRows, fn ($row) => $row['stokGudangHitung'] < 0));

        return $jumlahStokMinus > 0 ? "{$jumlahStokMinus} produk saldo akhirnya minus" : '';
    }
};
?>

<div>
    <x-page-title title="Tutup Buku Tahunan"
        subtitle="Saldo awal tahun berikutnya — akun (Kas & Neraca), stok, dan hutang supplier PBF" />

    <div class="px-6 pt-2 pb-6 space-y-4 bg-surface-soft dark:bg-gray-800 min-h-[calc(100vh-5rem)]">
        @php
            $jumlahSaldoAwalTahunBerikutnya = $this->jumlahSaldoAwalTahunBerikutnya;
            $sudahDiproses = array_sum($jumlahSaldoAwalTahunBerikutnya) > 0;
            $bukuKosong = implode(', ', array_keys($jumlahSaldoAwalTahunBerikutnya, 0, true));
            $alasanTolakBatal = $sudahDiproses ? TutupBukuTahunan::alasanTolakBatal($tahun, $jumlahSaldoAwalTahunBerikutnya, $this->jumlahSaldoAwalDuaTahunLagi) : null;
            $pesanBatal = number_format(array_sum($jumlahSaldoAwalTahunBerikutnya), 0, ',', '.') . ' baris saldo awal ' . ($tahun + 1)
                . ' di SEMUA buku akan dihapus: ' . implode(', ', array_keys($jumlahSaldoAwalTahunBerikutnya)) . '. Koreksi manual ikut terhapus, termasuk Edit Saldo di Saldo Kas.'
                . ' Transaksi tidak disentuh. HPP stok medis ikut terhapus; proses ulang memakai harga beli master terbaru, jadi HPP ' . ($tahun + 1)
                . ' bisa berubah. Segera proses ulang: sampai itu dilakukan, kas, neraca, dan stok ' . ($tahun + 1)
                . ' berjalan tanpa saldo awal, jadi jangan Opname Kas atau Stock Opname dulu.';
            $pesanProses = 'Saldo akhir ' . $tahun . ' menjadi saldo awal ' . ($tahun + 1) . ' untuk semua buku sekaligus: ' . implode(', ', array_keys($jumlahSaldoAwalTahunBerikutnya))
                . '. HPP stok medis memakai harga beli master saat ini. Proses memakan waktu beberapa saat.';
        @endphp

        {{-- Satu status & satu tombol untuk semua buku --}}
        <div class="flex flex-wrap items-center gap-6 px-5 py-4 border shadow-sm rounded-2xl {{ $sudahDiproses ? 'bg-emerald-50 border-emerald-200 dark:bg-emerald-900/20 dark:border-emerald-700' : 'bg-canvas border-hairline dark:bg-gray-900 dark:border-gray-700' }}">
            <div class="w-36 shrink-0">
                <x-input-label value="Tahun yang ditutup" />
                <x-text-input type="text" inputmode="numeric" maxlength="4" wire:model.live.debounce.600ms="tahunTeks" class="w-full mt-1 font-mono text-center" />
            </div>
            <div class="flex-1 min-w-0 text-sm text-body dark:text-gray-300">
                @if ($sudahDiproses)
                    <div class="text-2xl font-semibold text-emerald-800 dark:text-emerald-300">Sudah diproses</div>
                    <div>Saldo awal {{ $tahun + 1 }} tersimpan: @foreach ($jumlahSaldoAwalTahunBerikutnya as $namaBuku => $jumlahBaris){{ $loop->first ? '' : ' · ' }}{{ $namaBuku }} {{ number_format($jumlahBaris, 0, ',', '.') }}@endforeach baris.</div>
                    @if ($bukuKosong !== '')
                        <div class="mt-1 font-medium text-amber-800 dark:text-amber-200">Masih kosong: {{ $bukuKosong }}. Bila seharusnya berisi, Batal lalu Proses ulang.</div>
                    @endif
                    @if ($alasanTolakBatal)
                        <div class="mt-1">{{ $alasanTolakBatal }}</div>
                    @endif
                @else
                    <div class="text-2xl font-semibold text-ink dark:text-gray-100">Belum diproses</div>
                    <div>Satu kali Proses menulis saldo awal {{ $tahun + 1 }} untuk {{ implode(', ', array_keys($jumlahSaldoAwalTahunBerikutnya)) }}.</div>
                @endif
                <span wire:loading wire:target="tahunTeks" class="text-muted"><x-loading /> Menghitung...</span>
            </div>
            @can('keuangan.tutup-buku.ubah')
                {{-- wire:key wajib beda per keadaan & tahun: tanpa itu Alpine memakai aksi tombol lama (Batal menjalankan Proses). --}}
                @if ($sudahDiproses)
                    <div wire:key="tutup-buku-batal-{{ $tahun }}">
                        <x-confirm-button variant="danger" action="batalTutupBuku({{ $tahun }})" :disabled="$alasanTolakBatal !== null"
                            :title="'Batal Tutup Buku ' . $tahun" :message="$pesanBatal" confirmText="Ya, hapus saldo awal" cancelText="Tidak jadi">
                            Batal Tutup Buku {{ $tahun }}
                        </x-confirm-button>
                    </div>
                @else
                    <div wire:key="tutup-buku-proses-{{ $tahun }}">
                        <x-confirm-button variant="primary" action="proses({{ $tahun }})" :title="'Proses Tutup Buku ' . $tahun" :message="$pesanProses"
                            confirmText="Ya, proses" cancelText="Tidak jadi">
                            Proses Tutup Buku {{ $tahun }}
                        </x-confirm-button>
                    </div>
                @endif
            @endcan
        </div>

        @if ($tahun >= (int) now()->year)
            <div class="px-4 py-2 text-sm border rounded-xl text-amber-800 bg-amber-50 border-amber-200 dark:text-amber-200 dark:bg-amber-900/20 dark:border-amber-700">
                Tahun {{ $tahun }} belum berakhir — angka masih akan berubah. Boleh diproses, tetapi setelah 31 Desember harus Batal lalu Proses ulang.
            </div>
        @endif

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
                    <li>Jalankan awal Januari untuk tahun yang baru berakhir. Satu kali <strong>Proses</strong> mencakup Saldo Akun, Stok Medis, Stok Non-Medis, dan Hutang &amp; DP PBF; tab di bawah hanya untuk melihat angkanya.</li>
                    <li>Rumus sama dengan form Oracle "Proses Stock Awal Tahun" (tktxn_pros_001), jadi hasilnya tidak bentrok bila sebagian masih ditutup dari Forms.</li>
                    <li><strong>Saldo Akun</strong>: akun neraca = saldo awal + debit − kredit setahun (akun K: + kredit − debit). Laba (rugi) tahun itu (Σ pendapatan − beban, termasuk HPP) masuk ke akun <strong>LABA BERJALAN</strong> (konfigurasi akun no. 10), sama seperti view neraca Forms.</li>
                    <li><strong>Stok</strong>: semua produk master, saldo awal + masuk − keluar kartu stok gudang setahun. Saldo akhir <strong>minus</strong> berarti ada barang keluar tanpa penerimaan tercatat — betulkan penerimaan atau lakukan stock opname dulu.</li>
                    <li><strong>Hutang</strong>: saldo awal + total nota penerimaan − pembayaran hutang setahun, per supplier. Ikut disimpan <strong>saldo DP</strong>: DP awal + setor − dipakai bayar (opname DP dihitung terpisah), supaya saldo DP tahun depan tidak menghitung ulang semua tahun.</li>
                    <li>Tiap tab menampilkan <strong>Saldo Awal · Masuk/Debit · Keluar/Kredit · Saldo Akhir</strong>. <strong>Proses</strong> memindahkan semua saldo akhir menjadi saldo awal tahun berikutnya; bila satu bagian gagal, tidak ada yang ditulis. Ditolak bila saldo awal itu sudah ada, termasuk yang diisi manual lewat Saldo Kas.</li>
                    <li><strong>Ada yang salah?</strong> Tekan <strong>Batal Tutup Buku</strong> (saldo awal tahun berikutnya di <strong>semua</strong> bagian dihapus, koreksi manual ikut hilang, isinya dicatat di log; transaksi tidak disentuh), betulkan transaksinya, lalu <strong>Proses</strong> ulang. Bila tahun sesudahnya sudah diproses, batalkan tahun itu dulu.</li>
                    <li>Catatan: jurnal web memuat pembayaran hutang non-medis yang tidak ada di Forms, sehingga saldo akun hasil web bisa berbeda dari Forms sebesar transaksi itu.</li>
                </ul>
            </div>
        </div>

        @if ($tab === 'ringkasan')
            {{-- Apa saja yang dipindahkan saldo akhir → saldo awal (hanya membaca) --}}
            <div class="overflow-x-auto border bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                <table class="ds-table">
                    <thead>
                        <tr>
                            <th>Yang dipindahkan</th>
                            <th class="text-right">Jumlah</th>
                            <th>Catatan</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->ringkasan as $row)
                            <tr wire:key="tb-ringkasan-{{ $loop->index }}">
                                <td>
                                    <div class="font-medium text-ink dark:text-gray-100">{{ $row['namaBuku'] }}</div>
                                    <div class="text-xs text-muted dark:text-gray-400">{{ $row['keterangan'] }}</div>
                                </td>
                                <td class="font-mono text-right">{{ number_format($row['jumlahBaris'], 0, ',', '.') }}</td>
                                <td>
                                    @if ($row['jumlahBaris'] === 0)
                                        <x-badge variant="gray">Tidak ada data</x-badge>
                                    @elseif ($row['jumlahBerbeda'] > 0)
                                        <x-badge variant="warning">Data berubah — Batal lalu Proses ulang</x-badge>
                                    @elseif ($row['catatan'] !== '')
                                        <x-badge variant="danger">Periksa dulu — {{ $row['catatan'] }}</x-badge>
                                    @else
                                        <span class="text-xs text-muted dark:text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="text-right">
                                    <x-secondary-button wire:click="setTab('{{ $row['tab'] }}')" class="!px-3 !py-1.5 !text-xs">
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
            <livewire:pages::transaksi.keuangan.tutup-buku.tutup-buku-akun :tahun="$tahun" :sudah-diproses="$sudahDiproses"
                wire:key="tb-akun-{{ $tahun }}-{{ $sudahDiproses ? 'sudah' : 'belum' }}" />
        @elseif ($tab === 'stok')
            <livewire:pages::transaksi.keuangan.tutup-buku.tutup-buku-stok :tahun="$tahun" :sudah-diproses="$sudahDiproses"
                wire:key="tb-stok-{{ $tahun }}-{{ $sudahDiproses ? 'sudah' : 'belum' }}" />
        @else
            <livewire:pages::transaksi.keuangan.tutup-buku.tutup-buku-supplier :tahun="$tahun" :sudah-diproses="$sudahDiproses"
                wire:key="tb-supplier-{{ $tahun }}-{{ $sudahDiproses ? 'sudah' : 'belum' }}" />
        @endif
    </div>
</div>
