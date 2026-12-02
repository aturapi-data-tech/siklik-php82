<?php
// resources/views/pages/transaksi/rj/emr-rj/log-aktivitas/log-aktivitas-rj.blade.php
// Modul Log Aktivitas RJ — audit terpadu admin + rekam medis (listen: emr-rj.log-aktivitas.open)
// Membaca jejak yg sudah direkam appendAdminLogRJ() → AdministrasiRJ.userLogs.

use Livewire\Component;
use Livewire\Attributes\On;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;

new class extends Component {
    use EmrRJTrait, WithRenderVersioningTrait;

    public ?int $rjNo = null;
    public array $adminLogs = [];
    public string $filterCat = ''; // '' = semua | 'ADMIN' | 'MR'

    public array $renderVersions = [];
    protected array $renderAreas = ['modal-log-aktivitas-rj'];

    public function mount(): void
    {
        $this->registerAreas(['modal-log-aktivitas-rj']);
    }

    #[On('emr-rj.log-aktivitas.open')]
    public function open(int $rjNo): void
    {
        if (empty($rjNo)) {
            return;
        }

        // Audit jejak hanya untuk Admin & Mr (rekam medis).
        if (!auth()->user()?->can('emr.logAktivitas')) {
            $this->dispatch('toast', type: 'error', message: 'Hanya Admin & Rekam Medis yang dapat melihat Log Aktivitas.');
            return;
        }

        $this->rjNo = $rjNo;
        $this->filterCat = '';
        $this->loadLogs($rjNo);

        $this->incrementVersion('modal-log-aktivitas-rj');
        $this->dispatch('open-modal', name: 'log-aktivitas-rj');
    }

    public function setFilter(string $cat): void
    {
        $this->filterCat = $cat;
        if ($this->rjNo) {
            $this->loadLogs((int) $this->rjNo);
        }
    }

    /**
     * Tutup lewat server supaya rjNo dikosongkan: isi modal dibungkus guard if($rjNo),
     * jadi display pasien & daftar log ikut dihapus saat tutup, bukan tinggal tersembunyi.
     */
    public function closeModal(): void
    {
        $this->rjNo = null;
        $this->adminLogs = [];
        $this->filterCat = '';
        $this->dispatch('close-modal', name: 'log-aktivitas-rj');
    }

    private function loadLogs(int $rjNo): void
    {
        $data = $this->findDataRJ($rjNo);

        // Jejak tersebar di 2 tempat di siklik: root `userLogs` (legacy/pendaftaran —
        // "Form Entry Daftar RJ", tanpa userLogCat) + `AdministrasiRJ.userLogs`
        // (dari appendAdminLogRJ, dgn userLogCat ADMIN/MR). Gabung semua.
        $logs = array_merge(
            $data['userLogs'] ?? [],
            $data['AdministrasiRJ']['userLogs'] ?? [],
        );

        // Entri lama tanpa flag dianggap 'ADMIN'.
        if ($this->filterCat !== '') {
            $logs = array_values(array_filter(
                $logs,
                fn($l) => ($l['userLogCat'] ?? 'ADMIN') === $this->filterCat,
            ));
        }

        usort($logs, function ($a, $b) {
            $ta = \Carbon\Carbon::createFromFormat('d/m/Y H:i:s', $a['userLogDate'] ?? '01/01/1970 00:00:00')->getTimestamp();
            $tb = \Carbon\Carbon::createFromFormat('d/m/Y H:i:s', $b['userLogDate'] ?? '01/01/1970 00:00:00')->getTimestamp();
            return $tb <=> $ta;
        });
        $this->adminLogs = $logs;
    }
};
?>

<div>
    <x-modal name="log-aktivitas-rj" size="full" height="full" focusable>
        {{-- Anak hanya di-mount saat modal terbuka: tertutup = nol komponen, buka = mount sekali, tutup = dihapus. --}}
        @if ($rjNo)
        <div class="flex flex-col min-h-0"
            wire:key="{{ $this->renderKey('modal-log-aktivitas-rj', [$rjNo ?? 'new']) }}">

            {{-- HEADER --}}
            <x-modul-dokumen.header judul="Log Aktivitas" ikon="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" jalur="RJ">
            </x-modul-dokumen.header>

            {{-- DISPLAY PASIEN --}}
            <div class="px-6 pt-3">
                <livewire:pages::transaksi.rj.display-pasien-rj.display-pasien-rj :rjNo="$rjNo"
                    wire:key="log-aktivitas-display-pasien-rj-header-{{ $rjNo }}" />
            </div>

            {{-- BODY --}}
            <div class="flex-1 px-4 py-4 bg-gray-50/70 dark:bg-gray-950/20">
                <div class="overflow-hidden bg-white border border-gray-200 rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                    <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                        <div class="flex items-center gap-1">
                            @php
                                $tabs = ['' => 'Semua', 'ADMIN' => 'Administrasi', 'MR' => 'Rekam Medis'];
                            @endphp
                            @foreach ($tabs as $val => $label)
                                <button type="button" wire:click="setFilter('{{ $val }}')"
                                    class="rounded-lg px-2.5 py-1 text-xs font-medium transition
                                    {{ $filterCat === $val
                                        ? 'bg-indigo-600 text-white'
                                        : 'bg-gray-50 text-gray-500 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-400 dark:hover:bg-gray-700' }}">
                                    {{ $label }}
                                </button>
                            @endforeach
                        </div>
                        <x-badge variant="gray">{{ count($adminLogs) }} entri</x-badge>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="ds-table">
                            <thead class="text-xs font-semibold text-gray-500 uppercase dark:text-gray-400 bg-gray-50 dark:bg-gray-800/50">
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Kategori</th>
                                    <th>User</th>
                                    <th>Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($adminLogs as $log)
                                    @php $cat = $log['userLogCat'] ?? 'ADMIN'; @endphp
                                    <tr wire:key="log-aktivitas-rj-{{ $loop->index }}" class="transition hover:bg-gray-50 dark:hover:bg-gray-800/40">
                                        <td class="ds-td-meta whitespace-nowrap">{{ $log['userLogDate'] ?? '-' }}</td>
                                        <td class="whitespace-nowrap">
                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium
                                                {{ $cat === 'MR'
                                                    ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300'
                                                    : 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400' }}">
                                                {{ $cat === 'MR' ? 'Rekam Medis' : 'Administrasi' }}
                                            </span>
                                        </td>
                                        <td class="text-xs text-muted dark:text-gray-400 whitespace-nowrap">{{ $log['userLog'] ?? '-' }}</td>
                                        <td>{{ $log['userLogDesc'] ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="px-4 py-10 text-sm text-center text-gray-400 dark:text-gray-600">
                                            Belum ada log aktivitas
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- FOOTER --}}
            <div class="sticky bottom-0 z-10 px-6 py-4 bg-white border-t border-gray-200 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex justify-end gap-3">
                    <x-secondary-button wire:click="closeModal"><x-ikon nama="batal" /> Tutup</x-secondary-button>
                </div>
            </div>

        </div>
        @endif
    </x-modal>
</div>
