# Tutorial SIKLIK — Bagian 13: Kirim SATUSEHAT

> Untuk admin/petugas rekam medis. Gambar dibuat di siklik dev lokal 2 Des 2026 dengan **pasien uji** RJ **24002**.
> Pengaturan SATUSEHAT di komputer dev menunjuk layanan **produksi** Kemenkes, jadi di tutorial ini **tidak ada yang
> benar-benar dikirim** — gambar memperlihatkan layar sebelum tombol Kirim ditekan, dan dialog Kirim Semua dibatalkan.
>
> Sebelumnya: [Bagian 12 — Coding SATUSEHAT](12-coding-satusehat.md).

Setelah pelayanan selesai dan kode dilengkapi ([Bagian 12](12-coding-satusehat.md)), data kunjungan dikirim ke
SATUSEHAT sebagai rangkaian **resource FHIR**: Encounter (kunjungan), Condition (diagnosa), Observation (tanda vital),
obat, riwayat, dan seterusnya — **28 langkah**, diakhiri Resume Medis.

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
Obat butuh **kode KFA** dan **Takar** di master obat; apoteker butuh **NIK & IHS** di User Control; pemeriksaan lab/radiologi butuh **kode LOINC**.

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
| **1 Encounter** | Wajib pertama; waktu mulai = jam pendaftaran. Dokter/poli/jam dikoreksi sesudah terkirim → kartu kuning, tekan Kirim |
| **2 Condition** | Wajib sebelum Encounter diselesaikan (SATUSEHAT mensyaratkan diagnosa) |
| **Medication Request / Dispense** | Hanya obat ber-KFA; Dispense menunggu resep terkirim |
| **Telaah Resep** | Apoteker yang TTD wajib punya IHS (User Control → NIK → Ambil IHS) |
| **Selesaikan Encounter** | Muncul setelah Encounter terkirim; menutup kunjungan + cara keluar |
| **Resume Medis** | Terakhir — merangkum resource yang sudah terkirim |

---

## 4. Kirim Semua, lalu tutup kunjungan

Tombol **Kirim Semua** (kanan atas) menjalankan 26 langkah **berurutan, satu per satu**, mulai dari Encounter. Bila
Encounter gagal, rantai berhenti; langkah lain yang datanya belum lengkap dilewati dan rantai lanjut. Selama berjalan
ada tombol **Hentikan** (langkah yang sudah berangkat tidak dibatalkan).

![Konfirmasi Kirim Semua](img/141-satusehat-kirim-semua.jpg)

**Selesaikan Encounter** dan **Resume Medis** sengaja **tidak ikut** Kirim Semua: keduanya menutup kunjungan, jadi
ditekan sendiri sesudah semua langkah benar.

Kartu berlabel **Perlu update** = isi EMR berubah sesudah terkirim; tekan **Kirim** untuk memperbarui (bukan menggandakan).
Berlaku juga untuk diagnosa yang dihapus/diganti (diagnosa lama dibatalkan di SATUSEHAT) dan jam selesai / cara keluar
yang dikoreksi sesudah **Selesaikan Encounter**.

Catatan abu-abu **"N item terkirim sebelum ada sidik"** = data lama yang dikirim sebelum fitur pembanding ada; isinya di
SATUSEHAT tidak diketahui. Tekan **Kirim** sekali supaya disamakan dengan EMR.

**Cek di SATUSEHAT** (sebelah Kirim Semua) membuka isi yang benar-benar tersimpan di SATUSEHAT untuk kunjungan ini —
tanda vital, keluhan, diagnosa, obat, dan lainnya — untuk memastikan kiriman / pembaruan sudah sampai. Hanya membaca,
tidak mengirim apa pun; ikon ⟳ memuat ulang, ikon `</>` menampilkan detail teknis (jam, status, waktu diperbarui, id).

---

## 5. Bridging SATUSEHAT — memantau semua kunjungan

Menu **Rujukan → Bridging SATUSEHAT** (`/bridging/satusehat`):

| Tab | Isi |
|---|---|
| **Capaian Kirim** | Tiap kunjungan × kelompok langkah (hijau terkirim, merah gagal, oranye perlu update); tombol **Finish Harian** menutup semua kunjungan satu tanggal |
| **Status Kirim** | Daftar kiriman yang gagal beserta sebabnya, tempat mengisi datanya, dan tombol **Kirim** ulang; bisa disaring menurut penyebab |
| **Antrean** | Isi antrean kirim otomatis |

Bila **kirim otomatis** dinyalakan di server, langkah-langkah di atas berangkat sendiri saat pasien masuk poli, dokter
TTD, hasil lab selesai, telaah resep, dan obat diserahkan. Yang gagal tinggal dikerjakan dari tab Status Kirim.

### Batal Layanan — kunjungan batal yang datanya sudah terkirim

Menu **Rujukan → Batal Layanan** memuat semua kunjungan yang sudah *Batal* di kasir (harian / bulanan).

1. Klik **Batal Layanan**. Data BPJS (kunjungan & pendaftaran PCare, antrean) dibatalkan, lalu SATUSEHAT.
2. Muncul **Pilih Layanan**? Buka, periksa daftarnya, matikan yang ingin dibiarkan, lalu **Batalkan**.
3. Tulisan *BPJS tidak bisa dihubungi* → klik **Batal Layanan** lagi. Yang sudah beres tidak dikirim ulang.
4. BPJS menjawab lain → periksa di PCare web, bereskan di sana, lalu klik **Sudah dibereskan di PCare web** dan isi alasannya.

Kunjungan pindah ke **Sudah selesai** bila BPJS dan SATUSEHAT sama-sama beres. Sesudah Batal Layanan, kunjungan
**tidak bisa dikembalikan** dari kasir. Rujukan yang masih terbit harus dibatalkan dulu di EMR.

---

## 6. Ringkas

1. Sekali saja: UUID pasien/dokter/poli, NIK & IHS apoteker (User Control), KFA & Takar obat, LOINC & jenis spesimen lab
2. Pelayanan selesai → lengkapi kode di **Coding SATUSEHAT**
3. Daftar RJ → chip **SATU SEHAT** → periksa peringatan oranye & **Lihat detail**
4. **Kirim Semua** (atau Kirim per kartu, mulai Encounter), lalu **Selesaikan Encounter** dan **Resume Medis**
5. Yang gagal: betulkan datanya, kirim ulang per kartu atau dari **Bridging SATUSEHAT → Status Kirim**
