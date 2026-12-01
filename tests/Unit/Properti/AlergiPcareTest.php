<?php

namespace Tests\Unit\Properti;

use App\Support\Terminologi\AlergiPcare;
use PHPUnit\Framework\TestCase;
use Tests\Support\Acak;

/**
 * Properti App\Support\Terminologi\AlergiPcare.
 *
 * Bug yang dijaga: commit f698ead — alergi makanan PCare tersimpan di dua key (legacy
 * `alergiMakanan` siklik-lite ↔ `alergiMakan` kode baru); record lama terbaca "00 Tidak Ada".
 */
class AlergiPcareTest extends TestCase
{
    private const N = 500;

    private const KODE = ['00', '01', '02', '03', '04', '05', '99'];

    private static function kode(): string
    {
        return Acak::pilih(self::KODE);
    }

    /** Node anamnesa.alergi acak: tiap key ada/tidak, nilai kode/kosong/spasi, desc ada/tidak. */
    private static function nodeAcak(): array
    {
        $node = [];
        foreach ([AlergiPcare::KEY, AlergiPcare::KEY_LEGACY] as $key) {
            if (Acak::bool(70)) {
                $node[$key] = Acak::pilih([self::kode(), self::kode(), '', Acak::spasi() . self::kode() . Acak::spasi()]);
            }
            if (Acak::bool(60)) {
                $node[$key . 'Desc'] = Acak::pilih(['Tidak Ada', 'Seafood', 'Debu', Acak::teks(8)]);
            }
        }
        if (Acak::bool(30)) {
            $node['alergiObat'] = self::kode();
        }

        return $node;
    }

    /**
     * Bug f698ead: kodeMakan/descMakan memberi hasil SAMA di key mana pun nilainya disimpan
     * (record siklik-lite hanya punya key legacy; record baru hanya key baru).
     */
    public function test_pembaca_sama_di_key_mana_pun(): void
    {
        Acak::untukSetiap(self::N, fn () => [
            Acak::pilih([self::kode(), '', Acak::spasi() . self::kode()]),
            Acak::bool(70) ? Acak::teks(10, 'abcdef ', 1) : null,
        ], function (array $kasus) {
            [$kode, $desc] = $kasus;
            $baru = [AlergiPcare::KEY => $kode] + ($desc === null ? [] : [AlergiPcare::KEY . 'Desc' => $desc]);
            $lama = [AlergiPcare::KEY_LEGACY => $kode] + ($desc === null ? [] : [AlergiPcare::KEY_LEGACY . 'Desc' => $desc]);

            $this->assertSame(AlergiPcare::kodeMakan($baru), AlergiPcare::kodeMakan($lama));
            $this->assertSame(AlergiPcare::descMakan($baru), AlergiPcare::descMakan($lama));
            $harap = trim($kode) === '' ? AlergiPcare::TIDAK_ADA : trim($kode);
            $this->assertSame($harap, AlergiPcare::kodeMakan($lama));
        });
    }

    /**
     * Bug f698ead: default form (key baru = '00') tidak boleh menutupi nilai legacy yang terisi;
     * sebaliknya key baru yang terisi selain '00' menang atas legacy.
     */
    public function test_default_00_tidak_menutupi_legacy_dan_key_baru_menang(): void
    {
        Acak::untukSetiap(self::N, fn () => [self::kode(), self::kode()], function (array $kasus) {
            [$baru, $legacy] = $kasus;
            $node = [AlergiPcare::KEY => $baru, AlergiPcare::KEY_LEGACY => $legacy];
            $harap = $baru !== AlergiPcare::TIDAK_ADA ? $baru : $legacy;
            $this->assertSame($harap, AlergiPcare::kodeMakan($node));
        });
    }

    /** kodeMakan tidak pernah kosong & selalu ter-trim. */
    public function test_kode_makan_tak_pernah_kosong(): void
    {
        Acak::untukSetiap(self::N, fn () => self::nodeAcak(), function (array $node) {
            $kode = AlergiPcare::kodeMakan($node);
            $this->assertNotSame('', $kode);
            $this->assertSame(trim($kode), $kode);
            $this->assertIsString(AlergiPcare::descMakan($node));
        });
    }

    /** Bila kode berasal dari key legacy dan desc legacy ada, descMakan = desc legacy (sepadan dengan kode). */
    public function test_desc_sepadan_dengan_sumber_kode(): void
    {
        Acak::untukSetiap(self::N, fn () => self::nodeAcak(), function (array $node) {
            $kode = AlergiPcare::kodeMakan($node);
            $baru = trim((string) ($node[AlergiPcare::KEY] ?? ''));
            $legacy = trim((string) ($node[AlergiPcare::KEY_LEGACY] ?? ''));
            if ($kode === $baru && isset($node[AlergiPcare::KEY . 'Desc'])) {
                $this->assertSame($node[AlergiPcare::KEY . 'Desc'], AlergiPcare::descMakan($node));
            } elseif ($kode === $legacy && $kode !== $baru && isset($node[AlergiPcare::KEY_LEGACY . 'Desc'])) {
                $this->assertSame($node[AlergiPcare::KEY_LEGACY . 'Desc'], AlergiPcare::descMakan($node));
            } else {
                $this->addToAssertionCount(1);
            }
        });
    }

    /** normalisasiKey idempoten, tidak mengubah kodeMakan/descMakan, dan tidak menyentuh key lain. */
    public function test_normalisasi_key_idempoten_dan_mempertahankan_bacaan(): void
    {
        Acak::untukSetiap(self::N * 2, fn () => self::nodeAcak(), function (array $node) {
            $sekali = AlergiPcare::normalisasiKey($node);
            $this->assertSame($sekali, AlergiPcare::normalisasiKey($sekali));
            $this->assertSame(AlergiPcare::kodeMakan($node), AlergiPcare::kodeMakan($sekali));
            $this->assertSame(AlergiPcare::descMakan($node), AlergiPcare::descMakan($sekali));
            if (!array_key_exists(AlergiPcare::KEY_LEGACY, $node)) {
                $this->assertSame($node, $sekali);
            }
            $this->assertSame($node[AlergiPcare::KEY_LEGACY] ?? null, $sekali[AlergiPcare::KEY_LEGACY] ?? null);
            $this->assertSame($node['alergiObat'] ?? null, $sekali['alergiObat'] ?? null);
        });
    }

    /**
     * Alur form: buka (normalisasiKey) → merge default → petugas memilih kode (atau tidak mengubah) →
     * simpan (cerminLegacy) → dibaca lagi (kodeMakan): nilai yang dipilih kembali utuh, dan
     * key legacy (dibaca siklik-lite) berisi nilai yang sama.
     */
    public function test_alur_buka_ubah_simpan_baca_round_trip(): void
    {
        Acak::untukSetiap(self::N * 2, fn () => [self::nodeAcak(), Acak::bool() ? self::kode() : null], function (array $kasus) {
            [$node, $pilihan] = $kasus;
            $form = AlergiPcare::normalisasiKey($node) + [AlergiPcare::KEY => '00', AlergiPcare::KEY . 'Desc' => 'Tidak Ada'];
            $harap = $pilihan ?? AlergiPcare::kodeMakan($node);
            if ($pilihan !== null) {
                $form[AlergiPcare::KEY] = $pilihan;
                $form[AlergiPcare::KEY . 'Desc'] = 'desc ' . $pilihan;
            }
            $simpan = AlergiPcare::cerminLegacy($form);

            $this->assertSame($harap, AlergiPcare::kodeMakan($simpan));
            if (array_key_exists(AlergiPcare::KEY_LEGACY, $node)) {
                $this->assertSame($simpan[AlergiPcare::KEY], $simpan[AlergiPcare::KEY_LEGACY]);
                $this->assertSame((string) $simpan[AlergiPcare::KEY . 'Desc'], $simpan[AlergiPcare::KEY_LEGACY . 'Desc']);
                $this->assertSame($harap, AlergiPcare::kodeMakan([AlergiPcare::KEY_LEGACY => $simpan[AlergiPcare::KEY_LEGACY]]));
            } else {
                $this->assertArrayNotHasKey(AlergiPcare::KEY_LEGACY, $simpan, 'cerminLegacy menambah key lama ke record baru');
            }
        });
    }

    /** cerminLegacy lalu kodeMakan = trim(key baru) (atau '00' bila kosong); cerminLegacy idempoten. */
    public function test_cermin_legacy_lalu_kode_makan(): void
    {
        Acak::untukSetiap(self::N, fn () => self::nodeAcak() + [AlergiPcare::KEY => self::kode()], function (array $node) {
            $cermin = AlergiPcare::cerminLegacy($node);
            $this->assertSame($cermin, AlergiPcare::cerminLegacy($cermin));
            $baru = trim((string) $node[AlergiPcare::KEY]);
            $this->assertSame($baru === '' ? AlergiPcare::TIDAK_ADA : $baru, AlergiPcare::kodeMakan($cermin));
        });
    }
}
