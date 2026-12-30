# PCare BPJS Integration — Klinik Pratama

Dokumentasi alur integrasi BPJS PCare di siklik-php82 (klinik pratama).

## Komponen

- **Trait**: `app/Http/Traits/BPJS/PcareTrait.php` — endpoint PCare (signature HMAC, AES decrypt, dll)
- **Config**: `config/bpjs.php` grup `pcare` — semua kredensial & URL (dibaca lewat `config()`, bukan `env()`)
- **Transport**: `app/Support/Bpjs/BpjsHttp.php` — satu pintu keluar semua panggilan BPJS (batas waktu + proxy whitelist IP)
- **Helper trait**: `app/Http/Traits/customErrorMessagesTrait.php` — Indonesian validation messages
- **Wired ke**: `resources/views/pages/transaksi/rj/daftar-rj/⚡daftar-rj-actions.blade.php`
- **Trigger UI**: dropdown menu di `⚡daftar-rj.blade.php` (kolom Actions per baris pasien)

## Konfigurasi — `.env` → `config/bpjs.php`

`.env` tetap tempat menyimpan nilainya, tapi **kode membacanya lewat `config()`**, bukan `env()`.
`env()` mengembalikan `null` begitu `php artisan config:cache` dijalankan, sehingga semua panggilan
BPJS diam-diam gagal di produksi. Aturan: **jangan ada `env()` di dalam `app/`**.

Isi di `.env`:

```env
PCARE_URL=https://apijkn-dev.bpjs-kesehatan.go.id/pcare-rest-dev/
PCARE_CONS_ID=<consumer ID dari BPJS>
PCARE_SECRET_KEY=<consumer secret>
PCARE_USER_KEY=<user key>
PCARE_USERNAME=<username PCare>
PCARE_PASSWORD=<password PCare>
PCARE_PROVIDER=<kode faskes 8 digit, e.g., 0184B007>
PCARE_DESC=<keterangan faskes>
```

Pemetaan env → config (`config/bpjs.php`):

| `.env` | dibaca di kode sebagai |
|---|---|
| `PCARE_URL` | `config('bpjs.pcare.url')` |
| `PCARE_CONS_ID` | `config('bpjs.pcare.cons_id')` |
| `PCARE_SECRET_KEY` | `config('bpjs.pcare.secret_key')` |
| `PCARE_USER_KEY` | `config('bpjs.pcare.user_key')` |
| `PCARE_USERNAME` | `config('bpjs.pcare.username')` |
| `PCARE_PASSWORD` | `config('bpjs.pcare.password')` |
| `PCARE_PROVIDER` | `config('bpjs.pcare.provider')` |
| `PCARE_DESC` | `config('bpjs.pcare.desc')` |

> Untuk test pakai BPJS dev: minta kredensial sandbox ke BPJS via help desk.

Setelah edit `.env`, jalankan:
```bash
php artisan config:clear
```

### Jalur keluar (whitelist IP BPJS)

Sejak 2 Sep 2026 BPJS hanya melayani IP publik yang di-whitelist (pengajuan lewat ITSM BPJS).
Semua panggilan PCare keluar lewat `App\Support\Bpjs\BpjsHttp::mulai()`, yang bisa dialihkan ke
forward proxy VPS dengan saklar `BPJS_PROXY_AKTIF=true` + `BPJS_PROXY_URL`.
Cek dengan `php artisan bpjs:cek-proxy`. Rinciannya: `docs/bpjs-whitelist-ip-proxy.md`.

## Alur Pendaftaran BPJS (PCare addPedaftaran)

### Panel Kirim BPJS (sejak 2 Des 2026) — TIDAK ada auto-trigger
Pendaftaran RJ **hanya menyimpan**. Semua kiriman BPJS satu kunjungan lewat panel
**Daftar RJ → ⋮ → Kirim BPJS / Waktu Layanan** (`daftar-rj/⚡bpjs-rj-actions`, event `daftar-rj.bpjs.open`),
tombol per langkah seperti panel Kirim Satu Sehat; chip **BPJS** di baris Daftar RJ membuka panel yang sama:

| Langkah | Kapan | Logika | Disimpan di `taskIdPelayanan` |
|---|---|---|---|
| 1. Antrean FKTP: Tambah Antrean + **Hadir / Tidak Hadir** | pasien datang (loket). Pasien Mobile JKN (nobooking ada di `referensi_mobilejkn_bpjs`) tak perlu Tambah | `AntreanFktpRJTrait` | `antreanFktp.{tambah,panggil}` |
| 2. Pendaftaran PCare | **di awal**, sebelum diperiksa — tanda vital boleh 0 (pola siklik-lite) → no. urut | `PcareKirimRJTrait::pushPendaftaranBPJS` | `pcarePendaftaran` |
| 3. Kunjungan PCare | setelah pelayanan selesai — **wajib tanda vital lengkap** (sistolik, diastolik, nadi, napas) + diagnosa + tindak lanjut + prognosa | `PcareKirimRJTrait::pushKunjunganBPJS` | `pcareKunjungan` |

PCare tak punya edit pendaftaran: tanda vital sebenarnya dikirim lewat Kunjungan. Panel juga menampilkan
**Waktu Layanan per Pos** (rjDate, TaskId 3–7, 99) — dicatat lokal untuk evaluasi, TIDAK dikirim (TaskId milik Antrean RS).
Otomatisasi nanti: listener yang memanggil method trait yang sama, bukan menaruh kiriman kembali di `save()`.

⚠️ Belum terbukti di BPJS bahwa pendaftaran dengan tanda vital 0 diterima (siklik-lite mengirim 0, tapi data lama
tak menyimpan no. urut). Bila ditolak, pesan BPJS tampil di kartu Pendaftaran; kirim ulang setelah tanda vital diisi.

### Conditions
- `klaim_id === 'JM'`; hak `pcare.kirimPendaftaran` (Antrean & Pendaftaran), `pcare.kelolaKunjungan` (Kunjungan)

### Sumber data EMR — `App\Support\Pcare\EmrPcare`

Semua payload PCare (pendaftaran, kunjungan, Sisrute/postKunjungan) membaca EMR lewat
**`EmrPcare`**. Jangan membaca CLOB langsung: sampai 1 Des 2026 payload membaca
`pemeriksaanFisik.sistole` / `perencanaan.kdStatusPulang` / `anamnesa.keluhanUtama` (string) —
key yang tak pernah ditulis EMR siklik-php82 — sehingga pendaftaran selalu dilewati (tanda vital 0)
dan `kdStatusPulang` jatuh ke '4' (Rujuk Vertikal) untuk semua pasien.

| Field PCare | Key EMR |
|---|---|
| `sistole` / `diastole` / `heartRate` / `respRate` (pendaftaran boleh 0; **kunjungan wajib >0**) | `pemeriksaan.tandaVital.{sistolik, distolik, frekuensiNadi, frekuensiNafas}` |
| `suhu`, `kdSadar` | `pemeriksaan.tandaVital.{suhu, tingkatKesadaran}` (kode BPJS 2 digit, selain itu '01') |
| `beratBadan` / `tinggiBadan` / `lingkarPerut` | `pemeriksaan.nutrisi.{bb, tb, liPerut}` |
| `keluhan`, `anamnesa` | `anamnesa.keluhanUtama.keluhanUtama` |
| `terapiObat` / `terapiNonObat` | `perencanaan.terapi.{terapi, terapiNonObat}` |
| `kdStatusPulang` | `perencanaan.kdStatusPulang` (kode; EMR menulis NAMA di `tindakLanjut.tindakLanjut`) → cadangan `tindakLanjut.tindakLanjut` untuk data siklik-lite yang berisi kode. Kosong → kunjungan ditolak, tidak ditebak. **6 Rujuk Horizontal & A APS belum didukung** (tak ada `rujukLanjut`) — dipilih di EMR ditolak; rujukan sementara lewat Rujukan Kompetensi (4) |
| `tglPulang` | tanggal kunjungan (`rjDate`), bukan hari kirim |

Key lama siklik-lite (`pemeriksaanFisik.*`) tetap dibaca sebagai cadangan.

### Nomor terbitan BPJS

`noKunjungan` & `noUrut` diterbitkan BPJS dan disimpan di `taskIdPelayanan.pcareKunjungan.noKunjungan`
/ `pcarePendaftaran.noUrut` (`EmrPcare::nomorDariRespons`). Kunjungan baru dikirim dengan
`noKunjungan: null`; edit/hapus memakai nomor tersimpan. Nomor karangan `RJ-<rjNo>` sudah dihapus.
`pcareKunjungan.jalur` = `kunjungan` (endpoint biasa) atau `sisrute` (terbit bersama rujukan RBKP).

### Field yang dikirim ke BPJS
| Field BPJS | Source |
|------------|--------|
| `kdProviderPeserta` | `config('bpjs.pcare.provider')` |
| `tglDaftar` | `dataDaftarPoliRJ.rjDate` (format d-m-Y) |
| `noKartu` | `dataPasien.pasien.identitas.nokartuBpjs` (digit-only) |
| `kdPoli` | `dataDaftarPoliRJ.kdpolibpjs` |
| `keluhan` | `anamnesa.keluhanUtama` atau `anamnesa.anamnesa` (fallback `-`) |
| `kunjSakit` | `1` (selalu) |
| `sistole/diastole/heartRate/respRate/lingkarPerut/beratBadan/tinggiBadan` | dari `pemeriksaanFisik` |
| `rujukBalik` | `'N'` |
| `kdTkp` | `'10'` (RJTP klinik pratama) |

## Alur Kunjungan BPJS (PCare addKunjungan)

### Manual trigger
Klik dropdown "⋮" → **"Kirim Kunjungan BPJS"**.

### Conditions
- klaim BPJS (sama)
- `rj_status === 'L'` (RJ status Selesai)
- Role: Admin atau Dokter
- **Pendaftaran sudah sukses** (`pcarePendaftaran.code` = 200/201) — wajib

### Required EMR data
- `diagnosis[0].icdX` — diagnosa primer (ICD-10 code) — wajib
- `diagnosis[1].icdX`, `diagnosis[2].icdX` — sekunder/tertier (opsional)
- `pemeriksaanFisik` (vital signs) — sama dgn pendaftaran
- `perencanaan.terapiObat` (opsional, default `-`)
- `perencanaan.terapiNonObat` (opsional)
- `perencanaan.kdStatusPulang` (opsional, default `4` = Berobat Jalan)
- `perencanaan.kdPrognosa` (opsional, default `01` = Sanam/sembuh)

### Field tambahan yg dihardcode
- `noKunjungan`: `'RJ-{rjNo}'` (klinik internal — tidak ada konflik dgn BPJS)
- `kdSadar`: `'01'` (Compos Mentis default — bisa override dari `pf.kdSadar`)
- `tglPulang`: `now()->format('d-m-Y')`
- `kdTacc`: `-1` (no TACC)
- `alergiMakan/Udara/Obat`: `'00'` default (no allergy)

## Status Tracking

Setelah call BPJS sukses/gagal, status disimpan di `datadaftarpolirj_json`:

```json
{
  "taskIdPelayanan": {
    "pcarePendaftaran": {
      "code": 200,
      "message": "OK",
      "sentAt": "2026-04-28 14:32:11",
      "response": {...}
    },
    "pcareKunjungan": {
      "code": 200,
      "message": "OK",
      "sentAt": "2026-04-28 15:45:09",
      "response": {...}
    }
  }
}
```

Idempotent — kalau sudah `code=200/201`, manual trigger akan SKIP (cek log).

## Logging & Debugging

### Laravel log (`storage/logs/laravel.log`)
Setiap call PCare di-log:
- `INFO PCare addPedaftaran request`: payload yg dikirim
- `INFO PCare addPedaftaran skipped`: alasan skip (vital signs / sudah sent)
- `ERROR PCare addPedaftaran exception`: error API/network

### `web_log_status` table (Oracle)
PcareTrait insert ke tabel ini setiap call:
```sql
SELECT * FROM web_log_status
WHERE http_req LIKE '%pcare%'
ORDER BY date_ref DESC
FETCH FIRST 20 ROWS ONLY;
```

Kolom utama:
- `code`: HTTP/BPJS status code
- `http_req`: URL endpoint
- `response`: JSON response (BPJS sudah di-decrypt)
- `requesttransfertime`: durasi network call (detik)
- `date_ref`: timestamp

## Test Steps

### Persiapan
1. Edit `.env` — isi `PCARE_*` credentials sandbox.
2. `php artisan config:clear` (wajib; kode membaca lewat `config('bpjs.pcare.*')`)
3. Pastikan ada minimal 1 pasien BPJS aktif di siklik dengan `nokartu_bpjs` valid (13 digit).
4. Pastikan `master.poli` punya `kd_poli_bpjs` valid untuk poli yang dipakai.
5. Pastikan `master.dokter` punya `kd_dr_bpjs` valid untuk dokter yang dipakai.

### Test Pendaftaran
1. Login → menu **Daftar Rawat Jalan**.
2. Tambah pendaftaran baru: pasien BPJS, poli, dokter, klaimId=BPJS (JM), tanggal hari ini.
3. Save. Cek toast: kalau vital signs belum ada → tidak ada toast PCare (silent skip).
4. Buka EMR → Pemeriksaan → input vital signs (TD, nadi, RR, BB, TB).
5. Kembali ke daftar RJ → klik "⋮" → **"Kirim Pendaftaran BPJS"**.
6. Cek toast hasil. Cek `storage/logs/laravel.log` + `web_log_status` table.

### Test Kunjungan
1. Setelah pendaftaran sukses, lanjut input EMR:
   - Diagnosa (minimal primer ICD-10)
   - Perencanaan (terapi obat/non-obat, status pulang, prognosa)
2. Set `rj_status = 'L'` (Selesai).
3. Klik "⋮" → **"Kirim Kunjungan BPJS"**.
4. Cek toast + log.

## Common Issues

| Error | Penyebab | Fix |
|-------|----------|-----|
| `code=400` invalid signature | `PCARE_*` env salah | Re-check env, `config:clear` |
| `code=201` validation error | Field wajib kosong | Cek log payload, isi vital signs / diagnosa |
| `code=404` peserta tidak ditemukan | `noKartu` salah | Verify `nokartu_bpjs` di master pasien |
| `code=408` timeout | Network ke BPJS lambat | Retry, cek koneksi |
| Kunjungan ditolak lokal "Tanda vital belum lengkap" | TTV EMR kosong | Isi di EMR Pemeriksaan, kirim ulang dari panel |
| Skip kunjungan (with toast) | Pendaftaran belum sukses | Kirim Pendaftaran dulu |

## Catatan

- **kdPoli BPJS** di `skmst_polis.kd_poli_bpjs` harus terisi sesuai master BPJS PCare. Cek via `PcareTrait::getPoliFktp()` (perlu di-wire ke UI).
- **kdDokter BPJS** di `skmst_doctors.kd_dr_bpjs` harus terisi.
- Method PcareTrait lain yg belum di-wire: `getRiwayatKunjungan` (riwayat pasien), `getDiagnosa` (cari ICD-10 dari BPJS), `editKunjungan/deleteKunjungan` (revisi).
- TaskID 1-7 + 99 internal state tracking masih ada (di `task-id-pelayanan/`), tapi **TIDAK dipush ke BPJS Antrol** (klinik pratama tidak pakai Antrol).

## Layar Bridging PCare (`/bridging/pcare`, sejak 1 Des 2026)

Menu **Rujukan → Bridging PCare** (Admin, Mr, Perawat, Dokter). Berkas: `resources/views/pages/transaksi/bridging-pcare/`.

| Tab / modal | Isi | Kode |
|---|---|---|
| Monitoring Kunjungan | kunjungan BPJS per tanggal: status pendaftaran (+noUrut), kunjungan (+noKunjungan, jalur `kunjungan`/`sisrute`), status pulang, TTV kurang, jumlah tindakan, MCU. Aksi Daftar / Kunjungan / Edit / Hapus / **Kirim Semua Tertunda** | `PcareKirimRJTrait` (sama dengan menu Daftar RJ) |
| Modal Tindakan & MCU | tindakan dari **referensi tindakan BPJS** (tambah/edit/hapus, cek tarif maks), MCU per kunjungan (pra-isi tensi & GDS dari EMR) | `PcareLayananTrait`, `McuPcare` |
| Prolanis / Kelompok | club per program (01 DM, 02 HT), kegiatan per bulan, peserta per kegiatan | `PcareLayananTrait` |
| Cek Peserta | No. Kartu 13 digit / NIK 16 digit + riwayat kunjungan | `PcareTrait::getPesertabyJenisKartu`, `getRiwayatKunjungan` |

Pasien dirujuk vertikal (RBKP) **tidak** dikirim dari layar ini — jalurnya panel Rujukan Kompetensi di EMR.

### Batal Layanan sisi BPJS (`BatalLayananBpjsRj`)

| Langkah | Dijalankan bila | Endpoint |
|---|---|---|
| `kunjungan` | `pcareKunjungan` pernah terkirim (200/201, ada nomor, atau balasan terputus) | `DELETE kunjungan/{noKunjungan}` |
| `pendaftaran` | `pcarePendaftaran` pernah terkirim **dan** langkah kunjungan beres | `DELETE pendaftaran/peserta/...` |
| `antrean` | antrean pernah ditambah, atau booking Mobile JKN; dilewati bila pasien punya kunjungan aktif lain di poli + tanggal sama | `POST antrean/batal` |

- Hasil per langkah: `taskIdPelayanan.batalBpjs.{langkah}` = `{beres, jenis, kode, pesan, nomor, waktu, user}`. Yang beres tidak dikirim ulang.
- `jenis`: `beres` · `terputus` (klik lagi) · `menunggu` (kunjungan belum terhapus) · `ragu` (BPJS menjawab selain sukses) · `manual`.
- `ragu` → petugas memeriksa di PCare web, lalu tombol **Sudah dibereskan di PCare web** dengan alasan wajib (tercatat di log).
- Nomor tidak tersimpan → dicari dulu di PCare (hanya baca), dipakai hanya bila tepat satu yang cocok.
- Rujukan yang masih terbit (RBKP / IGD / Rawat Inap) menahan Batal Layanan: batalkan dulu di panelnya. Sisrute tidak pernah dipanggil otomatis.
- Sesudah Batal Layanan, semua tombol kirim BPJS untuk kunjungan itu ditolak.

### Endpoint layanan tambahan (`PcareLayananTrait::ENDPOINT`)

| Layanan | Metode & path |
|---|---|
| Referensi tindakan | `GET tindakan/kdTkp/{kdTkp}/{start}/{limit}` |
| Tindakan kunjungan | `GET tindakan/kunjungan/{noKunjungan}` · `POST/PUT tindakan` · `DELETE tindakan/{kdTindakanSK}/kunjungan/{noKunjungan}` |
| MCU | `GET MCU/kunjungan/{noKunjungan}` · `POST/PUT MCU` · `DELETE MCU/{kdMCU}/kunjungan/{noKunjungan}` |
| Club Prolanis | `GET kelompok/club/{kdProgram}` |
| Kegiatan | `GET kelompok/kegiatan/{dd-mm-yyyy}` · `POST kelompok/kegiatan` · `DELETE kelompok/kegiatan/{eduId}` |
| Peserta kegiatan | `GET kelompok/peserta/{eduId}` · `POST kelompok/peserta` · `DELETE kelompok/peserta/{eduId}/{noKartu}` |

> **Belum diuji ke server BPJS.** Path & bentuk body disusun dari katalog PCare REST; cocokkan saat uji
> UAT di `pcare-rest-dev` (checklist "WS PCare 4.0" bagian 11–14) dan koreksi cukup di konstanta
> `ENDPOINT` / `McuPcare` / kode kegiatan (`01` Senam, `10` Penyuluhan, `11` Penyuluhan & Senam).

### Mode simulasi

`PCARE_SIMULASI=true` → tindakan, MCU, Prolanis dijawab `App\Support\Pcare\PcareSimulasi` (state di cache
1 hari, log `[SIMULASI]` di web_log_status). **Pendaftaran & kunjungan tidak ikut disimulasikan** — tetap
ke `PCARE_URL`. Jangan menekan "Kirim Semua Tertunda" bila `.env` menunjuk produksi kecuali memang mau mengirim.

### Perbaikan yang ikut (1 Des 2026)

- `getMasterPasien()` tidak pernah ada → semua aksi PCare dari menu Daftar RJ error; diganti `findDataMasterPasien()`.
- No. Kartu dibaca dari `identitas.idbpjs` → `nokartuBpjs` → kolom `nokartu_bpjs` (`noKartuBpjsKunjungan()`); dulu
  hanya `nokartuBpjs` yang 0/300 pasien berisi.
