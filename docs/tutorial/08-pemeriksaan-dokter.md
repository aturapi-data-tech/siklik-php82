# Tutorial SIKLIK — Bagian 8: Pemeriksaan Dokter

> Untuk dokter poli. Dipraktikkan di siklik dev lokal 2 Des 2026 dengan **pasien uji** `0008531A — PASIEN UJI TUTORIAL`
> (RJ **24002**, sudah dikaji perawat di [Bagian 7](07-pemeriksaan-perawat.md)). Pasien uji ini **UMUM**, jadi
> Kunjungan PCare hanya dijelaskan, tidak dikirim.
>
> Sebelumnya: [Bagian 7 — Pemeriksaan Perawat](07-pemeriksaan-perawat.md).

Tugas dokter di EMR:

1. Membaca hasil kajian perawat, melengkapi **pemeriksaan fisik**
2. **Diagnosa** (ICD-10) dan tindakan (ICD-9-CM) bila ada
3. **Terapi** dan **E-Resep**
4. **Tindak lanjut**: status pulang, prognosa, kondisi pulang, tanggal kontrol
5. **TTD Dokter** — menandatangani & mengunci EMR

> ⚠️ **Akun dokter:** role **Dokter**, dan **Kode Petugas = ID Dokter** di Master Dokter (Bagian 5). TTD hanya bisa
> dilakukan oleh **dokter kunjungan itu sendiri** — siklik mencocokkan kode akun dengan dokter yang dipilih saat
> pendaftaran. Kode tidak cocok → *"Anda tidak dapat melakukan TTD-E karena Bukan Pasien …"*.

---

## 1. Membuka EMR

**Pelayanan Rawat Jalan → ••• → Rekam Medis** (sama seperti perawat, Bagian 7).

![EMR versi dokter](img/83-emr-dokter.jpg)

Isian perawat (pengkajian, tanda vital, nutrisi, alergi) tampil **baca-saja** untuk dokter. Kartu pasien di atas
menampilkan penanda **Risiko Jatuh** bila penilaian terakhir Sedang/Tinggi.

Kolom R (kanan) berisi **riwayat kunjungan** pasien: diagnosa & terapi sebelumnya, **Copy Resep** (menyalin resep
kunjungan lama ke resep sekarang), dan **Resume Medis**.

---

## 2. Pemeriksaan fisik (O)

Tulis temuan pemeriksaan di **Pemeriksaan Fisik**. Tab **Anatomi** untuk pemeriksaan per bagian tubuh,
**Pelayanan Penunjang** untuk order lab/radiologi (alur lengkap lab: [Bagian 14](14-laboratorium.md)).

![Pemeriksaan fisik](img/84-pemeriksaan-fisik.jpg)

---

## 3. Diagnosa (A)

Ketik kode atau nama penyakit di **Cari Diagnosis**, lalu klik hasilnya.

![Mencari diagnosa ICD-10](img/85-cari-diagnosa.jpg)

![Diagnosa masuk sebagai Primary](img/86-diagnosa-primary.jpg)

| Hal | Penjelasan |
|---|---|
| Diagnosa pertama | Otomatis **Primary** (diagnosa utama). Berikutnya **Secondary** |
| Pilih kode yang **spesifik** | Mis. *J06.9*, bukan *J06*. Kode umum sering ditolak BPJS dan tidak bisa dipakai rujukan |
| Free Text Diagnosis | Catatan diagnosa dengan kata-kata dokter (opsional) |
| **Procedure (ICD-9-CM)** | Tindakan yang dilakukan, mis. jahit luka, nebulizer. Kosongkan bila tidak ada |

Diagnosa langsung tersimpan saat dipilih (*"Diagnosa berhasil ditambahkan"*).

---

## 4. Terapi & E-Resep (P)

Tab **Petugas Medis** → isi **Terapi** (ringkasan rencana pengobatan & anjuran), lalu klik **Simpan**.

![Terapi](img/87-terapi.jpg)

Klik **E-Resep** untuk menulis resep yang akan disiapkan apotek:

![E-Resep non racikan](img/88-eresep.jpg)

| Langkah | Cara |
|---|---|
| Cari obat | Ketik nama / kode / kandungan, pilih dari daftar (muncul ID & harga) |
| **Jml** | Jumlah yang diserahkan, mis. 10 (tablet) |
| **Signa** | Aturan pakai, mis. **3 dd 1** = 3 kali sehari 1 tablet |
| Catatan Khusus | Mis. *sesudah makan* |
| Tambah | Tekan **Enter** di kolom terakhir → obat masuk daftar, kursor kembali ke kolom cari |

Tab **Racikan** untuk obat racikan (puyer/kapsul). Klik **Simpan** → *"Eresep berhasil disimpan"*. Tombol
**Cetak E-Resep** muncul di kanan bawah EMR.

> 💡 Kode obat untuk SATUSEHAT (KFA) diambil dari Master Produk, dokter tidak perlu mengisinya.

---

## 5. Tindak lanjut (P)

Tab **Tindak Lanjut**:

![Status pulang & prognosa](img/89-tindak-lanjut.jpg)

![Kondisi pulang & tanggal kontrol](img/91-kondisi-kontrol.jpg)

| Isian | Pilihan / contoh | Untuk |
|---|---|---|
| **Status Pulang (BPJS)** | 3 — Berobat Jalan · 4 — Rujuk Vertikal · 6 — Rujuk Horizontal · A — APS · 1 — Meninggal | Wajib. Dikirim ke PCare |
| **Prognosa** | 01 Sanam · 02 Bonam · 03 Malam · 04 Dubia ad Sanam/Bonam · 05 Dubia ad Malam | Wajib. Dikirim ke PCare |
| **Kondisi Saat Pulang** | Stabil · Membaik · Memburuk · Tidak Berubah | Kondisi pasien saat meninggalkan klinik |
| **Tanggal Kontrol** + catatan | Mis. 09/12/2026, *kontrol bila demam belum turun* | Tampil di Daftar/Pelayanan RJ. Kosongkan bila tidak perlu kontrol |

**Rujuk Vertikal (4)** membuka panel **Rujukan** (rujukan berbasis kompetensi ke rumah sakit) — dibahas tersendiri.

Klik **Simpan**.

---

## 6. TTD Dokter — tanda tangan & kunci

Tab **Petugas Medis** → **TTD Dokter**.

![Sebelum TTD](img/92-ttd-dokter.jpg)

![TTD berhasil, EMR terkunci](img/93-ttd-berhasil.jpg)

Sebelum TTD, siklik memeriksa isian wajib dari perawat: **nadi, nafas, suhu, berat & tinggi badan (IMT), dan waktu
datang**. Belum lengkap → *"…data pemeriksaan belum lengkap"*.

Sesudah TTD:
- **Dokter Pemeriksa**, waktu mulai (jam masuk poli) & selesai pemeriksaan tercatat
- **EMR terkunci** (baca-saja) — rekam medis yang sudah ditandatangani tidak bisa diubah diam-diam
- Pasien pindah ke status **Selesai** di Pelayanan RJ

Salah isi dan perlu dikoreksi? **Buka Kunci TTD-E** (hanya Admin / MR / Perawat yang berhak), koreksi, lalu dokter
TTD ulang. Tindakan buka kunci tercatat di **Log Aktivitas**.

---

## 7. Pasien keluar poli

Di Pelayanan RJ, filter **Status: Selesai** → **••• → TaskId5** saat pasien keluar ruang periksa.

![Pasien selesai di poli](img/94-pelayanan-selesai.jpg)

Terlihat **Keluar Poli** dengan jamnya, **EMR 100%** dan **E-Resep 100%**. Pasien lanjut ke **apotek** dan **kasir**.

> 📤 **Pasien BPJS:** sekarang kirim **Kunjungan PCare** dari panel **Kirim BPJS** (Daftar RJ → •••, Bagian 6, kartu 3).
> Syaratnya: Pendaftaran PCare sudah terkirim, tanda vital lengkap, diagnosa, status pulang, dan prognosa terisi.
> Kunjungan pasien **Rujuk Vertikal** dikirim lewat panel Rujukan, bukan dari sini.

---

## 8. Ringkas

1. **••• → Rekam Medis** — baca kajian perawat, tulis pemeriksaan fisik
2. **Diagnosa** ICD-10 (spesifik), tindakan ICD-9-CM bila ada
3. **Terapi** → **E-Resep** (cari obat, jumlah, signa, Enter) → Simpan
4. **Tindak Lanjut**: status pulang, prognosa, kondisi pulang, tanggal kontrol → Simpan
5. **TTD Dokter** (EMR terkunci)
6. **TaskId5** saat pasien keluar poli; pasien BPJS → **Kirim Kunjungan PCare**

---

Berikutnya: [Bagian 9 — Pelayanan Apotek](09-apotek.md).
