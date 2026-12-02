<?php

namespace Tests\Unit\Properti;

use App\Support\Pcare\EmrPcare;
use PHPUnit\Framework\TestCase;
use Tests\Support\Acak;

/**
 * Properti App\Support\Pcare\EmrPcare — pembaca tunggal EMR RJ → PCare.
 *
 * Bug yang dijaga: commit 8960bd7 — payload PCare membaca key EMR yang tak pernah ditulis
 * (`pemeriksaanFisik.*`, `perencanaan.kdStatusPulang`) → tanda vital 0 dan kdStatusPulang
 * selalu jatuh ke '4' (Rujuk Vertikal) untuk SEMUA pasien.
 */
class EmrPcareTest extends TestCase
{
    private const N = 500;

    /** Daun yang dibaca EmrPcare (key baru, ditulis tab EMR siklik-php82). */
    private const DAUN_BARU = [
        'pemeriksaan.tandaVital.sistolik', 'pemeriksaan.tandaVital.distolik', 'pemeriksaan.tandaVital.frekuensiNadi',
        'pemeriksaan.tandaVital.frekuensiNafas', 'pemeriksaan.tandaVital.suhu', 'pemeriksaan.tandaVital.tingkatKesadaran',
        'pemeriksaan.tandaVital.gda', 'pemeriksaan.nutrisi.bb', 'pemeriksaan.nutrisi.tb', 'pemeriksaan.nutrisi.liPerut',
        'anamnesa.keluhanUtama.keluhanUtama', 'perencanaan.terapi.terapi', 'perencanaan.terapi.terapiNonObat',
        // Kode Status Pulang — EMR sejak 12cf131 (Apr 2026) menulis KODE di sini, NAMA di tindakLanjut.
        'perencanaan.kdStatusPulang',
        'rujukanKompetensi.hasil.noRujukanSatuSehat', 'rujukanKompetensi.hasil.noKunjunganPcare',
        'taskIdPelayanan.pcareKunjungan.code', 'taskIdPelayanan.pcareKunjungan.noKunjungan',
        'taskIdPelayanan.pcarePendaftaran.code', 'taskIdPelayanan.pcarePendaftaran.noUrut',
    ];

    /** Key lama (siklik-lite) — hanya cadangan. */
    private const DAUN_LAMA = [
        'pemeriksaanFisik.sistole', 'pemeriksaanFisik.diastole', 'pemeriksaanFisik.nadi', 'pemeriksaanFisik.rr',
        'pemeriksaanFisik.respirasi', 'pemeriksaanFisik.suhu', 'pemeriksaanFisik.kdSadar', 'pemeriksaanFisik.beratBadan',
        'pemeriksaanFisik.tinggiBadan', 'pemeriksaanFisik.lingkarPerut',
        'tandaVital.sistole', 'tandaVital.diastole', 'tandaVital.nadi', 'tandaVital.suhu', 'tandaVital.kdSadar',
        // siklik-lite menulis KODE status pulang di tindakLanjut.tindakLanjut.
        'perencanaan.tindakLanjut.tindakLanjut', 'perencanaan.terapiObat', 'perencanaan.terapiNonObat',
    ];

    /** Simpul tengah yang kadang dirusak jadi skalar. */
    private const SIMPUL = [
        'pemeriksaan', 'pemeriksaan.tandaVital', 'pemeriksaan.nutrisi', 'anamnesa', 'anamnesa.keluhanUtama',
        'perencanaan', 'perencanaan.terapi', 'perencanaan.tindakLanjut', 'pemeriksaanFisik', 'tandaVital',
        'rujukanKompetensi', 'rujukanKompetensi.hasil', 'taskIdPelayanan', 'taskIdPelayanan.pcareKunjungan',
    ];

    private const KODE_STATUS_PULANG = ['0', '1', '2', '3', '4', '6', '9', 'A'];

    // ---------------------------------------------------------------- generator

    /** EMR acak: daun selalu skalar, simpul tengah kadang skalar (rusak). */
    private static function emrAcak(bool $denganLama = true, bool $daunBolehArray = false): array
    {
        $emr = [];
        $daunList = $denganLama ? array_merge(self::DAUN_BARU, self::DAUN_LAMA) : self::DAUN_BARU;
        foreach ($daunList as $jalur) {
            if (Acak::bool(55)) {
                $nilai = str_contains($jalur, 'tindakLanjut') || str_contains($jalur, 'kdStatusPulang')
                    ? (Acak::bool(70) ? Acak::spasi() . Acak::pilih(self::KODE_STATUS_PULANG) . Acak::spasi() : Acak::skalar())
                    : Acak::skalar();
                if ($daunBolehArray && Acak::bool(15)) {
                    $nilai = Acak::bersarang(['a', 'b', 'keluhanUtama', 'terapi'], 1);
                }
                $emr = Acak::pasang($emr, $jalur, $nilai);
            }
        }
        foreach (['taskIdPelayanan.pcareKunjungan.response', 'taskIdPelayanan.pcarePendaftaran.response'] as $jalur) {
            if (Acak::bool(40)) {
                $emr = Acak::pasang($emr, $jalur, self::responsAcak());
            }
        }
        foreach (self::SIMPUL as $jalur) {
            if (Acak::bool(6)) {
                $emr = Acak::pasang($emr, $jalur, Acak::skalar());
            }
        }

        return $emr;
    }

    private static function barisRespons(): array
    {
        $baris = [];
        if (Acak::bool(90)) {
            $baris['field'] = Acak::pilih(['noKunjungan', 'noUrut', 'kdTindakanSK', Acak::teks(5)]);
        }
        if (Acak::bool(90)) {
            $baris['message'] = Acak::pilih([Acak::teks(10), Acak::spasi() . Acak::teks(8, 'ABCU0123456789') . Acak::spasi(), mt_rand(1, 99)]);
        }

        return $baris;
    }

    private static function responsAcak(): mixed
    {
        return match (mt_rand(0, 3)) {
            0 => Acak::skalar(),
            1 => self::barisRespons(),
            default => array_map(fn () => Acak::bool(85) ? self::barisRespons() : Acak::skalar(), range(1, mt_rand(0, 4))),
        };
    }

    // ---------------------------------------------------------------- properti

    /** EMR sampah (daun skalar apa saja, simpul tengah dirusak): tak ada yang melempar/warning & tipe keluaran sesuai docblock. */
    public function test_emr_sampah_tidak_melempar_dan_tipe_keluaran_terjaga(): void
    {
        Acak::untukSetiap(self::N * 2, fn () => self::emrAcak(), function (array $emr) {
            $tv = EmrPcare::tandaVital($emr);
            $this->assertSame(
                ['sistole', 'diastole', 'heartRate', 'respRate', 'suhu', 'kdSadar', 'beratBadan', 'tinggiBadan', 'lingkarPerut'],
                array_keys($tv)
            );
            foreach (['sistole', 'diastole', 'heartRate', 'respRate', 'beratBadan', 'tinggiBadan', 'lingkarPerut'] as $k) {
                $this->assertIsInt($tv[$k], $k);
            }
            $this->assertMatchesRegularExpression('/^\d{2}$/', $tv['kdSadar']);
            $this->assertTrue($tv['suhu'] === '' || is_numeric($tv['suhu']), 'suhu kosong atau angka');

            $kurang = EmrPcare::tandaVitalKurang($emr);
            $this->assertTrue(array_is_list($kurang));

            $this->assertNotSame('', EmrPcare::keluhan($emr));
            $this->assertNotSame('', EmrPcare::terapiObat($emr));
            $this->assertIsString(EmrPcare::terapiNonObat($emr));
            $status = EmrPcare::statusPulang($emr);
            $this->assertSame(trim($status), $status);
            $this->assertIsBool(EmrPcare::rujukanTerbit($emr));
            $this->assertIsBool(EmrPcare::dirujukVertikal($emr));
            $this->assertIsBool(EmrPcare::terkirim($emr, 'pcareKunjungan'));
            $this->assertSame(trim(EmrPcare::noKunjungan($emr)), EmrPcare::noKunjungan($emr));
            $this->assertSame(trim(EmrPcare::noUrut($emr)), EmrPcare::noUrut($emr));
        });
    }

    /**
     * EMR dengan ARRAY di posisi daun (mis. keluhanUtama.keluhanUtama = {...}) — bentuk yang tidak
     * ditulis form, tapi CLOB bisa berisi apa saja. Pembaca tidak boleh melempar / warning.
     *
     * DULU TEMUAN (diperbaiki 1 Des 2026): setiap daun yang di-cast (string) memicu "Array to string conversion" — di Laravel
     * menjadi ErrorException (request 500); tanpa handler, PCare menerima teks "Array".
     * Contoh terkecil: ['pemeriksaanFisik' => ['kdSadar' => []]] → tandaVital() melempar.
     */
    public function test_emr_dengan_array_di_posisi_daun_tidak_melempar(): void
    {
        Acak::untukSetiap(self::N * 2, fn () => self::emrAcak(true, true), function (array $emr) {
            EmrPcare::tandaVital($emr);
            EmrPcare::keluhan($emr);
            EmrPcare::terapiObat($emr);
            EmrPcare::terapiNonObat($emr);
            EmrPcare::statusPulang($emr);
            EmrPcare::dirujukVertikal($emr);
            EmrPcare::noKunjungan($emr);
            EmrPcare::noUrut($emr);
            $this->addToAssertionCount(1);
        });
    }

    /**
     * Temuan 2 Des 2026: kode Status Pulang dibaca dari `perencanaan.kdStatusPulang` (EMR menulis KODE di
     * sana dan NAMA di `tindakLanjut.tindakLanjut`). Bila terisi, isi tindakLanjut apa pun — nama "Berobat
     * Jalan", kode lama, sampah — tidak berpengaruh. Dulu (8960bd7) urutannya terbalik → PCare menerima nama.
     */
    public function test_status_pulang_dibaca_dari_kd_status_pulang(): void
    {
        Acak::untukSetiap(self::N, function () {
            $kode = Acak::bool(80) ? Acak::pilih(self::KODE_STATUS_PULANG) : Acak::teks(4, 'ABCDEFGH0123456789', 1);
            $emr = Acak::pasang(self::emrAcak(), 'perencanaan.kdStatusPulang', Acak::spasi() . $kode . Acak::spasi());

            return [$emr, $kode];
        }, function (array $kasus) {
            [$emr, $kode] = $kasus;
            $this->assertSame($kode, EmrPcare::statusPulang($emr));
            foreach ([null, 'Berobat Jalan', 'Rujuk Vertikal', '4', ' 4 ', '0', Acak::skalar()] as $lain) {
                $emrLain = $lain === null
                    ? Acak::buang($emr, 'perencanaan.tindakLanjut.tindakLanjut')
                    : Acak::pasang($emr, 'perencanaan.tindakLanjut.tindakLanjut', $lain);
                $this->assertSame($kode, EmrPcare::statusPulang($emrLain), 'isi tindakLanjut ikut berpengaruh');
            }
        });
    }

    /**
     * Bug 8960bd7 (inti): EMR seperti yang ditulis siklik-php82 (tanpa key lama, tanpa rujukan RBKP)
     * dengan Tindak Lanjut selain '4' TIDAK boleh dianggap rujuk vertikal.
     */
    public function test_emr_baru_tanpa_rujuk_vertikal_tidak_dianggap_rujuk(): void
    {
        Acak::untukSetiap(self::N, function () {
            $emr = Acak::buang(self::emrAcak(false), 'rujukanKompetensi');

            // Status non-4 di kdStatusPulang; tindakLanjut berisi NAMA (seperti tulisan EMR) — termasuk
            // "Rujuk Vertikal" sebagai nama: tetap bukan kode '4'.
            $emr = Acak::pasang($emr, 'perencanaan.tindakLanjut.tindakLanjut', Acak::pilih(['Berobat Jalan', 'Sembuh', 'Rujuk Vertikal']));

            return Acak::pasang($emr, 'perencanaan.kdStatusPulang', Acak::pilih(['0', '1', '2', '3', '6', '9', 'A']));
        }, function (array $emr) {
            $this->assertFalse(EmrPcare::dirujukVertikal($emr));
            $this->assertNotSame(EmrPcare::STATUS_RUJUK_VERTIKAL, EmrPcare::statusPulang($emr));
        });
    }

    /** dirujukVertikal ⇔ statusPulang === STATUS_RUJUK_VERTIKAL ∨ rujukanTerbit (docblock). */
    public function test_dirujuk_vertikal_setara_status_4_atau_rujukan_terbit(): void
    {
        Acak::untukSetiap(self::N * 2, fn () => self::emrAcak(), function (array $emr) {
            $harap = EmrPcare::statusPulang($emr) === EmrPcare::STATUS_RUJUK_VERTIKAL || EmrPcare::rujukanTerbit($emr);
            $this->assertSame($harap, EmrPcare::dirujukVertikal($emr));

            $tanpaRujukan = Acak::buang($emr, 'rujukanKompetensi');
            $this->assertSame(
                EmrPcare::statusPulang($tanpaRujukan) === EmrPcare::STATUS_RUJUK_VERTIKAL,
                EmrPcare::dirujukVertikal($tanpaRujukan)
            );
        });
    }

    /**
     * Bug 8960bd7: bila key baru terisi (tanda vital > 0, suhu & kesadaran ada, keluhan/terapi terisi,
     * tindak lanjut terisi), key lama (`pemeriksaanFisik.*`, root `tandaVital.*`, `perencanaan.kdStatusPulang`,
     * `perencanaan.terapiObat`) tidak memengaruhi keluaran sama sekali.
     */
    public function test_key_lama_tak_berpengaruh_bila_key_baru_terisi(): void
    {
        Acak::untukSetiap(self::N, function () {
            $emr = self::emrAcak(false);
            foreach (['sistolik', 'distolik', 'frekuensiNadi', 'frekuensiNafas'] as $k) {
                $emr = Acak::pasang($emr, "pemeriksaan.tandaVital.$k", Acak::pilih([mt_rand(1, 250), (string) mt_rand(1, 250), mt_rand(10, 2500) / 10]));
            }
            foreach (['bb', 'tb', 'liPerut'] as $k) {
                $emr = Acak::pasang($emr, "pemeriksaan.nutrisi.$k", mt_rand(1, 200));
            }
            $emr = Acak::pasang($emr, 'pemeriksaan.tandaVital.suhu', Acak::teksAngka());
            $emr = Acak::pasang($emr, 'pemeriksaan.tandaVital.tingkatKesadaran', Acak::pilih(['01', '02', '03', 'Sadar', '']));
            $emr = Acak::pasang($emr, 'anamnesa.keluhanUtama.keluhanUtama', Acak::teks(10, 'abc', 1));
            $emr = Acak::pasang($emr, 'perencanaan.terapi.terapi', Acak::teks(10, 'xyz', 1));
            $emr = Acak::pasang($emr, 'perencanaan.terapi.terapiNonObat', Acak::teks(10, 'xyz'));
            $emr = Acak::pasang($emr, 'perencanaan.kdStatusPulang', Acak::pilih(self::KODE_STATUS_PULANG));

            $lama = [];
            foreach (self::DAUN_LAMA as $jalur) {
                if (Acak::bool(70)) {
                    $lama[$jalur] = Acak::pilih([Acak::skalar(), '4', 999, '01']);
                }
            }

            return [$emr, $lama];
        }, function (array $kasus) {
            [$emr, $lama] = $kasus;
            $denganLama = $emr;
            foreach ($lama as $jalur => $nilai) {
                $denganLama = Acak::pasang($denganLama, $jalur, $nilai);
            }
            $this->assertSame(EmrPcare::tandaVital($emr), EmrPcare::tandaVital($denganLama));
            $this->assertSame(EmrPcare::tandaVitalKurang($emr), EmrPcare::tandaVitalKurang($denganLama));
            $this->assertSame([], EmrPcare::tandaVitalKurang($denganLama), 'tanda vital key baru > 0 tapi dinyatakan kurang');
            $this->assertSame(EmrPcare::keluhan($emr), EmrPcare::keluhan($denganLama));
            $this->assertSame(EmrPcare::terapiObat($emr), EmrPcare::terapiObat($denganLama));
            $this->assertSame(EmrPcare::terapiNonObat($emr), EmrPcare::terapiNonObat($denganLama));
            $this->assertSame(EmrPcare::statusPulang($emr), EmrPcare::statusPulang($denganLama));
            $this->assertSame(EmrPcare::dirujukVertikal($emr), EmrPcare::dirujukVertikal($denganLama));
        });
    }

    /** Docblock: key lama tetap dibaca sebagai CADANGAN bila key baru kosong (record siklik-lite). */
    public function test_key_lama_dipakai_sebagai_cadangan_bila_key_baru_kosong(): void
    {
        Acak::untukSetiap(self::N, function () {
            return [
                'kode' => Acak::pilih(self::KODE_STATUS_PULANG),
                'sistole' => mt_rand(1, 250),
                'nadi' => mt_rand(1, 200),
            ];
        }, function (array $k) {
            $emr = ['perencanaan' => ['tindakLanjut' => ['tindakLanjut' => ' ' . $k['kode'] . ' ']], 'pemeriksaanFisik' => ['sistole' => $k['sistole'], 'nadi' => (string) $k['nadi']]];
            $this->assertSame($k['kode'], EmrPcare::statusPulang($emr));
            $this->assertSame($k['sistole'], EmrPcare::tandaVital($emr)['sistole']);
            $this->assertSame($k['nadi'], EmrPcare::tandaVital($emr)['heartRate']);
        });
    }

    /** tandaVitalKurang memuat label tepat untuk field wajib yang nilainya <= 0. */
    public function test_tanda_vital_kurang_sesuai_nilai(): void
    {
        $label = ['sistole' => 'Sistolik', 'diastole' => 'Diastolik', 'heartRate' => 'Nadi', 'respRate' => 'Frekuensi Nafas'];
        Acak::untukSetiap(self::N, fn () => self::emrAcak(), function (array $emr) use ($label) {
            $tv = EmrPcare::tandaVital($emr);
            $harap = [];
            foreach ($label as $k => $teks) {
                if ($tv[$k] <= 0) {
                    $harap[] = $teks;
                }
            }
            $this->assertSame($harap, EmrPcare::tandaVitalKurang($emr));
        });
    }

    /**
     * nomorDariRespons: bukan array → ''; objek tunggal {field,message} atau deret → `message` (di-trim)
     * dari baris PERTAMA yang field-nya sama; tak ada → ''.
     */
    public function test_nomor_dari_respons_sesuai_docblock(): void
    {
        Acak::untukSetiap(self::N * 2, fn () => [self::responsAcak(), Acak::pilih(['noKunjungan', 'noUrut'])], function (array $kasus) {
            [$respons, $field] = $kasus;
            $hasil = EmrPcare::nomorDariRespons($respons, $field);

            if (!is_array($respons)) {
                $this->assertSame('', $hasil);

                return;
            }
            $barisList = isset($respons['field']) ? [$respons] : $respons;
            $harap = '';
            foreach ($barisList as $baris) {
                if (is_array($baris) && ($baris['field'] ?? '') === $field) {
                    $harap = trim((string) ($baris['message'] ?? ''));
                    break;
                }
            }
            $this->assertSame($harap, $hasil);

            // Bungkus objek tunggal dalam array tidak mengubah hasil.
            if (isset($respons['field'])) {
                $this->assertSame($hasil, EmrPcare::nomorDariRespons([$respons], $field));
            }
        });
    }

    /** noKunjungan: tersimpan > dari respons > rujukanKompetensi.hasil.noKunjunganPcare. */
    public function test_no_kunjungan_mengikuti_prioritas_sumber(): void
    {
        Acak::untukSetiap(self::N, fn () => [
            'simpan' => Acak::bool() ? Acak::teks(8, 'A0123456789', 1) : '',
            'respons' => Acak::bool() ? Acak::teks(8, 'B0123456789', 1) : '',
            'rujukan' => Acak::bool() ? Acak::teks(8, 'C0123456789', 1) : '',
        ], function (array $k) {
            $emr = ['taskIdPelayanan' => ['pcareKunjungan' => [
                'noKunjungan' => $k['simpan'],
                'response' => ['field' => 'noKunjungan', 'message' => $k['respons']],
            ]], 'rujukanKompetensi' => ['hasil' => ['noKunjunganPcare' => $k['rujukan']]]];
            $harap = $k['simpan'] !== '' ? $k['simpan'] : ($k['respons'] !== '' ? $k['respons'] : $k['rujukan']);
            $this->assertSame($harap, EmrPcare::noKunjungan($emr));
            $this->assertStringStartsNotWith('RJ-', EmrPcare::noKunjungan($emr));
        });
    }
}
