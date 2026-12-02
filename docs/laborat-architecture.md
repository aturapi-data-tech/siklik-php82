# Arsitektur Laboratorium (siklik)

Ringkas — versi siklik dari sirus-php82 `docs/laborat-architecture.md` §7. Skill: `.claude/skills/laborat/SKILL.md`.

## 1. Peta

| Lapisan | Lokasi |
|---|---|
| Master item lab | `SKMST_CLABITEMS` (PK `clabitem_id`), UI `/master/laborat` → `pages/master/master-lab/master-laborat/clabitem/⚡master-clabitem{,-actions}` |
| Kategori nilai rujukan (Semikuantitatif) | `SKMST_CLABITEM_KATEGORIS` (PK `clabitem_id, urut`, FK ke item `ON DELETE CASCADE`) |
| Kode penilai kategori | `App\Support\KategoriNilaiRujukanLab` |
| Tampilan hasil × `unit_convert` | `App\Support\HasilLab` (`teksTampil`, `nilaiKirim` untuk SATUSEHAT) |
| Modul petugas (input hasil, Mindray, Simpan Hasil) | `pages/transaksi/penunjang/laborat/⚡daftar-laborat-actions`, `⚡pemeriksaan-laborat` |
| Display RM & cetak PDF | `pages/components/rekam-medis/penunjang/laboratorium-display/⚡laboratorium-display`, `laboratorium-display-print` |
| Kirim SATUSEHAT | `pages/transaksi/rj/satu-sehat/⚡kirim-lab` (hanya nilai, tanpa interpretasi) |

Transaksi: header `SKTXN_CHECKUPHDRS` (`checkup_status` P → C → H), detail `SKTXN_CHECKUPDTLS`
(`lab_result` teks, `lab_result_status`).

## 2. Jenis hasil & nilai rujukan — `SKMST_CLABITEMS.LOWHIGH_STATUS`

| Nilai | Jenis | Rujukan | Penilaian |
|---|---|---|---|
| `Y` | Kuantitatif | `low/high_limit_m` (L), `_f` (P), `_k` (anak, tersimpan tapi belum dipakai) | angka < low → `L`, > high → `H` |
| NULL / `N` | Kualitatif | `normal_m` / `normal_f` | dibandingkan setelah `normalisasi()` (huruf besar, tanpa spasi/kurung/kutip); beda → `R` |
| `K` | Semikuantitatif | baris `SKMST_CLABITEM_KATEGORIS` | kategori pertama (urut) yang cocok: status N → NULL, B → `B`, A → `R` |

`lab_result_status`: NULL normal · `H` · `L` · `R` Abnormal · **`B` Borderline** (hanya dari `K`). Normal disimpan NULL,
bukan `'N'`. Pemilihan `_m/_f` memakai `sex === 'P'` → `_f`.

### Kategori (`K`)
- Tiap baris = **Teks Hasil** (`NILAI_TEKS`: alternatif `A|B`, `*` wildcard) **atau** rentang angka (`NILAI_MIN`/`NILAI_MAX`
  inklusif, NULL = tak terbatas) + `LABEL`, `STATUS` N/B/A, `KRITIS` Y/N. CHECK di tabel menjamin salah satunya.
- Angka diambil dari teks hasil (`"SKOR : 2"` → 2, `"1/200"` → 200, `"1-2"` → 2).
- Tak cocok satu pun: item tanpa kategori B/A (Golongan Darah) → NULL; hasil berangka atau item punya kategori teks → `R`.
- Master saat simpan: `normal_m = normal_f` = teks rujukan cetakan (manual, atau gabungan kategori ASCII maks 100 char),
  batas angka dikosongkan, `nilai_kritis` = ada kategori kritis. Konsumen yang belum mengenal `K` (siklik-lite) membacanya
  sebagai teks → tetap aman.
- **Kritis** hanya dari centang kategori (`KategoriNilaiRujukanLab::kritis`). siklik belum punya ambang kritis angka
  (`critical_*` sirus tidak di-port) — item `Y`/kualitatif tidak pernah ditandai kritis.

## 3. Input hasil (`⚡pemeriksaan-laborat::updateLabResult`, status C)
- **Kuantitatif**: hanya angka (`angkaHasilKuantitatif`): koma desimal → titik, `-` (tidak diperiksa), awalan `<`/`>` boleh;
  selain itu ditolak (toast, isian dikembalikan via event `hasil-lab-ditolak`). Item berkonversi menolak angka satuan penuh
  (>= faktor DAN > 100× batas atas, mis. Leukosit 4500 → "ketik 4.5").
- **H/L membandingkan ANGKA ALAT, tidak dibagi `unit_convert`** (sejak 2026-12-01). Dulu jalur manual membagi → Leukosit
  `10.4` terbaca 0,0104 → `L` (100% hasil 5 item berkonversi). Jalur Mindray (`recalculateAllResultStatus`) sejak awal
  tidak membagi; status tersimpan di DB lokal 575/575 sudah sama dengan rumus baru.
- **Semikuantitatif**: tanpa baris `*` → hasil di luar kategori ditolak; hasil dibakukan (`bakukanHasil`: "neg" →
  NEGATIF); semua baris teks & tanpa `*` → dropdown tertutup (`pilihanTertutup`), selain itu `<datalist>` (`pilihanBaku`).
- **Kualitatif**: hasil yang setara nilai normal disimpan persis teks normal master; datalist berisi nilai normal bila kata.
- **Simpan Hasil** (`⚡daftar-laborat-actions::updateCheckupStatus('H')`): semua kosong → ditolak; sebagian kosong →
  modal konfirmasi daftar item (`periksaHasilKosong`, abaikan header paket, sub-judul `*`, item tersembunyi).

## 4. Tampilan
`unit_convert` hanya untuk tampilan (× faktor, aktif bila `Y`), lewat `HasilLab::teksTampil` / formatter setara. Status
`K` menampilkan **label kategori** (warna: NULL hijau, `B` amber, `R` oranye) + badge KRITIS bila kategori kritis — di
layar petugas, display RM, dan cetakan. Cetakan menampilkan rentang angka hanya untuk `Y`; jenis lain teks `normal_m/f`.

## 5. DDL & data
`database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 4d)` (idempoten; riwayat di `docs/migrasi-skema-data.md`): tabel
kategori, `NILAI_KRITIS`, `NORMAL_M/F` → 100, backup `BAK_SKMST_CLABITEMS_LAB1201`, kategori 31 item dari sirus (kode
& nama sama), `lowhigh_status='K'`, batas 0-0 sisa di item non-Kuantitatif dikosongkan. **Status hasil lama TIDAK
dihitung ulang** (keputusan 2026-12-01): hasil lama item yang kini `K` tetap membawa `R` lamanya sampai diinput ulang.
