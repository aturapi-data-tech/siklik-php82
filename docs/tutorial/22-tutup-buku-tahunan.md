# Tutorial SIKLIK — Bagian 22: Tutup Buku Tahunan

> Untuk **Admin keuangan**. Gambar dari data dev lokal 2 Des 2026 — hanya **Hitung** (pratinjau); tombol **Proses** tidak
> ditekan.
>
> Sebelumnya: [Bagian 21 — Laporan Keuangan](21-laporan-keuangan.md).

Sekali setahun (awal Januari, setelah semua transaksi Desember selesai dicatat), saldo akhir tahun lalu dibawa menjadi
**saldo awal tahun berikutnya**. Tanpa tutup buku, saldo kas, stok, dan hutang tahun baru dimulai dari angka yang salah.

Menu **Keuangan → Tutup Buku Tahunan** punya tiga tab:

| Tab | Yang dibawa ke tahun berikutnya |
|---|---|
| **Saldo Akun (Kas & Neraca)** | saldo semua akun neraca: kas, piutang, persediaan, uang muka, hutang, modal |
| **Stok** | saldo stok per barang (medis / non-medis) + HPP per barang |
| **Hutang & DP Supplier PBF** | sisa hutang dan saldo uang muka (DP) per supplier |

**Mulai dari tab Ringkasan.** Pilih tahun yang ditutup; tabel memperlihatkan semua yang akan dipindahkan dari saldo akhir
ke saldo awal tahun berikutnya, beserta jumlah baris **Sama / Beda / Baru** dan statusnya (*Sudah sesuai*, *Perlu
diproses*, atau *Periksa dulu*). Tombol **Buka** membawa ke tab yang bersangkutan. Di bawahnya tercantum yang **tidak**
diproses di tutup buku (piutang pasien RJ, HPP) beserta alasannya.

![Ringkasan tutup buku](img/204-tutup-buku-ringkasan.jpg)

> **HPP tidak diproses di tutup buku.** HPP (dan laba di Laporan Laba Rugi) baru benar setelah **stock opname**
> dilakukan; sebelum itu gunakan *Override HPP manual*. Tutup buku stok membawa **jumlah** stok, bukan menghitung HPP.

---

## 1. Cara kerja (sama di ketiga tab)

1. Pilih **Tahun yang ditutup** (mis. 2025 → saldo awal 2026).
2. Klik **Hitung** — pratinjau saja, belum menyimpan apa pun.
3. Periksa kolom **Status**:
   - **Sama** — saldo awal tahun berikutnya sudah ada dan sama dengan hasil hitung;
   - **Baru** — belum ada, akan dibuat;
   - **Beda** — sudah ada tapi berbeda dari hasil hitung (lihat §3).
4. **Proses Tutup Buku** → konfirmasi. Baris *Baru* dibuat; baris *Beda* hanya ditimpa bila **Timpa … yang beda**
   dinyalakan.

![Tutup buku saldo akun](img/198-tutup-buku-akun.jpg)

Ringkasan di atas tabel: jumlah akun, total kas awal tahun baru, dan selisih D − K (harus 0).

---

## 2. Stok & hutang

Tab **Stok**: pilih Medis / Non-Medis. Saldo awal baru = saldo awal + mutasi tahun itu
([Alur Stok](00-cara-kerja-emr.md#alur-stok-kas-backoffice)). **Hanya yang berubah / baru** menyembunyikan baris *Sama*.

![Tutup buku stok](img/199-tutup-buku-stok.jpg)

Tab **Hutang & DP Supplier PBF**: hutang awal + pembelian − pembayaran (termasuk yang dibayar dari uang muka/DP).
Di kolom kanan ikut disimpan **saldo DP**: DP awal + setor − dipakai bayar nota. Dengan begitu saldo DP tahun berikutnya
cukup dihitung dari saldo awal ini, tidak menjumlah ulang semua tahun. Opname DP tidak ikut di sini (dihitung terpisah).

![Tutup buku hutang](img/200-tutup-buku-hutang.jpg)

---

## 3. Bila banyak yang "Beda"

*Beda* berarti saldo awal yang sudah tersimpan (mis. hasil tutup buku lama di aplikasi sebelumnya, atau diisi manual)
tidak sama dengan hasil hitung transaksi. Sebelum menimpa:

1. Pastikan semua transaksi tahun itu sudah lengkap (faktur PBF diposting, kunjungan RJ yang menggantung diselesaikan —
   [Bagian 10](10-kasir.md#1-antrian-kasir)).
2. Untuk stok, bandingkan dengan **stock opname** terakhir — angka fisik yang benar lebih penting daripada hitungan.
3. Baru nyalakan **Timpa** bila yakin hasil hitung yang benar.

> Proses boleh diulang; angka lama dicatat di log sistem.

---

## 4. Ringkas

1. Awal Januari, setelah Desember lengkap → **Tutup Buku Tahunan**
2. Tiap tab: pilih tahun → **Hitung** → periksa Sama/Baru/Beda → **Proses**
3. *Beda* → selidiki dulu, timpa hanya bila yakin
