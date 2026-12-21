{{-- Partial coding-anamnesa-rj — Alergi. EMR mencatat Ada Alergi? Ya/Tidak + nama zatnya (teks); kode SNOMED
     zat dipilih DI SINI (sejak 2 Des 2026). "Tidak" = 716186003 otomatis (C10AllergyIntoleranceSnomed), tak perlu dikode.
     Bentuk data tetap satu zat per kunjungan (sirus: daftar multi-alergen — sengaja tidak diport). --}}
@if (($koding['alergi']['adaAlergi'] ?? '') === 'Ya')
    <div>
        <x-satu-sehat.baris-baca label="Alergi" :isi="$koding['alergi']['teks'] ?: 'Ada (belum dirinci di EMR)'" />
        <x-satu-sehat.kotak-coding judul="Zat Penyebab Alergi (4)">
            <livewire:lov.snomed.lov-snomed target="codingAlergiSnomed"
                label="Kode SNOMED Zat" valueSet="substance-code"
                placeholder="Ketik nama zat / obat penyebab, mis. amoxicillin..."
                :initialSnomedCode="$koding['alergi']['snomedCode'] ?: null"
                wire:key="coding-alergi-{{ $rjNo }}" />
        </x-satu-sehat.kotak-coding>
    </div>
@else
    <x-satu-sehat.baris-baca label="Alergi" :isi="$bacaEmr['alergi'] ?? ''" :kode="$bacaEmr['alergiKode'] ?? null" />
@endif
