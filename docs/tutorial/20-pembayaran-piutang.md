# Tutorial SIKLIK — Bagian 20: Pembayaran Piutang RJ

> Untuk kasir / TU. Gambar dibuat di siklik dev lokal 2 Des 2026 dengan **pasien uji** `0008531A` (RJ **24003**,
> tagihan Rp 60.000). Pembayaran contoh **dihapus lagi** sesudahnya dan kunjungan dikembalikan ke Antrian.
>
> Sebelumnya: [Bagian 19 — Hutang Supplier & Uang Muka](19-hutang-dan-uang-muka.md). Konsep uang masuk/keluar:
> [Alur Kas](00-cara-kerja-emr.md#alur-stok-kas-backoffice).

**Piutang** = tagihan pasien yang belum dibayar penuh. Terjadi bila di kasir pasien membayar **sebagian** (atau 0).
Sisanya dilunasi kemudian lewat **Keuangan → Pembayaran Piutang RJ** (juga ada sebagai tab di menu **Kasir**).

---

## 1. Terjadinya piutang — bayar sebagian di Kasir

Di tab **Kasir** pada Administrasi ([Bagian 10 §3](10-kasir.md#3-menerima-pembayaran)), isi Nominal Bayar **kurang dari**
tagihan. Siklik memberi tahu: *Pembayaran akan diproses sebagai CICILAN — sisa Rp …*.

![Bayar sebagian di kasir](img/187-kasir-cicilan.jpg)

Setelah **Post Transaksi**, kunjungan berstatus *Cicilan (Belum Lunas)*: obat pasien sudah mengurangi stok, uang yang
dibayar sudah masuk kas, sisanya tercatat sebagai piutang pasien.

---

## 2. Melunasi piutang

**Keuangan → Pembayaran Piutang RJ** → **Cari Pasien** (No RM / nama / NIK / No BPJS). Panel kiri merangkum jumlah nota,
total tagihan, yang sudah dibayar, dan **sisa piutang**. Tabel kanan menampilkan nota yang belum lunas.

Nyalakan saklar nota yang akan dibayar (saklar di kepala kolom = pilih semua), lalu **Proses Pembayaran**.

![Daftar piutang pasien](img/188-piutang-daftar.jpg)

| Isian | Keterangan |
|---|---|
| **Tanggal Pembayaran** | Terisi jam sekarang |
| **Cara Bayar** | Kas yang menerima uang |
| **Nominal Bayar** | Default = total sisa nota terpilih; boleh lebih kecil (angsuran) — dialokasikan ke kunjungan **terlama dulu** |
| **Untuk Pembayaran** | Opsional, tercetak di kwitansi |

Di kanan tampil nota yang diproses dan **riwayat pembayaran** nota itu (label *Kasir* = dibayar di kasir).

![Proses pembayaran piutang](img/189-piutang-bayar.jpg)

**Proses Pembayaran** → dialog konfirmasi menunjukkan nota mana yang menjadi **LUNAS** → **Ya, proses & cetak kwitansi**.

![Konfirmasi pembayaran piutang](img/190-piutang-konfirmasi.jpg)

Kwitansi pembayaran piutang langsung tercetak:

![Kwitansi pembayaran piutang](img/191-piutang-kwitansi.jpg)

---

## 3. Riwayat, cetak ulang, dan hapus salah bayar

Tombol **Riwayat Pembayaran & Kwitansi** di panel kiri menampilkan semua pembayaran pasien itu:

- ikon printer = **cetak ulang** kwitansi;
- ikon tempat sampah = **hapus salah bayar** — hanya untuk pembayaran berlabel **Piutang** pada tahun berjalan. Nota
  kembali menjadi piutang dan saldo kas pada tanggal itu ikut berkurang.

![Riwayat pembayaran pasien](img/192-piutang-riwayat.jpg)

> Pembayaran berlabel **Kasir** tidak dihapus di sini — batalkan lewat **Batal Transaksi** di Administrasi
> ([Bagian 10 §5](10-kasir.md#5-membatalkan)).

---

## 4. Ringkas

1. Pasien bayar sebagian di Kasir → sisanya menjadi **piutang**
2. **Pembayaran Piutang RJ** → cari pasien → centang nota → **Proses Pembayaran** → konfirmasi → kwitansi
3. Salah catat → **Riwayat** → hapus pembayaran (label Piutang)

---

Berikutnya: [Bagian 21 — Laporan Keuangan](21-laporan-keuangan.md).
