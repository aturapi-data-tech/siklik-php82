<?php

/*
 * Hak akses program "Kasir (gabungan)" — kelompok Bersama. Port sirus AntrianKasirGabungan.
 * 'gabungan' = route halaman asal tiap tab: halaman ini boleh dibuka bila user boleh Lihat salah satunya
 * (AksesHalaman::boleh), dan tiap tab hanya tampil bila boleh Lihat halaman asalnya.
 */

return [
    'nama' => 'Kasir (gabungan)',
    'menu' => [
        ['group' => 'Kasir', 'groupOrder' => 8.5, 'order' => 1, 'route' => 'kasir', 'aksi' => ['lihat'],
            'gabungan' => ['transaksi.rj.antrian-kasir-rj', 'keuangan.penerimaan-kas-tu', 'keuangan.pengeluaran-kas-tu',
                'keuangan.pembayaran-piutang-rj', 'keuangan.pembayaran-hutang-pbf', 'keuangan.pembayaran-hutang-non-medis',
                'keuangan.topup-supplier-pbf', 'keuangan.topup-supplier-non-medis'],
            'title' => 'Kasir', 'desc' => 'Satu halaman: kasir RJ, Cash In/Out, piutang, hutang & DP supplier',
            'roles' => ['admin'], 'badge' => 'KSR'],
    ],
];
