{{--
    Panel "Cara pakai" + catatan (partial ⚡neraca).
    Butuh dari @include: $tahun, $labelTanggal, $hppSudahTerjurnal, $hppTahunan, $hppWajar.
    Butuh Alpine `caraPakai` dari x-data root halaman.
    Partial TIDAK mewarisi `use` blok atas — semua nilai sudah dihitung di komponen.

    Catatan developer (tidak ditampilkan ke pengguna sejak 2026-12-02):
    - Saldo awal tahun dari sktxn_saldoawalakuns (sisi D dan K).
    - Laba Tahun Berjalan = Σ (K − D) 1 Januari s/d cutoff SEMUA akun grup 4 & 5, bukan template L1 —
      bisa beda dari halaman Laba Rugi.
    - Susunan: grup akun skacc_gr_accountses (1 AKTIVA / 2 HUTANG / 3 EKUITAS); template N1 tidak dipakai
      (hanya memuat sebagian akun). Sumber: App\Support\Keuangan\Jurnal (tabel langsung, tanpa view),
      denganHpp = false (cabang semu HPP 1 Desember memicu ORA-01790 di oci8).
--}}
<div class="mb-4">
    <div class="p-4 border rounded-lg border-amber-300 bg-amber-50 dark:bg-amber-900/20 dark:border-amber-700">
        <div class="flex items-start gap-3">
            <span class="text-xl leading-none">⚠️</span>
            <div class="flex-1 text-sm text-amber-900 dark:text-amber-100">
                <p class="font-semibold">Periksa dulu sebelum dipakai sebagai laporan resmi.</p>
                <ul class="mt-2 ml-5 space-y-0.5 text-xs list-disc">
                    <li>
                        <strong>Saldo awal tahun {{ $tahun }}</strong> harus lengkap. Neraca yang tidak seimbang biasanya
                        karena saldo awal akun belum diisi atau salah — itu masalah data, bukan rumus laporan.
                    </li>
                    <li>
                        <strong>HPP (harga pokok penjualan) baru dihitung per tahun</strong>, jadi Laba Tahun Berjalan
                        s/d {{ $labelTanggal }} belum dikurangi HPP — angkanya masih terlalu besar.
                        @if (! ($hppOtomatis ?? false))
                            HPP otomatis <u>dimatikan</u> sampai stock opname dilakukan rutin — nilai stok akhir belum bisa
                            dipercaya; isi HPP manual di Laporan Laba Rugi bila perlu.
                        @elseif (! $hppWajar)
                            HPP {{ $tahun }} terhitung minus
                            (<span class="font-mono">Rp {{ number_format($hppTahunan, 0, ',', '.') }}</span>) karena nilai
                            stok akhir terlalu besar, sehingga estimasi HPP tidak dipakai — rapikan stock opname / saldo
                            awal persediaan dulu.
                        @else
                            Nyalakan <em>Sertakan HPP tahunan estimasi</em> untuk memasukkan HPP
                            <span class="font-mono">Rp {{ number_format($hppTahunan, 0, ',', '.') }}</span>
                            sebagai biaya sekaligus mengurangi persediaan, sehingga neraca tetap seimbang.
                        @endif
                    </li>
                    <li>
                        <strong>Laba Tahun Berjalan</strong> dihitung dari semua akun pendapatan &amp; biaya, jadi bisa
                        sedikit berbeda dari halaman Laba Rugi yang mengikuti susunan pos laporan.
                    </li>
                </ul>

                <button type="button" x-on:click="caraPakai = !caraPakai"
                    class="mt-2 text-xs font-semibold underline text-amber-900 dark:text-amber-100">
                    <span x-text="caraPakai ? 'Sembunyikan cara pakai' : 'Cara pakai laporan ini'"></span>
                </button>

                <div x-show="caraPakai" x-cloak class="p-3 mt-2 text-xs bg-white border rounded border-amber-200 dark:bg-gray-900 dark:border-amber-800">
                    <ol class="ml-4 space-y-1 list-decimal">
                        <li>Pilih tanggal. Saldo tiap akun = saldo awal tahun + mutasi 1 Januari s/d tanggal itu.</li>
                        <li>Centang <strong>Tampilkan saldo awal &amp; mutasi</strong> untuk melihat saldo awal, debit,
                            dan kredit tiap akun — berguna untuk mencari akun penyebab selisih.</li>
                        <li>Akun nonaktif yang tidak punya saldo disembunyikan; yang masih bersaldo tetap tampil dengan
                            label <em>nonaktif</em>.</li>
                        <li>Tanda di kanan atas: Aktiva − (Hutang + Ekuitas + Laba Berjalan). Kalau tidak seimbang,
                            periksa saldo awal tahun dulu, lalu akun yang masuk grup yang salah.</li>
                        <li>Kalau tanggalnya sebelum 1 Desember, pertimbangkan menyalakan estimasi HPP supaya modal tidak
                            terlalu optimistis.</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
</div>
