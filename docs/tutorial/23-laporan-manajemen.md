# Tutorial SIKLIK — Bagian 23: Laporan Kunjungan & Pendapatan

> Untuk pimpinan / manajemen. Gambar dari data dev lokal 2 Des 2026.
>
> Sebelumnya: [Bagian 22 — Tutup Buku Tahunan](22-tutup-buku-tahunan.md).

Dua laporan ringkas di menu **Laporan**, masing-masing dengan pilihan **Tahunan** (satu tahun, dirinci per bulan) atau
**Multi-Tahun** (rentang tahun, dirinci per tahun).

---

## 1. Laporan Kunjungan RJ

Ringkasan di atas: total kunjungan, pasien unik, BPJS vs UMUM, pasien baru vs lama. Tabel per bulan memecahnya per
status: **Selesai** (sudah dibayar), **Batal**, dan **Antrian** (masih tertunda — lihat peringatan di
[Kasir](10-kasir.md#1-antrian-kasir)).

![Laporan kunjungan RJ](img/201-laporan-kunjungan.jpg)

---

## 2. Pendapatan Klinik

Total pendapatan **RJ BPJS**, **RJ UMUM**, dan **Apotek (penjualan bebas)**, dengan grafik tren per bulan. Hanya kunjungan
yang **sudah selesai di kasir** yang dihitung.

![Pendapatan klinik](img/202-pendapatan-klinik.jpg)

> Angka ini adalah **tagihan pelayanan**, bukan uang yang sudah diterima. Uang yang benar-benar masuk kas dilihat di
> **Saldo Kas → Riwayat** ([Bagian 16](16-saldo-arus-kas.md)); laba/rugi di [Bagian 21](21-laporan-keuangan.md).

---

## 3. Ringkas

1. **Laporan Kunjungan RJ**: jumlah & jenis pasien per bulan, termasuk yang masih Antrian
2. **Pendapatan Klinik**: tagihan per jenis pasien + tren
3. Untuk uang masuk sebenarnya → Saldo Kas; untung/rugi → Laba Rugi
