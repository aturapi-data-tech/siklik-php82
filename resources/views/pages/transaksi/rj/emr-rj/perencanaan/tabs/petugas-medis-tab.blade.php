<div class="space-y-4">

    {{-- Terapi --}}
    <x-border-form :title="__('Terapi')" :align="__('start')" :bgcolor="__('bg-gray-50')">
        <div class="mt-4">
            @include('pages.transaksi.rj.emr-rj.perencanaan.tabs.terapi-tab')

            <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                Waktu Pemeriksaan:
                <span class="font-medium text-gray-700 dark:text-gray-200">
                    {{ $dataDaftarPoliRJ['perencanaan']['pengkajianMedis']['waktuPemeriksaan'] ?? '-' }}
                </span>
            </p>
        </div>
    </x-border-form>

    {{-- Dokter Pemeriksa --}}
    <x-border-form :title="__('Dokter Pemeriksa')" :align="__('start')" :bgcolor="__('bg-gray-50')">
        <div class="mt-4 space-y-3">

            <x-text-input id="drPemeriksa" placeholder="Dokter Pemeriksa" :error="$errors->has('dataDaftarPoliRJ.perencanaan.pengkajianMedis.drPemeriksa')" :disabled="true"
                wire:model="dataDaftarPoliRJ.perencanaan.pengkajianMedis.drPemeriksa" />

            <x-input-error :messages="$errors->get('dataDaftarPoliRJ.perencanaan.pengkajianMedis.drPemeriksa')" class="mt-1" />

            @if (!$isFormLocked)
                <x-outline-button type="button" class="justify-center w-full" wire:click.prevent="setDrPemeriksa"
                    wire:loading.attr="disabled" wire:target="setDrPemeriksa">
                    <span wire:loading.remove wire:target="setDrPemeriksa" class="inline-flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" />
                        </svg>
                        TTD Dokter
                    </span>
                    <span wire:loading wire:target="setDrPemeriksa" class="inline-flex items-center gap-2">
                        <x-loading /> Menyimpan...
                    </span>
                </x-outline-button>
            @endif

            {{-- Buka Kunci TTD-E (port sirus): hanya bila sudah ter-TTD & user berhak; tanpa ini EMR terkunci tak bisa dikoreksi. --}}
            @if (filled($dataDaftarPoliRJ['perencanaan']['pengkajianMedis']['drPemeriksa'] ?? ''))
                @can('dokumen.bukaKunci')
                    <div class="flex justify-end">
                        <x-confirm-button variant="warning-soft" action="bukaKunciTtdPemeriksa()"
                            title="Buka Kunci TTD-E"
                            message="Stempel TTD Dokter Pemeriksa akan dicabut dan EMR kembali bisa diubah, lalu ditandatangani ulang. Waktu pemeriksaan tetap. Tindakan ini tercatat di log aktivitas."
                            confirmText="Buka Kunci" class="px-2.5 py-1.5 text-sm">
                            Buka Kunci TTD-E
                        </x-confirm-button>
                    </div>
                @endcan
            @endif

            <p class="text-xs text-gray-500 dark:text-gray-400">
                Selesai Pemeriksaan:
                <span class="font-medium text-gray-700 dark:text-gray-200">
                    {{ $dataDaftarPoliRJ['perencanaan']['pengkajianMedis']['selesaiPemeriksaan'] ?? '-' }}
                </span>
            </p>

        </div>
    </x-border-form>

</div>
