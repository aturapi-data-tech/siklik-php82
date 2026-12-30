<?php

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Services\Bpjs\BatalLayananBpjsRj;
use App\Services\SatuSehat\BatalLayanan\LangkahBatalLayanan;
use App\Services\SatuSehat\HasilKirim;
use App\Services\SatuSehat\Kirim\MesinKirim;
use App\Services\SatuSehat\StatusKirimSatuSehat;
use App\Support\TaskIdAntrean;

/**
 * KOMPONEN AKSI Batal Layanan RJ (stempel lokal taskId99).
 *
 * Dipasang SEKALI di Daftar RJ dan di menu Batal Layanan. Tombolnya memicu dialog konfirmasi lewat event
 * 'batal-layanan-konfirmasi-rj' { no, pesan }, lalu dialog memanggil proses().
 *
 * Alur (aman diklik ulang, yang sudah berhasil tidak dikirim lagi):
 *  1. Syarat: transaksi sudah Batal ('F') di kasir dan tidak ada rujukan yang masih terbit.
 *  2. Stempel taskId99. Sejak ini kasir tidak bisa mengembalikan kunjungan & semua kirim BPJS / SATUSEHAT ditolak.
 *  3. BPJS: hapus kunjungan PCare, pendaftaran PCare, lalu batal antrean (BatalLayananBpjsRj).
 *  4. SATUSEHAT: Encounter dibatalkan, atau ditunda bila masih ada layanan terkirim yang harus dipilih petugas.
 */
new class extends Component {
    use EmrRJTrait;

    #[Locked] // diisi server di proses()
    public ?int $rjNo = null;

    #[Authorize('bridging.batal-layanan.batalkan')]
    public function proses(int $rjNo): void
    {
        $this->rjNo = $rjNo;
        try {
            $dataKunjungan = $this->tandaiBatalLayanan();
        } catch (\DomainException $exception) {
            $this->dispatch('toast', type: 'error', message: $exception->getMessage());
            return;
        } catch (\Throwable $exception) {
            report($exception);
            $this->dispatch('toast', type: 'error', message: 'Batal Layanan belum tersimpan, belum ada yang dibatalkan. Coba lagi.');
            return;
        }

        $this->batalkanDiBpjs();
        $this->batalkanDiSatuSehat($dataKunjungan);
        $this->dispatch('refresh-after-rj.saved');
    }

    /**
     * Periksa syarat lalu stempel taskId99, di dalam satu kunci baris supaya tidak berebut dengan
     * Kembalikan ke Antrian di kasir. Sudah berstempel → waktu lamanya dipertahankan.
     */
    private function tandaiBatalLayanan(): array
    {
        return DB::transaction(function (): array {
            $this->lockRJRow($this->rjNo);
            $dataKunjungan = $this->findDataRJ($this->rjNo) ?: [];
            if (empty($dataKunjungan['rjNo'])) {
                throw new \DomainException('Data RJ tidak ditemukan.');
            }
            if (($dataKunjungan['rjStatus'] ?? '') !== 'F') {
                throw new \DomainException('Transaksi belum berstatus Batal. Batalkan dulu di kasir (Administrasi RJ).');
            }
            // Ditahan SEBELUM distempel: panel rujukan dan kasir masih bisa dipakai untuk membereskannya.
            $alasanDitahan = BatalLayananBpjsRj::alasanDitahanRujukan($dataKunjungan);
            if ($alasanDitahan !== '') {
                throw new \DomainException($alasanDitahan);
            }
            if (TaskIdAntrean::waktuTask99($dataKunjungan) === '') {
                $dataKunjungan['taskIdPelayanan'] ??= [];
                $dataKunjungan['taskIdPelayanan']['taskId99'] = Carbon::now(config('app.timezone'))->format('d/m/Y H:i:s');
                $this->updateJsonRJ($this->rjNo, $dataKunjungan);
                $this->appendAdminLogRJ($this->rjNo, 'Batal Layanan - ' . TaskIdAntrean::keterangan(99, $dataKunjungan['taskIdPelayanan']['taskId99']));
            }

            return $dataKunjungan;
        });
    }

    private function batalkanDiBpjs(): void
    {
        try {
            $hasilBpjs = app(BatalLayananBpjsRj::class)->jalankan((string) $this->rjNo);
        } catch (\Throwable $exception) {
            report($exception);
            $hasilBpjs = HasilKirim::gagalSementara('Pembatalan di BPJS belum selesai. Klik Batal Layanan lagi.');
            StatusKirimSatuSehat::catat('RJ', (string) $this->rjNo, StatusKirimSatuSehat::BATAL_BPJS, $hasilBpjs);
        }
        $this->dispatch('toast', type: $hasilBpjs->tipe, message: "BPJS: {$hasilBpjs->pesan}");
    }

    /** Langsung, tanpa antrean, supaya petugas tahu hasilnya dan bisa mengulang. */
    private function batalkanDiSatuSehat(array $dataKunjungan): void
    {
        $rjNo = (string) $this->rjNo;
        // Pernah dicoba tanpa id tersimpan (balasan terputus) tetap dijalankan: id-nya dicari dulu.
        if (empty($dataKunjungan['satusehat']) && !StatusKirimSatuSehat::encounterPernahDicoba('RJ', $rjNo)) {
            $hasilSatuSehat = HasilKirim::sukses('Belum pernah dikirim ke SATUSEHAT, tidak ada yang dibatalkan.');
            StatusKirimSatuSehat::catat('RJ', $rjNo, LangkahBatalLayanan::NAMA, $hasilSatuSehat);
        } else {
            $hasilSatuSehat = app(MesinKirim::class)->jalankan('RJ', 'encounter', $rjNo, kirimManual: true);
        }
        $gagalDibatalkan = !$hasilSatuSehat->berhasil && !$hasilSatuSehat->sedangDikirim;
        $this->dispatch('toast', type: $hasilSatuSehat->tipe, message: 'SATUSEHAT: ' . ($gagalDibatalkan
            ? "Belum berhasil dibatalkan. Klik Batal Layanan lagi. ({$hasilSatuSehat->pesan})"
            : $hasilSatuSehat->pesan));
    }
};
?>

{{-- Dialog konfirmasi + indikator proses global. Pemicunya di menu titik-3 Daftar RJ dan di menu Batal Layanan. --}}
<div wire:key="task-id-99-rj-host">
    <x-konfirmasi-batal-layanan event="batal-layanan-konfirmasi-rj" method="proses" />
    <div wire:loading wire:target="proses"
        class="fixed bottom-4 right-4 z-50 flex items-center gap-2 px-4 py-2.5 text-sm font-medium
               text-white bg-rose-600 rounded-xl shadow-lg dark:bg-rose-500">
        <x-loading />
        Memproses Batal Layanan…
    </div>
</div>
