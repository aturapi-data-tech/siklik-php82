{{-- Dialog konfirmasi Proses / Batal Tutup Buku (tab yang memakai WithTutupBukuTahunanTrait).
     Slot `catatanBatal` = akibat khusus jenis itu saat dibatalkan. --}}
@props([
    'konfirmasi', // '' | 'proses' | 'batal'
    'judul', // mis. "Saldo Akun"
    'tahun',
    'jumlahProses', // jumlah baris yang akan ditulis
    'jumlahBatal', // jumlah baris saldo awal yang akan dihapus
    'catatanBatal' => null,
])

@if (in_array($konfirmasi, ['proses', 'batal'], true))
    <div wire:key="tb-konfirmasi-{{ $konfirmasi }}" class="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-gray-900/50"
        x-data x-init="$nextTick(() => $refs.fokusAwal?.focus())">
        <div class="w-full max-w-md overflow-hidden border shadow-xl bg-canvas rounded-2xl border-hairline dark:bg-gray-900 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-hairline dark:border-gray-700">
                <h3 class="text-base font-semibold text-ink dark:text-gray-100">
                    {{ $konfirmasi === 'proses' ? 'Proses' : 'Batal' }} Tutup Buku {{ $judul }} {{ $tahun }}
                </h3>
            </div>

            @if ($konfirmasi === 'proses')
                <div class="px-5 py-4 space-y-2 text-sm text-body dark:text-gray-300">
                    <p><strong>Saldo akhir {{ $tahun }}</strong> semua baris ({{ number_format($jumlahProses, 0, ',', '.') }}) akan menjadi
                        <strong>saldo awal {{ $tahun + 1 }}</strong>.</p>
                    <p class="text-xs text-muted dark:text-gray-400">Bila nanti ada yang salah: Batal Tutup Buku, betulkan transaksinya, lalu proses ulang.</p>
                </div>
            @else
                <div class="px-5 py-4 space-y-2 text-sm text-body dark:text-gray-300">
                    <p><strong>{{ number_format($jumlahBatal, 0, ',', '.') }} baris saldo awal {{ $tahun + 1 }}</strong> akan dihapus,
                        <strong>termasuk koreksi manual</strong> saldo awal {{ $tahun + 1 }}.</p>
                    {{ $catatanBatal }}
                    <p class="text-xs text-muted dark:text-gray-400">Transaksi tidak disentuh. Isi baris yang dihapus dicatat di log sistem.</p>
                </div>
            @endif

            <div class="flex justify-end gap-2 px-5 py-4 border-t border-hairline bg-surface-soft dark:bg-gray-800/50 dark:border-gray-700">
                @if ($konfirmasi === 'proses')
                    <x-secondary-button type="button" wire:click="tutupKonfirmasi">Tidak jadi</x-secondary-button>
                    <x-primary-button type="button" wire:click="proses" x-ref="fokusAwal" wire:loading.attr="disabled" wire:target="proses">
                        <span wire:loading.remove wire:target="proses">Ya, proses</span>
                        <span wire:loading wire:target="proses"><x-loading /> Memproses...</span>
                    </x-primary-button>
                @else
                    <x-secondary-button type="button" wire:click="tutupKonfirmasi" x-ref="fokusAwal">Tidak jadi</x-secondary-button>
                    <x-danger-button type="button" wire:click="batalTutupBuku" wire:loading.attr="disabled" wire:target="batalTutupBuku">
                        <span wire:loading.remove wire:target="batalTutupBuku">Ya, hapus saldo awal {{ $tahun + 1 }}</span>
                        <span wire:loading wire:target="batalTutupBuku"><x-loading /> Membatalkan...</span>
                    </x-danger-button>
                @endif
            </div>
        </div>
    </div>
@endif
