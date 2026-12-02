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

Pasien **gawat darurat** atau yang perlu **dirawat inap** di RS memakai panel tersendiri — **Rujukan IGD / Rawat
Inap ke RS** (bagian 3b), langsung ke SATUSEHAT tanpa BPJS, apa pun Status Pulang-nya.

![Status pulang Rujuk Vertikal](img/113-status-pulang-rujuk.jpg)

> ⏳ **Rujuk Horizontal / APS belum didukung.** Untuk sementara **semua rujukan dibuat lewat Rujukan Berbasis
> Kompetensi** (status 4). Bila dipaksa, kiriman ditolak dengan pesan yang mengarahkan ke panel rujukan.

---

## 2. Pasien pulang sehat / berobat jalan — Kirim Kunjungan PCare

Contoh: pasien BPJS di Poli Gigi, karies gigi 36, diberi tumpatan sementara dan pulang (**status pulang 3 — Berobat
Jalan**). Gambar memakai kunjungan uji RJ 24003 yang **sementara** dijadikan pasien BPJS; balasan PCare (No. urut,
No. kunjungan) adalah **contoh**, tidak dikirim ke BPJS.

**Langkah 1 — dokter melengkapi EMR.** Selain diagnosa (K02.1) dan terapi, di **Tindak Lanjut** isi **Status Pulang
(BPJS)** = *3 — Berobat Jalan*, **Prognosa** (wajib untuk BPJS), dan **Kondisi Saat Pulang**. Tanda vital diisi perawat
di EMR Pemeriksaan.

![Status pulang & prognosa](img/155-pcare-status-pulang.jpg)

**Langkah 2 — buka panel Kirim BPJS.** **Daftar Rawat Jalan** → baris pasien → deretan chip **BPJS** (Antrean · Hadir ·
Daftar PCare · Kunjungan PCare; abu-abu = belum) → klik salah satu chip.

![Panel sebelum kirim](img/156-pcare-panel-sebelum-kirim.jpg)

Panel menjelaskan sendiri urutannya — kartu 3 menulis *"Kirim Pendaftaran PCare dulu"* selama kartu 2 belum terkirim:

| Kartu | Kapan | Tombol |
|---|---|---|
| **1 · Antrean BPJS** | Pasien datang (Mobile JKN) | Tambah Antrean · Hadir · Tidak Hadir |
| **2 · Pendaftaran PCare** | **Di awal**, sebelum diperiksa — tanda vital boleh masih 0 | **Kirim Pendaftaran** → No. urut PCare |
| **3 · Kunjungan PCare** | **Setelah pelayanan selesai** | **Kirim Kunjungan** → No. kunjungan |

**Langkah 3 — Kirim Kunjungan.** Yang dikirim: tanda vital lengkap, diagnosa, terapi, status pulang, prognosa, dokter &
poli (kode BPJS). Bila ada yang kurang, kiriman ditolak di siklik dengan pesan jelas, mis. *Tanda vital belum lengkap:
nadi* atau *Status pulang Rujuk Horizontal/APS belum didukung*.

Setelah terkirim, kartu bertanda **Terkirim ✓** beserta nomornya, dan chip di Daftar Rawat Jalan berubah biru:

![Panel terkirim](img/158-pcare-panel-terkirim.jpg)

![Chip BPJS terkirim](img/157-pcare-chip-terkirim.jpg)

Bagian bawah panel menampilkan **Waktu Layanan per Pos** (TaskId 3–7) untuk evaluasi waktu tunggu — dicatat siklik,
tidak dikirim ke BPJS. Kunjungan yang gagal/terlewat bisa dipantau & dikirim ulang dari **Bridging PCare** (bagian 4).

> Pasien **dirujuk** (status pulang **4 — Rujuk Vertikal**) **tidak** dikirim dari panel ini — tombolnya mengarahkan
> ke panel Rujukan Kompetensi (bagian 3).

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

## 3b. Rujukan IGD / Rawat Inap ke RS (SATUSEHAT)

Untuk pasien yang harus **segera dibawa ke IGD** atau perlu **dirawat inap** di rumah sakit. Jalurnya **langsung
SATUSEHAT** (Rujukan Berbasis Kompetensi versi FHIR — sama dengan sirus, sisi klinik pengirim): tidak lewat PCare,
tidak tergantung Status Pulang BPJS.

**Prasyarat** (panel menampilkan yang masih kurang): Encounter kunjungan sudah terkirim ke SATUSEHAT, IHS pasien
dan IHS dokter terisi.

EMR → Tindak Lanjut → kartu **Rujukan IGD / Rawat Inap** → **Buat Rujukan**.

![Kartu rujukan IGD / Rawat Inap](img/126-rujukan-igd-ranap-kartu.jpg)

Di modal:

| Langkah | Yang dilakukan |
|---|---|
| **1. Tujuan & kriteria** | Pilih **IGD** atau **Rawat Inap**, diagnosa rujukan (bawaan: diagnosa pertama EMR), lalu **Ambil Kriteria**. IGD: centang pertanyaan gawat darurat yang sesuai. Rawat Inap: pilih **satu** kriteria (Terapi / Tindakan Medis + ICD-9-CM / Upaya Diagnosis), **Kelompok Layanan** dan **Layanan** |
| **2. Kandidat RS** | Wilayah bawaan dari Pengaturan Integrasi (Tulungagung) → **Cari Kandidat** → **Cek Kandidat** → pilih RS (jarak, waktu tempuh, strata, ketersediaan tempat tidur) |
| **3. Tugas rujukan** | **Kirim Tugas Rujukan** ke RS terpilih, lalu **Cek Status** sampai RS menjawab *diterima* (ditolak → pilih RS lain; RS yang menolak tidak ditawarkan lagi) |
| **4. Terbitkan** | Isi tanggal rencana kunjungan → **Kirim Rujukan** → No. Rujukan SATUSEHAT terbit |

![Kriteria gawat darurat](img/127-rujukan-igd-ranap-kriteria.jpg)

![Kandidat RS](img/128-rujukan-igd-ranap-kandidat.jpg)

![Tugas rujukan diterima RS](img/129-rujukan-igd-ranap-diterima.jpg)

![Rujukan terkirim](img/130-rujukan-igd-ranap-terkirim.jpg)

Sesudah terbit: **Cetak Surat Rujukan** (format sama dengan rujukan rawat jalan; baris Layanan & Kelompok Layanan,
kriteria = pertanyaan IGD yang dijawab *Ya* atau kriteria ranap terpilih). **Batalkan** menutup tugas rujukan di
SATUSEHAT.

![Surat rujukan IGD](img/131-surat-rujukan-igd.jpg)

Ke SATUSEHAT, Encounter kunjungan ini mencatat cara keluar **dirujuk ke faskes lain** (IGD/rawat inap + nama RS +
nomor rujukan).

### Contoh Rawat Inap

Langkahnya sama dengan IGD; yang berbeda hanya isian langkah 1. Contoh: pneumonia yang memburuk, perlu rawat inap.

1. Pilih **Rawat Inap** → **Ambil Kriteria**.
2. Pilih **tepat satu** kriteria: **Terapi**, **Tindakan Medis** (isi kode ICD-9-CM tindakannya), atau **Upaya
   Diagnosis**. Kriteria ini datang dari SATUSEHAT dan berbeda per diagnosa — ganti diagnosa = ambil kriteria lagi.
3. **Kelompok Layanan** (wajib, mis. *Paru-Pernapasan*) dan **Kode Layanan** (mis. *LY020 — Spesialis Paru*) —
   menyaring RS yang punya layanan itu.
4. Isi **Deskripsi Rencana Rujukan**, lalu lanjut Cari Kandidat → pilih RS → Kirim Tugas → tunggu **Diterima** →
   **Kirim Rujukan**.

![Kriteria rawat inap](img/159-rujukan-ranap-kriteria.jpg)

Ringkasan terkirim menampilkan jalur **Rawat Inap**, kriteria, layanan & kelompok layanan:

![Rujukan rawat inap terkirim](img/160-rujukan-ranap-terkirim.jpg)

Surat pengantarnya memuat **Layanan** dan **Kelompok Layanan** yang diminta:

![Surat rujukan rawat inap](img/161-surat-rujukan-ranap.jpg)

> 🧪 **Latihan tanpa jaringan:** Pengaturan Integrasi → SATUSEHAT → **Mode simulasi Rujukan IGD/Ranap (FHIR)**.
> Jawaban tiruan (RS *CONTOH*, nomor berawalan 999, tugas otomatis diterima). Matikan lagi sesudah latihan.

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
4. **Gawat darurat / rawat inap RS** → *Rujukan IGD / Rawat Inap* → kriteria → kandidat → tugas diterima → **Kirim Rujukan** → Cetak Surat
5. Rujuk Horizontal/APS: belum tersedia — pakai Rujukan Kompetensi
6. Pantau di **Bridging PCare** & **Rujukan Keluar**

---

Berikutnya: [Bagian 12 — Coding SATUSEHAT](12-coding-satusehat.md).
