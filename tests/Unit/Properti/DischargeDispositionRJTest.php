<?php

namespace Tests\Unit\Properti;

use App\Support\Terminologi\B02EncounterDischargeDisposition;
use PHPUnit\Framework\TestCase;
use Tests\Support\Acak;

/**
 * Properti App\Support\Terminologi\B02EncounterDischargeDisposition — Tindak Lanjut RJ (kode BPJS) →
 * Encounter.hospitalization.dischargeDisposition (HL7).
 */
class DischargeDispositionRJTest extends TestCase
{
    private const N = 500;

    private const SISTEM = 'http://terminology.hl7.org/CodeSystem/discharge-disposition';

    private const KODE_DIKENAL = ['0', '1', '2', '3', '4', '6', '9', 'A'];

    private const HL7_SAH = ['home', 'exp', 'aadvice', 'other-hcf', 'oth'];

    /** Rujukan (4 vertikal, 6 horizontal, A APS) selalu other-hcf (docblock). */
    private const RUJUKAN = ['4', '6', 'A'];

    /** Setiap kode dikenal (dengan spasi & huruf kecil acak) → CodeableConcept HL7 yang sah. */
    public function test_kode_dikenal_selalu_ke_kode_hl7_sah(): void
    {
        Acak::untukSetiap(self::N, function () {
            $kode = Acak::pilih(self::KODE_DIKENAL);

            return [$kode, Acak::spasi() . (Acak::bool() ? strtolower($kode) : $kode) . Acak::spasi()];
        }, function (array $kasus) {
            [$kode, $masukan] = $kasus;
            $hasil = B02EncounterDischargeDisposition::dariStatusPulang($masukan);
            $this->assertNotNull($hasil);
            $this->assertCount(1, $hasil['coding']);
            $this->assertSame(self::SISTEM, $hasil['coding'][0]['system']);
            $this->assertContains($hasil['coding'][0]['code'], self::HL7_SAH);
            $this->assertNotSame('', $hasil['coding'][0]['display']);
            $this->assertNotSame('', $hasil['text']);
            // Peka huruf/spasi: sama dengan kode bakunya.
            $this->assertSame(B02EncounterDischargeDisposition::dariStatusPulang($kode), $hasil);
            if (in_array($kode, self::RUJUKAN, true)) {
                $this->assertSame('other-hcf', $hasil['coding'][0]['code']);
            }
        });
    }

    /** Kode kosong / tak dikenal → null (jangan menebak). */
    public function test_kode_tak_dikenal_null(): void
    {
        Acak::untukSetiap(self::N * 2, fn () => Acak::pilih([null, '', Acak::spasi(), Acak::teksUnicode(4), Acak::teks(3)]), function (?string $kode) {
            $baku = strtoupper(trim((string) $kode));
            if (in_array($baku, self::KODE_DIKENAL, true)) {
                return;
            }
            $this->assertNull(B02EncounterDischargeDisposition::dariStatusPulang($kode, ['noRujukanSatuSehat' => 'X1']));
        });
    }

    /** Nomor rujukan muncul di text ⇔ noRujukanSatuSehat tak kosong (setelah trim); coding tidak berubah. */
    public function test_nomor_rujukan_di_teks_hanya_bila_terisi(): void
    {
        Acak::untukSetiap(self::N, fn () => [
            Acak::pilih(self::KODE_DIKENAL),
            Acak::pilih(['', Acak::spasi(), Acak::teks(10, 'ABC0123456789', 1), Acak::spasi() . Acak::teks(6, '0123456789', 1) . Acak::spasi()]),
            Acak::bool() ? Acak::teks(15) : null,
        ], function (array $kasus) {
            [$kode, $noRujukan, $tujuan] = $kasus;
            $rujukan = ['noRujukanSatuSehat' => $noRujukan] + ($tujuan === null ? [] : ['tujuanNama' => $tujuan]);
            $dengan = B02EncounterDischargeDisposition::dariStatusPulang($kode, $rujukan);
            $tanpa = B02EncounterDischargeDisposition::dariStatusPulang($kode);

            $this->assertSame($tanpa['coding'], $dengan['coding']);
            $no = trim($noRujukan);
            if ($no === '') {
                $this->assertSame($tanpa['text'], $dengan['text']);
                $this->assertStringNotContainsString('No. Rujukan', $dengan['text']);
            } else {
                $this->assertStringStartsWith($tanpa['text'], $dengan['text']);
                $this->assertStringEndsWith('No. Rujukan SATUSEHAT ' . $no, $dengan['text']);
            }
        });
    }
}
