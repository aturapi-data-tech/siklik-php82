<?php

/*
 * Hak akses program "Master Akuntansi" — kelompok Master (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

return [
    'nama' => 'Master Akuntansi',
    'menu' => [
        ['group' => 'Master Akuntansi', 'groupOrder' => 5, 'order' => 1, 'route' => 'master.group-akun', 'title' => 'Master Group Akun', 'desc' => 'Pengelompokan akun (Aktiva/Pasiva/Modal/Pendapatan/Biaya)', 'roles' => ['admin'], 'badge' => 'Akuntansi'],
        ['group' => 'Master Akuntansi', 'groupOrder' => 5, 'order' => 2, 'route' => 'master.akun', 'title' => 'Master Akun', 'desc' => 'Chart of accounts (skacc_accountses)', 'roles' => ['admin'], 'badge' => 'Akuntansi'],
        ['group' => 'Master Akuntansi', 'groupOrder' => 5, 'order' => 3, 'route' => 'master.tucico', 'title' => 'Master TUCICO', 'desc' => 'Pos kas transit non-transaksi (setoran/ambil kas)', 'roles' => ['admin'], 'badge' => 'Akuntansi'],
        ['group' => 'Master Akuntansi', 'groupOrder' => 5, 'order' => 4, 'route' => 'master.konf-akun-trans', 'title' => 'Master Konf. Akun Trx', 'desc' => 'Mapping akun-default per jenis transaksi (skacc_confacctxns)', 'roles' => ['admin'], 'badge' => 'Akuntansi'],
    ],
];
