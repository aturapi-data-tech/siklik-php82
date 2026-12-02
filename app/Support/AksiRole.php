<?php

namespace App\Support;

/**
 * SUMBER TUNGGAL daftar role untuk aksi yang dibatasi — diklaster per maksud.
 *
 * Menggantikan literal berulang di blade/komponen:
 *   SEBELUM  @hasanyrole('Admin|Mr')                (tersebar, mudah melenceng)
 *   SESUDAH  @can('emr.logAktivitas')               (1 sumber)
 *
 * SEJAK 1 Des 2026 (model hak akses sirus): konstanta di sini hanya CENTANG AWAL. Tiap aksi
 * didaftarkan sebagai 'aksiKhusus' di berkas program app/Akses/Program/<Kelompok>/*.php,
 * `akses:sinkron` membuat permission bernama sama, dan yang berlaku adalah centang Role
 * Control (kolom Khusus). Gate didaftarkan otomatis dari khusus() di AppServiceProvider.
 * Pemakaian tetap sama:
 *   - Blade  : @can('dokumen.hapus') ... @endcan
 *   - Server : auth()->user()?->can('dokumen.hapus')  ← WAJIB juga, karena wire:click
 *              memanggil method publik dan guard blade saja bisa ditembus.
 *
 * ATURAN — SATU KONSTANTA PER MAKSUD, BUKAN PER DAFTAR ROLE. Dua aksi yang kebetulan
 * daftar role-nya sama tetap dipisah, supaya kelak bisa diberi role berbeda tanpa
 * menyentuh pemanggil.
 *
 * Role nyata di Oracle siklik (tabel ROLES): Admin, Apoteker, Dokter, Mr, Perawat.
 * Keputusan user 1 Des 2026: literal lama 'Apotek' → Apoteker; 'Tu', 'Kasir', 'Laboratorium',
 * 'Radiologi' (tak ada di tabel) → Admin saja. Role lain dicentang Admin di Role Control.
 *
 * Pola ditiru dari sirus-php82 (App\Support\AksiRole); klinik tidak punya role
 * "Manager", jadi padanan manajemen dokumen = Mr (rekam medis).
 */
class AksiRole
{
    /* ─────────────── MODUL DOKUMEN (formulir bertanda tangan) ─────────────── */

    /** Boleh MENGHAPUS entri dokumen (draft maupun terkunci). */
    public const DOKUMEN_HAPUS = ['Admin', 'Mr'];

    /** Boleh MEMBUKA KUNCI (mencabut TTD petugas) entri dokumen yang sudah final. */
    public const DOKUMEN_BUKA_KUNCI = ['Admin', 'Mr', 'Perawat'];

    /** Boleh membuka Modul Dokumen dari titik-3 Pelayanan RJ & footer EMR. */
    public const DOKUMEN_BUKA = ['Admin', 'Perawat', 'Dokter', 'Mr'];

    /* ─────────────────────────────── EMR RJ ─────────────────────────────── */

    /** Melihat Log Aktivitas EMR/Administrasi (jejak audit). */
    public const EMR_LOG_AKTIVITAS = ['Admin', 'Mr'];

    /** Membuka layar EMR pasien. */
    public const EMR_BUKA = ['Perawat', 'Dokter', 'Admin', 'Mr'];

    /** Membuka Administrasi pasien (kasir/biaya) dari EMR & titik-3. */
    public const ADMINISTRASI_BUKA = ['Admin', 'Perawat'];

    /** Cetak e-resep dari footer EMR. */
    public const EMR_CETAK_ERESEP = ['Perawat', 'Dokter', 'Admin', 'Mr'];

    /** Tombol i-Care BPJS di header EMR. */
    public const EMR_ICARE = ['Dokter', 'Admin'];

    /** Coding SATUSEHAT RJ — koding SNOMED/KFA sesudah pelayanan (layar coding-fhir-rj). */
    public const EMR_CODING_FHIR = ['Admin', 'Dokter', 'Perawat', 'Mr'];

    /* ──────────────── RUJUKAN BERBASIS KOMPETENSI (FKTP) ──────────────── */

    /**
     * Menerbitkan rujukan ke BPJS/SATUSEHAT dari panel Rujukan Kompetensi.
     * Keputusan merujuk adalah keputusan klinis, jadi dibatasi dokter (+Admin
     * untuk menambal kasus operasional).
     */
    public const RUJUKAN_KIRIM = ['Dokter', 'Admin'];

    /**
     * Membatalkan rujukan yang sudah terbit. Dipisah dari RUJUKAN_KIRIM karena
     * akibatnya jauh lebih besar: pembatalan FKTP ikut MENGHAPUS pendaftaran
     * PCare pasien, bukan cuma rujukannya.
     */
    public const RUJUKAN_BATAL = ['Admin', 'Mr'];

    /* ─────────────────── PENDAFTARAN & BPJS PCare (daftar RJ) ─────────────────── */

    /** Edit data pendaftaran RJ dari titik-3. */
    public const DAFTAR_EDIT = ['Mr', 'Admin'];

    /** Kirim pendaftaran ke PCare (retry manual). */
    public const PCARE_KIRIM_PENDAFTARAN = ['Admin', 'Mr', 'Perawat'];

    /** Kirim / edit / hapus kunjungan PCare. */
    public const PCARE_KELOLA_KUNJUNGAN = ['Admin', 'Dokter'];

    /** Lihat riwayat kunjungan peserta di PCare. */
    public const PCARE_LIHAT_RIWAYAT = ['Admin', 'Dokter', 'Mr', 'Perawat'];

    /** Tombol Task ID antrean di Pelayanan RJ. */
    public const ANTREAN_TASK_ID = ['Perawat', 'Admin'];

    /* ─────────────────────────── EMR: RESEP & PENUNJANG ─────────────────────────── */

    /** Menulis / mengubah e-resep (racikan & non racikan, tab Terapi). */
    public const ERESEP_TULIS = ['Dokter', 'Admin'];

    /** Salin resep dari riwayat rekam medis. */
    public const RM_SALIN_RESEP = ['Dokter', 'Admin', 'Perawat'];

    /** Membuka berkas hasil penunjang yang diunggah. */
    public const PENUNJANG_LIHAT_BERKAS = ['Perawat', 'Admin', 'Dokter'];

    /** Mengunggah / menghapus berkas penunjang. */
    public const PENUNJANG_UNGGAH = ['Perawat', 'Admin'];

    /** Unduh hasil radiologi di display rekam medis. */
    public const RADIOLOGI_LIHAT_HASIL = ['Dokter', 'Admin', 'Perawat'];

    /** Buka rincian hasil lab di display rekam medis. */
    public const LAB_LIHAT_HASIL = ['Dokter', 'Admin', 'Perawat'];

    /** Cetak hasil laboratorium. */
    public const LAB_CETAK = ['Dokter', 'Admin'];

    /* ────────────────────────── GUDANG, KAS, LAPORAN ────────────────────────── */

    /** Kartu stok obat (gudang medis). */
    public const GUDANG_MEDIS = ['Admin', 'Apoteker'];

    /** Gudang non-medis: penerimaan & kartu stok ATK/RT. */
    public const GUDANG_NON_MEDIS = ['Admin'];

    /** Hapus penerimaan obat dari PBF. */
    public const GUDANG_HAPUS_PENERIMAAN = ['Admin'];

    /** Hapus transaksi penerimaan / pengeluaran kas TU. */
    public const KAS_HAPUS_TRANSAKSI = ['Admin'];

    /** Saldo Kas: opname kas — catat selisih uang fisik vs sistem (Kas TU OPNL/OPNK). */
    public const KAS_OPNAME = ['Admin'];

    /** Laporan pendapatan klinik. */
    public const LAPORAN_PENDAPATAN = ['Admin'];

    /* ──────────────────────────── ADMIN SAJA (pendaftaran) ──────────────────────────── */

    /** Kirim/lihat data kunjungan ke SATUSEHAT dari titik-3 Daftar RJ. */
    public const SATUSEHAT_KIRIM = ['Admin'];

    /** Batal antrean (task-id 99) di Daftar RJ & Antrian Apotek. */
    public const ANTREAN_BATAL = ['Admin'];

    /**
     * Katalog aksi khusus dari berkas program (kunci 'aksiKhusus'): nama Gate => label, roles
     * awal, program, kelompok. Dibaca AksesHalaman::bolehKhusus(), akses:sinkron, Role Control.
     *
     * @return array<string, array{label: string, roles: array<int, string>, program: string, kelompok: string, area: string}>
     */
    public static function khusus(): array
    {
        return array_map(fn (array $aksi) => $aksi + ['area' => $aksi['program']], ProgramAkses::aksiKhusus());
    }
}
