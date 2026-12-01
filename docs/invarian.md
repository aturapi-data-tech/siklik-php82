# Invarian siklik

Aturan yang selama ini hanya **tersirat** di kode — dilanggar tanpa error, ketahuan belakangan dari
laporan yang salah atau tombol yang "mati". Sekarang diperiksa mesin:

```bash
php artisan siklik:cek-invarian              # semua (kode + DB dev, hanya SELECT)
php artisan siklik:cek-invarian --statis     # hanya kode — cepat, cocok sebelum commit
php artisan siklik:cek-invarian --hanya=J1,R3 --tahun=2025
php artisan siklik:cek-invarian --lengkap    # + J2 (berat, ±2.000 query)
```

Tiap pelanggaran dicetak bersama **contohnya** (counterexample), bukan sekadar "gagal". Kode keluar 1
bila ada yang dilanggar. Kode: `app/Console/Commands/SiklikCekInvarian.php`.

Tes properti untuk fungsi murni (tanpa DB) ada di `tests/Unit/Properti` — `vendor/bin/phpunit tests/Unit`.

## Daftar

| Kode | Invarian | Kenapa penting (bug yang pernah terjadi) |
|---|---|---|
| A1 | Setiap nama hak literal di kode (`Gate::authorize`, `@can`, `->can`) dikenal Gate | Salah ketik nama hak = tombol tersembunyi / 403 untuk SEMUA role, tanpa error |
| A2 | Katalog pintu modal hanya merujuk hak & pintu yang ada | Pintu yang merujuk hak hilang = modal tak bisa dibuka siapa pun |
| A3 | Setiap route menu terdaftar di router | Menu mengarah ke 404 |
| A4 | Method publik komponen yang menulis DB dijaga (`#[Authorize]` atau `Gate::authorize`/`abort_*`/`->can` di badan) | Method Livewire bisa dipanggil langsung dari console browser. Pengecualian sengaja ditandai `// invarian:bebas-penjaga <alasan>` |
| A5 | Method ber-`#[Authorize]` tidak dipanggil `$this->x()` dari method lain | Atribut hanya diperiksa saat dipanggil dari browser/event; panggilan dari dalam melewatinya diam-diam |
| K1 | Setiap tabel literal `DB::table('…')` ada di skema Oracle | Kelas bug ORA-00942 (port dari sirus membawa tabel UGD/RI yang tak ada di klinik) |
| J1 | Σ debit = Σ kredit semua akun per bulan | Cabang JurnalCabang berpasangan cermin; selisih = cermin memfilter berbeda. Pelanggaran menunjuk pasangan cabangnya |
| J2 | Arus banyak-akun = arus akun satu per satu | Wrong result Oracle 10.2.0.1 pada UNION ALL besar (Neraca 168 jt vs 301 jt, Des 2026) |
| R1 | JSON EMR RJ (`rjNo`/`regNo`) menunjuk kunjungannya sendiri | JSON tersalin ke kunjungan lain = rekam medis tertukar |
| R2 | Tidak ada detail RJ tanpa header | Detail yatim ikut terjurnal tapi tak tampil di kasir |
| R3 | Diskon kasir RJ 0 ≤ diskon ≤ tagihan (tagihan dihitung dari rincian — kolom `rj_total` tak pernah diisi) | Diskon > tagihan membuat jurnal diskon melebihi pendapatan |
| S1 | Saldo stok gudang akhir tahun ≥ 0 | Data stock opname / mutasi yang hilang; HPP ikut salah |
| U1 | Setiap user punya role yang dipakai menu | User tanpa role = tak bisa membuka apa pun |

## Temuan pertama (1 Des 2026)

- **K1**: kasir RJ masih memuat fitur "Transfer ke UGD" (tanpa tombol, tabel `sktxn_ugd*` tak ada), lab memuat
  cabang biaya UGD/RI, 4 LOV menunjuk tabel yang tak ada. **Dihapus** (data: `txn_status='I'` dan
  `status_rjri` selain `RJ` tidak pernah ada).
- **A4**: Role Control simpan/hapus role tanpa penjaga aksi → dijaga `database-monitor.role-control.{tambah|ubah|hapus}`.
- **R3** (2025): 3 kunjungan lunas dengan diskon > tagihan (rj_no 5915, 6285, 10313 — selisih 250–1.000).
  Akar: kasir tak membatasi diskon, dan `rjTotal`/`rjSisa` adalah properti publik yang bisa diganti dari
  browser padahal posting memakai `rjSisa`. **Diperbaiki**: diskon ≤ tagihan (validasi + pemangkasan),
  properti ringkasan `#[Locked]`, posting menghitung ulang tagihan dari DB. Data lama dibiarkan (keputusan keuangan).
- **S1** (2026): 17 produk saldo stok akhir negatif (mis. VITAMIN B COMPLEX −825) — data, perlu stock opname.
- **U1**: lulus. Role berawalan `Api ` (akun mesin, mis. `Api Sikeu`) memang tanpa menu dan dikecualikan.

## Tes properti (tests/Unit/Properti, 67 tes)

Fungsi murni diuji dengan masukan acak (seed tetap 20261201, contoh gagal diperkecil otomatis — `tests/Support/Acak.php`).
Temuan pertama yang **diperbaiki**:

- `Jwt::decode` — tanda tangan dibandingkan dari hasil `base64_decode` longgar: karakter asing tersisip & 2 bit sisa
  karakter terakhir diabaikan → 4 ejaan token lolos. Kini dibandingkan teks kanonik (hanya `+/` & satu `=` padding sah).
- `EmrPcare` — array di posisi teks (`kdSadar: []`, keluhan, terapi, status pulang …) → "Array to string conversion" (500).
- `HasilLab::teksTampil` — hasil berkoma ("12,5") tak dikonversi di layar padahal dikirim ×unit_convert ke SATUSEHAT.
- `KategoriNilaiRujukanLab::bakukanHasil` — pola berawalan alternatif kosong ("|NEG") menghapus hasil jadi "".
- `McuPcare` — isian teks "0" hilang saat edit ulang; nol angka kini selalu float.
- `PcareSimulasi` — kode tindakan dicocokkan longgar (`"2003"` = `"02003"`).

Masih `#[Group('temuan')]` (bergantung konfigurasi master): `bakukanHasil` tak idempoten bila satu kata dipakai di dua
baris kategori item yang sama. Jalankan: `vendor/bin/phpunit tests/Unit --exclude-group temuan`.
