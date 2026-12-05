<?php

/*
 * Hak akses program "Keuangan" — kelompok Keuangan (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

use App\Support\AksiRole;

return [
    'nama' => 'Keuangan',
    'menu' => [
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 1, 'route' => 'keuangan.penerimaan-kas-tu', 'aksi' => ['lihat', 'tambah', 'ubah'], 'title' => 'Penerimaan Kas TU', 'desc' => 'Catat penerimaan kas di luar transaksi pelayanan', 'roles' => ['admin'], 'badge' => 'CI'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 2, 'route' => 'keuangan.pengeluaran-kas-tu', 'aksi' => ['lihat', 'tambah', 'ubah'], 'title' => 'Pengeluaran Kas TU', 'desc' => 'Catat pengeluaran kas di luar transaksi pelayanan', 'roles' => ['admin'], 'badge' => 'CO'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 3, 'route' => 'keuangan.pembayaran-piutang-rj', 'aksi' => ['lihat', 'tambah', 'hapus'], 'title' => 'Pembayaran Piutang RJ', 'desc' => 'Pelunasan tagihan rawat jalan pasien yang masih piutang', 'roles' => ['admin'], 'badge' => 'PYR'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 4, 'route' => 'keuangan.pelunasan-kapitasi-bpjs', 'aksi' => ['lihat', 'tambah', 'hapus'], 'title' => 'Pelunasan Kapitasi BPJS', 'desc' => 'Tutup nota BPJS sebulan sekaligus ke akun 4103 + catat uang kapitasi cair', 'roles' => ['admin'], 'badge' => 'KAP'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 5, 'route' => 'keuangan.pembayaran-hutang-pbf', 'aksi' => ['lihat', 'tambah', 'hapus'], 'title' => 'Pembayaran Hutang PBF', 'desc' => 'Pelunasan / angsuran hutang ke supplier obat (PBF)', 'roles' => ['admin'], 'badge' => 'HTG'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 6, 'route' => 'keuangan.pembayaran-hutang-non-medis', 'aksi' => ['lihat', 'tambah', 'hapus'], 'title' => 'Pembayaran Hutang Non-Medis', 'desc' => 'Pelunasan / angsuran hutang ke supplier non-medis', 'roles' => ['admin'], 'badge' => 'HTG-N'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 7, 'route' => 'keuangan.topup-supplier-pbf', 'aksi' => ['lihat', 'tambah', 'hapus'], 'title' => 'Topup (DP) Supplier PBF', 'desc' => 'Setor uang muka ke supplier obat — dipakai melunasi hutang PBF', 'roles' => ['admin'], 'badge' => 'DP'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 8, 'route' => 'keuangan.topup-supplier-non-medis', 'aksi' => ['lihat', 'tambah', 'hapus'], 'title' => 'Topup (DP) Supplier Non-Medis', 'desc' => 'Setor uang muka ke supplier non-medis — dipakai melunasi hutang non-medis', 'roles' => ['admin'], 'badge' => 'DP-N'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 9, 'route' => 'keuangan.kartu-dp-supplier', 'aksi' => ['lihat', 'ubah'], 'title' => 'Kartu DP Supplier', 'desc' => 'Kartu saldo uang muka per supplier + opname saldo DP (khusus Admin)', 'roles' => ['admin'], 'badge' => 'KDP'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 10, 'route' => 'keuangan.saldo-kas', 'aksi' => ['lihat', 'ubah'], 'title' => 'Saldo Kas', 'desc' => 'Posisi saldo kas/bank per tanggal — admin bisa edit saldo awal tahun', 'roles' => ['admin'], 'badge' => 'SLD'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 11, 'route' => 'keuangan.buku-besar', 'aksi' => ['lihat'], 'title' => 'Buku Besar', 'desc' => 'Riwayat mutasi per akun per periode dgn saldo berjalan', 'roles' => ['admin'], 'badge' => 'BB'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 12, 'route' => 'keuangan.laba-rugi', 'aksi' => ['lihat'], 'title' => 'Laporan Laba Rugi', 'desc' => 'Laba/rugi bulanan & YTD — Penjualan − HPP − Biaya (template L1)', 'roles' => ['admin'], 'badge' => 'LR'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 13, 'route' => 'keuangan.neraca', 'aksi' => ['lihat'], 'title' => 'Laporan Neraca', 'desc' => 'Posisi keuangan per tanggal — Aktiva = Hutang + Ekuitas + Laba YTD', 'roles' => ['admin'], 'badge' => 'NRC'],
        ['group' => 'Keuangan', 'groupOrder' => 11, 'order' => 14, 'route' => 'keuangan.tutup-buku', 'aksi' => ['lihat', 'ubah'], 'title' => 'Tutup Buku Tahunan', 'desc' => 'Saldo awal tahun berikutnya: akun (Kas & Neraca), stok, hutang supplier PBF', 'roles' => ['admin'], 'badge' => 'TB'],
    ],
    // Kas TU: tambah = entri baru, ubah = Edit baris; hapus transaksi = aksi khusus kas.hapusTransaksi
    // (dipakai Penerimaan & Pengeluaran). Piutang/Hutang: tambah = centang nota + proses bayar,
    // hapus = hapus salah bayar. Pelunasan Kapitasi: tambah = lunaskan bulan, hapus = batal satu proses.
    // Topup DP: tambah = setor DP, hapus = hapus salah setor.
    // Kartu DP: ubah = opname saldo DP. Saldo Kas: ubah = edit saldo awal tahun.
    'aksiKhusus' => [
        'kas.hapusTransaksi' => ['label' => 'Kas TU: hapus transaksi penerimaan/pengeluaran', 'roles' => AksiRole::KAS_HAPUS_TRANSAKSI],
        'kas.opname' => ['label' => 'Saldo Kas: opname kas (catat selisih uang fisik)', 'roles' => AksiRole::KAS_OPNAME],
    ],
];
