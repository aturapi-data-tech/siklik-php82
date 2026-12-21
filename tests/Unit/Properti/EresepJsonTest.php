<?php

namespace Tests\Unit\Properti;

use App\Support\EresepJson;
use App\Support\Terminologi\E03MedicationRequestItem;
use PHPUnit\Framework\TestCase;
use Tests\Support\Acak;

/**
 * Properti App\Support\EresepJson dan bagian MURNI App\Support\Terminologi\E03MedicationRequestItem
 * (jalur yang tidak menyentuh master obat / DB).
 */
class EresepJsonTest extends TestCase
{
    private const N = 500;

    private static function barisObat(bool $denganProductId = true): mixed
    {
        if (Acak::bool(8)) {
            return Acak::skalar(); // baris rusak
        }
        $baris = ['productName' => Acak::teks(10), 'qty' => mt_rand(0, 30)];
        if ($denganProductId && Acak::bool(80)) {
            $baris['productId'] = (string) mt_rand(1, 999);
        } elseif (Acak::bool(30)) {
            $baris['productId'] = Acak::pilih(['', Acak::spasi()]);
        }

        return $baris;
    }

    private static function barisRacikan(): mixed
    {
        if (Acak::bool(8)) {
            return Acak::skalar();
        }
        $baris = ['productName' => Acak::teks(10), 'dosis' => Acak::teksAngka(), 'qty' => mt_rand(1, 10)];
        if (Acak::bool(90)) {
            $baris['noRacikan'] = Acak::pilih(['R1', 'R2', ' R1 ', 'R3', '', Acak::spasi(), '-', '1', 1, 2]);
        }

        return $baris;
    }

    private static function dataAcak(bool $denganProductId = true): array
    {
        $data = [];
        if (Acak::bool(75)) {
            $data['eresep'] = Acak::bool(10) ? Acak::skalar() : array_map(fn () => self::barisObat($denganProductId), range(1, mt_rand(1, 5)) ?: []);
            if (Acak::bool(15)) {
                $data['eresep'] = [];
            }
        }
        if (Acak::bool(60)) {
            $data['eresepRacikan'] = Acak::bool(10) ? Acak::skalar() : array_map(fn () => self::barisRacikan(), range(1, mt_rand(1, 6)));
            if (Acak::bool(15)) {
                $data['eresepRacikan'] = [];
            }
        }

        return $data;
    }

    /** 0 lembar ⇔ resep kosong; 1 lembar memuat semua baris obat (array) berurutan, tak ada yang dibuang. */
    public function test_lembar_mempertahankan_semua_baris(): void
    {
        Acak::untukSetiap(self::N * 2, fn () => self::dataAcak(), function (array $data) {
            $lembar = EresepJson::lembar($data);
            if (empty($data['eresep'] ?? []) && empty($data['eresepRacikan'] ?? [])) {
                $this->assertSame([], $lembar);
                $this->assertSame(0, EresepJson::jumlahRacikan($data));

                return;
            }
            $this->assertCount(1, $lembar);

            $nonRacikan = is_array($data['eresep'] ?? null) ? array_values(array_filter($data['eresep'], 'is_array')) : [];
            $this->assertSame($nonRacikan, $lembar[0]['nonRacikan']);

            $racikan = is_array($data['eresepRacikan'] ?? null) ? array_values(array_filter($data['eresepRacikan'], 'is_array')) : [];
            $semuaBahan = array_merge(...array_values($lembar[0]['racikan']) ?: [[]]);
            $this->assertCount(count($racikan), $semuaBahan, 'bahan racikan hilang/bertambah');

            // tiap bahan berada di grup noRacikan-nya (trim; kosong → '-'), urutan dalam grup terjaga
            $harap = [];
            foreach ($racikan as $bahan) {
                $no = trim((string) ($bahan['noRacikan'] ?? ''));
                $harap[$no !== '' ? $no : '-'][] = $bahan;
            }
            $this->assertEquals($harap, $lembar[0]['racikan']);
            $this->assertSame(count($harap), EresepJson::jumlahRacikan($data));
        });
    }

    /** E03MedicationRequestItem::ambil memulangkan peta tersimpan apa adanya bila ada. */
    public function test_ambil_memakai_peta_tersimpan(): void
    {
        Acak::untukSetiap(self::N, fn () => [
            array_map(fn ($i) => ['id' => 'mr-' . $i, 'jenis' => 'nonRacikan', 'kunci' => (string) mt_rand(1, 99), 'kode' => '93' . mt_rand(1000, 9999), 'display' => Acak::teks(8), 'qty' => mt_rand(1, 9)], range(1, mt_rand(1, 5))),
            self::dataAcak(),
        ], function (array $k) {
            [$itemList, $data] = $k;
            $this->assertSame($itemList, E03MedicationRequestItem::ambil(['medicationRequestItems' => $itemList, 'medicationRequestIds' => ['x']], $data));
        });
    }

    /**
     * bangunUlang: daftar id kosong → []; resep tanpa obat ber-productId & tanpa racikan (jumlah tak
     * mungkin cocok dengan id yang tercatat) → [] — DITOLAK, tidak menebak pasangan.
     */
    public function test_bangun_ulang_menolak_bila_jumlah_tak_cocok(): void
    {
        Acak::untukSetiap(self::N, function () {
            $data = self::dataAcak(false);
            unset($data['eresepRacikan']);

            return [array_map(fn ($i) => 'mr-' . $i, range(1, mt_rand(0, 4))), $data];
        }, function (array $k) {
            [$idList, $data] = $k;
            $this->assertSame([], E03MedicationRequestItem::bangunUlang([], $data));
            $this->assertSame([], E03MedicationRequestItem::bangunUlang($idList, $data));
            $this->assertSame([], E03MedicationRequestItem::ambil(['medicationRequestIds' => $idList], $data));
        });
    }
}
