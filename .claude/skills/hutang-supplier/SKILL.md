---
name: hutang-supplier
description: Arsitektur & jebakan siklus pembelian ke supplier di siklik — Penerimaan (Obat dari PBF / Barang Non-Medis), Pembayaran Hutang, Uang Muka (DP/Topup) + Kartu DP, hapus salah bayar — beserta dampaknya ke stok dan jurnal kas. WAJIB dibaca sebelum mengubah gudang/penerimaan-*, keuangan/pembayaran-hutang-*, keuangan/topup-supplier-*, keuangan/kartu-dp-supplier, atau tabel sktxn_rcv*/sktxn_cashout*.
---

# Hutang Supplier: Penerimaan → Hutang → Bayar (Kas / DP)

Port dari sirus-php82 (skill sirus `hutang-supplier`). Medis & non-medis **kembar**: tabel non-medis
bersufiks `NONS` (`sktxn_rcvhdrnons`, `sktxn_cashouthdrnons`, `sktxn_cashouthdrtopupnons`, …), sequence
`cashoutnon_seq` / `codtlnon_seq`. Jaga berkas kembar tetap kembar (diff setelah menormalkan nama).

## Beda dengan sirus (jangan disalin mentah)

- Kas sumber = **cara bayar** `CB_ID` (`skacc_carabayars.acc_id`), petugas = `KASIR_ID`
  (`auth()->user()->kasir_id`, divalidasi aktif di `skmst_kasirs`). Sirus memakai `acc_id` + `emp_id` + `shift`;
  siklik **tidak punya shift** di kas keluar.
- Saldo DP PBF = `SAH_VALUE_TOP` tahun terakhir (ditulis **Tutup Buku Tahunan**, kolom baru 2 Des 2026) + setor − pakai sejak
  1 Jan tahun itu + Σ SEMUA opname — pola sirus. `SAH_VALUE_TOP` TANPA opname (jangan dimasukkan: opname dobel). Baris
  `SAH_VALUE_TOP` NULL (ditulis sebelum kolom ada) diabaikan → semua transaksi. Non-medis tak punya tabel saldo awal → semua transaksi.
- `skmst_suppliers` tak punya tanda medis/nonmedis → tak ada filter jenis supplier.

## Tabel

| Tabel | Isi |
|---|---|
| `sktxn_rcvhdrs[nons]` | nota; `rcv_status` A daftar tunggu · H hutang · L lunas · F batal; `check_boxstatus`+`vcount` = pilihan & urutan klik di Pembayaran Hutang |
| `sktxn_cashouthdrs[nons]` | satu baris = satu pembayaran. `cashout_value` = bagian kas, `cashout_value_topup` = bagian DP |
| `sktxn_cashoutdtls[nons]` | nota yang ditutup sebuah kas keluar (bisa banyak) |
| `sktxn_rcvpayments` | nominal per nota per pembayaran — **tanpa** `cashout_no` (pasangan = rcv_no + detik sama) |
| `sktxn_cashouthdrtopups` / `…topupnons` | setoran DP, tidak terikat nota |
| `sktxn_sodpsupps` / `sktxn_sodpsuppnons` | opname saldo DP (koreksi bertanggal, TIDAK dijurnal) |

DDL: `database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 4h)` (juga akun **1153 UANG MUKA PEMBELIAN** + `skacc_confacctxns` conf 14).

**Saldo DP** — SATU rumus `App\Support\Keuangan\SaldoDpSupplier` (`saldo`, `rincian`, `rekapTahun`, `kartu`):
Σ setor − Σ `cashout_value_topup` + Σ opname. Jangan menulis ulang rumusnya di view.

## Jurnal (`App\Support\Keuangan\JurnalCabang`)

- "BAYAR RCV CASH OUT"/"BAYAR HUTANG RCV" (cermin view 6i): kas ↔ hutang conf 8 dari `cashout_value`. Baris
  bayar-dari-DP (`cashout_value` NULL + topup) **dikecualikan** di WHERE supaya tak muncul baris 0 di arus kas.
- Cabang WEB di akhir daftar: BAYAR PBF TOPUP (1153 K ↔ hutang D, kas tetap), BAYAR DIMUKA PBF (kas K ↔ 1153 D),
  dan kembaran NON MEDIS. Cabang baru selalu di AKHIR (API SIKEU memakai nomor urut).
- Penerimaan non-medis belum dijurnal (lihat docs/jurnal-keuangan.md).
- Tutup buku hutang (`TutupBukuSupplier`) mengurangi `cashout_value + cashout_value_topup`; ditulis / dihapus bersama buku lain lewat `TutupBukuTahunan`.

## Aturan

1. **DP tidak dicampur tunai** dalam satu kas keluar. DP → `cashout_value` NULL, `cashout_value_topup` = bayar,
   `cb_id` = cara bayar setoran DP terakhir supplier (NOT NULL; jurnal kas mengabaikannya).
2. Pakai DP: kunci baris `skmst_suppliers` (`lockForUpdate`), hitung ulang saldo di dalam transaksi.
   Hapus salah setor juga mengunci supplier dan ditolak bila saldo DP jadi minus.
3. Bayar tidak melebihi sisa hutang (layar merah + cek server setelah baris dikunci).
4. Hapus salah bayar = satu kas keluar UTUH + seluruh notanya; nilai = kas + DP; nota L → H.
   Angsuran awal dibatalkan lewat batal posting penerimaan, bukan di sini. Dua jalan masuk: riwayat per nota di
   jendela Proses Pembayaran (hanya nota H tercentang) dan jendela **Riwayat Bayar** per supplier (`bukaRiwayat`,
   semua kas keluar tahun berjalan termasuk nota L) — keduanya memanggil `hapusPembayaran()` yang sama.
5. Jangan pernah menghapus header kas keluar yang juga menutup nota lain.
6. `cashout_desc` maks 100 karakter (`mb_substr`).

## Menguji

Oracle lokal boleh ditulis, tapi uji di dalam `DB::beginTransaction()` … `DB::rollBack()` dengan `Livewire::test`.
Ukur `Jurnal::arusPerAkun(['1112','1153','2101'], hari, hari)` sebelum/sesudah: setor DP → kas K, 1153 D;
bayar DP → 1153 K, 2101 D, kas tetap; hapus → kembali tepat. Cek juga `SaldoKas::query('1112','D',…)` tak memuat
baris bernilai kosong, dan `php artisan siklik:verif-jurnal` tetap "Semua akun SAMA".
