# Tutorial SIKLIK — Bagian 12: Coding SATUSEHAT

> Untuk dokter, perawat, petugas rekam medis/coder. Gambar dibuat di siklik dev lokal 2 Des 2026 dengan **pasien uji**
> RJ **24002**. Tidak ada yang dikirim ke SATUSEHAT di bagian ini — layar Coding hanya **mengisi kode**; pengiriman ada
> di [Bagian 13](13-kirim-satusehat.md).
>
> Sebelumnya: [Bagian 11 — PCare Kunjungan Akhir & Rujukan](11-pcare-rujukan.md).

Saat pelayanan, dokter & perawat cukup menulis **teks klinis** di EMR. SATUSEHAT butuh **kode baku** (SNOMED CT, LOINC,
ICD) — sebagian otomatis dari pilihan di EMR, sebagian diisi **sesudah pelayanan** di layar **Coding SATUSEHAT**.

| Sumber kode | Contoh | Diisi di |
|---|---|---|
| **Otomatis** dari pilihan EMR | Tanda vital (LOINC), kesadaran, alergi "Tidak", prognosis, kondisi pulang, cara keluar | Tidak perlu apa-apa — layar Coding hanya menampilkan |
| Dipilih **di EMR** | Keluhan utama (SNOMED), diagnosa ICD-10, prosedur ICD-9-CM | EMR saat pelayanan ([Bagian 7](07-pemeriksaan-perawat.md), [Bagian 8](08-pemeriksaan-dokter.md)) |
| Diisi **di layar Coding** | Keluhan penyerta, riwayat penyakit sekarang/dahulu, riwayat penyakit keluarga, riwayat pengobatan | Layar ini, sesudah pelayanan |

Layar Coding **tetap bisa diisi walau EMR sudah terkunci** (sesudah TTD-E) — yang ditulis hanya kode, teks klinis EMR
tidak berubah.

---

## 1. Membuka layar Coding

**Pelayanan Rawat Jalan** (atau Daftar RJ) → tombol titik-tiga pasien → **Coding SATUSEHAT**. Bisa juga dari tombol
**Coding SATUSEHAT** di bawah layar EMR.

> Kunjungan yang sudah selesai tidak tampil bila filter **Status** = *Belum Dilayani* — ubah ke **Semua**.

![Menu Coding SATUSEHAT](img/132-coding-menu.jpg)

Layarnya mengikuti urutan **SOAP**: **S** Anamnesa (kiri atas), **O** Pemeriksaan (kanan atas), **A** Diagnosis,
**P** Perencanaan. Teks dari EMR tampil apa adanya; kotak hijau **CODING SATUSEHAT** adalah tempat mengisi kode. Baris
hijau kecil di bawah tiap nilai menunjukkan **kode yang akan dikirim**.

![Layar Coding SATUSEHAT](img/133-coding-layar.jpg)

---

## 2. Mengisi kode SNOMED

Pencarian SNOMED memakai **istilah Inggris** (SNOMED internasional): *typhoid*, *hypertension*, *diabetes*, *asthma*.
Ketik minimal 3 huruf, tunggu daftar muncul, pilih. Hasil yang pernah dipilih tersimpan di klinik sehingga pencarian
berikutnya lebih cepat.

### Riwayat penyakit dahulu & keluarga

Bila dokter sudah menulis riwayat di EMR (mis. *Tifoid usia 20 tahun*, *Ayah: Hipertensi*), entri itu tampil di
kotak coding dengan tombol **Kode**:

1. Klik **Kode** pada entri → kolom pencarian & usia/hubungan terisi dari EMR
2. Ganti kata pencarian dengan istilah Inggris (*typhoid*) → pilih **Typhoid fever (4834000)**
3. **Tambah** → kode masuk tabel, entri EMR bertanda **✓ dikode**

![Riwayat penyakit dahulu dikode](img/134-coding-riwayat-dahulu.jpg)

Riwayat keluarga sama, dengan kolom **Hubungan** (Ayah/Ibu/…): *essential hypertension* → **Essential hypertension
(59621000)**.

![Riwayat penyakit keluarga dikode](img/135-coding-riwayat-keluarga.jpg)

### Lainnya (opsional)

| Kotak | Isi |
|---|---|
| **Keluhan Penyerta** | Keluhan tambahan selain keluhan utama — keterangan teks (opsional) + satu atau lebih kode SNOMED |
| **Riwayat Penyakit Sekarang** | Penyakit yang masih berjalan + **Mulai Diderita** (wajib, tombol jam = hari ini) |
| **Riwayat Pengobatan** | Obat dari master obat + status konsumsi + aturan pakai. Hanya obat yang punya **kode KFA** di master yang terkirim |

Kotak yang dibiarkan kosong **tidak dikirim** — tidak membuat kiriman gagal.

---

## 3. Bagian yang hanya dibaca

**O — Pemeriksaan**, **A — Diagnosis**, dan **P — Perencanaan** tidak diisi di sini. Yang salah dibetulkan di EMR.

| Baris | Kode dikirim | Asal |
|---|---|---|
| Tekanan darah, nadi, suhu, napas, SpO2 | LOINC (mis. 85354-9, 8867-4) | EMR Pemeriksaan |
| Tingkat kesadaran | LOINC 67775-7, nilai dikirim sebagai teks | EMR Pemeriksaan (kode BPJS 01–04) |
| Diagnosis / Prosedur | ICD-10 / ICD-9-CM | EMR Diagnosis — baris tanpa kode ditandai |
| Tindak Lanjut | discharge-disposition (mis. *home*) | Status Pulang EMR; rujukan IGD/ranap → *other-hcf* |
| Prognosis, Kondisi Saat Pulang | SNOMED | Pilihan dokter di EMR Perencanaan |

![Assessment & Plan](img/136-coding-assessment-plan.jpg)

Selesai mengisi → **Simpan Coding** → muncul *Coding SATUSEHAT tersimpan*.

---

## 4. Ringkas

1. Titik-tiga pasien → **Coding SATUSEHAT**
2. Riwayat dari EMR → **Kode** → cari istilah Inggris → pilih → **Tambah** (✓ dikode)
3. Isi keluhan penyerta / riwayat lain bila ada (opsional)
4. O, A, P hanya dibaca — salah? betulkan di EMR
5. **Simpan Coding** → lanjut [Bagian 13 — Kirim SATUSEHAT](13-kirim-satusehat.md)

---

Berikutnya: [Bagian 13 — Kirim SATUSEHAT](13-kirim-satusehat.md).
