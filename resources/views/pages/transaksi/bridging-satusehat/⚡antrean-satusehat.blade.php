<?php

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\Url;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use App\Support\OracleLob;
use Carbon\Carbon;

/*
 * ANTREAN SATUSEHAT — tab di Bridging SATUSEHAT, khusus hak satusehat.kirim. siklik memakai antrean DATABASE
 * (bukan Redis/Horizon seperti sirus): isinya dibaca langsung dari tabel JOBS (menunggu) & FAILED_JOBS (gagal di
 * luar dugaan — gagal data biasa tidak ke sini, lihat tab Status Kirim).
 */
new class extends Component {
    use WithPagination;

    private const ANTREAN = 'satusehat';

    /** Job yang sudah waktunya dikerjakan tapi didiamkan selama ini = worker kemungkinan mati. */
    private const DETIK_WORKER_DIAM = 180;

    /** menunggu | gagal */
    #[Url(as: 'daftar', history: true)]
    public string $jenisDaftar = 'menunggu';

    public function mount(): void
    {
        Gate::authorize('satusehat.kirim');
    }

    public function updatedJenisDaftar(): void
    {
        $this->resetPage();
    }

    /** Dipakai x-toolbar-refresh-reset. */
    public function resetFilters(): void
    {
        $this->jenisDaftar = 'menunggu';
        $this->resetPage();
    }

    /** Taruh ulang job gagal ke antreannya. */
    #[Authorize('satusehat.kirim')]
    public function ulangi(string $uuid): void
    {
        try {
            if (!DB::table('failed_jobs')->where('uuid', $uuid)->exists()) {
                $this->dispatch('toast', type: 'info', message: 'Job itu sudah tidak ada di daftar gagal.');

                return;
            }
            Artisan::call('queue:retry', ['id' => [$uuid]]);
            $this->dispatch('toast', type: 'success', message: 'Job ditaruh ulang ke antrean.');
        } catch (\Throwable $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal menaruh ulang: ' . mb_substr($e->getMessage(), 0, 150));
        }
    }

    /** "RJ:24002:condition" dari payload job — uniqueId disusun kelas job-nya sendiri. */
    private function isiJob(string $payload): string
    {
        $perintah = json_decode($payload, true)['data']['command'] ?? '';
        try {
            $job = unserialize($perintah, ['allowed_classes' => [\App\Jobs\SatuSehat\KirimSatuSehatRj::class, Carbon::class, \Illuminate\Support\Carbon::class]]);

            return $job instanceof \App\Jobs\SatuSehat\KirimSatuSehatRj ? $job->uniqueId() : '-';
        } catch (\Throwable) {
            return '-';
        }
    }

    private function waktu(mixed $detik): string
    {
        return blank($detik) ? '-' : Carbon::createFromTimestamp((int) $detik)->setTimezone(config('app.timezone'))->format('d/m/Y H:i:s');
    }

    public function with(): array
    {
        $menunggu = DB::table('jobs')->where('queue', self::ANTREAN);
        $jumlahMenunggu = (clone $menunggu)->count();
        $terlambatSejak = (clone $menunggu)->whereNull('reserved_at')->where('available_at', '<', now()->subSeconds(self::DETIK_WORKER_DIAM)->timestamp)->min('available_at');

        // CLOB dibaca hanya untuk baris halaman aktif (ORA-01555 bila ikut query daftar).
        if ($this->jenisDaftar === 'gagal') {
            $barisList = DB::table('failed_jobs')->select(['id', 'uuid', DB::raw("to_char(failed_at,'dd/mm/yyyy hh24:mi:ss') as gagal_pada")])
                ->orderByDesc('id')->paginate(25);
            $idList = collect($barisList->items())->pluck('id')->map(fn($id) => (string) $id)->all();
            $payloadPerId = OracleLob::readMany('failed_jobs', 'id', $idList, 'payload');
            $galatPerId = OracleLob::readMany('failed_jobs', 'id', $idList, 'exception');
            $barisList->through(fn($baris) => [
                'id' => (string) $baris->id, 'uuid' => (string) $baris->uuid, 'isi' => $this->isiJob((string) ($payloadPerId[(string) $baris->id] ?? '')),
                'waktu' => 'gagal ' . $baris->gagal_pada, 'percobaan' => null,
                'galat' => mb_substr((string) ($galatPerId[(string) $baris->id] ?? ''), 0, 3000),
            ]);
        } else {
            $barisList = (clone $menunggu)->select(['id', 'attempts', 'available_at', 'reserved_at'])->orderBy('available_at')->paginate(25);
            $idList = collect($barisList->items())->pluck('id')->map(fn($id) => (string) $id)->all();
            $payloadPerId = OracleLob::readMany('jobs', 'id', $idList, 'payload');
            $barisList->through(fn($baris) => [
                'id' => (string) $baris->id, 'uuid' => '', 'isi' => $this->isiJob((string) ($payloadPerId[(string) $baris->id] ?? '')),
                'waktu' => filled($baris->reserved_at) ? 'sedang dikerjakan sejak ' . $this->waktu($baris->reserved_at) : 'dikerjakan ' . $this->waktu($baris->available_at),
                'percobaan' => (int) $baris->attempts, 'galat' => '',
            ]);
        }

        return [
            'barisList' => $barisList,
            'jumlahMenunggu' => $jumlahMenunggu,
            'jumlahGagal' => DB::table('failed_jobs')->count(),
            'antreanNyala' => (bool) config('satusehat.antrean'),
            'workerDiamSejak' => $terlambatSejak ? $this->waktu($terlambatSejak) : '',
        ];
    }
};
?>

<div class="flex flex-col flex-1 min-h-0" wire:poll.15s>
    {{-- TOOLBAR --}}
    <div class="px-4 pt-2 pb-2 border-b bg-surface-soft border-hairline dark:bg-gray-900 dark:border-gray-700">
        <div class="flex flex-wrap items-end gap-3">
            <div class="w-full sm:w-auto">
                <x-input-label value="Daftar" />
                <x-tabs variant="pill" class="mt-1">
                    <x-tab :active="$jenisDaftar === 'menunggu'" wire:click="$set('jenisDaftar', 'menunggu')">Menunggu ({{ number_format($jumlahMenunggu) }})</x-tab>
                    <x-tab :active="$jenisDaftar === 'gagal'" wire:click="$set('jenisDaftar', 'gagal')">Gagal ({{ number_format($jumlahGagal) }})</x-tab>
                </x-tabs>
            </div>
            <div class="flex items-center gap-2 ml-auto">
                <x-toolbar-refresh-reset :label="null" />
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 mt-2 text-sm">
            <x-badge :variant="$antreanNyala ? 'success' : 'gray'">Kirim otomatis {{ $antreanNyala ? 'menyala' : 'mati' }}</x-badge>
            @if ($workerDiamSejak !== '')
                <x-badge variant="danger">Worker tidak mengambil job sejak {{ $workerDiamSejak }}</x-badge>
            @endif
            <span class="text-xs text-muted dark:text-gray-400">
                @if (!$antreanNyala)
                    Semua kiriman lewat tombol. Menyalakan: <span class="font-mono">SATUSEHAT_ANTREAN=true</span> di .env dan worker berjalan di server.
                @elseif ($workerDiamSejak !== '')
                    Jalankan di server: <span class="font-mono">php artisan queue:work database --queue=satusehat,default --timeout=85</span> (lewat supervisor/systemd).
                @else
                    Diperbarui tiap 15 detik. Hasil tiap kiriman ada di tab Status Kirim.
                @endif
            </span>
        </div>
    </div>

    {{-- TABLE WRAPPER — pola Pelayanan RJ: kartu tinggi penuh, thead menempel, baris kartu --}}
    <div class="flex flex-col flex-1 min-h-0 mt-4 border shadow-sm bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900">
        <div class="flex-1 min-h-0 overflow-x-auto overflow-y-auto rounded-t-2xl">
            <table class="w-full min-w-[900px] text-sm -mt-2 border-separate border-spacing-y-2 table-fixed">
                <thead class="sticky top-0 z-10 [&_th]:bg-surface-card dark:[&_th]:bg-gray-800">
                    <tr class="text-xs font-semibold tracking-wide text-left uppercase text-muted dark:text-gray-300">
                        <th class="px-4 py-3 w-[26%]">Kunjungan / Langkah</th>
                        <th class="px-4 py-3 w-[24%]">Waktu</th>
                        <th class="px-4 py-3">Keterangan</th>
                        <th class="px-4 py-3 w-[12%] text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($barisList as $baris)
                        <tr wire:key="antrean-{{ $jenisDaftar }}-{{ $baris['id'] }}"
                            class="transition shadow-sm rounded-2xl ring-1 ring-hairline bg-canvas hover:shadow-lg hover:bg-surface-soft dark:ring-gray-700 dark:bg-gray-900 dark:hover:bg-gray-800">
                            <td class="px-4 py-3 font-mono align-top text-ink dark:text-gray-100">{{ $baris['isi'] }}</td>
                            <td class="px-4 py-3 align-top text-muted dark:text-gray-400">{{ $baris['waktu'] }}</td>
                            <td class="px-4 py-3 align-top text-body dark:text-gray-300">
                                @if ($jenisDaftar === 'gagal')
                                    <div x-data="{ buka: false }">
                                        <div class="break-words">{{ strtok($baris['galat'], "\n") ?: '-' }}</div>
                                        <button type="button" class="mt-1 font-medium text-blue-700 hover:underline dark:text-blue-400" x-on:click="buka = !buka"
                                            x-text="buka ? 'Tutup rincian' : 'Rincian galat'"></button>
                                        <pre x-show="buka" x-cloak class="p-2 mt-1 overflow-auto text-xs whitespace-pre-wrap rounded-lg max-h-64 bg-surface-soft text-body dark:bg-gray-800 dark:text-gray-300">{{ $baris['galat'] }}</pre>
                                    </div>
                                @else
                                    percobaan ke-{{ $baris['percobaan'] + 1 }}
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center align-top">
                                @if ($jenisDaftar === 'gagal')
                                    <x-secondary-button type="button" wire:click="ulangi('{{ $baris['uuid'] }}')" wire:loading.attr="disabled" wire:target="ulangi">
                                        <x-ikon nama="kembalikan" /> Ulangi
                                    </x-secondary-button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <x-baris-kosong :kolom="4" pesan="Tidak ada job pada daftar ini." />
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="sticky bottom-0 z-10 px-4 py-3 border-t bg-canvas border-hairline rounded-b-2xl dark:bg-gray-900 dark:border-gray-700">
            {{ $barisList->links() }}
        </div>
    </div>
</div>
