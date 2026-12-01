<?php

/*
 * Hak akses program "Keuangan" — kelompok Keuangan (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

use App\Support\AksiRole;

return [
    'nama' => 'Keuangan',
    'menu' => [
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 1, 'route' => 'keuangan.penerimaan-kas-tu', 'title' => 'Penerimaan Kas TU', 'desc' => 'Catat penerimaan kas di luar transaksi pelayanan', 'roles' => ['admin'], 'badge' => 'CI'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 2, 'route' => 'keuangan.pengeluaran-kas-tu', 'title' => 'Pengeluaran Kas TU', 'desc' => 'Catat pengeluaran kas di luar transaksi pelayanan', 'roles' => ['admin'], 'badge' => 'CO'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 3, 'route' => 'keuangan.pembayaran-piutang-rj', 'title' => 'Pembayaran Piutang RJ', 'desc' => 'Pelunasan tagihan rawat jalan pasien yang masih piutang', 'roles' => ['admin'], 'badge' => 'PYR'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 4, 'route' => 'keuangan.pembayaran-hutang-pbf', 'title' => 'Pembayaran Hutang PBF', 'desc' => 'Pelunasan / angsuran hutang ke supplier obat (PBF)', 'roles' => ['admin'], 'badge' => 'HTG'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 5, 'route' => 'keuangan.pembayaran-hutang-non-medis', 'title' => 'Pembayaran Hutang Non-Medis', 'desc' => 'Pelunasan / angsuran hutang ke supplier non-medis', 'roles' => ['admin'], 'badge' => 'HTG-N'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 6, 'route' => 'keuangan.saldo-kas', 'title' => 'Saldo Kas', 'desc' => 'Posisi saldo kas/bank per tanggal — admin bisa edit saldo awal tahun', 'roles' => ['admin'], 'badge' => 'SLD'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 7, 'route' => 'keuangan.buku-besar', 'aksi' => ['lihat'], 'title' => 'Buku Besar', 'desc' => 'Riwayat mutasi per akun per periode dgn saldo berjalan', 'roles' => ['admin'], 'badge' => 'BB'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 8, 'route' => 'keuangan.laba-rugi', 'aksi' => ['lihat'], 'title' => 'Laporan Laba Rugi', 'desc' => 'Laba/rugi bulanan & YTD — Penjualan − HPP − Biaya (template L1)', 'roles' => ['admin'], 'badge' => 'LR'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 9, 'route' => 'keuangan.neraca', 'aksi' => ['lihat'], 'title' => 'Laporan Neraca', 'desc' => 'Posisi keuangan per tanggal — Aktiva = Hutang + Ekuitas + Laba YTD', 'roles' => ['admin'], 'badge' => 'NRC'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 10, 'route' => 'keuangan.tutup-buku', 'aksi' => ['lihat', 'ubah'], 'title' => 'Tutup Buku Tahunan', 'desc' => 'Saldo awal tahun berikutnya: akun (Kas & Neraca), stok, hutang supplier PBF', 'roles' => ['admin'], 'badge' => 'TB'],
    ],
    'aksiKhusus' => [
        'kas.hapusTransaksi' => ['label' => 'Kas TU: hapus transaksi', 'roles' => AksiRole::KAS_HAPUS_TRANSAKSI],
    ],
];
