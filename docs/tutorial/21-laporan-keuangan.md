# Tutorial SIKLIK — Bagian 21: Laporan Keuangan (Buku Besar, Laba Rugi, Neraca)

> Untuk keuangan / pimpinan. Gambar dari data dev lokal 2 Des 2026 (angka contoh, bukan laporan resmi).
>
> Sebelumnya: [Bagian 20 — Pembayaran Piutang RJ](20-pembayaran-piutang.md). Konsep: [Alur Kas](00-cara-kerja-emr.md#alur-stok-kas-backoffice).

Semua transaksi (kasir, apotek, gudang, kas TU, hutang/piutang) **langsung tercatat di jurnal**. Tiga laporan membaca
jurnal yang sama dari sudut berbeda:

| Laporan | Menjawab | Menu |
|---|---|---|
| **Buku Besar** | Apa saja yang terjadi pada satu akun? | Keuangan → Buku Besar |
| **Laba Rugi** | Untung atau rugi dalam satu periode? | Keuangan → Laporan Laba Rugi |
| **Neraca** | Posisi harta, hutang, dan modal pada satu tanggal | Keuangan → Laporan Neraca |

---

## 1. Buku Besar

Pilih **Akun** (ketik kode/nama) dan **Periode** (bulan/tahun, ◀ ▶). Tampil saldo awal, total debit & kredit, lalu tiap
transaksi dengan **lawan akun** dan **saldo berjalan**. **Rekap per jenis transaksi** menjumlahkan per jenis.

![Buku besar](img/193-buku-besar.jpg)

> Contoh: akun **2101 Utang Dagang** — kredit dari faktur supplier yang diposting (Bagian 18), debit dari pembayaran
> hutang (Bagian 19). Baris bernilai "–" (mis. PPN/diskon Rp 0) adalah komponen nota yang kebetulan nol.

---

## 2. Laba Rugi

Pilih **Periode**. Kolom **Bulan Ini** = bulan terpilih; **YTD** = 1 Januari s/d akhir bulan itu. Kotak kanan atas =
**laba bersih** bulan & YTD.

![Laba rugi](img/194-laba-rugi.jpg)

Susunannya: **Penjualan** − **Harga Pokok Penjualan (HPP)** = **laba kotor**; laba kotor − **biaya** = **laba bersih**.

![Laba kotor & laba bersih](img/195-laba-rugi-laba.jpg)

**Penting tentang HPP.** HPP (stok awal + pembelian − stok akhir, [Alur Stok](00-cara-kerja-emr.md#alur-stok-kas-backoffice))
**tidak dihitung otomatis** selama stock opname belum rutin — nilai stok akhir belum bisa dipercaya (tahun 2026
terhitung minus puluhan miliar). Pos HPP bertuliskan *belum diisi*. Bila HPP sebenarnya diketahui, nyalakan **Override
HPP manual** dan isi HPP Bulan Ini & YTD; laba kotor & bersih langsung memakai angka itu (hanya di layar, tidak disimpan).
Setelah opname rutin, HPP otomatis dapat dinyalakan kembali oleh admin sistem.

---

## 3. Neraca

Pilih **Per Tanggal**. Tampil saldo tiap akun Aktiva (kas, piutang, persediaan, **uang muka pembelian**, …), Hutang, dan
Ekuitas, plus **Laba Tahun Berjalan**. Kotak kanan atas: **Total Aktiva**, **Total Pasiva**, dan tanda **SEIMBANG**.

![Neraca](img/196-neraca.jpg)

![Akun aktiva di neraca](img/197-neraca-akun.jpg)

Tidak seimbang? Biasanya **saldo awal tahun** akun belum lengkap — itu masalah data, bukan rumus. Centang **Tampilkan
saldo awal & mutasi** untuk mencari akun penyebabnya.

---

## 4. Ringkas

1. **Buku Besar**: akun + bulan → mutasi bersaldo berjalan
2. **Laba Rugi**: bulan & YTD; HPP diisi manual (override) sampai opname rutin
3. **Neraca**: per tanggal; harus SEIMBANG — bila tidak, cek saldo awal
4. Akhir tahun → [Tutup Buku](22-tutup-buku-tahunan.md)

---

Berikutnya: [Bagian 22 — Tutup Buku Tahunan](22-tutup-buku-tahunan.md).
