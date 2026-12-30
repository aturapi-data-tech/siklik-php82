<?php

namespace App\Services\SatuSehat\BatalLayanan;

use App\Services\SatuSehat\HasilKirim;
use App\Services\SatuSehat\Kirim\KonteksKirim;
use App\Services\SatuSehat\StatusKirimSatuSehat;

/** Langkah Encounter RJ sesudah Batal Layanan (Task 99): Encounter dibatalkan terakhir, setelah semua layanannya beres. */
trait TundaBatalEncounterTrait
{
    /**
     * null = tidak ada layanan tersisa, Encounter boleh dibatalkan. Selain itu kunjungan dicatat ke daftar kerja
     * menu Batal Layanan (baris langkah `batal-layanan` di SKTXN_SATUSEHAT_KIRIMS).
     */
    protected function tundaBatalEncounterBilaLayananBelumBeres(KonteksKirim $konteks): ?HasilKirim
    {
        $jalur = $konteks->sumberData->jalur();
        $jumlahLayananBelumBeres = count(LayananTerkirim::layananBelumBeres((array) ($konteks->dataKunjungan['satusehat'] ?? [])));
        if ($jumlahLayananBelumBeres === 0) {
            return null;
        }
        StatusKirimSatuSehat::catat($jalur, $konteks->noKunjungan, LangkahBatalLayanan::NAMA,
            HasilKirim::dilewati("{$jumlahLayananBelumBeres} layanan menunggu dipilih petugas di menu Batal Layanan."));

        return HasilKirim::dilewati("Encounter belum dibatalkan — {$jumlahLayananBelumBeres} layanan terkirim perlu diselesaikan dulu di menu Batal Layanan.");
    }
}
