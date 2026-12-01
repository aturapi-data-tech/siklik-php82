<?php

/*
 * Hak akses kelompok RAWAT JALAN — SATU BERKAS PER PROGRAM di folder ini (lihat App\Support\ProgramAkses).
 *
 *  'menu'       : entri menu sidebar + Lihat/Tambah/Ubah/Hapus (+ 'khusus' tombol halaman).
 *  'aksiKhusus' : aksi di luar halaman (tombol di modal/EMR) — nama Gate => label, roles awal.
 *  'pintu'      : event pembuka modal => hak siapa saja yang sah membukanya.
 *
 * roles = CENTANG AWAL saja; sesudah permission dibuat (otomatis saat deploy) yang berlaku
 * centang Role Control. Pedoman: docs/standar-hak-akses.md.
 */

return [
    'judul' => 'Rawat Jalan',
    // Urutan = urutan tampil di Role Control. Nama berkas program di folder ini (tanpa .php).
    'program' => [
        'BookingRawatJalan',
        'PendaftaranRawatJalan',
        'PelayananRawatJalan',
        'EmrRawatJalan',
        'ModulDokumenRawatJalan',
        'AdministrasiKasirRawatJalan',
        'ApotekRawatJalan',
    ],
];
