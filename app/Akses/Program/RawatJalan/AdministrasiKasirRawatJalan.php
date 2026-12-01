<?php

/*
 * Hak akses program "Administrasi & Kasir Rawat Jalan" — kelompok Rawat Jalan (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

use App\Support\AksiRole;

return [
    'nama' => 'Administrasi & Kasir Rawat Jalan',
    'menu' => [
        ['group' => 'Rawat Jalan', 'groupOrder' => 7, 'order' => 4, 'route' => 'transaksi.rj.antrian-kasir-rj', 'title' => 'Kasir Rawat Jalan', 'desc' => 'Antrian kasir — administrasi & pembayaran pasien rawat jalan', 'roles' => ['admin'], 'badge' => 'KSR-RJ'],
    ],
    'aksiKhusus' => [
        'administrasi.buka' => ['label' => 'Administrasi RJ: buka', 'roles' => AksiRole::ADMINISTRASI_BUKA],
        'administrasi.batalTransfer' => ['label' => 'Administrasi RJ: batal transfer', 'roles' => AksiRole::ADMINISTRASI_BATAL_TRANSFER],
    ],
];
