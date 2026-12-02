<?php
// resources/views/pages/transaksi/rj/coding-fhir-rj/perencanaan/coding-perencanaan-rj.blade.php
// Coding SATUSEHAT — kelompok P (Perencanaan). BACA SAJA: terapi, tindak lanjut + cara keluar
// (Encounter.hospitalization.dischargeDisposition, otomatis dari Tindak Lanjut lewat
// DischargeDispositionRJ — sama dengan kirim-encounter), prognosis & kondisi saat pulang.
// Prognosis (perencanaan.prognosis.kdPrognosa, kode PCare 01..05 → SNOMED lewat Prognosis::snomed()) & Kondisi Pulang
// (perencanaan.kondisiPulang.kondisiPulang, label KondisiPulang) dipilih dokter di EMR Perencanaan
// saat pelayanan (PCare butuh kdPrognosa saat kirim kunjungan) — tak diisi di layar ini.
// Siklik tak punya form kontrol/SKDP, jadi baris Tanggal Kontrol sirus tidak ada.

use Livewire\Component;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\Gate;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Support\Pcare\EmrPcare;
use App\Support\Terminologi\DischargeDispositionRJ;
use App\Support\Terminologi\KondisiPulang;

new class extends Component {
    use EmrRJTrait;

    private const BELUM_DIISI = 'belum diisi di EMR Perencanaan';

    #[Locked]
    public ?string $rjNo = null;

    /** [['label', 'isi', 'kode'], ...] siap tampil. */
    public array $baris = [];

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
        $caraKeluar = DischargeDispositionRJ::dariStatusPulang($kdStatusPulang, (array) ($dataRJ['rujukanKompetensi']['hasil'] ?? []));

        $prognosis = \App\Support\Terminologi\Prognosis::snomed($dataRJ);
        $kondisiPulang = trim((string) ($perencanaan['kondisiPulang']['kondisiPulang'] ?? ''));
        $kodeKondisiPulang = KondisiPulang::kode($kondisiPulang);

        $this->baris = [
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
        @foreach ($baris as $item)
            <x-satu-sehat.baris-baca :label="$item['label']" :isi="$item['isi']" :kode="$item['kode']" />
        @endforeach
        <p class="text-xs text-muted dark:text-gray-400">Prognosis & Kondisi Saat Pulang dipilih dokter di EMR Perencanaan.</p>
    </div>
</x-border-form>
