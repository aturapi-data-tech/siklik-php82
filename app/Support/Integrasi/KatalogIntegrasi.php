<?php

namespace App\Support\Integrasi;

/**
 * KATALOG PENGATURAN INTEGRASI — daftar kunci config yang BOLEH diatur dari layar Sistem → Pengaturan Integrasi
 * (tabel SKMST_INTEGRASIS, menimpa .env). Kunci di luar katalog ditolak, jadi layar tak bisa dipakai mengubah
 * config lain (APP_KEY, koneksi DB siklik, dll.).
 *
 * Menambah aplikasi luar baru: tambah grup di sini (kunci = kunci config() yang sudah dibaca kodenya; nama env
 * hanya untuk keterangan "dari .env"). siklik:cek-invarian K2 memastikan setiap kunci memang ada di config/.
 *
 * Tipe: teks | url | angka | bool | rahasia (terenkripsi, tak pernah dikirim ke browser).
 */
final class KatalogIntegrasi
{
    /**
     * @return array<string, array{judul: string, ket: string, butuhRuteUlang?: bool, kolom: array<string, array{label: string, env: string, tipe: string, ket?: string}>}>
     */
    public static function grup(): array
    {
        $bpjs = fn (string $awal, string $env, bool $denganLogin = true) => array_merge([
            "{$awal}.url" => ['label' => 'Base URL', 'env' => "{$env}_URL", 'tipe' => 'url'],
            "{$awal}.cons_id" => ['label' => 'Cons ID', 'env' => "{$env}_CONS_ID", 'tipe' => 'teks'],
            "{$awal}.secret_key" => ['label' => 'Secret Key', 'env' => "{$env}_SECRET_KEY", 'tipe' => 'rahasia'],
            "{$awal}.user_key" => ['label' => 'User Key', 'env' => "{$env}_USER_KEY", 'tipe' => 'rahasia'],
        ], $denganLogin ? [
            "{$awal}.username" => ['label' => 'Username', 'env' => "{$env}_USERNAME", 'tipe' => 'teks'],
            "{$awal}.password" => ['label' => 'Password', 'env' => "{$env}_PASSWORD", 'tipe' => 'rahasia'],
        ] : []);

        return [
            'pcare' => [
                'judul' => 'BPJS PCare',
                'ket' => 'Pendaftaran & kunjungan FKTP, tindakan, MCU, Prolanis.',
                'kolom' => $bpjs('bpjs.pcare', 'PCARE') + [
                    'bpjs.pcare.provider' => ['label' => 'Kode Provider (PPK)', 'env' => 'PCARE_PROVIDER', 'tipe' => 'teks'],
                    'bpjs.pcare.desc' => ['label' => 'Nama Provider', 'env' => 'PCARE_DESC', 'tipe' => 'teks'],
                    'bpjs.pcare.simulasi' => ['label' => 'Mode simulasi (layanan tambahan)', 'env' => 'PCARE_SIMULASI', 'tipe' => 'bool',
                        'ket' => 'Tindakan/MCU/Prolanis dijawab tiruan, tidak dikirim ke BPJS.'],
                ],
            ],
            'sisrute' => [
                'judul' => 'BPJS PCare-Sisrute (Rujukan Kompetensi)',
                'ket' => 'Cons ID TERPISAH dari PCare (pcare-sisrute-rest). Kosong = memakai nilai PCare.',
                'kolom' => $bpjs('bpjs.sisrute', 'SISRUTE') + [
                    'bpjs.sisrute.kd_aplikasi' => ['label' => 'Kode Aplikasi', 'env' => 'SISRUTE_KD_APLIKASI', 'tipe' => 'teks'],
                    'bpjs.sisrute.content_type' => ['label' => 'Content-Type', 'env' => 'SISRUTE_CONTENT_TYPE', 'tipe' => 'teks',
                        'ket' => 'Kosong di server DEV, application/json di produksi.'],
                    'bpjs.sisrute.timeout' => ['label' => 'Timeout (detik)', 'env' => 'SISRUTE_HTTP_TIMEOUT', 'tipe' => 'angka'],
                    'bpjs.sisrute.simulasi' => ['label' => 'Mode simulasi', 'env' => 'SISRUTE_SIMULASI', 'tipe' => 'bool'],
                    'bpjs.sisrute.wilayah_propinsi' => ['label' => 'Wilayah rujukan bawaan — kode provinsi (BPS, mis. 35)', 'env' => 'SISRUTE_WILAYAH_PROPINSI', 'tipe' => 'teks'],
                    'bpjs.sisrute.wilayah_kabupaten' => ['label' => 'Wilayah rujukan bawaan — kode kab/kota (BPS, mis. 3504)', 'env' => 'SISRUTE_WILAYAH_KABUPATEN', 'tipe' => 'teks'],
                ],
            ],
            'antrean' => [
                'judul' => 'BPJS Antrean FKTP',
                'ket' => 'Antrean online (WS keluar) & akun yang dipakai Mobile JKN memanggil siklik (WS masuk).',
                'kolom' => $bpjs('bpjs.antrian', 'ANTRIAN', false) + [
                    'bpjs.antrian.timeout' => ['label' => 'Timeout (detik)', 'env' => 'ANTRIAN_HTTP_TIMEOUT', 'tipe' => 'angka'],
                    'bpjs.antrean_fktp.username' => ['label' => 'Username WS masuk', 'env' => 'ANTREAN_USERNAME', 'tipe' => 'teks'],
                    'bpjs.antrean_fktp.password' => ['label' => 'Password WS masuk', 'env' => 'ANTREAN_PASSWORD', 'tipe' => 'rahasia'],
                    'bpjs.antrean_fktp.jwt_secret' => ['label' => 'JWT secret WS masuk', 'env' => 'BPJS_JWT_SECRET', 'tipe' => 'rahasia', 'acak' => true,
                        'ket' => 'Kunci tanda tangan token milik klinik (tidak diserahkan ke BPJS). Min. 32 karakter — kosong = API Mobile JKN menolak. Pakai "Buat acak".'],
                ],
            ],
            'icare' => [
                'judul' => 'BPJS i-Care',
                'ket' => 'Riwayat pelayanan peserta JKN.',
                'kolom' => $bpjs('bpjs.icare', 'ICARE', false),
            ],
            'jaringan_bpjs' => [
                'judul' => 'Jaringan BPJS',
                'ket' => 'Proxy keluar & batas waktu untuk semua layanan BPJS.',
                'kolom' => [
                    'bpjs.proxy_aktif' => ['label' => 'Pakai proxy', 'env' => 'BPJS_PROXY_AKTIF', 'tipe' => 'bool'],
                    'bpjs.proxy_url' => ['label' => 'URL proxy', 'env' => 'BPJS_PROXY_URL', 'tipe' => 'url'],
                    'bpjs.ip_whitelist' => ['label' => 'IP yang di-whitelist BPJS', 'env' => 'BPJS_IP_WHITELIST', 'tipe' => 'teks'],
                    'bpjs.timeout' => ['label' => 'Timeout (detik)', 'env' => 'BPJS_HTTP_TIMEOUT', 'tipe' => 'angka'],
                    'bpjs.connect_timeout' => ['label' => 'Connect timeout (detik)', 'env' => 'BPJS_HTTP_CONNECT_TIMEOUT', 'tipe' => 'angka'],
                ],
            ],
            'satusehat' => [
                'judul' => 'SATUSEHAT',
                'ket' => 'Kirim Encounter, Condition, Observation, dll. ke Kemenkes.',
                'kolom' => [
                    'satusehat.auth_url' => ['label' => 'Auth URL', 'env' => 'SATUSEHAT_AUTH_URL', 'tipe' => 'url'],
                    'satusehat.base_url' => ['label' => 'Base URL', 'env' => 'SATUSEHAT_BASE_URL', 'tipe' => 'url'],
                    'satusehat.client_id' => ['label' => 'Client ID', 'env' => 'SATUSEHAT_CLIENT_ID', 'tipe' => 'teks'],
                    'satusehat.secret_id' => ['label' => 'Client Secret', 'env' => 'SATUSEHAT_SECRET_ID', 'tipe' => 'rahasia'],
                    'satusehat.organization_id' => ['label' => 'Organization ID', 'env' => 'SATUSEHAT_ORGANIZATION_ID', 'tipe' => 'teks'],
                    'satusehat.organization_name' => ['label' => 'Nama Organisasi', 'env' => 'SATUSEHAT_ORGANIZATION_NAME', 'tipe' => 'teks'],
                    'satusehat.timeout' => ['label' => 'Timeout (detik)', 'env' => 'SATUSEHAT_HTTP_TIMEOUT', 'tipe' => 'angka'],
                    'satusehat.rujukan_simulasi' => ['label' => 'Mode simulasi Rujukan IGD/Ranap (FHIR)', 'env' => 'SATUSEHAT_RUJUKAN_SIMULASI', 'tipe' => 'bool'],
                    'satusehat.pj_lab_dr_id' => ['label' => 'Dokter PJ Laboratorium (dr_id)', 'env' => 'SATUSEHAT_PJ_LAB_DR_ID', 'tipe' => 'teks'],
                    'satusehat.pj_radiologi_dr_id' => ['label' => 'Dokter PJ Radiologi (dr_id)', 'env' => 'SATUSEHAT_PJ_RADIOLOGI_DR_ID', 'tipe' => 'teks'],
                ],
            ],
            'mindray' => [
                'judul' => 'Mindray (alat laboratorium)',
                'ket' => 'Database Oracle alat Mindray — hasil lab ditarik dari sini di Pemeriksaan Laboratorium.',
                'tes' => 'mindray',
                'kolom' => [
                    'database.connections.oracle_mindray.host' => ['label' => 'Host', 'env' => 'MINDRAY_DB_HOST', 'tipe' => 'teks'],
                    'database.connections.oracle_mindray.port' => ['label' => 'Port', 'env' => 'MINDRAY_DB_PORT', 'tipe' => 'angka'],
                    'database.connections.oracle_mindray.service_name' => ['label' => 'Service name', 'env' => 'MINDRAY_DB_SERVICE_NAME', 'tipe' => 'teks'],
                    'database.connections.oracle_mindray.database' => ['label' => 'Database (SID)', 'env' => 'MINDRAY_DB_DATABASE', 'tipe' => 'teks'],
                    'database.connections.oracle_mindray.username' => ['label' => 'Username', 'env' => 'MINDRAY_DB_USERNAME', 'tipe' => 'teks'],
                    'database.connections.oracle_mindray.password' => ['label' => 'Password', 'env' => 'MINDRAY_DB_PASSWORD', 'tipe' => 'rahasia'],
                ],
            ],
            'sikeu' => [
                'judul' => 'API SIKEU (aplikasi keuangan)',
                'ket' => 'API baca-saja untuk SIKEU. API aktif bila JWT secret ≥ 32 karakter.',
                'butuhRuteUlang' => true,
                'kolom' => [
                    'services.sikeu.jwt_secret' => ['label' => 'JWT secret', 'env' => 'SIKEU_API_JWT_SECRET', 'tipe' => 'rahasia',
                        'ket' => 'Minimal 32 karakter; sama dengan yang diisi di SIKEU.'],
                    'services.sikeu.host' => ['label' => 'Host khusus API', 'env' => 'SIKEU_API_HOST', 'tipe' => 'teks',
                        'ket' => 'Tanpa http:// & port. Kosong = host siklik biasa.'],
                    'services.sikeu.role' => ['label' => 'Role akun API', 'env' => 'SIKEU_API_ROLE', 'tipe' => 'teks'],
                    'services.sikeu.token_ttl' => ['label' => 'Umur token (detik)', 'env' => 'SIKEU_API_TOKEN_TTL', 'tipe' => 'angka'],
                    'services.sikeu.ip_whitelist' => ['label' => 'IP yang diizinkan', 'env' => 'SIKEU_API_IP_WHITELIST', 'tipe' => 'teks',
                        'ket' => 'Pisahkan koma. Kosong = semua IP.'],
                ],
            ],
        ];
    }

    /** @return array<string, array{label: string, env: string, tipe: string, grup: string}> kunci => definisi */
    public static function kolom(): array
    {
        static $semua = null;
        if ($semua === null) {
            $semua = [];
            foreach (self::grup() as $kodeGrup => $grup) {
                foreach ($grup['kolom'] as $kunci => $def) {
                    $semua[$kunci] = $def + ['grup' => $kodeGrup];
                }
            }
        }

        return $semua;
    }

    public static function dikenal(string $kunci): bool
    {
        return isset(self::kolom()[$kunci]);
    }

    public static function rahasia(string $kunci): bool
    {
        return (self::kolom()[$kunci]['tipe'] ?? '') === 'rahasia';
    }
}
