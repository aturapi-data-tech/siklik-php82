# Tutorial SIKLIK — Bagian 6: Pendaftaran Rawat Jalan

> Untuk petugas pendaftaran. Dipraktikkan di siklik dev lokal 2 Des 2026 dengan **pasien uji**
> (`0008531A — PASIEN UJI TUTORIAL`, NIK palsu `9999…`) dan penjamin **UMUM**, sehingga tidak ada data yang terkirim ke BPJS.
> Kunjungan uji ini (RJ **24002**) dipakai lagi di bagian-bagian berikutnya sampai pasien membayar di kasir.
>
> Sebelumnya: [Bagian 5 — Poli, Dokter & Pasien](05-dokter-poli-pasien.md).

Pendaftaran hanya butuh **3 pilihan**: *siapa pasiennya, ke dokter siapa, dan siapa yang membayar*.
Setelah disimpan, pasien langsung masuk antrean dokter.

![Pendaftaran rawat jalan dari awal sampai tersimpan](img/pendaftaran-rj.gif)

---

## 1. Layar Daftar Rawat Jalan

Menu: **Rawat Jalan → Daftar Rawat Jalan**.

- Layar dibuka dengan **tanggal hari ini** dan status **Antrian**, yaitu pasien yang sudah daftar tapi belum selesai dilayani.
- Filter **Status**: Antrian / Selesai / Batal / Rujuk. **Klaim**: Umum / BPJS. **Dokter**: per dokter.
- Kolom cari: No RJ, No RM, atau nama pasien.

---

## 2. Mendaftarkan pasien

Klik **+ Pendaftaran Rawat Jalan**.

![Form pendaftaran kosong](img/50-daftar-form-kosong.jpg)

| Langkah | Isi | Maksudnya |
|---|---|---|
| Tanggal RJ & Shift | Terisi otomatis (sekarang) | Shift mengikuti jam. Ubah hanya bila mendaftarkan susulan |
| **Pasien Baru** | Nyalakan bila pasien **pertama kali** berobat | **Tidak otomatis**: petugas yang menentukan. Pasien baru dikenai **biaya administrasi pasien baru** (Master Parameter "PASIEN BARU RJ", saat ini Rp5.000). Pasien lama: biarkan mati |
| **Cari Pasien** | Ketik No RM / nama / NIK / No BPJS / alamat, lalu klik hasilnya | Belum ada? Klik **Master Pasien** (kiri bawah) untuk membuat pasien baru dulu, lalu cari lagi |
| **Cari Dokter - Poli** | Ketik nama atau kode dokter | Poli ikut otomatis sesuai Master Dokter |
| **Jenis Klaim** | **UMUM** atau **BPJS** | Siapa yang membayar. Pilihan mengikuti Master Tipe Klaim |

![Form terisi, penjamin UMUM](img/51-daftar-form-umum.jpg)

Setelah memilih pasien, **periksa kartu ringkasnya**: nama, jenis kelamin, umur, alamat, NIK.
Kalau ada yang salah (mis. jenis kelamin), perbaiki di **Master Pasien** sebelum melanjutkan.

### Pasien BPJS

![Pilihan tambahan untuk BPJS](img/52-daftar-form-bpjs.jpg)

Bila **BPJS** dipilih, muncul dua pilihan tambahan untuk PCare:

| Pilihan | Isi |
|---|---|
| Kunjungan Sakit / Sehat | **Sakit** = datang dengan keluhan (paling sering). **Sehat** = cek kesehatan, imunisasi, KB |
| Tempat Pelayanan (Tkp) | **RJTP** = rawat jalan biasa. **Promotif** = penyuluhan, kelas ibu hamil, senam prolanis |

Syarat pasien BPJS bisa dikirim ke PCare: pasien punya **ID BPJS**, poli punya **Kode Poli BPJS**, dan dokter punya
**Kode Dokter BPJS** (lihat [Bagian 5](05-dokter-poli-pasien.md)). Kalau salah satunya kosong, pendaftaran **tetap tersimpan**
di siklik, tapi pengiriman ke BPJS dilewati dan muncul keterangannya.

Saat **Simpan**, pasien BPJS juga **otomatis didaftarkan ke Antrean FKTP BPJS**. Pendaftaran ke **PCare** menyusul
setelah perawat mengisi tanda vital (Bagian 7).

Klik **Simpan**. Muncul pesan *"Data Rawat Jalan berhasil disimpan."*

![Pendaftaran ganda ditolak](img/56-daftar-ganda-ditolak.jpg)

> 🛑 **Pendaftaran ganda ditolak.** Bila pasien sudah terdaftar di **dokter yang sama hari itu**, muncul pesan
> *"Pasien sudah terdaftar di dokter yang sama hari ini (No. RJ …)"*. Cari kunjungan yang sudah ada, jangan
> mendaftar ulang. Ke dokter **lain** di hari yang sama tetap boleh.

---

## 3. Setelah tersimpan

![Pasien masuk daftar antrean](img/53-daftar-hasil.jpg)

Pasien muncul di daftar dengan:
- **Nomor antrean** (angka besar di kiri), urut per dokter per hari
- Status **Antrian**, plus kemajuan **EMR %** dan **E-Resep %** yang terisi saat dokter memeriksa
- **Administrasi**, **Tindak Lanjut**, dan **Tanggal Kontrol**, yang terisi di tahap berikutnya
- Deretan **SATU SEHAT**: 13 chip, satu per jenis data (Encounter, Condition, tanda vital, …, Selesai). Chip berubah **hijau bercentang** saat data itu sudah terkirim. Klik chip mana pun untuk membuka panel kirim

Tombol di baris pasien:

![Menu opsi kunjungan](img/54-daftar-menu-opsi.jpg)

| Tombol | Fungsinya |
|---|---|
| **Etiket** | Cetak label identitas pasien (untuk map/berkas) |
| **•••** → TaskId4 / TaskId5 / TaskId Antrean | Mencatat waktu pasien masuk poli / dipanggil. Saat ini **hanya tercatat di siklik**; pengiriman TaskID ke Antrean BPJS belum aktif |
| **•••** → Pendaftaran Ubah | Memperbaiki pendaftaran, mis. salah dokter atau salah penjamin |
| **•••** → Kirim Satu Sehat | Membuka panel pengiriman data kunjungan ke SATUSEHAT |
| **•••** → Batal Antrean (Task 99) | Mencatat bahwa **antrean** batal, sebelum pasien masuk poli (TaskId4/5). **Tidak** membatalkan kunjungan di siklik. Saat ini hanya tercatat di siklik; pembatalan di Antrean BPJS belum otomatis |

> 💡 Salah memilih pasien, dokter, atau penjamin? Pakai **Pendaftaran Ubah** selama pasien belum dilayani.

### Pasien tidak jadi berobat: dibatalkan, tidak dihapus

Kunjungan di siklik **tidak pernah dihapus**, supaya nomor RJ dan riwayatnya tetap utuh. Untuk pasien
yang pulang sebelum dilayani, admin membatalkannya dari **Administrasi**:

| Langkah | Di mana | Siapa |
|---|---|---|
| **Batal Kunjungan** → status jadi **Batal** | Buka **Administrasi** pasien (dari Antrian Kasir atau Pelayanan RJ) → tab Kasir → **Batal Kunjungan** | Admin |
| Syaratnya | Belum ada layanan apa pun: jasa, obat, lab (termasuk order lab), radiologi, lain-lain, atau pembayaran | |
| **Kembalikan ke Antrian** (bila pembatalan keliru) | **Antrian Kasir** → baris pasien berstatus *Batal* → **Kembalikan ke Antrian** | Admin |

![Batal Kunjungan di tab Kasir](img/55-kasir-batal-kunjungan.jpg)

Kunjungan **Batal** tidak ikut tagihan, antrean, maupun laporan keuangan. Untuk pasien **BPJS**, catat juga
*Batal Antrean (Task 99)* di Daftar RJ.

> Bedakan dengan **Batal Transaksi** di Kasir: itu membatalkan **pembayaran** (Lunas → belum bayar), bukan kunjungannya.

---

## 4. Ringkas

1. **+ Pendaftaran Rawat Jalan**
2. Pasien Baru? → nyalakan
3. Cari & pilih **pasien** → periksa kartunya
4. Cari & pilih **dokter**
5. Pilih **Jenis Klaim** (BPJS: Sakit/Sehat + RJTP)
6. **Simpan** → pasien masuk antrean dokter (pendaftaran ganda ke dokter yang sama hari itu ditolak)

---

Berikutnya: Bagian 7 — Pemeriksaan & EMR *(segera)*.
