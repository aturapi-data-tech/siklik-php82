<?php

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Services\SatuSehat\AntreanSatuSehat;

/**
 * KOMPONEN AKSI Batal antrian RJ (TaskId99) — berisi fungsi.
 *
 * Cetak-pattern: di-mount SEKALI sebagai sibling di antrian-apotek-rj & daftar-rj.
 * Tombol Batal tiap baris ada di list dan memicu komponen ini via
 * wire:click="$dispatch('task-id-batal-proses-rj', { rjNo })" (aksi Livewire).
 * Nol komponen Livewire per baris. Logika prosesTaskId99 IDENTIK versi lama.
 */
new class extends Component {
    use EmrRJTrait;

    #[Locked] // diisi server di proses(); dipakai WHERE update
    public ?int $rjNo = null;

    /* ===============================
     | ROUTER — dipicu tombol Batal baris via wire:click $dispatch
     =============================== */
    #[On('task-id-batal-proses-rj')]
    #[Authorize('antrean.batal')]
    public function proses(int $rjNo): void
    {
        $this->rjNo = $rjNo;
        $this->prosesTaskId99();
    }

    /* ===============================
     | PROSES TASK ID 99 (Batal Antrian)
     |
     | Alur:
     | 1. Guard rjNo + data kosong + noBooking
     | 2. Guard: tidak bisa batal jika taskId4 atau taskId5 sudah ada
     | 3. Set taskId99 timestamp jika belum ada
     | 4. lockRJRow + patch hanya key taskIdPelayanan — ATOMIK
    =============================== */
    public function prosesTaskId99(): void
    {
        Gate::authorize('antrean.batal');
        // 1. Guard: rjNo belum di-set
        if (empty($this->rjNo)) {
            $this->dispatch('toast', type: 'warning', message: 'Nomor RJ tidak boleh kosong', title: 'Peringatan');
            return;
        }

        try {
            // 2. Ambil data RJ — tanpa lock dulu, hanya untuk baca awal
            $data = $this->findDataRJ($this->rjNo);

            if (empty($data)) {
                $this->dispatch('toast', type: 'error', message: 'Data RJ tidak ditemukan', title: 'Error');
                return;
            }

            // 3. Guard: tidak bisa batal jika taskId4 sudah ada
            if (!empty($data['taskIdPelayanan']['taskId4'] ?? null)) {
                $this->dispatch('toast', type: 'error', message: 'Tidak dapat membatalkan antrian karena TaskId4 (Masuk Poli) sudah tercatat', title: 'Gagal');
                return;
            }

            // 4. Guard: tidak bisa batal jika taskId5 sudah ada
            if (!empty($data['taskIdPelayanan']['taskId5'] ?? null)) {
                $this->dispatch('toast', type: 'error', message: 'Tidak dapat membatalkan antrian karena TaskId5 (Panggil Antrian) sudah tercatat', title: 'Gagal');
                return;
            }

            // 5. Validasi noBooking
            $noBooking = $data['noBooking'] ?? null;
            if (empty($noBooking)) {
                $this->dispatch('toast', type: 'error', message: 'No Booking tidak ditemukan', title: 'Error');
                return;
            }

            // 6. Inisialisasi taskIdPelayanan jika belum ada
            $data['taskIdPelayanan'] ??= [];

            // 7. Notifikasi jika taskId99 sudah pernah tercatat
            if (!empty($data['taskIdPelayanan']['taskId99'])) {
                $this->dispatch('toast', type: 'warning', message: "TaskId99 sudah tercatat: {$data['taskIdPelayanan']['taskId99']}", title: 'Info');
            }

            // 8. Set taskId99 jika belum ada
            if (empty($data['taskIdPelayanan']['taskId99'])) {
                $data['taskIdPelayanan']['taskId99'] = Carbon::now(config('app.timezone'))->format('d/m/Y H:i:s');
            }

            // 9. Simpan ke DB — lock + patch hanya key taskIdPelayanan
            DB::transaction(function () use ($data) {
                $this->lockRJRow($this->rjNo);

                // Re-fetch setelah lock — patch hanya key taskIdPelayanan
                $existingData = $this->findDataRJ($this->rjNo) ?? [];

                if (empty($existingData)) {
                    throw new \RuntimeException('Data RJ tidak ditemukan saat akan disimpan.');
                }

                $existingData['taskIdPelayanan'] = $data['taskIdPelayanan'];
                $this->updateJsonRJ($this->rjNo, $existingData);
            });

            $this->dispatch('refresh-after-rj.saved');

            // SATUSEHAT: kunjungan batal yang Encounter-nya sudah terkirim → dibatalkan juga di sana.
            if (!empty($data['satusehat']['encounterId']) && !AntreanSatuSehat::jadwalkanKirimRj((string) $this->rjNo, 'encounter')) {
                $this->dispatch('toast', type: 'warning', message: AntreanSatuSehat::PESAN_TAK_MASUK_ANTREAN, title: 'SATUSEHAT');
            }
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage(), title: 'Error');
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Terjadi kesalahan: ' . $e->getMessage(), title: 'Error');
        }
    }
};
?>

{{-- Indikator proses global (host tak punya tombol sendiri — tombol Batal ada di baris list). --}}
<div wire:key="task-id-99-rj-host">
    <div wire:loading wire:target="proses, prosesTaskId99"
        class="fixed bottom-4 right-4 z-50 flex items-center gap-2 px-4 py-2.5 text-sm font-medium
               text-white bg-rose-600 rounded-xl shadow-lg dark:bg-rose-500">
        <x-loading />
        Membatalkan antrian…
    </div>
</div>
