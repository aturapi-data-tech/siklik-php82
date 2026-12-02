# Tutorial SIKLIK — Bagian 14: Laboratorium — Order, Hasil, sampai Tagihan

> Untuk dokter, petugas laboratorium, dan kasir. Gambar dibuat di siklik dev lokal 2 Des 2026 dengan **pasien uji**
> 0008531A, kunjungan uji RJ **24003** (Poli Gigi, Dokter Gigi Pengganti) — order lab No. **226**.
>
> Sebelumnya: [Bagian 13 — Kirim SATUSEHAT](13-kirim-satusehat.md). Master item & nilai rujukan:
> [Bagian 2 — Master Laboratorium](02-master-laboratorium.md).

Alur lab di klinik melewati tiga orang:

| # | Siapa | Di mana | Hasil |
|---|---|---|---|
| 1 | **Dokter** | EMR → Pelayanan Penunjang → **Order Laboratorium** | Order masuk ke daftar lab — status **Terdaftar** |
| 2 | **Petugas lab** | Menu **Transaksi Laboratorium** → **Proses Administrasi** | Biaya lab masuk ke tagihan kunjungan — status **Proses** |
| 3 | **Petugas lab** | Isi hasil → **Simpan Hasil Laboratorium** | Hasil terkunci — status **Selesai**; dokter melihat hasil di EMR |

Administrasi & Kasir **tidak** mengisi apa pun untuk lab: biayanya datang sendiri dari modul lab (tab Laboratorium di
Administrasi hanya baca — lihat [Bagian 10](10-kasir.md)).

> 🔒 Selama order lab masih **Terdaftar**, pembayaran kunjungan **terkunci** (*"Hasil Lab belum selesai"*). Petugas lab
> harus menekan **Proses Administrasi** dulu.

---

## 1. Dokter: order lab dari EMR

EMR pasien → kolom **O — Pemeriksaan** → tab **Pelayanan Penunjang** → **Order Laboratorium**.

![Tab Pelayanan Penunjang](img/142-lab-order-tab.jpg)

1. Isi **Diagnosis/Keterangan Klinis** (wajib) — alasan pemeriksaan, tampil di layar & cetakan lab.
2. Cari item (ketik nama) → klik kartu item. Item terpilih tampil di baris atas beserta tarifnya; klik **×** untuk
   melepas.
3. **Kirim Order**.

![Memilih item lab](img/143-lab-order-pilih.jpg)

Order langsung tampil di daftar Pelayanan Penunjang (No. Lab, tanggal, pemeriksaan, status).

---

## 2. Petugas lab: daftar & Proses Administrasi

Menu **Penunjang → Transaksi Laboratorium** (`/transaksi/penunjang/laborat`). Daftar per tanggal; filter **Status**
(Terdaftar/Proses/Selesai) dan **Layanan**. Klik **Detail Pemeriksaan**.

![Daftar transaksi laboratorium](img/144-lab-daftar.jpg)

Status **Terdaftar** (*Administrasi*): item masih bisa **ditambah atau dihapus** (mis. dokter menelepon minta tambah
pemeriksaan). Tab lain:

| Tab | Untuk |
|---|---|
| **Pemeriksaan Laboratorium** | Item dari master lab |
| **Pemeriksaan Luar** | Pemeriksaan yang dirujuk ke lab lain — nama, hasil, nilai normal, tarif diketik manual |
| **Obat dan Bahan** | BHP/reagen yang ditagihkan (ikut total tagihan lab) |

![Detail order Terdaftar](img/145-lab-terdaftar.jpg)

Bila sudah benar → **Proses Administrasi**. Total lab (pemeriksaan + luar + obat/bahan) masuk ke tagihan kunjungan,
petugas tercatat, dan kolom hasil terbuka. Status → **Proses**.

![Setelah Proses Administrasi](img/146-lab-proses-administrasi.jpg)

---

## 3. Mengisi hasil

Ketik hasil di kolom **HASIL** per item — kolom **STATUS** langsung menilai terhadap nilai normal sesuai jenis kelamin:

| Status | Arti |
|---|---|
| **Tinggi** (merah) / **Rendah** (biru) | Di atas / di bawah batas angka |
| **Normal** (hijau) | Dalam batas |
| **Abnormal** / **Borderline** | Hasil teks tidak sesuai nilai normal / di batas (item semikuantitatif) |

Item semikuantitatif yang ditandai **kritis** di master disorot merah muda.

**Import Hasil Mindray** mengambil hasil langsung dari alat (No. Lab = Specimen ID di alat) bila Mindray tersambung
(Pengaturan Integrasi). **Kesimpulan** di bawah tersimpan otomatis saat kursor keluar dari kotaknya.

![Mengisi hasil](img/147-lab-isi-hasil.jpg)

**Simpan Hasil Laboratorium** → status **Selesai**, hasil **terkunci**, harga per item tampil. Bila ada item yang
hasilnya masih kosong, muncul konfirmasi daftar item tersebut sebelum disimpan.

![Hasil selesai](img/148-lab-selesai.jpg)

**Cetak Hasil Laboratorium** — dikelompokkan per kategori, status Tinggi/Rendah berwarna, kesimpulan, petugas, dan
**Dokter Penanggung Jawab** (diisi di Pengaturan Integrasi → SATUSEHAT → *Dokter PJ Laboratorium*; kosong = "-").

![Cetakan hasil lab](img/149-lab-cetak-hasil.jpg)

> **Batalkan Transaksi** (status Proses/Selesai): biaya lab ditarik dari tagihan dan status kembali **Terdaftar** —
> item bisa diubah lalu diproses ulang; hasil yang sudah diisi tetap tersimpan. Ditolak bila kunjungan sudah dibayar.

---

## 4. Di Administrasi & Kasir

**Administrasi → tab Laboratorium**: satu baris per No. Lab — *LAB 226: GULA DARAH SEWAKTU, HEMOGLOBIN* — status hasil,
dan tarifnya. Total Tagihan ikut bertambah; kasir menagih seperti biasa ([Bagian 10](10-kasir.md)).

![Lab di Administrasi](img/150-lab-administrasi.jpg)

---

## 5. Dokter melihat hasil lab

Begitu petugas lab menekan **Simpan Hasil**, dokter bisa melihat hasilnya dari EMR pasien — tanpa membuka modul lab
dan tanpa menunggu kertas hasil.

### 5.1 Sekilas di Pelayanan Penunjang

EMR → **O — Pemeriksaan** → tab **Pelayanan Penunjang**: tiap order lab menampilkan status (**Terdaftar / Proses /
Hasil selesai**) dan, setelah selesai, nilai hasilnya langsung di bawah baris order — merah = Tinggi, biru = Rendah,
hijau = Normal.

![Hasil lab di Pelayanan Penunjang](img/151-lab-hasil-di-emr.jpg)

### 5.2 Lengkap di Hasil Penunjang

Tab **Hasil Penunjang** (paling kanan; geser deretan tab bila tertutup) → **Laboratorium**: **riwayat semua pemeriksaan
lab pasien**, dari kunjungan mana pun, terbaru di atas — berguna untuk membandingkan dengan hasil sebelumnya. Ringkasan
di bawahnya menghitung order Terdaftar / Proses / Selesai.

![Riwayat hasil lab pasien](img/152-lab-riwayat-hasil-penunjang.jpg)

**Hasil Laboratorium** membuka hasil lengkap: nilai, nilai normal, status per item (dikelompokkan per kategori),
kesimpulan petugas lab, dokter pengirim & pemeriksa. **Cetak** / **Cetak Hasil** mencetak lembar yang sama dengan
cetakan petugas lab.

### 5.3 Menyalin hasil ke rekam medis

Agar hasil tercatat di rekam medis kunjungan (resume medis, surat rujukan), klik baris item yang penting — baris
terpilih bergaris hijau, jumlahnya tampil di kiri bawah — lalu **Kirim ke Penunjang**.

![Memilih hasil lab](img/153-lab-detail-pilih.jpg)

Hasil masuk ke kolom **Pemeriksaan Penunjang** (tab Umum) beserta tanggal dan penandanya, mis.
*GULA DARAH SEWAKTU: 210 (Tinggi)*. Kolom ini tetap bisa diketik/diubah dokter. Mengirim hasil yang sama dua kali
tidak menggandakan teks.

![Hasil lab di Pemeriksaan Penunjang](img/154-lab-ke-pemeriksaan-penunjang.jpg)

Hasil lab ikut terkirim ke SATUSEHAT pada kartu **Penunjang Lab** ([Bagian 13](13-kirim-satusehat.md)) bila item
punya kode **LOINC** di master.

---

## 6. Ringkas

1. Dokter: EMR → Pelayanan Penunjang → **Order Laboratorium** → keterangan klinis + item → **Kirim Order**
2. Lab: Transaksi Laboratorium → **Detail Pemeriksaan** → cek item → **Proses Administrasi**
3. Lab: isi hasil (atau **Import Hasil Mindray**) + kesimpulan → **Simpan Hasil Laboratorium** → **Cetak**
4. Biaya otomatis di Administrasi/Kasir
5. Dokter: EMR → Pelayanan Penunjang (sekilas) / **Hasil Penunjang** (lengkap + riwayat) → pilih item → **Kirim ke Penunjang**
6. Salah item/biaya → **Batalkan Transaksi** → ubah → proses ulang (sebelum kunjungan dibayar)

---

Berikutnya (backoffice): [Bagian 15 — Kas Masuk & Keluar](15-kas-masuk-keluar.md).
