<?php

/*
 * Hak akses program "Modul Dokumen Rawat Jalan" — kelompok Rawat Jalan (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md.
 */

use App\Support\AksiRole;

return [
    'nama' => 'Modul Dokumen Rawat Jalan',
    'aksiKhusus' => [
        'dokumen.buka' => ['label' => 'Modul Dokumen: buka', 'roles' => AksiRole::DOKUMEN_BUKA],
        'dokumen.hapus' => ['label' => 'Modul Dokumen: hapus entri', 'roles' => AksiRole::DOKUMEN_HAPUS],
        'dokumen.bukaKunci' => ['label' => 'Modul Dokumen: buka kunci TTD', 'roles' => AksiRole::DOKUMEN_BUKA_KUNCI],
    ],
    'pintu' => [
        // Dibuka dari titik-3 Pelayanan RJ & footer EMR RJ (keduanya dokumen.buka).
        'emr-rj.modul-dokumen.open' => ['dokumen.buka'],
    ],
];
