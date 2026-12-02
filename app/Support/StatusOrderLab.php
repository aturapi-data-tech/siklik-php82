<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Status & ringkasan hasil order lab per No. Lab (sktxn_checkuphdrs.checkup_no) — untuk daftar order
 * di EMR (Pelayanan Penunjang), supaya dokter melihat apakah hasil sudah keluar tanpa membuka modul lab.
 *
 * Status checkup: P Terdaftar (menunggu Proses Administrasi) · C Proses (biaya masuk, hasil diisi) ·
 * H Selesai (hasil terkunci) · F Batal. Penanda hasil: H Tinggi · L Rendah · R Abnormal · B Borderline;
 * hasil terisi TANPA penanda = Normal (Normal sengaja disimpan NULL, lihat skill laborat).
 */
final class StatusOrderLab
{
    public const LABEL = ['P' => 'Terdaftar', 'C' => 'Proses', 'H' => 'Selesai', 'F' => 'Batal'];

    public const PENANDA = ['H' => 'Tinggi', 'L' => 'Rendah', 'R' => 'Abnormal', 'B' => 'Borderline'];

    /**
     * @param  list<string|int>  $nomorLab
     * @return array<string, array{status: string, label: string, hasil: list<array{item: string, hasil: string, satuan: string, penanda: string}>}>
     */
    public static function untuk(array $nomorLab): array
    {
        $nomorLab = array_values(array_unique(array_filter(array_map('strval', $nomorLab), fn ($no) => $no !== '')));
        if ($nomorLab === []) {
            return [];
        }

        $hasil = [];
        foreach (DB::table('sktxn_checkuphdrs')->whereIn('checkup_no', $nomorLab)->get(['checkup_no', 'checkup_status']) as $hdr) {
            $status = (string) $hdr->checkup_status;
            $hasil[(string) $hdr->checkup_no] = ['status' => $status, 'label' => self::LABEL[$status] ?? $status, 'hasil' => []];
        }

        $selesai = array_keys(array_filter($hasil, fn ($baris) => $baris['status'] === 'H'));
        if ($selesai !== []) {
            $detail = DB::table('sktxn_checkupdtls as d')
                ->join('skmst_clabitems as i', 'i.clabitem_id', '=', 'd.clabitem_id')
                ->whereIn('d.checkup_no', $selesai)
                ->orderBy('d.checkup_dtl')
                ->get(['d.checkup_no', 'i.clabitem_desc', 'd.lab_result', 'd.lab_result_status', 'i.unit_desc', 'i.unit_convert', 'i.lowhigh_status']);
            foreach ($detail as $baris) {
                $teks = HasilLab::teksTampil($baris->lab_result, $baris->unit_convert, $baris->lowhigh_status);
                $penanda = (string) ($baris->lab_result_status ?? '');
                $hasil[(string) $baris->checkup_no]['hasil'][] = [
                    'item' => trim((string) $baris->clabitem_desc),
                    'hasil' => $teks,
                    'satuan' => $teks !== '' ? trim((string) ($baris->unit_desc ?? '')) : '',
                    'penanda' => $teks === '' ? '' : (self::PENANDA[$penanda] ?? 'Normal'),
                ];
            }
        }

        return $hasil;
    }
}
