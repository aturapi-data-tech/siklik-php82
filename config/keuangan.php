<?php

/*
 * Konfigurasi jurnal keuangan siklik (App\Support\Keuangan) — lihat docs/jurnal-keuangan.md.
 */

return [

    /*
     * Akun HUTANG SUPPLIER NON-MEDIS untuk cabang jurnal "BAYAR NON MEDIS" (bayar hutang non-medis →
     * kas kredit, akun ini debit). siklik tidak punya baris konfigurasinya di skacc_confacctxns
     * (sirus memakai conf RCVNON1). Urutan penyelesaian di Jurnal::konfigurasiAkun():
     *   1. baris skacc_confacctxns conf_id = 'HUTANG_NON_MEDIS' bila kelak dibuat (menang);
     *   2. nilai di bawah (env KEUANGAN_AKUN_HUTANG_NON_MEDIS), mis. '2104' UTANG JANGKA PENDEK LAIN-LAIN;
     *   3. kosong → akun conf 8 HUTANG (2101 UTANG DAGANG di dev) — sama dengan hutang PBF.
     * KEPUTUSAN USER TERBUKA: penerimaan non-medis belum dijurnal, jadi akun ini hanya menerima debit.
     */
    'akun_hutang_non_medis' => env('KEUANGAN_AKUN_HUTANG_NON_MEDIS'),

    /*
     * HPP otomatis di Laporan Laba Rugi & estimasi HPP di Neraca (App\Support\Keuangan\Hpp: stok awal + pembelian
     * − stok akhir). KEPUTUSAN USER 2026-12-02: dimatikan sampai stock opname rutin — tanpa opname nilai stok akhir
     * kacau (HPP 2026 terhitung −38,9 M). Selama mati, HPP hanya dari Override manual di Laba Rugi.
     * Tutup buku & jurnal 1 Desember (Jurnal cabang semu HPP) TIDAK dipengaruhi saklar ini.
     */
    'hpp_otomatis' => (bool) env('KEUANGAN_HPP_OTOMATIS', false),

];
