# Tutorial SIKLIK — Bagian 17: Kartu Stock

> Untuk petugas gudang / apoteker. Gambar dibuat di siklik dev lokal 2 Des 2026. Stock opname **tidak** dijalankan
> pada gambar (menyimpannya mengubah stok sungguhan).
>
> Sebelumnya: [Bagian 16 — Saldo Kas & Arus Kas](16-saldo-arus-kas.md). Konsep stok masuk/keluar: [Alur Stok](00-cara-kerja-emr.md#alur-stok-kas-backoffice). Master obat & stok minimum:
> [Bagian 3](03-master-produk-apotek.md).

Kartu stock menjawab: **berapa sisa stok sebuah barang, dan ke mana saja keluarnya?** Rumusnya:

> **saldo awal tahun + masuk − keluar = saldo akhir**

| Menu | Untuk |
|---|---|
| **Gudang → Kartu Stock** | Obat & bahan medis |
| **Gudang → Kartu Stock Non Medis** | Barang non-medis (ATK, kebersihan, …) — cara pakainya sama |

---

## 1. Memilih barang

Pilih **Tahun**, lalu ketik kode/nama barang di **Cari Produk**. Daftar kiri menampilkan saldo tahun itu; tanda ⚠
merah = **di bawah stok minimum** (diatur di master obat).

![Daftar obat](img/170-kartu-stock-daftar.jpg)

Klik barangnya → panel tengah dan kanan terisi.

---

## 2. History mutasi

Panel tengah = semua mutasi tahun itu, **terbaru di atas**, saldo awal tahun di baris paling bawah:

| Kolom | Isi |
|---|---|
| **Transaksi** | Tanggal-jam, jenis (Rawat Jalan, Obat Bebas, Beli PBF, Opname), dan nomornya |
| **Masuk / Keluar** | Jumlah bertambah / berkurang |
| **Saldo** | Sisa stok setelah transaksi itu |

![Mutasi stock](img/171-kartu-stock-mutasi.jpg)

Contoh: baris teratas **Rawat Jalan 24002** — resep pasien di [Bagian 9](09-apotek.md) mengeluarkan 10 tablet
Parasetamol, sisa 9. Nomor di keterangan = nomor transaksinya (RJ, nota apotek, penerimaan PBF), jadi bisa dilacak ke
menu asalnya.

---

## 3. Data obat & saldo

Panel kanan: data master (kode, satuan, rak, stok minimum, harga jual) dan **Saldo Stock** tahun itu — saldo awal,
total masuk, total keluar, **saldo akhir**. Saldo di bawah minimum diberi peringatan merah: saatnya memesan ke PBF.

---

## 4. Stock opname

Di bawah saldo ada **Stock Opname** untuk menyamakan stok di siklik dengan hasil hitung fisik:

1. Hitung barang di rak/gudang.
2. Geser **Edit Terkunci** → terbuka.
3. Isi **Stock Fisik (hasil hitung)** → **Simpan Opname** → konfirmasi.
4. **Selisih** (fisik − saldo siklik) dicatat sebagai mutasi **SO** di history. Saldo awal tahun tidak diubah.

![Saldo & stock opname](img/172-kartu-stock-opname.jpg)

> Opname hanya bisa untuk **tahun berjalan**. Lakukan rutin (mis. tiap akhir bulan) — stok yang tidak pernah diopname
> membuat HPP dan laporan laba rugi tidak akurat.

---

## 5. Ringkas

1. **Gudang → Kartu Stock** (atau Non Medis) → pilih tahun → cari barang → klik
2. Tengah: mutasi masuk/keluar dengan saldo berjalan; kanan: saldo akhir & peringatan stok minimum
3. Stok fisik beda → **Stock Opname**: buka kunci → isi hasil hitung → simpan (selisih tercatat SO)

---

Berikutnya: [Bagian 18 — Penerimaan Barang dari Supplier](18-penerimaan-barang.md).
