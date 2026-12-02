<?php

/*
 * Hak akses program "Master Klinik" — kelompok Master (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

return [
    'nama' => 'Master Klinik',
    'menu' => [
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 0, 'route' => 'master.identitas-klinik', 'title' => 'Identitas Klinik', 'desc' => 'Kop identitas klinik untuk header cetakan', 'roles' => ['admin'], 'badge' => 'Klinik'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 1, 'route' => 'master.poli', 'title' => 'Master Poli', 'desc' => 'Kelola data poli & ruangan klinik', 'roles' => ['admin'], 'badge' => 'Klinik'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 1.5, 'route' => 'master.ruangan', 'title' => 'Master Ruangan', 'desc' => 'Ruangan tujuan pengeluaran barang non-medis (poli & non-poli: IPS, TU, Lab)', 'roles' => ['admin'], 'badge' => 'Klinik'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 2, 'route' => 'master.dokter', 'title' => 'Master Dokter', 'desc' => 'Kelola data dokter & spesialis', 'roles' => ['admin'], 'badge' => 'Klinik'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 3, 'route' => 'master.pasien', 'title' => 'Master Pasien', 'desc' => 'Kelola data pasien & rekam medis', 'roles' => ['admin', 'mr'], 'badge' => 'Klinik'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 4, 'route' => 'master.diagnosa', 'title' => 'Master Diagnosa', 'desc' => 'Diagnosa ICD-10', 'roles' => ['admin'], 'badge' => 'Klinik'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 5, 'route' => 'master.procedure', 'title' => 'Master Prosedur', 'desc' => 'Prosedur medis ICD-9', 'roles' => ['admin'], 'badge' => 'Klinik'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 6, 'route' => 'master.radiologis', 'title' => 'Master Radiologi', 'desc' => 'Kelola data radiologi', 'roles' => ['admin'], 'badge' => 'Klinik'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 7, 'route' => 'master.others', 'title' => 'Master Lain-lain', 'desc' => 'Item layanan lain-lain (admin, dll)', 'roles' => ['admin'], 'badge' => 'Klinik'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 8, 'route' => 'master.agama', 'title' => 'Master Agama', 'desc' => 'Referensi agama pasien', 'roles' => ['admin'], 'badge' => 'Klinik'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 9, 'route' => 'master.pendidikan', 'title' => 'Master Pendidikan', 'desc' => 'Referensi pendidikan pasien', 'roles' => ['admin'], 'badge' => 'Klinik'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 10, 'route' => 'master.pekerjaan', 'title' => 'Master Pekerjaan', 'desc' => 'Referensi pekerjaan pasien', 'roles' => ['admin'], 'badge' => 'Klinik'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 11, 'route' => 'master.klaim', 'title' => 'Master Tipe Klaim', 'desc' => 'BPJS, Umum, Asuransi, dll', 'roles' => ['admin'], 'badge' => 'Klinik'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 12, 'route' => 'master.cara-masuk', 'title' => 'Master Cara Masuk', 'desc' => 'Datang sendiri, rujukan, emergency', 'roles' => ['admin'], 'badge' => 'Klinik'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 13, 'route' => 'master.cara-bayar', 'title' => 'Master Cara Bayar', 'desc' => 'Tunai, Transfer, BPJS, dll (skacc_carabayars)', 'roles' => ['admin'], 'badge' => 'Klinik'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 14, 'route' => 'master.cara-keluar', 'title' => 'Master Cara Keluar', 'desc' => 'Sembuh, rujuk, pulang paksa, dll', 'roles' => ['admin'], 'badge' => 'Klinik'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 15, 'route' => 'master.parameter', 'title' => 'Master Parameter', 'desc' => 'Parameter sistem & konfigurasi', 'roles' => ['admin'], 'badge' => 'Klinik'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 16, 'route' => 'master.medik', 'title' => 'Master Alat Medis', 'desc' => 'Tracking alat medis (kondisi, sertifikat, izin)', 'roles' => ['admin'], 'badge' => 'Klinik'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 17, 'route' => 'master.ref-bpjs', 'title' => 'Master Ref BPJS', 'desc' => 'Cache reference BPJS PCare (alergi, kesadaran, prognosa)', 'roles' => ['admin'], 'badge' => 'BPJS'],
        ['group' => 'Master Klinik', 'groupOrder' => 1, 'order' => 18, 'route' => 'master.jadwal-mingguan', 'title' => 'Jadwal Mingguan BPJS', 'desc' => 'Pull jadwal dokter per poli dari BPJS Antrean untuk 7 hari ke depan', 'roles' => ['admin', 'mr'], 'badge' => 'BPJS'],
    ],
];
