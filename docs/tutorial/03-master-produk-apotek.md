# Tutorial SIKLIK — Bagian 3: Master Produk Apotek

> Untuk admin apotek / gudang. Contoh memakai data asli (ACYCLOVIR TABLET 400MG), dipraktikkan di siklik
> dev lokal 2 Des 2026. Form hanya dibuka lalu dibatalkan, jadi tidak ada data yang diubah.
>
> Sebelumnya: [Bagian 2 — Master Laboratorium](02-master-laboratorium.md).

**Satu produk = satu barang yang stoknya dihitung**, baik obat, alkes, maupun bahan habis pakai.
Produk dipakai di **e-resep dokter, apotek, penerimaan barang dari supplier, kartu stok, dan laporan keuangan**.
Jadi isilah dengan teliti. Yang paling sering salah biasanya **harga** dan **satuan**.

---

## 1. Sebelum menambah produk, siapkan dulu 3 master kecil

Kolom Kategori, Satuan, dan Supplier di form produk hanya menampilkan pilihan yang sudah ada dan **berstatus aktif**.
Kalau pilihannya belum ada, isi dulu masternya:

| Master | Contoh isi | Gunanya |
|---|---|---|
| **Kategori** | OBAT KERAS, OBAT BEBAS, ALKES, UMUM | Mengelompokkan & memfilter produk |
| **Satuan (UOM)** | BIJI, TABLET, BOTOL, TUBE, PCS | Satuan **terkecil** yang diserahkan ke pasien |
| **Supplier** | PBF langganan | Pemasok utama produk itu |

---

## 2. Kenali layarnya

Menu: **Master Apotek → Produk**.

![Daftar produk](img/20-produk-daftar.jpg)

- **Cari** dengan ID atau nama. Saring dengan **Kategori**, **Supplier**, atau **Status**.
- Kolom **HPP** = harga beli, **JUAL** = harga ke pasien, **LIMIT** = batas stok minimum.
- Tulisan oranye **"KFA belum diisi"** berarti obat ini belum bisa dilaporkan ke SATUSEHAT (lihat bagian 3.5).
- Sakelar **AKTIF** bisa diklik langsung dari daftar, tanpa membuka form.

---

## 3. Mengisi form produk

Klik **+ Tambah Produk** (atau **Edit**).

### 3.1 Identitas Produk

![Identitas produk](img/21-produk-identitas.jpg)

| Kolom | Isi | Maksudnya |
|---|---|---|
| **ID Produk** | Kode singkat, huruf/angka/`-`/`_`, maks. 25, mis. `ACY01` | Tidak bisa diganti setelah disimpan. Huruf kecil otomatis jadi huruf besar |
| **Nama Produk** | Nama + kekuatan + bentuk, mis. `ACYCLOVIR TABLET 400MG` | Inilah yang dicari dokter di e-resep. Tulis lengkap supaya tidak salah pilih |
| **Tipe** | Obat / Alkes / BHP / Lab / Layanan | Sebagai keterangan saja (tampil di kartu stok) |
| Rak / Lokasi | mis. `A1-3` | Membantu petugas mencari barang di rak |

> 💡 Bedakan produk yang kekuatannya berbeda: `PARACETAMOL 500MG TAB` dan `PARACETAMOL SIRUP 120MG/5ML`
> harus jadi **dua produk**, karena harga, stok, dan kode KFA-nya berbeda.

### 3.2 Kategori, Satuan, Supplier

- **Satuan**: pilih satuan **terkecil yang diserahkan ke pasien**, bukan satuan saat membeli.
  Contoh: tablet dibeli per box, tetapi diserahkan per **biji**, jadi satuannya **BIJI**.
  Semua stok, harga, dan jumlah resep dihitung dalam satuan ini.
- **Supplier**: pemasok yang biasa. Saat penerimaan barang, supplier tetap dipilih per faktur.

### 3.3 Harga

![Harga, stok, KFA](img/22-produk-harga-stok-kfa.jpg)

| Kolom | Isi | Maksudnya |
|---|---|---|
| **HPP** | Harga beli **per satuan terkecil** | Dipakai menghitung nilai persediaan & laba. **Diperbarui otomatis** setiap ada penerimaan barang dengan harga baru |
| **Harga Jual** | Harga ke pasien per satuan terkecil | Harga yang langsung muncul saat dokter/apoteker memilih obat ini |
| Margin (%) | Terisi otomatis | Hanya catatan. Tidak dipakai menghitung harga |

> ⚠️ **Harga Jual jangan lebih kecil dari HPP.** Saat ini ada 12 produk aktif yang harga jualnya di
> bawah harga beli, jadi tiap penjualan produk itu justru rugi. Cek kolom HPP vs JUAL di daftar.

> 💡 Contoh hitung: 1 box isi 100 tablet dibeli Rp74.000, berarti HPP = **740** per biji.
> Kalau harga jualnya 900, pasien membayar Rp900 per tablet.

### 3.4 Stok & Status

| Kolom | Isi | Maksudnya |
|---|---|---|
| Qty per Box | mis. `100` | Isi satu box, sebagai catatan saat menerima barang |
| **Limit Stok** | mis. `20` | Kalau stok di bawah angka ini, **kartu stok menandainya merah**, artinya saatnya pesan lagi. `0` = tanpa peringatan |
| **Status** | Aktif / Nonaktif | **Nonaktif = tidak bisa dipilih** di resep & apotek. Riwayat lamanya tetap aman |

> Produk yang sudah pernah dijual atau diterima **tidak bisa dihapus**. Nonaktifkan saja.

### 3.5 SATUSEHAT — Kode KFA

| Kolom | Isi | Maksudnya |
|---|---|---|
| **Kode KFA** | Angka dari Kamus Farmasi & Alkes Kemenkes, mis. `93001350` | "Nomor induk" obat secara nasional. **Tanpa ini, resep obat tersebut tidak ikut terkirim ke SATUSEHAT** |
| Nama KFA | Nama resmi di KFA | Opsional. Kosong = dipakai Nama Produk |

Cara mencari kode KFA: buka situs **kfa.kemkes.go.id**, cari nama obat + kekuatan + bentuk, lalu
salin kodenya. Pilih yang **paling sama**, misalnya *Acyclovir 400 mg Tablet*, bukan *Acyclovir 5% Krim*.

> 📌 Saat ini **belum ada satu pun** dari 173 produk aktif yang ber-KFA. Untuk lapor SATUSEHAT,
> mulailah dari obat yang paling sering diresepkan.

---

## 4. Contoh lengkap: menambah obat baru

Apotek mulai menjual **Amoxicillin 500 mg kapsul**, dibeli 1 box isi 100 kapsul seharga Rp45.000:

1. **+ Tambah Produk**
2. ID `AMX500`, Nama `AMOXICILLIN 500MG KAPSUL`, Tipe **OBAT**, Rak `B2-1`
3. Kategori **OBAT KERAS**, Satuan **BIJI** (bukan box!), Supplier = PBF langganan
4. HPP `450` (45.000 ÷ 100), Harga Jual mis. `600`. Margin terisi sendiri
5. Qty per Box `100`, Limit Stok `30`, Status **AKTIF**
6. Kode KFA dari kfa.kemkes.go.id (*Amoxicillin 500 mg Kapsul*)
7. **Simpan**. Obat langsung bisa dipilih dokter di e-resep. Stoknya masih 0 sampai ada **penerimaan barang** di menu Gudang.

---

## 5. Cek cepat

- [ ] Satuan = satuan terkecil yang diserahkan, HPP & Harga Jual juga per satuan itu
- [ ] Harga Jual ≥ HPP
- [ ] Obat yang sering diresepkan punya **Kode KFA**
- [ ] Obat penting punya **Limit Stok**, supaya tidak kehabisan
- [ ] Produk yang sudah tidak dijual → **Nonaktif** (jangan dihapus)

> **Barang non-medis** (ATK, kebersihan) punya master sendiri: **Master → Master Produk Non-Medis** — lihat
> [Bagian 18 §4](18-penerimaan-barang.md#4-barang-non-medis-atk-kebersihan).
