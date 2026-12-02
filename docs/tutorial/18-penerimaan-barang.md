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

## 4. Ringkas

1. **Gudang → Obat dari PBF** (atau Barang Non-Medis) → Tambah → supplier → barang, qty, harga, batch, ED → **+**
2. **Proses Pembayaran** → bayar sekarang atau jadikan hutang (isi jatuh tempo) → **Simpan & Posting**
3. Stok bertambah; sisa yang belum dibayar menjadi hutang
4. Salah input → **Batalkan Transaksi** → ubah → posting ulang

---

Berikutnya: [Bagian 19 — Hutang Supplier & Uang Muka (DP)](19-hutang-dan-uang-muka.md).
