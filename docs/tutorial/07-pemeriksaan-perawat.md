# Tutorial SIKLIK — Bagian 7: Pemeriksaan Perawat

> Untuk perawat poli. Dipraktikkan di siklik dev lokal 2 Des 2026 dengan **pasien uji** `0008531A — PASIEN UJI TUTORIAL`
> (kunjungan RJ **24002** dari [Bagian 6](06-pendaftaran-rawat-jalan.md)). Akun yang dipakai bernama contoh
> **"Perawat Contoh"**. Kunjungan ini dilanjutkan dokter di Bagian 8.
>
> Sebelumnya: [Bagian 6 — Pendaftaran Rawat Jalan](06-pendaftaran-rawat-jalan.md).

Tugas perawat sebelum pasien masuk ke dokter:

1. Mencatat **pasien masuk poli**
2. **Pengkajian**: keluhan utama, riwayat penyakit, alergi
3. **Tanda vital & nutrisi**
4. **Penilaian**: nyeri, risiko jatuh, gizi
5. **Simpan**

> ⚠️ **Akun perawat harus punya Nama Petugas & Kode Petugas** (Sistem → User Control). Nama itulah yang tercatat
> sebagai perawat penerima dan petugas penilai. Tanpa itu siklik menolak dengan pesan
> *"Akun Anda belum punya Nama Petugas / Kode Petugas…"*. Isian perawat (tanda vital dkk.) juga hanya muncul untuk
> akun ber-role **Perawat**; dokter & admin melihatnya sebagai baca-saja.

---

## 1. Layar Pelayanan Rawat Jalan

Menu: **Rawat Jalan → Pelayanan Rawat Jalan**. Isinya pasien hari ini yang **belum dilayani**, urut nomor antrean.

![Daftar pelayanan](img/70-pelayanan-daftar.jpg)

| Kolom | Isinya |
|---|---|
| Pasien | No. antrean, No. RM, nama, umur, alamat |
| Poli | Poli, dokter, penjamin (UMUM/BPJS) |
| Status Layanan | Tahap pasien sekarang, kemajuan **EMR %** dan **E-Resep %** |
| Tindak Lanjut | Jam masuk/keluar poli & apotek, status kasir |

Filter **Status** (Belum Dilayani / Selesai / …), **Klaim**, dan **Dokter** di atas daftar.

---

## 2. Pasien masuk poli

Klik **•••** di baris pasien.

![Menu pasien](img/71-pelayanan-menu.jpg)

| Tombol | Kapan |
|---|---|
| **TaskId4** | Pasien **masuk ruang periksa** — status berubah *Masuk Poli*, jamnya tercatat |
| **TaskId5** | Pasien **selesai di poli** (dipanggil keluar / lanjut ke apotek) |
| **Rekam Medis** | Membuka EMR pasien |

Jam TaskId dipakai untuk **Waktu Layanan per Pos** (evaluasi waktu tunggu, lihat Bagian 6) — tidak dikirim ke BPJS.

---

## 3. Membuka Rekam Medis (EMR)

**••• → Rekam Medis**. EMR tersusun model **SOAP**:

| Huruf | Bagian | Diisi oleh |
|---|---|---|
| **S** | Subjective — Anamnesa | Perawat (pengkajian) & dokter |
| **O** | Objective — Pemeriksaan | Perawat (tanda vital) & dokter (pemeriksaan fisik) |
| **A** | Assessment — Diagnosis | Dokter |
| **P** | Plan — Perencanaan | Dokter |
| **N** | Penilaian — Nyeri / Risiko Jatuh / Gizi | Perawat |
| **R** | Rekam Medis — riwayat kunjungan | (baca saja) |

![EMR versi perawat](img/72-emr-perawat.jpg)

Tab yang sedang dibuka berwarna **hijau**. Angka abu-abu di kotak yang masih kosong (mis. GDA *100*) hanya **contoh**.

> 💡 EMR hanya berisi **isian klinis**. Semua **kode SATUSEHAT** (SNOMED keluhan, zat alergi, riwayat penyakit, KFA
> obat) diisi terpisah di layar **Coding SATUSEHAT** (Bagian 9) — boleh dikerjakan belakangan, mis. saat pasien sudah
> sepi, tanpa menghambat pelayanan.

---

## 4. Pengkajian (S)

| Isian | Cara | Maksudnya |
|---|---|---|
| **Perawat Penerima** | Klik **Ttd Perawat** | Nama perawat & **waktu datang** tercatat otomatis |
| **Keluhan Utama** | Tulis dengan kata-kata pasien, mis. *"Demam sejak 2 hari, batuk pilek"* | Dikirim ke PCare |

### Riwayat penyakit

![Riwayat penyakit sekarang & dahulu](img/75-riwayat-sekarang-dahulu.jpg)

| Bagian | Isi |
|---|---|
| **Riwayat Penyakit Sekarang** | Cerita singkat perjalanan keluhan sampai datang berobat |
| **Penyakit yang Sedang Diderita** | Penyakit yang masih berjalan (hipertensi, diabetes) + **mulai diderita** (tombol jam = hari ini) |
| **Riwayat Penyakit Dahulu** | Penyakit yang pernah diderita & sudah sembuh + **usia** saat itu. Tidak ada? Tulis *Tidak ada* di kolom catatan |
| **Riwayat Penyakit Keluarga** | **Hubungan** (ayah/ibu/…) + **penyakit** + keterangan |

Setiap frame dibuka-tutup dengan mengklik judulnya. Isi baris → **Tambah** (atau tekan Enter di kolom Penyakit).
Perawat cukup menulis **nama penyakitnya**; kodenya diberi di layar Coding SATUSEHAT (Bagian 9).

Riwayat dahulu & keluarga **diingat** untuk kunjungan berikutnya (muncul catatan *"Terisi dari kunjungan sebelumnya"*).

![Riwayat keluarga & alergi](img/76-riwayat-keluarga-alergi.jpg)

### Alergi

| Pilihan | Artinya |
|---|---|
| **Tidak** | Tercatat *Tidak ada alergi* (BPJS: *00 — Tidak Ada*) |
| **Ya** | Tulis zat/obat penyebabnya, dan pilih alergi makanan/udara/obat versi BPJS |

Alergi disimpan juga di data pasien, jadi terisi otomatis di kunjungan berikutnya.

### Tab lain di bagian S

| Tab | Isi |
|---|---|
| Status Psikologis | Tenang / cemas / takut / marah …, status mental |
| Screening Batuk | Skrining TBC (batuk lama, demam, keringat malam, …) |
| Rekonsiliasi Obat | Obat yang **sedang diminum** pasien dari luar: nama, dosis, rute |

---

## 5. Tanda vital & nutrisi (O)

![Tanda vital, nutrisi, IMT otomatis](img/74-ttv-nutrisi-imt.jpg)

| Isian | Contoh |
|---|---|
| Keadaan Umum | Tampak sakit ringan |
| Tingkat Kesadaran | Compos mentis — sadar penuh (pilihan BPJS: 01 Compos mentis · 02 Somnolen · 03 Sopor · 04 Koma) |
| **Sistolik / Diastolik** | 120 / 80 mmHg |
| **Frekuensi Nadi** | 92 x/menit |
| **Frekuensi Nafas** | 20 x/menit |
| Suhu, SpO2, GDA | 38.2 °C, 98 %, (GDA bila diperiksa) |
| Berat & Tinggi Badan | 55 kg, 158 cm → **IMT dihitung otomatis** |
| Lingkar Kepala / Lengan Atas | Untuk anak / ibu hamil |

> 📤 **Pasien BPJS:** Sistolik, Diastolik, Nadi, dan Nafas **wajib** untuk **Kunjungan PCare** saat pelayanan
> selesai. Kosong = Kunjungan PCare ditolak (*"Tanda vital belum lengkap"*). Pendaftaran PCare di awal boleh
> dikirim sebelum tanda vital diisi (Bagian 6).

---

## 6. Penilaian (N)

Setiap penilaian disimpan **dengan tombolnya sendiri** dan tercatat sebagai riwayat (boleh lebih dari sekali
dalam satu kunjungan, mis. dinilai ulang setelah diberi obat).

### Nyeri

Pasien merasa nyeri? **Status Nyeri: Ya** → pilih **Metode** → isi skor → detail (lokasi, durasi, …) →
**Simpan Penilaian Nyeri**.

![Penilaian nyeri metode NRS](img/77-nyeri-nrs.jpg)

| Metode | Untuk |
|---|---|
| **NRS** (0–10) | Dewasa yang bisa menyebut angka nyerinya |
| VAS | Dewasa, dengan garis skala |
| FLACC | Anak kecil / tidak bisa bicara |
| NIPS | Bayi baru lahir |
| BPS | Pasien tidak sadar |

Kategori (ringan/sedang/berat) muncul otomatis dari skornya.

![Riwayat penilaian nyeri](img/78-nyeri-riwayat.jpg)

### Risiko jatuh

**Risiko Jatuh: Ya** → pilih **Metode** (Skala Morse untuk dewasa, Humpty Dumpty untuk anak) → jawab tiap butir →
skor & kategori muncul otomatis → isi **Rekomendasi** → **Simpan Penilaian Risiko Jatuh**.

![Penilaian risiko jatuh skala Morse](img/79-risiko-jatuh-morse.jpg)

![Riwayat penilaian risiko jatuh](img/80-risiko-jatuh-riwayat.jpg)

Pasien berisiko jatuh **Sedang/Tinggi** diberi penanda kuning di daftar pelayanan (lihat bagian 8) supaya
petugas lain ikut waspada.

### Gizi & dekubitus

Tab **Gizi** (skrining malnutrisi: perubahan berat badan, asupan makan, kondisi penyakit; skor ≥ 2 = berisiko) dan
**Dekubitus** (skala Braden, untuk pasien yang banyak berbaring) diisi dengan cara yang sama bila diperlukan.

---

## 7. Simpan

Klik **Simpan** (kanan bawah) — semua bagian EMR tersimpan sekaligus, muncul pesan *"… berhasil disimpan"*.

Menutup EMR yang belum disimpan memunculkan peringatan:

![Peringatan data belum disimpan](img/81-belum-disimpan.jpg)

| Tombol | Akibatnya |
|---|---|
| **Simpan** | Simpan lalu tutup |
| **Lanjut** | Kembali ke form |
| **Keluar** | Tutup **tanpa** menyimpan — isian yang belum disimpan hilang |

---

## 8. Hasilnya

![Daftar pelayanan sesudah perawat selesai](img/82-pelayanan-hasil.jpg)

- Status **Masuk Poli** dengan jamnya
- **EMR %** naik (bagian perawat terisi; sisanya diisi dokter)
- Penanda **Risiko Jatuh Sedang**

Pasien siap diperiksa dokter. **Pasien BPJS** yang Pendaftaran PCare-nya belum terkirim: kirim sekarang dari panel
**Kirim BPJS** (Daftar RJ → •••, Bagian 6).

---

## 9. Ringkas

1. **••• → TaskId4** saat pasien masuk poli
2. **••• → Rekam Medis**
3. **Ttd Perawat**, keluhan utama, riwayat penyakit, alergi
4. Tanda vital & nutrisi — sistolik, diastolik, nadi, nafas jangan sampai kosong
5. Penilaian nyeri & risiko jatuh (masing-masing **Simpan Penilaian …**)
6. **Simpan**

---

Berikutnya: [Bagian 8 — Pemeriksaan Dokter](08-pemeriksaan-dokter.md)
