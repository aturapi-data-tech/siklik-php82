<div class="w-full mb-1">
    @role('Dokter')
        @include('pages.transaksi.rj.emr-rj.anamnesa.tabs.pengkajian-perawatan-tab-dokter-view')
    @endrole

    @role('Perawat')
        @include('pages.transaksi.rj.emr-rj.anamnesa.tabs.pengkajian-perawatan-tab-perawat-view')
    @endrole

    @if (!auth()->user()->hasAnyRole(['Dokter', 'Perawat']))
        @include('pages.transaksi.rj.emr-rj.anamnesa.tabs.pengkajian-perawatan-tab-dokter-view')
    @endif

    {{-- Include tab-tab anamnesa --}}
    @include('pages.transaksi.rj.emr-rj.anamnesa.tabs.riwayat-penyakit-sekarang-tab')
    @include('pages.transaksi.rj.emr-rj.anamnesa.tabs.riwayat-penyakit-dahulu-tab')

    {{-- Entry berstruktur SATUSEHAT: keluhan penyerta, riwayat penyakit sekarang/dahulu (penyakit ber-SNOMED +
         mulai/usia) & riwayat keluarga (hubungan + penyakit + keterangan). Komponen yang SAMA dengan layar Coding
         SATUSEHAT (mode EMR): tiap Tambah/Hapus langsung tersimpan, key JSON sama, teks di atas tetap catatan bebas. --}}
    @if ($rjNo)
        @can('rj.emr.codingFhir')
            <x-border-form :title="__('Riwayat Penyakit — Berkode SATUSEHAT')" :align="__('start')" :bgcolor="__('bg-gray-50')">
                <div class="mt-3">
                    <livewire:pages::transaksi.rj.coding-fhir-rj.anamnesa.coding-anamnesa-rj :rjNo="(string) $rjNo" :modeEmr="true"
                        wire:key="emr-coding-anamnesa-rj-{{ $rjNo }}" />
                </div>
            </x-border-form>
        @endcan
    @endif
</div>
