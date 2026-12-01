<?php

namespace App\Services;

use App\Models\User;
use App\Support\AksesHalaman;
use App\Support\ProgramAkses;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * AppMenu — sumber tunggal definisi menu aplikasi (dashboard + sidebar).
 *
 * - `all()` mengembalikan semua entri (defensive: skip route yang tidak terdaftar)
 * - `forUser($user)` filter menurut hak akses (App\Support\AksesHalaman)
 * - `grouped($user)` filter + sort + group by 'group' untuk render UI.
 *
 * Definisi menu ada di berkas program app/Akses/Program/<Kelompok>/*.php (App\Support\ProgramAkses),
 * pola sirus-php82 (port 1 Des 2026). Kolom 'roles' tiap entri = centang AWAL saja; yang berlaku
 * centang "Lihat" per role di Role Control.
 */
class AppMenu
{
    /**
     * Penanda 'roles' untuk menu yang boleh dilihat SEMUA role (juga user tanpa role).
     */
    public const SEMUA_ROLE = '*';

    /** @return array<int, array<string, mixed>> */
    public static function all(): array
    {
        $entry = function (array $m): ?array {
            if (!Route::has($m['route'])) {
                return null;
            }
            $m['href'] = route($m['route'], $m['params'] ?? []);
            return $m;
        };

        return array_values(array_filter(self::definitions($entry)));
    }

    /**
     * Menu yang boleh dilihat user — keputusan di App\Support\AksesHalaman (centang "Lihat"
     * per role di Role Control), SAMA dengan penjaga URL CekAksesHalaman: menu yang tampil =
     * halaman yang boleh dibuka.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forUser(?User $user): array
    {
        if (!$user) {
            return [];
        }

        return array_values(array_filter(
            self::all(),
            fn ($m) => AksesHalaman::boleh($user, $m['route']),
        ));
    }

    /** Sorted + grouped by 'group'. Cocok untuk render sidebar/dashboard. */
    public static function grouped(?User $user): Collection
    {
        return collect(self::forUser($user))
            ->sortBy([['groupOrder', 'asc'], ['order', 'asc']])
            ->groupBy('group');
    }

    /**
     * Definisi semua menu — DIAMBIL dari berkas program (App\Support\ProgramAkses).
     * Setiap entry: ['group','groupOrder','order','route','title','desc','roles','badge'].
     * Opsional (docs/standar-hak-akses.md): 'aksi', 'rolesAksi', 'khusus'.
     *
     * @param  callable(array):?array  $entry
     * @return array<int, ?array<string, mixed>>
     */
    private static function definitions(callable $entry): array
    {
        return array_map($entry, ProgramAkses::menu());
    }
}
