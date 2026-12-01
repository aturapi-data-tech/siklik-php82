<?php

namespace App\Http\Controllers\Api\Sikeu;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthSikeuApi;
use App\Models\User;
use App\Support\Api\JwtSikeu;
use App\Support\Keuangan\Jurnal;
use App\Support\Keuangan\JurnalCabang;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * API SIKEU (aplikasi keuangan), baca-saja — port sirus-php82 dengan KONTRAK YANG SAMA, supaya SIKEU bisa
 * menarik sirus maupun siklik dengan satu klien. Lihat docs/api-sikeu.md.
 *
 *   POST /api/sikeu/token                            {username, password} → {token, token_type, expires_in}
 *   GET  /api/sikeu/akun                             bagan akun skacc_accountses, NAMA FIELD SIRUS
 *   GET  /api/sikeu/cabang                           katalog cabang jurnal: no, kunci, sumber, label
 *   GET  /api/sikeu/jurnal/{tahun}/{bulan}?cabang=N  SEMUA baris jurnal cabang N pada bulan itu
 *   GET  /api/sikeu/saldo-awal/{tahun}               saldo awal akun per 1 Januari (sktxn_saldoawalakuns)
 *
 * Satu panggilan = satu cabang (satu SELECT tanpa UNION, aman dari wrong-result Oracle 10.2.0.1). Cabang semu
 * HPP (App\Support\Keuangan\Hpp) TIDAK dikirim — SIKEU menghitung HPP sendiri. shift selalu "1" (siklik tanpa shift).
 * Akun API = user siklik (tabel users) ber-role services.sikeu.role ('Api Sikeu', buat lewat `php artisan sikeu-api:akun`).
 */
class JurnalApiController extends Controller
{
    private const OPSI_JSON = JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE;

    /** Semua cabang siklik bersumber dari jurnal transaksi (padanan view SKVIEW_ACCOUNTS). */
    private const SUMBER_CABANG = 'ACCOUNTS';

    public function token(Request $request): JsonResponse
    {
        if (JwtSikeu::secret() === '') {
            return response()->json(['error' => 'API SIKEU tidak aktif (SIKEU_API_JWT_SECRET belum diatur di .env).'], 503);
        }
        $whitelist = array_filter(array_map('trim', explode(',', (string) config('services.sikeu.ip_whitelist', ''))));
        if ($whitelist !== [] && ! in_array($request->ip(), $whitelist, true)) {
            return response()->json(['error' => 'IP tidak diizinkan.'], 403);
        }
        $username = (string) $request->input('username', '');
        $user = $username !== '' ? User::where('name', $username)->first() : null;
        // Validasi lewat id (login web siklik pakai email; akun API dikenali dari users.name).
        $sah = $user !== null && Auth::validate(['id' => $user->id, 'password' => (string) $request->input('password', '')]);
        if (! $sah || ! AuthSikeuApi::akunBoleh($user)) {
            return response()->json(['error' => 'Username / password API salah, akun nonaktif, atau bukan akun API SIKEU.'], 401);
        }

        return response()->json(['token' => JwtSikeu::terbitkan($user->name), 'token_type' => 'Bearer', 'expires_in' => JwtSikeu::ttl()]);
    }

    /** Bagan akun. Kolom siklik dipetakan ke nama field sirus (acc_desc → acc_name, gra_id → acc_group, acc_dk_status → dk_status). */
    public function akun(): JsonResponse
    {
        $akunList = DB::table('skacc_accountses')
            ->orderBy('acc_id')
            ->get(['acc_id', 'acc_desc', 'gra_id', 'active_status', 'acc_dk_status', 'kas_status'])
            ->map(fn ($akun) => [
                'acc_id' => self::teks($akun->acc_id),
                'acc_name' => self::teks($akun->acc_desc),
                'acc_group' => self::teks($akun->gra_id),
                'active_status' => self::teks($akun->active_status),
                'dk_status' => self::teks($akun->acc_dk_status),
                'kas_status' => self::teks($akun->kas_status),
            ]);

        return response()->json(['akun' => $akunList->values()], 200, [], self::OPSI_JSON);
    }

    /** Katalog cabang. `kunci` tetap antar-panggilan selama definisi cabangnya tidak diubah. */
    public function cabang(): JsonResponse
    {
        $cabangList = collect(JurnalCabang::semua())->map(fn (array $cabang, int $nomor) => [
            'no' => $nomor,
            'kunci' => Jurnal::kunciCabang($cabang),
            'sumber' => self::SUMBER_CABANG,
            'label' => $cabang['label'],
        ]);

        return response()->json([
            'api_versi' => 1,
            'sumber_sistem' => 'siklik',
            'jumlah' => $cabangList->count(),
            'cabang' => $cabangList->values(),
        ], 200, [], self::OPSI_JSON);
    }

    public function jurnal(Request $request, string $tahun, string $bulan): JsonResponse
    {
        if (! preg_match('/^\d{4}$/', $tahun) || ! preg_match('/^(0[1-9]|1[0-2])$/', $bulan)) {
            return response()->json(['error' => 'Periode harus /{tahun 4 digit}/{bulan 01-12}.'], 422);
        }
        $cabangList = JurnalCabang::semua();
        $nomor = $request->query('cabang');
        if (! is_string($nomor) || ! ctype_digit($nomor) || ! isset($cabangList[(int) $nomor])) {
            return response()->json(['error' => 'Parameter ?cabang= wajib, nomor 0–'.(count($cabangList) - 1).' (lihat /api/sikeu/cabang).'], 422);
        }
        $cabang = $cabangList[(int) $nomor];
        $awalBulan = Carbon::createFromFormat('Y-m-d', "{$tahun}-{$bulan}-01")->startOfDay();

        $barisList = array_map(fn ($baris) => [
            'txn_name' => trim((string) $baris->txn_name),
            'txn_acc' => $baris->txn_acc === null ? null : trim((string) $baris->txn_acc),
            'txn_acc_k' => $baris->txn_acc_k === null ? null : trim((string) $baris->txn_acc_k),
            'shift' => '1',
            'txn_date' => $baris->txn_date,
            'txn_d' => (float) ($baris->txn_d ?? 0),
            'txn_k' => (float) ($baris->txn_k ?? 0),
        ], Jurnal::barisCabang($cabang, $awalBulan->toDateString(), $awalBulan->copy()->endOfMonth()->toDateString()));

        return response()->json([
            'tahun' => $tahun, 'bulan' => $bulan,
            'cabang' => ['no' => (int) $nomor, 'kunci' => Jurnal::kunciCabang($cabang), 'sumber' => self::SUMBER_CABANG],
            'jumlah' => count($barisList),
            'baris' => $barisList,
        ], 200, [], self::OPSI_JSON);
    }

    /**
     * Saldo awal akun per 1 Januari tahun itu, apa adanya dari sktxn_saldoawalakuns.
     * SIKEU menghitung nilai bertanda = sa_acc_d - sa_acc_k; total D/K TIDAK dijamin seimbang.
     */
    public function saldoAwal(string $tahun): JsonResponse
    {
        if (! preg_match('/^\d{4}$/', $tahun)) {
            return response()->json(['error' => 'Tahun harus 4 digit.'], 422);
        }
        $saldoList = DB::table('sktxn_saldoawalakuns as s')
            ->leftJoin('skacc_accountses as a', 'a.acc_id', '=', 's.acc_id')
            ->where('s.sa_year', $tahun)->orderBy('s.acc_id')
            ->get(['s.acc_id', 'a.acc_desc', 'a.acc_dk_status', 's.sa_acc_d', 's.sa_acc_k'])
            ->map(fn ($saldo) => [
                'acc_id' => trim((string) $saldo->acc_id),
                'acc_name' => trim((string) $saldo->acc_desc),
                'dk_status' => trim((string) $saldo->acc_dk_status),
                'sa_acc_d' => (float) $saldo->sa_acc_d,
                'sa_acc_k' => (float) $saldo->sa_acc_k,
            ]);

        return response()->json(['tahun' => $tahun, 'jumlah' => $saldoList->count(), 'saldo' => $saldoList->values()], 200, [], self::OPSI_JSON);
    }

    private static function teks(mixed $nilai): ?string
    {
        return $nilai === null ? null : trim((string) $nilai);
    }
}
