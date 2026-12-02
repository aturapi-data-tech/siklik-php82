<?php

namespace App\Support;

/**
 * Identitas petugas yang login untuk stempel EMR (TTD perawat, petugas penilai nyeri/jatuh/gizi/dekubitus).
 *
 * Stempel memakai users.myuser_name + users.myuser_code (diisi di User Control). Akun tanpa keduanya
 * dulu gagal dengan pesan validasi berbahasa Inggris ("The form entry nyeri.petugas penilai field is
 * required") atau diam-diam menyimpan nama kosong — sekarang ditolak dengan pesan yang jelas.
 */
final class PetugasLogin
{
    /** Pesan penolakan bila akun belum punya Nama/Kode Petugas; null bila lengkap. */
    public static function pesanBelumLengkap(): ?string
    {
        $user = auth()->user();
        if ($user && filled($user->myuser_name) && filled($user->myuser_code)) {
            return null;
        }

        return 'Akun Anda belum punya Nama Petugas / Kode Petugas. Minta admin mengisinya di Sistem → User Control, lalu coba lagi.';
    }
}
