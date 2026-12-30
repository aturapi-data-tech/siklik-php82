# Tutorial SIKLIK — Bagian 6: Pendaftaran Rawat Jalan

> Untuk petugas pendaftaran. Dipraktikkan di siklik dev lokal 2 Des 2026 dengan **pasien uji**
> (`0008531A — PASIEN UJI TUTORIAL`, NIK palsu `9999…`). Kunjungan uji (RJ **24002**) dipakai lagi di bagian berikutnya.
> Gambar pasien BPJS dibuat dengan data BPJS **sementara** (kartu, kode dokter, jadwal palsu) yang sudah dihapus lagi.
> Tidak ada data yang terkirim ke BPJS saat membuat tutorial ini.
>
> Sebelumnya: [Bagian 5 — Poli, Dokter & Pasien](05-dokter-poli-pasien.md).

Pasien bisa masuk lewat **dua pintu**:

| Pintu | Siapa yang mendaftarkan | Di siklik |
|---|---|---|
| **A. Loket** | Petugas, saat pasien datang | Daftar Rawat Jalan → **+ Pendaftaran** |
| **B. Mobile JKN** | Pasien sendiri, dari HP, sebelum datang | Booking Rawat Jalan → **Checkin** saat pasien tiba |

Dua pintu itu bertemu di **Daftar Rawat Jalan**: pasien masuk antrean dokter. Untuk pasien **BPJS**, pengiriman ke
BPJS lalu dilakukan dari satu tempat yang sama, yaitu panel **Kirim BPJS** (bagian 4).

> 💡 **Menyimpan pendaftaran ≠ mengirim ke BPJS.** Simpan hanya mencatat di siklik. Kiriman ke BPJS
> (antrean & PCare) ditekan sendiri lewat panel Kirim BPJS, supaya petugas tahu persis apa yang sudah terkirim.

![Pendaftaran rawat jalan dari awal sampai tersimpan](img/pendaftaran-rj.gif)

---

## 1. Persiapan (sekali, oleh admin)

Pasien BPJS hanya bisa dikirim ke BPJS bila data ini lengkap (lihat [Bagian 5](05-dokter-poli-pasien.md) dan
[Ceklis](99-ceklis-data-sebelum-operasional.md)):

| Data | Di mana | Dipakai untuk |
|---|---|---|
| **ID BPJS** pasien (13 digit) | Master Pasien | Antrean BPJS & PCare |
| **Kode Poli BPJS** | Master Poli | Antrean BPJS & PCare |
| **Kode Dokter BPJS** | Master Dokter | Antrean BPJS & Mobile JKN |
| **Jadwal dokter** (hari + jam mulai/selesai + kuota) | Master → Jadwal Mingguan | Mobile JKN: pasien hanya bisa memilih dokter yang punya jadwal |
| Kredensial **BPJS Antrean FKTP** & **PCare** | Sistem → Pengaturan Integrasi | Koneksi ke BPJS |

Kalau ada yang kosong, pendaftaran **tetap tersimpan**, hanya kiriman ke BPJS yang belum bisa. Panel Kirim BPJS
menyebutkan apa yang kurang:

![Panel menyebut data yang kurang](img/62-panel-bpjs-kurang.jpg)

---

## 2. Pintu A — Mendaftar di loket

Menu: **Rawat Jalan → Daftar Rawat Jalan**. Layar dibuka dengan tanggal hari ini dan status **Antrian**.
Filter: Status (Antrian/Selesai/Batal/Rujuk), Klaim (Umum/BPJS), Dokter. Kolom cari: No RJ, No RM, atau nama.

Klik **+ Pendaftaran Rawat Jalan**.

![Form pendaftaran kosong](img/50-daftar-form-kosong.jpg)

| Langkah | Isi | Maksudnya |
|---|---|---|
| Tanggal RJ & Shift | Terisi otomatis (sekarang) | Ubah hanya bila mendaftarkan susulan |
| **Pasien Baru** | Nyalakan bila pasien **pertama kali** berobat | **Tidak otomatis**. Pasien baru dikenai biaya administrasi pasien baru (Master Parameter "PASIEN BARU RJ", saat ini Rp5.000) |
| **Cari Pasien** | No RM / nama / NIK / No BPJS / alamat, lalu klik hasilnya | Belum ada? Klik **Master Pasien** (kiri bawah) untuk membuat pasien baru dulu |
| **Cari Dokter - Poli** | Nama atau kode dokter | Poli ikut otomatis |
| **Jenis Klaim** | **UMUM** atau **BPJS** | Siapa yang membayar |

![Form terisi, penjamin UMUM](img/51-daftar-form-umum.jpg)

Setelah memilih pasien, **periksa kartu ringkasnya** (nama, jenis kelamin, umur, alamat, NIK). Yang salah diperbaiki
di Master Pasien dulu.

**Pasien BPJS** — muncul dua pilihan tambahan:

![Pilihan tambahan untuk BPJS](img/52-daftar-form-bpjs.jpg)

| Pilihan | Isi |
|---|---|
| Kunjungan Sakit / Sehat | **Sakit** = datang dengan keluhan. **Sehat** = cek kesehatan, imunisasi, KB |
| Tempat Pelayanan (Tkp) | **RJTP** = rawat jalan biasa. **Promotif** = penyuluhan, senam prolanis |

Klik **Simpan** → *"Data Rawat Jalan berhasil disimpan."* Pasien masuk antrean dokter.
Pasien BPJS: lanjut ke **panel Kirim BPJS** (bagian 4) — *Tambah Antrean → Hadir → Kirim Pendaftaran*.

![Pendaftaran ganda ditolak](img/56-daftar-ganda-ditolak.jpg)

> 🛑 **Pendaftaran ganda ditolak.** Pasien yang sudah terdaftar di **dokter yang sama hari itu** tidak bisa
> didaftarkan lagi (*"Pasien sudah terdaftar di dokter yang sama hari ini (No. RJ …)"*). Ke dokter **lain** boleh.

---

## 3. Pintu B — Pasien daftar sendiri lewat Mobile JKN

1. **Pasien**, di aplikasi Mobile JKN: memilih klinik, poli, dokter, dan jam. BPJS meneruskannya ke siklik dan pasien
   langsung mendapat **nomor antrean** & **kode booking**. Petugas tidak perlu berbuat apa-apa.
2. **Petugas**, menu **Rawat Jalan → Booking Rawat Jalan**: booking muncul, dikelompokkan per tanggal dan dokter,
   berstatus **Belum**. Di kolom Aksi ada tombol **Checkin** (hijau) dan **Batalkan** (merah).

   ![Booking Mobile JKN: baris bawah menunggu pasien, baris atas sudah Checkin](img/57-booking-jkn-belum.jpg)

3. **Pasien datang** → petugas klik **Checkin**. Inilah "persetujuan" petugas:
   - siklik membuat kunjungan RJ — pasien masuk **Daftar Rawat Jalan** & antrean dokter, klaim BPJS;
   - status **Hadir** otomatis dikirim ke BPJS (hasilnya tercatat di panel Kirim BPJS);
   - booking berubah menjadi **Checkin** (tidak ada tombol lagi di barisnya). Pasien yang ternyata tidak jadi
     diperiksa dibatalkan lewat **Batal Kunjungan** di Administrasi (bagian 5), bukan di layar Booking.

   Checkin **ditolak** bila: bukan hari periksanya, lebih dari 1 jam sebelum jam praktik, jam praktik sudah lewat,
   atau kuota dokter penuh. Pasien yang tidak jadi datang: klik **Batalkan** (isi alasannya).
   Salah klik Batalkan? Pada booking berstatus *Batal* ada tombol **Aktifkan lagi** — statusnya kembali *Belum*.
4. Lanjut ke **panel Kirim BPJS** (bagian 4) — cukup **Kirim Pendaftaran** PCare. *Tambah Antrean* tidak perlu:
   antreannya sudah dibuat oleh Mobile JKN.

> Bila kiriman Hadir ke BPJS gagal (mis. koneksi terputus), Checkin **tetap berhasil** dan muncul pesan oranye
> berisi alasannya. Status Hadir lalu bisa dikirim ulang dari panel Kirim BPJS (bagian 4).

---

## 4. Panel Kirim BPJS

Untuk setiap pasien BPJS, baris di Daftar RJ punya deretan chip **BPJS**:

![Chip BPJS di Daftar RJ](img/59-daftar-rj-chip-bpjs.jpg)

| Chip | Artinya |
|---|---|
| **Antrean** / **Antrean JKN** | Antrean pasien sudah ada di BPJS (JKN = dibuat Mobile JKN) |
| **Hadir** / **Tidak Hadir** | Status kehadiran yang sudah diterima BPJS |
| **Daftar PCare** | Pendaftaran PCare berhasil — pasien punya no. urut PCare |
| **Kunjungan PCare** | Kunjungan PCare berhasil — pelayanan selesai di BPJS |

Biru bercentang = sudah, abu-abu = belum. Klik chip mana pun (atau **••• → Kirim BPJS / Waktu Layanan**) untuk
membuka panel:

![Panel Kirim BPJS — pasien loket](img/61-panel-bpjs-loket.jpg)

| Kartu | Kapan ditekan | Tombol |
|---|---|---|
| **1 · Antrean BPJS** | Saat pasien datang | Loket: **Tambah Antrean**, lalu **Hadir**. Mobile JKN: cukup **Hadir** (sudah otomatis saat Checkin). Pasien pulang sebelum dipanggil / tidak datang: **Tidak Hadir** |
| **2 · Pendaftaran PCare** | Di awal, **sebelum diperiksa** | **Kirim Pendaftaran** — tanda vital boleh masih kosong (dikirim 0); pasien dapat no. urut PCare |
| **3 · Kunjungan PCare** | **Setelah pelayanan selesai** | **Kirim Kunjungan** — membawa tanda vital lengkap, diagnosa, terapi, tindak lanjut & prognosa (dibahas di Bagian 8) |

Setiap kartu menampilkan statusnya (✓ / ✗) dan **pesan dari BPJS bila ditolak**. Yang ditolak cukup diklik lagi
setelah penyebabnya dibereskan. Contoh pasien Mobile JKN yang status Hadir-nya belum diterima:

![Panel Kirim BPJS — pasien Mobile JKN, Hadir belum diterima](img/60-panel-bpjs-jkn.jpg)

**Waktu Layanan per Pos** (bawah panel) mencatat jam pasien di tiap pos — daftar, tunggu poli, masuk poli, selesai poli,
apotek, obat diserahkan — beserta selisih menitnya. Ini untuk **evaluasi waktu tunggu** klinik; tidak dikirim ke BPJS.

> Pasien **UMUM** tidak punya chip BPJS. Panelnya tetap bisa dibuka untuk melihat Waktu Layanan per Pos.

---

## 5. Tombol lain di baris pasien

![Menu opsi kunjungan](img/54-daftar-menu-opsi.jpg)

| Tombol | Fungsinya |
|---|---|
| **Etiket** | Cetak label identitas pasien |
| **•••** → TaskId4 / TaskId5 / TaskId Antrean | Mencatat jam masuk poli / dipanggil — mengisi **Waktu Layanan per Pos** |
| **•••** → Pendaftaran Ubah | Memperbaiki pendaftaran (salah dokter / penjamin) selama pasien belum dilayani |
| **•••** → Kirim BPJS / Waktu Layanan | Panel bagian 4 |
| **•••** → Kirim Satu Sehat | Pengiriman data kunjungan ke SATUSEHAT (Bagian 12) |
| **•••** → Coding SATUSEHAT | Memberi kode SNOMED/KFA sesudah pelayanan (Bagian 9) |
| **•••** → Batal Layanan | Muncul hanya pada kunjungan berstatus *Batal*: membatalkan data yang sudah terkirim ke BPJS dan SATUSEHAT |

### Pasien tidak jadi berobat: dibatalkan, tidak dihapus

Kunjungan **tidak pernah dihapus**, supaya nomor RJ dan riwayatnya utuh.

| Langkah | Di mana | Siapa |
|---|---|---|
| **Batal Kunjungan** → status **Batal** | **Administrasi** pasien → tab Kasir → **Batal Kunjungan** | Admin |
| Syaratnya | Belum ada layanan apa pun: jasa, obat, lab (termasuk order lab), radiologi, lain-lain, atau pembayaran | |
| **Kembalikan ke Antrian** (bila keliru) | **Antrian Kasir** → baris *Batal* → **Kembalikan ke Antrian**. Tidak bisa lagi sesudah Batal Layanan | Admin |
| **Batal Layanan** (bila data sudah terkirim) | **•••** di Daftar RJ, atau menu **Rujukan → Batal Layanan** (Bagian 13) | Admin |

![Batal Kunjungan di tab Kasir](img/55-kasir-batal-kunjungan.jpg)

Kunjungan Batal tidak ikut tagihan, antrean, maupun laporan keuangan.

> Bedakan dengan **Batal Transaksi** di Kasir: itu membatalkan **pembayaran**, bukan kunjungannya.

---

## 6. Ringkas

```
 Pintu A — LOKET                          Pintu B — MOBILE JKN
 + Pendaftaran → pasien, dokter, klaim    Pasien booking di HP
 Simpan                                   Booking Rawat Jalan → Checkin
        │                                        │  (Hadir otomatis)
        └────────────► Daftar Rawat Jalan ◄──────┘
                              │  pasien BPJS
                              ▼
                   Panel Kirim BPJS
        1. Antrean: Tambah Antrean + Hadir (loket saja)
        2. Kirim Pendaftaran PCare  ← sebelum diperiksa
        3. Kirim Kunjungan PCare    ← setelah pelayanan selesai (Bagian 8)
```
