<?php

/*
 * Hak akses program "Master Wilayah" — kelompok Master (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

return [
    'nama' => 'Master Wilayah',
    'menu' => [
        ['group' => 'Master Wilayah', 'groupOrder' => 6, 'order' => 1, 'route' => 'master.provinsi', 'title' => 'Master Provinsi', 'desc' => 'Provinsi (BPS 2-digit) — wilayah pasien', 'roles' => ['admin'], 'badge' => 'Wilayah'],
        ['group' => 'Master Wilayah', 'groupOrder' => 6, 'order' => 2, 'route' => 'master.kabupaten', 'title' => 'Master Kabupaten', 'desc' => 'Kabupaten/kota (BPS 4-digit)', 'roles' => ['admin'], 'badge' => 'Wilayah'],
        ['group' => 'Master Wilayah', 'groupOrder' => 6, 'order' => 3, 'route' => 'master.kecamatan', 'title' => 'Master Kecamatan', 'desc' => 'Kecamatan (BPS 7-digit)', 'roles' => ['admin'], 'badge' => 'Wilayah'],
        ['group' => 'Master Wilayah', 'groupOrder' => 6, 'order' => 4, 'route' => 'master.desa', 'title' => 'Master Desa', 'desc' => 'Desa/kelurahan (BPS 10-digit)', 'roles' => ['admin'], 'badge' => 'Wilayah'],
    ],
];
