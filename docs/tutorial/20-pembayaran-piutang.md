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

Setelah pasien dipilih, tabel kanan punya dua tab:

| Tab | Isi |
|---|---|
| **Belum Lunas (N)** | Nota yang masih bersisa. Nota yang sudah pernah dicicil punya tombol **Riwayat** |
| **Lunas lewat Piutang · tahun (N)** | Nota yang menjadi lunas lewat menu piutang **tahun berjalan**, masing-masing dengan tombol **Riwayat** |

![Tab Lunas lewat Piutang](img/219-piutang-tab-lunas.jpg)

Tombol **Riwayat** membuka jendela riwayat **satu nota**:

- ikon printer = **cetak ulang** kwitansi;
- ikon tempat sampah = **hapus salah bayar**, hanya untuk pembayaran berlabel **Piutang** pada tahun berjalan, dimulai
  dari yang **terbaru**. Nota kembali menjadi piutang dan saldo kas pada tanggal itu ikut berkurang.

![Jendela riwayat satu nota](img/220-piutang-riwayat-nota.jpg)

> Pembayaran berlabel **Kasir** tidak dihapus di sini — batalkan lewat **Batal Transaksi** di Administrasi
> ([Bagian 10 §5](10-kasir.md#5-membatalkan)). Baris bertanda **Kapitasi** dibatalkan per proses di
> Pelunasan Kapitasi BPJS (§4).

---

## 4. Pelunasan Kapitasi BPJS (bulanan)

Klinik dibayar BPJS secara **kapitasi**, bukan per kunjungan. Tagihan tarif nota BPJS tetap tercatat sebagai piutang,
lalu sebulan sekali ditutup bersama lewat **Keuangan → Pelunasan Kapitasi BPJS**.

1. Isi **Bulan Pelayanan** (mm/yyyy). Tabel kanan menampilkan semua nota BPJS bulan itu yang masih piutang.
   Matikan saklar **Ikut** pada nota yang belum boleh ditutup; nota itu tetap piutang.

   ![Daftar nota BPJS sebulan](img/221-kapitasi-daftar.jpg)

2. **Lunaskan Kapitasi** → isi **Tanggal Pelunasan**, **Uang Kapitasi Cair** (0 bila belum cair), **Kas Penerima**,
   dan keterangan (no. bukti transfer / BA kapitasi). Selisih tagihan dan uang cair tampil langsung.

   ![Form Lunaskan Kapitasi](img/222-kapitasi-lunaskan.jpg)

3. **Lunaskan N Nota** → dialog konfirmasi → **Ya, lunaskan**.

Yang terjadi:

| | Pencatatan |
|---|---|
| Setiap nota ikut | Lunas dengan cara bayar **KLAIM KAPITASI BPJS** (akun **4103 Pendapatan Kapitasi BPJS**), semua bertanggal sama sampai detik |
| Uang cair | Satu baris di **Penerimaan Kas TU** kategori *Pencairan Kapitasi BPJS*, masuk kas terpilih |
| Jurnal | Piutang 1131 berkurang sebesar tagihan; 4103 didebit tagihan dan dikredit uang cair. **Saldo akun 4103 = selisih tarif dan kapitasi** |

Cara bayar Kapitasi sengaja **tidak muncul** di pilihan cara bayar kasir maupun Saldo Kas.

**Salah proses?** Tombol **Riwayat Pelunasan** menampilkan proses tahun ini (satu baris = satu proses: bulan, jumlah
nota, tagihan, cair, selisih). Ikon tempat sampah membatalkan **satu proses utuh**: semua notanya kembali piutang dan
baris pencairannya di Penerimaan Kas TU ikut dihapus. Ditolak bila ada nota yang sudah menerima pembayaran lain
sesudah proses itu.

![Riwayat pelunasan kapitasi](img/223-kapitasi-riwayat.jpg)

> Hak di Role Control: **Tambah** = melunaskan, **Hapus** = membatalkan proses.

---

## 5. Ringkas

1. Pasien bayar sebagian di Kasir → sisanya menjadi **piutang**
2. **Pembayaran Piutang RJ** → cari pasien → centang nota → **Proses Pembayaran** → konfirmasi → kwitansi
3. Salah catat → tombol **Riwayat** di nota (nota lunas: tab **Lunas lewat Piutang**) → hapus pembayaran (label Piutang)
4. Nota BPJS → sebulan sekali **Pelunasan Kapitasi BPJS** → batalkan per proses lewat **Riwayat Pelunasan**
