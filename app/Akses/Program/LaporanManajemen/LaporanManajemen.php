<?php

/*
 * Hak akses program "Laporan Manajemen" — kelompok Laporan Manajemen (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

use App\Support\AksiRole;

return [
    'nama' => 'Laporan Manajemen',
    'menu' => [
        ['group' => 'Laporan', 'groupOrder' => 12, 'order' => 1, 'route' => 'manajemen.laporan-kunjungan-rj', 'aksi' => ['lihat'], 'title' => 'Laporan Kunjungan RJ', 'desc' => 'Rekap kunjungan rawat jalan bulanan & tahunan — tren, klaim, breakdown poli', 'roles' => ['admin', 'mr'], 'badge' => 'LAP-RJ'],
        ['group' => 'Laporan', 'groupOrder' => 12, 'order' => 2, 'route' => 'manajemen.pendapatan-klinik', 'aksi' => ['lihat'], 'title' => 'Pendapatan Klinik', 'desc' => 'Rekap pendapatan RJ (jasa, obat, lab, dll) + penjualan bebas apotek — bulanan & tahunan', 'roles' => ['admin'], 'badge' => 'LAP-KEU'],
    ],
    'aksiKhusus' => [
        'laporan.pendapatan' => ['label' => 'Laporan: pendapatan klinik', 'roles' => AksiRole::LAPORAN_PENDAPATAN],
    ],
];
