{{-- Satu catatan di tab Tutup Buku: hitungan sekarang tidak sama dengan saldo awal tersimpan. Kosong bila 0. --}}
@props(['tahun', 'jumlahBerbeda' => 0])

@if ($jumlahBerbeda > 0)
    <div class="px-4 py-2 text-sm border rounded-xl text-amber-800 bg-amber-50 border-amber-200 dark:text-amber-200 dark:bg-amber-900/20 dark:border-amber-700">
        Hitungan sekarang tidak sama dengan saldo awal {{ $tahun + 1 }} yang tersimpan ({{ number_format($jumlahBerbeda, 0, ',', '.') }} baris):
        ada data yang berubah, atau saldo awalnya diisi manual. Supaya sesuai, <strong>Batal</strong> lalu <strong>Proses</strong> ulang.
    </div>
@endif
