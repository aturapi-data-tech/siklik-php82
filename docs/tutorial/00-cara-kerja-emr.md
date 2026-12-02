# Tutorial SIKLIK — Mulai di Sini: Alur Rawat Jalan

> Gambaran singkat sebelum membaca bagian lain. Satu gambar ini menjawab: **mulai dari mana, siapa mengisi apa,
> dan urutannya**. Mulai dari **Tahap 1** dan ikuti panah — tiap tahap adalah satu menu dan satu petugas.

![Alur satu kunjungan rawat jalan](img/00-alur-rawat-jalan.png)

| Tahap | Menu | Petugas | Tutorial |
|---|---|---|---|
| 1 Pendaftaran | Rawat Jalan → Daftar Rawat Jalan | Petugas pendaftaran | [Bagian 6](06-pendaftaran-rawat-jalan.md) |
| 2 Pelayanan di poli (EMR) | Rawat Jalan → Pelayanan Rawat Jalan | Perawat, lalu dokter | [Bagian 7](07-pemeriksaan-perawat.md), [8](08-pemeriksaan-dokter.md) |
| ↳ Laboratorium (bila ada order) | Penunjang → Transaksi Laboratorium | Petugas lab | [Bagian 14](14-laboratorium.md) |
| 3 Apotek | Rawat Jalan → Antrian Apotek RJ | Apoteker | [Bagian 9](09-apotek.md) |
| 4 Kasir | Rawat Jalan → Kasir Rawat Jalan | Kasir | [Bagian 10](10-kasir.md) |
| Sesudah pelayanan | Bridging PCare / Rujukan · Coding & Kirim SATUSEHAT | Admin / rekam medis | [Bagian 11](11-pcare-rujukan.md), [12](12-coding-satusehat.md), [13](13-kirim-satusehat.md) |

---

## Intinya

- **Satu kunjungan = satu berkas EMR.** Pendaftaran membuat berkasnya; perawat, dokter, lab, apotek, dan kasir
  membuka berkas yang **sama** dan mengisi bagiannya masing-masing. Tidak ada yang mengetik ulang data pos sebelumnya.
- **Isi EMR mengikuti SOAP**: **S** keluhan (perawat), **O** pemeriksaan (perawat/dokter), **A** diagnosa (dokter),
  **P** rencana — resep, lab, tindak lanjut (dokter).
- **Dokter tanda tangan elektronik → EMR terkunci.** Sesudahnya isi klinis tidak bisa diubah lagi; yang masih bisa
  ditambah hanya kode SATUSEHAT (Coding) dan dokumen.
- **Biaya terkumpul otomatis**: jasa dari EMR, obat dari apotek, lab dari modul lab — kasir tinggal menagih.
- **Kiriman ke luar** (BPJS PCare, rujukan, SATUSEHAT) dilakukan **sesudah** pelayanan, dari panelnya masing-masing.

## Belajar per sesi

Tutorial dikelompokkan menjadi sesi — pelajari sesi yang sesuai tugas Anda, berurutan dari atas. Daftar di kiri layar
mengikuti sesi yang sama, dan tombol **berikutnya** di bawah tiap bagian mengikuti urutan belajar.

| Sesi | Untuk | Bagian |
|---|---|---|
| **1 · Persiapan Data** | Admin (sekali di awal) | [1 Setup](01-setup-dan-master.md) · [2 Lab](02-master-laboratorium.md) · [3 Obat](03-master-produk-apotek.md) · [4 Akuntansi](04-master-akuntansi.md) · [5 Dokter, Poli, Pasien](05-dokter-poli-pasien.md) · [Ceklis](99-ceklis-data-sebelum-operasional.md) |
| **2 · Pelayanan Rawat Jalan** | Pendaftaran, perawat, dokter, lab, apoteker, kasir | [6 Pendaftaran](06-pendaftaran-rawat-jalan.md) · [7 Perawat](07-pemeriksaan-perawat.md) · [8 Dokter](08-pemeriksaan-dokter.md) · [14 Laboratorium](14-laboratorium.md) · [9 Apotek](09-apotek.md) · [10 Kasir](10-kasir.md) |
| **3 · BPJS & SATUSEHAT** | Dokter, rekam medis, admin | [11 PCare & Rujukan](11-pcare-rujukan.md) · [12 Coding SATUSEHAT](12-coding-satusehat.md) · [13 Kirim SATUSEHAT](13-kirim-satusehat.md) |
| **4 · Gudang & Stok** | Petugas gudang, apoteker | [18 Penerimaan Barang](18-penerimaan-barang.md) · [17 Kartu Stock](17-kartu-stock.md) |
| **5 · Keuangan Harian** | Kasir, TU, keuangan | [15 Kas Masuk & Keluar](15-kas-masuk-keluar.md) · [16 Saldo & Arus Kas](16-saldo-arus-kas.md) · [20 Piutang](20-pembayaran-piutang.md) · [19 Hutang & DP](19-hutang-dan-uang-muka.md) |
| **6 · Laporan & Tutup Buku** | Keuangan, pimpinan | [21 Laporan Keuangan](21-laporan-keuangan.md) · [22 Tutup Buku](22-tutup-buku-tahunan.md) · [23 Laporan Kunjungan & Pendapatan](23-laporan-manajemen.md) |

Sesi 4–6 sebaiknya diawali membaca gambar **Alur stok & kas** di bawah.

## Alur stok & kas (backoffice)

Dua gambar konsep untuk petugas gudang dan keuangan — baca dulu sebelum Bagian 15–23.

### Alur stok obat & barang

![Alur stok obat & barang](img/00-alur-stok.png)

### Alur kas klinik

![Alur kas klinik](img/00-alur-kas.png)

## Baca sesuai peran

| Peran | Bagian |
|---|---|
| Admin (sekali di awal) | [1 Setup & Master](01-setup-dan-master.md) · [2 Lab](02-master-laboratorium.md) · [3 Obat](03-master-produk-apotek.md) · [4 Akuntansi](04-master-akuntansi.md) · [5 Dokter, Poli & Pasien](05-dokter-poli-pasien.md) |
| Pendaftaran | [6 Pendaftaran Rawat Jalan](06-pendaftaran-rawat-jalan.md) |
| Perawat | [7 Pemeriksaan Perawat](07-pemeriksaan-perawat.md) |
| Dokter | [8 Pemeriksaan Dokter](08-pemeriksaan-dokter.md) · [11 PCare & Rujukan](11-pcare-rujukan.md) · [14 Laboratorium §5](14-laboratorium.md) |
| Petugas lab | [14 Laboratorium](14-laboratorium.md) |
| Apoteker | [9 Apotek](09-apotek.md) |
| Kasir | [10 Kasir](10-kasir.md) · [20 Pembayaran Piutang](20-pembayaran-piutang.md) |
| Rekam medis / admin SATUSEHAT | [12 Coding SATUSEHAT](12-coding-satusehat.md) · [13 Kirim SATUSEHAT](13-kirim-satusehat.md) |
| Keuangan / TU | [15 Kas Masuk & Keluar](15-kas-masuk-keluar.md) · [16 Saldo Kas & Arus Kas](16-saldo-arus-kas.md) · [19 Hutang & Uang Muka](19-hutang-dan-uang-muka.md) · [20 Pembayaran Piutang](20-pembayaran-piutang.md) · [21 Laporan Keuangan](21-laporan-keuangan.md) · [22 Tutup Buku](22-tutup-buku-tahunan.md) |
| Pimpinan / manajemen | [21 Laporan Keuangan](21-laporan-keuangan.md) · [23 Laporan Kunjungan & Pendapatan](23-laporan-manajemen.md) |
| Gudang | [17 Kartu Stock](17-kartu-stock.md) · [18 Penerimaan Barang](18-penerimaan-barang.md) |

Sebelum klinik mulai memakai siklik: [ceklis data sebelum operasional](99-ceklis-data-sebelum-operasional.md).
