# API SIKEU (keuangan, baca saja)

**Dibuat 1 Des 2026**, port dari sirus-php82 dengan **kontrak yang sama**, supaya aplikasi keuangan SIKEU
(sikeu-php82) menarik jurnal sirus maupun siklik dengan satu klien. siklik = **server**; tidak ada endpoint tulis.
Panduan layar: Sistem → **API SIKEU** (`/panduan-dev/api-sikeu`).

## Peta file

| Berkas | Peran |
|---|---|
| `bootstrap/app.php` (`then:`) | memuat `routes/api-sikeu.php` dengan prefix `/api/sikeu` HANYA bila `SIKEU_API_JWT_SECRET` ≥ 32 karakter; `SIKEU_API_HOST` terisi → `Route::domain()` |
| `routes/api-sikeu.php` | `POST token` (throttle `sikeu-token`), grup `AuthSikeuApi`: `akun`, `cabang`, `jurnal/{tahun}/{bulan}`, `saldo-awal/{tahun}` |
| `app/Providers/AppServiceProvider.php` | rate limiter `sikeu-api` 600/menit/IP, `sikeu-token` 10/menit/IP (di sini, bukan di `then:`, supaya tetap ada saat `route:cache`) |
| `app/Http/Middleware/AuthSikeuApi.php` | secret (503) → whitelist IP (403) → JWT (401) → user ada & ber-role `Api Sikeu` (401) |
| `app/Support/Api/Jwt.php`, `JwtSikeu.php` | HS256 tanpa paket luar; klaim `iss=siklik`, `aud=sikeu`, `sub`, `iat`, `exp`, `jti` |
| `app/Http/Controllers/Api/Sikeu/JurnalApiController.php` | lima endpoint |
| `app/Support/Keuangan/Jurnal.php` | `barisCabang()` (satu SELECT per cabang, tanpa UNION) & `kunciCabang()` |
| `app/Console/Commands/BuatAkunApiSikeu.php` | `php artisan sikeu-api:akun [nama] [--password=]` — buat role + user, cetak password sekali |
| `app/Http/Requests/Auth/LoginRequest.php` | akun ber-role `Api Sikeu` ditolak login web |

## Setup

```
# .env siklik
SIKEU_API_JWT_SECRET=<openssl rand -hex 32>
SIKEU_API_TOKEN_TTL=3600
SIKEU_API_IP_WHITELIST=<IP server SIKEU>      # kosong = semua IP
SIKEU_API_HOST=                               # disarankan diisi bila host siklik terbuka ke internet
SIKEU_API_ROLE="Api Sikeu"

php artisan sikeu-api:akun sikeu-jurnal       # role 'Api Sikeu' + user dibuat saat ini (bukan seeder)
php artisan config:clear                      # (route:cache ulang bila dipakai)
```

## Kontrak (identik dengan sirus kecuali `iss`, `sumber_sistem`, `sumber`)

```
POST /api/sikeu/token   username=sikeu-jurnal&password=…
→ 200 {"token":"eyJ…","token_type":"Bearer","expires_in":3600}      401 salah/bukan akun API · 503 secret kosong · 429

GET /api/sikeu/akun
→ {"akun":[{"acc_id":"1111","acc_name":"KAS BESAR","acc_group":"1","active_status":"1","dk_status":"D","kas_status":"1"}, …]}
   skacc_accountses: acc_desc→acc_name, gra_id→acc_group, acc_dk_status→dk_status (nama field sirus), string di-trim

GET /api/sikeu/cabang
→ {"api_versi":1,"sumber_sistem":"siklik","jumlah":46,"cabang":[{"no":2,"kunci":"38c4838aa556","sumber":"ACCOUNTS","label":"'SLS TRANSAKSI'"}, …]}
   kunci = 12 heksa sha1(json_encode(definisi cabang JurnalCabang)) — berubah hanya bila definisinya berubah;
   label = ekspresi SQL TXN_NAME apa adanya (seperti sirus)

GET /api/sikeu/jurnal/2026/08?cabang=10
→ {"tahun":"2026","bulan":"08","cabang":{"no":10,"kunci":"bc83dd6e20cf","sumber":"ACCOUNTS"},"jumlah":17,
   "baris":[{"txn_name":"RCV TRANSAKSI","txn_acc":"1141","txn_acc_k":"2101","shift":"1","txn_date":"2026-08-06 17:31:38","txn_d":344060,"txn_k":0}, …]}
   422: periode bukan /YYYY/01-12, atau ?cabang= kosong / bukan angka / di luar katalog

GET /api/sikeu/saldo-awal/2026
→ {"tahun":"2026","jumlah":27,"saldo":[{"acc_id":"1111","acc_name":"KAS BESAR","dk_status":"D","sa_acc_d":0,"sa_acc_k":0}, …]}
```

Catatan untuk SIKEU:

- `shift` selalu `"1"` (jurnal siklik tanpa shift). `sumber` selalu `"ACCOUNTS"` (padanan view `SKVIEW_ACCOUNTS`).
- Cabang semu **HPP tidak dikirim** (SIKEU menghitung HPP sendiri). Cabang = pasangan cermin, jadi Σ txn_d = Σ txn_k sebulan.
- Akun konfigurasi (`skacc_confacctxns`) yang belum dipetakan keluar `txn_acc`/`txn_acc_k` = `null`; barisnya tetap dikirim.
- Jumlah & nomor cabang bisa bertambah bila `JurnalCabang` diubah — kenali cabang lewat `kunci`, bukan `no`.

## Keamanan

- Tanpa secret ≥ 32 karakter route tidak dimuat (404). Rahasia terpisah dari `BPJS_JWT_SECRET` antrean.
- API antrean BPJS (Mobile JKN) siklik ada di `routes/api.php` (`/api/...`) pada host yang sama; `/api/sikeu`
  terpisah prefix. Bila host siklik terbuka ke internet, isi `SIKEU_API_HOST` (host LAN) dan/atau `SIKEU_API_IP_WHITELIST`.
- Whitelist IP juga diberlakukan di `POST /token` (sirus hanya di endpoint data).
- Tabel `USERS` siklik **tidak punya `ACTIVE_STATUS`** → akun API dianggap aktif. Menonaktifkan = **cabut role
  `Api Sikeu`** (berlaku seketika, dicek tiap request) atau ganti password (`sikeu-api:akun` lagi; token yang sudah
  terbit tetap sah sampai `exp`). Mengganti `SIKEU_API_JWT_SECRET` membatalkan semua token.
- Akun API ditolak login web (`LoginRequest`); token tidak bisa dipakai di route web.

## Verifikasi 1 Des 2026 (Oracle dev, Agustus 2026)

46 cabang, 36.023 baris, Σ D = Σ K = 52.818.644 (0,6 detik semua cabang). Per akun (49 akun master) jumlah baris,
Σ D, Σ K identik dengan `Jurnal::queryBanyak([akun], …, denganHpp: false)`. Kasus 401/403/422/503 teruji.

**Temuan**: `Jurnal::arusPerAkun()` dengan SEMUA akun sekaligus (satu UNION ALL besar) memberi 1131 kredit
26.968.304 — cabang `RJ OBAT PIUTANG TRANSAKSI` (kredit = `0` di definisi) muncul ber-kredit 20.236.800 —
padahal per akun / per cabang = 6.731.504. Itulah wrong-result Oracle 10.2.0.1 yang dihindari API ini (satu SELECT per cabang).
