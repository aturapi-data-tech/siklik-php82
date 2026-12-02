# SQL — skema Oracle siklik-php82

Sejak 3 Des 2026 folder ini hanya berisi **dua jalur**. Skrip-skrip kecil per fitur (rename SK, tahap 3,
bundle, `2026_*`) sudah digabung dan dihapus; riwayat & alasannya ada di `docs/migrasi-skema-data.md`
(isi lamanya masih bisa dilihat di riwayat git).

| Keadaan database | Jalankan | Isi |
|---|---|---|
| **Schema kosong** (instalasi pertama) | `create-siklik/siklik_ddl_lengkap.sql` | Struktur lengkap: tabel + PK/UK/CHECK, FK, index, sequence/trigger, PL/SQL, view. Dibuat `php artisan siklik:ddl-create` dari DB pengembangan (tabel `BAK_*` dilewati). **Tanpa data** (master, akun, tarif dimuat terpisah). |
| **Schema produksi lama** (nama `RSMST_`/`TKMST_`/…, data asli) | `upgrade-produksi/upgrade_siklik_php82.sql` | Semua perubahan berurutan, aman dijalankan ulang. Lihat kepala skrip untuk langkah artisan sesudahnya. |

`upgrade-produksi/peta_nama.csv` = peta nama lama → baru (dibaca halaman **Panduan Dev → Struktur Tabel → Peta Rename**).
`_dev/` = alat bantu pengembang (dump kolom & FK, ekstraksi), bukan untuk dijalankan di server.

## Cara menjalankan

Selalu lewat **SQL*Plus** sebagai pemilik schema (view, trigger & PL/SQL memakai terminator `/`):

```bash
# instalasi baru
echo exit | sqlplus -S siklik/<pwd>@//host:1521/orcl @create-siklik/siklik_ddl_lengkap.sql > instal.log

# upgrade produksi (backup/exp dulu!)
cd upgrade-produksi
echo exit | sqlplus -S siklik/<pwd>@//host:1521/orcl @upgrade_siklik_php82.sql > upgrade.log
grep -n "!!\|GAGAL\|ORA-" upgrade.log
```

Sesudah upgrade: `php artisan akses:sinkron`, lalu `php artisan siklik:upgrade-data` (uji dulu, lalu `--jalankan`;
isi: integrasi .env, JSON EMR legacy, nomor racikan, folder TTD), kemudian **jalankan ulang** skrip upgrade sekali lagi
(bagian 6 memindah PK racikan setelah nomornya unik).

**Setelah produksi selesai di-upgrade**: hapus `upgrade-produksi/upgrade_siklik_php82.sql` dan
`app/Console/Commands/SiklikUpgradeData.php` bersama-sama (pindahkan `peta_nama.csv` bila halaman Peta Rename
masih dipakai). Keduanya sekali pakai; isinya tetap ada di riwayat git.

## Menambah perubahan skema baru

1. Ubah DB pengembangan dengan blok PL/SQL **idempoten** (cek `user_tab_columns` / `user_objects` dulu).
2. Tambahkan blok itu sebagai bagian baru di akhir `upgrade-produksi/upgrade_siklik_php82.sql` (sebelum bagian view
   & laporan akhir), lalu uji: jalankan skrip penuh ke DB pengembangan dua kali — tidak boleh ada `GAGAL`/`ORA-`.
3. `php artisan siklik:ddl-create` supaya `create-siklik/` ikut terkini.
4. Catat di `docs/migrasi-skema-data.md`.

Tidak memakai `php artisan migrate` untuk tabel bisnis: tabel sudah ada di produksi dengan data, dan view/trigger/
PL/SQL Oracle 10g tidak tertangani migration Laravel.
