<?php
// resources/views/pages/transaksi/rj/coding-fhir-rj/perencanaan/coding-perencanaan-rj.blade.php
// Coding SATUSEHAT — kelompok P (Perencanaan). BACA SAJA: terapi, tindak lanjut + cara keluar
// (Encounter.hospitalization.dischargeDisposition, otomatis dari Tindak Lanjut lewat
// B02EncounterDischargeDisposition — sama dengan langkah encounter-selesai), prognosis & kondisi saat pulang.
// Prognosis (perencanaan.prognosis.kdPrognosa, kode PCare 01..05 → SNOMED lewat C11ClinicalImpressionPrognosis::snomed()) & Kondisi Pulang
// (perencanaan.kondisiPulang.kondisiPulang, label C09ConditionKondisiPulang) dipilih dokter di EMR Perencanaan
// saat pelayanan (PCare butuh kdPrognosa saat kirim kunjungan) — tak diisi di layar ini.
// Siklik tak punya form kontrol/SKDP, jadi baris Tanggal Kontrol sirus tidak ada.

use Livewire\Component;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\Gate;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Support\Pcare\EmrPcare;
use App\Support\Terminologi\B02EncounterDischargeDisposition;
use App\Support\Terminologi\C09ConditionKondisiPulang;

new class extends Component {
    use EmrRJTrait;

    private const BELUM_DIISI = 'belum diisi di EMR Perencanaan';

    #[Locked]
    public ?string $rjNo = null;

    /** [['label', 'isi', 'kode'], ...] siap tampil. */
    public array $isiPerencanaanList = [];

    public function mount(?string $rjNo = null): void
    {
        Gate::authorize('rj.emr.codingFhir');
        $this->rjNo = $rjNo;
        $dataRJ = !empty($rjNo) ? ($this->findDataRJ($rjNo) ?? []) : [];
        $perencanaan = (array) ($dataRJ['perencanaan'] ?? []);
        $tindakLanjut = (array) ($perencanaan['tindakLanjut'] ?? []);
        $keterangan = trim((string) ($tindakLanjut['keteranganTindakLanjut'] ?? ''));
        $kdStatusPulang = EmrPcare::statusPulang($dataRJ);
        $namaTindakLanjut = trim((string) ($tindakLanjut['tindakLanjut'] ?? ''));
        $caraKeluar = B02EncounterDischargeDisposition::dariKunjungan($dataRJ);

        $prognosis = \App\Support\Terminologi\C11ClinicalImpressionPrognosis::snomed($dataRJ);
        $kondisiPulang = trim((string) ($perencanaan['kondisiPulang']['kondisiPulang'] ?? ''));
        $kodeKondisiPulang = C09ConditionKondisiPulang::kode($kondisiPulang);

        $this->isiPerencanaanList = [
            ['label' => 'Terapi', 'isi' => (string) ($perencanaan['terapi']['terapi'] ?? ''), 'kode' => null],
            ['label' => 'Tindak Lanjut',
             'isi' => trim(($namaTindakLanjut !== '' && $namaTindakLanjut !== $kdStatusPulang ? $namaTindakLanjut : '')
                 . ($kdStatusPulang !== '' ? ' (kode BPJS ' . $kdStatusPulang . ')' : '')
                 . ($keterangan !== '' ? ' / ' . $keterangan : '')),
             'kode' => $caraKeluar !== null
                 ? 'Cara keluar: ' . $caraKeluar['text'] . ' · discharge-disposition ' . $caraKeluar['coding'][0]['code'] . ' (otomatis dari Tindak Lanjut)'
                 : 'Cara keluar: - (isi Tindak Lanjut di EMR)'],
            ['label' => 'Prognosis',
             'isi' => $prognosis !== null ? $prognosis['label'] : self::BELUM_DIISI,
             'kode' => $prognosis !== null ? 'SNOMED ' . $prognosis['code'] . ' · ' . $prognosis['display'] . ' (kode PCare dikirim apa adanya ke BPJS)' : null],
            ['label' => 'Kondisi Saat Pulang',
             'isi' => $kondisiPulang !== '' ? $kondisiPulang : self::BELUM_DIISI,
             'kode' => $kodeKondisiPulang !== null
                 ? 'SNOMED ' . $kodeKondisiPulang['code'] . ' ' . $kodeKondisiPulang['display'] . ' (otomatis dari EMR)'
                 : ($kondisiPulang !== '' ? 'label tak dikenal — tidak dikirim' : 'wajib Satu Sehat')],
        ];
    }
};
?>

<x-border-form title="Perencanaan">
    <div class="space-y-2.5">
        @foreach ($isiPerencanaanList as $isiPerencanaan)
            <x-satu-sehat.baris-baca :label="$isiPerencanaan['label']" :isi="$isiPerencanaan['isi']" :kode="$isiPerencanaan['kode']" />
        @endforeach
        <p class="text-xs text-muted dark:text-gray-400">Prognosis & Kondisi Saat Pulang dipilih dokter di EMR Perencanaan.</p>
    </div>
</x-border-form>
