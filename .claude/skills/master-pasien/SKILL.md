---
name: master-pasien
description: Field path & jebakan data pasien (skmst_pasiens / MasterPasienTrait). Baca saat membaca/menyimpan data pasien, menampilkan jenis kelamin & umur, atau mengisi form Master Pasien — banyak bug mapping L/P, *Desc tidak sync, dan kolom yang salah nama.
---

# Master Pasien (skmst_pasiens)

## Field paths via MasterPasienTrait (nested, BUKAN flat)
- Jenis kelamin: `jenisKelamin.jenisKelaminDesc` (bukan `sex`)
- Alamat: `identitas.alamat` + `identitas.rt` + `identitas.rw` + `identitas.desa` + `identitas.kec` (bukan flat)
- `tglLahir` / `tempatLahir` → flat. `regBirth` → `tglLahir`.
- Cek `app/Http/Traits/Master/MasterPasien/MasterPasienTrait.php` dulu sebelum menebak path.

## Key riwayat medis di `meta_data_pasien_json` (`pasien.*`)
Ditulis/dibaca anamnesa RJ (`⚡rm-anamnesa-rj-actions`) — BUKAN kolom tabel:
`alergi`, `alergiSnomedCode`, `alergiSnomedDisplayEn`, `alergiSnomedDisplayId`,
`riwayatPenyakitDahulu`.

Aturan alergi (asimetris, disengaja — jangan "dirapikan"):
- **Prefill** saat anamnesa dibuka: `alergiSnomedCode` HANYA ikut kalau `alergi` (teks) juga
  ikut dari master. Kalau tidak, kode menempel ke teks alergi lain → salah kode.
- **Sync balik** saat simpan: kode SELALU ditimpa bersama teksnya, **termasuk jadi kosong**.
  Tanpa ini, petugas yang mengganti teks jadi "allopurinol" tanpa memilih LOV membawa kode
  `716186003` (*No known allergy*) → melapor pasien TIDAK punya alergi padahal alergi.
- Status `adaAlergi` (Ya/Tidak) **tidak** disimpan di master pasien — ia hanya hidup di
  `anamnesa.alergi` dan selalu bisa diturunkan ulang dari teks lewat
  `App\Support\Terminologi\C10AllergyIntoleranceSnomed::normalisasi()`. Menyimpannya = sumber kebenaran
  kedua yang bisa menyimpang. Rinciannya di `docs/satusehat-api.md` §Allergy.

## Kolom tabel skmst_pasiens (langsung DB)
- Prefix `reg_` HANYA di `reg_no`, `reg_name`, `reg_date`.
- Alamat = `address` (BUKAN `reg_address`).
- BPJS = `nokartu_bpjs` (BUKAN `no_bpjs`). Ada juga `no_jkn` dan `nik_bpjs` — jangan tertukar.
- Kolom `email` TIDAK ADA.
- JSON pasien = `meta_data_pasien_json` (CLOB); UUID SatuSehat = `patient_uuid`.

## Umur — SELALU compute dari birth_date
Kolom stored `thn` / `bln` / `hari` adalah snapshot saat registrasi dan TIDAK refresh. Hitung umur dari `birth_date` secara live. Untuk resume medis, anchor ke **Tgl Masuk**, bukan `now()`.

## Jenis kelamin — BUG mapping yang harus diwaspadai
1. **Binary fallback bug**: `jenisKelaminOptions` punya 5 nilai (0–4) tapi banyak kode save pakai `== 1 ? 'L' : 'P'` → semua non-Laki tersimpan `'P'`. Mapping harus eksplisit + validasi `in:1,2`.
2. **Desc tidak sync dengan Id**: JSON menyimpan `*Desc` terpisah dari `*Id`. Livewire kadang hanya update `*Id`, `*Desc` tetap default ("Laki-laki") → label salah tersimpan. Wajib sync `*Desc` via hook `updated()` + defensif di `save()`.

## Cetak identitas (print blade)
- Gender: nested `jenisKelamin.jenisKelaminDesc` (array trait tak punya flat `sex`) ATAU `$row->sex` untuk query DB-direct. Mapping 3-cabang: L / P / `-`.
- Umur: compute dari `birth_date`.
