<?php

/*
 * Hak akses program "Master Apotek" — kelompok Master (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

return [
    'nama' => 'Master Apotek',
    'menu' => [
        ['group' => 'Master Apotek', 'groupOrder' => 4, 'order' => 1, 'route' => 'master.product', 'title' => 'Master Produk Apotek', 'desc' => 'Inventory obat & alkes', 'roles' => ['admin', 'apoteker'], 'badge' => 'Apotek'],
        ['group' => 'Master Apotek', 'groupOrder' => 4, 'order' => 2, 'route' => 'master.kategori', 'title' => 'Master Kategori Produk', 'desc' => 'Kategori obat/alkes/BHP', 'roles' => ['admin', 'apoteker'], 'badge' => 'Apotek'],
        ['group' => 'Master Apotek', 'groupOrder' => 4, 'order' => 3, 'route' => 'master.uom', 'title' => 'Master Satuan (UOM)', 'desc' => 'Satuan ukur (PCS, BOX, TAB, dll)', 'roles' => ['admin', 'apoteker'], 'badge' => 'Apotek'],
        ['group' => 'Master Apotek', 'groupOrder' => 4, 'order' => 4, 'route' => 'master.kemasan', 'title' => 'Master Kemasan', 'desc' => 'Kemasan obat (Tab/Cap/Btl/Box)', 'roles' => ['admin', 'apoteker'], 'badge' => 'Apotek'],
        ['group' => 'Master Apotek', 'groupOrder' => 4, 'order' => 5, 'route' => 'master.kasir', 'title' => 'Master Kasir', 'desc' => 'Data kasir untuk transaksi penjualan', 'roles' => ['admin', 'apoteker'], 'badge' => 'Apotek'],
        ['group' => 'Master Apotek', 'groupOrder' => 4, 'order' => 6, 'route' => 'master.supplier', 'title' => 'Master Supplier', 'desc' => 'Supplier obat & alkes (PBF)', 'roles' => ['admin', 'apoteker'], 'badge' => 'Apotek'],
        ['group' => 'Master Apotek', 'groupOrder' => 4, 'order' => 7, 'route' => 'master.customer', 'title' => 'Master Customer', 'desc' => 'Customer apotek (luar pasien klinik)', 'roles' => ['admin', 'apoteker'], 'badge' => 'Apotek'],
        ['group' => 'Master Apotek', 'groupOrder' => 4, 'order' => 8, 'route' => 'master.signa-catatan', 'title' => 'Master Catatan Khusus Signa', 'desc' => 'LOV catatan khusus signa untuk e-resep', 'roles' => ['admin', 'apoteker'], 'badge' => 'Apotek'],
        ['group' => 'Master Apotek', 'groupOrder' => 4, 'order' => 9, 'route' => 'master.prov-toko', 'title' => 'Provinsi (Apotek)', 'desc' => 'Provinsi untuk address customer/supplier', 'roles' => ['admin', 'apoteker'], 'badge' => 'Apotek'],
        ['group' => 'Master Apotek', 'groupOrder' => 4, 'order' => 10, 'route' => 'master.kota-toko', 'title' => 'Kota (Apotek)', 'desc' => 'Kota untuk address customer/supplier', 'roles' => ['admin', 'apoteker'], 'badge' => 'Apotek'],
        ['group' => 'Master Apotek', 'groupOrder' => 4, 'order' => 11, 'route' => 'master.product-non', 'title' => 'Master Produk Non-Medis', 'desc' => 'Barang non-medis (ATK/RT) — stok tunggal', 'roles' => ['admin', 'apoteker'], 'badge' => 'Apotek'],
    ],
];
