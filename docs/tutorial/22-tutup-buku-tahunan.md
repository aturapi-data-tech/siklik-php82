# Tutorial SIKLIK — Bagian 22: Tutup Buku Tahunan

> Untuk **Admin keuangan**. Gambar dari data dev lokal 2 Des 2026 — hanya pratinjau; tombol **Proses** tidak
> ditekan.
>
> Sebelumnya: [Bagian 21 — Laporan Keuangan](21-laporan-keuangan.md).

Sekali setahun (awal Januari, setelah semua transaksi Desember selesai dicatat), saldo akhir tahun lalu dibawa menjadi
**saldo awal tahun berikutnya**. Tanpa tutup buku, saldo kas, stok, dan hutang tahun baru dimulai dari angka yang salah.

Menu **Keuangan → Tutup Buku Tahunan** punya **satu tombol** di atas halaman untuk semuanya: sekali **Proses**, saldo akun, stok
medis, stok non-medis, serta hutang & DP PBF ditutup bersama. Tab di bawahnya hanya untuk **melihat angka**:

| Tab | Yang dibawa ke tahun berikutnya |
|---|---|
| **Saldo Akun (Kas & Neraca)** | saldo semua akun neraca: kas, piutang, persediaan, uang muka, hutang, modal |
| **Stok** | saldo stok per barang (medis / non-medis) + HPP per barang |
| **Hutang & DP Supplier PBF** | sisa hutang dan saldo uang muka (DP) per supplier |

**Mulai dari tab Ringkasan.** Ketik tahun yang ditutup di atas; tabel memperlihatkan semua yang dipindahkan dari saldo akhir
ke saldo awal tahun berikutnya beserta jumlahnya, serta catatan **Periksa dulu** bila ada yang janggal (mis. stok yang saldo
akhirnya minus). Tombol **Buka** membawa ke tab yang bersangkutan. Di bawahnya tercantum yang **tidak**
diproses di tutup buku (piutang pasien RJ, HPP) beserta alasannya.

![Ringkasan tutup buku](img/204-tutup-buku-ringkasan.jpg)

> **HPP tidak diproses di tutup buku.** HPP (dan laba di Laporan Laba Rugi) baru benar setelah **stock opname**
> dilakukan; sebelum itu gunakan *Override HPP manual*. Tutup buku stok membawa **jumlah** stok, bukan menghitung HPP.

---

## 1. Cara kerja

1. Ketik **Tahun yang ditutup** (mis. 2025 → saldo awal 2026). Angka di semua tab langsung dihitung.
2. Tabel di tiap tab menampilkan empat angka per baris:

   | Saldo Awal | Masuk / Debit (D) | Keluar / Kredit (K) | **Saldo Akhir** |
   |---|---|---|---|
   | saldo awal tahun itu | penambahan setahun | pengurangan setahun | yang dibawa ke tahun berikutnya |

3. Lihat **statusnya** di atas halaman. Satu tahun hanya punya dua keadaan, berlaku untuk semua bagian sekaligus:

   | Status | Artinya | Tombol |
   |---|---|---|
   | **Belum diproses** | saldo awal tahun berikutnya belum ada | **Proses Tutup Buku** |
   | **Sudah diproses** | saldo awal tahun berikutnya sudah ada di salah satu bagian, walau baru satu baris (mis. diisi lewat **Edit Saldo** di Saldo Kas) | **Batal Tutup Buku** |

4. **Proses Tutup Buku** → **Ya, proses**. Saldo akhir **semua bagian sekaligus** menjadi saldo awal tahun berikutnya.
   Bila satu bagian gagal, tidak ada yang ditulis. Selama sudah diproses, tahun itu tidak bisa diproses lagi.

### Ada yang salah sesudah diproses?

Bila transaksi tahun itu berubah, muncul catatan kuning di tab yang bersangkutan (dan di Ringkasan) bahwa hitungan sekarang tidak sama dengan yang tersimpan. Urutannya:

1. **Batal Tutup Buku** → baca konfirmasinya → **Ya, hapus saldo awal**. Saldo awal tahun berikutnya di
   **semua bagian** dihapus, **termasuk koreksi manual** lewat Edit Saldo di Saldo Kas. Transaksi tidak disentuh; isi yang dihapus dicatat di log sistem.
2. Betulkan atau hapus transaksi yang salah.
3. **Proses** ulang.

> ⚠️ Antara Batal dan Proses ulang, saldo kas dan stok tahun berikutnya dihitung **tanpa saldo awal**. Selesaikan segera, dan
> **jangan melakukan Opname Kas / Stock Opname** di sela itu — selisihnya akan salah besar.

- Bila tahun sesudahnya sudah diproses, batalkan tahun itu dulu. Contoh: saldo awal 2027 sudah ada → batalkan 2026 dulu, baru 2025.
- **Stok Medis**: proses ulang mengambil **harga beli master terbaru** sebagai HPP per barang, bukan harga saat proses pertama.

> Gambar di halaman ini diambil sebelum 1 Jan 2027, jadi letak tombol dan statusnya belum sama.

![Tutup buku saldo akun](img/198-tutup-buku-akun.jpg)

Bila Σ akun Debit − Σ akun Kredit tidak 0, muncul peringatan merah — biasanya saldo awal tahun itu belum lengkap.

---

## 2. Stok & hutang

Tab **Stok**: pilih Medis / Non-Medis. Saldo akhir = saldo awal + masuk (penerimaan, opname lebih) − keluar (resep RJ
lunas, penjualan, opname kurang) — [Alur Stok](00-cara-kerja-emr.md#alur-stok-kas-backoffice). Produk yang tidak punya
saldo maupun transaksi tidak ditampilkan (tetap ikut diproses).

![Tutup buku stok](img/199-tutup-buku-stok.jpg)

Tab **Hutang & DP Supplier PBF**: hutang awal + pembelian − pembayaran (termasuk yang dibayar dari uang muka/DP).
Di kolom kanan ikut disimpan **saldo DP**: DP awal + setor − dipakai bayar nota. Dengan begitu saldo DP tahun berikutnya
cukup dihitung dari saldo awal ini, tidak menjumlah ulang semua tahun. Opname DP tidak ikut di sini (dihitung terpisah).

![Tutup buku hutang](img/200-tutup-buku-hutang.jpg)

---

## 3. Bila saldo akhir stok minus

Minus berarti ada barang **keluar tanpa penerimaan yang tercatat** — penerimaan terlewat, atau dicatat dalam satuan lain
(mis. 3 *box* diketik sebagai 3 *pcs*). Sebelum memproses:

1. Pastikan semua transaksi tahun itu lengkap (faktur PBF diposting, kunjungan RJ yang menggantung diselesaikan —
   [Bagian 10](10-kasir.md#1-antrian-kasir)).
2. Betulkan faktur yang salah satuan (Batalkan Transaksi → ubah qty & harga → posting ulang — [Bagian 18](18-penerimaan-barang.md)).
3. Lakukan **stock opname** — angka fisik yang benar lebih penting daripada hitungan.

---

## 4. Ringkas

1. Awal Januari, setelah Desember lengkap → **Tutup Buku Tahunan**
2. Ketik tahun → periksa **Saldo Awal · Masuk · Keluar · Saldo Akhir** di tiap tab
3. Ada catatan *Periksa dulu* (stok minus / neraca tak seimbang) → betulkan transaksi atau opname dulu
4. **Proses** sekali, untuk semua bagian
5. Salah sesudah diproses → **Batal** → betulkan transaksi → **Proses** ulang
