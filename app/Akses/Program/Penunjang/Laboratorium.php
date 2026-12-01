<?php

/*
 * Hak akses program "Laboratorium & Penunjang" — kelompok Penunjang (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

use App\Support\AksiRole;

return [
    'nama' => 'Laboratorium & Penunjang',
    'menu' => [
        ['group' => 'Penunjang', 'groupOrder' => 9, 'order' => 1, 'route' => 'transaksi.penunjang.laborat', 'aksi' => ['lihat', 'ubah'],
         // ubah = proses administrasi, input/simpan hasil, item/obat/pemeriksaan luar, kesimpulan.
         'khusus' => ['batal' => ['Batalkan Transaksi', ['admin']]],
         'title' => 'Transaksi Laboratorium', 'desc' => 'Input hasil pemeriksaan laboratorium pasien', 'roles' => ['admin'], 'badge' => 'LAB'],
    ],
    'aksiKhusus' => [
        'penunjang.lihatBerkas' => ['label' => 'Penunjang: lihat berkas upload', 'roles' => AksiRole::PENUNJANG_LIHAT_BERKAS],
        'penunjang.unggah' => ['label' => 'Penunjang: upload/hapus berkas', 'roles' => AksiRole::PENUNJANG_UNGGAH],
        'radiologi.lihatHasil' => ['label' => 'Radiologi: lihat hasil', 'roles' => AksiRole::RADIOLOGI_LIHAT_HASIL],
        'lab.lihatHasil' => ['label' => 'Laboratorium: lihat hasil', 'roles' => AksiRole::LAB_LIHAT_HASIL],
        'lab.cetak' => ['label' => 'Laboratorium: cetak hasil', 'roles' => AksiRole::LAB_CETAK],
    ],
];
