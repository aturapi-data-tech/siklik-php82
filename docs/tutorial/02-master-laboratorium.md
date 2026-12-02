# Tutorial SIKLIK — Bagian 2: Master Laboratorium

> Untuk admin lab / analis. Contoh di bawah memakai data asli klinik (KETON, TROMBOSIT, URIN LENGKAP),
> dipraktikkan di siklik dev lokal 2 Des 2026. Tidak ada data yang diubah saat membuat tutorial ini.
>
> Sebelumnya: [Bagian 1 — Setup & Master](01-setup-dan-master.md) (pola Tambah/Ubah/Hapus sama untuk semua master).

Master Lab memang yang paling "ramai" kolomnya. Tapi kalau dipahami gunanya, sebenarnya cuma menjawab
empat pertanyaan untuk setiap pemeriksaan:

1. **Namanya apa, dan masuk paket apa?** → tab *Pemeriksaan*
2. **Hasil seperti apa yang dianggap normal?** → tab *Nilai Rujukan*
3. **Berapa biayanya?** → tab *Tarif & Reagen*
4. **Alat lab & SATUSEHAT menyebutnya apa?** → tab *Mapping Alat & SATUSEHAT*

---

## 1. Kenali layarnya dulu

Menu: **Master Laboratorium → Master Laborat**.

![Daftar kategori dan pemeriksaan](img/10-lab-daftar-paket.jpg)

- **Kiri = Kategori Lab** (DL, Urine, Kadar Gula Darah, …). Klik satu kategori…
- **Kanan = isi kategori itu**, yaitu daftar pemeriksaannya.
- Baris yang **menjorok ke dalam** (ada garis `├`) adalah **anggota paket**. Contoh di gambar:
  *URIN LENGKAP* adalah paketnya, sedangkan *MAKROSKOPIS, WARNA, KEKERUHAN, PH, …* adalah isinya.
- Kolom **Mapping** menunjukkan kode alat (label *Mindray*) dan kode **LOINC** yang sudah terisi.
- Kolom **Nilai Rujukan** menunjukkan jenisnya (Kuantitatif / Kualitatif / Semikuantitatif) beserta batas normalnya.

---

## 2. Kategori Lab

![Form kategori lab](img/11-lab-kategori.jpg)

Kategori hanyalah **"map"** untuk mengelompokkan pemeriksaan di layar order dan di lembar hasil.

| Kolom | Isi | Maksudnya |
|---|---|---|
| ID Kategori | Kode pendek, mis. `HE001`, `UR007` | Tidak bisa diganti setelah disimpan |
| Urutan (Seq) | Angka 1, 2, 3, … | Kategori bernomor kecil dicetak **lebih dulu** di hasil lab |
| Nama Kategori | mis. `URINE`, `KADAR GULA DARAH` | Judul kelompok di cetakan |

> Kategori yang masih berisi pemeriksaan **tidak bisa dihapus**. Pindahkan atau hapus dulu isinya.

---

## 3. Pemeriksaan — tab per tab

Pilih kategori di kiri, lalu klik **+ Tambah Pemeriksaan** (atau **Edit** pada baris yang ada).
Tekan **Enter** untuk pindah ke kolom berikutnya. Di kolom terakhir, Enter langsung menyimpan.

### 3.1 Tab "Pemeriksaan": nama & paket

![Tab Pemeriksaan](img/12-lab-pemeriksaan-paket.jpg)

| Kolom | Isi | Maksudnya |
|---|---|---|
| **Kode Pemeriksaan** | Unik, maks. 10 huruf, mis. `KE00035` | Tidak bisa diganti setelah disimpan |
| **Nama Pemeriksaan** | mis. `KETON` | Tulisan yang dibaca pasien di lembar hasil |
| **Bagian dari Paket?** | Tidak / Ya | Pilih **Ya** bila pemeriksaan ini isi sebuah paket, lalu pilih **Paket Induk** |

**Cara kerja paket, dalam bahasa sederhana:**
dokter cukup mengklik **URIN LENGKAP** di EMR, lalu semua isinya (warna, pH, keton, …) **otomatis ikut**
masuk ke lembar kerja lab. Yang bisa dipilih dokter hanya pemeriksaan yang *bukan* anggota paket.

> ⚠️ **Tarif paket ditaruh di paket induk; anggotanya diisi 0.** Kasir menjumlahkan tarif induk **dan**
> semua anggotanya. Kalau anggota juga diberi tarif, pasien membayar dua kali.
> (Contoh: URIN LENGKAP Rp50.000, anggotanya Rp0.)

### 3.2 Tab "Nilai Rujukan": kapan hasil dianggap normal

Pertama, pilih **Jenis Hasil**. Cukup tanyakan: *"hasil alat/analis untuk pemeriksaan ini bentuknya apa?"*

| Hasilnya berupa… | Pilih | Contoh |
|---|---|---|
| **Angka** | **Kuantitatif** | Hemoglobin 13,5 · Trombosit 250 · Gula darah 110 |
| **Kata**, dan cuma satu jawaban normal | **Kualitatif** | Warna urine `KUNING`, Kekeruhan `JERNIH` |
| **Tingkatan/kategori** (negatif, +1, +2…) | **Semikuantitatif** | Keton, Protein urine, Widal, HBsAg |

#### a. Kuantitatif (angka)

![Nilai rujukan kuantitatif dengan konversi](img/13-lab-kuantitatif-konversi.jpg)

- **Satuan Hasil**: tulisan di belakang angka, mis. `g/dL`, `/uL`, `mg/dL`.
- **Batas Bawah – Atas** untuk **Laki-laki** dan **Perempuan**. Hasil di bawah batas ditandai **L (Rendah)**,
  di atas batas ditandai **H (Tinggi)**. Kalau batasnya sama, isi keduanya sama (seperti Trombosit 150–400).
- **Anak**: boleh diisi, tapi **belum dipakai** menilai. Penilaian tetap memakai Laki-laki/Perempuan.
- **Faktor Konversi Satuan Alat**: kosongkan saja, *kecuali* alat menulis angka "ringkas".
  Contoh Trombosit: alat menulis **250**, padahal maksudnya **250.000/uL**. Isi faktor `1000`, maka:
  - batas tetap ditulis **sesuai angka alat** (150 – 400), dan
  - di layar/cetakan hasil tampil **250.000**.

  Jadi aturannya: **semua angka di master ditulis seperti yang keluar dari alat.** Faktor hanya
  dipakai untuk mengubah tampilan.

#### b. Kualitatif (kata)

- Isi **Nilai Rujukan Laki-laki** dan **Perempuan** dengan jawaban normalnya, mis. `NEGATIF`, `KUNING`, `JERNIH`.
- Hasil yang **berbeda** dari teks itu ditandai tidak normal. Huruf besar/kecil dan spasi tidak
  dipermasalahkan (`negatif` = `NEGATIF`).
- Gunakan jenis ini hanya bila jawabannya "normal atau tidak". Kalau ada tingkatan (+1, +2…), pakai Semikuantitatif.

#### c. Semikuantitatif (tingkatan / kategori)

![Tabel kategori semikuantitatif](img/14-lab-semikuantitatif.jpg)

Bayangkan sebagai **tabel terjemahan**: *"kalau analis menulis X, artinya Y, dan itu normal atau tidak."*
Contoh KETON:

| Teks Hasil (yang mungkin diketik) | Label (yang dicetak) | Status |
|---|---|---|
| `NEGATIF\|NEG\|-` | NEGATIF | Normal |
| `+1\|+\|1+` | POSITIF | Abnormal |
| `+2\|++\|2+` | POSITIF | Abnormal |
| `*` | POSITIF | Abnormal |

Cara mengisinya:

- **Teks Hasil**: semua cara penulisan yang mungkin, dipisah garis tegak `|`.
  - **Tulisan pertama** adalah penulisan resminya. Kalau analis mengetik `neg`, yang tersimpan menjadi `NEGATIF`.
  - `*` artinya "**selain yang di atas**". Taruh di baris paling bawah.
  - Jangan diawali `|` (tulis `NEG|NEGATIF`, bukan `|NEG`).
  - Kalau **tidak ada** baris `*`, analis memilih hasil dari daftar pilihan (tidak bisa mengetik bebas). Ini cocok untuk hasil yang pasti, seperti golongan darah.
- **Min / Max**: pakai ini *sebagai ganti* Teks Hasil bila hasilnya berupa skor atau titer
  (mis. Widal `1/80`–`1/160`, skor `0`–`2`). Batasnya termasuk. Isi salah satu saja: Teks Hasil **atau** Min/Max.
- **Label**: tulisan yang muncul di hasil.
- **Status**: **Normal** (tanpa tanda), **Borderline** (kuning), atau **Abnormal** (oranye).
- **Kritis**: nyalakan bila hasil di kategori itu harus **segera dilaporkan ke dokter** (mis. HBsAg REACTIVE).
- Baris dibaca **dari atas ke bawah**, dan yang pertama cocok dipakai. Urutkan dari yang paling spesifik.

![Nilai rujukan di cetakan](img/15-lab-semikuantitatif-cetakan.jpg)

- **Nilai Rujukan di Cetakan**: teks yang muncul di kolom "Nilai Rujukan" lembar hasil, biasanya `NEGATIF`.
  Kalau dikosongkan, isinya dibuat otomatis dari label kategori. Tombol **Isi dari Kategori** mengisinya sekali klik.

> Mengganti jenis dari Semikuantitatif ke jenis lain akan **menghapus semua baris kategori** saat disimpan.
> Form akan memberi peringatan merah.

### 3.3 Tab "Tarif & Reagen"

![Tab Tarif & Reagen](img/16-lab-tarif-reagen.jpg)

| Kolom | Isi | Maksudnya |
|---|---|---|
| **Tarif** | Rupiah | Biaya ke pasien. Untuk anggota paket isi **0** (lihat 3.1) |
| Urutan | Angka | Posisi baris di lembar hasil, dalam kategorinya |
| Status | Aktif / Non Aktif | ⚠️ Lihat catatan di bawah |
| **Tampil di Hasil** | Ya / Sembunyikan | *Sembunyikan* = tetap dikerjakan & ditagih, tapi **tidak dicetak** |
| Produk/Reagen | Pilih dari master obat & barang | Opsional, reagen yang terpakai |
| Volume Reagen | Angka | Opsional, kebutuhan reagen per pemeriksaan |

> ⚠️ **Status Aktif/Non Aktif saat ini belum berpengaruh apa-apa.** Pemeriksaan tetap bisa dipilih
> di EMR. Data lama hampir semuanya tertulis "Non Aktif". Itu bawaan aplikasi lama, bukan berarti
> pemeriksaannya tidak dipakai. Abaikan dulu kolom ini.

### 3.4 Tab "Mapping Alat & SATUSEHAT"

![Tab Mapping](img/17-lab-mapping.jpg)

| Kolom | Isi | Maksudnya |
|---|---|---|
| **Kode Analyzer** | Kode yang dipakai alat, mis. `PLT`, `HGB`, `WBC` | Supaya tombol **ambil hasil dari Mindray** tahu angka mana masuk ke pemeriksaan mana. Kosong = hasil diketik manual |
| **Kode LOINC** | Cari dengan mengetik nama, mis. "platelets" | "Bahasa internasional" pemeriksaan lab. **Wajib** agar hasil bisa dikirim ke SATUSEHAT |

Tips:
- Kode Analyzer harus **persis sama** dengan yang tertulis di alat. Tanyakan ke teknisi alat bila ragu.
- Kode Analyzer **ikut tersalin saat order dibuat**. Kalau kode baru diisi/diperbaiki, order lama
  tetap memakai kode lama, dan yang berubah hanya order berikutnya.
- Pilih LOINC yang **cara periksanya sama** dengan klinik, mis. Keton dengan *Test strip* (dipstik).

---

## 4. Contoh lengkap mengisi satu pemeriksaan baru

Misalnya klinik mulai memeriksa **Protein Urine (dipstik)** sebagai bagian dari Urin Lengkap:

1. Kiri: klik kategori **URINE**. Kanan: klik **+ Tambah Pemeriksaan**.
2. **Pemeriksaan**: Kode `PR00200`, Nama `PROTEIN`, Bagian dari Paket **Ya**, Paket Induk **URIN LENGKAP**.
3. **Nilai Rujukan**: Jenis **Semikuantitatif**, lalu isi barisnya:
   `NEGATIF|NEG|-` → NEGATIF / Normal · `+1|1+` → POSITIF / Abnormal · … · `*` → POSITIF / Abnormal.
   Klik **Isi dari Kategori** untuk teks cetakan, lalu ganti menjadi `NEGATIF`.
4. **Tarif & Reagen**: Tarif `0` karena sudah dibayar lewat paket, Urutan sesuai posisi di cetakan.
5. **Mapping**: Kode Analyzer dikosongkan (dipstik dibaca manual), LOINC cari "protein urine test strip".
6. Klik **Simpan**. Baris baru muncul menjorok di bawah URIN LENGKAP.

---

## 5. Cek cepat sebelum lab dipakai

- [ ] Setiap kategori punya **Urutan**, supaya urutan cetakan rapi
- [ ] Setiap paket: tarif di **induk**, anggota **0**
- [ ] Hasil angka → Kuantitatif + satuan + batas L/P; alat yang menulis angka ringkas → isi faktor konversi
- [ ] Hasil bertingkat → Semikuantitatif, ada baris `*` di bawah (kecuali memang mau pilihan tertutup)
- [ ] Pemeriksaan yang hasilnya dari Mindray → **Kode Analyzer** sama dengan kode di alat
- [ ] Semua pemeriksaan yang dikirim ke SATUSEHAT → **LOINC** terisi (saat ini 108 dari 152 item)

---

Berikutnya: [Bagian 3 — Master Produk Apotek](03-master-produk-apotek.md)
