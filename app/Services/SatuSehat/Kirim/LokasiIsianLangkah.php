<?php

namespace App\Services\SatuSehat\Kirim;

/**
 * Tempat petugas mengisi data tiap langkah kirim (layar → tab → bagian), untuk tab Status Kirim di Monitoring:
 * baris yang gagal langsung menunjukkan ke mana datanya harus dibetulkan. Hanya teks tampilan.
 *
 * Langkah baru di DaftarLangkahKirim → tambahkan lokasinya di sini. Nama tab diambil dari label di layar EMR.
 */
final class LokasiIsianLangkah
{
    private const RJ = [
        'encounter' => 'Pendaftaran RJ',
        'condition' => 'EMR RJ → Diagnosis (ICD-10)',
        'observation' => 'EMR RJ → Pemeriksaan → Umum',
        'head-to-toe' => 'EMR RJ → Pemeriksaan → Anatomi',
        'procedure' => 'EMR RJ → Diagnosis (Procedure ICD-9-CM)',
        'medication-request' => 'E-Resep RJ · kode KFA di Master Obat',
        'chief-complaint' => 'EMR RJ → Anamnesa (Keluhan Utama) · kode di Coding SATUSEHAT',
        'keluhan-penyerta' => 'Coding SATUSEHAT RJ → Anamnesa',
        'riwayat-penyakit' => 'EMR RJ → Anamnesa · kode di Coding SATUSEHAT',
        'riwayat-keluarga' => 'Coding SATUSEHAT RJ → Anamnesa',
        'riwayat-pengobatan' => 'Coding SATUSEHAT RJ → Anamnesa',
        'riwayat-perjalanan' => 'EMR RJ → Anamnesa (Riwayat Penyakit Sekarang)',
        'allergy' => 'EMR RJ → Anamnesa (Alergi) · kode di Coding SATUSEHAT',
        'medication-dispense' => 'Antrian Apotek RJ → Task 6 & 7',
        'lab' => 'Laboratorium (hasil selesai) · kode LOINC di Master Lab',
        'radiologi' => 'Radiologi (hasil bacaan)',
        'clinical-impression' => 'EMR RJ → Diagnosis (ICD-10)',
        'penilaian' => 'EMR RJ → Penilaian → Risiko Jatuh & Gizi',
        'nyeri-kesadaran' => 'EMR RJ → Penilaian → Nyeri · Pemeriksaan → Umum (kesadaran)',
        'status-psikologis' => 'EMR RJ → Anamnesa → Status Psikologis',
        'telaah-resep' => 'Antrian Apotek RJ → Telaah Resep',
        'prognosis' => 'EMR RJ → Perencanaan → Tindak Lanjut (Kondisi Pulang & Prognosis)',
        'rencana-rawat' => 'EMR RJ → Perencanaan → Terapi',
        'rencana-tindak-lanjut' => 'EMR RJ → Perencanaan → Tindak Lanjut (SKDP)',
        'kondisi-pulang' => 'EMR RJ → Perencanaan → Tindak Lanjut (Kondisi Pulang & Prognosis)',
        'encounter-selesai' => 'EMR RJ → Diagnosis & Tindak Lanjut (rujukan RBKP harus sudah terbit)',
        'resume-medis' => 'Disusun otomatis dari langkah yang sudah terkirim',
        'batal-layanan' => 'Menu Rujukan → Batal Layanan',
    ];

    public static function cari(string $jalur, string $namaLangkah): string
    {
        $lokasiPerLangkah = match ($jalur) {
            'RJ' => self::RJ,
            default => [],
        };

        return $lokasiPerLangkah[$namaLangkah] ?? '';
    }
}
