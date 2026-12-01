<?php

/*
 * Hak akses program "Pelayanan Rawat Jalan" — kelompok Rawat Jalan (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

return [
    'nama' => 'Pelayanan Rawat Jalan',
    'menu' => [
        ['group' => 'Rawat Jalan', 'groupOrder' => 7, 'order' => 3, 'route' => 'rawat-jalan.pelayanan', 'aksi' => ['lihat'], 'title' => 'Pelayanan Rawat Jalan', 'desc' => 'EMR poli — anamnesis, pemeriksaan, diagnosa & resep oleh dokter/perawat', 'roles' => ['admin', 'dokter', 'perawat'], 'badge' => 'PEL-RJ'],
    ],
    // Halaman daftar yang hanya membuka modul: tombolnya = aksi khusus emr.buka / dokumen.buka /
    // administrasi.buka / antrean.taskId (nama Gate lama, lihat berkas program masing-masing).
];
