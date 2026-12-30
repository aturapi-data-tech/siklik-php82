<?php

/*
 * Hak akses program "Rujukan & Bridging PCare" — kelompok Rujukan & Bridging BPJS (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

use App\Support\AksiRole;

return [
    'nama' => 'Rujukan & Bridging PCare',
    'menu' => [
        ['group' => 'Rujukan', 'groupOrder' => 13, 'order' => 2, 'route' => 'bridging.pcare', 'aksi' => ['lihat'],
            'khusus' => ['kirim' => ['Kirim / ubah / hapus data PCare (pendaftaran, kunjungan, tindakan, MCU, Prolanis)', ['admin', 'mr', 'perawat', 'dokter']]],
            'title' => 'Bridging PCare', 'desc' => 'Monitoring kirim pendaftaran/kunjungan PCare, tindakan, MCU, Prolanis & cek peserta BPJS', 'roles' => ['admin', 'mr', 'perawat', 'dokter'], 'badge' => 'PCR'],
        ['group' => 'Rujukan', 'groupOrder' => 13, 'order' => 1, 'route' => 'rujukan.keluar', 'aksi' => ['lihat'], 'title' => 'Rujukan Keluar', 'desc' => 'Pemantauan rujukan berbasis kompetensi yang dikirim dari EMR Rawat Jalan (PCare-SISRUTE)', 'roles' => ['admin', 'dokter', 'mr'], 'badge' => 'RJK'],
        ['group' => 'Rujukan', 'groupOrder' => 13, 'order' => 3, 'route' => 'bridging.satusehat', 'aksi' => ['lihat'], 'title' => 'Bridging SATUSEHAT', 'desc' => 'Capaian kirim kunjungan ke SATUSEHAT, status kirim tiap langkah (kirim ulang yang gagal), dan antrean otomatis', 'roles' => ['admin', 'mr'], 'badge' => 'SHT'],
        ['group' => 'Rujukan', 'groupOrder' => 13, 'order' => 4, 'route' => 'bridging.batal-layanan', 'aksi' => ['lihat'],
            'khusus' => ['batalkan' => ['Batal Layanan: batalkan data BPJS & SATUSEHAT kunjungan yang sudah Batal di kasir', ['admin']]],
            'title' => 'Batal Layanan', 'desc' => 'Kunjungan yang sudah Batal di kasir: batalkan datanya di BPJS (PCare & antrean) dan SATUSEHAT', 'roles' => ['admin'], 'badge' => 'BTL'],
    ],
    'aksiKhusus' => [
        'rujukan.kirim' => ['label' => 'Rujukan RBKP: kirim', 'roles' => AksiRole::RUJUKAN_KIRIM],
        'rujukan.batal' => ['label' => 'Rujukan RBKP: batalkan', 'roles' => AksiRole::RUJUKAN_BATAL],
    ],
];
