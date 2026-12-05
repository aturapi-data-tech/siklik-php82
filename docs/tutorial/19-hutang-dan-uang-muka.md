# Tutorial SIKLIK — Bagian 19: Hutang Supplier & Uang Muka (DP)

> Untuk petugas keuangan / TU. Gambar dibuat di siklik dev lokal 2 Des 2026 dengan data contoh: faktur 267
> (Rp 22.000, [Bagian 18](18-penerimaan-barang.md)), setoran DP Rp 15.000, dan pembayaran dari DP. Semuanya
> **dihapus lagi** lewat layar yang sama (§4).
>
> Sebelumnya: [Bagian 18 — Penerimaan Barang](18-penerimaan-barang.md).

Faktur yang belum lunas menjadi hutang. Hutang dibayar dari salah satu sumber:

- **Kas / Transfer**: uang keluar dari kas saat membayar.
- **Saldo DP (uang muka)**: uang yang **sudah disetor lebih dulu** ke supplier, misalnya saat memesan barang.

| Menu | Untuk |
|---|---|
| **Keuangan → Topup (DP) Supplier PBF** / **Non-Medis** | Mencatat setoran uang muka ke supplier |
| **Keuangan → Pembayaran Hutang PBF** / **Non-Medis** | Melunasi/mengangsur faktur (dari kas atau DP) |
| **Kasir** (tab Bayar Hutang / Bayar DP) | Layar yang sama, dari halaman Kasir gabungan ([Bagian 10](10-kasir.md)) |
| **Keuangan → Kartu DP Supplier** | Riwayat & saldo DP per supplier, dan opname DP (Admin) |

---

## 1. Setor uang muka (Topup DP)

**Topup (DP) Supplier PBF** → **Cari Supplier**. Di **Setor DP** isi **Cara Bayar** (kas yang dipakai),
**Nominal Setor**, dan **Keterangan** (mis. nomor PO). Klik **Simpan Setoran**, lalu periksa dialog konfirmasi:

![Konfirmasi setor DP](img/176-topup-konfirmasi.jpg)

**Ya, simpan** → setoran tampil di riwayat dan **Saldo DP** bertambah:

![Riwayat setor DP](img/177-topup-riwayat.jpg)

Tanpa memilih supplier, halaman menampilkan **rekap saldo DP semua supplier** untuk tahun yang dipilih:

![Rekap saldo DP](img/184-topup-rekap.jpg)

> Setoran DP adalah uang **keluar dari kas** sekarang. Di arus kas tercatat **BAYAR DIMUKA PBF / nama supplier** dengan
> lawan akun **1153 Uang Muka Pembelian**. Itu bukan biaya, melainkan uang klinik yang "dititipkan" di supplier.
>
> ![Arus kas setor DP](img/182-arus-kas-dp.jpg)

---

## 2. Membayar hutang

**Pembayaran Hutang PBF** → pilih supplier. Panel kiri menampilkan total tagihan, yang sudah dibayar,
**Saldo DP**, dan sisa hutang. Nyalakan saklar faktur yang akan dibayar; **urutan klik = urutan pelunasan**.
Lalu klik **Proses Pembayaran**.

| Isian | Keterangan |
|---|---|
| **Sumber Dana** | **Kas / Transfer** atau **Saldo DP**. Bila supplier punya saldo DP, otomatis terpilih Saldo DP |
| **Cara Bayar** | Hanya untuk sumber Kas |
| **Nominal Bayar** | Kas: total sisa faktur terpilih. DP: saldo DP atau sisa faktur, mana yang lebih kecil. Boleh diperkecil (angsuran) |

![Bayar dari saldo DP](img/178-bayar-hutang-dp.jpg)

**Proses Pembayaran** menampilkan konfirmasi: faktur mana yang dibayar berapa, sisanya, dan sumber dananya.

![Konfirmasi pembayaran](img/179-bayar-hutang-konfirmasi.jpg)

Di contoh, DP Rp 15.000 dipakai untuk faktur Rp 22.000. Faktur menjadi **cicilan** dengan sisa Rp 7.000, yang bisa
dibayar kas nanti. Satu pembayaran memakai **satu** sumber dana; kas dan DP tidak dicampur.

> Pembayaran dari DP **tidak** mengurangi kas lagi, karena kas sudah berkurang waktu DP disetor. Yang berkurang adalah
> saldo DP dan hutang.

---

## 3. Riwayat per faktur & Kartu DP

Di jendela Proses Pembayaran, klik baris faktur untuk melihat **riwayat pembayarannya** (faktur lain: tombol **Riwayat** di daftar, §4). Pembayaran dari DP berlabel
**Saldo DP**:

![Riwayat pembayaran faktur](img/180-bayar-hutang-riwayat.jpg)

**Kartu DP Supplier** menampilkan seluruh mutasi uang muka per supplier per tahun, seperti kartu stok: **Setor DP**
(masuk), **Dipakai** bayar faktur (keluar), dan saldo berjalan.

![Kartu DP](img/181-kartu-dp.jpg)

**Opname Saldo DP** (khusus Admin) dipakai bila saldo menurut supplier berbeda dengan siklik. Isi saldo sebenarnya
dan alasannya; selisihnya dicatat sebagai baris **Opname**. Opname tidak mengubah kas atau laporan keuangan.

---

## 4. Menghapus salah bayar

Di riwayat faktur, ikon tempat sampah menghapus **satu pembayaran utuh**, termasuk faktur lain yang ikut dibayar di
transaksi itu. Fakturnya kembali menjadi hutang. Kas kembali (bila dari kas) atau **saldo DP kembali** (bila dari DP).

![Hapus pembayaran DP](img/183-hapus-bayar-dp.jpg)

Riwayat faktur di jendela Proses Pembayaran hanya memuat faktur yang **masih hutang** dan dicentang. Untuk faktur lain,
pakai tab di atas daftar faktur (setelah supplier dipilih):

| Tab | Isi |
|---|---|
| **Belum Lunas (N)** | Faktur hutang. Faktur yang sudah pernah dicicil punya tombol **Riwayat** |
| **Lunas · tahun (N)** | Faktur lunas yang menerima pembayaran **tahun berjalan**, masing-masing dengan tombol **Riwayat** |

Tombol **Riwayat** membuka jendela riwayat **satu faktur** dengan ikon tempat sampah yang sama.

![Tab Lunas dan jendela riwayat satu faktur](img/224-hutang-lunas-riwayat.jpg)

Setoran DP yang salah dihapus dari riwayat di layar Topup. Penghapusan **ditolak** bila DP-nya sudah terpakai; hapus
dulu pembayaran yang memakainya.

> Hapus hanya untuk salah catat, pada tahun berjalan, oleh petugas yang berwenang. Angsuran awal saat penerimaan
> barang dibatalkan lewat **Batalkan Transaksi** di layar penerimaan ([Bagian 18 §3](18-penerimaan-barang.md#3-membatalkan-faktur-yang-salah)).

---

## 5. Ringkas

1. Pesan barang dengan uang muka → **Topup (DP) Supplier**: cara bayar, nominal → simpan (kas berkurang)
2. Faktur datang → posting di **Obat dari PBF** sebagai hutang ([Bagian 18](18-penerimaan-barang.md))
3. **Pembayaran Hutang** → centang faktur → sumber **Saldo DP** (atau Kas) → proses
4. Cek **Kartu DP Supplier**; salah catat → hapus pembayaran / setoran
