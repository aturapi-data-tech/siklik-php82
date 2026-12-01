<?php

namespace App\Support\Pcare;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Jawaban tiruan PcareLayananTrait saat PCARE_SIMULASI=true — untuk melatih petugas & menguji
 * layar Bridging PCare tanpa cons ID / whitelist IP. State (tindakan, MCU, kegiatan, peserta)
 * disimpan di cache 1 hari supaya alur tambah → lihat → hapus terasa nyata.
 *
 * Bentuk respons meniru PCare: daftar = {count, list}, simpan = {field, message}.
 * BUKAN acuan kebenaran payload — validasi BPJS tidak ditiru, hanya yang paling dasar.
 */
final class PcareSimulasi
{
    private const KUNCI = 'pcare-simulasi:state';

    private const REF_TINDAKAN = [
        ['kdTindakan' => '01001', 'nmTindakan' => 'Pemeriksaan Gula Darah Sewaktu', 'maxTarif' => 0, 'withValue' => true],
        ['kdTindakan' => '01002', 'nmTindakan' => 'Pemeriksaan Kolesterol Total', 'maxTarif' => 0, 'withValue' => true],
        ['kdTindakan' => '02001', 'nmTindakan' => 'Insisi Abses', 'maxTarif' => 0, 'withValue' => false],
        ['kdTindakan' => '02002', 'nmTindakan' => 'Perawatan Luka', 'maxTarif' => 0, 'withValue' => false],
        ['kdTindakan' => '02003', 'nmTindakan' => 'Ekstraksi Kuku', 'maxTarif' => 0, 'withValue' => false],
        ['kdTindakan' => '03001', 'nmTindakan' => 'Pemasangan IUD', 'maxTarif' => 100000, 'withValue' => false],
    ];

    public static function jawab(string $metode, string $kunci, array $param, ?array $badan): array
    {
        $state = Cache::get(self::KUNCI, ['tindakan' => [], 'mcu' => [], 'kegiatan' => [], 'peserta' => []]);

        $hasil = match ($kunci) {
            'refTindakan' => self::daftar(self::REF_TINDAKAN),
            'tindakanKunjungan' => self::daftar(array_values($state['tindakan'][$param['noKunjungan']] ?? [])),
            'tindakan' => self::simpanTindakan($state, $badan ?? []),
            'hapusTindakan' => self::hapus($state['tindakan'][$param['noKunjungan']], $param['kdTindakanSK']),
            'mcuKunjungan' => self::daftar(array_values($state['mcu'][$param['noKunjungan']] ?? [])),
            'mcu' => self::simpanMcu($state, $badan ?? []),
            'hapusMcu' => self::hapus($state['mcu'][$param['noKunjungan']], $param['kdMCU']),
            'club' => self::daftar([
                ['clubId' => 1001 + (int) $param['kdProgram'], 'kdProgram' => $param['kdProgram'],
                    'nmProgram' => $param['kdProgram'] === '01' ? 'Diabetes Melitus' : 'Hipertensi',
                    'nama' => 'Club Prolanis ' . ($param['kdProgram'] === '01' ? 'DM' : 'HT') . ' (simulasi)',
                    'alamat' => 'Aula klinik', 'ketua_nama' => 'Ketua Simulasi', 'ketua_noHP' => '-'],
            ]),
            'kegiatanBulan' => self::daftar(array_values(array_filter(
                $state['kegiatan'],
                fn ($k) => substr((string) $k['tglPelayanan'], 3) === substr((string) $param['tanggal'], 3)
            ))),
            'pesertaKegiatan' => self::daftar(array_values($state['peserta'][$param['eduId']] ?? [])),
            'kegiatan' => self::tambahKegiatan($state, $badan ?? []),
            'pesertaTambah' => self::tambahPeserta($state, $badan ?? []),
            'hapusKegiatan' => self::hapusKegiatan($state, $param['eduId']),
            'hapusPeserta' => self::hapus($state['peserta'][$param['eduId']], $param['noKartu']),
            default => ['ok' => false, 'code' => 404, 'message' => 'Endpoint simulasi tidak dikenal', 'response' => null],
        };

        Cache::put(self::KUNCI, $state, now()->addDay());

        return $hasil;
    }

    private static function daftar(array $list): array
    {
        return $list === []
            ? ['ok' => false, 'code' => 204, 'message' => 'NO_CONTENT', 'response' => ['count' => 0, 'list' => []]]
            : ['ok' => true, 'code' => 200, 'message' => 'OK', 'response' => ['count' => count($list), 'list' => $list]];
    }

    private static function dibuat(string $field, string $nomor): array
    {
        return ['ok' => true, 'code' => 201, 'message' => 'CREATED', 'response' => ['field' => $field, 'message' => $nomor]];
    }

    private static function simpanTindakan(array &$state, array $badan): array
    {
        $noKunjungan = (string) ($badan['noKunjungan'] ?? '');
        $kode = $badan['kdTindakan'] ?? '';
        // Bandingkan ketat: firstWhere memakai == → "2003" / " 02003" / "01001.0" dulu ikut lolos.
        $ref = collect(self::REF_TINDAKAN)->first(fn ($r) => is_string($kode) && $r['kdTindakan'] === $kode);
        if ($noKunjungan === '' || !$ref) {
            return ['ok' => false, 'code' => 412, 'message' => 'Kode tindakan tidak sesuai referensi', 'response' => null];
        }
        $sk = (int) ($badan['kdTindakanSK'] ?? 0);
        foreach ($state['tindakan'][$noKunjungan] ?? [] as $kode => $ada) {
            if ($ada['kdTindakan'] === $ref['kdTindakan'] && (int) $kode !== $sk) {
                return ['ok' => false, 'code' => 412, 'message' => 'Tindakan yang sama sudah ada pada kunjungan ini', 'response' => null];
            }
        }
        $sk = $sk > 0 ? $sk : random_int(100000, 999999);
        $state['tindakan'][$noKunjungan][$sk] = [
            'kdTindakanSK' => $sk, 'kdTindakan' => $ref['kdTindakan'], 'nmTindakan' => $ref['nmTindakan'],
            'biaya' => (int) ($badan['biaya'] ?? 0), 'keterangan' => $badan['keterangan'] ?? null, 'hasil' => (int) ($badan['hasil'] ?? 0),
        ];

        return self::dibuat('kdTindakanSK', (string) $sk);
    }

    private static function simpanMcu(array &$state, array $badan): array
    {
        $noKunjungan = (string) ($badan['noKunjungan'] ?? '');
        if ($noKunjungan === '') {
            return ['ok' => false, 'code' => 412, 'message' => 'noKunjungan wajib', 'response' => null];
        }
        $kd = (int) ($badan['kdMCU'] ?? 0) ?: random_int(1000, 9999);
        $state['mcu'][$noKunjungan] = [$kd => ['kdMCU' => $kd] + $badan];

        return self::dibuat('kdMCU', (string) $kd);
    }

    private static function tambahKegiatan(array &$state, array $badan): array
    {
        $eduId = 'SIM' . strtoupper(Str::random(8));
        $state['kegiatan'][$eduId] = [
            'eduId' => $eduId,
            'clubProl' => ['clubId' => $badan['clubId'] ?? null],
            'tglPelayanan' => $badan['tglPelayanan'] ?? '',
            'kegiatan' => ['kode' => $badan['kdKegiatan'] ?? '', 'nama' => ''],
            'kelompok' => ['kode' => $badan['kdKelompok'] ?? '', 'nama' => ''],
            'materi' => $badan['materi'] ?? '', 'pembicara' => $badan['pembicara'] ?? '',
            'lokasi' => $badan['lokasi'] ?? '', 'keterangan' => $badan['keterangan'] ?? '', 'biaya' => $badan['biaya'] ?? 0,
        ];

        return self::dibuat('eduId', $eduId);
    }

    private static function tambahPeserta(array &$state, array $badan): array
    {
        $eduId = (string) ($badan['eduId'] ?? '');
        $noKartu = (string) ($badan['noKartu'] ?? '');
        if (!isset($state['kegiatan'][$eduId]) || !preg_match('/^\d{13}$/', $noKartu)) {
            return ['ok' => false, 'code' => 412, 'message' => 'eduId / No. Kartu tidak valid', 'response' => null];
        }
        $state['peserta'][$eduId][$noKartu] = ['noKartu' => $noKartu, 'nama' => 'Peserta ' . substr($noKartu, -4), 'sex' => '-', 'tglLahir' => '-'];

        return self::dibuat('noKartu', $noKartu);
    }

    private static function hapusKegiatan(array &$state, string $eduId): array
    {
        if (!isset($state['kegiatan'][$eduId])) {
            return ['ok' => false, 'code' => 404, 'message' => 'Data tidak ditemukan', 'response' => null];
        }
        unset($state['kegiatan'][$eduId], $state['peserta'][$eduId]);

        return ['ok' => true, 'code' => 200, 'message' => 'OK', 'response' => null];
    }

    private static function hapus(?array &$wadah, string $kunci): array
    {
        if (!isset($wadah[$kunci])) {
            return ['ok' => false, 'code' => 404, 'message' => 'Data tidak ditemukan', 'response' => null];
        }
        unset($wadah[$kunci]);

        return ['ok' => true, 'code' => 200, 'message' => 'OK', 'response' => null];
    }
}
