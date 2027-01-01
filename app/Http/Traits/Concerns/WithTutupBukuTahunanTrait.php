<?php

namespace App\Http\Traits\Concerns;

use App\Support\Keuangan\TutupBukuTahunan;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\QueryException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * Isi bersama tab Tutup Buku Tahunan (Saldo Akun, Stok, Hutang & DP): isian tahun, status, konfirmasi, Proses, Batal.
 * Aturannya di App\Support\Keuangan\TutupBukuTahunan; tampilannya x-tutup-buku.status & x-tutup-buku.konfirmasi.
 *
 * Pemakai menyediakan: jenisTutupBuku(), barisSaldoAwal() (dari pratinjau yang tampil), bersihkanHitungan().
 */
trait WithTutupBukuTahunanTrait
{
    /** Tahun yang ditutup — menghasilkan saldo awal tahun berikutnya. Diisi server dari tahunTeks. */
    #[Locked]
    public int $tahun = 0;

    /** Isian tahun (teks, bukan dropdown) — dipakai bila 4 digit & dalam rentang 2020..tahun ini. */
    public string $tahunTeks = '';

    /** Dialog yang terbuka: '' | 'proses' | 'batal'. */
    public string $konfirmasi = '';

    /** Salah satu konstanta TutupBukuTahunan (AKUN, STOK_MEDIS, …). */
    abstract protected function jenisTutupBuku(): string;

    /** Baris saldo awal T+1 menurut hitungan sekarang — hanya untuk dibandingkan dengan yang tersimpan. */
    abstract protected function barisSaldoAwal(): array;

    /** Buang hasil hitungan (computed) tahun sebelumnya. */
    abstract protected function bersihkanHitungan(): void;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('keuangan.tutup-buku.lihat'), 403, 'Anda tidak memiliki akses ke Tutup Buku.');
        $this->tahun = (int) Carbon::now()->year - 1;
        $this->tahunTeks = (string) $this->tahun;
    }

    public function updatedTahunTeks(): void
    {
        if (preg_match('/^\d{4}$/', $this->tahunTeks) && (int) $this->tahunTeks >= 2020 && (int) $this->tahunTeks <= (int) Carbon::now()->year) {
            $this->tahun = (int) $this->tahunTeks;
            $this->segarkan();
        }
    }

    /** @return array{sudah: bool, jumlah: int, bolehBatal: bool} */
    #[Computed]
    public function statusTutupBuku(): array
    {
        return TutupBukuTahunan::status($this->jenisTutupBuku(), $this->tahun);
    }

    /** Sesudah diproses: jumlah baris yang hitungannya sekarang beda dengan saldo awal tersimpan (0 = masih sesuai). */
    #[Computed]
    public function jumlahBerubah(): int
    {
        return $this->statusTutupBuku['sudah']
            ? TutupBukuTahunan::jumlahBerubah($this->jenisTutupBuku(), $this->tahun, $this->barisSaldoAwal())
            : 0;
    }

    public function siapkanProses(): void
    {
        if ($this->bolehUbah()) {
            $this->konfirmasi = 'proses';
        }
    }

    public function siapkanBatal(): void
    {
        if ($this->bolehUbah()) {
            $this->konfirmasi = 'batal';
        }
    }

    public function tutupKonfirmasi(): void
    {
        $this->konfirmasi = '';
    }

    public function proses(): void
    {
        $this->jalankan(function () {
            $hasil = TutupBukuTahunan::proses($this->jenisTutupBuku(), $this->tahun);

            return "Tutup buku {$this->tahun} selesai: {$hasil['dibuat']} baris saldo awal {$hasil['tahunBaru']} dibuat.";
        });
    }

    public function batalTutupBuku(): void
    {
        $this->jalankan(function () {
            $hasil = TutupBukuTahunan::batal($this->jenisTutupBuku(), $this->tahun);

            return "Tutup buku {$this->tahun} dibatalkan: {$hasil['dihapus']} baris saldo awal {$hasil['tahunBaru']} dihapus. Proses ulang setelah data dibetulkan.";
        });
    }

    private function jalankan(\Closure $aksi): void
    {
        $this->konfirmasi = '';
        if (! $this->bolehUbah()) {
            return;
        }

        try {
            $pesan = $aksi();
            $this->dispatch('toast', type: 'success', message: $pesan);
        } catch (DomainException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (QueryException $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal, tidak ada yang berubah: '.$e->getMessage());
        }
        $this->segarkan();
    }

    private function bolehUbah(): bool
    {
        if (auth()->user()?->can('keuangan.tutup-buku.ubah')) {
            return true;
        }
        $this->dispatch('toast', type: 'error', message: 'Anda tidak memiliki akses untuk memproses atau membatalkan tutup buku.');

        return false;
    }

    private function segarkan(): void
    {
        $this->konfirmasi = '';
        $this->bersihkanHitungan();
        unset($this->statusTutupBuku, $this->jumlahBerubah);
    }
}
