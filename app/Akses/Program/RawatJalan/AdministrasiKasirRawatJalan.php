<?php

/*
 * Hak akses program "Administrasi & Kasir Rawat Jalan" — kelompok Rawat Jalan (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

use App\Support\AksiRole;

return [
    'nama' => 'Administrasi & Kasir Rawat Jalan',
    'menu' => [
        ['group' => 'Rawat Jalan', 'groupOrder' => 7, 'order' => 4, 'route' => 'transaksi.rj.antrian-kasir-rj', 'aksi' => ['lihat'],
            'khusus' => ['bukaAdministrasi' => ['Buka Administrasi', ['admin']]],
            'title' => 'Kasir Rawat Jalan', 'desc' => 'Antrian kasir — administrasi & pembayaran pasien rawat jalan', 'roles' => ['admin'], 'badge' => 'KSR-RJ'],
    ],
    'aksiKhusus' => [
        'administrasi.buka' => ['label' => 'Administrasi RJ: buka', 'roles' => AksiRole::ADMINISTRASI_BUKA],
        // Dulu literal Admin|Tu (Tu tidak ada → Admin).
        'administrasi.batalTransaksi' => ['label' => 'Administrasi RJ: batal pembayaran (Lunas → Aktif)', 'roles' => ['Admin']],
        // Konsep sirus: membatalkan KUNJUNGAN (status Batal/F) hanya di Administrasi, hanya bila belum ada layanan;
        // Daftar RJ tidak menghapus. Task ID 99 (batal antrean BPJS) terpisah & tak mengubah status kunjungan.
        'administrasi.batalKunjungan' => ['label' => 'Administrasi RJ: batal kunjungan (status Batal)', 'roles' => ['Admin']],
        'administrasi.kembalikanBatal' => ['label' => 'Antrian Kasir RJ: kembalikan kunjungan Batal ke antrian', 'roles' => ['Admin']],
        // Dulu tanpa cek: siapa pun yang bisa membuka Administrasi (Pelayanan, Kasir, Antrian Apotek).
        'administrasi.posting' => ['label' => 'Administrasi RJ: post transaksi kasir (bayar)', 'roles' => ['Admin', 'Perawat', 'Apoteker']],
    ],
    'pintu' => [
        // Modal Administrasi RJ dibuka dari Pelayanan RJ & EMR (administrasi.buka), Kasir RJ, Antrian Apotek RJ.
        // Tab di dalamnya (jasa, obat, lab, rad, lain-lain, kasir) menyimpan dengan pintu yang sama.
        'emr-rj.administrasi.open' => [
            'administrasi.buka',
            'transaksi.rj.antrian-kasir-rj.bukaAdministrasi',
            'transaksi.rj.antrian-apotek-rj.bukaAdministrasi',
        ],
    ],
];
