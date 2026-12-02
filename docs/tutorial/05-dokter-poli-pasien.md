# Tutorial SIKLIK — Bagian 5: Poli, Dokter & Pasien

> Untuk admin & petugas pendaftaran. Dipraktikkan di siklik dev lokal 2 Des 2026.
> Gambar Dokter & Pasien diambil dari **form kosong** supaya tidak memuat data pribadi.
> Tombol yang menghubungi BPJS/SATUSEHAT (Sync BPJS, Cek BPJS, UUID Pasien) **tidak** diklik saat membuat tutorial.
>
> Sebelumnya: [Bagian 4 — Master Akuntansi](04-master-akuntansi.md).

Tiga master ini adalah **"KTP"-nya pelayanan**. Poli dan Dokter diisi sekali oleh admin. Pasien diisi
petugas pendaftaran setiap ada pasien baru. Ketiganya punya kolom yang **dibaca BPJS dan SATUSEHAT**.
Kalau kolom itu kosong atau salah, pelayanan tetap bisa jalan, tapi **pengiriman ke BPJS/SATUSEHAT gagal**.

Urutan mengisi: **Poli → Dokter → (User dokter di User Control) → Pasien**.

---

## 1. Poli

![Daftar poli](img/40-poli-daftar.jpg)

![Form poli](img/41-poli-form.jpg)

| Kolom | Isi | Maksudnya |
|---|---|---|
| Poli ID | Angka, mis. `1` | Tidak bisa diganti setelah disimpan |
| **Nama Poli** | mis. `POLI UMUM`, `POLI GIGI` | Pilihan saat pendaftaran |
| **Kode Poli BPJS** | mis. `001` (Umum), `002` (Gigi) | Kode poli di PCare & Antrean BPJS. **Kosong = kunjungan poli ini tidak bisa dikirim ke BPJS** |
| **UUID** | Kode panjang dari SATUSEHAT | Location ID poli di SATUSEHAT. **Kosong = kunjungan tidak bisa dikirim ke SATUSEHAT** |

- Tombol **Sync BPJS** mengambil daftar poli dari PCare, lalu mengisi Kode Poli BPJS untuk poli yang
  namanya cocok. Gunakan sekali saat setup, lalu periksa hasilnya.
- UUID Location didapat saat klinik mendaftarkan lokasinya di SATUSEHAT. Salin dari sana.

> ✅ Saat ini kedua poli sudah lengkap: Kode BPJS dan UUID terisi.

---

## 2. Dokter

![Form dokter (atas)](img/42-dokter-form.jpg)

![Form dokter (bawah)](img/43-dokter-form-bawah.jpg)

### Data dokter

| Kolom | Isi | Maksudnya |
|---|---|---|
| **ID Dokter** | Kode singkat, mis. `05` | ⚠️ **Harus sama persis dengan "Kode User" akun dokter itu di User Control.** Lewat kode inilah siklik tahu dokter yang login, TTD-nya di surat, dan kunjungan miliknya |
| **Nama Dokter** | Lengkap dengan gelar | Tampil di EMR, resep, surat |
| **Poli** | Pilih poli tempat praktik | Dokter muncul saat poli ini dipilih di pendaftaran |
| Telepon, Alamat | Opsional | |
| **Kode Dokter BPJS** | Kode dari PCare | **Wajib untuk pasien BPJS & rujukan.** Kosong → BPJS menolak dengan pesan *"dokter tidak valid"* |
| **UUID** | Practitioner ID (IHS) dari SATUSEHAT | Wajib untuk kirim kunjungan, diagnosa, resep, dan lab ke SATUSEHAT |
| **NIK** | 16 digit | Dipakai mencari UUID dokter di SATUSEHAT |
| Status Aktif | Nyala/mati | Mati = tidak muncul di pendaftaran |

- Tombol **Sync BPJS** di daftar dokter mengambil daftar dokter dari PCare, lalu mengisi Kode Dokter BPJS
  untuk dokter yang **namanya cocok**. Nama di siklik harus mirip dengan nama di PCare. Periksa hasilnya satu per satu.

### Tarif

| Kolom | Isi | Maksudnya |
|---|---|---|
| **Tarif Poli** | mis. `20000` | **Biaya periksa dokter**, otomatis masuk tagihan setiap kunjungan ke dokter ini (untuk semua penjamin, sama seperti aplikasi lama) |
| **RS Admin** | mis. `0` | Biaya administrasi tambahan per kunjungan dokter ini |
| Gaji Pokok | Opsional | Catatan |
| Tarif UGD, Tarif Poli BPJS, Tarif UGD BPJS | — | **Tidak dipakai** di klinik pratama. Boleh dikosongkan |

> 💡 Tarif Poli & RS Admin disalin ke kunjungan saat **Administrasi RJ** dibuka. Setelah tersalin,
> kasir masih bisa menyesuaikannya untuk kunjungan itu, dan **mengubah master tidak mengubah kunjungan yang sudah tersalin**.

### Cek kelengkapan dokter saat ini

| | Terisi |
|---|---|
| Dokter aktif | 10 |
| Kode Dokter BPJS | **0 dari 10** ⚠️ |
| UUID SATUSEHAT | 3 dari 10 |
| Punya akun user dengan kode sama | 8 dari 10 |

Sebelum melayani pasien BPJS lewat siklik, **Kode Dokter BPJS semua dokter wajib diisi** (Sync BPJS, atau ketik manual dari PCare).

---

## 3. Pasien

Diisi petugas pendaftaran untuk **pasien baru**. Pasien lama cukup dicari (nama / No. RM / NIK), tidak perlu dibuat ulang.

### 3.1 Data dasar

![Data dasar pasien](img/44-pasien-data-dasar.jpg)

| Kolom | Isi | Maksudnya |
|---|---|---|
| Reg No (No. RM) | — | **Dibuat otomatis** saat disimpan |
| **Nama Pasien** | Sesuai KTP, min. 3 huruf | Gelar & nama panggilan punya kolom sendiri |
| **Tempat & Tanggal Lahir** | `dd/mm/yyyy` | Umur dihitung otomatis |
| Pasien Tidak Dikenal | Nyala/mati | Untuk pasien tanpa identitas (lihat catatan di 3.3) |

### 3.2 Data sosial & budaya

![Data sosial, budaya, identitas](img/45-pasien-sosial-identitas.jpg)

> ⚠️ **Form sudah terisi nilai bawaan**: Laki-laki, Islam, Belum Kawin, SLTA, Pegawai Swasta, Suku Jawa.
> Nilai ini **bukan** data pasien. **Periksa dan ganti satu per satu.** Kesalahan paling sering adalah pasien
> perempuan tersimpan sebagai laki-laki karena kolom ini terlewat.

Jenis Kelamin, Agama, Status Perkawinan, Pendidikan, dan Pekerjaan **wajib** dipilih (tanda `*`).

### 3.3 Identitas: NIK, BPJS, SATUSEHAT

| Kolom | Isi | Maksudnya |
|---|---|---|
| **NIK** | **16 digit**, sesuai KTP/KK | Wajib. Kunci pencarian pasien di BPJS & SATUSEHAT |
| **ID BPJS** | No. kartu JKN, 13 digit | Untuk pasien BPJS |
| Tombol **Cek BPJS** | — | Mencari peserta di PCare dengan NIK/No. Kartu: status aktif dan faskes terdaftar |
| **Patient UUID** | Terisi lewat tombol **UUID Pasien** | ID pasien di SATUSEHAT, dicari dari NIK. Diperlukan untuk kirim data kunjungan ke SATUSEHAT |
| Paspor | Untuk WNA | |

Catatan khusus (tertulis juga di form):
- **Bayi baru lahir**: NIK diisi **NIK ibu**, nama ditulis `Bayi Ny (Nama Ibu)`.
- **Pasien tidak dikenal**: form menyarankan NIK dikosongkan, tetapi saat ini NIK tetap **wajib 16 digit**
  sehingga pasien seperti ini belum bisa disimpan. Hubungi admin bila terjadi.

> 📊 Kondisi data saat ini: dari 8.530 pasien, 8.292 punya NIK 16 digit, 4.414 punya No. BPJS, dan
> baru **220** yang punya Patient UUID. UUID cukup diisi saat pasien datang berkunjung, dengan menekan **UUID Pasien**.

### 3.4 Alamat

![Alamat pasien](img/46-pasien-alamat.jpg)

| Kolom | Isi | Maksudnya |
|---|---|---|
| **Alamat, RT, RW** | Sesuai KTP | Wajib |
| **Cari Desa** | Ketik nama desa/kecamatan | Mengisi Desa, Kecamatan, Kota, Provinsi sekaligus. **Kode desa dipakai saat mendaftarkan pasien ke SATUSEHAT** |
| Alamat Domisili | Tempat tinggal sekarang | Nyalakan **Sama dengan Identitas** bila sama dengan KTP |

> Kota/Provinsi bawaan adalah **Tulungagung / Jawa Timur**. Pastikan desa dipilih lewat **Cari Desa**,
> jangan dibiarkan bawaan untuk pasien dari luar kota.

### 3.5 Kontak & keluarga

- **No HP Pasien** wajib (6–15 angka, tanpa spasi atau `+`).
- Penanggung jawab, Ayah, dan Ibu opsional. Isi untuk pasien anak atau lansia.

---

## 4. Cek cepat

- [ ] Setiap poli punya **Kode Poli BPJS** dan **UUID**
- [ ] Setiap dokter aktif punya **Kode Dokter BPJS**, **UUID**, NIK, Poli, dan Tarif Poli
- [ ] **ID Dokter = Kode User** akun dokter di User Control
- [ ] Pendaftaran pasien baru: Jenis Kelamin dkk **diganti dari nilai bawaan**, NIK 16 digit, desa dipilih lewat Cari Desa
- [ ] Pasien BPJS: ID BPJS terisi, lalu **Cek BPJS**. Sebelum kirim SATUSEHAT: tekan **UUID Pasien**

---

Sebelum klinik mulai memakai siklik, lengkapi data lewat [Ceklis Data Sebelum Operasional](99-ceklis-data-sebelum-operasional.md).

Berikutnya: [Bagian 6 — Pendaftaran Rawat Jalan](06-pendaftaran-rawat-jalan.md)
