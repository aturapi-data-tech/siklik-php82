<?php

/*
 * Hak akses program "Sistem" — kelompok Sistem (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

return [
    'nama' => 'Sistem',
    'menu' => [
        ['group' => 'Sistem', 'groupOrder' => 14, 'order' => 1, 'route' => 'database-monitor.monitoring-dashboard', 'aksi' => ['lihat'], 'khusus' => ['killSession' => ['Kill Session Oracle', ['admin']]], 'title' => 'Oracle Session Monitor', 'desc' => 'Locks, long-running SQL & kill session', 'roles' => ['admin'], 'badge' => 'DB'],
        ['group' => 'Sistem', 'groupOrder' => 14, 'order' => 2, 'route' => 'database-monitor.monitoring-mount-control', 'aksi' => ['lihat', 'ubah'], 'title' => 'Mounting Control', 'desc' => 'Mount/unmount share folder jaringan (CIFS/SMB)', 'roles' => ['admin'], 'badge' => 'MNT'],
        ['group' => 'Sistem', 'groupOrder' => 14, 'order' => 3, 'route' => 'database-monitor.user-control', 'aksi' => ['lihat', 'tambah', 'ubah', 'hapus'], 'title' => 'User Control', 'desc' => 'Kelola user & hak akses sistem', 'roles' => ['admin'], 'badge' => 'USR'],
        ['group' => 'Sistem', 'groupOrder' => 14, 'order' => 4, 'route' => 'database-monitor.role-control', 'title' => 'Role Control', 'desc' => 'Kelola role & permission sistem', 'roles' => ['admin'], 'badge' => 'ROL'],
        ['group' => 'Sistem', 'groupOrder' => 14, 'order' => 5, 'route' => 'database-monitor.user-online', 'aksi' => ['lihat'], 'title' => 'User Online', 'desc' => 'Daftar user yang sedang aktif login (last_seen_at < threshold menit)', 'roles' => ['admin'], 'badge' => 'ONL'],
        ['group' => 'Sistem', 'groupOrder' => 14, 'order' => 6, 'route' => 'database-monitor.log-bpjs', 'aksi' => ['lihat'], 'title' => 'Log BPJS API', 'desc' => 'Riwayat pemanggilan PCare, Antrean FKTP & i-Care', 'roles' => ['admin'], 'badge' => 'LOG'],
        ['group' => 'Sistem', 'groupOrder' => 14, 'order' => 6, 'route' => 'database-monitor.log-cetak', 'aksi' => ['lihat'], 'title' => 'Log Cetak', 'desc' => 'Jejak setiap PDF yang dibuat: siapa mencetak, dokumen & pasien apa, kapan', 'roles' => ['admin'], 'badge' => 'CTK'],
        ['group' => 'Sistem', 'groupOrder' => 14, 'order' => 7, 'route' => 'database-monitor.integrasi', 'aksi' => ['lihat', 'ubah'], 'title' => 'Pengaturan Integrasi', 'desc' => 'Koneksi aplikasi luar: BPJS PCare/Sisrute/Antrean/i-Care, SATUSEHAT, Mindray, API SIKEU (menimpa .env)', 'roles' => ['admin'], 'badge' => 'INT'],
        ['group' => 'Sistem', 'groupOrder' => 14, 'order' => 8, 'route' => 'panduan-dev.struktur-tabel', 'aksi' => ['lihat'], 'title' => 'Struktur Tabel', 'desc' => 'Panduan dev: peta rename prefix SK, modul, relasi antar tabel & kolom (langsung dari Oracle)', 'roles' => ['admin'], 'badge' => 'DOC'],
        ['group' => 'Sistem', 'groupOrder' => 14, 'order' => 9, 'route' => 'panduan-dev.rujukan-kompetensi', 'aksi' => ['lihat'], 'title' => 'Rujukan Kompetensi', 'desc' => 'Panduan dev: alur SRBK FKTP (PCare-SISRUTE), endpoint, payload, katalog error & mode simulasi', 'roles' => ['admin'], 'badge' => 'DOC'],
        ['group' => 'Sistem', 'groupOrder' => 14, 'order' => 10, 'route' => 'panduan-dev.api-sikeu', 'aksi' => ['lihat'], 'title' => 'API SIKEU', 'desc' => 'Panduan dev: API baca-saja untuk aplikasi keuangan SIKEU — token JWT, akun, cabang jurnal, saldo awal', 'roles' => ['admin'], 'badge' => 'DOC'],
    ],
];
