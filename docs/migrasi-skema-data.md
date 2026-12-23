# Riwayat migrasi skema & data siklik

Catatan untuk developer: **apa yang sudah berubah di Oracle (DDL) dan di isi data (JSON CLOB), di lingkungan mana
sudah dijalankan, dan skrip mana yang harus dijalankan di server lain.** Halaman web: menu Sistem → Struktur Tabel →
*Riwayat Migrasi* (membaca berkas ini).

> **Sejak 3 Des 2026 semua skrip DDL di bawah digabung jadi SATU skrip** `database/sql/upgrade-produksi/upgrade_siklik_php82.sql`
> (urutan & langkah artisan di kepala skripnya; aman dijalankan ulang). Kolom "Skrip" menunjuk bagian di skrip itu.
> Instalasi schema kosong: `database/sql/create-siklik/`. Berkas-berkas kecil lama hanya ada di riwayat git.

Legenda status: ✅ sudah dijalankan · ⏳ belum · — tidak perlu.

## 1. DDL (struktur)

| Tgl | Perubahan | Skrip / perintah | Dev (127.0.0.1) | Produksi | Catatan |
|---|---|---|---|---|---|
| 2026-12-05 | Data akun Pelunasan Kapitasi BPJS: akun `4103 PENDAPATAN KAPITASI BPJS` (grup 4, K), cara bayar `KAP` (nonaktif, akun 4103 — penutup nota BPJS), Kas TU `KAP` PENCAIRAN KAPITASI BPJS (CI, akun 4103) | `database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 4j)` (idempoten) | ✅ | ⏳ | Wajib sebelum menu Keuangan → Pelunasan Kapitasi BPJS dipakai. `create-siklik/` tanpa data: instalasi baru jalankan blok 4j juga |
| 2026-12-03 | PRIMARY KEY 12 tabel yang belum punya (`docs/audit-skema.md` §3); PASIEN dapat kolom `ID` + `PASIEN_SEQ` + trigger `PASIEN_BIR`; racikan `RJ_NO, RJOBAT_DTL` (nomor lama dipakai ulang lintas kunjungan); view INVALID dikompilasi ulang di akhir | `database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 5)` (SQL*Plus, idempoten) | ✅ | ⏳ | ORA-02437 = ada kembar di DB target, rapikan dulu (query di kepala skrip) |
| 2026-12-03 | Nomor racikan `SKTXN_RJOBATRACIKANS.RJOBAT_DTL` jadi unik seluruh tabel (= sirus): siklik-lite memberi nomor per kunjungan (nomor 1 = 1.277 baris) → baris kembar diberi nomor baru `max+1…`, JSON `eresepRacikan[].rjObatDtl` ikut; lalu PK pindah ke `RJOBAT_DTL` | **sesudah** baris PK di atas: `php artisan siklik:upgrade-data --langkah=racikan` (uji) → `--jalankan` (peta lama→baru ke `storage/app/migrasi/racikan-dtl-*.csv`) → `database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 6)` (menolak jalan bila masih kembar) | ✅ (5.750 baris / 1.294 kunjungan; backup `BAK_RJOBATRACIKANS_1203`, `BAK_RJHDRS_JSON_1203`) | ⏳ | Backup dulu (CTAS kedua tabel seperti dev). Sesudahnya siklik-lite tak bisa simpan racikan (sudah pensiun) |
| 2026-12-03 | Buang 133 synonym nama lama (siklik-lite sudah tidak dipakai); prosedur `TK_BACKUP_DB` ditulis ulang ke `SKMST_IDENTITASES` | `database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 1)05_drop_synonym_legacy.sql` (SQL*Plus) | ✅ | ⏳ | Setelah ini nama lama (`LBMST_*` dll.) bisa jatuh ke synonym PUBLIK schema lain — kode hanya boleh memakai nama SK |
| 2026-12-03 | Satukan folder TTD petugas ke `storage/app/public/ttd/` (dari `UserTtd/`) | `php artisan siklik:upgrade-data --langkah=ttd` (uji) lalu `--jalankan` | — berkas tak ada di dev | ⏳ | Berkas yang tidak ditemukan tidak diubah kolomnya (dilaporkan) |
| 2026-12-01 | Lab Semikuantitatif: tabel `SKMST_CLABITEM_KATEGORIS` (FK CASCADE ke item), `SKMST_CLABITEMS.NILAI_KRITIS`, `NORMAL_M/F` 50→100, backup `BAK_SKMST_CLABITEMS_LAB1201`; data: kategori 31 item / 125 baris dari sirus (kode & nama sama; dilewati PE00113, PR00148–150 karena nama beda), `lowhigh_status='K'` 31 item, batas 0-0 item non-Kuantitatif dikosongkan (10 item) | `database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 4d)` (SQL*Plus, idempoten) | ✅ | ⏳ | Hasil lama TIDAK dihitung ulang. Kode jalan sebelum DDL (kategori dibaca kosong), tapi simpan item Semikuantitatif butuh DDL. Lihat `docs/laborat-architecture.md` |
| 2026-12-01 | `SKTXN_CHECKUPHDRS.CHECKUP_KESIMPULAN VARCHAR2(4000)` — bersyarat (hanya bila belum ada). Hilang di DB dev → cetak hasil lab & simpan kesimpulan ORA-00904; siklik-lite membacanya, jadi di produksi kemungkinan sudah ada | `database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 4a)` (PL/SQL, idempoten) | ✅ | ⏳ cek dulu | Jalankan lewat SQL*Plus; lewat PDO buang baris `/` |
| 2026-12-01 | `SKTXN_RCVHDRNONS.CHECK_BOXSTATUS VARCHAR2(3)`, `VCOUNT NUMBER` (bersyarat; sama dengan SKTXN_RCVHDRS) — tanpa ini Pembayaran Hutang Non-Medis ORA-00904 saat memilih supplier | `database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 4c)` (PL/SQL, idempoten) | ✅ | ⏳ | Fitur ini hanya di siklik-php82, jadi di produksi kemungkinan belum ada |
| 2026-12-01 | Cabut FK tahap 3 yang salah `RJOBATRACIKANS_RJOBAT_DTL_FK` (racikan memberi nomor RJOBAT_DTL sendiri, bukan rujukan ke obat) — memblokir hapus obat Administrasi RJ (ORA-02292) & bisa menggagalkan simpan racikan (ORA-02291) | `database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 3)04_drop_fk_racikan_salah.sql` (PL/SQL, idempoten) | ✅ | ⏳ | 01_fk_implisit.sql ikut dikomentari supaya tak dibuat lagi |
| 2026-09-21 | Tabel `SKTXN_TTDS` + `SEQ_TTDS` + index `SKTXN_TTDS_REG_NO_IX` (gambar TTD pasien/wali/saksi; JSON kunjungan menyimpan referensi `TTD:<no>`) | `database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 2)` (= bundle fitur lanjutan §08) | ✅ | ⏳ | Sebelum tabel ada, TTD tetap inline (`TtdPasien::tabelTersedia()`); data lama tidak dimigrasi. Tanpa bagian DROP (bukti tanda tangan) |
| 2026-09-11 | Rename prefix tabel/view `DI/IM/LB/RS/SC/TK` → `SKMST_/SKTXN_/SKACC_/SKVIEW_` (93 tabel, 40 view), synonym nama lama untuk siklik-lite, constraint/index `AKAR_KOLOM_PK/FK/UK/IX` | `php artisan siklik:ddl-rename --prefix=SK` → `database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 1)01…04` (SQL*Plus) | ✅ | ⏳ | Generator dijalankan terhadap DB target dulu. Kode sejak commit `4f4a4be` hanya kenal nama SK. `05_drop_synonym_legacy.sql` hanya setelah siklik-lite pensiun |
| 2026-09-11 | 39 FK relasi implisit + 42 index kolom FK; drop 27 PL/SQL INVALID (BRPROC_*, APEX); drop 43 sequence tak terpakai | `php artisan siklik:audit-skema` → `database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 3)01…03` | ✅ | ⏳ | Laporan `docs/audit-skema.md`. 3 FK NOVALIDATE (ada baris yatim). Rollback `99_rollback.sql` |
| 2026-06 | Bundle fitur lanjutan: `SKMST_SIGNA_CATATANS`, 6 tabel non-medis + view, `USERS.LAST_SEEN_*` | `database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 2)` §01–04 | ✅ (11 Sep) | ⏳ cek | Idempoten; nama index `SIGNA_CATATANS_ACTIVE_IX` (yang lama 31 karakter gagal) |
| 2026-09-11 | `SKMST_PRODUCTS.PRODUCT_ID_SATUSEHAT`, `PRODUCT_NAME_SATUSEHAT` (KFA) | `database/sql/upgrade-produksi/upgrade_siklik_php82.sql (bagian 2)` (= bundle §05) | ✅ | ⏳ | Tanpa ini MedicationRequest/Dispense ke SATUSEHAT 0 item. Isi lewat Master Obat |
| 2026-09-11 | `SKMST_RADIOLOGIS.LOINC_CODE/LOINC_DISPLAY` | `upgrade_siklik_php82.sql bagian 2` (= bundle §06) | — sudah ada dari `install_bundle_satusehat.sql` | ⏳ cek | 127/136 terisi di dev |
| 2026-09-11 | `SKTXN_CHECKUPHDRS.KLINIS_DESC` (keterangan klinis order lab); `SKTXN_RJRADS.KLINIS_DESC` sudah ada (4000) | `upgrade_siklik_php82.sql bagian 2` (= bundle §07) | ✅ | ⏳ | Form order lab/radiologi mewajibkannya; sebelum kolom ada, form tetap bisa simpan (guard `KolomOpsional`) |
| 2026-04/05 | Tabel sistem Laravel/Spatie, `REF_BPJS_TABLE`, `USERS.KASIR_ID`, `TKTXN_SOWHS` | `database/sql/install_bundle.sql` | ✅ | ✅ | Mandatory |
| 2026-05/06 | LOINC/SNOMED master + kolom LOINC lab/radiologi | `database/sql/install_bundle_satusehat.sql` | ✅ | ✅ | Opsional (SATUSEHAT) |

Cara memeriksa server lain: `php artisan siklik:audit-skema` (laporan `docs/audit-skema.md`) dan halaman Struktur Tabel
(membaca data dictionary langsung).

## 2. Data (isi JSON CLOB `SKTXN_RJHDRS.DATADAFTARPOLIRJ_JSON`)

| Tgl | Node | Bentuk lama → baru | Cara | Dev | Produksi | Rollback |
|---|---|---|---|---|---|---|
| 2026-09-21 | `generalConsentPasienRJ.clauseVersion` | — (key baru: versi teks klausul, `v2` untuk record baru; record lama tanpa key dirender `v1` = redaksi cetakan lama) | stempel saat simpan (`GeneralConsentClause::versiUntukRecord`), tanpa migrasi | — | — | tidak perlu |
| 2026-09-21 | `generalConsentPasienRJ.signature`, `informConsentPasienRJ[].signature` / `signatureSaksi` | data-URL base64 inline (±27 KB) → referensi `TTD:<no>` ke `SKTXN_TTDS`; nilai lama tetap inline | **tanpa migrasi** — dua format dibaca `App\Support\TtdPasien::sumberGambar()`; TTD baru langsung ke tabel begitu DDL terpasang | — | — | tidak perlu (baris tabel tak pernah dihapus) |
| 2026-09-11 | `anamnesa.alergi` | teks bebas ("-", "tidak ada", kosong) → `adaAlergi` Ya/Tidak + SNOMED 716186003 | **saat dibuka** di anamnesa (`C10AllergyIntoleranceSnomed::normalisasi`), bukan migrasi massal; record yang belum dibuka tetap lama dan tetap terbaca (`untukCetak`) | — | — | tidak perlu |
| 2026-09-12 | `anamnesa.alergi.alergiMakanan` (legacy siklik-lite, 20.787 kunjungan) vs `alergiMakan` (kode baru, 420) | key lama tetap ada; **pembaca dua key** `App\Support\Terminologi\AlergiPcare` (form anamnesa saat dibuka, payload PCare `buildKunjunganPayload`); saat simpan key lama dicerminkan dari key baru bila record punya key lama | **tanpa migrasi** (siklik-lite masih membaca key lama); drop key lama = setelah legacy pensiun | — | — | tidak perlu |
| 2026-09-11 | `pemeriksaan.tandaVital.tingkatKesadaran` | tiga bentuk nilai (kode BPJS `01`, teks lama `Sadar Baik / Alert`, kosong) | dibaca apa adanya (`C03ObservationNyeriKesadaran::labelKesadaran`), belum dimigrasi | — | — | — |
| 2026-09-11 | `penilaian.resikoJatuh` | objek legacy siklik-lite `{skalaMorse{…Score}, skalaHumptyDumpty{…Score}}` → list entri `[{tglPenilaian, petugasPenilai, resikoJatuh{resikoJatuhMetode{resikoJatuhMetode, resikoJatuhMetodeScore, dataResikoJatuh}, kategoriResiko}}]`; kategori dihitung ulang ambang form baru (Morse ≥45 Tinggi, ≥25 Sedang); yang kosong → `[]` | `php artisan siklik:upgrade-data --langkah=json-emr` (uji) lalu `--jalankan`; aturan di `App\Support\PenilaianLegacy` (dipakai juga saat form dibuka) | ✅ (2 konversi, 13.759 → []) | ⏳ | salinan asli `penilaian.resikoJatuhLegacy` + penanda `migrasiPenilaian`; `--rollback --jalankan` |
| 2026-09-11 | `penilaian.nyeri` | objek legacy `{vas{vas}, pencetus, durasi, lokasi}` (hanya VAS yang pernah aktif) → list entri VAS `[{tglPenilaian, nyeri{nyeriMetode{VAS, skor, dataNyeri}, nyeriKet, pencetus, durasi, lokasi}}]` | sama (`siklik:upgrade-data --langkah=json-emr`) | ✅ (11 konversi, sisanya → []) | ⏳ | `penilaian.nyeriLegacy`; `--rollback --jalankan` |
| 2026-09-11 | `penilaian.{dekubitus,statusPediatrik,fisik,diagnosis}` | objek boilerplate legacy → `[]` bila kosong; bila berisi dibiarkan & dilaporkan (Norton ≠ Braden) | sama | ✅ (semua kosong) | ⏳ | tidak perlu (tak ada isi) |
| 2026-09-11 | `eresep`, `diagnosis` (top-level) | list berlubang tersimpan sebagai objek `{0,3,4}` (hapus tanpa reindex di siklik-lite) → `array_values` | sama | ✅ (186 + 44 baris) | ⏳ | tidak perlu (urutan saja) |
| 2026-09-11 | `satusehat` | — (node baru: `encounterId`, `conditionIds[]`, …, `medicationRequestItems[]`, `labKirim{}`, `radKirim{}`) | ditulis kartu Kirim SATUSEHAT | — | — | — |
| 2026-09-11 | `rujukanKompetensi` | — (node baru panel Rujukan Berbasis Kompetensi) | ditulis panel EMR tab Tindak Lanjut | — | — | — |

Kunci EMR yang benar (sumber tunggal: `app/Http/Traits/Txn/Rj/EmrCompletenessRJTrait.php` + skill `satusehat-kirim`):
`diagnosis[]{icdX|diagId,diagDesc}`, `procedure[]{procedureId,procedureDesc}`, `pemeriksaan.tandaVital.{sistolik,distolik,frekuensiNadi,suhu,frekuensiNafas,spo2,tingkatKesadaran(kode BPJS kdSadar)}`,
`anamnesa.keluhanUtama.snomedCode`, `anamnesa.alergi.{adaAlergi,alergi,snomedCode}`, `eresep[]{productId,qty}`, `eresepRacikan[]{noRacikan,…}`, `telaahResep` (10 butir), `taskIdPelayanan.taskId1..7,99`.

## 3. Log eksekusi migrasi data

Diisi otomatis oleh `siklik:upgrade-data --langkah=json-emr` (mode nyata) — jangan diedit manual.

<!-- LOG-MIGRASI-JSON:awal -->
| Tgl | Host DB | Mode | Diproses | Diubah | RJ konversi | Nyeri konversi | eresep reindex | diagnosis reindex | Berisi dibiarkan | Rusak |
|---|---|---|---|---|---|---|---|---|---|---|
| 2026-09-11 20:45 | 127.0.0.1 | migrasi v1 | 13990 | 13990 | 2 | 11 | 186 | 44 | 0 | 0 |
<!-- LOG-MIGRASI-JSON:akhir -->

## 4. Konfigurasi `.env` yang wajib ada di server baru

| Kunci | Nilai | Sejak | Alasan |
|---|---|---|---|
| `APP_TIMEZONE` | `Asia/Jakarta` | 2026-09-11 | waktu ISO8601 ke SATUSEHAT `+07:00` (dulu UTC, meleset 7 jam) |
| `SISRUTE_URL`, `SISRUTE_CONS_ID`, `SISRUTE_SECRET_KEY`, `SISRUTE_USER_KEY`, `SISRUTE_USERNAME`, `SISRUTE_PASSWORD`, `SISRUTE_SIMULASI` | lihat `.env.example` | 2026-09-11 | Rujukan Berbasis Kompetensi (pcare-sisrute-rest); simulasi = fixture tanpa jaringan |
| `BPJS_PROXY_AKTIF`, `BPJS_PROXY_URL`, `BPJS_IP_WHITELIST` | lihat `.env.example` | 2026-09-11 | whitelist IP BPJS lewat VPS proxy |
| `SATUSEHAT_PJ_LAB_DR_ID`, `SATUSEHAT_PJ_RADIOLOGI_DR_ID` | dr_id ber-IHS | 2026-09-11 | performer ServiceRequest penunjang |

## 5. Yang sengaja BELUM dimigrasi (butuh keputusan)

- Tabel tanpa PK (12) — `docs/audit-skema.md` §3.
- Synonym nama lama (`RSMST_*` dst.) masih hidup untuk siklik-lite; drop setelah legacy pensiun.
