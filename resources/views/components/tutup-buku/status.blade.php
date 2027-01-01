{{-- Status satu tahun Tutup Buku: Belum / Sudah diproses + satu tombol (Proses atau Batal).
     Dipakai di tab yang memakai WithTutupBukuTahunanTrait; aturannya di App\Support\Keuangan\TutupBukuTahunan. --}}
@props([
    'tahun',
    'status', // array{sudah, jumlah, bolehBatal}
    'jumlahBerubah' => 0,
])

<div class="p-4 space-y-3 border shadow-sm bg-canvas border-hairline rounded-2xl dark:bg-gray-900 dark:border-gray-700">
    <div class="flex flex-wrap items-center gap-3">
        <span class="text-sm text-muted dark:text-gray-400">Tutup buku {{ $tahun }}</span>
        @if ($status['sudah'])
            <x-badge variant="success">Sudah diproses</x-badge>
            <span class="text-sm text-body dark:text-gray-300">Saldo awal {{ $tahun + 1 }} berisi {{ number_format($status['jumlah'], 0, ',', '.') }} baris.</span>
        @else
            <x-badge variant="gray">Belum diproses</x-badge>
            <span class="text-sm text-body dark:text-gray-300">Saldo awal {{ $tahun + 1 }} belum ada.</span>
        @endif

        <div class="ml-auto">
            @can('keuangan.tutup-buku.ubah')
                @if (!$status['sudah'])
                    <x-primary-button type="button" wire:click="siapkanProses" class="h-11" wire:loading.attr="disabled" wire:target="siapkanProses">
                        Proses Tutup Buku {{ $tahun }}
                    </x-primary-button>
                @elseif ($status['bolehBatal'])
                    <x-danger-button type="button" wire:click="siapkanBatal" class="h-11" wire:loading.attr="disabled" wire:target="siapkanBatal">
                        Batal Tutup Buku {{ $tahun }}
                    </x-danger-button>
                @else
                    <span class="text-sm text-muted dark:text-gray-400">Untuk membatalkan, batalkan tutup buku {{ $tahun + 1 }} dulu.</span>
                @endif
            @endcan
        </div>
    </div>

    @if ($jumlahBerubah > 0)
        <div class="px-4 py-2 text-sm border rounded-xl text-amber-800 bg-amber-50 border-amber-200 dark:text-amber-200 dark:bg-amber-900/20 dark:border-amber-700">
            Hitungan sekarang tidak sama dengan saldo awal {{ $tahun + 1 }} yang tersimpan ({{ number_format($jumlahBerubah, 0, ',', '.') }} baris):
            ada data yang berubah, atau saldo awalnya diisi manual. Supaya sesuai, <strong>Batal</strong> lalu <strong>Proses</strong> ulang.
        </div>
    @endif
</div>
