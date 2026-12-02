# Tutorial SIKLIK — Bagian 11: PCare Kunjungan Akhir & Rujukan

> Untuk dokter, petugas pendaftaran/BPJS, dan admin. Gambar dibuat di siklik dev lokal 2 Des 2026 dengan **pasien uji**
> RJ **24002** yang **sementara** dijadikan pasien BPJS, dan **mode simulasi** SISRUTE & PCare dinyalakan — semua
> nomor rujukan, faskes tujuan ("RSUD CONTOH …"), dan kode di gambar adalah **contoh**, tidak pernah dikirim ke BPJS.
> Setelah gambar diambil, data & pengaturan dikembalikan.
>
> Sebelumnya: [Bagian 10 — Kasir & Pembayaran](10-kasir.md).

Untuk pasien BPJS, ada tiga kiriman PCare per kunjungan (lihat juga [Bagian 6](06-pendaftaran-rawat-jalan.md)):

| # | Kiriman | Kapan | Dari mana |
|---|---|---|---|
| 1 | Antrean BPJS (Mobile JKN) | Pasien datang | Panel **Kirim BPJS** |
| 2 | **Pendaftaran PCare** | Di awal, sebelum diperiksa (tanda vital boleh 0) | Panel **Kirim BPJS** |
| 3 | **Kunjungan PCare** | **Setelah pelayanan selesai** | Pasien pulang biasa: panel **Kirim BPJS** · Pasien **dirujuk**: panel **Rujukan Kompetensi** di EMR |

---

## 1. Status Pulang menentukan jalur kiriman

Di EMR → **Plan — Perencanaan** → tab **Tindak Lanjut**, dokter memilih **Status Pulang (BPJS)**:

| Kode | Status Pulang | Kunjungan PCare dikirim lewat |
|---|---|---|
| 0, 1, 2, 3, 9 | Sembuh, Meninggal, Pulang Paksa, Berobat Jalan, Lain-lain | Panel **Kirim BPJS** (bagian 2) |
| **4** | **Rujuk Vertikal** | Panel **Rujukan Berbasis Kompetensi** (bagian 3) |
| 6, A | Rujuk Horizontal, Rujuk APS | **Belum tersedia** — pilihan dinonaktifkan |

![Status pulang Rujuk Vertikal](img/113-status-pulang-rujuk.jpg)

> ⏳ **Rujuk Horizontal / APS belum didukung.** Untuk sementara **semua rujukan dibuat lewat Rujukan Berbasis
> Kompetensi** (status 4). Bila dipaksa, kiriman ditolak dengan pesan yang mengarahkan ke panel rujukan.

---

## 2. Pasien pulang biasa — Kirim Kunjungan PCare

**Daftar Rawat Jalan** → klik chip **BPJS** pada baris pasien → panel **Kirim BPJS**.

![Panel Kirim BPJS](img/125-kirim-bpjs.jpg)

Kartu **3 · Kunjungan PCare** → **Kirim Kunjungan** setelah pelayanan selesai. Yang dikirim: tanda vital lengkap,
diagnosa, terapi, status pulang, prognosa. Syarat:

- Pendaftaran PCare (kartu 2) sudah *Terkirim ✓*
- Tanda vital lengkap (sistolik, diastolik, nadi, napas) — kalau kurang, kartu menyebutkan yang kurang
- Diagnosa, **Status Pulang**, dan **Prognosa** terisi di EMR

Bagian bawah panel menampilkan **Waktu Layanan per Pos** (TaskId 3–7) untuk evaluasi waktu tunggu — dicatat siklik,
tidak dikirim ke BPJS.

> Kunjungan pasien **Rujuk Vertikal** tidak bisa dikirim dari sini — tombolnya mengarahkan ke panel rujukan.

---

## 3. Pasien dirujuk — Rujukan Berbasis Kompetensi

Rujukan FKTP ke rumah sakit **sesuai kompetensi** faskes tujuan: BPJS menyaring rumah sakit yang mampu menangani
kriteria pasien, lalu nomor rujukan diteruskan ke SATUSEHAT.

### Syarat sebelum membuat rujukan

Panel menolak dengan daftar yang kurang bila belum lengkap:

| Syarat | Diisi di |
|---|---|
| Encounter SATUSEHAT terkirim | Kirim SATUSEHAT (Bagian 13) |
| IHS Pasien | Master Pasien |
| IHS Dokter & **Kode Dokter BPJS** | Master Dokter |
| Diagnosa utama ICD-10 (spesifik) | EMR → Diagnosa |
| Pendaftaran PCare terkirim | Panel Kirim BPJS |
| Kode organisasi SATUSEHAT klinik | Pengaturan Integrasi |

> Rujukan dibuat **sebelum TTD-E dokter**. Setelah TTD, EMR terkunci dan panel rujukan ikut baca-saja (perlu Buka
> Kunci TTD-E).

### Langkah

Status Pulang **4 — Rujuk Vertikal** → di bawah tab Tindak Lanjut muncul kartu **Rujukan Berbasis Kompetensi** →
**Buat Rujukan**.

![Panel rujukan di EMR](img/114-panel-rujukan.jpg)

Isian dibagi **tiga langkah sejajar** (kiri → kanan); tombol tiap langkah ada di kepala langkahnya, **Kirim Rujukan**
di bawah (footer).

**Langkah 1 — Ambil Kriteria.** Diagnosa rujukan terisi dari diagnosa utama EMR (pilih kode paling rinci). Klik
**Ambil Kriteria**; server mengembalikan kriteria — pilih **TEPAT SATU**:

- **Terapi** — pengobatan yang tidak tersedia di klinik
- **Tindakan Medis** — wajib disertai kode ICD-9-CM
- **Upaya Diagnosis** — pemeriksaan penunjang lanjutan

![Kriteria rujukan](img/115-kriteria-rujukan.jpg)

**Langkah 2 — Tujuan & Cari Kandidat.** Provinsi & Kabupaten **terisi otomatis wilayah klinik** (contoh: 35 Jawa
Timur / 3504 Tulungagung) — boleh diganti; kabupaten boleh dikosongkan agar pencarian melebar ke seluruh provinsi.
Isi **Spesialis → Subspesialis**, sarana bila perlu, dan **Estimasi Tgl. Rujuk** → **Cari Kandidat**.

> ⚙️ Wilayah bawaan diatur di **Pengaturan Integrasi → SISRUTE** (*Wilayah rujukan bawaan — kode provinsi /
> kab/kota*, kode BPS). Klinik di luar Tulungagung cukup mengganti dua kode ini.

![Tujuan rujukan](img/116-tujuan-rujukan.jpg)

Daftar kandidat menampilkan strata (Dasar/Madya/Utama), kelas, jarak, jadwal, dan beban. **Pilih satu** faskes tujuan.

![Kandidat faskes](img/117-kandidat-faskes.jpg)

**Langkah 3 — Kirim Rujukan.** Isi Catatan Rujukan bila perlu, lalu **Kirim Rujukan** di footer. Kunjungan PCare +
rujukan terkirim dalam satu kiriman. Terbit **No. Rujukan PCare**
(= No. Kunjungan PCare) dan **No. Rujukan SATUSEHAT**; isian terkunci.

![Rujukan terkirim](img/118-rujukan-terkirim.jpg)

Setiap langkah yang berhasil tersimpan ke kunjungan — panel boleh ditutup lalu dilanjutkan.

### Surat Pengantar Rujukan

**Cetak Surat Rujukan** → PDF 2 halaman: **Surat Pengantar** (nomor rujukan, faskes perujuk & tujuan, data pasien,
diagnosa, kriteria, terapi yang sudah diberikan) dan **Resume Klinis**. Berikan ke pasien.

![Surat rujukan](img/119-surat-rujukan.jpg)

### Membatalkan rujukan

**Batalkan Rujukan** (hak Admin/Mr) menghapus kunjungan **sampai pendaftaran PCare** pasien — setelah itu pasien
harus didaftarkan ulang ke PCare. Gunakan hanya bila tujuan/kriteria keliru.

### Pemantauan — Rujukan Keluar

Menu **Rujukan Keluar** (`/rujukan/keluar`): pilih rentang tanggal → **Muat Data**. Rekap Terkirim / Draft /
Dibatalkan, rincian tiap rujukan, dan cetak ulang surat.

![Rujukan keluar](img/120-rujukan-keluar.jpg)

---

## 4. Bridging PCare

Menu **Bridging PCare** (`/bridging/pcare`) — satu layar untuk memantau dan melengkapi kiriman PCare.

### Monitoring Kunjungan

Pilih tanggal → **Muat Data**. Tiap pasien BPJS: status **Pendaftaran** (kode + no. urut), **Kunjungan** (kode +
nomor, label **RBKP** bila lewat rujukan), Status Pulang, jumlah Tindakan/MCU.

![Monitoring kunjungan PCare](img/121-bridging-monitoring.jpg)

| Rekap | Arti |
|---|---|
| Lengkap | Pendaftaran & kunjungan terkirim |
| Belum | Belum dikirim |
| Gagal | Ditolak BPJS — lihat pesannya |
| **Rujukan belum dikirim** | Status pulang 4 tapi rujukan belum dibuat di EMR |

**Kirim Semua Tertunda** mengirim pendaftaran & kunjungan yang belum terkirim sekaligus.

### Tindakan & MCU

Tombol **Tindakan / MCU** per pasien: tambah tindakan (referensi BPJS + biaya) dan hasil **MCU** (tekanan darah, darah
rutin, dll — tensi & GDS terisi dari tanda vital EMR). Dikirim setelah kunjungan PCare terbit.

![Tindakan dan MCU](img/122-tindakan-mcu.jpg)

### Prolanis / Kelompok

Kegiatan kelompok **Prolanis** (DM / Hipertensi): pilih Program & Club, tanggal, jenis kegiatan (senam, edukasi …),
materi, pembicara, lokasi, biaya → **Tambah Kegiatan**; lalu tambah **peserta** per kegiatan.

![Prolanis](img/123-prolanis.jpg)

### Cek Peserta

Cek status kepesertaan BPJS dengan **No. Kartu** (13 digit) atau NIK.

![Cek peserta](img/124-cek-peserta.jpg)

> 🧪 **Mode simulasi** (Pengaturan Integrasi): *SISRUTE simulasi* menjawab panel rujukan dari berkas contoh;
> *PCare simulasi* menjawab Tindakan, MCU & Prolanis. Pendaftaran, kunjungan, dan cek peserta **tidak** disimulasikan.
> Banner kuning tampil selama simulasi aktif — **matikan sebelum dipakai sungguhan**.

---

## 5. Ringkas

1. Dokter mengisi **Status Pulang** di EMR → Tindak Lanjut
2. **Pulang biasa** → Kirim BPJS → **Kirim Kunjungan PCare**
3. **Dirujuk** → status **4** → **Buat Rujukan**: Ambil Kriteria → Cari Kandidat → pilih → **Kirim Rujukan** → Cetak Surat
4. Rujuk Horizontal/APS: belum tersedia — pakai Rujukan Kompetensi
5. Pantau di **Bridging PCare** & **Rujukan Keluar**

---

Berikutnya: Bagian 12 — Coding SATUSEHAT *(segera)*.
