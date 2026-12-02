<?php

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Http\Traits\Master\MasterPasien\MasterPasienTrait;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;
use App\Http\Traits\BPJS\iCareTrait;

new class extends Component {
    use EmrRJTrait, MasterPasienTrait, WithRenderVersioningTrait, iCareTrait;

    // i-Care
    public string $icareUrlResponse = '';

    /* =======================
     | Open/Close i-Care
     * ======================= */
    public function openModalicare(): void
    {
        $this->dispatch('open-modal', name: 'icare-modal');
    }

    public function closeModalicare(): void
    {
        $this->icareUrlResponse = '';
        $this->dispatch('close-modal', name: 'icare-modal');
    }

    /* =======================
     | i-Care BPJS
     * ======================= */
    #[Authorize('emr.icare')]
    public function myiCare(string $noSep): void
    {
        if (!$noSep) {
            $this->dispatch('toast', type: 'error', message: 'Belum Terbit SEP.');
            return;
        }

        // Ambil nokartu BPJS dari master pasien
        $regNo = $this->dataDaftarPoliRJ['regNo'] ?? '';
        $dataMasterPasien = $this->findDataMasterPasien($regNo);
        $nokartuBpjs = $dataMasterPasien['pasien']['identitas']['idbpjs'] ?? '';

        if (!$nokartuBpjs) {
            $this->dispatch('toast', type: 'error', message: 'Nomor kartu BPJS tidak ditemukan.');
            return;
        }

        $drId = $this->dataDaftarPoliRJ['drId'] ?? '';

        if (!$drId) {
            $this->dispatch('toast', type: 'error', message: 'Data dokter tidak ditemukan.');
            return;
        }

        $kodeDokter = DB::table('skmst_doctors')->select('kd_dr_bpjs')->where('dr_id', $drId)->first();

        if (!$kodeDokter || !$kodeDokter->kd_dr_bpjs) {
            $this->dispatch('toast', type: 'error', message: 'Dokter tidak memiliki hak akses untuk I-Care.');
            return;
        }

        try {
            $response = $this->icare($nokartuBpjs, $kodeDokter->kd_dr_bpjs)->getOriginalContent();

            if (($response['metadata']['code'] ?? 400) == 200) {
                $this->icareUrlResponse = $response['response']['url'] ?? '';
                $this->openModalicare();
            } else {
                $this->dispatch('toast', type: 'error', message: $response['metadata']['message'] ?? 'Gagal mengakses i-Care');
            }
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal mengakses i-Care: ' . $e->getMessage());
        }
    }
    // i-Care

    #[Locked]
    public bool $isFormLocked = false;
    #[Locked] // diisi server saat EMR dibuka; diteruskan ke seksi EMR sebagai prop
    public ?int $rjNo = null;
    public array $dataDaftarPoliRJ = [];

    // renderVersions
    public array $renderVersions = [];
    protected array $renderAreas = ['modal-emr-rj'];

    /* ===============================
     | OPEN REKAM MEDIS PERAWAT
     =============================== */
    #[On('emr-rj.rekam-medis.open')]
    #[Authorize('pintu.emr-rj.rekam-medis.open')]
    public function openRekamMedisPerawat(int $rjNo): void
    {
        $this->resetForm();
        $this->rjNo = $rjNo;
        $this->resetValidation();

        // Ambil data kunjungan RJ
        $dataDaftarPoliRJ = $this->findDataRJ($rjNo);

        if (!$dataDaftarPoliRJ) {
            $this->dispatch('toast', type: 'error', message: 'Data Rawat Jalan tidak ditemukan.');
            return;
        }

        $this->dataDaftarPoliRJ = $dataDaftarPoliRJ;

        // Ambil data rekam medis perawat jika sudah ada
        // $this->dataDaftarPoliRJ = $this->findRekamMedisPerawat($rjNo);

        // Cek status lock
        if ($this->checkEmrRJStatus($rjNo)) {
            $this->isFormLocked = true;
        }

        // Seksi anamnesa/pemeriksaan/penilaian/diagnosa/perencanaan memuat datanya sendiri di
        // mount() dari prop rjNo (isi modal dibungkus @if($rjNo)), jadi event open-rm-*-rj tak dipancarkan lagi.
        $this->dispatch('open-modal', name: 'rm-perawat-actions');
    }

    /* ===============================
     | CLOSE MODAL
     =============================== */
    public function closeModal(): void
    {
        $this->resetValidation();
        $this->resetForm();
        $this->dispatch('close-modal', name: 'rm-perawat-actions');
    }

    protected function resetForm(): void
    {
        $this->reset(['rjNo', 'dataDaftarPoliRJ']);
        $this->resetVersion();
        $this->isFormLocked = false;
    }

    public function mount()
    {
        $this->registerAreas(['modal-emr-rj']);
    }

    public function save()
    {
        $this->dispatch('save-rm-anamnesa-rj');
        $this->dispatch('save-rm-pemeriksaan-rj');
        $this->dispatch('save-rm-diagnosa-rj');
        $this->dispatch('save-rm-perencanaan-rj');
    }

    #[Authorize('administrasi.buka')]
    public function openAdministrasiPasien(string $rjNo): void
    {
        $this->dispatch('emr-rj.administrasi.open', rjNo: $rjNo);
    }

    #[Authorize('emr.cetakEresep')]
    public function cetakEresep(string $rjNo): void
    {
        if (!$rjNo) {
            $this->dispatch('toast', type: 'error', message: 'Nomor kunjungan tidak ditemukan.');
            return;
        }
        $this->dispatch('cetak-eresep-rj.open', rjNo: $rjNo);
    }

    public function hasEresep(): bool
    {
        return !empty($this->dataDaftarPoliRJ['eresep'])
            || !empty($this->dataDaftarPoliRJ['eresepRacikan']);
    }
};

?>

<div>
    <x-modal name="rm-perawat-actions" size="full" height="full" focusable>
        {{-- Anak hanya di-mount saat ada pasien: tertutup = nol komponen, buka = mount sekali
             (tiap seksi baca CLOB dari prop rjNo di mount-nya), tutup = dihapus. --}}
        @if ($rjNo)
        <x-dirty-modal-content name="rm-perawat-actions" event="refresh-after-rj.saved" label="EMR Rawat Jalan"
            :save-events="[
                'save-rm-anamnesa-rj',
                'save-rm-pemeriksaan-rj',
                'save-rm-diagnosa-rj',
                'save-rm-perencanaan-rj',
            ]" :wireKey="$this->renderKey('modal-emr-rj', [$rjNo ?? 'new'])">

            {{-- HEADER --}}
            <div class="relative px-6 py-5 border-b border-gray-200 dark:border-gray-700">
                {{-- Background pattern --}}
                <div class="absolute inset-0 opacity-[0.06] dark:opacity-[0.10]"
                    style="background-image: radial-gradient(currentColor 1px, transparent 1px); background-size: 14px 14px;">
                </div>

                <div class="relative flex items-start justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-3">
                            {{-- Icon --}}
                            <div
                                class="flex items-center justify-center w-10 h-10 rounded-xl bg-brand-green/10 dark:bg-brand-lime/15">
                                <img src="{{ asset('images/Logogram black solid.png') }}" alt="RSI Madinah"
                                    class="block w-6 h-6 dark:hidden" />
                                <img src="{{ asset('images/Logogram white solid.png') }}" alt="RSI Madinah"
                                    class="hidden w-6 h-6 dark:block" />
                            </div>

                            {{-- Title & subtitle --}}
                            <div>
                                <h2 class="text-xl font-semibold text-gray-900 dark:text-gray-100">
                                    Rekam Medis Perawat
                                </h2>
                                <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                                    Pengkajian awal dan asuhan keperawatan
                                </p>
                            </div>
                        </div>

                        {{-- Info kunjungan --}}
                        <div class="flex flex-wrap gap-4 mt-3">
                            {{-- <x-badge variant="info">
                                No. RJ: {{ $rjNo ?? '-' }}
                            </x-badge> --}}

                            @if ($isFormLocked)
                                <x-badge variant="danger">
                                    Read Only
                                </x-badge>
                            @endif

                            @can('emr.icare')
                                @if (!empty($dataDaftarPoliRJ['sep']['noSep']))
                                    <x-secondary-button type="button"
                                        wire:click="myiCare('{{ $dataDaftarPoliRJ['sep']['noSep'] }}')"
                                        wire:loading.attr="disabled" wire:target="myiCare">
                                        <span wire:loading.remove wire:target="myiCare" class="flex items-center gap-1">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                            </svg>
                                            i-Care
                                        </span>
                                        <span wire:loading wire:target="myiCare" class="flex items-center gap-1">
                                            <x-loading /> Memuat...
                                        </span>
                                    </x-secondary-button>
                                @endif
                            @endcan

                        </div>

                    </div>

                    {{-- Close button --}}
                    <x-icon-button color="gray" type="button" x-on:click="tryClose()" class="shrink-0">
                        <span class="sr-only">Close</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd"
                                d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                                clip-rule="evenodd" />
                        </svg>
                    </x-icon-button>
                </div>
            </div>

            {{-- BODY --}}
            <div class="flex-1 px-4 py-4 text-base bg-gray-50/70 dark:bg-gray-950/20">
                <div class="max-w-full mx-auto">
                    <div
                        class="p-4 space-y-6 bg-white border border-gray-200 shadow-sm rounded-2xl dark:bg-gray-900 dark:border-gray-700">


                        {{-- Data Pasien --}}
                        <div>
                            <livewire:pages::transaksi.rj.display-pasien-rj.display-pasien-rj :rjNo="$rjNo"
                                wire:key="emr-rj-display-pasien-rj-{{ $rjNo }}" />
                        </div>

                        {{-- Tata letak sirus (emr-rj-isi): baris 1 S | O; baris 2 kelompok A | P dengan N di bawahnya
                             (2/3) + R di kanan (1/3). --}}
                        <div class="grid grid-cols-2 gap-2">
                            {{-- S — ANAMNESA --}}
                            <div>
                                <x-emr.judul-soap huruf="S" judul="Subjective — Anamnesa" />
                                <livewire:pages::transaksi.rj.emr-rj.anamnesa.rm-anamnesa-rj-actions :rjNo="$rjNo"
                                    wire:key="anamnesa-rj-{{ $rjNo }}" />
                            </div>

                            {{-- O — PEMERIKSAAN --}}
                            <div>
                                <x-emr.judul-soap huruf="O" judul="Objective — Pemeriksaan" />
                                <livewire:pages::transaksi.rj.emr-rj.pemeriksaan.rm-pemeriksaan-rj-actions :rjNo="$rjNo"
                                    wire:key="pemeriksaan-rj-{{ $rjNo }}" />
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-2">
                            {{-- KELOMPOK A | P, N di bawahnya --}}
                            <div class="grid grid-cols-2 col-span-2 gap-2 content-start">
                                {{-- A — DIAGNOSA --}}
                                <div>
                                    <x-emr.judul-soap huruf="A" judul="Assessment — Diagnosis" />
                                    <livewire:pages::transaksi.rj.emr-rj.diagnosa.rm-diagnosa-rj-actions :rjNo="$rjNo"
                                        wire:key="diagnosa-rj-{{ $rjNo }}" />
                                </div>

                                {{-- P — PERENCANAAN --}}
                                <div>
                                    <x-emr.judul-soap huruf="P" judul="Plan — Perencanaan" />
                                    <livewire:pages::transaksi.rj.emr-rj.perencanaan.rm-perencanaan-rj-actions :rjNo="$rjNo"
                                        wire:key="perencanaan-rj-{{ $rjNo }}" />
                                </div>

                                {{-- N — PENILAIAN (di bawah A | P, selebar keduanya) --}}
                                <div class="col-span-2">
                                    <x-emr.judul-soap huruf="N" judul="Penilaian — Nyeri / Risiko Jatuh / Gizi" />
                                    <livewire:pages::transaksi.rj.emr-rj.penilaian.rm-penilaian-rj-actions :rjNo="$rjNo"
                                        wire:key="penilaian-rj-{{ $rjNo }}" />
                                </div>
                            </div>

                            {{-- R — REKAM MEDIS (riwayat kunjungan, copy resep) --}}
                            <div>
                                <x-emr.judul-soap huruf="R" judul="Rekam Medis — Riwayat Kunjungan" />
                                <livewire:pages::components.rekam-medis.rekam-medis-display.rekam-medis-display
                                    :regNo="$dataDaftarPoliRJ['regNo'] ?? ''" :rjNoRefCopyTo="$rjNo ?? 0"
                                    wire:key="emr-rj.eresep-rj-rekam-medis-display-rj-{{ $dataDaftarPoliRJ['regNo'] ?? 'new' }}" />
                            </div>
                        </div>

                    </div>
                </div>
            </div>

            {{-- FOOTER --}}
            <div
                class="sticky bottom-0 z-10 px-6 py-4 bg-white border-t border-gray-200 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex items-center justify-between gap-3">
                    {{-- KIRI: Administrasi + Modul Dokumen (selaras sirus) --}}
                    <div class="flex items-center gap-2">
                        {{-- Administrasi --}}
                        @can('administrasi.buka')
                            <x-primary-button type="button" wire:click="openAdministrasiPasien('{{ $rjNo }}')"
                                wire:loading.attr="disabled" wire:target="openAdministrasiPasien"
                                class="gap-1 !bg-teal-600 hover:!bg-teal-700 !text-white focus:!ring-teal-300 dark:!bg-teal-600 dark:!text-white dark:hover:!bg-teal-700 dark:focus:!ring-teal-900">
                                <span wire:loading.remove wire:target="openAdministrasiPasien" class="flex items-center gap-1">
                                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                        stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M2 8h20v12a1 1 0 01-1 1H3a1 1 0 01-1-1V8zm0 0V6a1 1 0 011-1h18a1 1 0 011 1v2M12 14a2 2 0 100-4 2 2 0 000 4z" />
                                    </svg>
                                    Administrasi
                                </span>
                                <span wire:loading wire:target="openAdministrasiPasien" class="flex items-center gap-1">
                                    <x-loading /> Memuat...
                                </span>
                            </x-primary-button>
                        @endcan

                        {{-- Modul Dokumen --}}
                        @can('dokumen.buka')
                            <x-primary-button type="button"
                                wire:click="$dispatch('emr-rj.modul-dokumen.open', { rjNo: '{{ $rjNo }}' })"
                                class="gap-1 !bg-indigo-600 hover:!bg-indigo-700 !text-white focus:!ring-indigo-300 dark:!bg-indigo-600 dark:!text-white dark:hover:!bg-indigo-700 dark:focus:!ring-indigo-900">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                    stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>Modul Dokumen
                            </x-primary-button>
                        @endcan

                        {{-- Coding SATUSEHAT — kode SNOMED/KFA yang dibutuhkan SATUSEHAT (sesudah pelayanan).
                             Modal sendiri (host di halaman Pelayanan RJ, sesudah EMR → tampil di atasnya),
                             pola sama dengan Administrasi / Modul Dokumen. Tetap bisa walau EMR terkunci. --}}
                        @can('rj.emr.codingFhir')
                            <x-primary-button type="button"
                                wire:click="$dispatch('coding-fhir-rj.open', { rjNo: '{{ $rjNo }}' })"
                                class="gap-1 !bg-teal-600 hover:!bg-teal-700 !text-white focus:!ring-teal-300 dark:!bg-teal-600 dark:!text-white dark:hover:!bg-teal-700 dark:focus:!ring-teal-900">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                    stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4" />
                                </svg>Coding SATUSEHAT
                            </x-primary-button>
                        @endcan

                        {{-- Log Aktivitas (audit jejak — Admin & Mr) --}}
                        @can('emr.logAktivitas')
                            <x-primary-button type="button"
                                wire:click="$dispatch('emr-rj.log-aktivitas.open', { rjNo: '{{ $rjNo }}' })"
                                class="gap-1 !bg-slate-600 hover:!bg-slate-700 !text-white focus:!ring-slate-300 dark:!bg-slate-600 dark:!text-white dark:hover:!bg-slate-700 dark:focus:!ring-slate-900">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                    stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>Log Aktivitas
                            </x-primary-button>
                        @endcan
                    </div>

                    {{-- KANAN: Cetak E-Resep + Tutup + Simpan --}}
                    <div class="flex items-center gap-3">
                        @can('emr.cetakEresep')
                            @if ($this->hasEresep())
                                <x-outline-button type="button" wire:click="cetakEresep('{{ $rjNo }}')"
                                    wire:loading.attr="disabled" wire:target="cetakEresep">
                                    <span wire:loading.remove wire:target="cetakEresep" class="flex items-center gap-1">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                            stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                        </svg>
                                        Cetak E-Resep
                                    </span>
                                    <span wire:loading wire:target="cetakEresep" class="flex items-center gap-1">
                                        <x-loading /> Memuat...
                                    </span>
                                </x-outline-button>
                            @endif
                        @endcan

                        <x-secondary-button x-on:click="tryClose()">
                            Tutup
                        </x-secondary-button>

                        @if (!$isFormLocked)
                        <x-primary-button wire:click.prevent="save()" class="min-w-[120px]"
                            wire:loading.attr="disabled">
                            <span wire:loading.remove>
                                <svg class="inline w-4 h-4 mr-1 -ml-1" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1-4l-4 4-4-4m4 4V4" />
                                </svg>
                                Simpan
                            </span>
                            <span wire:loading>
                                <x-loading />
                                Menyimpan...
                            </span>
                        </x-primary-button>
                    @endif
                    </div>
                </div>
            </div>

        </x-dirty-modal-content>
        @endif
    </x-modal>

    {{-- Modal i-Care --}}
    <x-modal name="icare-modal" size="full" height="full" focusable padding="p-0">
        <div class="flex flex-col h-full">

            {{-- Header --}}
            <div
                class="flex items-center justify-between px-6 py-4 border-b border-gray-200 dark:border-gray-700 shrink-0">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">i-Care BPJS</h3>
                <x-icon-button color="gray" type="button" wire:click="closeModalicare">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd"
                            d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                            clip-rule="evenodd" />
                    </svg>
                </x-icon-button>
            </div>

            {{-- Content --}}
            <div class="flex-1 min-h-0">
                @if ($icareUrlResponse)
                    <iframe src="{{ $icareUrlResponse }}" class="w-full h-full border-0"></iframe>
                @else
                    <p class="py-10 text-sm text-center text-gray-400">Memuat i-Care...</p>
                @endif
            </div>

            {{-- Footer --}}
            <div class="flex justify-end px-6 py-4 border-t border-gray-200 dark:border-gray-700 shrink-0">
                <x-secondary-button type="button" wire:click="closeModalicare">
                    Tutup
                </x-secondary-button>
            </div>

        </div>
    </x-modal>

    {{-- Cetak E-Resep PDF (headless: listen event cetak-eresep-rj.open) --}}
    <livewire:pages::components.rekam-medis.rj.cetak-eresep.cetak-eresep wire:key="cetak-eresep-rj-emr" />

    {{-- Cetak Surat Rujukan PDF (headless: listen event cetak-surat-rujukan-rj.open) --}}
    <livewire:pages::components.modul-dokumen.rj.surat-rujukan.cetak-surat-rujukan-rj wire:key="cetak-surat-rujukan-rj-emr" />
</div>
