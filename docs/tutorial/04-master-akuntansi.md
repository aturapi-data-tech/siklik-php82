# Tutorial SIKLIK — Bagian 4: Master Akuntansi

> Untuk admin keuangan. Contoh memakai data asli klinik, dipraktikkan di siklik dev lokal 2 Des 2026.
> Form hanya dibuka lalu dibatalkan, jadi tidak ada data yang diubah.
>
> Sebelumnya: [Bagian 3 — Master Produk Apotek](03-master-produk-apotek.md).

Kabar baiknya: **petugas tidak pernah menulis jurnal sendiri.** Setiap kali kasir menerima uang, apotek
menjual obat, atau gudang menerima barang, siklik **otomatis** mencatatnya ke akun-akun keuangan.
Master Akuntansi hanya memberi tahu siklik: *"transaksi jenis ini masuk ke akun yang mana?"*

Karena otomatis, **salah pilih akun tidak memunculkan pesan error**. Yang muncul justru angka
Laba Rugi atau Neraca yang aneh. Jadi bagian ini memang perlu dibaca pelan-pelan.

---

## 1. Gambaran besar: 5 master, 1 tujuan

```
Group Akun ──► Akun ──┬──► Konf. Akun Trx   (akun untuk penjualan, piutang, persediaan, hutang, HPP, …)
                      ├──► Cara Bayar       (uang pasien masuk ke kas yang mana)
                      └──► TUCICO           (uang keluar/masuk di luar transaksi: listrik, gaji, setoran)
                                   │
                                   ▼
             Buku Besar · Saldo Kas · Laba Rugi · Neraca  (dihitung otomatis)
```

Urutan mengisi: **Group Akun → Akun → Konf. Akun Trx → Cara Bayar → TUCICO**.

---

## 2. Group Akun: 5 "laci" besar

![Group Akun](img/32-akun-group.jpg)

Semua akun masuk ke salah satu laci ini. Klinik sudah punya 5, dan **biasanya tidak perlu ditambah**:

| ID | Group | Debit/Kredit | Laporan | Isinya, dalam bahasa sederhana |
|---|---|---|---|---|
| 1 | AKTIVA | Debit | Neraca | Yang **dimiliki**: kas, piutang, persediaan obat |
| 2 | HUTANG | Kredit | Neraca | Yang **harus dibayar**: hutang ke PBF/supplier |
| 3 | EKUITAS | Kredit | Neraca | Modal pemilik & laba yang ditahan |
| 4 | PENDAPATAN | Kredit | Laba-Rugi | Uang yang **didapat** dari pelayanan & penjualan |
| 5 | BEBAN | Debit | Laba-Rugi | Uang yang **dipakai**: gaji, listrik, HPP, sewa |

- **Tipe Laporan** N = muncul di **Neraca**, L = muncul di **Laba Rugi**. *(N/L bukan "aktif/nonaktif".)*
- **Debit/Kredit** = sisi bertambahnya. Kas bertambah di debit, pendapatan bertambah di kredit.
  Ikuti saja tabel di atas.

---

## 3. Akun: daftar pos keuangan

![Daftar akun](img/33-akun-daftar.jpg)

![Form akun kas](img/34-akun-kas-form.jpg)

| Kolom | Isi | Maksudnya |
|---|---|---|
| **ID** | Nomor akun, mis. `1112` | Awali dengan nomor group-nya (1xxx Aktiva, 2xxx Hutang, 4xxx Pendapatan, 5xxx Beban), supaya mudah dibaca |
| **Deskripsi** | mis. `KAS KLINIK` | Nama yang tampil di laporan |
| **Group Akun** | Pilih salah satu dari 5 laci | Menentukan akun ini masuk Neraca atau Laba Rugi |
| **Debit/Kredit** | Samakan dengan group-nya | Akun Aktiva/Beban → D, Hutang/Ekuitas/Pendapatan → K |
| **Tipe Akun** | Akun Biasa / **Akun Kas** | **Akun Kas** = tempat menyimpan uang (laci kasir, brankas, **rekening bank**). Hanya akun kas yang muncul di Saldo Kas dan bisa dipilih di Cara Bayar |
| Status | Aktif / Non-aktif | Non-aktif = tidak bisa dipilih lagi |

> 💡 Punya rekening bank untuk transfer pasien? Buat akun misalnya `1121 BANK BRI`, group AKTIVA, D,
> **Tipe: Akun Kas**. Setelah itu akun ini bisa dipakai di Cara Bayar "TRANSFER BRI".

---

## 4. Konf. Akun Trx: "transaksi ini dicatat ke mana"

Inilah master **paling penting**. Isinya hanya 11 baris, dan setiap baris menjawab satu pertanyaan.

![Konfigurasi akun transaksi](img/30-akun-konf-daftar.jpg)

| Conf | Nama | Akun saat ini | Dipakai ketika… |
|---|---|---|---|
| **1** | PENJUALAN | 4101 Penjualan | Pasien ditagih (jasa dokter, obat, lab, admin) & apotek menjual. **Ini pendapatan klinik** |
| **2** | PEMBELIAN | 1141 Persediaan Barang | Gudang menerima obat dari PBF, sehingga persediaan bertambah |
| **5** | BEBAN DISKON PENJUALAN | 5102 | Kasir/apotek memberi diskon |
| **6** | DISKON PEMBELIAN | 1141 Persediaan | Dapat potongan dari PBF, sehingga nilai persediaan berkurang |
| **7** | PIUTANG PENJUALAN | 1131 Piutang Dagang | Tagihan pasien **sebelum dibayar**. Begitu dibayar di kasir, piutang ini ditutup |
| **8** | HUTANG | 2101 Utang Dagang | Barang diterima tapi belum dibayar ke PBF/supplier |
| **9** | HPP | 5101 Harga Pokok Penjualan | Nilai obat yang terjual (modal obat), dihitung otomatis tiap tahun |
| **10** | LABA BERJALAN | 3002 | Laba tahun berjalan di Neraca |
| 11 | AKUMULASI LABA | 3004 | Laba tahun-tahun sebelumnya |
| **12** | PEMBELIAN MATERAI | 5226 | Biaya materai di faktur PBF |
| **13** | PEMBELIAN PPN | 5225 | PPN di faktur PBF |

![Ubah konfigurasi](img/31-akun-konf-ubah.jpg)

**Cara pakai:** biasanya cukup **Edit**, lalu ganti **Akun** lewat tombol *Ubah*. Jangan mengubah CONF ID-nya.

> ⚠️ **Jangan menghapus baris yang sudah ada.** siklik sekarang **menolak** penghapusan baris yang
> dipakai laporan (1, 2, 5–10, 12, 13). Tanpa baris itu, satu sisi jurnal hilang dan Neraca tidak seimbang.

> ⚠️ **Mengganti akun berlaku juga untuk transaksi lama** (kecuali tahun yang sudah **Tutup Buku**),
> karena laporan dihitung ulang dari transaksi setiap kali dibuka. Ganti akun hanya bila memang salah
> sejak awal, dan beri tahu bagian keuangan.

Contoh alur satu pasien yang membayar Rp100.000 tunai:

| Kejadian | Debit | Kredit |
|---|---|---|
| Tagihan dibuat (jasa + obat) | 1131 Piutang (conf 7) | 4101 Penjualan (conf 1) |
| Pasien membayar di kasir | 1112 Kas Klinik (**Cara Bayar**) | 1131 Piutang (conf 7) |

Hasil akhirnya: kas bertambah Rp100.000, pendapatan bertambah Rp100.000, dan piutang kembali nol.

---

## 5. Cara Bayar: uang pasien masuk ke kas yang mana

![Cara bayar](img/35-cara-bayar.jpg)

| Kolom | Isi | Maksudnya |
|---|---|---|
| **ID** | Huruf/angka singkat, mis. `C` | Tidak bisa diganti setelah disimpan |
| **Deskripsi** | mis. `KAS KLINIK`, `TRANSFER BRI`, `QRIS` | Pilihan yang dilihat kasir |
| **Status** | Aktif / Non-aktif | Hanya yang **Aktif** muncul di kasir |
| **Akun (mapping)** | Pilih **akun kas** | Ke akun inilah uang pembayaran dicatat. **Wajib diisi**, karena tanpa akun pembayaran tidak masuk jurnal |

Saat ini hanya **C — KAS KLINIK** yang aktif. Kalau klinik menerima transfer atau QRIS, buat cara bayar
baru yang menunjuk ke akun bank (akun bertipe Kas). Dengan begitu Saldo Kas tiap rekening bisa dicocokkan dengan mutasi bank.

---

## 6. TUCICO: uang masuk/keluar di luar pelayanan

![TUCICO](img/36-tucico.jpg)

TUCICO (*Transit Cash In / Cash Out*) adalah **daftar alasan** uang keluar atau masuk yang bukan dari pasien.
Contohnya bayar listrik, gaji, beli ATK, atau setoran. Daftar ini dipakai di menu **Keuangan → Pengeluaran Kas TU / Penerimaan Kas TU**.

| Kolom | Isi | Maksudnya |
|---|---|---|
| **ID** | mis. `D` | Kode singkat |
| **Deskripsi** | mis. `BAYAR LISTRIK` | Pilihan yang dilihat petugas |
| **Kategori** | **CO** (uang keluar) / **CI** (uang masuk) | Menentukan muncul di menu Pengeluaran atau Penerimaan |
| **Akun** | Akun **lawan** dari kas | Untuk pengeluaran biasanya akun **BEBAN** (Biaya Listrik, Gaji, …) |
| Status | Aktif / Non-aktif | |

Cara berpikirnya: *"uang ini keluar untuk apa?"* → pilih akun bebannya.
Kas yang berkurang dipilih petugas di layar transaksi (lewat Cara Bayar).

> 🔁 **Memindah uang antar kas** (mis. setoran dari Kas Klinik ke Kas Besar/bank) **bukan** pendapatan
> dan **bukan** beban. Akunnya harus **akun kas tujuannya**. Contoh yang sudah benar: `K — TRF UANG KE LAB → 1114 KAS LAB`, `I — SETORAN PAGI` dan `I2 — SETORAN SORE → 1111 KAS BESAR`.

---

## 7. Cek cepat sebelum laporan keuangan dipakai

- [ ] 5 Group Akun benar: N/L dan D/K sesuai tabel di bagian 2
- [ ] Setiap rekening bank/QRIS punya akun bertipe **Akun Kas**
- [ ] Konf. Akun Trx lengkap: conf 1, 2, 5–13 terisi akun yang tepat
- [ ] Setiap Cara Bayar aktif punya akun kas
- [ ] TUCICO pengeluaran → akun beban; pemindahan uang → akun kas tujuan
- [ ] Buka **Keuangan → Laporan Neraca**: Aktiva = Hutang + Ekuitas + Laba. Kalau tidak sama, cek lagi bagian 4

---

Berikutnya: [Bagian 5 — Poli, Dokter & Pasien](05-dokter-poli-pasien.md)
