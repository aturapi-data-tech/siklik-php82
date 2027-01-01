# Tutorial SIKLIK — Ceklis Data Sebelum Operasional

> Untuk admin klinik. Halaman ini merangkum **data yang wajib dilengkapi petugas** sebelum siklik dipakai
> melayani pasien. Aplikasinya sudah siap. Yang menentukan lancar atau tidaknya adalah **kelengkapan isi master**.
>
> Cara pakai: kerjakan dari atas ke bawah, centang yang sudah. Detail tiap kolom ada di bagian tutorial yang ditautkan.

Kenapa penting? Kebanyakan kolom di bawah ini **tidak menghentikan pelayanan** kalau kosong. Pasien tetap
bisa didaftar, diperiksa, dan membayar. Masalahnya baru muncul belakangan: **kiriman ke BPJS/SATUSEHAT
ditolak**, atau **laporan keuangan tidak masuk akal**. Lebih murah melengkapinya sekarang.

---

## 1. Setup sistem — [Bagian 1](01-setup-dan-master.md)

- [ ] **Identitas Klinik** lengkap: nama, alamat, telepon (muncul di semua cetakan)
- [ ] **Pengaturan Integrasi**: PCare, Sisrute, Antrean, SATUSEHAT terisi kredensial **produksi**; Mindray "Tersambung"
- [ ] **BPJS Antrean FKTP — WS masuk** (untuk Mobile JKN): Username yang tidak mudah ditebak, Password, dan
      **JWT secret** (tombol **Buat acak** → Simpan). Selama JWT secret kosong, Mobile JKN tidak bisa mendaftar ke klinik
- [ ] **Role Control** dicentang sesuai tugas tiap profesi
- [ ] Setiap petugas punya **akun user** + role. User kasir dipetakan ke **Master Kasir**

## 2. Poli & Dokter — [Bagian 5](05-dokter-poli-pasien.md)

- [ ] Setiap poli: **Kode Poli BPJS** dan **UUID** (Location SATUSEHAT)
- [ ] Setiap dokter aktif: **Kode Dokter BPJS**. Tanpa ini, pasien BPJS ditolak dengan pesan *"dokter tidak valid"*.
      Cara cepat: tombol **Sync BPJS** di Master Dokter, lalu periksa satu per satu
- [ ] Setiap dokter aktif: **UUID** (Practitioner SATUSEHAT) & **NIK**
- [ ] **ID Dokter = Kode User** akun dokter itu, supaya TTD, EMR, dan surat terhubung ke dokter yang benar
- [ ] **Tarif Poli** setiap dokter benar, karena tarif ini otomatis masuk tagihan setiap kunjungan
- [ ] **Jadwal dokter** di **Master → Jadwal Mingguan**: hari, jam mulai–selesai, kuota. Tanpa jadwal, pasien tidak
      bisa memilih dokter di Mobile JKN dan Checkin booking ditolak

Cara mengecek: buka **Master Dokter**, lihat kolom Kode BPJS / UUID yang masih kosong.

## 3. Obat & barang — [Bagian 3](03-master-produk-apotek.md)

- [ ] **Kode KFA** untuk obat. Mulai dari obat yang paling sering diresepkan. Obat tanpa KFA **tidak ikut** terkirim ke SATUSEHAT.
      Cara mengecek: di Master Produk, produk tanpa KFA bertanda oranye **"KFA belum diisi"**
- [ ] **Harga Jual ≥ HPP** untuk semua produk aktif (bandingkan kolom HPP vs JUAL di daftar)
- [ ] **Satuan** = satuan terkecil yang diserahkan ke pasien; HPP & harga jual per satuan itu
- [ ] **Limit Stok** untuk obat penting, supaya kartu stok memberi tanda saat hampir habis
- [ ] Produk yang tidak dijual lagi → **Nonaktif** (jangan dihapus)

## 4. Stok awal

- [ ] Lakukan **stock opname** (hitung fisik) untuk semua obat di **Gudang → Kartu Stock → Stock Opname**,
      sehingga saldo di siklik sama dengan isi rak
- [ ] **Saldo awal stok tahun berjalan** sesuai: Keuangan → Tutup Buku Tahunan → tab Stok, tahun lalu. Tidak ada produk
      yang **saldo akhirnya minus** — kalau ada, betulkan penerimaannya atau opname dulu, lalu **Proses** (satu kali untuk semua bagian; [Bagian 22](22-tutup-buku-tahunan.md))
- [ ] Tidak ada **kunjungan RJ menggantung** (peringatan kuning di Kasir) — obatnya belum mengurangi stok ([Bagian 10](10-kasir.md#1-antrian-kasir))
- [ ] Pastikan **tidak ada stok minus**. Stok minus terjadi bila obat keluar tanpa pernah dicatat masuk,
      dan membuat nilai persediaan serta HPP di laporan keuangan salah. Perbaiki lewat stock opname

## 5. Laboratorium — [Bagian 2](02-master-laboratorium.md)

- [ ] **Kode LOINC** untuk setiap pemeriksaan yang hasilnya dilaporkan ke SATUSEHAT
- [ ] **Kode Analyzer** sama persis dengan kode di alat Mindray (untuk pemeriksaan yang hasilnya dari alat)
- [ ] Nilai rujukan setiap pemeriksaan sesuai jenisnya (Kuantitatif / Kualitatif / Semikuantitatif)
- [ ] Paket: tarif di **paket induk**, anggotanya **0**
- [ ] Kolom **Status Aktif/Non Aktif** di Master Lab saat ini **belum berpengaruh**. Abaikan saja, tidak perlu dirapikan

## 6. Akuntansi — [Bagian 4](04-master-akuntansi.md)

- [ ] **Konf. Akun Trx** lengkap & benar (penjualan, piutang, persediaan, hutang, HPP, laba)
- [ ] Setiap **Cara Bayar** aktif menunjuk ke **akun kas**. Buat akun & cara bayar untuk rekening bank/QRIS bila dipakai
- [ ] **TUCICO**: pengeluaran → akun **beban**. **Setoran/pemindahan uang** → akun **kas tujuan** (mis. Kas Besar),
      bukan pendapatan
- [ ] **Saldo awal kas/bank** tahun berjalan diisi (Keuangan → Saldo Kas → edit saldo awal), supaya saldo kas sama dengan uang sebenarnya.
      Akhir tahun, **Keuangan → Tutup Buku Tahunan** membawa saldo akun, stok, dan hutang PBF ke tahun berikutnya
- [ ] Cek **Laporan Neraca**: Aktiva = Hutang + Ekuitas + Laba

## 6b. Supplier, hutang & uang muka — [Bagian 18](18-penerimaan-barang.md) · [Bagian 19](19-hutang-dan-uang-muka.md)

- [ ] **Master Supplier** lengkap (nama, telepon, alamat). Supplier yang tidak dipakai lagi → nonaktif
- [ ] **Hutang lama** ke supplier sudah tercatat: sisa hutang di **Pembayaran Hutang** per supplier sama dengan
      tagihan/kartu hutang dari supplier
- [ ] **Uang muka (DP)** yang sudah disetor sebelum memakai siklik dicatat lewat **Kartu DP Supplier → Opname**
      (Admin), supaya saldo DP sama dengan catatan supplier. Jangan lewat Topup, karena Topup mengurangi kas sekarang
- [ ] **Konf. Akun Trx** punya **UANG MUKA PEMBELIAN → 1153** (dibuat skrip DDL DP supplier)
- [ ] Setiap faktur obat diisi **Batch & ED** sesuai kemasan
- [ ] **Master Produk Non-Medis** berisi barang ATK & kebersihan yang dipakai, lalu stok awalnya dicatat lewat
      **Kartu Stock — Non-Medis → Stock Opname** (isi jumlah fisik di rak) — [Bagian 18 §4](18-penerimaan-barang.md#4-barang-non-medis-atk-kebersihan)
- [ ] **Master Ruangan** berisi ruangan yang mengambil barang (poli & non-poli: IPS, TU, Lab) — tujuan **Pengeluaran Barang Non-Medis**

## 7. Pasien — [Bagian 5](05-dokter-poli-pasien.md)

Pasien lama tidak perlu dilengkapi sekaligus. Lengkapi **saat pasien datang berkunjung**:

- [ ] Data sosial **diganti dari nilai bawaan** (jenis kelamin, agama, pendidikan, pekerjaan)
- [ ] **NIK 16 digit** dan desa dipilih lewat **Cari Desa**
- [ ] Pasien BPJS: **ID BPJS**, lalu **Cek BPJS**
- [ ] Sebelum data kunjungan dikirim ke SATUSEHAT: tekan **UUID Pasien**

---

Setelah semua tercentang, klinik siap melayani dengan siklik. Untuk alur pelayanan sehari-hari, lanjut ke
[Bagian 6 — Pendaftaran Rawat Jalan](06-pendaftaran-rawat-jalan.md).
