<?php

namespace Tests\Unit;

use App\Services\Bpjs\BatalLayananBpjsRj;
use App\Services\SatuSehat\HasilKirim;
use Tests\TestCase;

/** Batal Layanan sisi BPJS: bukti pernah kirim, urutan, penggolongan jawaban, dan pengaman. Tanpa DB & HTTP. */
class BatalLayananBpjsRjTest extends TestCase
{
    private const LENGKAP = [
        'pcareKunjungan' => ['code' => 201, 'noKunjungan' => 'K1'],
        'pcarePendaftaran' => ['code' => 201, 'noUrut' => 'A1'],
        'antreanFktp' => ['tambah' => ['ok' => true, 'code' => 200]],
    ];

    private function kunjungan(array $task, array $lain = []): array
    {
        return $lain + ['rjNo' => 1, 'rjStatus' => 'F', 'rjDate' => '30/12/2026 09:00:00', 'regNo' => 'R1', 'poliId' => '1', 'kdpolibpjs' => '001',
            'taskIdPelayanan' => $task + ['taskId99' => '30/12/2026 10:00:00']];
    }

    /** Layanan dengan BPJS & Oracle palsu; $jawaban: nama panggilan => [kode, pesan, isi]. */
    private function layanan(array $dataKunjungan, array $jawaban = []): object
    {
        $layanan = new class extends BatalLayananBpjsRj {
            public array $data = [];
            public array $jawaban = [];
            public array $panggilanList = [];
            public string $aktifLain = '';
            public ?object $booking = null;
            public ?HasilKirim $tercatat = null;

            private function jawab(string $nama, string $isian): array
            {
                $this->panggilanList[] = "{$nama}:{$isian}";
                $jawaban = $this->jawaban[$nama] ?? [200, 'OK'];
                if ($jawaban instanceof \Throwable) {
                    throw $jawaban;
                }

                return ['metadata' => ['code' => $jawaban[0], 'message' => $jawaban[1]], 'response' => $jawaban[2] ?? null];
            }

            protected function kirimHapusKunjungan(string $noKunjungan): array { return $this->jawab('kunjungan', $noKunjungan); }

            protected function kirimHapusPendaftaran(string $noKartu, string $tglDaftar, string $noUrut, string $kodePoli): array { return $this->jawab('pendaftaran', "{$noKartu}/{$tglDaftar}/{$noUrut}/{$kodePoli}"); }

            protected function kirimBatalAntrean(string $tanggalPeriksa, string $kodePoli, string $noKartu): array { return $this->jawab('antrean', "{$tanggalPeriksa}/{$kodePoli}/{$noKartu}"); }

            protected function bacaRiwayatPcare(string $noKartu): array { return $this->jawab('riwayat', $noKartu); }

            protected function bacaPendaftaranPcare(string $tglDaftar): array { return $this->jawab('daftar', $tglDaftar); }

            protected function bacaKunjungan(string $rjNo): array { return $this->data; }

            protected function noKartuPcare(array $dataKunjungan): string { return 'KARTU'; }

            protected function bookingMobileJkn(array $dataKunjungan): ?object { return $this->booking; }

            protected function kunjunganAktifLain(array $dataKunjungan): string { return $this->aktifLain; }

            protected function isianBatalAntrean(array $dataKunjungan, ?object $bookingMobileJkn): array { return ['tanggalperiksa' => '2026-12-30', 'kodepoli' => '001', 'nomorkartu' => 'KARTU']; }

            protected function simpanHasil(string $rjNo, string $langkah, array $hasil): array
            {
                $hasil += ['nomor' => '', 'waktu' => 'W', 'user' => 'U'];
                $this->data['taskIdPelayanan'] = self::terapkanHasil($this->data['taskIdPelayanan'], $langkah, $hasil);

                return $hasil;
            }

            protected function catat(string $rjNo, HasilKirim $hasilBatal): HasilKirim { return $this->tercatat = $hasilBatal; }

            protected function denganKunci(string $rjNo, callable $proses): HasilKirim { return $proses(); }
        };
        $layanan->data = $dataKunjungan;
        $layanan->jawaban = $jawaban;

        return $layanan;
    }

    private function jenis(object $layanan): array
    {
        return array_map(fn(array $hasil) => $hasil['jenis'], BatalLayananBpjsRj::hasilTersimpan($layanan->data));
    }

    public function test_urutan_kunjungan_pendaftaran_antrean_dan_tidak_dikirim_ulang(): void
    {
        $layanan = $this->layanan($this->kunjungan(self::LENGKAP));
        $this->assertTrue($layanan->jalankan('1')->berhasil);
        $panggilanList = ['kunjungan:K1', 'pendaftaran:KARTU/30-12-2026/A1/001', 'antrean:2026-12-30/001/KARTU'];
        $this->assertSame($panggilanList, $layanan->panggilanList);
        $this->assertSame(0, $layanan->data['taskIdPelayanan']['pcareKunjungan']['code']);
        $this->assertArrayNotHasKey('noKunjungan', $layanan->data['taskIdPelayanan']['pcareKunjungan']);

        $this->assertTrue($layanan->jalankan('1')->berhasil);
        $this->assertSame($panggilanList, $layanan->panggilanList, 'klik kedua tidak mengirim apa pun');
    }

    public function test_belum_pernah_dikirim_langsung_beres_tanpa_memanggil_bpjs(): void
    {
        $layanan = $this->layanan($this->kunjungan(['pcareKunjungan' => ['code' => 400, 'message' => 'ditolak'], 'pcarePendaftaran' => ['code' => 0]]));
        $this->assertTrue($layanan->jalankan('1')->berhasil);
        $this->assertTrue($layanan->tercatat->berhasil);
        $this->assertSame([], $layanan->panggilanList);
    }

    public function test_kunjungan_gagal_menahan_pendaftaran_tapi_antrean_tetap_jalan(): void
    {
        $layanan = $this->layanan($this->kunjungan(self::LENGKAP), ['kunjungan' => new \RuntimeException('putus')]);
        $this->assertFalse($layanan->jalankan('1')->berhasil);
        $this->assertSame(['kunjungan' => 'terputus', 'pendaftaran' => 'menunggu', 'antrean' => 'beres'], $this->jenis($layanan));
        $this->assertStringContainsString('BPJS tidak bisa dihubungi. Klik Batal Layanan lagi.', $layanan->tercatat->pesan);

        // Jaringan pulih: hanya yang belum beres yang dikirim.
        $layanan->jawaban = [];
        $layanan->panggilanList = [];
        $this->assertTrue($layanan->jalankan('1')->berhasil);
        $this->assertSame(['kunjungan:K1', 'pendaftaran:KARTU/30-12-2026/A1/001'], $layanan->panggilanList);
    }

    public function test_penggolongan_jawaban_bpjs(): void
    {
        $this->assertSame('beres', BatalLayananBpjsRj::nilaiJawaban(200, '', [200])['jenis']);
        $this->assertSame('beres', BatalLayananBpjsRj::nilaiJawaban(1, '', [200, 1])['jenis']);
        foreach ([0, 408] as $kode) {
            $this->assertSame('terputus', BatalLayananBpjsRj::nilaiJawaban($kode, '', [200])['jenis']);
        }
        foreach ([201, 400, 404, 412, 500, 503] as $kode) {
            $jawaban = BatalLayananBpjsRj::nilaiJawaban($kode, 'Data tidak ada', [200]);
            $this->assertSame([false, 'ragu'], [$jawaban['beres'], $jawaban['jenis']], "kode {$kode}");
            $this->assertStringContainsString('Data tidak ada', $jawaban['pesan']);
        }
    }

    public function test_bukti_pernah_dikirim(): void
    {
        $pernah = fn(array $task, string $langkah, bool $mobileJkn = false) => BatalLayananBpjsRj::pernahDikirim(['taskIdPelayanan' => $task], $langkah, $mobileJkn);
        $this->assertFalse($pernah([], 'kunjungan'));
        $this->assertFalse($pernah(['pcareKunjungan' => ['code' => 412]], 'kunjungan'));
        $this->assertTrue($pernah(['pcareKunjungan' => ['code' => 412, 'noKunjungan' => 'K1']], 'kunjungan'), 'ubah kunjungan yang ditolak');
        $this->assertFalse($pernah(['pcareKunjungan' => ['code' => 0, 'noKunjungan' => 'K1']], 'kunjungan'), 'sudah dihapus');
        $this->assertTrue($pernah(['pcarePendaftaran' => ['code' => 408]], 'pendaftaran'));
        $this->assertFalse($pernah(['antreanFktp' => ['tambah' => ['ok' => false, 'code' => 201]]], 'antrean'));
        $this->assertTrue($pernah([], 'antrean', true));
    }

    public function test_nomor_hilang_dicari_dan_hanya_dipakai_bila_tepat_satu(): void
    {
        config(['bpjs.pcare.provider' => 'P1']);
        $baris = fn(string $nomor, string $provider = 'P1', string $poli = '001') => ['noKunjungan' => $nomor, 'tglKunjungan' => '30-12-2026', 'providerPelayanan' => ['kdProvider' => $provider], 'poli' => ['kdPoli' => $poli]];
        $dataKunjungan = $this->kunjungan(['pcareKunjungan' => ['code' => 408]]);

        $layanan = $this->layanan($dataKunjungan, ['riwayat' => [200, 'OK', ['list' => [$baris('K9'), $baris('X', 'P2'), $baris('Y', 'P1', '002')]]]]);
        $this->assertTrue($layanan->jalankan('1')->berhasil);
        $this->assertSame(['riwayat:KARTU', 'kunjungan:K9'], $layanan->panggilanList);

        foreach ([[], [$baris('K8'), $baris('K9')]] as $list) {
            $layanan = $this->layanan($dataKunjungan, ['riwayat' => [200, 'OK', ['list' => $list]]]);
            $layanan->jalankan('1');
            $this->assertSame(['riwayat:KARTU'], $layanan->panggilanList);
            $this->assertSame(['kunjungan' => 'ragu'], $this->jenis($layanan));
        }
    }

    public function test_kunjungan_aktif_lain_tidak_ikut_batal(): void
    {
        $layanan = $this->layanan($this->kunjungan(['pcareKunjungan' => ['code' => 408], 'antreanFktp' => ['tambah' => ['ok' => true]]]));
        $layanan->aktifLain = '99';
        $layanan->jalankan('1');
        $this->assertSame([], $layanan->panggilanList);
        $this->assertSame(['kunjungan' => 'ragu', 'antrean' => 'beres'], $this->jenis($layanan));
    }

    public function test_booking_mobile_jkn_yang_sudah_dibatalkan_pasien_tidak_dikirim(): void
    {
        $layanan = $this->layanan($this->kunjungan([]));
        $layanan->booking = (object) ['status' => 'Batal'];
        $this->assertTrue($layanan->jalankan('1')->berhasil);
        $this->assertSame([], $layanan->panggilanList);
    }

    public function test_ditolak_bila_belum_batal_belum_distempel_atau_masih_dirujuk(): void
    {
        $dasar = $this->kunjungan(self::LENGKAP);
        foreach ([
            ['rjStatus' => 'L'] + $dasar,
            ['taskIdPelayanan' => self::LENGKAP] + $dasar,
            ['rujukanKompetensi' => ['hasil' => ['noRujukanSatuSehat' => 'X']]] + $dasar,
            ['rujukanKompetensiFhir' => ['taskApprovalId' => 'X']] + $dasar,
            ['taskIdPelayanan' => ['pcareKunjungan' => ['code' => 200, 'jalur' => 'sisrute']] + $dasar['taskIdPelayanan']] + $dasar,
        ] as $urutan => $dataKunjungan) {
            $layanan = $this->layanan($dataKunjungan);
            $this->assertFalse($layanan->jalankan('1')->berhasil, "kasus {$urutan}");
            $this->assertSame([], $layanan->panggilanList, "kasus {$urutan}");
            $this->assertNull($layanan->tercatat, "kasus {$urutan}");
        }
    }

    public function test_tanda_manual_hanya_untuk_jawaban_ragu_dan_wajib_beralasan(): void
    {
        $layanan = $this->layanan($this->kunjungan(self::LENGKAP), ['kunjungan' => [404, 'Data tidak ada'], 'antrean' => [408, 'putus']]);
        $layanan->jalankan('1');
        $this->assertSame(['kunjungan' => 'ragu', 'pendaftaran' => 'menunggu', 'antrean' => 'terputus'], $this->jenis($layanan));

        $layanan->tandaiDibereskan('1', ' singkat ');
        $this->assertSame('ragu', $this->jenis($layanan)['kunjungan'], 'alasan terlalu pendek');

        $this->assertFalse($layanan->tandaiDibereskan('1', 'Sudah dihapus lewat PCare web')->berhasil);
        $this->assertSame(['kunjungan' => 'manual', 'pendaftaran' => 'menunggu', 'antrean' => 'terputus'], $this->jenis($layanan));

        // Sisanya jalan lagi, kunjungan yang ditandai manual tidak disentuh.
        $layanan->jawaban = [];
        $layanan->panggilanList = [];
        $this->assertTrue($layanan->jalankan('1')->berhasil);
        $this->assertSame(['pendaftaran:KARTU/30-12-2026/A1/001', 'antrean:2026-12-30/001/KARTU'], $layanan->panggilanList);
        $this->assertFalse($layanan->tandaiDibereskan('1', 'Tidak ada lagi yang ragu')->berhasil);
    }

    public function test_dihapus_lewat_tombol_lain_dianggap_beres(): void
    {
        $layanan = $this->layanan($this->kunjungan(['pcareKunjungan' => ['code' => 201, 'noKunjungan' => 'K1']]), ['kunjungan' => [500, 'galat']]);
        $layanan->jalankan('1');
        $layanan->data['taskIdPelayanan']['pcareKunjungan'] = ['code' => 0];
        $layanan->panggilanList = [];
        $this->assertTrue($layanan->jalankan('1')->berhasil);
        $this->assertSame([], $layanan->panggilanList);
    }
}
