<?php

/*
 * Hak akses program "EMR Rawat Jalan" — kelompok Rawat Jalan (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

use App\Support\AksiRole;

return [
    'nama' => 'EMR Rawat Jalan',
    'aksiKhusus' => [
        'emr.buka' => ['label' => 'EMR: buka EMR pasien', 'roles' => AksiRole::EMR_BUKA],
        'emr.logAktivitas' => ['label' => 'EMR: lihat log aktivitas', 'roles' => AksiRole::EMR_LOG_AKTIVITAS],
        'emr.cetakEresep' => ['label' => 'EMR: cetak e-resep', 'roles' => AksiRole::EMR_CETAK_ERESEP],
        'emr.icare' => ['label' => 'EMR: i-Care BPJS', 'roles' => AksiRole::EMR_ICARE],
        'rj.emr.codingFhir' => ['label' => 'EMR RJ: Coding SATUSEHAT (koding SNOMED/KFA sesudah pelayanan)', 'roles' => AksiRole::EMR_CODING_FHIR],
        'eresep.tulis' => ['label' => 'E-Resep: tambah/hapus obat', 'roles' => AksiRole::ERESEP_TULIS],
        'rm.salinResep' => ['label' => 'Rekam Medis: copy resep ke kunjungan ini', 'roles' => AksiRole::RM_SALIN_RESEP],
        'satusehat.kirim' => ['label' => 'SATUSEHAT: kirim data kunjungan', 'roles' => AksiRole::SATUSEHAT_KIRIM],
        'pcare.kelolaKunjungan' => ['label' => 'PCare: kirim/edit/hapus kunjungan', 'roles' => AksiRole::PCARE_KELOLA_KUNJUNGAN],
        'pcare.lihatRiwayat' => ['label' => 'PCare: lihat riwayat kunjungan peserta', 'roles' => AksiRole::PCARE_LIHAT_RIWAYAT],
    ],
    'pintu' => [
        // EMR dibuka dari Pelayanan RJ (dan dibuka ulang dari E-Resep sesudah simpan).
        // Seksi EMR (anamnesa, pemeriksaan, ...) menyimpan dengan pintu yang sama.
        'emr-rj.rekam-medis.open' => ['emr.buka'],
        // E-Resep: tombol di tab Terapi (eresep.tulis) & Copy Resep di riwayat rekam medis (rm.salinResep).
        'emr-rj.eresep.open' => ['eresep.tulis', 'rm.salinResep'],
    ],
];
