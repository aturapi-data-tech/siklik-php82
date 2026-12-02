# Tutorial SIKLIK — Bagian 13: Kirim SATUSEHAT

> Untuk admin/petugas rekam medis. Gambar dibuat di siklik dev lokal 2 Des 2026 dengan **pasien uji** RJ **24002**.
> Pengaturan SATUSEHAT di komputer dev menunjuk layanan **produksi** Kemenkes, jadi di tutorial ini **tidak ada yang
> benar-benar dikirim** — gambar memperlihatkan layar sebelum tombol Kirim ditekan, dan dialog Kirim Semua dibatalkan.
>
> Sebelumnya: [Bagian 12 — Coding SATUSEHAT](12-coding-satusehat.md).

Setelah pelayanan selesai dan kode dilengkapi ([Bagian 12](12-coding-satusehat.md)), data kunjungan dikirim ke
SATUSEHAT sebagai rangkaian **resource FHIR**: Encounter (kunjungan), Condition (diagnosa), Observation (tanda vital),
obat, riwayat, dan seterusnya — **26 langkah**, diakhiri Resume Medis.

> ⚠️ Kiriman yang sudah berangkat **tidak bisa ditarik**. Periksa data di EMR & layar Coding **sebelum** mengirim.

---

## 1. Persiapan sekali saja (master)

Encounter — langkah pertama yang menjadi induk semua kiriman — **ditolak** bila salah satu nomor IHS ini kosong:

| Data | Tempat mengisi |
|---|---|
| **Patient UUID** pasien | Master Pasien → tombol **UUID Pasien** (dicari dari NIK) |
| **UUID** dokter (Practitioner) | Master Dokter |
| **UUID** poli (Location) | Master Poli |

Lihat [Bagian 5](05-dokter-poli-pasien.md) dan [ceklis sebelum operasional](99-ceklis-data-sebelum-operasional.md).
Obat butuh **kode KFA** di master obat; pemeriksaan lab/radiologi butuh **kode LOINC**.

---

## 2. Status kiriman di Daftar RJ

**Daftar Rawat Jalan** (`/rawat-jalan/daftar`) → kolom ACTION memuat chip **SATU SEHAT** per resource:
**abu-abu** = belum dikirim, **hijau** = sudah. Klik chip mana pun (atau titik-tiga → **Kirim Satu Sehat**) untuk
membuka layar kirim.

> Kunjungan yang sudah selesai tidak tampil bila filter **Status** = *Antrian* — ubah ke **Semua**.

![Chip status SATU SEHAT](img/137-satusehat-chip-status.jpg)

---

## 3. Layar Kirim Satu Sehat

Satu kartu per langkah, bernomor sesuai urutan kirim. Di tiap kartu:

- **Kirim** — mengirim langkah itu saja. Kartu selain **Encounter** pudar sampai Encounter terkirim.
- Teks **oranye** = peringatan sebelum kirim: data belum lengkap (*Belum ada tindakan ber-ICD-9-CM — Kirim akan
  ditolak*), item yang akan dilewati (*0 obat ber-KFA · 2 tanpa KFA*), atau IHS kosong.
- **Data yang akan dikirim → Lihat detail** — pratinjau isi kiriman, dibaca dari sumber yang sama dengan tombol Kirim.

![Layar Kirim Satu Sehat](img/138-satusehat-modal.jpg)

Kode yang diisi di layar Coding muncul di pratinjau — mis. Riwayat Penyakit *Typhoid fever 4834000* dan Riwayat
Keluarga *Ayah — Essential hypertension 59621000*:

![Pratinjau data](img/139-satusehat-pratinjau.jpg)

Kartu-kartu opsional (Keluhan Penyerta, Status Psikologis, Rencana Tindak Lanjut, …) yang datanya kosong **dilewati**,
bukan gagal. Rencana Tindak Lanjut berangkat bila **Tanggal Kontrol** diisi di EMR Tindak Lanjut.

![Kartu akhir](img/140-satusehat-kartu-akhir.jpg)

| Langkah | Catatan |
|---|---|
| **1 Encounter** | Wajib pertama; waktu mulai = jam pendaftaran, dibekukan di SATUSEHAT begitu terkirim |
| **2 Condition** | Wajib sebelum Encounter diselesaikan (SATUSEHAT mensyaratkan diagnosa) |
| **6 / 14 Medication Request / Dispense** | Hanya obat ber-KFA; Dispense menunggu resep terkirim |
| **21 Telaah Resep** | Butir yang tidak punya padanan di formulir siklik tidak dikirim (disebutkan di kartu) |
| **25 Selesaikan Encounter** | Muncul setelah Encounter terkirim; menutup kunjungan + cara keluar |
| **26 Resume Medis** | Terakhir — merangkum resource yang sudah terkirim |

---

## 4. Kirim Semua

Tombol **Kirim Semua** (kanan atas) menjalankan 26 langkah **berurutan, satu per satu**, mulai dari Encounter.
Langkah yang datanya belum lengkap ditolak dan dilewati — rantai tetap lanjut. Selama berjalan ada tombol **Hentikan**
(langkah yang sudah berangkat tidak dibatalkan).

![Konfirmasi Kirim Semua](img/141-satusehat-kirim-semua.jpg)

Selesai → toast *Kirim Semua selesai*. Periksa kartu yang masih oranye/abu-abu, betulkan datanya (EMR, Coding, atau
master), lalu tekan **Kirim** pada kartu itu saja.

---

## 5. Ringkas

1. Sekali saja: UUID pasien/dokter/poli, KFA obat, LOINC lab
2. Pelayanan selesai → lengkapi kode di **Coding SATUSEHAT**
3. Daftar RJ → chip **SATU SEHAT** → periksa peringatan oranye & **Lihat detail**
4. **Kirim Semua** (atau Kirim per kartu, mulai Encounter)
5. Chip hijau = terkirim; yang gagal dibetulkan lalu dikirim ulang per kartu

---

Akhir seri tutorial pelayanan rawat jalan. Lanjutan: [ceklis data sebelum operasional](99-ceklis-data-sebelum-operasional.md).
