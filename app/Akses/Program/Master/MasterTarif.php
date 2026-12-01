<?php

/*
 * Hak akses program "Master Tarif" — kelompok Master (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

return [
    'nama' => 'Master Tarif',
    'menu' => [
        ['group' => 'Master Tarif', 'groupOrder' => 2, 'order' => 1, 'route' => 'master.jasa-dokter', 'title' => 'Master Jasa Dokter', 'desc' => 'Tarif jasa dokter untuk billing', 'roles' => ['admin'], 'badge' => 'Tarif'],
        ['group' => 'Master Tarif', 'groupOrder' => 2, 'order' => 2, 'route' => 'master.jasa-karyawan', 'title' => 'Master Jasa Karyawan', 'desc' => 'Tarif jasa karyawan (admin/RM/kasir)', 'roles' => ['admin'], 'badge' => 'Tarif'],
        ['group' => 'Master Tarif', 'groupOrder' => 2, 'order' => 3, 'route' => 'master.jasa-paramedis', 'title' => 'Master Jasa Paramedis', 'desc' => 'Tarif jasa paramedis (perawat/bidan/injeksi)', 'roles' => ['admin'], 'badge' => 'Tarif'],
    ],
];
