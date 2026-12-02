{{-- Footer aksi modal Rujukan Kompetensi — urutan kiri→kanan mengikuti
    penanda langkah: Ambil Kriteria → Cari Kandidat → Kirim Rujukan, lalu
    Batalkan (hanya bila rujukan sudah terbit) dan Tutup.

    Tombol Kirim & Batalkan dibungkus @can; method servernya tetap memeriksa
    ->can() sendiri sebagai statement pertama, karena wire:click memanggil
    method publik yang bisa ditembus tanpa lewat blade.

    Partial ini di-@include dari ⚡rm-rujukan-kompetensi-rj-actions.blade.php.
--}}

{{-- FOOTER — aksi berurutan, menempel di bawah --}}
<div class="sticky bottom-0 z-10 px-6 py-4 border-t bg-canvas border-hairline dark:bg-gray-900 dark:border-gray-700">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-muted dark:text-gray-400">
            Tiap langkah yang berhasil tersimpan otomatis ke kunjungan ini — aman ditutup lalu dilanjutkan.
        </p>

        <div class="flex flex-wrap items-center justify-end gap-2 ml-auto">
            {{-- Ambil Kriteria & Cari Kandidat ada di kepala Langkah 1 & 2 (pola sirus). --}}
            @if (!$sudahTerkirim)
                @can('rujukan.kirim')
                    <x-primary-button type="button" wire:click="kirimRujukan" wire:loading.attr="disabled"
                        wire:target="kirimRujukan" :disabled="$isFormLocked"
                        title="Langkah 3 — kirim kunjungan + rujukan ke BPJS, diteruskan ke SATUSEHAT">
                        <span wire:loading.remove wire:target="kirimRujukan" class="inline-flex items-center gap-2">
                            <x-ikon nama="setujui" /> Kirim Rujukan
                        </span>
                        <span wire:loading wire:target="kirimRujukan" class="inline-flex items-center gap-1">
                            <x-loading /> Mengirim rujukan...
                        </span>
                    </x-primary-button>
                @endcan
            @else
                @can('rujukan.batal')
                    <x-confirm-button variant="danger-soft" action="batalkanRujukan"
                        title="Batalkan rujukan — pendaftaran PCare IKUT TERHAPUS"
                        message="Pembatalan ini menghapus rujukan BERIKUT PENDAFTARAN PCare pasien di BPJS, bukan hanya rujukannya. Tidak ada cara membatalkan rujukan saja. Sesudahnya pasien harus didaftarkan ulang dari Daftar kunjungan, dan nomor rujukan lama tidak bisa dipulihkan. Lanjut membatalkan?"
                        confirmText="Ya, batalkan rujukan" cancelText="Tidak jadi">
                        <x-ikon nama="batalkan" /> Batalkan Rujukan
                    </x-confirm-button>
                @endcan
            @endif

            <x-secondary-button type="button" wire:click="closeModal"><x-ikon nama="batal" /> Tutup</x-secondary-button>
        </div>
    </div>
</div>
