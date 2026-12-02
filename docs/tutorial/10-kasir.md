# Tutorial SIKLIK — Bagian 10: Kasir & Pembayaran

> Untuk petugas kasir (atau apoteker yang merangkap kasir). Dipraktikkan di siklik dev lokal 2 Des 2026 dengan **pasien
> uji** `0008531A — PASIEN UJI TUTORIAL` (RJ **24002**, obat sudah diserahkan di [Bagian 9](09-apotek.md)).
>
> Sebelumnya: [Bagian 9 — Pelayanan Apotek](09-apotek.md).

> **Menu Kasir (satu halaman).** Kasir/TU bisa membuka **Kasir** di sidebar: satu halaman bertab berisi Kasir Rawat Jalan,
> Cash In, Cash Out, Pembayaran Piutang, Bayar Hutang PBF/Non-Medis, Bayar DP PBF/Non-Medis, plus tombol **Cek Saldo Kas**.
> Isinya sama persis dengan menu aslinya; tab yang tampil mengikuti hak akses masing-masing menu.
>
> ![Menu Kasir gabungan](img/186-kasir-gabungan.jpg)

Alur kasir:

1. **Antrian Kasir** → buka **Administrasi** pasien
2. Periksa **rincian tagihan** (admin, uang periksa, jasa, obat, lab, lain-lain)
3. Tab **Kasir**: diskon, **Cara Bayar**, **Nominal Bayar** → **Post Transaksi**
4. **Cetak Kwitansi** → pasien pulang

> **Siapa memegang kasir?** Tergantung klinik. Bila **apotek merangkap kasir**, apoteker membuka Administrasi dari
> Antrian Apotek dan langsung menerima bayar di tab Kasir. Bila **ada pos kasir sendiri**, pasien membayar di kasir dulu
> lalu mengambil obat di apotek. Siapa boleh membuka Administrasi & memposting pembayaran diatur di hak akses role.

> ⚠️ **Syarat akun kasir:** di **Sistem → User Control**, user harus dipetakan ke **Master Kasir** yang aktif
> ([Bagian 1](01-setup-dan-master.md)). Tanpa itu Post Transaksi ditolak: *"Profil kasir Anda belum di-mapping (kasir_id)"*.
> Isi juga **Nama Petugas** — nama ini tercetak di baris "Dicetak oleh" pada kwitansi.

---

## 1. Antrian Kasir

Menu **Rawat Jalan → Kasir Rawat Jalan**. Filter **Status**: *Antrian* (belum bayar), *Selesai* (sudah bayar), *Batal*.

![Antrian kasir](img/105-antrian-kasir.jpg)

Kolom **Waktu Kasir** merangkum perjalanan pasien: Keluar Poli, status Kasir (*Belum Bayar* / *Selesai Pembayaran*),
Masuk & Keluar Apotek, dan siapa yang menyelesaikan Administrasi.

Klik **•••** → **Administrasi**.

![Menu kasir](img/106-menu-kasir.jpg)

### Peringatan kunjungan tertunda

Bila ada kunjungan dari **hari sebelumnya** yang masih *Antrian*, muncul bilah kuning di atas tabel. Klik bilahnya
untuk membuka rincian; tombol tanggal langsung membuka antrian tanggal itu.

![Peringatan kunjungan tertunda](img/203-kasir-tertunda.jpg)

Penting untuk stok: obat pasien RJ baru **mengurangi stok saat dibayar di kasir**. Kunjungan yang tertinggal membuat stok
di siklik lebih besar dari isi rak ([Alur Stok](00-cara-kerja-emr.md#alur-stok-kas-backoffice)). Selesaikan pembayarannya,
atau **Batal Kunjungan** bila pasien tidak jadi dilayani.

---

## 2. Rincian tagihan

Kartu **Total Tagihan** di kanan atas — klik **Lihat Rincian** untuk membuka 10 komponen biaya.

![Rincian tagihan](img/107-rincian-tagihan.jpg)

| Komponen | Sumber |
|---|---|
| **RS Admin, Admin OB, Uang Periksa** | Tarif poli/dokter — **bisa diubah** di kotak hijau ini (Enter / pindah kolom = simpan) |
| Jasa Karyawan / Dokter / Medis, Lain-Lain | Dientri di tab masing-masing (form kiri, daftar kanan; **Enter di Tarif = simpan**) |
| Obat | Tab Obat — disiapkan apotek ([Bagian 9](09-apotek.md)) |
| Laboratorium | **Dikirim dari modul Laboratorium** (Proses Administrasi — [Bagian 14](14-laboratorium.md)). Tab Lab di sini hanya baca |

> 🔒 **Order lab belum diproses = pembayaran terkunci.** Selama petugas lab belum menekan *Proses Administrasi*, tab
> Laboratorium menampilkan peringatan kuning dan Post Transaksi ditolak *"Hasil Lab belum selesai"*. Minta petugas lab
> memproses (atau membatalkan) order dulu.

> ⌨️ **Telusur cepat:** Enter di kolom pencarian yang masih kosong memindahkan ke tab berikutnya — Jasa Karyawan →
> Jasa Dokter → Jasa Medis → Obat → Laboratorium → Lain-Lain → Kasir.

---

## 3. Menerima pembayaran

Tab **Kasir**:

| Kotak | Isi |
|---|---|
| Total Tagihan | Jumlah semua komponen |
| **Diskon** | Bisa diubah (rupiah) |
| Setelah Diskon / Sisa Tagihan | Yang harus dibayar |

1. **Cara Bayar** — ketik lalu pilih akun kas (di klinik contoh: *KAS KLINIK*). Akun ini menentukan jurnal kas.
2. **Nominal Bayar** — uang yang diterima. Muncul **Kembalian** (bila lebih) atau **Kurang Bayar** (bila kurang),
   dan keterangan *akan diproses sebagai LUNAS / CICILAN*.
3. **Post Transaksi** (atau Enter di Nominal Bayar).

![Form pembayaran](img/108-form-bayar.jpg)

Contoh: tagihan Rp 37.000, pasien membayar Rp 50.000 → kembalian Rp 13.000. Yang dicatat di kas = **Rp 37.000**
(tagihan), bukan uang yang diserahkan.

![Pembayaran lunas](img/109-lunas.jpg)

Setelah Post Transaksi:

- Status **Lunas**, semua tab Administrasi **terkunci** (tidak bisa ubah obat/jasa lagi).
- **Riwayat Pembayaran** (kanan, di samping form) mencatat setiap pembayaran:
  - **akun kas** = cara bayar yang dipilih, beserta **akun buku besar** tempat uang dijurnal (contoh: *KAS KLINIK ·
    Akun 1112 — KAS KLINIK*);
  - tanggal-jam, **shift** (mengikuti jam bayar, bukan jam daftar), nama kasir;
  - **Ket** = No. RM / No. RJ (keterangan jurnal kas);
  - nominal, dan **Total Dibayar** di bawahnya.
- Di Antrian Kasir pasien pindah ke filter **Selesai** dengan status *Selesai Pembayaran*.

![Pasien selesai di kasir](img/110-kasir-selesai.jpg)

### Bayar sebagian (cicilan / piutang)

Isi Nominal Bayar **kurang** dari sisa tagihan → status **Cicilan (Belum Lunas)**. Nominal 0 = seluruh tagihan menjadi
piutang. Sisa dilunasi kemudian lewat **Keuangan → Pembayaran Piutang RJ** ([Bagian 20](20-pembayaran-piutang.md)).

---

## 4. Cetak kwitansi

Tombol di bawah modal:

| Tombol | Isi |
|---|---|
| **Cetak Kwitansi** | Semua komponen tagihan, diskon, total, terbilang, tanda tangan kasir & pasien |
| **Cetak Kwitansi Obat** | Rincian obat yang diserahkan & harganya |

![Kwitansi](img/112-kwitansi.jpg)

Pasien selesai — **pulang**.

> 📤 **Pasien BPJS:** setelah pelayanan selesai, kirim **Kunjungan PCare** dari panel **Kirim BPJS** (Bagian 6 & 11).

---

## 5. Membatalkan

| Aksi | Kapan | Hak |
|---|---|---|
| **Batal Kunjungan** (tab Kasir, sebelum bayar) | Pasien pulang **sebelum dilayani** — belum ada layanan, order lab, atau pembayaran. Status jadi *Batal* | `administrasi.batalKunjungan` (Admin) |
| **Kembalikan ke Antrian** (Antrian Kasir, filter Batal) | Batal Kunjungan keliru | sama |
| **Batal Transaksi** (tab Kasir, setelah bayar) | Pembayaran keliru — semua pembayaran dihapus, status kembali *Belum Bayar*, tab terbuka lagi | `administrasi.batalTransaksi` (Admin) |

> Batal Transaksi juga ditolak bila masih ada order lab yang belum diproses. Setiap pembayaran & pembatalan tercatat di
> **Log Aktivitas**.

---

## 6. Ringkas

1. **Kasir Rawat Jalan** → ••• → **Administrasi**
2. Cek **Total Tagihan** (Lihat Rincian); pastikan tidak ada order lab tertunda
3. Tab **Kasir**: Cara Bayar → Nominal Bayar → **Post Transaksi**
4. **Cetak Kwitansi** (dan Kwitansi Obat bila perlu)
5. Kurang bayar = cicilan → lunasi di **Pembayaran Piutang RJ**

---

Berikutnya: [Bagian 11 — PCare Kunjungan Akhir & Rujukan](11-pcare-rujukan.md).
