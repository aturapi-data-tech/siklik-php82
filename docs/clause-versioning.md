# Clause Versioning — Dokumen Legal (General Consent)

Pola untuk **dokumen bertanda tangan** yang teks klausulnya bisa berubah karena kebijakan baru,
sehingga **cetak ulang record lama tetap memakai redaksi SAAT DITANDATANGANI**, bukan redaksi terbaru.
Diport dari sirus-php82 (`docs/clause-versioning.md`) pada 21 Sep 2026; di siklik baru dipakai
**General Consent RJ**. Inform Consent dan dokumen lain ikut pola sama bila teksnya kelak berubah.

## Prinsip

1. **Teks klausul per-versi di satu class registry** — `App\Support\Clause\GeneralConsentClause`,
   bukan hardcoded di komponen/cetak. Layar & cetak membaca sumber yang sama.
2. **Record menstempel `clauseVersion`** = versi berlaku saat record dibuat.
3. **Layar & cetak merender versi yang tersimpan di record**, bukan `CURRENT`.
4. Kebijakan berubah → **tambah versi baru, jangan ubah versi lama**.

## Riwayat versi General Consent RJ

| Versi | Isi | Dipakai |
|---|---|---|
| `v1` | Redaksi **cetakan lama** apa adanya: intro + pernyataan SETUJU/TIDAK + 6 butir "Saya memahami bahwa". Tanpa daftar Hak/Tanggung Jawab | record **legacy** (tanpa stempel) supaya cetak ulang persis seperti yang pernah dicetak |
| `v2` (`CURRENT`) | Redaksi klinik terpadu, **layar = cetak**: butir tumpang tindih dipindah ke daftar **Hak (8) & Tanggung Jawab (5) Pasien** (HPK), `points` tinggal persetujuan tindakan terpisah | record baru sejak 21 Sep 2026 |

> Kenapa ada v1 dan v2 sekaligus: sebelum 21 Sep 2026 **layar dan cetakan memakai teks berbeda**
> (layar = komponen `general-consent-body` beredaksi rumah sakit, cetak = redaksi klinik 6 butir).
> Tidak ada satu "teks saat TTD" yang sama untuk keduanya; yang diarsipkan/dicetak adalah cetakan,
> maka v1 = cetakan. Komponen lama dihapus.

## Komponen

### 1. Registry — `app/Support/Clause/GeneralConsentClause.php`

```php
public const CURRENT = 'v2';   // distempel utk record BARU
public const LEGACY  = 'v1';   // fallback record tanpa stempel — JANGAN null (null = CURRENT)

GeneralConsentClause::get('rj', $version);          // ['subtitle','introTemplate','agreePre','agreePost','points','hakPasien','tanggungJawabPasien']
GeneralConsentClause::versiUntukRecord($record);    // stempel → stempelnya; ada TTD/petugas tanpa stempel → LEGACY; kosong → CURRENT
```

`introTemplate` memakai placeholder `%WALI%`, `%HUB%`, `%RS%` (diisi & di-escape komponen).
Bagian dinamis (nama wali, klinik, SETUJU/TIDAK, pihak akses) **tidak** disimpan di registry.

### 2. Komponen render — `resources/views/components/consent/general-consent-rj.blade.php`

```blade
<x-consent.general-consent-rj mode="screen|print" :consent="[...]" :rsName="…" :version="…">
    {{-- slot (mode screen): form entry pihak akses; kosong → tabel read-only --}}
</x-consent.general-consent-rj>
```

`@use('App\Support\Clause\GeneralConsentClause')` (bukan FQN inline; `use` di `@php` tidak sah).
Daftar `hakPasien`/`tanggungJawabPasien` kosong (v1) → bagiannya tidak dirender.

### 3. Form — stempel & versi yang dirender

- `getDefaultGeneralConsent()` → `'clauseVersion' => GeneralConsentClause::CURRENT`.
- `rendering()` menimpa dengan `versiUntukRecord($current)` supaya record lama ber-TTD tanpa stempel
  jadi `v1`, **bukan diam-diam naik ke CURRENT** saat disimpan ulang.
- Template memakai **`:version="$this->versiKlausul()"`** — bukan `$consent['clauseVersion']`:
  data view Volt diambil **sebelum** hook `rendering()`, jadi stempel yang baru dipasang belum
  terlihat template pada request yang sama (jebakan nyata, 21 Sep 2026).
- `save()` menyalin state (termasuk `clauseVersion`) ke record.

### 4. Cetak — versi tersimpan, fallback LEGACY

```blade
<x-consent.general-consent-rj mode="print" :consent="$consent" :rsName="$rsName"
    :version="$consent['clauseVersion'] ?? GeneralConsentClause::LEGACY" />
```

**Fallback `LEGACY` (v1), bukan `null`** — `null` jatuh ke `CURRENT`, record legacy akan tercetak
dengan redaksi baru.

## Menambah versi baru (saat kebijakan berubah)

1. `registry()` → **TAMBAH** key `'v3' => ['rj' => [...]]`. **JANGAN** ubah/hapus `v1`/`v2`.
2. `const CURRENT = 'v3'`.
3. Selesai — record baru stempel v3; record lama tetap render versi tersimpannya.

## Verifikasi layar == cetak

Render kedua mode dengan `Blade::render(...)`, `strip_tags` + `html_entity_decode`, buang nomor list
(`1. `), `#`/`:`, rapatkan spasi, buang judul layar ("Formulir Persetujuan Umum … Pelayanan Rawat
Jalan") lalu bandingkan. Sisa beda yang sah hanya label kolom tabel pihak (`#` layar vs `No` cetak).

## Versioning vs snapshot

Versioning = **teks klausul** (jarang berubah, berulang di banyak record). Snapshot (salin nilai ke
record) = **data yang sering berubah** per record (tarif, fasilitas). General Consent memakai versioning.
