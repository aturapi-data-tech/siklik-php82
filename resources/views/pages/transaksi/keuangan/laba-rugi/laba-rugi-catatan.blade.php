{{--
    Panel "Cara pakai" + catatan (partial ⚡laba-rugi).
    Butuh dari @include: $tahun, $rincianHpp, $hppWajar.
    Property komponen ($hppManualAktif) diwarisi otomatis dari view induk.
    Butuh Alpine `caraPakai` dari x-data root halaman.
    Partial TIDAK mewarisi `use` blok atas — semua nilai sudah dihitung di komponen.

    Catatan developer (tidak ditampilkan ke pengguna sejak 2026-12-02):
    - Tanda pos mengikuti dk_status GRUP akun baris template (Pendapatan = K − D, Beban = D − K),
      bukan acc_dk_status master yang sering kosong.
    - Sumber: App\Support\Keuangan\Jurnal (tabel transaksi langsung, tanpa view). Susunan pos: template L1
      di skacc_temlabarugineracadtls + skacc_temaccountes; nama akun Jurnal::namaAkun.
    - Jurnal dipanggil denganHpp = false: cabang semu HPP 1 Desember memicu ORA-01790 (binding numerik
      oci8); HPP dihitung terpisah lewat App\Support\Keuangan\Hpp.
--}}
<div class="mb-4">
    <div class="p-4 border rounded-lg border-amber-300 bg-amber-50 dark:bg-amber-900/20 dark:border-amber-700">
        <div class="flex items-start gap-3">
            <span class="text-xl leading-none">⚠️</span>
            <div class="flex-1 text-sm text-amber-900 dark:text-amber-100">
                <p class="font-semibold">Periksa dulu sebelum dipakai sebagai laporan resmi.</p>
                <ul class="mt-2 ml-5 space-y-0.5 text-xs list-disc">
                    @if (! ($hppOtomatis ?? false))
                        <li class="font-semibold">
                            HPP (harga pokok penjualan) <u>tidak dihitung otomatis</u> sampai stock opname dilakukan rutin —
                            nilai stok akhir belum bisa dipercaya. Isi HPP lewat <em>Override HPP manual</em>; tanpa itu laba
                            di layar ini belum dikurangi HPP.
                        </li>
                    @else
                    <li>
                        <strong>HPP (harga pokok penjualan) dihitung per tahun</strong>, dari stok awal + pembelian −
                        stok akhir. Kolom Bulan Ini maupun YTD memakai HPP tahun {{ $tahun }}
                        = <span class="font-mono">Rp {{ number_format($hppWajar ? $rincianHpp['hpp'] : 0, 0, ',', '.') }}</span>.
                    </li>
                    @endif
                    @if (($hppOtomatis ?? false) && ! $hppWajar)
                        <li class="font-semibold text-rose-700 dark:text-rose-300">
                            HPP {{ $tahun }} terhitung minus
                            (<span class="font-mono">Rp {{ number_format($rincianHpp['hpp'], 0, ',', '.') }}</span>)
                            karena nilai stok akhir terlalu besar — biasanya stock opname belum rutin atau saldo awal
                            persediaan belum lengkap. Laporan memakai HPP 0; isi angka yang benar lewat
                            <em>Override HPP manual</em> sebelum labanya dipakai.
                        </li>
                    @endif
                    <li>
                        <strong>Override HPP manual</strong> (di bawah pilihan periode) dipakai bila HPP otomatis tidak
                        masuk akal
                        @if ($hppManualAktif)
                            <span class="px-1 rounded bg-amber-200 text-amber-900">sedang aktif</span>
                        @endif
                        — angkanya hanya berlaku di layar ini, tidak disimpan.
                    </li>
                </ul>

                <button type="button" x-on:click="caraPakai = !caraPakai"
                    class="mt-2 text-xs font-semibold underline text-amber-900 dark:text-amber-100">
                    <span x-text="caraPakai ? 'Sembunyikan cara pakai' : 'Cara pakai laporan ini'"></span>
                </button>

                <div x-show="caraPakai" x-cloak class="p-3 mt-2 text-xs bg-white border rounded border-amber-200 dark:bg-gray-900 dark:border-amber-800">
                    <ol class="ml-4 space-y-1 list-decimal">
                        <li>Pilih periode dengan tombol ◀ ▶ atau ketik <span class="font-mono">bulan/tahun</span>.
                            <strong>Bulan Ini</strong> = tanggal 1 s/d akhir bulan; <strong>YTD</strong> = 1 Januari
                            s/d akhir bulan yang sama.</li>
                        <li>Centang <strong>Tampilkan akun</strong> untuk melihat akun penyusun tiap pos.</li>
                        <li>HPP: nyalakan <strong>Override HPP manual</strong> lalu isi HPP Bulan Ini &amp; YTD — laba kotor dan
                            laba bersih langsung memakai angka itu (tidak disimpan).</li>
                        <li>Cocokkan PENJUALAN dengan Buku Besar akun yang sama. Kalau sudah cocok, selisih laba
                            berasal dari HPP atau dari biaya.</li>
                        <li>Laba kotor = pendapatan − HPP; laba bersih = laba kotor − biaya.</li>
                    </ol>
                    @if ($hppOtomatis ?? false)
                    <p class="mt-2">
                        HPP {{ $tahun }}: stok awal
                        <span class="font-mono">{{ number_format($rincianHpp['saldoAwal'], 0, ',', '.') }}</span>
                        + pembelian/mutasi persediaan <span class="font-mono">{{ number_format($rincianHpp['arus'], 0, ',', '.') }}</span>
                        − stok akhir <span class="font-mono">{{ number_format($rincianHpp['stokAkhir'], 0, ',', '.') }}</span>
                        = <span class="font-mono font-semibold">{{ number_format($rincianHpp['hpp'], 0, ',', '.') }}</span>
                        (akun persediaan <span class="font-mono">{{ $rincianHpp['akunPersediaan'] ?? '—' }}</span>).
                    </p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
