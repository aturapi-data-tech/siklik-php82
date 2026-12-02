<?php

namespace App\Support\Pcare;

/**
 * Pembaca TUNGGAL isi EMR Rawat Jalan (CLOB `datadaftarpolirj_json`) untuk dikirim ke PCare.
 *
 * Kenapa ada: payload pendaftaran & kunjungan PCare dulu membaca `pemeriksaanFisik.sistole`,
 * `perencanaan.kdStatusPulang`, `anamnesa.keluhanUtama` (string) — key yang TIDAK PERNAH ditulis
 * EMR siklik-php82 (diperiksa 1 Des 2026 pada 40 kunjungan BPJS terakhir: 0 berisi). Akibatnya
 * tanda vital selalu 0 → pendaftaran PCare dilewati diam-diam, dan kdStatusPulang jatuh ke
 * default '4' (Rujuk Vertikal) untuk SEMUA pasien.
 *
 * Key yang benar (ditulis tab EMR):
 *   pemeriksaan.tandaVital.{sistolik, distolik, frekuensiNadi, frekuensiNafas, suhu, tingkatKesadaran}
 *   pemeriksaan.nutrisi.{bb, tb, liPerut}
 *   anamnesa.keluhanUtama.keluhanUtama
 *   perencanaan.terapi.{terapi, terapiNonObat}
 *   perencanaan.kdStatusPulang              ← kode "Status Pulang RJ" BPJS (ref_bpjs_table); EMR kini
 *                                              menulis NAMA di perencanaan.tindakLanjut.tindakLanjut
 *
 * Key lama tetap dibaca sebagai cadangan supaya record siklik-lite tidak kosong: `pemeriksaanFisik.*`,
 * dan `perencanaan.tindakLanjut.tindakLanjut` yang dulu berisi KODE (lihat statusPulang()).
 */
final class EmrPcare
{
    /** kdStatusPulang PCare "Rujuk Vertikal" — kunjungan WAJIB lewat Sisrute/postKunjungan (RBKP). */
    public const STATUS_RUJUK_VERTIKAL = '4';

    /**
     * Status pulang yang butuh `rujukLanjut` (tujuan rujukan) tetapi belum didukung siklik:
     * 6 Rujuk Horizontal, A Rujuk Atas Permintaan Sendiri. Format resminya belum terverifikasi
     * (katalog PCare tak tersedia, referensi Provider hanya berisi RS) — keputusan user 2 Des 2026:
     * sementara semua rujukan lewat Rujukan Berbasis Kompetensi (status 4).
     */
    public const STATUS_RUJUK_BELUM_DIDUKUNG = ['6', 'A'];

    public static function rujukBelumDidukung(array $dataRJ): bool
    {
        return in_array(self::statusPulang($dataRJ), self::STATUS_RUJUK_BELUM_DIDUKUNG, true);
    }

    /**
     * Tanda vital + antropometri dalam bentuk field PCare.
     *
     * @return array{sistole:int, diastole:int, heartRate:int, respRate:int, suhu:string, kdSadar:string,
     *               beratBadan:int, tinggiBadan:int, lingkarPerut:int}
     */
    public static function tandaVital(array $dataRJ): array
    {
        $tv = (array) ($dataRJ['pemeriksaan']['tandaVital'] ?? []);
        $nutrisi = (array) ($dataRJ['pemeriksaan']['nutrisi'] ?? []);
        $lama = (array) ($dataRJ['pemeriksaanFisik'] ?? ($dataRJ['tandaVital'] ?? []));

        $kdSadar = self::teks(($tv['tingkatKesadaran'] ?? ($lama['kdSadar'] ?? '')));

        return [
            'sistole' => self::angka($tv['sistolik'] ?? null, $lama['sistole'] ?? null),
            'diastole' => self::angka($tv['distolik'] ?? null, $lama['diastole'] ?? null),
            'heartRate' => self::angka($tv['frekuensiNadi'] ?? null, $lama['nadi'] ?? null),
            'respRate' => self::angka($tv['frekuensiNafas'] ?? null, $lama['rr'] ?? ($lama['respirasi'] ?? null)),
            'suhu' => self::desimal($tv['suhu'] ?? ($lama['suhu'] ?? null)),
            // Kode Kesadaran BPJS 2 digit ('01' Compos mentis ... '04' Coma). Teks AVPU lama dipetakan
            // (KesadaranPcare); kosong / tak terpetakan (gelisah, bingung) → '01' seperti sebelumnya.
            'kdSadar' => \App\Support\Terminologi\KesadaranPcare::kode($kdSadar) ?? (preg_match('/^\d{2}$/', $kdSadar) ? $kdSadar : '01'),
            'beratBadan' => self::angka($nutrisi['bb'] ?? null, $lama['beratBadan'] ?? null),
            'tinggiBadan' => self::angka($nutrisi['tb'] ?? null, $lama['tinggiBadan'] ?? null),
            'lingkarPerut' => self::angka($nutrisi['liPerut'] ?? null, $lama['lingkarPerut'] ?? null),
        ];
    }

    /** Nama field PCare tanda vital yang wajib > 0 sebelum pendaftaran dikirim. */
    public static function tandaVitalKurang(array $dataRJ): array
    {
        $tv = self::tandaVital($dataRJ);
        $label = ['sistole' => 'Sistolik', 'diastole' => 'Diastolik', 'heartRate' => 'Nadi', 'respRate' => 'Frekuensi Nafas'];

        return array_values(array_map(fn ($k) => $label[$k], array_filter(array_keys($label), fn ($k) => $tv[$k] <= 0)));
    }

    public static function keluhan(array $dataRJ): string
    {
        $keluhan = $dataRJ['anamnesa']['keluhanUtama'] ?? '';
        if (is_array($keluhan)) {
            $keluhan = $keluhan['keluhanUtama'] ?? '';
        }
        $keluhan = self::teks($keluhan);

        return $keluhan !== '' ? $keluhan : '-';
    }

    public static function terapiObat(array $dataRJ): string
    {
        $terapi = $dataRJ['perencanaan']['terapi'] ?? '';
        if (is_array($terapi)) {
            $terapi = $terapi['terapi'] ?? '';
        }
        $terapi = self::teks(($terapi ?: ($dataRJ['perencanaan']['terapiObat'] ?? '')));

        return $terapi !== '' ? $terapi : '-';
    }

    public static function terapiNonObat(array $dataRJ): string
    {
        return self::teks(($dataRJ['perencanaan']['terapi']['terapiNonObat'] ?? ($dataRJ['perencanaan']['terapiNonObat'] ?? '')));
    }

    /**
     * Kode Status Pulang RJ BPJS dari Tindak Lanjut EMR; '' = belum diisi dokter.
     *
     * EMR sekarang menulis KODE di `perencanaan.kdStatusPulang` dan NAMA di `tindakLanjut.tindakLanjut`;
     * data lama (siklik-lite) menulis KODE di `tindakLanjut.tindakLanjut`. Jadi kdStatusPulang didahulukan —
     * dulu urutannya terbalik sehingga kunjungan baru mengirim nama ("Berobat Jalan") sebagai kode
     * (temuan 2 Des 2026).
     */
    public static function statusPulang(array $dataRJ): string
    {
        $kode = self::teks(($dataRJ['perencanaan']['kdStatusPulang'] ?? ''));
        if ($kode !== '') {
            return $kode;
        }

        $tindakLanjut = $dataRJ['perencanaan']['tindakLanjut'] ?? null;

        return self::teks((is_array($tindakLanjut) ? ($tindakLanjut['tindakLanjut'] ?? '') : ''));
    }

    /** Nomor rujukan RBKP sudah terbit (node rujukanKompetensi). */
    public static function rujukanTerbit(array $dataRJ): bool
    {
        return self::teks(($dataRJ['rujukanKompetensi']['hasil']['noRujukanSatuSehat'] ?? '')) !== '';
    }

    /**
     * Kunjungan ini dirujuk vertikal → jalurnya Sisrute/postKunjungan, BUKAN endpoint `kunjungan`.
     * Benar bila dokter memilih Rujuk Vertikal ATAU rujukan RBKP sudah terbit.
     */
    public static function dirujukVertikal(array $dataRJ): bool
    {
        return self::statusPulang($dataRJ) === self::STATUS_RUJUK_VERTIKAL || self::rujukanTerbit($dataRJ);
    }

    /** Status kirim PCare tersimpan (pcarePendaftaran / pcareKunjungan) sukses? */
    public static function terkirim(array $dataRJ, string $node): bool
    {
        $code = $dataRJ['taskIdPelayanan'][$node]['code'] ?? '';

        return $code == 200 || $code == 201;
    }

    /**
     * No. kunjungan PCare ASLI (terbitan BPJS). Dulu dikarang `'RJ-' . rjNo` — PCare tidak
     * mengenalnya, jadi edit/hapus kunjungan pasti gagal.
     */
    public static function noKunjungan(array $dataRJ): string
    {
        $tersimpan = self::teks(($dataRJ['taskIdPelayanan']['pcareKunjungan']['noKunjungan'] ?? ''));
        if ($tersimpan !== '') {
            return $tersimpan;
        }

        $dariRespons = self::nomorDariRespons($dataRJ['taskIdPelayanan']['pcareKunjungan']['response'] ?? null, 'noKunjungan');
        if ($dariRespons !== '') {
            return $dariRespons;
        }

        return self::teks(($dataRJ['rujukanKompetensi']['hasil']['noKunjunganPcare'] ?? ''));
    }

    public static function noUrut(array $dataRJ): string
    {
        $tersimpan = self::teks(($dataRJ['taskIdPelayanan']['pcarePendaftaran']['noUrut'] ?? ''));

        return $tersimpan !== ''
            ? $tersimpan
            : self::nomorDariRespons($dataRJ['taskIdPelayanan']['pcarePendaftaran']['response'] ?? null, 'noUrut');
    }

    /**
     * PCare membalas nomor terbitan sebagai `{"field":"noKunjungan","message":"0114U..."}` —
     * kadang objek tunggal, kadang dibungkus array. Ambil `message` milik field yang diminta.
     */
    public static function nomorDariRespons(mixed $response, string $field): string
    {
        if (!is_array($response)) {
            return '';
        }
        if (isset($response['field'])) {
            $response = [$response];
        }
        foreach ($response as $baris) {
            if (is_array($baris) && ($baris['field'] ?? '') === $field) {
                return self::teks(($baris['message'] ?? ''));
            }
        }

        return '';
    }

    /**
     * Teks daun EMR: hanya skalar yang dibaca. JSON EMR rusak/lama bisa menaruh array di posisi teks —
     * dulu "Array to string conversion" (500) atau terkirim ke PCare sebagai "Array" (temuan tes properti).
     */
    private static function teks(mixed $nilai): string
    {
        return is_scalar($nilai) ? trim((string) $nilai) : '';
    }

    private static function angka(mixed $nilai, mixed $cadangan = null): int
    {
        $pakai = (is_numeric($nilai) && (float) $nilai > 0) ? $nilai : $cadangan;

        return is_numeric($pakai) ? (int) round((float) $pakai) : 0;
    }

    private static function desimal(mixed $nilai): string
    {
        $teks = str_replace(',', '.', self::teks($nilai));

        // Jangan mengarang suhu (dulu default '36.5'): data klinis yang tak diukur dikirim kosong.
        return is_numeric($teks) ? (string) (float) $teks : '';
    }
}
