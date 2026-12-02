<x-border-form :title="__('Riwayat Penyakit Sekarang')" :align="__('start')" :bgcolor="__('bg-gray-50')">
    <div class="mt-4">

        <x-textarea id="dataDaftarPoliRJ.anamnesa.riwayatPenyakitSekarangUmum.riwayatPenyakitSekarangUmum"
            wire:model.live="dataDaftarPoliRJ.anamnesa.riwayatPenyakitSekarangUmum.riwayatPenyakitSekarangUmum"
            placeholder="Riwayat perjalanan penyakit (cerita keluhan sampai datang berobat)" :error="$errors->has(
                'dataDaftarPoliRJ.anamnesa.riwayatPenyakitSekarangUmum.riwayatPenyakitSekarangUmum',
            )" :disabled="$isFormLocked" :rows="3" class="w-full" />

        <x-input-error :messages="$errors->get('dataDaftarPoliRJ.anamnesa.riwayatPenyakitSekarangUmum.riwayatPenyakitSekarangUmum')" class="mt-1" />

        <div class="mt-3">
            @include('pages.transaksi.rj.emr-rj.anamnesa.tabs.daftar-riwayat', ['jenis' => 'sekarang'])
        </div>

    </div>
</x-border-form>
