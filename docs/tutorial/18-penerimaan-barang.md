# Tutorial SIKLIK — Bagian 18: Penerimaan Barang dari Supplier

> Untuk petugas gudang / apoteker. Gambar dibuat di siklik dev lokal 2 Des 2026 dengan satu faktur contoh
> (Paracetamol 500 mg × 100 dari MADINAH BRILIAN). Faktur itu **dibatalkan dan dihapus lagi** sesudahnya.
>
> Sebelumnya: [Bagian 17 — Kartu Stock](17-kartu-stock.md). Master obat & supplier: [Bagian 3](03-master-produk-apotek.md).

Barang datang dari supplier bersama faktur, lalu dicatat di:

| Menu | Untuk |
|---|---|
| **Gudang → Obat dari PBF** | Obat & bahan medis (wajib isi batch & tanggal kedaluwarsa) |
| **Gudang → Barang Non-Medis dari Supplier** | ATK, kebersihan, dll. Cara pakainya sama, tanpa batch/ED |

Setelah **Simpan & Posting**: stok bertambah (lihat [Kartu Stock](17-kartu-stock.md)), dan faktur yang belum dibayar
penuh menjadi **hutang** ke supplier ([Bagian 19](19-hutang-dan-uang-muka.md)).

---

## 1. Mengisi faktur

**Tambah Obat dari PBF**:

1. **Tanggal** (terisi jam sekarang), **Supplier** (ketik nama/kode), **Keterangan** (mis. nomor faktur supplier).
2. Per barang: **Barang**, **Qty**, **Harga** beli satuan, **Disc 1 / Disc 2** (persen `10%` atau rupiah `5000`),
   **Batch** dan **ED** (tanggal kedaluwarsa, dd/mm/yyyy), lalu tombol **+**.
3. Ulangi untuk semua barang di faktur. Salah barang → ikon tempat sampah di barisnya.

![Form penerimaan](img/173-penerimaan-form.jpg)

> Batch & ED dicetak di kemasan. Mengisinya dengan benar memudahkan penelusuran obat kedaluwarsa atau ditarik.

---

## 2. Pembayaran & posting

**Proses Pembayaran** membuka ringkasan faktur:

| Isian | Keterangan |
|---|---|
| **Cara Bayar** | Kas yang dipakai bila langsung membayar |
| **Diskon / PPN / Materai** | Sesuai faktur |
| **Bayar** | Kosong/0 = belum dibayar. Sebagian = angsuran awal. Tidak boleh melebihi Grand Total |
| **Jatuh Tempo** | Wajib bila belum lunas |

Panel kanan menghitung Grand Total dan **Sisa (jadi hutang)**.

![Pembayaran penerimaan](img/174-penerimaan-bayar.jpg)

**Simpan & Posting** → faktur masuk daftar dengan status **Hutang** (atau **Lunas** bila dibayar penuh).

![Daftar penerimaan](img/175-penerimaan-daftar.jpg)

---

## 3. Membatalkan faktur yang salah

Faktur yang sudah diposting tidak bisa diubah langsung. Untuk revisi: **Lihat Data** → **Batalkan Transaksi**
(Admin / TU) → **Ya, batalkan**. Pembayarannya dibatalkan, stok ditarik lagi, dan faktur kembali ke
**Daftar Tunggu**. Setelah itu faktur bisa diubah lalu diposting ulang.

![Batalkan transaksi](img/185-penerimaan-batal.jpg)

Pembatalan **ditolak** bila: faktur dari tahun lalu; obatnya sudah terpakai/terjual; atau sudah ada pelunasan dari
menu Pembayaran Hutang. Hapus dulu pelunasan itu ([Bagian 19 §4](19-hutang-dan-uang-muka.md#4-menghapus-salah-bayar)).

---

## 4. Barang non-medis (ATK, kebersihan)

Klinik memakai **satu stok gudang yang langsung dipakai** — tidak ada transfer/stok per ruangan. Untuk barang non-medis:

| Stok | Lewat |
|---|---|
| **bertambah** | penerimaan dari supplier (§4b) |
| **berkurang** | **Pengeluaran Barang Non-Medis** — dicatat setiap kali barang diambil ruangan (§4c) |
| **dikoreksi** | stock opname di Kartu Stock — Non-Medis, bila hitungan rak berbeda (§4d) |

> Gambar bagian ini dibuat 2 Des 2026 dengan data contoh (HVS A4 × 10 dan sabun cuci tangan × 6 dari ANSEL);
> semua datanya **dihapus lagi** sesudahnya.

### 4a. Daftarkan barangnya (sekali)

**Master → Master Produk Non-Medis** → **+ Tambah Barang**: nama, satuan, harga beli, batas stok (untuk pengingat).
Kolom **Stok** tidak diisi di sini — angkanya mengikuti penerimaan, pengeluaran & opname.

Daftarkan juga **ruangan** yang biasa mengambil barang di **Master → Master Ruangan** — poli maupun non-poli
(IPS, TU, Lab, dll). Kode singkat + nama, Enter → Enter tersimpan.

![Form ruangan](img/213-ruangan-form.jpg)

![Master ruangan](img/214-ruangan-master.jpg)

![Master non-medis](img/205-non-medis-master.jpg)

![Form barang non-medis](img/206-non-medis-master-form.jpg)

### 4b. Terima barang dari supplier

**Gudang → Barang Non-Medis dari Supplier** → **Tambah Barang Non-Medis**. Cara isinya sama dengan §1–§2
(tanpa batch & tanggal kedaluwarsa): supplier → barang, qty, harga → **Proses Pembayaran** → bayar sekarang atau
jadikan hutang dengan jatuh tempo → **Simpan & Posting**. Stok langsung bertambah.

![Daftar penerimaan non-medis](img/207-non-medis-penerimaan-daftar.jpg)

![Nota non-medis](img/208-non-medis-penerimaan-nota.jpg)

### 4c. Catat barang yang diambil ruangan

**Gudang → Pengeluaran Barang Non-Medis** → **+ Pengeluaran Barang**: tanggal (otomatis sekarang), **ruangan**,
keterangan/penerima → cari barang → qty → Enter (masuk daftar; kolom *Stok sekarang* membantu) → **Simpan & Kurangi Stok**.
Qty melebihi stok ditolak — catat penerimaannya dulu atau opname.

![Form pengeluaran](img/215-pengeluaran-form.jpg)

![Daftar pengeluaran](img/216-pengeluaran-daftar.jpg)

Di Kartu Stock — Non-Medis barisnya tampil sebagai **Keluar ke Ruangan · PENGELUARAN #nomor**.

![Kartu stock setelah pengeluaran](img/217-pengeluaran-kartu-stok.jpg)

Salah catat → tombol **Batalkan** di daftar (tahun berjalan saja, hak *hapus*): status jadi *Dibatalkan* dan stok kembali.

### 4d. Koreksi lewat stock opname

Bila jumlah di rak berbeda dengan sistem (barang terambil tanpa dicatat, rusak, hilang):
**Gudang → Kartu Stock — Non-Medis** → pilih barang → di panel **Stock Opname** nyalakan **Edit**, isi **Stock Fisik**
hasil hitung di rak. Panel menampilkan selisihnya (mis. catatan 10, fisik 7 → keluar 3) sebelum disimpan.

![Isi stock opname](img/209-non-medis-opname-isi.jpg)

**Simpan Opname** → konfirmasi. Selisih tercatat di riwayat sebagai **Stock Opname** (kolom Keluar) dan saldo
menjadi sama dengan fisik.

![Kartu stock non-medis](img/210-non-medis-kartu-stok.jpg)

Opname hanya bisa untuk **tahun berjalan** dan oleh petugas yang diberi hak *Kartu Stock Non-Medis: simpan stock opname*.

### 4e. Bayar hutangnya

**Keuangan → Pembayaran Hutang Non-Medis** → cari supplier → nyalakan saklar nota yang dibayar → **Proses Pembayaran**
→ pilih **Cara Bayar** (kas) → nominal → **Proses Pembayaran** → **Ya, proses**. Nota yang tertutup penuh menjadi Lunas.
Rinciannya sama dengan hutang PBF di [Bagian 19](19-hutang-dan-uang-muka.md), termasuk bayar dari Saldo DP.

![Pilih nota hutang non-medis](img/211-non-medis-hutang-pilih.jpg)

![Proses pembayaran non-medis](img/212-non-medis-hutang-bayar.jpg)

---

## 5. Ringkas

1. **Gudang → Obat dari PBF** (atau Barang Non-Medis) → Tambah → supplier → barang, qty, harga, batch, ED → **+**
2. **Proses Pembayaran** → bayar sekarang atau jadikan hutang (isi jatuh tempo) → **Simpan & Posting**
3. Stok bertambah; sisa yang belum dibayar menjadi hutang
4. Salah input → **Batalkan Transaksi** → ubah → posting ulang
5. Non-medis: barang diambil ruangan → **Pengeluaran Barang Non-Medis**; selisih rak → stock opname
