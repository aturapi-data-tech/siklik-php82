# Pengaturan Integrasi (aplikasi luar)

Menu **Sistem → Pengaturan Integrasi** (`/database-monitor/integrasi`, hak `database-monitor.integrasi.{lihat|ubah}`,
awal hanya Admin). Koneksi ke aplikasi luar diatur dari layar, bukan dengan menyunting `.env`.

| Grup | Isi |
|---|---|
| BPJS PCare | URL, cons ID, secret/user key, login, kode PPK, mode simulasi |
| BPJS PCare-Sisrute | cons ID terpisah (kosong = ikut PCare), kode aplikasi, Content-Type, simulasi |
| BPJS Antrean FKTP | WS keluar (cons ID dkk.) + akun WS masuk Mobile JKN |
| BPJS i-Care | URL, cons ID, key |
| Jaringan BPJS | proxy, IP whitelist, timeout |
| SATUSEHAT | auth/base URL, client ID/secret, organization, dokter PJ lab/radiologi |
| Mindray | koneksi Oracle alat lab + tombol **Tes koneksi** |
| API SIKEU | JWT secret (≥ 32), host, role, umur token, IP |

## Cara kerja

- Tabel `SKMST_INTEGRASIS` (`database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 4b)`): satu baris = satu kunci `config()`.
- `App\Support\Integrasi\PengaturanIntegrasi::terapkan()` di awal `AppServiceProvider::boot()` menimpa `config()` —
  semua kode PCare/SATUSEHAT/Mindray/SIKEU tetap membaca `config()`, tidak ada yang diubah. Rute API SIKEU dimuat
  sesudahnya (booted), jadi ikut nilai DB.
- Baris ada → nilai DB; tidak ada → `.env`. Tombol **ke .env** = hapus barisnya.
- Rahasia dienkripsi `APP_KEY` (Laravel Crypt), tidak pernah dikirim ke browser, cache hanya memuat bentuk terenkripsi.
  Log hanya mencatat siapa & kunci apa, bukan nilainya.
- Hanya kunci di `App\Support\Integrasi\KatalogIntegrasi` yang bisa diatur. Menambah aplikasi luar = tambah grup di sana;
  `php artisan siklik:cek-invarian` K2 memastikan kuncinya memang dibaca `config/`.

## Pindah dari .env (sekali)

```bash
php artisan siklik:upgrade-data --langkah=integrasi   # pratinjau (rahasia tak dicetak)
php artisan siklik:upgrade-data --langkah=integrasi --jalankan            # salin variabel .env yang terisi ke tabel (rahasia dienkripsi)
```

Sesudahnya hapus variabel itu dari `.env` (perintah mencetak daftarnya). Dev lokal sudah dipindah 1 Des 2026:
18 nilai di tabel, `.env` & `.env.example` tak lagi memuat variabel integrasi.

## Yang tetap di .env

`APP_KEY` dan koneksi database siklik sendiri (dibutuhkan untuk membaca tabel ini), plus pengaturan Laravel umum
(cache, session, mail, log). **Ganti `APP_KEY` → semua rahasia di layar harus diisi ulang** (ditandai "tak terbaca").

## Catatan

- BPJS & SATUSEHAT sengaja **tanpa** tombol tes: alamatnya layanan produksi.
- Bila rute di-cache (`route:cache`), menyalakan/mematikan API SIKEU butuh `php artisan route:cache` ulang.
