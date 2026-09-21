# Pola Modul-Dokumen RJ (formulir bertanda tangan)

> Bagian dari [Standar UI & Komponen](standar-ui-komponen.md). Lihat juga
> [Standar Komponen Tombol](standar-komponen-tombol.md),
> [Pola Dokumen Viewer](dokumen-view-pattern.md), dan
> [TTD Pattern di PDF Print](ttd-pattern-pdf-print.md), [Clause Versioning](clause-versioning.md) (teks klausul General Consent per versi).
>
> Ringkasan aturan untuk agen: `.claude/skills/modul-dokumen/SKILL.md`.

Siklik = klinik pratama, **hanya jalur Rawat Jalan**. Semua yang di bawah ini berlaku untuk
`resources/views/pages/transaksi/rj/emr-rj/modul-dokumen/`.

Dokumen ini punya dua lapis:

- **§1–§6 = TARGET** untuk modul dokumen **baru**. Ikuti apa adanya.
- **§7 = keadaan modul lama** yang belum memenuhi target, plus backlog.

---

## 1. Struktur file (3 titik sentuh)

| # | Berkas | Isi |
|---|---|---|
| 1 | `…/modul-dokumen/<dok>/⚡rm-<dok>-rj-actions.blade.php` | komponen Volt: kartu ringkas + modal (formulir, daftar entri, siklus, cetak) |
| 1b | `…/modul-dokumen/<dok>/partials/{kartu-ringkas,modal-header,form-*,tabel-entri,modal-footer}.blade.php` | potongan template yang di-`@include` dari #1 (12 Sep 2026). Blok PHP & `<x-modal>` tetap di #1; partial memakai properti komponen + `$this` apa adanya. **Variabel `@php` lokal tidak bocor antar-partial** — hitung ulang di partial yang memakainya |
| 2 | `…/pages/components/modul-dokumen/rj/<dok>/⚡cetak-<dok>-rj.blade.php` + `…-print.blade.php` | pemicu cetak (DomPDF) + blade cetaknya |
| 3 | `…/modul-dokumen/⚡modul-dokumen-rj.blade.php` | daftarkan **tab + panel** `<livewire:… :rjNo :disabled wire:key>` + **badge "ada data"** (§6) |

Bila dokumennya perlu tampil di display Rekam Medis: tambah viewer di
`…/pages/components/rekam-medis/rj/dokumen-view/⚡<dok>-view-rj.blade.php`
(pola `docs/dokumen-view-pattern.md`) dan daftarkan di `⚡cetak-rekam-medis-open.blade.php`.

---

## 2. Penyimpanan: satu CLOB, node per modul

Tidak ada tabel sendiri per dokumen. Semuanya menumpang di
`sktxn_rjhdrs.datadaftarpolirj_json` (CLOB, satu baris per kunjungan), lewat
`App\Http\Traits\Txn\Rj\EmrRJTrait`: `findDataRJ` / `lockRJRow` / `updateJsonRJ` /
`checkEmrRJStatus` / `appendAdminLogRJ`.

```php
DB::transaction(function () {
    $this->lockRJRow($this->rjNo);                 // 1. kunci baris (SELECT … FOR UPDATE)
    $data = $this->findDataRJ($this->rjNo);        // 2. baca ULANG setelah lock
    if (empty($data)) { throw new \RuntimeException('Data RJ tidak ditemukan.'); }

    $data['<keyModul>'] = /* … */;                 // 3. ubah HANYA key modul ini
    $this->updateJsonRJ($this->rjNo, $data);       // 4. tulis balik
    $this->dataDaftarPoliRJ = $data;               // 5. sinkronkan properti lokal
    $this->appendAdminLogRJ((int) $this->rjNo, 'Buat <Dokumen> — …', 'MR');   // 6. audit MR
});
```

Node yang dipakai sekarang: `suket`, `generalConsentPasienRJ`, `informConsentPasienRJ` (list).

**Gambar TTD pasien/wali/saksi TIDAK inline di CLOB (sejak 21 Sep 2026).** `setSignature*()`
memanggil `App\Support\TtdPasien::simpan($dataUrl, $regNo)` yang menyimpan data-URL ke tabel
`SKTXN_TTDS` (`database/sql/2026_09_21_create_sktxn_ttds.sql`) dan mengembalikan referensi
`TTD:<no>` — itulah yang masuk field `signature` / `signatureSaksi`. Field yang sama masih boleh
berisi data-URL warisan (tidak dimigrasi, dibaca apa adanya). Tabel belum ada → fallback inline
otomatis (`TtdPasien::tabelTersedia()`, cache 5 menit). Alasannya: satu TTD ±27 KB; inline berarti
CLOB kunjungan membengkak untuk SEMUA komponen EMR dan ikut snapshot Livewire tiap request.

> **Bentuk node yang sudah tersimpan tidak boleh berubah.** Jangan menambah flag baru
> (mis. `finalized`) hanya untuk kenyamanan kode — status final diturunkan dari data yang
> memang sudah ada (§3).

---

## 3. Siklus hidup entri

```
Simpan Draft (tanpa validasi penuh)  →  pasien/wali TTD (+ saksi bila modulnya ber-saksi)
   →  PETUGAS TTD  =  validasi penuh + stempel + KUNCI entri
   →  entri read-only: hanya Lihat / Cetak
   →  [gate dokumen.bukaKunci]  Buka Kunci  →  kembali draft, TTD petugas dicabut
```

- **TTD petugas adalah aksi terakhir dan sekaligus pengunci.** Tidak boleh ada tombol
  "Simpan & Kunci" terpisah (dua jalan mengunci = perilaku bercabang). Footer cukup
  **Simpan Draft**.
- **Status final diturunkan, bukan disimpan:**
  General Consent → `entriFinal()` = `petugasPemeriksa` terisi;
  Inform Consent → `entriFinal($entri)` = `dokter` (pemberi informasi) terisi.
- **Entri final tak boleh ditimpa** — `save()` menolak dengan toast bila `entriFinal()`.
- **Stempel yang ditulis sebelum `validate()` WAJIB dicabut saat `ValidationException`:**

```php
$stempelLama = ['petugasPemeriksa' => $form['petugasPemeriksa'] ?? '', /* …Code, …Date */];
$form['petugasPemeriksa'] = auth()->user()->myuser_name ?? '';   // stempel
// …
try {
    $this->validate();
} catch (ValidationException $e) {
    $form = array_replace($form, $stempelLama);   // dicabut lagi
    throw $e;                                     // error tetap tampil merah di kolomnya
}
```

  Tanpa itu: stempel tersisa di layar, tombol TTD hilang (komponen mengira sudah TTD),
  lalu draft tampak bertanda tangan tapi berstatus Draft.
- **Buka kunci hanya mencabut TTD petugas.** TTD pasien/wali & saksi DIPERTAHANKAN.
  Wajib `appendAdminLogRJ(..., 'MR')` menyebut pelakunya.
- **Gate dua lapis.** Role terpusat di `App\Support\AksiRole` (`DOKUMEN_HAPUS`,
  `DOKUMEN_BUKA_KUNCI`) → Gate `dokumen.hapus` / `dokumen.bukaKunci` di
  `AppServiceProvider::boot()`. Blade `@can(...)`, server
  `if (!auth()->user()?->can('dokumen.hapus')) { toast; return; }` sebagai **statement pertama**.
  Menambah role = ubah satu berkas itu saja.

---

## 4. Tanda tangan

| Pihak | Cara | Wajib? |
|---|---|---|
| Pasien / wali | `x-signature.signature-pad` → `x-signature.signature-result` bila sudah ada | wajib |
| Saksi | idem | **wajib (`required`) saat kunci** — di dokumen yang memang punya saksi (Inform Consent). Modul tanpa saksi tidak dipaksa punya saksi |
| Petugas | `x-signature.ttd-petugas` (`:framed="false"`, `:allowClear="false"`, `:locked="true"` saat terkunci/final) | wajib; menstempel nama + `myuser_code` + jam user login |

```blade
<x-signature.ttd-petugas :framed="false" :locked="$isFormLocked || $this->entriFinal()"
    :allowClear="false" :ttd="$consent['petugasPemeriksa'] ?? ''"
    :code="$consent['petugasPemeriksaCode'] ?? ''" :date="$consent['petugasPemeriksaDate'] ?? ''"
    sign="setPetugasPemeriksa" nameLabel="Petugas Pemberi Penjelasan"
    signLabel="TTD sebagai Petugas & Kunci" />
```

- **Kartu stempel bespoke DILARANG** (div nama/Kode/tanggal rata tengah). Komponen di atas
  menampilkan gambar TTD user (`x-signature.ttd-gambar` → `App\Support\TtdUser::urlDariKode`)
  di kotak putih selebar kolom, sehingga kolom pasien/saksi/petugas sejajar tingginya.
- TTD masuk `rules()` (`'signature' => 'required|string'`) supaya error tampil **merah di
  kolomnya** + toast — bukan cek manual yang cuma memunculkan toast. Nama/waktu petugas
  TIDAK divalidasi (di-stempel oleh aksinya sendiri).
- **Gambar TTD pasien/saksi selalu lewat `TtdPasien::sumberGambar($nilai)`** saat dirender ke
  `<img>`. Di layar sudah ditangani `x-signature.signature-result`; di blade cetak/viewer tulis
  `@use('App\Support\TtdPasien')` lalu `src="{{ TtdPasien::sumberGambar($consent['signature']) }}"`.
  **Jangan** `src="{{ $consent['signature'] }}"` mentah — nilai baru berupa `TTD:<no>`, bukan
  gambar. Baris `SKTXN_TTDS` tak pernah di-UPDATE/DELETE aplikasi; Hapus & Ulangi TTD = baris baru,
  baris yatim (petugas batal simpan) wajar.
- **Teks klausul legal = clause versioning** (`docs/clause-versioning.md`): General Consent membaca
  `App\Support\Clause\GeneralConsentClause` di layar & cetak lewat `x-consent.general-consent-rj`,
  record menstempel `clauseVersion` (`CURRENT` = v2; legacy tanpa stempel → v1). Jangan hardcode
  redaksi klausul di komponen/cetak; ubah teks = tambah versi baru.
- **Cetak/viewer: path gambar TTD PETUGAS WAJIB `App\Support\TtdUser::pathBerkasDariKode($kode)`**
  (`DokumenViewSupportTrait::dvTtdPath()` sudah mendelegasikan). Jangan menyusun
  `public_path('storage/' . $nilai)` sendiri; siklik **tidak punya** directive `@ttdSrc()`.
  Layout TTD di PDF wajib `<table>` — lihat `docs/ttd-pattern-pdf-print.md`.

---

## 5. Tabel daftar entri (modul multi-entri)

```
[▸] Tanggal | <ringkasan khas modul, 1–2 kolom> | Petugas (TTD) | Status | Aksi
    ↳ baris rincian <dl> 2 kolom (terbuka saat baris diklik; sel Aksi @click.stop)
```

**Sejak 21 Sep 2026 tabel daftar dirakit dari komponen baku `x-modul-dokumen.*`** (§6a) — jangan
menulis ulang `<table>`, badge status, atau sel Aksi sendiri. Acuan kanonik:
`inform-consent/partials/tabel-entri.blade.php`.

```blade
@unless ($this->diForm())
<x-modul-dokumen.tabel-daftar :kolom="['', 'Tanggal', 'Tindakan', 'Persetujuan', 'Petugas (TTD)', 'Status', 'Aksi' => 'ds-c']">
    @forelse ($this->daftarEntri() as $entri)
        @php $entriTgl = $entri['signatureDate'] ?? ''; $entriIsFinal = $this->entriFinal($entri); @endphp
        <tbody wire:key="ic-entri-{{ $loop->index }}-{{ $entriTgl }}" x-data="{ open: false }">
            <tr class="cursor-pointer" @click="open = !open">
                <td class="ds-c"><svg :class="{ 'rotate-90': open }" …/></td>
                <td class="ds-td-token">{{ $entriTgl ?: '-' }}</td>
                <td class="ds-td-strong">{{ Str::limit($entri['tindakan'] ?? '-', 50) }}</td>
                <td>…badge khas modul…</td>
                <td><x-modul-dokumen.status-ttd :nama="$entriIsFinal ? ($entri['dokter'] ?? '') : ''" /></td>
                <td><x-modul-dokumen.status-entri :final="$entriIsFinal" /></td>
                <td class="whitespace-nowrap" @click.stop>
                    <x-modul-dokumen.aksi-entri kunci="{{ $entriTgl }}" :final="$entriIsFinal" :terkunci="$isFormLocked"
                        judulBukaKunci="Buka Kunci Inform Consent" pesanBukaKunci="…" judulHapus="Hapus Inform Consent" konfirmasiHapus="…" />
                </td>
            </tr>
            <tr x-show="open" x-cloak><td colspan="7"><dl class="grid grid-cols-1 gap-x-6 gap-y-2 md:grid-cols-2">…</dl></td></tr>
        </tbody>
    @empty
        <x-modul-dokumen.baris-kosong :kolom="7" />
    @endforelse
</x-modul-dokumen.tabel-daftar>
@endunless
```

- `tabel-daftar` = pembungkus `overflow-x-auto rounded-2xl` + `<table class="ds-table ds-table-entri">` +
  `<thead class="sticky top-0">`; prop `kolom`: label berindeks angka, atau `'Label' => 'kelas'`;
  label `''` = kolom panah rincian (`w-8`, `sr-only` "Rincian"). Slot `atas` = tombol di atas tabel.
- **Tanpa kolom No** — nomor urut tak bermakna karena daftar diurut ulang.
- **Kolom pertama = panah rincian.** Satu `<tbody wire:key x-data="{ open: false }">` per entri,
  `<tr class="cursor-pointer" @click="open = !open">`, lalu `<tr x-show="open" x-cloak>` berisi
  `<dl>` ringkasan isian yang tidak muat di kolom (bukan seluruh formulir). Semua **mulai tertutup**.
- Tanggal `ds-td-token` (mono); ringkasan utama `ds-td-strong`; teks lain `text-muted`.
- **Petugas (TTD)** = `<x-modul-dokumen.status-ttd :nama="…">`; pemanggil **hanya mengirim nama bila entri
  final** (`$entriIsFinal ? nama : ''`) → draft otomatis `Belum TTD` walau data lama membawa stempel.
  `:sudah="true"` untuk TTD tanpa nama (pasien/saksi); `:waktu` menambah " — waktu"; `gaya` tebal/biasa/polos.
- **Status** = `<x-modul-dokumen.status-entri :final>` → Terkunci (info) / Draft (warning).
- **Aksi** = `<x-modul-dokumen.aksi-entri>`: `[Lanjutkan Pengisian (draft) · slot · Lihat · Cetak] │ [Buka Kunci (final) · Hapus]`,
  satu baris rata kanan; kelompok berisiko hanya dirender bila user punya Gate `dokumen.bukaKunci` /
  `dokumen.hapus` (tak menyisakan garis kosong). Nama method bawaan = nama baku siklik
  (`editEntri`, `lihat`, `cetak`, `bukaKunci`, `hapus`), bisa ditimpa per prop; `""` = tombol tidak ada.
  Hapus = dialog modal `x-hapus-button action` (bukan `wire:confirm` browser); Buka Kunci kuning
  `x-confirm-button warning-soft`. **Guard server tetap wajib** (`auth()->user()?->can(...)` statement
  pertama method) — Gate di komponen hanya menyembunyikan tombol.
- Varian: `:cetakHanyaFinal="true"` (dokumen legal), `:lihatHanyaFinal="true"`, `:hapusHanyaDraft="true"`,
  `argumenAwal="formA"` (method berargumen dua). Slot bawaan = tombol khusus modul di kelompok kiri.
- **Urutan: TERBARU DI ATAS.** Dihitung di method komponen, bukan di template:

```php
public function daftarEntri(): array
{
    return collect($this->consentList)
        ->sortByDesc(fn($entri) => strtotime(strtr(($entri['signatureDate'] ?? '') ?: '', '/', '-')))
        ->values()->all();
}
```

| Aturan | Alasan |
|---|---|
| Kunci urut = tanggal yang **TAMPIL** di kolom | yang dibaca petugas itu kolomnya, bukan waktu simpan |
| `strtr('/', '-')` sebelum `strtotime` | memaksa pembacaan d-m-Y; nilai tak terbaca → `false` → entri turun ke bawah, bukan error |
| **Jangan** `array_reverse` | itu urutan simpan; entri yang diedit tetap duduk di posisi lamanya → tabel tampak acak |
| **Jangan** `Carbon::parse` | dengan garis miring ia menebak m/d/Y (Amerika): 09/08 jadi 9 Agustus |
| **Jangan** `Carbon::createFromFormat` | melempar exception untuk satu entri berformat menyimpang → modal 500 |

- Tabel **tetap tampil saat kosong** (`<x-modul-dokumen.baris-kosong :kolom="N" />` di `@empty`).
- Layar daftar **polos, selebar modal**: kartu berbingkai `p-6 … sm:p-8` hanya untuk layar formulir
  (`class="{{ $this->diForm() ? 'p-6 bg-canvas border …' : '' }} space-y-6"`). Kalimat "Setiap entri
  berdiri sendiri …" sudah ada di footer komponen — jangan ditulis lagi di bawah tabel.
- Daftar kartu-baris (`<div>` per entri) tidak dipakai.

---

## 5b. Dua layar untuk modul multi-entri (WAJIB)

Formulir **tidak** nongkrong bersama daftarnya. Modal punya dua layar dalam satu `<x-modal>`:
`'daftar'` (tabel §5) ⇄ `'form'` (isi entri baru / lanjutkan draft). Alasan: formulir yang tampil
terus lalu dikosongkan diam-diam sesudah tersimpan membuat petugas mengetik ulang di atasnya →
**draft duplikat**.

```php
public string $layar = 'daftar';
public ?string $editingKey = null;          // kunci entri = signatureDate (stabil, bukan index)

public function diForm(): bool { return !$this->isFormLocked && ($this->editingKey !== null || $this->layar === 'form'); }
public function tambahEntri(): void { $this->cancelEdit(); $this->layar = 'form'; }
public function kembaliKeDaftar(): void { $this->cancelEdit(); }
public function editEntri(string $key): void { /* tolak bila entriFinal(); hydrate form; editingKey = $key; layar = 'form' */ }
private function resetNewConsent(): void { /* … */ $this->layar = 'daftar'; }   // reset = kembali ke daftar
```

| Aturan | Isi |
|---|---|
| Nama method **tetap** | `diForm()`, `tambahEntri()`, `kembaliKeDaftar()`, `editEntri($key)`, `saveDraft()`, `bukaKunci($key)` |
| `reset*()` menyetel `layar = 'daftar'` | sehingga setiap jalur (kunci, batal, hapus entri yang sedang diedit) otomatis balik ke daftar tanpa `$layar = 'daftar'` manual |
| `@if ($this->diForm())` | dipasang **tepat sebelum `<section>` formulir**, `@endif` sesudah section TTD; **bukan** di header modal (badge + display pasien harus tetap tampil di layar daftar) |
| `@unless ($this->diForm())` | membungkus tabel daftar |
| Simpan Draft | upsert by `editingKey` (`persistEntry($key, …)`), hanya kolom kunci (mis. `tindakan`) yang wajib; sesudahnya `editingKey = $key` supaya simpan dua kali tidak membuat entri kembar; **tetap di form** |
| TTD petugas | validasi penuh → stempel → `persistEntry` → `cancelEdit()` (balik ke daftar). Entri final ditolak `persistEntry` (harus Buka Kunci dulu) |
| Footer | `<x-modul-dokumen.footer :formulir="$this->diForm()" :terkunci :bisaSimpan :mengedit="(bool) $editingKey">petunjuk</…>` — layar form: **Kembali ke Daftar** + **Simpan Draft / Simpan Perubahan** (`saveDraft`); layar daftar: **Tutup** + **Isi Formulir Baru** (`tambahEntri`) |
| Aksi tabel | `<x-modul-dokumen.aksi-entri>` (§5): Lanjutkan Pengisian hanya entri draft, Buka Kunci hanya entri final di kelompok berisiko |

Modul **sekali-entri** (General Consent, Suket) tidak memakai dua layar.

---

## 6. Kartu & tab di hub

Kartu ringkas (dirender oleh komponen anaknya, di atas modal) = `<x-modul-dokumen.kartu>`:

```
[judul · badge · deskripsi (1 baris + "Selengkapnya")]              [Buka … ]
[slot ringkasan — dl di bawah judul]
[slot bawaan — pratinjau 3 entri terbaru (multi-entri), tetap tampil saat kosong]
```

```blade
<x-modul-dokumen.kartu judul="Inform Consent" :jumlah="$icCount" satuan="tindakan"
    tombol="Buka Inform Consent" :nonaktif="$disabled || !$rjNo">
    <x-slot:deskripsi>Persetujuan tindakan medis per-tindakan: …</x-slot:deskripsi>
    <div class="overflow-x-auto border rounded-2xl border-hairline dark:border-gray-700">
        <table class="ds-table ds-table-entri min-w-full">…3 entri terbaru…</table>
    </div>
</x-modul-dokumen.kartu>
```

| Prop / slot | Isi |
|---|---|
| `jumlah` + `satuan` | badge hijau "N tindakan" / kuning "Belum ada" (multi-entri). `null` = tanpa badge hitungan |
| slot `badge` | badge status khusus sekali-entri (General Consent: Terkunci / Sudah ditandatangani / Belum ditandatangani) |
| slot `deskripsi` | teks deskripsi → otomatis `x-deskripsi-ringkas` + Selengkapnya |
| slot `ringkasan` | `<dl>` ringkasan di bawah judul (General Consent: Wali · Persetujuan · Tanggal TTD · Petugas) |
| slot bawaan | pratinjau tabel / isi inline; komponen sudah memberi `mt-3 space-y-3` |
| `:tampilTombol="false"` | tanpa tombol pembuka — Suket: formulir inline di dalam kartu, tanpa modal |
| slot `tombolLain` | tombol tambahan di samping tombol pembuka |

Komponen sudah memasang `min-w-0` pada induk baris judul (tanpa itu `truncate` tidak menggigit dan
tombol "Buka …" terdorong keluar) dan `shrink-0 whitespace-nowrap` pada badge.

**Badge "ada data" di tab hub** (`⚡modul-dokumen-rj.blade.php`) — wajib untuk setiap tab:

| Tipe | Isi badge | Sumber |
|---|---|---|
| multi-entri | jumlah entri | `$this->jumlahInformConsent()` |
| sekali-entri | `&#10003;` | `$this->generalConsentTerisi()`, `$this->suketTerisi()` |

Gaya seragam `<x-badge variant="success" class="text-[10px] px-1.5 py-0">`.
Hitungannya **di method komponen**, bukan logika di `@php` template (lihat skill
`naming-conventions` §2).

---

## 6a. Komponen baku `x-modul-dokumen.*` (BAKU sejak 21 Sep 2026)

Diport dari sirus-php82 (`resources/views/components/modul-dokumen/`, 9 berkas), disesuaikan ke
siklik: `ds-table`, nama method baku (`editEntri`/`lihat`/`cetak`/`bukaKunci`/`hapus`), dialog hapus
modal, jalur hanya RJ. **Semua modul dokumen WAJIB memakainya** — markup tab/kartu/header/footer/tabel
manual dilarang; kalau butuh variasi, tambah prop/slot di komponennya, jangan salin markupnya.

| Komponen | Dipakai di | Inti |
|---|---|---|
| `x-modul-dokumen.kartu` | kartu di tab hub (§6) | judul · badge · deskripsi · tombol pembuka · pratinjau |
| `x-modul-dokumen.header` | baris pertama modal | `judul ikon jalur="RJ" :jumlah :readOnly`; slot bawaan = deskripsi (>90 karakter otomatis diringkas); slot `badge`; tombol ✕ `ml-auto` |
| `x-modul-dokumen.banner` | di atas formulir | `jenis="terkunci\|lihat\|lanjut"`; kondisi `@if` tetap di modul; slot = teks khusus |
| `x-modul-dokumen.tabel-daftar` | layar daftar (§5) | `:kolom` → thead; slot = `<tbody>` per entri |
| `x-modul-dokumen.baris-kosong` | `@empty` tabel | `:kolom="N"` colspan |
| `x-modul-dokumen.status-entri` | kolom Status & pratinjau | `:final` → Terkunci / Draft |
| `x-modul-dokumen.status-ttd` | kolom Petugas (TTD), rincian, pratinjau | `:nama` / `:sudah` / `:waktu` / `gaya` |
| `x-modul-dokumen.aksi-entri` | sel Aksi (§5) | Lanjutkan · Lihat · Cetak │ Buka Kunci · Hapus, Gate di dalam |
| `x-modul-dokumen.footer` | footer modal **dua layar** (§5b) | `:formulir :terkunci :bisaSimpan :mengedit`; slot = petunjuk; modul sekali-entri (General Consent) memakai footer sendiri: Tutup · Cetak · Simpan Draft |

Susunan modal baku: `header` → display pasien (`px-4`) → isi `flex-1 px-4 py-4 bg-surface-soft/70`
→ `footer` sticky. Susunan kartu di tab: `[judul · badge · deskripsi 1 baris] [Buka …]` + pratinjau.

Jebakan yang sudah ditemui:
- Prop `judul`/`tombol` di-escape → tulis `&` asli, bukan `&amp;`. Slot (deskripsi) = HTML → `&amp;` benar.
- Atribut `wire:click` Lanjut/Lihat/Cetak di `aksi-entri` ditulis literal; `action` Buka Kunci/Hapus
  boleh binding karena `x-confirm-button` memakainya sebagai string, bukan atribut HTML.
- `x-modul-dokumen.status-ttd :nama` untuk entri draft **harus dikirim kosong** oleh pemanggil —
  komponen tidak tahu status final.
- Kelas Tailwind komponen ikut dikompilasi karena `tailwind.config.cjs` memindai `resources/views/**`;
  sesudah menambah kelas baru jalankan `npm run build` dan cek `public/build/assets/app-*.css`.

---

## 7. Keadaan modul yang ada sekarang + backlog

Tiga modul RJ sudah diselaraskan ke §3–§6a (komponen baku `x-modul-dokumen.*` sejak 21 Sep 2026), dan modul multi-entri sudah dua layar (§5b):

| Modul | Dua layar? | Catatan |
|---|---|---|
| Surat Keterangan (`suket`) | — (sekali-entri, tak perlu) | 2 sub-tab (Sehat / Istirahat), `x-cetak-button` per tab; TTD di cetakan = dokter pemeriksa kunjungan, tidak ada stempel petugas di layar; viewer RM `⚡suket-view-rj` (12 Sep 2026) dua baris Sehat/Istirahat, hanya yang terisi |
| General Consent | — (sekali-entri, tak perlu) | TTD petugas = pengunci + Buka Kunci (`dokumen.bukaKunci`); form read-only saat final |
| Inform Consent | **Ya** (11 Sep 2026) | `$layar`/`$editingKey`/`diForm()`; Simpan Draft (hanya tindakan wajib) → TTD pemberi informasi = validasi penuh + kunci; Lanjutkan Pengisian; Buka Kunci per entri; tabel + footer + kartu = komponen baku (acuan kanonik) |

### Backlog (sengaja belum dikerjakan)

1. **Kelola User menyimpan TTD ke folder `ttd/`**, sedangkan data nyata di kolom
   `myuser_ttd_image` memakai `UserTtd/…`. Keduanya terbaca (`TtdUser` menangani nilai
   ber-slash apa pun), tapi dua folder untuk satu keperluan sebaiknya disatukan.
2. **Isi modal hub Modul Dokumen sudah lazy** (`@if ($rjNo)` di `⚡modul-dokumen-rj`, anak memuat
   dari prop di `mount()`), tetapi tiga tab di dalamnya masih Alpine `x-show` (semua anak mounted
   saat modal terbuka) — sengaja, karena komponen dokumen ringan (lihat `docs/standar-ui-komponen.md` §1b).

---

## 8. Verifikasi

```bash
php artisan view:cache && php artisan view:clear      # EXIT 0 = pipeline Blade asli lolos
```

`php -l` **tidak cukup** untuk Blade — ia lolos walau struktur tag kacau. Hitung
keseimbangan tag per berkas yang diedit (`@if`/`@endif`, `@can`/`@endcan`,
`@forelse`/`@endforelse`, `<x-modal`/`</x-modal`) dan buktikan lewat **hasil render**
Livewire, bukan urutan baris di berkas. Saat menguji: **jangan** memanggil `save()` —
isi daftar entri lewat `->set('consentList', $entriPalsu)` supaya DB tidak tersentuh.
