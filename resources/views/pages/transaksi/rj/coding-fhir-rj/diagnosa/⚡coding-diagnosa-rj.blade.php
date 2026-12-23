<?php
// resources/views/pages/transaksi/rj/coding-fhir-rj/diagnosa/coding-diagnosa-rj.blade.php
// Coding SATUSEHAT — kelompok A (Diagnosis). Baca saja: ICD-10 & ICD-9-CM diisi dokter di EMR
// (diagnosis[] icdX/diagDesc, procedure[] procedureId/procedureDesc — sumber langkah ConditionRj &
// ProcedureRj). Bila yang ada hanya teks bebas, ditandai supaya coder tahu kodenya belum diisi.

use App\Support\DiagnosaKunjungan;
use Livewire\Component;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\Gate;
use App\Http\Traits\Txn\Rj\EmrRJTrait;

new class extends Component {
    use EmrRJTrait;

    #[Locked]
    public ?string $rjNo = null;

    /** [label => teks] siap tampil. */
    public array $teksKodingPerLabel = [];

    public function mount(?string $rjNo = null): void
    {
        Gate::authorize('rj.emr.codingFhir');
        $this->rjNo = $rjNo;
        $dataRJ = !empty($rjNo) ? ($this->findDataRJ($rjNo) ?? []) : [];

        $this->teksKodingPerLabel = [
            'Diagnosis (ICD-10)' => $this->kodeAtauTeks(DiagnosaKunjungan::daftarIcd10UrutPrimer($dataRJ), 'kodeIcd10', 'namaDiagnosa', (string) ($dataRJ['diagnosisFreeText'] ?? ''), 'ICD-10'),
            'Prosedur (ICD-9-CM)' => $this->kodeAtauTeks((array) ($dataRJ['procedure'] ?? []), 'procedureId', 'procedureDesc', (string) ($dataRJ['procedureFreeText'] ?? ''), 'ICD-9-CM'),
        ];
    }

    private function kodeAtauTeks(array $daftar, string $kunciKode, string $kunciNama, string $teksBebas, string $jenisKode): string
    {
        $daftarKode = collect($daftar)
            ->map(fn($entri) => trim(($entri[$kunciKode] ?? ($kunciKode === 'icdX' ? ($entri['diagId'] ?? '') : '')) . ' — ' . ($entri[$kunciNama] ?? ''), ' —'))
            ->filter()
            ->implode("\n");
        if ($daftarKode !== '') {
            return $daftarKode;
        }

        return trim($teksBebas) !== '' ? trim($teksBebas) . "\n(belum ada kode {$jenisKode} — diisi dokter di EMR)" : '';
    }
};
?>

<x-border-form title="Diagnosis & Prosedur">
    <div class="space-y-2.5">
        @foreach ($teksKodingPerLabel as $label => $isi)
            <x-satu-sehat.baris-baca :label="$label" :isi="$isi" />
        @endforeach
        <p class="text-xs text-muted dark:text-gray-400">ICD-10 / ICD-9-CM diisi dokter di EMR.</p>
    </div>
</x-border-form>
