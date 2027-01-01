# Jurnal keuangan: baca langsung tabel transaksi (tanpa view)

**Keputusan 11 Sep 2026** (mengikuti sirus-php82, 9 Sep 2026). Laporan keuangan web — Buku Besar,
Cek Saldo Kas, Laba Rugi, Neraca — membaca jurnal LANGSUNG dari tabel transaksi lewat
`App\Support\Keuangan\Jurnal`, bukan lewat view `SKVIEW_ACCOUNTS` → `SKVIEW_ACCOUNTS_LABARUGI` →
`SKVIEW_ACCOUNTS_NERACA`. View-view itu kini hanya untuk form Oracle 6i.

## Kenapa

- Oracle siklik 10.2.0.1 sama dengan lokal sirus: view `UNION ALL` + subquery skalar memberi hasil
  **tidak stabil** (agregat berubah tergantung bentuk query). Query per cabang yang dibangun `Jurnal`
  konsisten di semua bentuk query dan sama dengan penjumlahan baris di PHP.
- Predikat tanggal di atas view tidak sargable; `Jurnal` menanam predikat di TIAP cabang, dan cabang
  ber-akun konfigurasi yang tidak diminta tidak dikirim ke Oracle sama sekali.
- Dengan select langsung, selisih yang tersisa terhadap form 6i pasti DATA (saldo awal, stock opname).

## Komponen

| Berkas | Peran |
|---|---|
| `app/Support/Keuangan/JurnalCabang.php` | **Sumber kebenaran** 56 cabang jurnal (28 pasang cermin): 46 diturunkan mekanis 11 Sep 2026 dari DDL `SKVIEW_ACCOUNTS`, +10 cabang `'sumber' => 'WEB'` (BAYAR NON MEDIS 1 Des 2026; uang muka/DP supplier 2 Des 2026) yang tak ada di view; dirawat di PHP. Cabang baru berpasangan di akhir daftar (lihat Menambah / mengubah tabel transaksi). Bentuk: `label, akun, akunLawan, tanggal, debit, kredit, from, where`; akun konfigurasi ditulis `conf:7` dst. (skacc_confacctxns), akun kas `b.acc_id` |
| `app/Support/Keuangan/Jurnal.php` | Satu pembuat SQL (`sqlCabang`: satu cabang = satu SELECT, tanpa UNION) untuk semua pemakai: `baris($acc, $sisi, $dari, $sampai)` → Collection berkolom `txn_name, txn_acc, txn_acc_k, shift('1'), txn_date, txn_d, txn_k`, urut tanggal, termasuk baris semu HPP; `arusPerAkun([...], $dari, $sampai)` / `arusPerAkunPerCabang()` → `[acc_id => [debit, kredit]]`; `barisCabang($cabang, …)` semua akun satu cabang tanpa HPP, untuk API SIKEU; `saldoAwalPerAkun()`; `namaAkun()`; `akunKonfigurasiId('7')` |
| `app/Support/Keuangan/MutasiStok.php` | Mutasi stok bersih per produk dari tabel transaksi langsung (RCV/SLS/RJ/SO; non-medis RCV/SO), rumus view `SKVIEW_IOSTOCKWHS[NON]`, tiap cabang query terpisah dijumlah di PHP (tanpa UNION ALL). Dipakai HPP & Tutup Buku Stok (2 Des 2026) |
| `app/Support/Keuangan/Hpp.php` | **Tidak dipakai Laba Rugi & Neraca sejak 2 Des 2026** (keputusan user: HPP tidak diproses di menu keuangan sampai stock opname rutin; Laba Rugi hanya override manual). Masih dipakai baris semu jurnal 1 Des (Buku Besar) & tutup buku akun. HPP tahunan = saldo awal persediaan + arus persediaan − Σ hpp_product × stok akhir (rumus `SKVIEW_SALDOAKHIRSTOCKS`, mutasi via `MutasiStok`), padanan `SKVIEW_HPPES`; ditambahkan `Jurnal` di PHP sebagai baris semu (`Hpp::barisSemu`) tanggal 1 Desember (akun HPP conf 9 debit, persediaan conf 2 kredit) |
| `app/Support/Keuangan/SaldoKas.php` | Rumus 6i `hitung_saldo_tanggal` (saldo awal tahun + arus) di atas `Jurnal`; shift tidak berpengaruh (siklik tanpa shift di jurnal, `SKTXN_SHIFTCTLS` kosong) |
| `app/Support/Keuangan/TutupBuku{Akun,Stok,Supplier}.php` + `TutupBukuTahunan.php` | Tutup buku tahunan: rumus per buku + satu aksi Proses/Batal untuk semuanya (menu Keuangan → Tutup Buku Tahunan, `/keuangan/tutup-buku`, hak `keuangan.tutup-buku.{lihat,ubah}`) — lihat bagian Tutup Buku |
| `config/keuangan.php` | `akun_hutang_non_medis` (env `KEUANGAN_AKUN_HUTANG_NON_MEDIS`) untuk cabang BAYAR NON MEDIS |
| `php artisan siklik:verif-jurnal` | Pembanding Jurnal vs view per akun tingkat baris untuk rentang pendek; jalankan setiap kali katalog berubah dan sebelum deploy ke DB lain |

## Peta cabang (ringkas)

| Kelompok | Sumber | Akun ↔ lawan |
|---|---|---|
| BAYAR APOTEK / BAYAR RJ (cash in) | `SKTXN_CASHINHDRS`, `SKTXN_RJCASHINS` × `SKACC_CARABAYARS` | kas `b.acc_id` ↔ piutang conf:7. Label RJ sejak 1 Des 2026: `BAYAR RJ (NAMA / no RM / no RJ)` dari `sktxn_rjhdrs`+`skmst_pasiens` (bukan `rjc_desc`) |
| SLS TRANSAKSI, SLS DISKON ITEM/TOTAL | `SKTXN_SLSHDRS` (Σ dtl) | penjualan conf:1 / diskon conf:5 ↔ piutang conf:7 |
| BAYAR RCV (cash out) | `SKTXN_CASHOUTHDRS` × `SKACC_CARABAYARS` | kas `b.acc_id` ↔ hutang conf:8 |
| RCV TRANSAKSI, DISKON ITEM/TOTAL, MATERAI, PPN | `SKTXN_RCVHDRS` (Σ dtl), `SKVIEW_RCVHDRS` (PPN) | persediaan conf:2 / diskon conf:6 / materai conf:12 / PPN conf:13 ↔ hutang conf:8 |
| CASH IN / CASH OUT TU | `SKTXN_TUCASHINS/OUTS` × `SKACC_TUCICOS` / `SKACC_CARABAYARS` | akun kas ↔ akun tucico |
| RJ JD/OBAT/JK/LAB/JM/RAD/LAIN/RJ ADMIN/RS ADMIN, RJ DISKON | `SKTXN_RJHDRS` (Σ rincian per rj_no) | penjualan conf:1 / diskon conf:5 ↔ piutang conf:7 |
| HPP (semu, 1 Des) | `Hpp::nilai(tahun)` | HPP conf:9 ↔ persediaan conf:2 |
| BAYAR NON MEDIS (WEB, 1 Des 2026) | `SKTXN_CASHOUTHDRNONS` × `SKACC_CARABAYARS` | kas `b.acc_id` K ↔ hutang non-medis `conf:HUTANG_NON_MEDIS` D (baris conf_id itu bila ada → `config('keuangan.akun_hutang_non_medis')` → akun conf 8 HUTANG 2101). Tak ada di view → Saldo Kas web ≠ form 6i sebesar bayar non-medis. Penerimaan non-medis BELUM dijurnal (tak ada akun persediaan non-medis), jadi akun hutang hanya menerima debit. |
| BAYAR PBF TOPUP / BAYAR NON MEDIS TOPUP (WEB, 2 Des 2026) | `SKTXN_CASHOUTHDRS[NONS]` (`cashout_value_topup > 0`) | uang muka `conf:14` (1153) K ↔ hutang D — kas tidak berubah. Baris bayar-dari-DP (`cashout_value` NULL) dikecualikan dari BAYAR RCV CASH OUT supaya tak muncul baris 0 di arus kas |
| BAYAR DIMUKA PBF / BAYAR DIMUKA NON MEDIS (WEB, 2 Des 2026) | `SKTXN_CASHOUTHDRTOPUPS[NONS]` × `SKACC_CARABAYARS` | kas `b.acc_id` K ↔ uang muka `conf:14` (1153) D. Saldo DP per supplier: `App\Support\Keuangan\SaldoDpSupplier` (opname DP tidak dijurnal) |

Asimetri warisan view yang **dipertahankan apa adanya** (tinjau bila ingin diseragamkan): cabang cermin
kedua RCV DISKON TOTAL / MATERAI / PPN memfilter nilai `> 0` sedangkan cabang pertama tidak; BAYAR
(cash in/out) tidak memfilter status dokumen; kedua cabang SLS DISKON ITEM berlabel sama.

## Pemakai (halaman web, sejak 11 Sep 2026)

| Halaman | Cara pakai |
|---|---|
| Buku Besar | `Jurnal::baris($acc, SISI_ACC, …)`; saldo awal periode = `saldoAwalPerAkun` + `arusPerAkun` 1 Jan s/d H-1; nama lawan `namaAkun()`; paginasi PHP; rekap per jenis dari 2 kata pertama `txn_name`; banner HPP bila periode memuat 1 Des & akun conf 9/2 |
| Cek Saldo Kas + Edit Saldo Awal + History | `SaldoKas::hitung`, `arusTahun` (back-calc), `SaldoKas::baris()` sisi 6i + saldo berjalan; cetak history PDF (detail ≤ 400 baris, di atasnya rekap harian — DomPDF kehabisan memori); pemilih shift tersembunyi selama `daftarShift()` kosong |
| Laba Rugi | template datar L1: DTLS → TEMACCOUNTES; nilai `arusPerAkun` bulan & YTD (2 pemindaian); tanda = `dk_status` grup; pos HPP dikenali dari akun conf 9 → `Hpp::nilai(tahun)` + rincian + **override manual** (state komponen); bila `Hpp::wajar()` false HPP dianggap 0 + badge merah |
| Neraca | grup akun master 1/2/3 + semua akun aktif; saldo = `saldoAwalPerAkun` + `arusPerAkun` YTD; Laba (Rugi) Tahun Berjalan = Σ(K − D) arus gra 4/5 YTD (memuat cabang semu HPP bila 1 Des ≤ cutoff); toggle estimasi HPP menjurnal dua sisi (laba −HPP, persediaan −HPP) agar tetap seimbang |

Jebakan yang sudah dibayar: oci8 mem-bind semua placeholder sebagai VARCHAR2; `akunLawan` kas TU berupa subquery, tidak boleh di `GROUP BY`
(ORA-22818), jadi akun sisi K di `SaldoKas` dijumlah di PHP;
`skacc_temlabarugineracahdrs.temp_status` terbalik di data (L1 = 'N') → filter `temp_id` langsung; pos HPP di template ber-gra 4
(K) padahal beban → dikenali data-driven. Backlog: `Jurnal::arusPerAkunPerBulan`, `Hpp::nilaiBulan`; beban template L1 nol sepanjang 2026 di dev = belum ada transaksi kas TU, bukan cabang hilang.

## Konvensi sisi

Baris `txn_acc = akun` adalah baris MILIK akun itu (`txn_d`/`txn_k` = debit/kredit akun itu sendiri);
baris `txn_acc_k = akun` adalah baris cermin milik akun lawan. Buku Besar memakai `SISI_ACC` untuk akun
D maupun K. `SaldoKas::sisi('K')` meniru 6i (baca `txn_acc_k`) — halaman Cek Saldo Kas hanya memuat akun
kas (D) sehingga belum berdampak.

## Menambah / mengubah tabel transaksi

Satu tempat untuk SIKLIK dan SIKEU: `JurnalCabang.php`.

1. Tambah **sepasang** cabang cermin (akun ↔ lawan, debit ↔ kredit) berurutan di akhir daftar. Cabang yang tidak ada di
   view 6i diberi `'sumber' => 'WEB'`. Semua halaman di tabel Pemakai dan API SIKEU langsung ikut.
2. Jalankan `tests/Unit/Properti/JurnalCabangTest.php` dan `tests/Unit/JurnalTest.php` (tanpa DB): kolom lengkap, kunci
   tidak kembar, tiap cabang berpasangan, satu SELECT per cabang.
3. Jalankan `php artisan siklik:verif-jurnal --dari=… --sampai=…` dan `php artisan siklik:cek-invarian`. Ubah view di DB
   hanya bila form 6i masih memerlukannya.
4. SIKEU melihat cabang baru atau `kunci` yang berganti di `/api/sikeu/cabang`. Kenali cabang dari `kunci`, bukan nomor
   urutnya; periode yang sudah ditarik perlu ditarik ulang.

Stok dan hutang supplier di tutup buku bukan jurnal: rumusnya di `TutupBukuStok` / `TutupBukuSupplier`.

## Aturan

- **Jangan** join tabel lain di query jurnal; nama akun lewat `Jurnal::namaAkun`.
- Laporan ber-template pakai `Jurnal::arusPerAkun` (satu pemindaian per rentang), bukan `baris` per akun.
- HPP bergantung stock opname & saldo awal persediaan; angka tahun berjalan bisa menyimpang jauh
  (2026 lokal: −38,9 M). Halaman Laba Rugi menyediakan override manual; ini masalah DATA, bukan rumus.
- Setelah katalog atau rumus berubah: perbarui tabel peta cabang di atas.

## Hasil verifikasi 11 Sep 2026 (Oracle dev, Agustus 2026)

10 akun (5 kas, penjualan 4101, piutang 1131, hutang 2101, persediaan 1141, diskon 5102): jumlah baris,
Σ debit, Σ kredit **identik** dengan `SKVIEW_ACCOUNTS`; HPP 2025 = 106.752.391 sama dengan `SKVIEW_HPPES`;
`arusPerAkun` 10 akun YTD 0,33 detik.

### PERHATIAN: jangan gabungkan cabang dengan UNION ALL (wrong result Oracle 10.2.0.1, dibuktikan di siklik 1 Des 2026)

UNION ALL semua cabang untuk SEMUA akun lalu group by `txn_acc` memberi angka salah: Agustus 2026 akun 1131 kredit
26.968.304 (benar 6.731.504 — cabang `RJ OBAT PIUTANG TRANSAKSI` yang kreditnya literal 0 keluar 20,2 jt);
Juli 2026 28.378.800 vs 6.195.600; 2025 151.293.471 vs 34.853.471. Akibatnya Neraca (Aktiva YTD 31 Agt 2026
168.032.342 → benar 301.158.742) ikut salah; laba gra 4/5 kebetulan tak terdampak. Sejak 1 Des 2026
`arusPerAkun` = `arusPerAkunPerCabang` (satu SELECT per cabang, dijumlah di PHP) — malah lebih cepat
(Agustus 0,08–0,12 dtk; 2025 0,23 vs 0,41 dtk). Bentuk UNION ALL satu akun (dulu Buku Besar, Saldo Kas) saat itu diuji
cocok dengan per cabang untuk 49 akun × 2 sisi × 4 rentang.

**1 Jan 2027: semua pemakai memakai satu SELECT per cabang; `query` & `queryBanyak` (UNION ALL) dihapus**, sama dengan
sirus b6a0351db. Transaksi berwaktu sama persis kini selalu berurut katalog lalu HPP (dulu terserah Oracle).

## Tutup Buku Tahunan (1 Des 2026, port sirus ecba5cbf3)

Rumus dibaca dari form Oracle siklik `tktxn_pros_001` (Proses Stock Awal Tahun: PROSES_AKUN / PROSES_STOCKWH /
UPDATE_HPP_ITEM / PROSES_PIUTANG / PROSES_HUTANG).

**Proses / Batal (keputusan user 1 Jan 2027, menggantikan "selalu mengganti baris" 2 Des 2026)** — `TutupBukuTahunan`:

- **Satu klik untuk keempat buku** (akun, stok medis, stok non-medis, hutang & DP PBF), sama dengan sirus; tab hanya menampilkan angka.
- Tahun T hanya **Belum** / **Sudah** diproses. Sudah = ada baris T+1 di salah satu buku, termasuk dari Saldo Kas → Edit Saldo.
- **Proses** menulis T+1 semua buku dalam satu transaksi (satu gagal = tak ada yang tertulis), ditolak bila salah satu buku sudah punya
  baris T+1. Tidak ada jalur update baris.
- **Batal** menghapus T+1 semua buku dalam satu transaksi, ditolak bila salah satu buku punya baris T+2. Hanya tabel saldo awal. Isi baris
  ke log sebelum dihapus, dipecah per 500 (Monolog memotong array > 1.000 isi).
- Dua admin bersamaan: keempat tabel dikunci dulu (`LOCK TABLE … IN EXCLUSIVE MODE NOWAIT`), baru cek & hitung (baris kosong tak bisa
  dikunci `FOR UPDATE`). Sedang terkunci (ORA-00054) → pesan "coba lagi sebentar".
- Catatan "data berubah" membandingkan hitungan dengan yang tersimpan; toleransi mengikuti presisi kolom (`SA_ACC_D/K` NUMBER(15) = rupiah
  bulat). HPP_PRODUCT tidak dibandingkan.
- HPP_PRODUCT = `cost_price` saat proses; Batal → Proses ulang memakai harga terbaru. Pembacanya `Hpp::nilaiStokAkhir` tahun T+1 → jurnal
  semu 1 Des T+1 (Buku Besar akun conf 2 & 9) → tutup buku akun T+1, dan view `SKVIEW_SALDOAKHIRSTOCKS`/`SKVIEW_HPPES`. Laba Rugi & Neraca tidak.
- Antara Batal dan Proses ulang, saldo kas & stok T+1 tanpa saldo awal → jangan opname.

| Kelas | Rumus |
|---|---|
| `TutupBukuAkun` | akun grup `gra_status='N'` ∪ baris tahun T; akun D: `SA_ACC_D` + D − K, akun K: `SA_ACC_K` + K − D (dk = `dk_status` GRUP, seperti Forms); arus = `arusPerAkunPerCabang` (+HPP). Laba tahun = Σ(K−D) akun grup 4/5 `gra_status='L'` dikreditkan ke akun **conf 10 LABA BERJALAN (3002)** — padanan cabang `LABARUGI BERJALAN` di `SKVIEW_ACCOUNTS_NERACA`; siklik tak punya L01/bpl_flag |
| `TutupBukuStok` | semua produk master; `SA_STOCKWH` + Σ(qty_d − qty_k) `skview_iostockwhs[non]`; HPP = `cost_price` master saat proses (non-medis tanpa kolom HPP); tak ada stok apotek |
| `TutupBukuSupplier` | PBF saja: `SAH_VALUE` + Σ TOTALALL `skview_rcvhdrs` (bukan A/F) − Σ `sktxn_cashouthdrs` yang punya rincian nota bukan A/F (= `SKVIEW_IOHUTANGS`) |

Uji data dev: tutup 2025 → akun 27/27 SAMA dengan baris 2026 Forms (termasuk 3002 = 134.048.004), hutang 81/81 SAMA.
Tutup 2024 beda di 1131 (80.000, transaksi berubah setelah tutup) dan HPP 2024 (persediaan −21,6 jt → 3002).
Stok: 47/180 sama — saldo awal stok banyak diisi tangan / tanpa stock opname (masalah DATA). Belum di-port:
PROSES_PIUTANG (`sktxn_saldoawalpiutangs`), opsi Forms menimpa HPP semua produk.
