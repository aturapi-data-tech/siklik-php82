<?php

namespace App\Support\Tutorial;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * TUTORIAL PENGGUNA — dibaca langsung dari docs/tutorial/NN-*.md (satu sumber: file di repo, bukan DB).
 *
 * Menambah bagian = menambah berkas `docs/tutorial/04-judul.md` (+ gambar di docs/tutorial/img/);
 * otomatis muncul di menu Bantuan → Tutorial, urut nomor depan. Judul = baris `# ` pertama
 * (awalan "Tutorial SIKLIK — " dibuang). Tautan antar-bagian (`02-x.md`) & gambar (`img/x.jpg`)
 * ditulis relatif seperti biasa di markdown dan diubah ke URL aplikasi saat dirender.
 */
final class Tutorial
{
    public const FOLDER = 'docs/tutorial';

    /** Nama berkas bagian: dua angka + slug. Juga pagar terhadap path traversal. */
    private const POLA_BAGIAN = '/^\d{2}-[a-z0-9-]+$/';

    /** Gambar yang boleh dilayani dari docs/tutorial/img. */
    public const POLA_GAMBAR = '/^[A-Za-z0-9._-]+\.(jpe?g|png|gif|webp)$/';

    /** @return array<string, string> slug => judul, urut nomor */
    public static function daftar(): array
    {
        $hasil = [];
        foreach (File::glob(base_path(self::FOLDER . '/[0-9][0-9]-*.md')) ?: [] as $berkas) {
            $slug = pathinfo($berkas, PATHINFO_FILENAME);
            if (preg_match(self::POLA_BAGIAN, $slug)) {
                $hasil[$slug] = self::judul((string) File::get($berkas), $slug);
            }
        }
        ksort($hasil, SORT_STRING);

        return $hasil;
    }

    public static function ada(?string $slug): bool
    {
        return $slug !== null && preg_match(self::POLA_BAGIAN, $slug) === 1
            && File::exists(base_path(self::FOLDER . "/{$slug}.md"));
    }

    /**
     * @return array{judul: string, html: string, isi: array<string, string>}  isi = daftar subjudul (id => teks)
     */
    public static function bagian(string $slug): array
    {
        $md = (string) File::get(base_path(self::FOLDER . "/{$slug}.md"));
        $html = (string) Str::markdown($md, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        // Judul halaman sudah tampil di kepala halaman — h1 berkas dibuang.
        $html = preg_replace('#<h1>.*?</h1>#s', '', $html, 1);

        // Gambar relatif → rute gambar tutorial.
        $html = preg_replace_callback('#src="img/([^"]+)"#', fn ($m) => preg_match(self::POLA_GAMBAR, $m[1])
            ? 'src="' . e(route('bantuan.tutorial.gambar', $m[1])) . '" loading="lazy"'
            : 'src=""', $html);

        // Tautan ke bagian lain (`02-x.md` atau `02-x.md#anu`) → rute tutorial.
        $html = preg_replace_callback('#href="(\d{2}-[a-z0-9-]+)\.md(\#[^"]*)?"#', fn ($m) => self::ada($m[1])
            ? 'href="' . e(route('bantuan.tutorial', $m[1])) . ($m[2] ?? '') . '"'
            : 'href="#"', $html);

        // Subjudul h2 diberi id → daftar "Di halaman ini".
        $isi = [];
        $html = preg_replace_callback('#<h2>(.*?)</h2>#s', function ($m) use (&$isi) {
            $teks = trim(html_entity_decode(strip_tags($m[1])));
            $id = Str::slug($teks) ?: 'bagian-' . (count($isi) + 1);
            while (isset($isi[$id])) {
                $id .= '-2';
            }
            $isi[$id] = $teks;

            return '<h2 id="' . $id . '">' . $m[1] . '</h2>';
        }, $html);

        return ['judul' => self::judul($md, $slug), 'html' => $html, 'isi' => $isi];
    }

    private static function judul(string $md, string $slug): string
    {
        if (preg_match('/^#\s+(.+)$/m', $md, $m)) {
            return trim((string) preg_replace('/^Tutorial SIKLIK\s*[—-]\s*/u', '', trim($m[1])));
        }

        return Str::headline(substr($slug, 3));
    }
}
