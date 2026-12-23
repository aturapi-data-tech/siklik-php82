<?php
// resources/views/pages/transaksi/rj/coding-fhir-rj/pemeriksaan/coding-pemeriksaan-rj.blade.php
// Coding SATUSEHAT — kelompok O (Pemeriksaan). Baca saja: tanda vital & kesadaran dari EMR, tiap
// baris dengan KODE yang dikirim — dari peta yang SAMA dengan sendernya:
//   tanda vital → C01ObservationTandaVital (= langkah ObservationRj)
//   kesadaran   → C03ObservationNyeriKesadaran::kesadaran (langkah NyeriKesadaranRj; sumber siklik
//                 pemeriksaan.tandaVital.tingkatKesadaran = kode BPJS kdSadar, bukan screening.kesadaran sirus)
// Antropometri (BB/TB) ikut langkah ObservationRj; terlihat di panel "Yang akan dikirim ke SATUSEHAT".

use Livewire\Component;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\Gate;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Support\Terminologi\C01ObservationTandaVital;
use App\Support\Terminologi\C03ObservationNyeriKesadaran;

new class extends Component {
    use EmrRJTrait;

    #[Locked]
    public ?string $rjNo = null;

    /** [['label', 'isi', 'kode'], ...] siap tampil. */
    public array $isianPemeriksaanList = [];

    public function mount(?string $rjNo = null): void
    {
        Gate::authorize('rj.emr.codingFhir');
        $this->rjNo = $rjNo;
        $dataRJ = !empty($rjNo) ? ($this->findDataRJ($rjNo) ?? []) : [];
        $tandaVital = (array) ($dataRJ['pemeriksaan']['tandaVital'] ?? []);

        $tekananDarah = C01ObservationTandaVital::TEKANAN_DARAH;
        // Sama dengan kirim-observation: empty() — nilai 0/"0" dianggap kosong.
        $adaTekananDarah = !empty($tandaVital['sistolik']) && !empty($tandaVital['distolik']);

        $isianPemeriksaanList = [
            ['label' => 'Keadaan Umum', 'isi' => (string) ($tandaVital['keadaanUmum'] ?? ''), 'kode' => 'tidak dikirim ke Satu Sehat'],
            ['label' => 'Tekanan Darah',
             'isi' => $adaTekananDarah ? $tandaVital['sistolik'] . ' / ' . $tandaVital['distolik'] . ' mmHg' : '',
             'kode' => 'LOINC ' . $tekananDarah['panel']['code'] . ' (' . $tekananDarah['sistolik']['code'] . ' / ' . $tekananDarah['distolik']['code'] . ') · Blood pressure'
                 . ($adaTekananDarah ? '' : ' — kosong, tidak dikirim')],
        ];

        foreach (C01ObservationTandaVital::VITAL_TUNGGAL as $kunci => $peta) {
            $ada = !empty($tandaVital[$kunci]);
            $isianPemeriksaanList[] = [
                'label' => $peta['label'],
                'isi' => $ada ? trim((string) $tandaVital[$kunci]) . ' ' . $peta['satuanTampil'] : '',
                'kode' => 'LOINC ' . $peta['loinc'] . ' · ' . $peta['display'] . ($ada ? '' : ' — kosong, tidak dikirim'),
            ];
        }

        $kesadaran = trim((string) ($tandaVital['tingkatKesadaran'] ?? ''));
        $observasiKesadaran = C03ObservationNyeriKesadaran::kesadaran($kesadaran)[0] ?? null;
        $nilaiKesadaran = $observasiKesadaran['valueCodeableConcept'] ?? [];
        $isianPemeriksaanList[] = [
            'label' => 'Tingkat Kesadaran',
            'isi' => $kesadaran !== '' ? C03ObservationNyeriKesadaran::labelKesadaran($kesadaran) . ' (kode BPJS ' . $kesadaran . ')' : '',
            'kode' => $observasiKesadaran === null
                ? 'LOINC 67775-7 · Level of responsiveness — kosong, tidak dikirim'
                : 'LOINC ' . $observasiKesadaran['code']['code'] . ' · ' . $observasiKesadaran['code']['display']
                    . (isset($nilaiKesadaran['code']) ? ' · nilai SNOMED ' . $nilaiKesadaran['code'] . ' ' . $nilaiKesadaran['display'] : ' · nilai dikirim sebagai teks (belum ada kode SNOMED)'),
        ];

        $this->isianPemeriksaanList = $isianPemeriksaanList;
    }
};
?>

<x-border-form title="Tanda Vital & Kesadaran">
    <div class="space-y-2.5">
        @foreach ($isianPemeriksaanList as $isianPemeriksaan)
            <x-satu-sehat.baris-baca :label="$isianPemeriksaan['label']" :isi="$isianPemeriksaan['isi']" :kode="$isianPemeriksaan['kode']" />
        @endforeach
        <p class="text-xs text-muted dark:text-gray-400">Nilai diisi perawat/dokter di EMR Pemeriksaan; kodenya otomatis.</p>
    </div>
</x-border-form>
