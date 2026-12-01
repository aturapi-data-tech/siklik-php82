<?php

use Livewire\Component;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;
use Livewire\Attributes\Authorize;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Http\Traits\Txn\Rj\EmrRJTrait;

new class extends Component {
    use EmrRJTrait;

    /* ═══════════════════════════════════════
     | OPEN & LANGSUNG CETAK
    ═══════════════════════════════════════ */
    #[On('cetak-kwitansi-obat.open')]
    #[Authorize('pintu.cetak-kwitansi-obat.open')] // pembuka sah: app/Akses/Program/Penunjang/KomponenBersama.php
    public function open(int $rjNo): mixed
    {
        Gate::authorize('pintu.cetak-kwitansi-obat.open'); // Livewire 4.1 tak punya #[Authorize] — panggilan ini yang menjaga
        // ── Query 1: Header RJ + Data Pasien ──
        $hdr = DB::selectOne(
            "
            SELECT
                a.rj_no,
                TO_CHAR(a.rj_date, 'DD/MM/YYYY HH24:MI') AS rj_date,
                a.reg_no,
                b.reg_name,
                b.sex,
                TO_CHAR(b.birth_date, 'DD/MM/YYYY')       AS birth_date,
                a.kasir_id,
                a.klaim_id,
                a.dr_id,
                a.poli_id
            FROM  sktxn_rjhdrs  a
            JOIN  skmst_pasiens b ON b.reg_no = a.reg_no
            WHERE a.rj_no = :rjno
            ",
            ['rjno' => $rjNo],
        );

        if (!$hdr) {
            $this->dispatch('toast', type: 'error', message: 'Data Rawat Jalan tidak ditemukan.');
            return null;
        }

        // ── Query 2: Rincian Obat ──
        $rincianObat = DB::select(
            "
            SELECT
                (b.product_name || '   ' || COUNT(*) || ' (X)') AS keterangan,
                SUM(NVL(a.qty, 0) * NVL(a.price, 0))            AS obat
            FROM  sktxn_rjobats   a
            JOIN  skmst_products  b ON b.product_id = a.product_id
            WHERE a.rj_no = :rjno
            GROUP BY b.product_name
            ORDER BY b.product_name
            ",
            ['rjno' => $rjNo],
        );

        if (empty($rincianObat)) {
            $this->dispatch('toast', type: 'warning', message: 'Tidak ada data obat untuk kunjungan ini.');
            return null;
        }

        // ── Kalkulasi Total Obat ──
        $totalObat = (int) collect($rincianObat)->sum('obat');

        // ── Nama Kasir (SKMST_KASIRS) ──
        $kasirName = null;
        if (!empty($hdr->kasir_id)) {
            $kasirName = DB::table('skmst_kasirs')->where('kasir_id', $hdr->kasir_id)->value('kasir_name');
        }

        // ── Klaim ──
        $klaimRow = DB::table('skmst_klaimtypes')
            ->where('klaim_id', $hdr->klaim_id ?? '')
            ->select('klaim_desc')
            ->first();

        $klaimName = $klaimRow->klaim_desc ?? ($hdr->klaim_id ?? '-');

        // ── Poli ──
        $poliDesc =
            DB::table('skmst_polis')
                ->where('poli_id', $hdr->poli_id ?? '')
                ->value('poli_desc') ?? '-';

        // ── Dokter ──
        $drName =
            DB::table('skmst_doctors')
                ->where('dr_id', $hdr->dr_id ?? '')
                ->value('dr_name') ??
            ($hdr->dr_id ?? '-');

        $data = [
            // ── Pasien ──
            'regNo' => $hdr->reg_no,
            'regName' => $hdr->reg_name,
            'sex' => $hdr->sex,
            'birthDate' => $hdr->birth_date ?? '-',

            // ── Kunjungan ──
            'rjNo' => $rjNo,
            'rjDate' => $hdr->rj_date ?? '-',
            'drName' => $drName,
            'poliName' => $poliDesc,
            'klaimName' => $klaimName,

            // ── Rincian Obat ──
            'rincianObat' => $rincianObat,
            'totalObat' => $totalObat,

            // ── Kasir / Cetak ──
            'kasirName' => $kasirName,
            'tglCetak' => Carbon::now(config('app.timezone'))->translatedFormat('d/m/Y'),
            'jamCetak' => Carbon::now(config('app.timezone'))->format('H:i'),
            'cetakOleh' => auth()->user()->myuser_name ?? '-',
        ];

        // ── Generate PDF ──
        $pdf = Pdf::loadView('pages.components.modul-dokumen.rj.kwitansi.cetak-kwitansi-rj-obat-print', ['data' => $data])->setPaper('A4');

        $filename = 'kwitansi-obat-' . ($hdr->reg_no ?? $rjNo) . '.pdf';

        return response()->streamDownload(fn() => print $pdf->output(), $filename, ['Content-Type' => 'application/pdf']);
    }
};
?>
<div></div>
