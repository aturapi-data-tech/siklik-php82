# Tutorial SIKLIK — Bagian 9: Pelayanan Apotek

> Untuk apoteker / petugas apotek. Dipraktikkan di siklik dev lokal 2 Des 2026 dengan **pasien uji** `0008531A — PASIEN UJI TUTORIAL`
> (RJ **24002**, e-resep sudah ditulis dokter di [Bagian 8](08-pemeriksaan-dokter.md)).
>
> Sebelumnya: [Bagian 8 — Pemeriksaan Dokter](08-pemeriksaan-dokter.md).

Alur apotek:

1. **Terima resep** — TaskId6 (masuk apotek)
2. **Telaah Resep** & **Telaah Obat**, lalu TTD-E apoteker
3. **Siapkan obat** di **Administrasi → Obat** — termasuk **ganti obat** bila stok kosong
4. **Administrasi Selesai**, cetak **E-Resep** / **Etiket**
5. **Serahkan obat** — TaskId7 (keluar apotek)

> ⚠️ **Akun apoteker:** role **Apoteker** dan **Nama Petugas** terisi (nama tercetak di e-resep sebagai penelaah).
> Simpan telaah boleh oleh Admin/Apoteker, tetapi **TTD-E telaah hanya untuk role Apoteker** — akun lain melihat
> tulisan *"TTD-E hanya untuk Apoteker"*.

---

## 1. Antrian Apotek & terima resep (TaskId6)

Menu **Rawat Jalan → Antrian Apotek RJ**. Pasien muncul setelah dokter menyimpan e-resep (penanda **E-Resep ✓**).

![Antrian apotek](img/95-antrian-apotek.jpg)

| Kolom | Isi |
|---|---|
| Status Layanan | E-Resep, status pengambilan obat (Ditunggu/Ditinggal), Telaah Resep & Telaah Obat beserta nama penelaah |
| Waktu Apotek | Keluar Poli (TaskId5), **Masuk Apotek** (TaskId6), **Keluar Apotek** (TaskId7) |
| Administrasi | Nama petugas yang menekan *Administrasi Selesai* |

Saat resep diterima, klik **TaskId6**.

![TaskId6 masuk apotek](img/96-taskid6.jpg)

> TaskId hanya **dicatat di siklik** (untuk evaluasi waktu tunggu per pos). Pengiriman ke Antrean BPJS dilakukan
> lewat panel **Kirim BPJS** (Bagian 6).

---

## 2. Telaah Resep & Telaah Obat

Klik **Telaah Resep & Obat**. Kiri = **Telaah Resep** (administratif, farmasetik, klinis), kanan = **Telaah Obat**
(obat yang disiapkan cocok dengan resep).

![Telaah resep dan obat](img/97-telaah-resep-obat.jpg)

- Tiap butir punya sakelar **Ya/Tidak** dan **Catatan**. Isi catatan bila ada temuan, mis. interaksi obat.
- **Simpan** = simpan sementara. **TTD-E & Selesai** = tanda tangan apoteker, butir terkunci.

![TTD-E Telaah Resep](img/98-ttd-telaah-resep.jpg)

Lakukan Telaah Resep **sebelum** menyiapkan obat, Telaah Obat **sesudah** obat disiapkan (langkah 3).

![TTD-E Telaah Obat](img/99-ttd-telaah-obat.jpg)

> Daftar obat di modal telaah adalah **resep dokter** apa adanya. Apotek tidak mengubah e-resep.

---

## 3. Menyiapkan obat — Administrasi → Obat

Klik **•••** → **Administrasi** → tab **Obat**.

![Menu baris apotek](img/100-menu-apotek.jpg)

Layar dibagi dua: **kiri** form entri obat, **kanan** daftar obat. Obat dari e-resep sudah tersalin ke daftar saat
dokter menyimpan resep. Daftar inilah yang **ditagih kasir** dan **mengurangi stok**.

![Form entri obat dengan indikator stok](img/101a-daftar-obat-administrasi.jpg)

- **Cari Obat** → pilih → isi Qty, Harga, x/Hari, Per Minum, Takar, Keterangan, Exp. Date, Catatan Khusus.
- **Stok** tampil di kanan nama obat: hijau = cukup, merah *(kurang)* = qty melebihi stok tercatat (tetap bisa
  disimpan, muncul peringatan — cek stok fisik / kartu stok).
- **Enter di Catatan Khusus = simpan** (tidak ada tombol Tambah). Tombol ✕ = kosongkan form.

| Kolom daftar | Isi |
|---|---|
| Obat | Kode di atas, nama obat |
| Qty / Total | Jumlah; total dengan harga satuan (*@ Rp*) di bawahnya |
| Signa | *3x1 Sirup* · keterangan; di bawahnya Exp. dan catatan khusus |
| Aksi | **Etiket**, ✎ Edit, 🗑 Hapus |

### Ganti obat (stok kosong / setara / permintaan pasien)

E-resep dokter **tidak diubah**. Penggantian dicatat di Administrasi Obat:

1. **Hapus** baris obat yang kosong (tombol hapus di kolom Aksi).
2. **Cari Obat** pengganti → isi jumlah, signa, takar.
3. Isi **Keterangan**, mis. *pengganti Ambroxol tab (stok kosong)* → Enter di Catatan Khusus.

Untuk mengubah baris yang sudah ada (jumlah, signa, takar, keterangan), klik ✎ → baris terbuka selebar tabel → ubah → **Simpan**.

![Ubah baris obat](img/101-ubah-obat-administrasi.jpg)

Contoh di pasien uji: dokter menulis **Ambroxol 30 mg tab No. 10**, tablet kosong, apotek memberi **Ambroxol sirup 1
botol** dengan keterangan penggantinya.

> 🔍 **Membandingkan resep dokter dan obat yang diberikan:** lihat **E-Resep** (tulisan dokter) berdampingan dengan
> **Administrasi → Obat** (yang diserahkan apotek) — keterangan menjelaskan alasannya.
>
> ⚠️ Konfirmasi ke dokter sebelum mengganti obat yang tidak setara. Stok yang tampil = stok **tercatat** (rumus Kartu
> Stok); selama stock opname belum rutin, cocokkan dengan stok fisik.
>
> ⏳ **Obat racikan** belum didukung penuh di e-resep maupun Administrasi Obat (dalam pengembangan).

---

## 4. Administrasi Selesai & cetak

Di bawah daftar obat:

- **Status Pengambilan Obat**: **Ditunggu** (pasien menunggu) atau **Ditinggal** (diambil nanti — tercetak di e-resep).
- **Keterangan Pasien**: catatan untuk pasien/kasir.
- **Administrasi Selesai**: mencatat siapa yang menyelesaikan administrasi & mengunci biaya admin. Kasir tetap bisa
  bekerja sampai pembayaran.

![Administrasi selesai](img/102-administrasi-selesai.jpg)

Cetakan:

| Tombol | Hasil |
|---|---|
| ••• → **Cetak E-Resep** | PDF resep dokter + hasil telaah + nama apoteker penelaah |
| **Etiket** (kolom Aksi, per obat) | Label aturan pakai untuk ditempel di kemasan |
| **Cetak Kwitansi Obat** | Rincian obat yang **diserahkan** & harganya |

![Cetak e-resep](img/103-cetak-eresep.jpg)

---

## 5. Serahkan obat (TaskId7)

Saat obat diserahkan & diedukasi ke pasien, klik **TaskId7**.

![Obat diserahkan](img/104-taskid7-selesai.jpg)

Waktu Apotek lengkap: Keluar Poli → Masuk Apotek → Keluar Apotek. Pasien lanjut ke **kasir**.

> Setelah TaskId7 atau setelah dibayar, obat sebaiknya tidak diubah lagi. Bila harus, ubah di Administrasi Obat
> (sebelum kasir menutup transaksi) dan beri keterangan.

---

## 6. Ringkas

1. **TaskId6** saat resep diterima
2. **Telaah Resep** → TTD-E
3. **Administrasi → Obat**: siapkan obat; ganti obat = hapus/tambah + **Keterangan** (e-resep dokter tetap)
4. **Telaah Obat** → TTD-E
5. **Administrasi Selesai**, cetak e-resep / etiket
6. **TaskId7** saat obat diserahkan → kasir

---

Berikutnya: [Bagian 10 — Kasir & Pembayaran](10-kasir.md).
