# Tutorial SIKLIK — Bagian 15: Kas Masuk & Keluar (CI/CO)

> Untuk petugas Tata Usaha (TU) / keuangan. Gambar dibuat di siklik dev lokal 2 Des 2026. Dua transaksi contoh
> (setoran Rp 500.000 dan beli ATK Rp 75.000) **dihapus lagi** setelah gambar diambil — sekaligus contoh cara menghapus.
>
> Sebelumnya: [Bagian 14 — Laboratorium](14-laboratorium.md). Konsep uang masuk/keluar: [Alur Kas](00-cara-kerja-emr.md#alur-stok-kas-backoffice). Daftar kategorinya (TUCICO) diatur di
> [Bagian 4 §6](04-master-akuntansi.md#6-tucico-uang-masukkeluar-di-luar-pelayanan).

Uang dari **pasien** (kasir, apotek) tercatat otomatis. Uang yang masuk atau keluar **di luar pelayanan** dicatat
petugas TU:

| Menu | Kode | Contoh |
|---|---|---|
| **Keuangan → Penerimaan Kas TU** | CI (*Cash In*) | Setoran pagi (uang kembalian), modal masuk |
| **Keuangan → Pengeluaran Kas TU** | CO (*Cash Out*) | Gaji, listrik, sewa, ATK, bahan medis, setoran sore, transfer uang ke kas lab |

Kedua menu juga ada sebagai tab **Cash In / Cash Out** di menu **Kasir** ([Bagian 10](10-kasir.md)).

Setiap transaksi **langsung diposting** ke jurnal — saldo kas dan laporan keuangan ikut berubah saat itu juga.

---

## 1. Penerimaan Kas (CI)

**Keuangan → Penerimaan Kas TU** → **Tambah Penerimaan Kas**.

| Isian | Contoh | Keterangan |
|---|---|---|
| **Tanggal** | 02/12/2026 14:36:11 | Terisi jam sekarang; ubah bila mencatat transaksi yang lewat |
| **Keterangan** | Setoran pagi - uang kembalian kasir | Tampil di riwayat kas — tulis yang jelas (min. 3 huruf) |
| **Nominal (Rp)** | 500.000 | |
| **Kategori Penerimaan (CI)** | I — SETORAN PAGI | Ketik untuk mencari; di bawahnya tampil **akun lawan** (di sini 1111 Kas Besar) |
| **Cara Bayar** | C — KAS KLINIK | Kas yang **bertambah** |

![Form penerimaan kas](img/162-kas-masuk-form.jpg)

**Simpan & Posting** → transaksi masuk daftar bulan berjalan. Kolom kiri atas memilih bulan; kotak cari menyaring
keterangan/akun.

![Daftar penerimaan kas](img/163-kas-masuk-daftar.jpg)

> 💡 *Setoran Pagi* berakun **1111 Kas Besar**: uang **pindah** dari Kas Besar ke Kas Klinik — bukan pendapatan.
> Pendapatan klinik datang dari pelayanan, bukan dari CI.

---

## 2. Pengeluaran Kas (CO)

**Keuangan → Pengeluaran Kas TU** → **Tambah Pengeluaran Kas** — isiannya sama:

| Isian | Contoh |
|---|---|
| Keterangan | Beli kertas HVS & tinta printer |
| Nominal | 75.000 |
| **Kategori Pengeluaran (CO)** | F — ATK → akun **5220 Biaya Perlengkapan Kantor** |
| **Cara Bayar** | C — KAS KLINIK (kas yang **berkurang**) |

![Form pengeluaran kas](img/164-kas-keluar-form.jpg)

Pilih kategori yang sesuai — kategorinya menentukan **akun biaya** di Laba Rugi. Salah kategori = biaya tercatat di
pos yang salah.

---

## 3. Mengubah & menghapus

Di daftar, tiap baris punya **Ubah** (buka form yang sama, simpan ulang) dan **Hapus** (ikon tempat sampah →
konfirmasi **Ya, Hapus**). Keduanya langsung memperbaiki jurnal dan saldo kas.

![Hapus transaksi](img/165-kas-keluar-hapus.jpg)

> Hapus hanya untuk transaksi yang **salah catat**. Untuk uang yang dikembalikan, catat transaksi kebalikannya
> (CI untuk pengembalian) supaya jejaknya tetap ada.

---

## 4. Ringkas

1. Uang masuk di luar pasien → **Penerimaan Kas TU**; uang keluar → **Pengeluaran Kas TU**
2. Isi keterangan jelas, nominal, **kategori** (menentukan akun) dan **cara bayar** (kas yang berubah)
3. **Simpan & Posting** — langsung masuk jurnal
4. Cek hasilnya di **Saldo Kas → Riwayat** ([Bagian 16](16-saldo-arus-kas.md))

---

Berikutnya: [Bagian 16 — Saldo Kas & Arus Kas](16-saldo-arus-kas.md).
