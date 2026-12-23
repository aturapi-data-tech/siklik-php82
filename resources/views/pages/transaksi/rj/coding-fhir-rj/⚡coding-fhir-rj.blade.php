<?php
// resources/views/pages/transaksi/rj/coding-fhir-rj/coding-fhir-rj.blade.php
//
// Host layar CODING SATUSEHAT Rawat Jalan (port dari sirus-php82): modal, header, identitas
// pasien, grid SOAP, tombol Simpan. Isi tiap kelompok ada di file sendiri:
//   anamnesa/coding-anamnesa-rj       S — keluhan penyerta, riwayat penyakit, keluarga, pengobatan (+ coding)
//   pemeriksaan/coding-pemeriksaan-rj O — tanda vital & kesadaran (baca)
//   diagnosa/coding-diagnosa-rj       A — ICD-10 / ICD-9-CM (baca)
//   perencanaan/coding-perencanaan-rj P — terapi, tindak lanjut, prognosis, kondisi pulang (baca)
//
// Form EMR RJ cukup teks klinis (fokus pelayanan); kode SNOMED/KFA yang dibutuhkan SATUSEHAT diisi
// di sini SESUDAH pelayanan oleh Dokter/Perawat/MR/Admin (Gate rj.emr.codingFhir). Lokasi data =
// key di datadaftarpolirj_json yang dibaca langkah kirim App\Services\SatuSehat\Kirim\Rj.
// Simpan = event 'save-coding-fhir-rj'; kelompok yang punya kode menyimpan bagiannya sendiri.
// Tetap bisa diisi walau EMR terkunci (erm_status L sesudah TTD-E) — sama dengan sirus.
//
// Dibuka dari menu titik-3 Daftar RJ / Pelayanan RJ: dispatch 'coding-fhir-rj.open' (rjNo).
// Mode embedded sirus (tab di modal gabungan emr-coding-rj) tidak diport.

use Livewire\Component;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Authorize;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;

new class extends Component {
    use WithRenderVersioningTrait;

    /**
     * Kartu SATUSEHAT RJ mode pratinjau, dikelompokkan seperti grid SOAP di atasnya (tanpa encounter). Kartu yang
     * SAMA dengan modal kirim, jadi yang tampil = yang akan dikirim.
     * Kunci = huruf SOAP => [judul, kelas header, kelas lingkaran, daftar langkah].
     */
    public const KARTU_PRATINJAU = [
        'S' => ['Subjective — Anamnesa', 'bg-blue-100 dark:border-blue-700', 'text-blue-700 bg-blue-100 dark:bg-blue-900/40 dark:text-blue-300',
            ['chief-complaint', 'keluhan-penyerta', 'riwayat-penyakit', 'riwayat-keluarga', 'riwayat-pengobatan', 'riwayat-perjalanan', 'allergy', 'status-psikologis']],
        'O' => ['Objective — Pemeriksaan', 'bg-emerald-100 dark:border-emerald-700', 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300',
            ['observation', 'head-to-toe', 'nyeri-kesadaran', 'penilaian', 'lab', 'radiologi']],
        'A' => ['Assessment — Diagnosis', 'bg-amber-100 dark:border-amber-700', 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300',
            ['condition', 'procedure', 'clinical-impression']],
        'P' => ['Plan — Perencanaan', 'bg-rose-100 dark:border-rose-700', 'bg-rose-100 text-error dark:bg-rose-900/40 dark:text-rose-300',
            ['medication-request', 'medication-dispense', 'telaah-resep', 'rencana-rawat', 'prognosis', 'rencana-tindak-lanjut', 'kondisi-pulang', 'resume-medis']],
    ];

    /** Bagian "Yang akan dikirim" baru dimuat saat diminta — tiap kartu membaca data sendiri. */
    public bool $tampilkanKiriman = false;

    #[Locked]
    public ?string $rjNo = null;

    public array $renderVersions = [];
    protected array $renderAreas = ['modal-coding-fhir-rj'];

    public function mount(): void
    {
        $this->registerAreas(['modal-coding-fhir-rj']);
    }

    #[On('coding-fhir-rj.open')]
    #[Authorize('rj.emr.codingFhir')]
    public function openCoding(string $rjNo): void
    {
        if (trim($rjNo) === '') {
            return;
        }
        $this->rjNo = $rjNo;
        // Versi naik → semua kelompok di-mount ulang & membaca data terbaru dari prop rjNo.
        $this->incrementVersion('modal-coding-fhir-rj');
        $this->tampilkanKiriman = false;
        $this->dispatch('open-modal', name: 'coding-fhir-rj');
    }

    public function toggleKiriman(): void
    {
        $this->tampilkanKiriman = !$this->tampilkanKiriman;
    }

    #[Authorize('rj.emr.codingFhir')]
    public function simpan(): void
    {
        if (empty($this->rjNo)) {
            return;
        }
        $this->dispatch('save-coding-fhir-rj', rjNo: (string) $this->rjNo);
    }

    public function closeModal(): void
    {
        $this->rjNo = null;
        $this->dispatch('close-modal', name: 'coding-fhir-rj');
    }
};
?>

<div>
    <x-modal name="coding-fhir-rj" size="full" height="full" focusable>
        {{-- Kelompok hanya di-mount saat ada pasien: tertutup = nol komponen. --}}
        @if ($rjNo)
            @php $versi = $renderVersions['modal-coding-fhir-rj'] ?? 0; @endphp

            <div class="flex flex-col min-h-0">
                <x-modul-dokumen.header judul="Coding SATUSEHAT" jalur="RJ"
                    ikon="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4">
                    Kode SNOMED/KFA yang dibutuhkan SATUSEHAT, diisi sesudah pelayanan.
                </x-modul-dokumen.header>

                {{-- DISPLAY PASIEN — sama dengan EMR RJ --}}
                <div class="px-6 pt-3">
                    <livewire:pages::transaksi.rj.display-pasien-rj.display-pasien-rj :rjNo="$rjNo"
                        wire:key="coding-fhir-rj-display-pasien-{{ $rjNo }}-{{ $versi }}" />
                </div>

                {{-- BODY — grid SOAP seperti EMR RJ --}}
                <div class="flex-1 px-4 pb-4 overflow-y-auto text-base bg-surface-soft/70 dark:bg-gray-950/20">
                    <div class="p-4 mt-3 space-y-4 border shadow-sm bg-canvas border-hairline rounded-2xl dark:bg-gray-900 dark:border-gray-700">
                        <p class="text-sm text-muted dark:text-gray-400">
                            Teks klinis diisi saat pelayanan (EMR) dan di sini hanya dibaca — yang perlu dibetulkan diubah di EMR.
                            Isi kode di kotak <span class="font-semibold text-brand-green dark:text-brand-lime">Coding SATUSEHAT</span>,
                            lalu tekan <span class="font-semibold">Simpan Coding</span>. Pengiriman tetap dari menu Kirim Satu Sehat.
                        </p>

                        <div class="grid grid-cols-1 gap-2 xl:grid-cols-2">
                            {{-- S --}}
                            <div>
                                <div class="flex items-center gap-2 p-2 mb-2 border-2 rounded-t-lg bg-blue-100 dark:border-blue-700">
                                    <span class="inline-flex items-center justify-center w-8 h-8 text-base font-bold text-blue-700 bg-blue-100 rounded-full dark:bg-blue-900/40 dark:text-blue-300">S</span>
                                    <span class="text-base font-semibold text-body dark:text-gray-300">Subjective — Anamnesa</span>
                                </div>
                                <livewire:pages::transaksi.rj.coding-fhir-rj.anamnesa.coding-anamnesa-rj :rjNo="$rjNo"
                                    wire:key="coding-anamnesa-rj-{{ $rjNo }}-{{ $versi }}" />
                            </div>

                            {{-- O --}}
                            <div>
                                <div class="flex items-center gap-2 p-2 mb-2 border-2 rounded-t-lg bg-emerald-100 dark:border-emerald-700">
                                    <span class="inline-flex items-center justify-center w-8 h-8 text-base font-bold rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">O</span>
                                    <span class="text-base font-semibold text-body dark:text-gray-300">Objective — Pemeriksaan</span>
                                </div>
                                <livewire:pages::transaksi.rj.coding-fhir-rj.pemeriksaan.coding-pemeriksaan-rj :rjNo="$rjNo"
                                    wire:key="coding-pemeriksaan-rj-{{ $rjNo }}-{{ $versi }}" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-2 xl:grid-cols-2">
                            {{-- A --}}
                            <div>
                                <div class="flex items-center gap-2 p-2 mb-2 border-2 rounded-t-lg bg-amber-100 dark:border-amber-700">
                                    <span class="inline-flex items-center justify-center w-8 h-8 text-base font-bold rounded-full bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">A</span>
                                    <span class="text-base font-semibold text-body dark:text-gray-300">Assessment — Diagnosis</span>
                                </div>
                                <livewire:pages::transaksi.rj.coding-fhir-rj.diagnosa.coding-diagnosa-rj :rjNo="$rjNo"
                                    wire:key="coding-diagnosa-rj-{{ $rjNo }}-{{ $versi }}" />
                            </div>

                            {{-- P --}}
                            <div>
                                <div class="flex items-center gap-2 p-2 mb-2 border-2 rounded-t-lg bg-rose-100 dark:border-rose-700">
                                    <span class="inline-flex items-center justify-center w-8 h-8 text-base font-bold rounded-full bg-rose-100 text-error dark:bg-rose-900/40 dark:text-rose-300">P</span>
                                    <span class="text-base font-semibold text-body dark:text-gray-300">Plan — Perencanaan</span>
                                </div>
                                <livewire:pages::transaksi.rj.coding-fhir-rj.perencanaan.coding-perencanaan-rj :rjNo="$rjNo"
                                    wire:key="coding-perencanaan-rj-{{ $rjNo }}-{{ $versi }}" />
                            </div>
                        </div>
                    </div>

                    {{-- YANG AKAN DIKIRIM — kartu SATUSEHAT RJ mode pratinjau (tanpa tombol Kirim). Dimuat saat diminta. --}}
                    {{-- Frame buka-tutup (pola panel Status Psikiatri, x-border-form collapsible). Kartu baru
                         di-mount saat frame PERTAMA kali dibuka ($wire.toggleKiriman) — layar Coding tetap ringan. --}}
                    <x-border-form :title="__('Yang akan dikirim ke SATUSEHAT')" :align="__('start')" :bgcolor="__('bg-canvas')"
                        class="mt-4" :collapsible="true" :open="$tampilkanKiriman"
                        x-init="$watch('open', (buka) => { if (buka && !$wire.tampilkanKiriman) $wire.toggleKiriman() })">
                        <p class="mb-3 text-sm text-muted dark:text-gray-400">
                            Pratinjau tiap kartu, dari sumber yang sama dengan tombol Kirim di modal SATUSEHAT.
                            Pengiriman tetap dari menu Kirim Satu Sehat.
                        </p>
                        <div wire:loading.flex wire:target="toggleKiriman" class="items-center gap-2 py-2 text-sm text-muted dark:text-gray-400">
                            <x-loading /> Memuat kartu…
                        </div>
                        @if ($tampilkanKiriman)
                            <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
                                @foreach ($this::KARTU_PRATINJAU as $huruf => [$judulKelompok, $kelasHeader, $kelasHuruf, $kartuList])
                                    <div>
                                        <div class="flex items-center gap-2 p-2 mb-2 border-2 rounded-t-lg {{ $kelasHeader }}">
                                            <span class="inline-flex items-center justify-center w-8 h-8 text-base font-bold rounded-full {{ $kelasHuruf }}">{{ $huruf }}</span>
                                            <span class="text-base font-semibold text-body dark:text-gray-300">{{ $judulKelompok }}</span>
                                        </div>
                                        <div class="space-y-2">
                                            @foreach ($kartuList as $kartu)
                                                <livewire:pages::transaksi.satu-sehat.kartu-kirim jalur="RJ" :langkah="$kartu"
                                                    :noKunjungan="$rjNo" :hanyaPratinjau="true"
                                                    :key="'coding-pratinjau-' . $kartu . '-' . $rjNo . '-' . $versi" />
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </x-border-form>
                </div>

                {{-- FOOTER --}}
                <div class="sticky bottom-0 z-10 flex justify-end gap-2 px-6 py-2 border-t bg-canvas border-hairline dark:bg-gray-900 dark:border-gray-700">
                    <x-secondary-button type="button" wire:click="closeModal"><x-ikon nama="batal" /> Tutup</x-secondary-button>
                    <x-primary-button type="button" wire:click="simpan" wire:loading.attr="disabled" wire:target="simpan">
                        <x-ikon nama="simpan" /> Simpan Coding
                    </x-primary-button>
                </div>
            </div>
        @endif
    </x-modal>
</div>
