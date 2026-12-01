<?php

use Livewire\Component;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;
use Livewire\Attributes\Authorize;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Http\Traits\Master\MasterPasien\MasterPasienTrait;

new class extends Component {
    use MasterPasienTrait;

    public ?string $regNo = null;

    /* ===============================
     | OPEN & LANGSUNG CETAK
     =============================== */
    #[On('cetak-etiket.open')]
    #[Authorize('pintu.cetak-etiket.open')] // pembuka sah: app/Akses/Program/Penunjang/KomponenBersama.php
    public function open(string $regNo): mixed
    {
        Gate::authorize('pintu.cetak-etiket.open'); // Livewire 4.1 tak punya #[Authorize] — panggilan ini yang menjaga
        $this->regNo = $regNo;

        $pasienData = $this->findDataMasterPasien($regNo);

        if (empty($pasienData)) {
            $this->dispatch('toast', type: 'error', message: 'Data pasien tidak ditemukan.');
            return null;
        }

        $dataPasien = $pasienData['pasien'];

        // Hitung umur realtime (model etiket lama hanya pakai tahun, mis. "63 tahun")
        if (!empty($dataPasien['tglLahir'])) {
            $umur = Carbon::createFromFormat('d/m/Y', $dataPasien['tglLahir'])->diff(Carbon::now(config('app.timezone')));
            $dataPasien['thn'] = $umur->format('%y Thn, %m Bln %d Hr');
            $dataPasien['umurTahun'] = $umur->y;
        }

        // Nama instansi dari master identitas (jangan hardcode)
        $klinikName = DB::table('skmst_identitases')->value('int_name') ?: config('app.name');

        // Langsung cetak
        $pdf = Pdf::loadView('pages.components.rekam-medis.etiket.cetak-etiket-print', [
            'data' => $dataPasien,
            'klinikName' => $klinikName,
        ])->setPaper([0, 0, 170.08, 113.39]); // 6cm x 4cm dalam points

        return response()->streamDownload(fn() => print $pdf->output(), 'etiket-' . ($dataPasien['regNo'] ?? $regNo) . '.pdf');
    }
};

?>

<div></div>
