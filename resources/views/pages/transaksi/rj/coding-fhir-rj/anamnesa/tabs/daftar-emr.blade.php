{{-- Baris entry EMR (penyakit masih teks) yang menunggu dikode. $jenisEmr = sekarang | dahulu | keluarga,
     $mengode = teks penyakit yang sedang dikode (form di bawah). Mewarisi variabel induk coding-anamnesa-rj. --}}
@php
    $daftarEmr = $koding[$jenisEmr]['daftarEmr'] ?? [];
    $kodeAda = collect($koding[$jenisEmr]['snomedList'] ?? [])->pluck('idEmr')->filter()->all();
@endphp
@if ($daftarEmr !== [])
    <div class="space-y-1">
        <div class="text-xs font-semibold text-gray-500 dark:text-gray-400">Diisi di EMR — klik <b>Kode</b> untuk memberi kode SNOMED:</div>
        @foreach ($daftarEmr as $barisEmr)
            @php $sudah = in_array($barisEmr['id'] ?? '', $kodeAda, true); @endphp
            <div wire:key="emr-{{ $jenisEmr }}-{{ $barisEmr['id'] ?? $loop->index }}"
                class="flex items-center justify-between gap-2 px-3 py-1.5 text-sm bg-white border rounded-lg border-hairline dark:bg-gray-900 dark:border-gray-700">
                <span>
                    @if ($jenisEmr === 'keluarga')
                        <span class="text-gray-500">{{ \App\Support\RiwayatPenyakitKeluarga::labelHubungan($barisEmr['hubungan'] ?? null) }}:</span>
                    @endif
                    <b>{{ $barisEmr['penyakit'] ?? '-' }}</b>
                    <span class="text-xs text-gray-500">
                        {{ $jenisEmr === 'keluarga' ? ($barisEmr['keterangan'] ?? '') : \App\Support\RiwayatPenyakitPribadi::keteranganBaris($barisEmr) }}
                    </span>
                </span>
                @if ($sudah)
                    <span class="text-xs font-semibold text-brand-green">✓ dikode</span>
                @else
                    <x-secondary-button type="button" wire:click="kodeBarisEmr('{{ $jenisEmr }}', '{{ $barisEmr['id'] ?? '' }}')" class="!py-1 !px-2 text-xs">Kode</x-secondary-button>
                @endif
            </div>
        @endforeach
        @if (filled($mengode))
            <div class="text-xs text-brand-green">Mengode: <b>{{ $mengode }}</b> — cari kodenya di bawah (boleh ketik istilah Inggris), lalu Tambah.</div>
        @endif
    </div>
@endif
