<?php
// Panel Kirim BPJS RJ — pola panel Kirim Satu Sehat: tombol per langkah, petugas yang menekan.
// Pendaftaran siklik HANYA menyimpan; semua kiriman BPJS satu kunjungan ada di sini:
//   1. Antrean FKTP (Mobile JKN): Tambah Antrean (pasien loket) + status Hadir / Tidak Hadir
//   2. Pendaftaran PCare — dikirim di awal, tanda vital boleh 0 → pasien dapat no. urut
//   3. Kunjungan PCare — di akhir, membawa tanda vital lengkap + diagnosa + tindak lanjut
// Plus Waktu Layanan per Pos (TaskId 3–7, 99) — dicatat lokal untuk evaluasi, TIDAK dikirim.
// Otomatisasi nanti: listener yang memanggil method trait yang sama (AntreanFktpRJTrait, PcareKirimRJTrait).
// Trigger: dispatch 'daftar-rj.bpjs.open' { rjNo }.

use Carbon\Carbon;
use Livewire\Component;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\Gate;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Http\Traits\Txn\Rj\AntreanFktpRJTrait;
use App\Http\Traits\Txn\Rj\PcareKirimRJTrait;
use App\Http\Traits\Txn\Rj\KunjunganPcarePayloadTrait;
use App\Http\Traits\Master\MasterPasien\MasterPasienTrait;
use App\Http\Traits\BPJS\PcareTrait;
use App\Http\Traits\BPJS\AntrianTrait;
use App\Support\Pcare\EmrPcare;

new class extends Component {
    use EmrRJTrait, AntreanFktpRJTrait, PcareKirimRJTrait, KunjunganPcarePayloadTrait, MasterPasienTrait, PcareTrait, AntrianTrait;

    #[Locked]
    public ?string $rjNo = null;
    public array $dataDaftarPoliRJ = [];
    public array $dataPasien = [];

    #[On('daftar-rj.bpjs.open')]
    public function bukaPanel(string $rjNo): void
    {
        if (!Gate::any(['pcare.kirimPendaftaran', 'pcare.kelolaKunjungan'])) {
            abort(403);
        }
        $this->rjNo = $rjNo;
        if (!$this->muat()) {
            $this->rjNo = null;
            return;
        }
        $this->dispatch('open-modal', name: 'rj-bpjs');
    }

    public function closeModal(): void
    {
        $this->rjNo = null;
        $this->dataDaftarPoliRJ = [];
        $this->dataPasien = [];
        $this->dispatch('close-modal', name: 'rj-bpjs');
    }

    private function muat(): bool
    {
        $data = $this->rjNo ? $this->findDataRJ($this->rjNo) : null;
        if (!$data) {
            $this->dispatch('toast', type: 'error', message: 'Data Rawat Jalan tidak ditemukan.');
            return false;
        }
        $this->dataDaftarPoliRJ = $data;
        $this->dataPasien = $this->findDataMasterPasien($data['regNo'] ?? '') ?? [];
        return true;
    }

    private function selesaiKirim(): void
    {
        $this->muat();
        $this->dispatch('refresh-after-rj.saved');
    }

    /* ── 1. Antrean FKTP ── */
    public function tambahAntrean(): void
    {
        Gate::authorize('pcare.kirimPendaftaran');
        $this->kirimTambahAntreanFktp((string) $this->rjNo);
        $this->selesaiKirim();
    }

    public function statusAntrean(int $status): void
    {
        Gate::authorize('pcare.kirimPendaftaran');
        $this->kirimPanggilAntreanFktp((string) $this->rjNo, $status);
        $this->selesaiKirim();
    }

    /* ── 2. Pendaftaran PCare ── */
    public function kirimPendaftaran(): void
    {
        Gate::authorize('pcare.kirimPendaftaran');
        if (!$this->muat()) {
            return;
        }
        if (in_array((int) ($this->dataDaftarPoliRJ['taskIdPelayanan']['pcarePendaftaran']['code'] ?? 0), [200, 201], true)) {
            $this->dispatch('toast', type: 'info', message: 'Pendaftaran PCare sudah terkirim.');
            return;
        }
        $this->pushPendaftaranBPJS(manual: true);
        $this->selesaiKirim();
    }

    /* ── 3. Kunjungan PCare ── */
    public function kirimKunjungan(): void
    {
        Gate::authorize('pcare.kelolaKunjungan');
        if (!$this->muat()) {
            return;
        }
        if (in_array((int) ($this->dataDaftarPoliRJ['taskIdPelayanan']['pcareKunjungan']['code'] ?? 0), [200, 201], true)) {
            $this->dispatch('toast', type: 'info', message: 'Kunjungan PCare sudah terkirim.');
            return;
        }
        $this->pushKunjunganBPJS();
        $this->selesaiKirim();
    }

    /** Ringkasan untuk kartu — murni baca. */
    public function with(): array
    {
        if (!$this->rjNo || $this->dataDaftarPoliRJ === []) {
            return ['ringkas' => null];
        }
        $data = $this->dataDaftarPoliRJ;
        $task = (array) ($data['taskIdPelayanan'] ?? []);
        $antreanSiap = $this->siapkanAntreanFktp($data);

        // Waktu per pos: pendaftaran → masuk poli → keluar poli → apotek → obat diserahkan.
        $baca = function (?string $nilai): ?Carbon {
            try {
                return filled($nilai) ? Carbon::createFromFormat('d/m/Y H:i:s', $nilai) : null;
            } catch (\Throwable) {
                return null;
            }
        };
        $pos = [
            ['Daftar (loket)', $data['rjDate'] ?? null],
            ['TaskId 3 · Mulai tunggu poli', $task['taskId3'] ?? null],
            ['TaskId 4 · Masuk poli', $task['taskId4'] ?? null],
            ['TaskId 5 · Selesai poli / panggil', $task['taskId5'] ?? null],
            ['TaskId 6 · Mulai di apotek', $task['taskId6'] ?? null],
            ['TaskId 7 · Obat diserahkan', $task['taskId7'] ?? null],
        ];
        $sebelum = null;
        $waktuPos = [];
        foreach ($pos as [$label, $nilai]) {
            $waktu = $baca($nilai);
            $waktuPos[] = [
                'label' => $label,
                'waktu' => $waktu?->format('H:i:s') ?? '—',
                'selang' => $waktu && $sebelum ? max(0, (int) round($sebelum->diffInSeconds($waktu, false) / 60)) . ' mnt' : '',
            ];
            $sebelum = $waktu ?? $sebelum;
        }

        return ['ringkas' => [
            'bpjs' => ($data['klaimId'] ?? '') === 'JM',
            'mobileJkn' => $this->antreanDariMobileJkn((string) $this->rjNo),
            'antrean' => (array) ($task['antreanFktp'] ?? []),
            'antreanSiap' => $antreanSiap,
            'pendaftaran' => (array) ($task['pcarePendaftaran'] ?? []),
            'kunjungan' => (array) ($task['pcareKunjungan'] ?? []),
            'ttv' => EmrPcare::tandaVital($data),
            'ttvKurang' => EmrPcare::tandaVitalKurang($data),
            'batal' => $task['taskId99'] ?? null,
            'waktuPos' => $waktuPos,
        ]];
    }
};
?>

<div>
    <x-modal name="rj-bpjs" size="full" height="full" focusable>
        @if ($rjNo && $ringkas)
            @php
                $ok = fn($kode) => in_array((int) $kode, [200, 201], true);
                $antrean = $ringkas['antrean'];
                $panggil = $antrean['panggil'] ?? [];
            @endphp
            <div class="flex flex-col min-h-0">
                {{-- HEADER --}}
                <div class="flex items-start justify-between gap-4 px-6 py-5 border-b border-hairline dark:border-gray-700">
                    <div>
                        <h2 class="text-xl font-semibold text-ink dark:text-gray-100">Kirim BPJS</h2>
                        <p class="mt-0.5 text-sm text-muted dark:text-gray-400">
                            <span class="font-semibold">{{ $dataDaftarPoliRJ['regName'] ?? '-' }}</span>
                            &mdash; RM: {{ $dataDaftarPoliRJ['regNo'] ?? '-' }} &mdash; RJ: {{ $rjNo }}
                            @if ($ringkas['mobileJkn'])
                                <x-badge variant="info" class="ml-1">Mobile JKN</x-badge>
                            @endif
                        </p>
                    </div>
                    <x-icon-button color="gray" type="button" wire:click="closeModal">
                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
                        </svg>
                    </x-icon-button>
                </div>

                <div class="flex-1 px-6 py-6 overflow-y-auto text-base bg-surface-soft/70 dark:bg-gray-950/20">
                    @unless ($ringkas['bpjs'])
                        <div class="max-w-3xl p-4 mx-auto mb-4 text-sm border rounded-xl border-amber-300 bg-amber-50 text-amber-800 dark:bg-amber-900/20 dark:border-amber-700 dark:text-amber-200">
                            Kunjungan ini bukan pasien BPJS — tidak ada yang perlu dikirim ke BPJS. Waktu layanan per pos tetap tercatat di bawah.
                        </div>
                    @endunless

                    <div class="grid items-start gap-3 mx-auto max-w-7xl grid-cols-1 lg:grid-cols-3">

                        {{-- 1. ANTREAN FKTP --}}
                        <div class="p-4 bg-white border rounded-2xl border-hairline dark:bg-gray-900 dark:border-gray-700">
                            <div class="flex items-center justify-between">
                                <div class="text-sm font-semibold tracking-wide uppercase text-muted">1 · Antrean BPJS (Mobile JKN)</div>
                                @if ($panggil)
                                    <x-badge :variant="!empty($panggil['ok']) ? 'success' : 'danger'">{{ ($panggil['status'] ?? 1) == 1 ? 'Hadir' : 'Tidak Hadir' }}{{ !empty($panggil['ok']) ? ' ✓' : ' ✗' }}</x-badge>
                                @endif
                            </div>
                            <p class="mt-1 text-sm text-muted">Saat pasien datang: antrean dibuat di BPJS lalu ditandai <b>Hadir</b>. Pasien tak datang / pulang sebelum dipanggil: <b>Tidak Hadir</b>.</p>
                            <dl class="mt-3 space-y-1 text-sm">
                                <div class="flex justify-between gap-2"><dt class="text-muted">No. antrean</dt><dd class="font-medium">{{ $ringkas['antreanSiap']['payload']['nomorantrean'] }}</dd></div>
                                <div class="flex justify-between gap-2"><dt class="text-muted">Tambah antrean</dt>
                                    <dd class="font-medium">
                                        @if ($ringkas['mobileJkn'])
                                            dibuat Mobile JKN
                                        @elseif ($antrean['tambah'] ?? null)
                                            {{ !empty($antrean['tambah']['ok']) ? '✓ terkirim' : '✗ ' . ($antrean['tambah']['code'] ?? '') . ' ' . ($antrean['tambah']['message'] ?? '') }}
                                        @else
                                            belum
                                        @endif
                                    </dd></div>
                                @if ($panggil && empty($panggil['ok']))
                                    <div class="text-sm text-red-600 dark:text-red-400">Status {{ ($panggil['status'] ?? 1) == 1 ? 'Hadir' : 'Tidak Hadir' }} belum diterima BPJS: {{ $panggil['code'] ?? '' }} — {{ \Illuminate\Support\Str::limit((string) ($panggil['message'] ?? ''), 80) }}. Klik lagi untuk kirim ulang.</div>
                                @endif
                                @if ($ringkas['antreanSiap']['kurang'] !== [])
                                    <div class="text-sm text-red-600 dark:text-red-400">Kurang: {{ implode(', ', $ringkas['antreanSiap']['kurang']) }}</div>
                                @endif
                            </dl>
                            @if ($ringkas['bpjs'])
                                <div class="flex flex-wrap gap-2 mt-4">
                                    @unless ($ringkas['mobileJkn'] || !empty($antrean['tambah']['ok']))
                                        <x-info-button type="button" wire:click="tambahAntrean" wire:loading.attr="disabled" wire:target="tambahAntrean"><x-ikon nama="kirim" /> Tambah Antrean</x-info-button>
                                    @endunless
                                    <x-secondary-button type="button" wire:click="statusAntrean(1)" wire:loading.attr="disabled" wire:target="statusAntrean"><x-ikon nama="setujui" /> Hadir</x-secondary-button>
                                    <x-secondary-button type="button" wire:click="statusAntrean(2)" wire:loading.attr="disabled" wire:target="statusAntrean"><x-ikon nama="batalkan" /> Tidak Hadir</x-secondary-button>
                                </div>
                            @endif
                        </div>

                        {{-- 2. PENDAFTARAN PCARE --}}
                        @php $daftar = $ringkas['pendaftaran']; @endphp
                        <div class="p-4 bg-white border rounded-2xl border-hairline dark:bg-gray-900 dark:border-gray-700">
                            <div class="flex items-center justify-between">
                                <div class="text-sm font-semibold tracking-wide uppercase text-muted">2 · Pendaftaran PCare</div>
                                @if ($daftar)
                                    <x-badge :variant="$ok($daftar['code'] ?? 0) ? 'success' : 'danger'">{{ $ok($daftar['code'] ?? 0) ? 'Terkirim ✓' : 'Gagal ✗' }}</x-badge>
                                @endif
                            </div>
                            <p class="mt-1 text-sm text-muted">Dikirim <b>di awal</b>, sebelum diperiksa — pasien dapat no. urut PCare. Tanda vital boleh masih kosong (dikirim 0); nilai sebenarnya ikut Kunjungan PCare.</p>
                            <dl class="mt-3 space-y-1 text-sm">
                                <div class="flex justify-between gap-2"><dt class="text-muted">No. urut PCare</dt><dd class="font-medium">{{ $daftar['noUrut'] ?? '—' }}</dd></div>
                                <div class="flex justify-between gap-2"><dt class="text-muted">Tanda vital dikirim</dt>
                                    <dd class="font-medium">{{ $ringkas['ttv']['sistole'] }}/{{ $ringkas['ttv']['diastole'] }} mmHg · N {{ $ringkas['ttv']['heartRate'] }} · RR {{ $ringkas['ttv']['respRate'] }}</dd></div>
                                @if ($daftar && !$ok($daftar['code'] ?? 0))
                                    <div class="text-sm text-red-600 dark:text-red-400">{{ $daftar['code'] ?? '' }} — {{ $daftar['message'] ?? '' }}</div>
                                @endif
                            </dl>
                            @if ($ringkas['bpjs'] && !$ok($daftar['code'] ?? 0))
                                <div class="mt-4">
                                    <x-info-button type="button" wire:click="kirimPendaftaran" wire:loading.attr="disabled" wire:target="kirimPendaftaran"><x-ikon nama="kirim" /> Kirim Pendaftaran</x-info-button>
                                </div>
                            @endif
                        </div>

                        {{-- 3. KUNJUNGAN PCARE --}}
                        @php $kunj = $ringkas['kunjungan']; @endphp
                        <div class="p-4 bg-white border rounded-2xl border-hairline dark:bg-gray-900 dark:border-gray-700">
                            <div class="flex items-center justify-between">
                                <div class="text-sm font-semibold tracking-wide uppercase text-muted">3 · Kunjungan PCare</div>
                                @if ($kunj)
                                    <x-badge :variant="$ok($kunj['code'] ?? 0) ? 'success' : 'danger'">{{ $ok($kunj['code'] ?? 0) ? 'Terkirim ✓' : 'Gagal ✗' }}</x-badge>
                                @endif
                            </div>
                            <p class="mt-1 text-sm text-muted">Dikirim <b>setelah pelayanan selesai</b> — tanda pelayanan selesai di BPJS. Membawa tanda vital lengkap, diagnosa, terapi, tindak lanjut & prognosa.</p>
                            <dl class="mt-3 space-y-1 text-sm">
                                <div class="flex justify-between gap-2"><dt class="text-muted">No. kunjungan</dt><dd class="font-medium">{{ $kunj['noKunjungan'] ?? '—' }}</dd></div>
                                <div class="flex justify-between gap-2"><dt class="text-muted">Tanda vital</dt>
                                    <dd class="font-medium {{ $ringkas['ttvKurang'] ? 'text-red-600 dark:text-red-400' : '' }}">
                                        {{ $ringkas['ttvKurang'] ? 'kurang: ' . implode(', ', $ringkas['ttvKurang']) : 'lengkap ✓' }}</dd></div>
                                @if (!$ok($daftar['code'] ?? 0))
                                    <div class="text-sm text-amber-700 dark:text-amber-300">Kirim Pendaftaran PCare dulu.</div>
                                @endif
                                @if ($kunj && !$ok($kunj['code'] ?? 0))
                                    <div class="text-sm text-red-600 dark:text-red-400">{{ $kunj['code'] ?? '' }} — {{ $kunj['message'] ?? '' }}</div>
                                @endif
                            </dl>
                            @if ($ringkas['bpjs'] && !$ok($kunj['code'] ?? 0))
                                @can('pcare.kelolaKunjungan')
                                    <div class="mt-4">
                                        <x-info-button type="button" wire:click="kirimKunjungan" wire:loading.attr="disabled" wire:target="kirimKunjungan"><x-ikon nama="kirim" /> Kirim Kunjungan</x-info-button>
                                    </div>
                                @endcan
                            @endif
                        </div>

                        {{-- WAKTU LAYANAN PER POS (internal) --}}
                        <div class="p-4 bg-white border lg:col-span-3 rounded-2xl border-hairline dark:bg-gray-900 dark:border-gray-700">
                            <div class="text-sm font-semibold tracking-wide uppercase text-muted">Waktu Layanan per Pos</div>
                            <p class="mt-1 text-sm text-muted">Dicatat siklik untuk evaluasi waktu tunggu tiap pos — <b>tidak dikirim</b> ke BPJS (TaskId milik Antrean rumah sakit).
                                @if ($ringkas['batal']) <span class="font-semibold text-red-600">Antrean dibatalkan (TaskId 99) {{ $ringkas['batal'] }}.</span> @endif</p>
                            <div class="grid grid-cols-2 gap-2 mt-3 md:grid-cols-3 xl:grid-cols-6">
                                @foreach ($ringkas['waktuPos'] as $p)
                                    <div class="p-3 border rounded-xl border-hairline dark:border-gray-700">
                                        <div class="text-sm text-muted">{{ $p['label'] }}</div>
                                        <div class="text-lg font-semibold text-ink dark:text-gray-100">{{ $p['waktu'] }}</div>
                                        @if ($p['selang'])
                                            <div class="text-sm text-muted">+{{ $p['selang'] }} dari pos sebelumnya</div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </x-modal>
</div>
