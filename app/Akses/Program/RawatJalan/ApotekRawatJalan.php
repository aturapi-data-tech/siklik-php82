<?php

/*
 * Hak akses program "Apotek Rawat Jalan" — kelompok Rawat Jalan (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

return [
    'nama' => 'Apotek Rawat Jalan',
    'menu' => [
        ['group' => 'Rawat Jalan', 'groupOrder' => 7, 'order' => 5, 'route' => 'transaksi.rj.antrian-apotek-rj', 'title' => 'Antrian Apotek RJ', 'desc' => 'Antrian apotek khusus pasien rawat jalan', 'roles' => ['admin', 'apoteker'], 'badge' => 'APT-RJ'],
        ['group' => 'Apotek', 'groupOrder' => 8, 'order' => 1, 'route' => 'transaksi.apotek', 'title' => 'Antrian Apotek', 'desc' => 'Telaah resep & pelayanan kefarmasian', 'roles' => ['admin', 'apoteker'], 'badge' => 'APT'],
    ],
];
