<?php

namespace Tests\Unit\Properti;

use App\Support\Pcare\PcareSimulasi;
use Illuminate\Support\Facades\Cache;
use Tests\Support\Acak;
use Tests\TestCase;

/**
 * Properti state-machine App\Support\Pcare\PcareSimulasi (cache array dari phpunit.xml, tanpa DB).
 *
 * Deret operasi acak (tambah/lihat/hapus tindakan, MCU, kegiatan & peserta Prolanis) dijalankan
 * terhadap simulasi DAN terhadap model sederhana di tes ini; setiap jawaban harus sesuai model.
 * Nomor yang diterbitkan simulasi (kdTindakanSK, kdMCU, eduId) dirujuk lewat indeks supaya deret
 * bisa di-shrink.
 */
class PcareSimulasiTest extends TestCase
{
    private const N = 150;

    private const REF = ['01001', '01002', '02001', '02002', '02003', '03001'];

    private const KUNJUNGAN = ['0114U0010001', '0114U0010002', '0114U0010003'];

    private static function opAcak(): array
    {
        $nk = Acak::pilih(self::KUNJUNGAN);
        $nomor = Acak::bool(70) ? ['ada', mt_rand(0, 5)] : ['acak', mt_rand(1, 999999)];

        return match (mt_rand(0, 12)) {
            0, 1, 2 => ['tambahTindakan', $nk, Acak::bool(90) ? Acak::pilih(self::REF) : Acak::pilih(['99999', '', 'XYZ']), Acak::bool(80) ? ['baru'] : $nomor],
            3 => ['tambahTindakan', Acak::bool(80) ? $nk : '', Acak::pilih(self::REF), ['baru']],
            4, 5 => ['hapusTindakan', $nk, $nomor],
            6 => ['lihatTindakan', $nk],
            7 => ['simpanMcu', Acak::bool(90) ? $nk : '', Acak::bool(60) ? 0 : mt_rand(1, 50)],
            8 => ['hapusMcu', $nk, Acak::bool(70) ? ['ada', 0] : ['acak', mt_rand(1, 9999)]],
            9 => ['tambahKegiatan', sprintf('%02d-%02d-2026', mt_rand(1, 28), mt_rand(11, 12))],
            10 => ['tambahPeserta', Acak::bool(85) ? ['ada', mt_rand(0, 3)] : ['acak', 'SIMXXXX'], Acak::bool(85) ? (string) mt_rand(1000000, 9999999) . '000123' : Acak::pilih(['123', '', '000123456789x'])],
            11 => [Acak::pilih(['hapusPeserta', 'lihatPeserta', 'hapusKegiatan']), Acak::bool(85) ? ['ada', mt_rand(0, 3)] : ['acak', 'SIMXXXX'], (string) mt_rand(1000000, 9999999) . '000123'],
            default => ['kegiatanBulan', sprintf('01-%02d-2026', mt_rand(11, 12))],
        };
    }

    /** Model: tindakan[nk][sk] = kd; mcu[nk] = kd; kegiatan[eduId] = tgl; peserta[eduId][noKartu] = true. */
    public function test_deret_operasi_sesuai_model(): void
    {
        Acak::untukSetiap(self::N, fn () => array_map(fn () => self::opAcak(), range(1, mt_rand(1, 30))), function (array $opList) {
            Cache::flush();
            $tindakan = [];
            $mcu = [];
            $kegiatan = [];
            $peserta = [];

            foreach ($opList as $langkah => $op) {
                $pesan = "langkah $langkah: " . json_encode($op);
                switch ($op[0]) {
                    case 'tambahTindakan':
                        [, $nk, $kd, $nomor] = $op;
                        $skMinta = $nomor[0] === 'baru' ? 0 : self::nomor($nomor, array_keys($tindakan[$nk] ?? []));
                        $r = PcareSimulasi::jawab('POST', 'tindakan', [], ['noKunjungan' => $nk, 'kdTindakan' => $kd, 'kdTindakanSK' => $skMinta, 'biaya' => 0]);
                        $duplikat = false;
                        foreach ($tindakan[$nk] ?? [] as $sk => $kdAda) {
                            $duplikat = $duplikat || ($kdAda === $kd && $sk !== $skMinta);
                        }
                        if ($nk === '' || !in_array($kd, self::REF, true) || $duplikat) {
                            $this->assertSame(412, $r['code'], $pesan);
                            break;
                        }
                        $this->assertSame(201, $r['code'], $pesan);
                        $this->assertSame('kdTindakanSK', $r['response']['field']);
                        $sk = (int) $r['response']['message'];
                        if ($skMinta > 0) {
                            $this->assertSame($skMinta, $sk, $pesan);
                        } else {
                            $this->assertGreaterThanOrEqual(100000, $sk);
                        }
                        $tindakan[$nk][$sk] = $kd;
                        break;

                    case 'hapusTindakan':
                        [, $nk, $nomor] = $op;
                        $sk = self::nomor($nomor, array_keys($tindakan[$nk] ?? []));
                        $r = PcareSimulasi::jawab('DELETE', 'hapusTindakan', ['noKunjungan' => $nk, 'kdTindakanSK' => (string) $sk], null);
                        if (isset($tindakan[$nk][$sk])) {
                            $this->assertSame(200, $r['code'], $pesan);
                            unset($tindakan[$nk][$sk]);
                        } else {
                            $this->assertSame(404, $r['code'], $pesan);
                        }
                        break;

                    case 'lihatTindakan':
                        $r = PcareSimulasi::jawab('GET', 'tindakanKunjungan', ['noKunjungan' => $op[1]], null);
                        $harap = $tindakan[$op[1]] ?? [];
                        $this->assertDaftar($r, count($harap), $pesan);
                        $dapat = [];
                        foreach ($r['response']['list'] as $baris) {
                            $dapat[$baris['kdTindakanSK']] = $baris['kdTindakan'];
                        }
                        ksort($dapat);
                        ksort($harap);
                        $this->assertSame($harap, $dapat, $pesan);
                        // invarian: satu kunjungan tidak pernah memuat kode tindakan kembar
                        $this->assertSame(count($dapat), count(array_unique($dapat)), $pesan);
                        break;

                    case 'simpanMcu':
                        [, $nk, $kd] = $op;
                        $r = PcareSimulasi::jawab('POST', 'mcu', [], ['noKunjungan' => $nk, 'kdMCU' => $kd, 'tekananDarahSistole' => 120]);
                        if ($nk === '') {
                            $this->assertSame(412, $r['code'], $pesan);
                            break;
                        }
                        $this->assertSame(201, $r['code'], $pesan);
                        $kdTerbit = (int) $r['response']['message'];
                        if ($kd > 0) {
                            $this->assertSame($kd, $kdTerbit, $pesan);
                        }
                        $mcu[$nk] = $kdTerbit; // satu MCU per kunjungan: simpan menimpa
                        $l = PcareSimulasi::jawab('GET', 'mcuKunjungan', ['noKunjungan' => $nk], null);
                        $this->assertDaftar($l, 1, $pesan);
                        $this->assertSame($kdTerbit, $l['response']['list'][0]['kdMCU']);
                        break;

                    case 'hapusMcu':
                        [, $nk, $nomor] = $op;
                        $kd = $nomor[0] === 'ada' ? ($mcu[$nk] ?? 1) : $nomor[1];
                        $r = PcareSimulasi::jawab('DELETE', 'hapusMcu', ['noKunjungan' => $nk, 'kdMCU' => (string) $kd], null);
                        if (($mcu[$nk] ?? null) === $kd) {
                            $this->assertSame(200, $r['code'], $pesan);
                            unset($mcu[$nk]);
                        } else {
                            $this->assertSame(404, $r['code'], $pesan);
                        }
                        $this->assertDaftar(PcareSimulasi::jawab('GET', 'mcuKunjungan', ['noKunjungan' => $nk], null), isset($mcu[$nk]) ? 1 : 0, $pesan);
                        break;

                    case 'tambahKegiatan':
                        $r = PcareSimulasi::jawab('POST', 'kegiatan', [], ['clubId' => 1002, 'tglPelayanan' => $op[1], 'kdKegiatan' => '01', 'kdKelompok' => '03', 'materi' => 'x']);
                        $this->assertSame(201, $r['code'], $pesan);
                        $this->assertArrayNotHasKey($r['response']['message'], $kegiatan, 'eduId kembar');
                        $kegiatan[$r['response']['message']] = $op[1];
                        $peserta[$r['response']['message']] = [];
                        break;

                    case 'tambahPeserta':
                        $eduId = self::nomor($op[1], array_keys($kegiatan));
                        $r = PcareSimulasi::jawab('POST', 'pesertaTambah', [], ['eduId' => $eduId, 'noKartu' => $op[2]]);
                        if (!isset($kegiatan[$eduId]) || !preg_match('/^\d{13}$/', $op[2])) {
                            $this->assertSame(412, $r['code'], $pesan);
                        } else {
                            $this->assertSame(201, $r['code'], $pesan);
                            $peserta[$eduId][$op[2]] = true;
                        }
                        break;

                    case 'hapusPeserta':
                        $eduId = self::nomor($op[1], array_keys($kegiatan));
                        $r = PcareSimulasi::jawab('DELETE', 'hapusPeserta', ['eduId' => (string) $eduId, 'noKartu' => $op[2]], null);
                        if (isset($peserta[$eduId][$op[2]])) {
                            $this->assertSame(200, $r['code'], $pesan);
                            unset($peserta[$eduId][$op[2]]);
                        } else {
                            $this->assertSame(404, $r['code'], $pesan);
                        }
                        break;

                    case 'lihatPeserta':
                        $eduId = self::nomor($op[1], array_keys($kegiatan));
                        $r = PcareSimulasi::jawab('GET', 'pesertaKegiatan', ['eduId' => (string) $eduId], null);
                        $this->assertDaftar($r, count($peserta[$eduId] ?? []), $pesan);
                        $this->assertEqualsCanonicalizing(array_map('strval', array_keys($peserta[$eduId] ?? [])), array_map('strval', array_column($r['response']['list'], 'noKartu')), $pesan);
                        break;

                    case 'hapusKegiatan':
                        $eduId = self::nomor($op[1], array_keys($kegiatan));
                        $r = PcareSimulasi::jawab('DELETE', 'hapusKegiatan', ['eduId' => (string) $eduId], null);
                        if (isset($kegiatan[$eduId])) {
                            $this->assertSame(200, $r['code'], $pesan);
                            unset($kegiatan[$eduId], $peserta[$eduId]);
                        } else {
                            $this->assertSame(404, $r['code'], $pesan);
                        }
                        break;

                    case 'kegiatanBulan':
                        $r = PcareSimulasi::jawab('GET', 'kegiatanBulan', ['tanggal' => $op[1]], null);
                        $harap = array_keys(array_filter($kegiatan, fn ($tgl) => substr($tgl, 3) === substr($op[1], 3)));
                        $this->assertDaftar($r, count($harap), $pesan);
                        $this->assertEqualsCanonicalizing($harap, array_column($r['response']['list'], 'eduId'), $pesan);
                        break;
                }
            }
        });
    }

    /** Tindakan yang sama dua kali pada satu kunjungan selalu ditolak 412, dan daftar tetap satu. */
    public function test_tindakan_kembar_ditolak(): void
    {
        Acak::untukSetiap(self::N, fn () => [Acak::pilih(self::KUNJUNGAN), Acak::pilih(self::REF)], function (array $k) {
            Cache::flush();
            [$nk, $kd] = $k;
            $this->assertSame(201, PcareSimulasi::jawab('POST', 'tindakan', [], ['noKunjungan' => $nk, 'kdTindakan' => $kd])['code']);
            $this->assertSame(412, PcareSimulasi::jawab('POST', 'tindakan', [], ['noKunjungan' => $nk, 'kdTindakan' => $kd])['code']);
            $this->assertSame(1, PcareSimulasi::jawab('GET', 'tindakanKunjungan', ['noKunjungan' => $nk], null)['response']['count']);
        });
    }

    /**
     * Kode tindakan yang TIDAK ada di referensi ditolak 412 — termasuk yang "setara angka" dengan kode
     * referensi ('1001' vs '01001', '1.001e3', ' 01001').
     *
     * DULU TEMUAN (diperbaiki 1 Des 2026): simpanTindakan() memakai collect()->firstWhere() yang membandingkan dengan `==` longgar;
     * di PHP 8 dua string numerik dibandingkan sebagai angka, jadi '1001' == '01001' → diterima dan
     * disimpan sebagai 01001. Simulasi meloloskan kode yang akan ditolak PCare asli.
     */
    public function test_kode_tindakan_di_luar_referensi_ditolak(): void
    {
        Acak::untukSetiap(self::N, function () {
            $ref = Acak::pilih(self::REF);

            return Acak::pilih([ltrim($ref, '0'), $ref . '.0', ' ' . $ref, (string) ((int) $ref) . 'e0', '0' . $ref]);
        }, function (string $kd) {
            Cache::flush();
            $r = PcareSimulasi::jawab('POST', 'tindakan', [], ['noKunjungan' => 'K1', 'kdTindakan' => $kd]);
            $this->assertSame(412, $r['code'], "kdTindakan '$kd' diterima");
        });
    }

    /** Endpoint tak dikenal → 404 tanpa mengubah state. */
    public function test_endpoint_tak_dikenal_404(): void
    {
        Acak::untukSetiap(50, fn () => Acak::teks(10, 'abcdefxyz', 1), function (string $kunci) {
            Cache::flush();
            $sebelum = PcareSimulasi::jawab('GET', 'refTindakan', [], null);
            $this->assertSame(404, PcareSimulasi::jawab('GET', 'zz' . $kunci, [], null)['code']);
            $this->assertSame($sebelum, PcareSimulasi::jawab('GET', 'refTindakan', [], null));
        });
    }

    private static function nomor(array $nomor, array $adaList): int|string
    {
        if ($nomor[0] === 'ada' && $adaList !== []) {
            return $adaList[$nomor[1] % count($adaList)];
        }

        return $nomor[0] === 'ada' ? 424242 : $nomor[1];
    }

    private function assertDaftar(array $r, int $jumlah, string $pesan): void
    {
        if ($jumlah === 0) {
            $this->assertSame(204, $r['code'], $pesan);
            $this->assertSame(['count' => 0, 'list' => []], $r['response'], $pesan);
        } else {
            $this->assertSame(200, $r['code'], $pesan);
            $this->assertSame($jumlah, $r['response']['count'], $pesan);
            $this->assertCount($jumlah, $r['response']['list'], $pesan);
        }
    }
}
