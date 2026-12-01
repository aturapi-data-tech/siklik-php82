<?php

/*
 * Hak akses kelompok MASTER — SATU BERKAS PER PROGRAM di folder ini (lihat App\Support\ProgramAkses).
 *
 *  'menu'       : entri menu sidebar + Lihat/Tambah/Ubah/Hapus (+ 'khusus' tombol halaman).
 *  'aksiKhusus' : aksi di luar halaman (tombol di modal/EMR) — nama Gate => label, roles awal.
 *  'pintu'      : event pembuka modal => hak siapa saja yang sah membukanya.
 *
 * roles = CENTANG AWAL saja; sesudah permission dibuat (otomatis saat deploy) yang berlaku
 * centang Role Control. Pedoman: docs/standar-hak-akses.md.
 */

return [
    'judul' => 'Master',
    // Urutan = urutan tampil di Role Control. Nama berkas program di folder ini (tanpa .php).
    'program' => [
        'MasterKlinik',
        'MasterTarif',
        'MasterLaboratorium',
        'MasterApotek',
        'MasterAkuntansi',
        'MasterWilayah',
    ],
];
