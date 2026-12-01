<?php

use Livewire\Component;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;
use Livewire\Attributes\Authorize;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

new class extends Component {
    /* ═══════════════════════════════════════
     | OPEN & LANGSUNG CETAK — per rjobat_dtl
    ═══════════════════════════════════════ */
    #[On('cetak-etiket-obat.open')]
    #[Authorize('pintu.cetak-etiket-obat.open')] // pembuka sah: app/Akses/Program/Penunjang/KomponenBersama.php
    public function open(int $rjObatNo = 0): mixed
    {
        Gate::authorize('pintu.cetak-etiket-obat.open'); // Livewire 4.1 tak punya #[Authorize] — panggilan ini yang menjaga
        if (!$rjObatNo) {
            $this->dispatch('toast', type: 'error', message: 'ID obat tidak valid.');
            return null;
        }

        $obat = DB::selectOne(
            "
            SELECT
                TO_CHAR(a.rj_date, 'DD/MM/YYYY')   AS rj_date,
                a.reg_no,
                d.reg_name,
                d.sex,
                d.birth_place,
                TO_CHAR(d.birth_date, 'DD/MM/YYYY') AS birth_date,
                d.address,
                b.product_id,
                c.product_name,
                b.rj_carapakai,
                b.rj_takar,
                b.rj_kapsul,
                b.rj_ket,
                TO_CHAR(b.exp_date, 'DD/MM/YYYY')   AS exp_date
            FROM  sktxn_rjhdrs  a
            JOIN  sktxn_rjobats b ON b.rj_no      = a.rj_no
            JOIN  skmst_products c ON c.product_id = b.product_id
            JOIN  skmst_pasiens  d ON d.reg_no     = a.reg_no
            WHERE b.rjobat_dtl = :rjobatno
            ",
            ['rjobatno' => $rjObatNo],
        );

        if (!$obat) {
            $this->dispatch('toast', type: 'error', message: 'Data obat tidak ditemukan.');
            return null;
        }

        // ── Hitung umur realtime ──
        $umur = '-';
        if (!empty($obat->birth_date)) {
            try {
                $umur = Carbon::createFromFormat('d/m/Y', $obat->birth_date)
                    ->diff(Carbon::now(config('app.timezone')))
                    ->format('%y Thn, %m Bln %d Hr');
            } catch (\Throwable) {
            }
        }

        $data = [
            'umur' => $umur,
            'obat' => $obat, // ← single object, bukan array
        ];

        set_time_limit(300);

        $pdf = Pdf::loadView('pages.components.rekam-medis.rj.etiket-obat.cetak-etiket-obat-print', ['data' => $data])->setPaper('A4');

        $filename = 'etiket-' . ($obat->reg_no ?? $rjObatNo) . '.pdf';

        return response()->streamDownload(fn() => print $pdf->output(), $filename, ['Content-Type' => 'application/pdf']);
    }
};
?>
<div></div>
