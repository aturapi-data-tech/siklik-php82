<?php

/*
 * Hak akses program "Apotek Rawat Jalan" — kelompok Rawat Jalan (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

return [
    'nama' => 'Apotek Rawat Jalan',
    'menu' => [
        ['group' => 'Rawat Jalan', 'groupOrder' => 7, 'order' => 5, 'route' => 'transaksi.rj.antrian-apotek-rj', 'aksi' => ['lihat'],
            'khusus' => [
                // Dulu literal Admin|Perawat|Apotek (Apotek → Apoteker).
                'bukaAdministrasi' => ['Buka Administrasi', ['admin', 'perawat', 'apoteker']],
                // Dulu tanpa cek (semua yang bisa membuka antrian).
                'taskIdApotek' => ['Task ID Apotek (6/7/Antrean)', ['admin', 'apoteker']],
                // Dulu tanpa cek (semua yang bisa membuka antrian). TTD-E telaah tetap khusus role Apoteker.
                'bukaTelaah' => ['Buka & simpan Telaah Resep/Obat', ['admin', 'apoteker']],
            ],
            'title' => 'Antrian Apotek RJ', 'desc' => 'Antrian apotek khusus pasien rawat jalan', 'roles' => ['admin', 'apoteker'], 'badge' => 'APT-RJ'],
        ['group' => 'Apotek', 'groupOrder' => 8, 'order' => 1, 'route' => 'transaksi.apotek', 'aksi' => ['lihat'], 'title' => 'Antrian Apotek', 'desc' => 'Telaah resep & pelayanan kefarmasian', 'roles' => ['admin', 'apoteker'], 'badge' => 'APT'],
    ],
    // Antrian Apotek (transaksi.apotek) memuat komponen Antrian Apotek RJ: tombolnya memakai hak
    // khusus halaman transaksi.rj.antrian-apotek-rj di atas. Telaah resep/obat = identitas profesi
    // (role Apoteker) di kode, bukan centang.
];
