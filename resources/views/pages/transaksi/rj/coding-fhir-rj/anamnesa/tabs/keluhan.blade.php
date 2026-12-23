{{-- Partial coding-anamnesa-rj — mewarisi VARIABEL induk, BUKAN import: kelas dipanggil lewat @use. --}}
@use('App\Support\KeluhanPenyerta')
{{-- Keluhan Utama — teks dari EMR (baca saja), kode SNOMED dipilih DI SINI (wajib untuk Satu Sehat 3a). --}}
<div>
    <x-satu-sehat.baris-baca label="Keluhan Utama" :isi="$bacaEmr['keluhanUtama'] ?? ''" />
    <x-satu-sehat.kotak-coding judul="Keluhan Utama (3a, wajib)">
        <livewire:lov.snomed.lov-snomed target="codingKeluhanUtamaSnomed"
            label="Kode SNOMED" valueSet="condition-code"
            placeholder="Ketik keluhan (Indonesia / Inggris), mis. demam / fever..."
            :initialSnomedCode="$koding['keluhanUtama']['snomedCode'] ?: null"
            wire:key="coding-ku-{{ $rjNo }}" />
    </x-satu-sehat.kotak-coding>
</div>

{{-- Keluhan Penyerta (daftar kode). Form EMR siklik tak punya teksnya → keterangan opsional diisi di sini. --}}
<div>
    <x-satu-sehat.kotak-coding judul="Keluhan Penyerta (3b, boleh lebih dari satu)">
        <div>
            <x-input-label value="Keterangan Keluhan Penyerta (opsional)" />
            <x-text-input wire:model="koding.keluhanPenyerta.teks" maxlength="1000"
                placeholder="mis. mual sejak 2 hari, pusing berputar"
                :error="$errors->has('koding.keluhanPenyerta.teks')" class="w-full mt-1" />
            <x-input-error :messages="$errors->get('koding.keluhanPenyerta.teks')" class="mt-1" />
        </div>
        <livewire:lov.snomed.lov-snomed target="codingKeluhanPenyertaSnomed"
            label="Kode SNOMED" valueSet="condition-code"
            placeholder="Ketik keluhan, pilih — langsung masuk daftar..."
            wire:key="coding-kp-{{ $rjNo }}-{{ $renderVersions['lov-coding-keluhan-penyerta'] ?? 0 }}" />

        <x-modul-dokumen.tabel-daftar :kolom="['Kode SNOMED', 'Petugas' => 'w-44', 'Aksi' => 'text-center w-14']">
            @forelse ($koding['keluhanPenyerta']['snomedList'] ?? [] as $index => $keluhanPenyerta)
                <tbody wire:key="coding-kp-baris-{{ $rjNo }}-{{ $keluhanPenyerta['snomedCode'] ?? $index }}" class="border-b border-hairline dark:border-gray-700">
                    <tr class="align-top hover:bg-surface-soft dark:hover:bg-gray-800/60">
                        <td class="px-4 py-3">
                            <div class="ds-td-strong">{{ KeluhanPenyerta::namaBaris($keluhanPenyerta) }}</div>
                            <div class="text-muted dark:text-gray-400">{{ $keluhanPenyerta['snomedDisplayEn'] ?? '' }} · <span class="font-mono">{{ $keluhanPenyerta['snomedCode'] ?? '' }}</span></div>
                        </td>
                        <td class="px-4 py-3">
                            @if (filled($keluhanPenyerta['petugasCatat'] ?? null))
                                <div class="ds-td-strong">{{ $keluhanPenyerta['petugasCatat'] }}</div>
                                <div class="text-muted dark:text-gray-400">{{ $keluhanPenyerta['tglCatat'] ?? '' }}</div>
                            @else
                                <span class="text-muted-soft">-</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <x-hapus-button :action="'hapusKeluhanPenyerta(' . $index . ')'" title="Hapus Kode"
                                :message="'Hapus ' . KeluhanPenyerta::namaBaris($keluhanPenyerta) . ' dari daftar keluhan penyerta?'" />
                        </td>
                    </tr>
                </tbody>
            @empty
                <x-modul-dokumen.baris-kosong :kolom="3" pesan="Belum ada kode keluhan penyerta (opsional)" />
            @endforelse
        </x-modul-dokumen.tabel-daftar>
    </x-satu-sehat.kotak-coding>
</div>
