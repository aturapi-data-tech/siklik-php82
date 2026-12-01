<?php

/*
 * Hak akses program "Master Laboratorium" — kelompok Master (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

return [
    'nama' => 'Master Laboratorium',
    'menu' => [
        ['group' => 'Master Laboratorium', 'groupOrder' => 3, 'order' => 1, 'route' => 'master.laborat', 'title' => 'Master Laboratorium', 'desc' => 'Kategori lab & item pemeriksaan + nilai normal', 'roles' => ['admin'], 'badge' => 'Lab'],
    ],
];
