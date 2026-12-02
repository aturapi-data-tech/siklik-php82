<?php

/*
 * Hal BERSAMA beberapa program yang TIDAK punya centang sendiri (pola sirus).
 *
 *  - Halaman bertab gabungan (Kasir): menu + tabnya mengikuti hak halaman asli tiap tab,
 *    yang didefinisikan di kelompok masing-masing (Rawat Jalan, Keuangan).
 *
 * Lihat App\Support\ProgramAkses & docs/standar-hak-akses.md.
 */

return [
    'judul' => 'Bersama',
    'program' => [
        'KasirGabungan',
    ],
];
