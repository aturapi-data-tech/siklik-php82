<?php

/*
 * Hak akses program "Gudang" — kelompok Gudang (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

use App\Support\AksiRole;

return [
    'nama' => 'Gudang',
    'menu' => [
        ['group' => 'Gudang', 'groupOrder' => 10, 'order' => 1, 'route' => 'gudang.penerimaan-medis', 'title' => 'Obat dari PBF', 'desc' => 'Penerimaan obat dari PBF / Supplier (Gudang Medis)', 'roles' => ['admin', 'apoteker'], 'badge' => 'RCV'],
        ['group' => 'Gudang', 'groupOrder' => 10, 'order' => 2, 'route' => 'gudang.penerimaan-non-medis', 'title' => 'Barang Non-Medis dari Supplier', 'desc' => 'Penerimaan barang non-medis (ATK/RT) — stok tunggal tanpa transfer', 'roles' => ['admin'], 'badge' => 'RCV-N'],
        ['group' => 'Gudang', 'groupOrder' => 10, 'order' => 3, 'route' => 'gudang.kartu-stock', 'aksi' => ['lihat'], 'title' => 'Kartu Stock', 'desc' => 'Riwayat mutasi stok per produk per tahun', 'roles' => ['admin', 'apoteker'], 'badge' => 'STK'],
        ['group' => 'Gudang', 'groupOrder' => 10, 'order' => 4, 'route' => 'gudang.kartu-stock-non', 'aksi' => ['lihat'], 'title' => 'Kartu Stock — Non-Medis', 'desc' => 'Riwayat mutasi stok barang non-medis per produk per tahun', 'roles' => ['admin'], 'badge' => 'STK-N'],
    ],
    'aksiKhusus' => [
        'gudang.medis' => ['label' => 'Gudang: transaksi medis', 'roles' => AksiRole::GUDANG_MEDIS],
        'gudang.nonMedis' => ['label' => 'Gudang: transaksi non-medis', 'roles' => AksiRole::GUDANG_NON_MEDIS],
        'gudang.hapusPenerimaan' => ['label' => 'Gudang: hapus penerimaan', 'roles' => AksiRole::GUDANG_HAPUS_PENERIMAAN],
    ],
];
