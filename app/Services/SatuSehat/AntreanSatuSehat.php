<?php

namespace App\Services\SatuSehat;

// ┌─ SATUSEHAT ─────────────────────────────────────────────────────────────
// │ Peta        : — (pintu pemicu → antrean)
// │ Jalur       : RJ
// │ Arah data   : titik alur pelayanan → jadwalkanKirimRj() (satu langkah) / jadwalkanPemicuRj() → PEMICU_RJ
// │               → job KirimSatuSehatRj (queue database, antrean `satusehat`)
// │ Catatan     : TIDAK PERNAH melempar. SATUSEHAT_ANTREAN=false = tidak menaruh apa pun. Gagal menaruh = dicatat
// │               di log + SKTXN_SATUSEHAT_KIRIMS (GAGAL, tampil di Status Kirim), pemanggil mendapat false.
// │               Worker: `php artisan queue:work database --queue=satusehat,default` (supervisor/systemd di server).
// └─────────────────────────────────────────────────────────────────────────

use App\Jobs\SatuSehat\KirimSatuSehatRj;
use App\Services\SatuSehat\Kirim\DaftarLangkahKirim;
use App\Support\EresepJson;
use App\Support\Terminologi\C10AllergyIntoleranceSnomed;
use Illuminate\Support\Facades\Log;

/**
 * Satu-satunya pintu yang dipakai alur pelayanan untuk menaruh kiriman SATUSEHAT ke antrean.
 * Panggil SESUDAH transaksi DB selesai (data yang akan dibaca worker sudah tersimpan).
 */
final class AntreanSatuSehat
{
    /** Toast baku bila pemicu gagal menaruh ke antrean — pekerjaan petugasnya sendiri tetap tersimpan. */
    public const PESAN_TAK_MASUK_ANTREAN = 'Kirim otomatis SATUSEHAT tidak masuk antrean. Kirim lewat menu Kirim Satu Sehat.';

    /**
     * @param  int $tundaDetik jeda sebelum dikerjakan — perubahan beruntun (MR menambah beberapa ICD-10)
     *                         terkumpul jadi satu kiriman yang membaca data terakhir
     * @return bool false = gagal ditaruh (sudah dicatat ke tabel status); true = ditaruh / sengaja tak dipakai.
     */
    public static function jadwalkanKirimRj(string $rjNo, string $langkahKirim, int $tundaDetik = 0): bool
    {
        return self::jadwalkanKirim('RJ', $rjNo, $langkahKirim, $tundaDetik);
    }

    /** Inti jadwalkanKirimRj. */
    private static function jadwalkanKirim(string $jalur, string $rjNo, string $langkahKirim, int $tundaDetik): bool
    {
        try {
            if (!DaftarLangkahKirim::ada($jalur, $langkahKirim)) {
                Log::warning("SATUSEHAT antrean: langkah {$jalur} tidak dikenal '{$langkahKirim}' ({$jalur} {$rjNo}) — tidak ditaruh.");

                return true;
            }
            if ($rjNo === '' || !config('satusehat.antrean')) {
                return true;
            }

            // Satu pernyataan, tanpa variabel: PendingDispatch baru menaruh ke antrean saat objeknya
            // dihancurkan — harus terjadi DI DALAM try ini supaya antrean rusak tetap tertangkap.
            KirimSatuSehatRj::dispatch($rjNo, $langkahKirim)
                ->delay($tundaDetik > 0 ? now()->addSeconds($tundaDetik) : null);

            return true;
        } catch (\Throwable $exception) {
            // Antrean bermasalah: jangan gagalkan pekerjaan petugas — catat supaya tampil di Status Kirim.
            Log::warning("SATUSEHAT antrean: {$jalur}:{$rjNo}:{$langkahKirim} GAGAL ditaruh — " . rtrim($exception->getMessage(), '.') . ". Kirim lewat tombol modal.");
            StatusKirimSatuSehat::tandaiGagalAkhir($jalur, $rjNo, $langkahKirim, 'Antrean tidak terjangkau - kirim manual.');

            return false;
        }
    }

    /**
     * PEMICU RJ → langkah yang ditaruh. Satu pemicu = satu kejadian di lapangan saat bagian EMR-nya SAH
     * (bukan tiap Simpan): datanya sudah final, jadi yang terkirim bukan versi setengah jadi.
     * TaskId4 (encounter) & tambah diagnosa (condition) memakai jadwalkanKirimRj() langsung. siklik jarang memakai
     * TaskId4 → Encounter biasanya terkirim lewat pengaman di pemicu TTD Dokter.
     * Finish Encounter & Resume Medis SENGAJA tidak ada di sini (manual, sama dengan sirus).
     */
    public const PEMICU_RJ = [
        // Dokter mengesahkan rekam medis (TTD biasa & TTD atas nama dokter).
        'ttd-dokter' => [
            'condition', 'observation', 'head-to-toe', 'nyeri-kesadaran', 'penilaian', 'status-psikologis', 'riwayat-perjalanan',
            'procedure', 'clinical-impression', 'prognosis', 'rencana-rawat', 'rencana-tindak-lanjut', 'kondisi-pulang', 'medication-request',
            // "Tidak ada alergi" (716186003) tidak butuh Coding — jangan menunggu Simpan Coding yang belum tentu terjadi.
            'allergy',
            // Hanya bila SNOMED-nya sudah terpasang (Coding): buka kunci → keluhan diubah → TTD ulang = update (PUT).
            'chief-complaint',
        ],
        // Kode SNOMED/KFA baru terpasang lewat layar Coding — keluhan/riwayat/alergi menunggu ini.
        'simpan-coding' => [
            'chief-complaint', 'keluhan-penyerta', 'riwayat-penyakit', 'riwayat-keluarga', 'riwayat-pengobatan', 'allergy',
        ],
        'hasil-lab' => ['lab'],
        'bacaan-radiologi' => ['radiologi'],
        'telaah-resep' => ['telaah-resep'],
        // Resep ikut ditaruh sebagai pengaman: dispense menunjuk MedicationRequest-nya.
        'obat-diserahkan' => ['medication-request', 'medication-dispense'],
    ];

    /** Jeda sesudah Encounter pengaman — Encounter harus sudah jadi sebelum resource lain menunjuknya. */
    private const JEDA_SESUDAH_ENCOUNTER = 30;

    /** Langkah yang bergantung pada langkah lain di pemicu yang sama → jeda tambahan. */
    private const JEDA_TAMBAHAN = ['medication-dispense' => 30];

    /**
     * Taruh semua langkah milik satu pemicu. Encounter didahulukan sebagai PENGAMAN (perawat lupa TaskId4),
     * langkah lain menyusul sesudah jeda. Langkah yang datanya memang opsional (tindakan, resep, diagnosa) hanya
     * ditaruh bila datanya ada — supaya pasien tanpa resep tidak muncul merah palsu di Monitoring.
     *
     * TIDAK memeriksa "sudah terkirim" — itu tugas worker (MesinKirim membaca JSON sesudah kunci didapat).
     * Pengecualian: Encounter yang id-nya sudah ada tidak ditaruh lagi, karena bila antrean rusak catatan
     * "antrean tak terjangkau" akan menimpa status hijaunya.
     *
     * @return bool false = antrean tak terjangkau (langkah pertama sudah dicatat ke tabel status) → pemanggil toast.
     */
    public static function jadwalkanPemicuRj(string $rjNo, string $pemicu): bool
    {
        return self::jadwalkanPemicu('RJ', self::PEMICU_RJ, $rjNo, $pemicu);
    }

    /**
     * Inti jadwalkanPemicuRj.
     *
     * @param  array<string, list<string>> $daftarPemicu PEMICU_RJ
     */
    private static function jadwalkanPemicu(string $jalur, array $daftarPemicu, string $rjNo, string $pemicu): bool
    {
        if (!isset($daftarPemicu[$pemicu])) {
            Log::warning("SATUSEHAT antrean: pemicu {$jalur} tidak dikenal '{$pemicu}' ({$jalur} {$rjNo}) — tidak ditaruh.");

            return true;
        }
        if ($rjNo === '' || !config('satusehat.antrean')) {
            return true;
        }

        try {
            $dataKunjungan = DaftarLangkahKirim::sumberData($jalur)->baca($rjNo);
        } catch (\Throwable $exception) {
            // Data tak terbaca: taruh semua, worker yang akan menolak dengan pesan yang jelas.
            $dataKunjungan = null;
        }

        $langkahList = array_values(array_filter(
            $daftarPemicu[$pemicu],
            fn(string $langkahKirim) => $dataKunjungan === null || self::adaDataLangkah($jalur, $langkahKirim, $dataKunjungan, $pemicu),
        ));
        $jedaDetik = 0;
        if ($dataKunjungan === null || blank($dataKunjungan['satusehat']['encounterId'] ?? '')) {
            array_unshift($langkahList, 'encounter');
            $jedaDetik = self::JEDA_SESUDAH_ENCOUNTER;
        }

        foreach ($langkahList as $langkahKirim) {
            $tundaDetik = $langkahKirim === 'encounter' ? 0 : $jedaDetik + (self::JEDA_TAMBAHAN[$langkahKirim] ?? 0);
            if (!self::jadwalkanKirim($jalur, $rjNo, $langkahKirim, $tundaDetik)) {
                // Antrean rusak: berhenti — langkah berikutnya pasti gagal juga.
                return false;
            }
        }

        return true;
    }

    /** Data opsional: tak ada isinya = langkah memang tak perlu dikirim (bukan kekurangan EMR). */
    private static function adaDataLangkah(string $jalur, string $langkahKirim, array $dataKunjungan, string $pemicu): bool
    {
        return match ($langkahKirim) {
            // Di TTD Dokter alergi hanya ditaruh bila sudah bisa dikirim tanpa Coding. "Ya" tanpa alergen tetap
            // ditaruh saat Simpan Coding — di sana penolakannya (alergen belum diisi) memang perlu terlihat.
            'allergy' => $pemicu !== 'ttd-dokter' || self::alergiSiapTanpaCoding($dataKunjungan),
            // Di TTD Dokter keluhan utama hanya ditaruh bila kode SNOMED-nya sudah diisi lewat Coding SATUSEHAT.
            'chief-complaint' => $pemicu !== 'ttd-dokter' || trim((string) ($dataKunjungan['anamnesa']['keluhanUtama']['snomedCode'] ?? '')) !== '',
            'procedure' => !empty($dataKunjungan['procedure']),
            'clinical-impression' => !empty($dataKunjungan['diagnosis']),
            'medication-request', 'medication-dispense' => EresepJson::adaObat($dataKunjungan),
            // Belum ada diagnosa saat TTD = belum waktunya, bukan kekurangan.
            'condition' => !empty($dataKunjungan['diagnosis']) || trim((string) ($dataKunjungan['diagnosisFreeText'] ?? '')) !== '',
            'rencana-rawat' => trim((string) ($dataKunjungan['perencanaan']['terapi']['terapi'] ?? '')) !== '',
            default => true,
        };
    }

    /** "Tidak ada alergi" (kode dipaksa 716186003 oleh normalisasi) atau "Ya" yang alergennya sudah terisi. */
    private static function alergiSiapTanpaCoding(array $dataKunjungan): bool
    {
        $alergiPasienList = C10AllergyIntoleranceSnomed::normalisasi($dataKunjungan['anamnesa']['alergi'] ?? []);

        return ($alergiPasienList['adaAlergi'] ?? '') !== 'Ya'
            || !empty($alergiPasienList['alergenList'])
            || trim((string) ($alergiPasienList['snomedCode'] ?? '')) !== '';
    }
}
