# Tutorial SIKLIK — Bagian 1: Setup & Master

> Untuk admin dan petugas klinik. Semua langkah di bawah dipraktikkan langsung di siklik (dev lokal,
> 1 Des 2026) dan tangkapan layarnya diambil dari aplikasi.
> Bagian berikutnya: [Master Laboratorium](02-master-laboratorium.md) → [Produk Apotek](03-master-produk-apotek.md) → [Akuntansi](04-master-akuntansi.md) → [Poli, Dokter & Pasien](05-dokter-poli-pasien.md) → Pendaftaran & Rawat Jalan → EMR → Apotek → Kasir → Penunjang → Gudang → Keuangan.

---

## 0. Masuk ke siklik

1. Buka alamat siklik di browser, isi **Email** dan **Password**, lalu klik **Login**.
2. Setelah masuk, muncul **Dashboard** berisi kelompok menu (Master Klinik, Master Tarif, …, Rawat Jalan, Keuangan, dst.).
   - Menu yang tampil **hanya** yang boleh dibuka role Anda. Di kanan atas tertulis *Role Aktif*.
   - Kolom **Cari menu…** di atas dashboard paling cepat untuk lompat ke halaman mana pun.
3. Ikon ☰ (kiri atas) membuka sidebar; tombol **Dashboard** (kanan atas) kembali ke daftar menu.

---

## 1. Setup awal (sekali, oleh Admin)

Urutan yang disarankan sebelum klinik mulai melayani pasien:

| # | Menu | Untuk apa |
|---|---|---|
| 1 | Master Klinik → **Identitas Klinik** | Kop semua cetakan |
| 2 | Sistem → **Pengaturan Integrasi** | Koneksi BPJS, SATUSEHAT, Mindray, API SIKEU |
| 3 | Sistem → **Role Control** | Siapa boleh membuka/mengubah apa |
| 4 | Sistem → **User Control** | Akun petugas + pemetaan kasir |
| 5 | Master (bagian 3) | Data dasar: poli, dokter, tarif, obat, akun, wilayah |

### 1.1 Identitas Klinik

![Identitas Klinik](img/01-identitas-klinik.jpg)

- **Nama Klinik** wajib (tanda `*`). Alamat, Kota, Telepon, Fax, Deskripsi Aplikasi opsional tetapi
  **semuanya muncul di kop cetakan** (kwitansi, resep, surat keterangan, rujukan) — isi selengkap mungkin.
- Klik **Simpan Identitas**. Berlaku langsung untuk cetakan berikutnya.

### 1.2 Pengaturan Integrasi (BPJS, SATUSEHAT, Mindray, API SIKEU)

![Pengaturan Integrasi — bagian Mindray](img/02-integrasi-mindray.jpg)

Semua koneksi ke aplikasi luar diatur di sini (bukan lagi di file `.env`). Tiap kolom punya label sumber:

- <kbd>DB</kbd> = sudah diatur dari layar ini · <kbd>.env</kbd> = dari file .env · <kbd>bawaan</kbd> = nilai bawaan aplikasi · <kbd>kosong</kbd> = belum diisi.
- Kolom **rahasia** (password, secret key, JWT) tidak pernah ditampilkan. **Kosongkan** untuk tidak mengubah,
  **ketik** untuk mengganti.
- Isi per grup, lalu klik **Simpan &lt;grup&gt;**. Berlaku langsung, tanpa restart.
- **Mindray**: isi Host, Port, Service name, Username, Password → klik **Tes koneksi** sampai muncul "Tersambung".
- BPJS & SATUSEHAT sengaja **tanpa** tombol tes (alamatnya layanan produksi) — uji lewat transaksi sungguhan.
- Yang perlu disiapkan dari luar: cons ID/secret/user key PCare (dari BPJS), cons ID **Sisrute terpisah** untuk
  rujukan kompetensi, client ID/secret & Organization ID SATUSEHAT (dari Kemenkes).

> Penting: rahasia di sini terkunci dengan `APP_KEY` server. Bila server dipindah dan `APP_KEY` berubah,
> semua rahasia harus diisi ulang (kolomnya bertanda **tak terbaca**).

### 1.3 Role Control — hak akses per role

![Daftar role](img/04-role-control.jpg)

Siklik memakai 5 role: **Admin, Apoteker, Dokter, Mr (rekam medis), Perawat** (+ `Api Sikeu` untuk akun mesin).
Klik **Edit** pada role untuk membuka matriks hak:

![Matriks hak akses](img/05-role-matrix.jpg)

- **Lihat** = menu tampil & halaman bisa dibuka. **Tambah / Ubah / Hapus** = tombol aksi di halaman itu.
- **Khusus** = hak di luar empat itu (buka kunci TTD, kirim bridging, batal transaksi, dll.).
- Tanda `·` = aksi itu memang tidak ada di halaman tersebut.
- Klik **Perbarui** untuk menyimpan. User mendapat **gabungan** hak dari semua role yang dipegangnya.
- Tanpa centang, halaman ditolak (403) dan tombolnya tidak muncul.

### 1.4 User Control — akun petugas

![Tambah user](img/03-tambah-user.jpg)

Klik **+ Tambah User**, lalu isi:

| Kolom | Wajib | Catatan |
|---|---|---|
| Kode User | ✅ | Untuk **dokter harus sama persis dengan kode dokter di Master Dokter** — dipakai untuk TTD-E & kunci EMR |
| Nama User | ✅ | Tampil di log aktivitas & cetakan |
| Email | ✅ | Dipakai untuk login |
| Password + Konfirmasi | ✅ | Minimal sesuai kebijakan klinik |
| **Kasir** | untuk petugas kasir | Pilih dari Master Kasir. **Tanpa ini user tak bisa posting pembayaran** di kasir RJ |
| SIP | dokter | Nomor Surat Izin Praktik, tampil di cetakan |
| Gambar Tanda Tangan | dokter/petugas | Dipakai stempel TTD di cetakan |

Setelah disimpan, berikan role lewat ikon pensil di kolom **Role** daftar user.

---

## 2. Pola CRUD master (contoh: Master Agama)

Semua master siklik memakai **pola layar yang sama**, jadi cukup pelajari satu. Animasi lengkapnya
(tambah → cari → ubah → hapus): [crud-master-agama.gif](img/crud-master-agama.gif).

![Daftar Master Agama](img/06-agama-daftar.jpg)

**Bagian layar:** kolom cari (kiri atas) · jumlah baris per halaman · **+ Tambah Data …** · tombol
↻ muat ulang & ↺ reset filter · tabel dengan tombol **Edit** dan **Hapus** di tiap baris.

### Tambah
1. Klik **+ Tambah Data Agama Baru** → form terbuka (label *Mode: Tambah*).
2. Isi kolom, lalu **Simpan** (atau tekan <kbd>Enter</kbd> di kolom terakhir). Muncul notifikasi hijau.

![Form tambah](img/07-agama-tambah.jpg)

### Cari
Ketik di kolom **Cari …** — tabel menyaring langsung tanpa menekan Enter.

### Ubah
Klik **Edit** → form *Mode: Edit*. **Kolom ID terkunci** (abu-abu) — kode yang sudah dipakai transaksi tidak boleh
berubah. Ubah kolom lain lalu **Simpan**.

![Form ubah](img/08-agama-ubah.jpg)

### Hapus
Klik **Hapus** → muncul konfirmasi → **Ya, hapus**.

![Konfirmasi hapus](img/09-agama-hapus.jpg)

Data yang **masih dipakai** (mis. agama yang tercatat di data pasien) **ditolak** dengan pesan merah — itu
disengaja. Untuk data yang tak dipakai lagi, gunakan status **Tidak Aktif** (bila mastenya punya) alih-alih hapus.

### Hal yang sering membingungkan
- **Panjang kolom dibatasi** sesuai database. Contoh: Nama Agama maks **15 huruf**, ID Agama **1–99**.
  Ketikan yang melebihi batas otomatis berhenti — bukan error.
- **ID ganda ditolak** ("sudah dipakai").
- Kolom bertanda `*` wajib; pesan merah muncul di bawah kolom yang kurang.
- Tombol yang tidak tampil = role Anda tidak punya hak itu (atur di Role Control).

---

## 3. Master lainnya — apa yang wajib diisi

### Urutan pengisian

Beberapa master **bergantung** pada master lain (harus diisi lebih dulu):

```
Wilayah: Provinsi → Kabupaten → Kecamatan → Desa ─────────────┐
Agama, Pendidikan, Pekerjaan ──────────────────────────────────┼─→ Pasien
Poli → Dokter → (Jadwal Mingguan BPJS)                         │
Akuntansi: Group Akun → Akun → Cara Bayar, TUCICO, Konf. Akun Trx
Apotek: Kategori, Satuan, Kemasan, Supplier, (Prov/Kota Toko) → Produk
Laboratorium: Kategori Lab → Item Pemeriksaan (+ nilai normal)
Tarif: Jasa Dokter, Jasa Karyawan, Jasa Paramedis, Lain-lain, Radiologi
```

### Master Klinik

> Penjelasan lengkap Poli, Dokter & Pasien (kode BPJS, UUID SATUSEHAT, NIK, tarif): **[Bagian 5](05-dokter-poli-pasien.md)**.


| Master | Wajib diisi | Penting untuk integrasi / dipakai di |
|---|---|---|
| **Poli** | ID Poli (angka, unik), Nama Poli | **Kode Poli BPJS** (PCare, antrean), **UUID** = Location ID SATUSEHAT |
| **Dokter** | Kode, Nama, Poli, Kontribusi, Status Aktif, Admin RS | **Kode Dokter BPJS** (wajib untuk PCare & rujukan — kosong = "dokter tidak valid"), **UUID** = Practitioner IHS, NIK, tarif poli umum/BPJS. Kode harus sama dengan Kode User dokter |
| **Pasien** | Nama (≥3 huruf), Tempat & Tgl Lahir, Jenis Kelamin, Agama, Status Kawin, Pendidikan, Pekerjaan, **NIK 16 digit**, Alamat, RT, RW, Desa/Kota/Provinsi, No. HP | **ID BPJS** (no. kartu) untuk PCare, **Patient UUID** SATUSEHAT (dicari dari NIK). Alergi Ya/Tidak ikut tampil di EMR |
| **Diagnosa** | ID, Deskripsi, Kode ICD-10 | Dipakai EMR & PCare. Pakai kode spesifik (mis. `A02.9`, bukan `A02`) — rujukan kompetensi butuh kode spesifik |
| **Prosedur** | Deskripsi | ICD-9-CM untuk tindakan EMR & SATUSEHAT |
| **Radiologi** | Nama, Tarif, Status Aktif | **Kode LOINC** untuk kirim SATUSEHAT |
| **Lain-lain** | ID, Nama, Tarif, Status Aktif | Item tagihan tambahan di kasir |
| Agama / Pendidikan / Pekerjaan | Nama | Pilihan di form Pasien |
| **Tipe Klaim** | Nama, Status | BPJS / Umum / Asuransi — menentukan jalur kirim PCare |
| Cara Masuk / Cara Keluar | Nama | Pilihan di pendaftaran & pulang |
| **Cara Bayar** | Nama, Status Aktif (+ akun) | Pilihan di kasir; **akunnya menentukan jurnal kas** |
| Parameter | Nama, Nilai | Pengaturan kecil aplikasi |
| Alat Medis | Nama alat | Inventaris alat, sertifikat, izin |
| Ref BPJS | (diambil dari BPJS) | Klik tarik ulang — referensi alergi, kesadaran, prognosa PCare |
| Jadwal Mingguan BPJS | (pilih Poli ber-kode BPJS) | Ditarik dari Antrean BPJS 7 hari ke depan |

### Master Tarif
| Master | Wajib diisi |
|---|---|
| Jasa Dokter / Jasa Karyawan / Jasa Paramedis | Nama, Tarif, Status Aktif — muncul sebagai item di Administrasi RJ |

### Master Laboratorium

> Penjelasan lengkap, dengan gambar per tab dan cara mengisi nilai rujukan: **[Bagian 2 — Master Laboratorium](02-master-laboratorium.md)**.

| Bagian | Wajib diisi | Catatan |
|---|---|---|
| Kategori Lab | Nama kategori | Pengelompokan di form order & cetak hasil |
| Item Pemeriksaan | ID, Nama, Kategori | Nilai normal: **Kuantitatif** (batas bawah/atas, satuan), **Kualitatif** (teks hasil normal), atau **Semikuantitatif** (kategori, mis. NEG/+1/+2). **Kode LOINC** untuk SATUSEHAT. Tulis pola kategori tanpa `|` di depan (`NEG|NEGATIF`, bukan `|NEG`) |

### Master Apotek

> Penjelasan lengkap form Produk (harga, satuan, limit stok, KFA): **[Bagian 3 — Master Produk Apotek](03-master-produk-apotek.md)**.

| Master | Wajib diisi | Catatan |
|---|---|---|
| **Produk** | Nama, Jenis, Kategori, Satuan, Supplier, Harga Beli, Harga Jual, Status Aktif | **Kode KFA** wajib untuk kirim resep/obat ke SATUSEHAT |
| Kategori / Satuan (UOM) | Nama, Status | Isi sebelum Produk |
| Kemasan | Nama kemasan | Tab/Cap/Btl/Box |
| Supplier | Nama, Status | Dipakai penerimaan barang & hutang PBF |
| Customer | Nama, Provinsi, Kota, Status | Pembeli luar (bukan pasien klinik) |
| Prov/Kota Toko | Nama (+ provinsi untuk kota) | Alamat supplier/customer |
| **Kasir** | Nama, Status | Dipetakan ke user di User Control |
| Catatan Khusus Signa | Status | Pilihan cepat catatan di e-resep |
| Produk Non-Medis | Nama, Harga Beli, Status | ATK / rumah tangga |

### Master Akuntansi

> Penjelasan lengkap (Group Akun, Akun, Konf. Akun Trx, Cara Bayar, TUCICO): **[Bagian 4 — Master Akuntansi](04-master-akuntansi.md)**.

| Master | Wajib diisi | Catatan |
|---|---|---|
| Group Akun | Nama, Status N/L, D/K | **N** = Neraca, **L** = Laba-Rugi (bukan aktif/nonaktif) |
| Akun | Nama, Group, D/K, Status Kas, Aktif | Status Kas menandai akun kas/bank untuk Saldo Kas |
| TUCICO | Nama, Status, Akun, Aktif | Pos kas masuk/keluar non-transaksi (setoran, ambil kas) |
| **Konf. Akun Trx** | Akun per jenis transaksi | **Wajib lengkap** — tanpa ini Laba Rugi/Neraca tidak benar (persediaan, HPP, pendapatan, hutang) |

### Master Wilayah
| Master | Wajib diisi | Catatan |
|---|---|---|
| Provinsi → Kabupaten → Kecamatan → Desa | Nama + induknya | Kode mengikuti BPS (2/4/7/10 digit). Kode desa yang benar dibutuhkan untuk mendaftarkan pasien baru ke SATUSEHAT |

---

## Ringkasan cek sebelum operasional

- [ ] Identitas Klinik lengkap (kop cetakan benar)
- [ ] Pengaturan Integrasi: PCare, Sisrute, SATUSEHAT terisi; Mindray "Tersambung" (bila dipakai)
- [ ] Role Control dicentang sesuai tugas; tiap petugas punya user & role
- [ ] User kasir sudah dipetakan ke Master Kasir
- [ ] Poli ber-Kode BPJS & UUID; Dokter ber-Kode Dokter BPJS & UUID; kode dokter = kode user dokter
- [ ] Produk obat ber-Kode KFA; item lab & radiologi ber-LOINC
- [ ] Cara Bayar ber-akun; Konf. Akun Trx lengkap
