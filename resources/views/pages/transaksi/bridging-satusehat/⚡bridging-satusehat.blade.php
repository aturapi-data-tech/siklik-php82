<?php

use Livewire\Component;
use Livewire\Attributes\Url;

/*
 * BRIDGING SATUSEHAT — bingkai halaman (judul + tab), port dari sirus Monitoring Pengiriman SATUSEHAT.
 *  - capaian → ⚡capaian-satusehat      : keadaan tiap langkah per kunjungan + rekap resource sebulan
 *  - status  → ⚡status-kirim-satusehat : hasil kirim per langkah (SKTXN_SATUSEHAT_KIRIMS) — daftar kerja kirim manual
 *  - antrean → ⚡antrean-satusehat      : isi antrean otomatis (tabel JOBS / FAILED_JOBS), khusus hak satusehat.kirim
 */
new class extends Component {
    #[Url(as: 'tab', history: true)]
    public string $tabAktif = 'capaian';
};
?>

<div>
    <x-page-title title="Bridging SATUSEHAT"
        subtitle="Capaian kirim per kunjungan, status kirim tiap langkah, dan antrean otomatis" />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-surface-soft dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-0 pb-6">

            {{-- TAB — menyatu dengan toolbar komponen di bawahnya --}}
            <div class="px-4 pt-1 bg-surface-soft dark:bg-gray-900">
                <x-tabs variant="underline">
                    <x-tab :active="$tabAktif === 'capaian'" wire:click="$set('tabAktif', 'capaian')">Capaian Kirim</x-tab>
                    <x-tab :active="$tabAktif === 'status'" wire:click="$set('tabAktif', 'status')">Status Kirim</x-tab>
                    @can('satusehat.kirim')
                        <x-tab :active="$tabAktif === 'antrean'" wire:click="$set('tabAktif', 'antrean')">Antrean</x-tab>
                    @endcan
                </x-tabs>
            </div>

            @if ($tabAktif === 'status')
                <livewire:pages::transaksi.bridging-satusehat.status-kirim-satusehat wire:key="tab-status-kirim" />
            @elseif ($tabAktif === 'antrean' && auth()->user()?->can('satusehat.kirim'))
                <livewire:pages::transaksi.bridging-satusehat.antrean-satusehat wire:key="tab-antrean" />
            @else
                <livewire:pages::transaksi.bridging-satusehat.capaian-satusehat wire:key="tab-capaian" />
            @endif

        </div>
    </div>
</div>
