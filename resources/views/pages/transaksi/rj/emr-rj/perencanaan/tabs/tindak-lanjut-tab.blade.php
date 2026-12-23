<x-border-form :title="__('Tindak Lanjut')" :align="__('start')" :bgcolor="__('bg-gray-50')">
    <div class="mt-4 space-y-4">

        {{-- Select Tindak Lanjut (BPJS PCare StatusPulang dari ref_bpjs_table) --}}
        <div>
            <x-input-label value="Status Pulang (BPJS)" :required="true" />
            @php $opts = $this->statusPulangOptions; @endphp
            <x-select-input id="kdStatusPulang"
                wire:change="changeStatusPulang($event.target.value)"
                :value="$dataDaftarPoliRJ['perencanaan']['kdStatusPulang'] ?? ''"
                :disabled="$isFormLocked"
                class="w-full mt-1">
                <option value="">— Pilih Status Pulang —</option>
                @foreach ($opts as $opt)
                    @php $belumDidukung = in_array((string) $opt['kd'], \App\Support\Pcare\EmrPcare::STATUS_RUJUK_BELUM_DIDUKUNG, true); @endphp
                    {{-- Rujuk Horizontal/APS: belum didukung → pakai 4 (Rujukan Kompetensi). --}}
                    {{-- @selected: atribut value pada <select> diabaikan browser → dulu status tersimpan tampil kosong. --}}
                    <option value="{{ $opt['kd'] }}" @disabled($belumDidukung)
                        @selected((string) ($dataDaftarPoliRJ['perencanaan']['kdStatusPulang'] ?? '') === (string) $opt['kd'])>
                        {{ $opt['kd'] }} — {{ $opt['nm'] }}{{ $belumDidukung ? ' (belum tersedia — pakai 4 Rujuk Vertikal / Rujukan Kompetensi)' : '' }}
                    </option>
                @endforeach
            </x-select-input>
            @if (empty($opts))
                <p class="mt-1 text-xs text-amber-600 dark:text-amber-400">
                    Cache StatusPulang BPJS kosong. Sync dulu di
                    <a href="{{ route('master.ref-bpjs') }}" wire:navigate class="underline">Master Ref BPJS</a>.
                </p>
            @endif
        </div>

        {{-- Keterangan --}}
        <div>
            <x-input-label value="Keterangan Tindak Lanjut" />
            <x-text-input id="keteranganTindakLanjut" placeholder="Keterangan Tindak Lanjut"
                :error="$errors->has('dataDaftarPoliRJ.perencanaan.tindakLanjut.keteranganTindakLanjut')"
                :disabled="$isFormLocked"
                wire:model.live="dataDaftarPoliRJ.perencanaan.tindakLanjut.keteranganTindakLanjut"
                class="w-full mt-1" />
            <x-input-error :messages="$errors->get('dataDaftarPoliRJ.perencanaan.tindakLanjut.keteranganTindakLanjut')" class="mt-1" />
        </div>

        {{-- Prognosa (PCare kdPrognosa + SATUSEHAT Prognosis) & Kondisi Saat Pulang (SATUSEHAT bab 25).
             Pilihan berkode, bukan teks: dipakai PCare saat kirim kunjungan & kartu SATUSEHAT. --}}
        <div class="grid grid-cols-1 gap-4 pt-2 border-t border-gray-200 dark:border-gray-700">
            <div>
                <x-input-label value="Prognosa" :required="true" />
                <x-select-input wire:model.live="dataDaftarPoliRJ.perencanaan.prognosis.kdPrognosa"
                    :disabled="$isFormLocked" class="w-full mt-1">
                    <option value="">— Pilih Prognosa —</option>
                    @foreach (\App\Support\Terminologi\C11ClinicalImpressionPrognosis::pilihan() as $kdPrognosa => $nmPrognosa)
                        <option value="{{ $kdPrognosa }}">{{ $kdPrognosa }} — {{ $nmPrognosa }}</option>
                    @endforeach
                </x-select-input>
                <x-text-input wire:model.live.debounce.500ms="dataDaftarPoliRJ.perencanaan.prognosis.keteranganPrognosis"
                    :disabled="$isFormLocked" placeholder="Keterangan prognosa (opsional), mis. baik bila patuh minum obat"
                    class="w-full mt-2" />
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Wajib untuk pasien BPJS (dikirim ke PCare) dan ikut dikirim ke SATUSEHAT.</p>
            </div>
            <div>
                <x-input-label value="Kondisi Saat Pulang" />
                <div class="grid grid-cols-2 gap-2 mt-1">
                    @foreach (array_keys(\App\Support\Terminologi\C09ConditionKondisiPulang::OPTIONS) as $kondisi)
                        <x-radio-button :label="$kondisi" :value="$kondisi" name="kondisiPulang-rj"
                            wire:model.live="dataDaftarPoliRJ.perencanaan.kondisiPulang.kondisiPulang" :disabled="$isFormLocked" />
                    @endforeach
                </div>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Dikirim ke SATUSEHAT (kondisi pasien saat meninggalkan klinik).</p>
            </div>
        </div>

        {{-- Rencana Kontrol — tanggal kembali + catatan. Dokter/poli kontrol = kunjungan ini (diisi saat simpan).
             Tampil di Daftar/Pelayanan RJ ("Tanggal Kontrol") & dikirim ke SATUSEHAT (Rencana Tindak Lanjut). --}}
        <div class="grid grid-cols-1 gap-4 pt-2 border-t border-gray-200 dark:border-gray-700">
            <div>
                <x-input-label value="Tanggal Kontrol" />
                <x-text-input wire:model.blur="dataDaftarPoliRJ.kontrol.tglKontrol" placeholder="dd/mm/yyyy"
                    :error="$errors->has('dataDaftarPoliRJ.kontrol.tglKontrol')" :disabled="$isFormLocked" class="w-full mt-1" />
                <x-input-error :messages="$errors->get('dataDaftarPoliRJ.kontrol.tglKontrol')" class="mt-1" />
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Kosongkan bila tidak perlu kontrol.</p>
            </div>
            <div>
                <x-input-label value="Catatan Kontrol" />
                <x-text-input wire:model.live.debounce.500ms="dataDaftarPoliRJ.kontrol.catatan" :disabled="$isFormLocked"
                    placeholder="mis. kontrol bila obat habis / bawa hasil lab" class="w-full mt-1" />
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Kontrol ke dokter & poli kunjungan ini.</p>
            </div>
        </div>

        {{-- Rujuk ke IGD / Rawat Inap RS — Rujukan Kompetensi jalur FHIR langsung SATUSEHAT (pola sirus,
             versi FKTP): Pra Permintaan → kandidat → tugas rujukan (Task+CarePlan) → ServiceRequest.
             Tidak lewat BPJS; tidak tergantung status pulang. Kartu ringkas → tombol → modal. --}}
        <livewire:pages::transaksi.rj.emr-rj.rujukan-kompetensi.rm-rujukan-kompetensi-fhir-rj-actions
            :rjNo="$rjNo"
            wire:key="rujukan-kompetensi-fhir-rj-{{ $rjNo ?? 'init' }}" />

        {{-- Panel Rujukan Berbasis Kompetensi — HANYA untuk status pulang "4"
             (Rujuk Vertikal, terverifikasi di ref_bpjs_table kategori "Status
             Pulang RJ"). Kunjungan berstatus ini TIDAK dikirim lewat endpoint
             `kunjungan` biasa di Daftar Kunjungan RJ, melainkan lewat panel ini
             (Sisrute/postKunjungan yang membawa rujukLanjut + satuSehatRujukan).

             Di-mount SEKALI dengan wire:key tetap per kunjungan: tab ini dipakai
             satu pasien saja, jadi tidak ada risiko TooManyComponents. --}}
        @if (($dataDaftarPoliRJ['perencanaan']['kdStatusPulang'] ?? '') === \App\Support\Rujukan\RujukanKompetensiOptions::STATUS_PULANG_RUJUK)
            <livewire:pages::transaksi.rj.emr-rj.rujukan-kompetensi.rm-rujukan-kompetensi-rj-actions
                :rjNo="$rjNo"
                wire:key="rujukan-kompetensi-rj-{{ $rjNo ?? 'init' }}" />
        @endif

    </div>
</x-border-form>
