---
name: laborat
description: Arsitektur & jebakan modul Laboratorium siklik (SKMST_CLABITEMS / SKMST_CLABITEM_KATEGORIS / SKTXN_CHECKUP*, jenis nilai rujukan Kuantitatif/Kualitatif/Semikuantitatif, status H/L/R/B, unit_convert, Mindray, Simpan Hasil). Baca sebelum menambah/mengubah apa pun soal lab — master item, input/tampilan/cetak hasil, penilaian normal/kritis, kirim SATUSEHAT lab.
---

# Modul Laboratorium (siklik-php82)

Dok lengkap: **`docs/laborat-architecture.md`**. Model diport dari sirus-php82 (commit 91692c460, c67d0ccad, 169b36107).

## Jebakan utama

1. **Jenis nilai rujukan ada TIGA** (`skmst_clabitems.lowhigh_status`): `'Y'` Kuantitatif (batas angka), NULL/`'N'`
   Kualitatif (teks `normal_m/f`), **`'K'` Semikuantitatif** (tabel `SKMST_CLABITEM_KATEGORIS`, kode tunggal
   `App\Support\KategoriNilaiRujukanLab`). Konsumen yang menampilkan status WAJIB mengenal `'K'` dan status hasil
   **`'B'` Borderline** (layar petugas, display RM, cetakan). Jangan menulis ulang logika kategori — panggil
   `statusHasil()`, `labelHasil()`, `kritis()`, `bakukanHasil()`, `pilihanBaku()`, `pilihanTertutup()`.

2. **`unit_convert` hanya untuk TAMPILAN.** `lab_result` & `low/high_limit_*` disimpan ANGKA ALAT. Penilaian H/L
   memakai angka alat langsung (manual & Mindray sama). Jangan membagi/mengalikan `unit_convert` saat menilai; tampilan
   lewat `App\Support\HasilLab` (aktif hanya bila `lowhigh_status='Y'`).

3. **Normal disimpan NULL**, bukan `'N'`. `_k` (anak) tersimpan tapi belum dipakai; `sex === 'P'` → `_f`, selain itu `_m`.

4. **Kualitatif dibandingkan ter-normalisasi** (`KategoriNilaiRujukanLab::normalisasi`: huruf besar, tanpa spasi/kurung/
   kutip). Jangan kembali ke `!==` mentah.

5. **Kritis = hanya kategori `K`** (centang per kategori). siklik TIDAK punya `critical_*` / ambang kritis angka; kolom
   `nilai_kritis` hanya ditulis master untuk item `K` dan tidak dibaca konsumen (kode tetap jalan sebelum DDL).

6. **DDL wajib per environment**: `database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 4d)` (idempoten). Sebelum dijalankan:
   kategori dibaca kosong (tanpa ORA-00942), simpan item `K` ditolak dengan pesan. Login sebagai pemilik schema SIKLIK —
   synonym publik `LBMST_*` di Oracle lokal menunjuk schema BENGKEL. Hasil lama TIDAK dihitung ulang.

7. **Master item**: PK hanya `clabitem_id`; edit meng-UPDATE by PK dengan properti public `oldClabitemId`; `product_id`
   opsional (kosong → `'0'`); kode duplikat → pesan ramah. Item `K` saat simpan menulis `normal_m = normal_f` = teks rujukan
   cetakan (maks 100, ASCII — charset Latin-1) dan mengosongkan batas angka. Hapus item → kategori ikut (FK CASCADE).

8. **Simpan Hasil** cek `periksaHasilKosong()`: semua kosong ditolak, sebagian kosong → modal konfirmasi
   (`updateCheckupStatus('H', true)`).

9. **Mindray** = koneksi `oracle_mindray`, `SpecimenID` = `checkup_no`, match `lab_item_code`; status lalu dihitung
   `recalculateAllResultStatus()` (sudah mengenal `K`).

10. **Oracle quirks** penuh (skill `oracle-quirks`): `'' = NULL`, tanpa `JSON_VALUE`, guard numerik sebelum `TO_NUMBER`.

## Verifikasi sebelum selesai
`php -l` + `php artisan view:cache`; uji `Livewire::test` master (buat item `K` + kategori, edit, ganti jenis) dan
`pemeriksaan-laborat::updateLabResult` untuk item `K`, `Y` berkonversi, dan kualitatif — di dalam `DB::beginTransaction()`
lalu `rollBack()`.
