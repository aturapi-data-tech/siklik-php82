# Tutorial SIKLIK — Bagian 16: Saldo Kas & Arus Kas

> Untuk petugas keuangan / TU. Gambar dibuat di siklik dev lokal 2 Des 2026, saat dua transaksi contoh dari
> [Bagian 15](15-kas-masuk-keluar.md) masih ada (keduanya dihapus sesudahnya).
>
> Sebelumnya: [Bagian 15 — Kas Masuk & Keluar](15-kas-masuk-keluar.md).

Pertanyaan harian keuangan klinik: **berapa isi tiap kas sekarang, dan dari mana saja uangnya?** Keduanya dijawab satu
menu: **Keuangan → Saldo Kas**.

---

## 1. Saldo Kas per tanggal

Satu baris = satu **kas** (cara bayar) beserta akunnya. Pilih **Saldo Per Tanggal** → saldo dihitung **per akhir hari**
tanggal itu. **Total Saldo** di kanan atas menjumlahkan semua kas.

> Kolom tanggal memakai pemilih tanggal browser — urutannya mengikuti setelan browser (bisa tampil bulan/tanggal/tahun).

![Saldo kas](img/166-saldo-kas.jpg)

Tiap baris menampilkan empat angka: **Saldo Awal 1 Jan · Masuk (D) · Keluar (K) · Saldo** per tanggal itu.
Masuk/keluar = semua uang sejak 1 Januari: pembayaran pasien, penjualan apotek, Penerimaan & Pengeluaran Kas TU,
pembayaran hutang/piutang.

**Edit Saldo** (admin) mengisi **Saldo Awal 1 Januari** secara langsung — biasanya hanya sekali, saat klinik mulai memakai
siklik. Di jendelanya tampil pratinjau Saldo Awal · Masuk · Keluar · Saldo yang ikut berubah saat angka diketik. Tahun
berikutnya saldo awal diisi otomatis oleh [Tutup Buku Tahunan](22-tutup-buku-tahunan.md). Jangan mengisi Edit
Saldo tahun baru sebelum tahun lalu ditutup: tutup buku tahun lalu (semua bagian) jadi terbaca **Sudah diproses** dan harus dibatalkan dulu.

---

## 2. Arus kas — tombol Riwayat

**Riwayat** pada baris kas membuka **arus kas** kas itu.

| Bagian | Isi |
|---|---|
| **Harian / Bulanan** | Satu hari atau satu bulan; ◀ ▶ pindah hari/bulan |
| **Saldo Awal · Debit · Kredit** | Ringkasan periode: isi kas di awal, total masuk, total keluar |
| Baris pertama | **Saldo Awal** = isi kas di akhir hari/bulan sebelumnya |
| **Debit / Kredit** | Uang **masuk** / **keluar** dari kas |
| **Lawan Akun** | Asal/tujuan uang — 1131 Piutang (pembayaran pasien), 1111 Kas Besar (setoran antar-kas), 5220 Biaya Perlengkapan Kantor, … |
| **Saldo** | Isi kas **setelah** transaksi di baris itu |

![Arus kas harian](img/167-arus-kas-harian.jpg)

Di contoh: saldo awal 56.741.050 → pembayaran pasien +37.000 → **CASH IN (Setoran pagi …)** +500.000 →
**CASH OUT (Beli kertas HVS …)** −75.000 → saldo akhir 57.203.050. Keterangan yang diketik petugas TU ikut dalam kurung.

**Rekap per jenis transaksi** menjumlahkan per jenis (CASH IN, CASH OUT, BAYAR RJ, …):

![Rekap per jenis](img/168-arus-kas-rekap.jpg)

---

## 3. Mencocokkan dengan uang fisik

Setiap tutup hari, hitung uang di laci lalu bandingkan dengan **Saldo** kas hari itu:

1. **Sama** → selesai.
2. **Beda** → buka **Riwayat** hari itu, cari transaksi yang terlewat dicatat (mis. beli ATK belum dimasukkan) atau
   masuk ke **kas yang salah** (cara bayar keliru).
3. Perbaiki di menu asalnya — Penerimaan/Pengeluaran Kas TU ([Bagian 15](15-kas-masuk-keluar.md)), atau pembayaran
   pasien di Kasir ([Bagian 10](10-kasir.md)).
4. **Masih beda** setelah ditelusuri (uang hilang/lebih tanpa sebab) → **Opname Kas** (di bawah).

### Opname Kas — mencatat selisih yang tidak ketemu sebabnya

Sama seperti stock opname: yang diisi adalah **uang fisik hasil hitung**, sistem mencatat **selisihnya** sebagai
transaksi bertanggal. **Saldo awal tidak diubah.**

Klik **Opname** di baris kas → isi **Uang fisik hasil hitung** (dan catatan bila perlu). Kotak di bawahnya
menampilkan saldo sistem, uang fisik, dan selisihnya sebelum disimpan → **Simpan Opname**.

![Opname kas](img/218-opname-kas.jpg)

| Uang fisik dibanding sistem | Dicatat otomatis sebagai | Akun lawan |
|---|---|---|
| **Lebih** | Penerimaan Kas TU "SELISIH LEBIH KAS (OPNAME)" | 6101 Pendapatan Lain-lain |
| **Kurang** | Pengeluaran Kas TU "SELISIH KURANG KAS (OPNAME)" | 6102 Biaya Lain-lain |
| Sama | tidak ada yang dicatat | — |

Setelah itu saldo kas = uang fisik, transaksinya tampil di **Riwayat** dan di daftar Kas TU, dan ikut masuk Buku Besar,
Laba Rugi, serta Neraca. Salah opname → hapus transaksinya di Penerimaan/Pengeluaran Kas TU (hak *hapus transaksi*),
lalu opname ulang. Tombol Opname hanya tampil bagi yang diberi hak *Saldo Kas: opname kas* di Role Control.

> **Edit Saldo ≠ Opname.** Edit Saldo mengganti saldo awal 1 Januari — hanya saat klinik mulai memakai siklik.
> Selisih harian selalu lewat **Opname**.

---

## 4. Unduh & cetak

| Tombol | Hasil |
|---|---|
| **Unduh Excel** | Daftar transaksi periode itu untuk diolah |
| **Cetak Rekap** | PDF ber-kop klinik: ringkasan, rekap per jenis, dan semua transaksi |
| **Cetak per Jenis** | PDF rekap per jenis transaksi saja |

![Cetak rekap arus kas](img/169-arus-kas-cetak.jpg)

---

## 5. Ringkas

1. **Keuangan → Saldo Kas** → pilih tanggal → isi tiap kas per akhir hari
2. **Riwayat** → arus kas harian/bulanan: masuk, keluar, lawan akun, saldo berjalan
3. Tutup hari: cocokkan dengan uang fisik; beda → cari di Riwayat; tidak ketemu → **Opname** (selisih jadi transaksi, saldo awal tetap)
4. **Cetak Rekap** / **Unduh Excel** untuk laporan
