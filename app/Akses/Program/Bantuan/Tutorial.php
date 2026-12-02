<?php

/*
 * Hak akses program "Tutorial" — kelompok Bantuan. Isi tutorial: docs/tutorial/NN-*.md.
 * Semua role petugas boleh membaca (centang awal); atur di Role Control bila perlu.
 */

return [
    'nama' => 'Tutorial',
    'menu' => [
        ['group' => 'Bantuan', 'groupOrder' => 15, 'order' => 1, 'route' => 'bantuan.tutorial', 'aksi' => ['lihat'], 'title' => 'Tutorial SIKLIK', 'desc' => 'Belajar memakai siklik langkah demi langkah: setup, master, laboratorium, produk apotek, dan seterusnya', 'roles' => ['admin', 'dokter', 'perawat', 'apoteker', 'mr'], 'badge' => 'TUT'],
    ],
];
