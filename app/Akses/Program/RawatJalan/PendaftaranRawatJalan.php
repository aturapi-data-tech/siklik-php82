<?php

/*
 * Hak akses program "Pendaftaran Rawat Jalan" — kelompok Rawat Jalan (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

use App\Support\AksiRole;

return [
    'nama' => 'Pendaftaran Rawat Jalan',
    'menu' => [
        ['group' => 'Rawat Jalan', 'groupOrder' => 7, 'order' => 2, 'route' => 'rawat-jalan.daftar', 'aksi' => ['lihat', 'tambah'], 'title' => 'Daftar Rawat Jalan', 'desc' => 'Pendaftaran & manajemen pasien poli rawat jalan harian', 'roles' => ['admin', 'mr'], 'badge' => 'RJ'],
    ],
    'aksiKhusus' => [
        'daftar.edit' => ['label' => 'Daftar RJ: ubah pendaftaran', 'roles' => AksiRole::DAFTAR_EDIT],
        'daftar.hapus' => ['label' => 'Daftar RJ: hapus/batal pendaftaran', 'roles' => AksiRole::DAFTAR_HAPUS],
        'antrean.taskId' => ['label' => 'Antrean FKTP: kirim task ID', 'roles' => AksiRole::ANTREAN_TASK_ID],
        'antrean.batal' => ['label' => 'Antrean FKTP: batal antrean', 'roles' => AksiRole::ANTREAN_BATAL],
        'pcare.kirimPendaftaran' => ['label' => 'PCare: kirim pendaftaran', 'roles' => AksiRole::PCARE_KIRIM_PENDAFTARAN],
        // Dulu literal: Mr boleh Task ID poli di Daftar RJ hanya bila kunjungan punya order lab/rad.
        'antrean.taskIdPenunjang' => ['label' => 'Antrean FKTP: kirim task ID (kunjungan ber-order lab/rad saja)', 'roles' => ['Mr']],
    ],
    // Ubah/Hapus pendaftaran = aksi khusus daftar.edit / daftar.hapus (nama Gate lama), jadi
    // kolom Ubah/Hapus halaman tidak dipakai ('aksi' di atas).
    'pintu' => [
        // Host Task ID poli (TaskId4/5/Antrean) dipakai Daftar RJ & Pelayanan RJ.
        'task-id-poli-proses-rj' => ['antrean.taskId', 'antrean.taskIdPenunjang'],
    ],
];
