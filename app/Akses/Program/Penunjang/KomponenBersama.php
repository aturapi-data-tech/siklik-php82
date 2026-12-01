<?php

/*
 * Hak akses "Komponen Bersama (Rekam Medis & Cetak)" — kelompok Penunjang (urutan & judul: _kelompok.php).
 * Format & pedoman: App\Support\ProgramAkses, docs/standar-hak-akses.md (bagian "Pintu modal").
 *
 * Komponen di resources/views/pages/components/** dipasang di banyak halaman dan dibuka lewat
 * event. Listener-nya bisa dipicu dari console browser, jadi dijaga PINTU = gabungan hak semua
 * pembuka sahnya (lolos bila punya salah satu). Tanpa menu/aksi khusus → tak tampil sebagai
 * blok di Role Control; yang dicentang tetap hak pembukanya masing-masing.
 *
 * Menambah pembuka baru ke salah satu event di bawah = tambahkan hak pembukanya di sini
 * (kalau lupa: pembuka ditolak 403 dan dicatat ke storage/logs/akses-halaman-*.log).
 */

return [
    'nama' => 'Komponen Bersama (Rekam Medis & Cetak)',
    'pintu' => [
        // Riwayat Rekam Medis (rekam-medis-display) dipasang di dalam EMR RJ dan E-Resep RJ;
        // modal preview kunjungan dibuka dari sana.
        'cetak-rekam-medis.open' => ['pintu:emr-rj.rekam-medis.open', 'pintu:emr-rj.eresep.open'],
        // Cetak e-resep: footer EMR (emr.cetakEresep) & Antrian Apotek RJ (tanpa tombol khusus).
        'cetak-eresep-rj.open' => ['emr.cetakEresep', 'transaksi.rj.antrian-apotek-rj.lihat'],
        // Etiket pasien: titik-3 Daftar RJ & Pelayanan RJ (tanpa tombol khusus).
        'cetak-etiket.open' => ['rawat-jalan.daftar.lihat', 'rawat-jalan.pelayanan.lihat'],
        // Kwitansi & etiket obat: dari dalam modal Administrasi RJ.
        'cetak-kwitansi.open' => ['pintu:emr-rj.administrasi.open'],
        'cetak-kwitansi-obat.open' => ['pintu:emr-rj.administrasi.open'],
        'cetak-etiket-obat.open' => ['pintu:emr-rj.administrasi.open'],
        // Formulir bertanda tangan: dari dalam Modul Dokumen RJ.
        'cetak-suket-sakit.open' => ['pintu:emr-rj.modul-dokumen.open'],
        'cetak-suket-sehat.open' => ['pintu:emr-rj.modul-dokumen.open'],
        'cetak-general-consent-rj.open' => ['pintu:emr-rj.modul-dokumen.open'],
        'cetak-inform-consent-rj.open' => ['pintu:emr-rj.modul-dokumen.open'],
        // Surat rujukan: layar Rujukan Keluar & panel Rujukan Kompetensi di dalam EMR RJ.
        'cetak-surat-rujukan-rj.open' => ['rujukan.keluar.lihat', 'pintu:emr-rj.rekam-medis.open'],
    ],
];
