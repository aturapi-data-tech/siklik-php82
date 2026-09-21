@props([
    // Judul kolom, urut kiri→kanan. Nilai berindeks angka = label; berkunci teks = label => kelas tambahan
    // (mis. 'Status' => 'ds-c', 'Aksi' => 'ds-c'). Label '' = kolom panah rincian (w-8, sr-only "Rincian").
    'kolom' => [],
])

{{-- Tabel layar daftar modul dokumen (docs/modul-dokumen-rj-pattern.md §5) — bentuk ds-table siklik:
     pembungkus overflow-x-auto rounded-2xl → <table class="ds-table ds-table-entri"> → thead sticky.
     Slot bawaan = isi tabel (<tbody> per entri + @empty <x-modul-dokumen.baris-kosong>).
     Slot "atas" = baris tombol di atas tabel (mis. Cetak Semua). Kelas tambahan pembungkus lewat class. --}}
<div {{ $attributes->merge(['class' => 'overflow-x-auto rounded-2xl']) }}>
    @isset($atas)
        <div class="flex items-center justify-between gap-2 px-2 pb-3">{{ $atas }}</div>
    @endisset
    <table class="ds-table ds-table-entri min-w-full">
        <thead class="sticky top-0 z-10 bg-canvas dark:bg-gray-900">
            <tr>
                @foreach ($kolom as $kunci => $nilai)
                    @php [$label, $tambahan] = is_int($kunci) ? [$nilai, ''] : [$kunci, $nilai]; @endphp
                    @if ($label === '')
                        <th class="w-8 {{ $tambahan }}"><span class="sr-only">Rincian</span></th>
                    @else
                        <th class="whitespace-nowrap {{ $tambahan }}">{{ $label }}</th>
                    @endif
                @endforeach
            </tr>
        </thead>
        {{ $slot }}
    </table>
</div>
