{{--
    Panel "Cara pakai" + catatan (partial ⚡laba-rugi).
    Butuh dari @include: $tahun.
    Property komponen ($hppManualAktif) diwarisi otomatis dari view induk.
    Butuh Alpine `caraPakai` dari x-data root halaman.

    Catatan developer:
    - HPP TIDAK diproses di menu keuangan (keputusan user 2026-12-02): tanpa HPP otomatis, hanya Override manual.
    - Tanda pos mengikuti dk_status GRUP akun baris template (Pendapatan = K − D, Beban = D − K),
      bukan acc_dk_status master yang sering kosong.
    - Sumber: App\Support\Keuangan\Jurnal (tabel transaksi langsung, tanpa view), denganHpp = false.
      Susunan pos: template L1 di skacc_temlabarugineracadtls + skacc_temaccountes; nama akun Jurnal::namaAkun.
--}}
<div class="mb-4">
    <div class="p-4 border rounded-lg border-amber-300 bg-amber-50 dark:bg-amber-900/20 dark:border-amber-700">
        <div class="flex items-start gap-3">
            <span class="text-xl leading-none">⚠️</span>
            <div class="flex-1 text-sm text-amber-900 dark:text-amber-100">
                <p class="font-semibold">Periksa dulu sebelum dipakai sebagai laporan resmi.</p>
                <ul class="mt-2 ml-5 space-y-0.5 text-xs list-disc">
                    <li class="font-semibold">
                        HPP (harga pokok penjualan) <u>tidak dihitung</u> di laporan ini — nilai stok belum bisa dipercaya
                        sebelum stock opname rutin. Laba di layar belum dikurangi HPP.
                    </li>
                    <li>
                        Bila angka HPP diketahui, nyalakan <strong>Override HPP manual</strong> (di bawah pilihan periode)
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
                        <li>Cocokkan PENJUALAN dengan Buku Besar akun yang sama.</li>
                        <li>Laba kotor = pendapatan − HPP (isian manual, 0 bila kosong); laba bersih = laba kotor − biaya.</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
</div>
