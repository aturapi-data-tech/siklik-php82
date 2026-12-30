<?php
// resources/views/pages/transaksi/bridging-pcare/bridging-pcare.blade.php
//
// BRIDGING PCARE — satu layar untuk semua layanan PCare FKTP:
//   tab Monitoring : status pendaftaran / kunjungan / tindakan / MCU per kunjungan BPJS
//                    per tanggal, kirim / edit / hapus / kirim-ulang-yang-gagal
//   tab Prolanis   : kegiatan kelompok & pesertanya  (⚡pcare-prolanis)
//   tab Peserta    : cek peserta (No. Kartu / NIK) + riwayat kunjungan  (⚡pcare-peserta)
// Tindakan & MCU per kunjungan dibuka dari baris monitoring (⚡pcare-layanan-kunjungan).
//
// Logika kirim pendaftaran/kunjungan = PcareKirimRJTrait, SAMA dengan menu di Daftar RJ.
// Pasien dirujuk vertikal (RBKP) tidak dikirim dari sini — jalurnya panel Rujukan di EMR.
// Sumber status: CLOB taskIdPelayanan.pcare* — Oracle 10g tanpa JSON_VALUE, dibaca di PHP.

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\Carbon;
use App\Support\OracleLob;
use App\Support\Pcare\EmrPcare;
use App\Support\TaskIdAntrean;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Http\Traits\Txn\Rj\KunjunganPcarePayloadTrait;
use App\Http\Traits\Txn\Rj\PcareKirimRJTrait;
use App\Http\Traits\Master\MasterPasien\MasterPasienTrait;
use App\Http\Traits\BPJS\PcareTrait;

new class extends Component {
    use EmrRJTrait, KunjunganPcarePayloadTrait, PcareKirimRJTrait, MasterPasienTrait, PcareTrait;

    public string $tab = 'monitoring';

    /* ── Monitoring ── */
    public string $tanggal = '';
    public string $filterStatus = ''; // '' | belum | gagal | lengkap | rujuk | batal
    public string $searchKeyword = '';
    public array $daftar = [];
    public bool $sudahMuat = false;
    public string $pesan = '';

    /* ── Properti yang diminta PcareKirimRJTrait ── */
    #[Locked] // diisi server (siapkan) sebelum kirim
    public ?string $rjNo = null;
    public array $dataDaftarPoliRJ = [];
    public array $dataPasien = [];

    /** Saat kirim massal, toast per pasien ditahan & diringkas jadi satu. */
    private bool $tahanToast = false;
    private array $toastTertahan = [];

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('bridging.pcare.lihat'), 403);
        $this->tanggal = Carbon::now(config('app.timezone'))->format('Y-m-d');
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['monitoring', 'prolanis', 'peserta'], true) ? $tab : 'monitoring';
    }

    public function dispatch($event, ...$params)
    {
        if ($this->tahanToast && $event === 'toast') {
            $this->toastTertahan[] = (string) ($params['message'] ?? '');
            return null;
        }

        return parent::dispatch($event, ...$params);
    }

    /* ═══════════════ MUAT ═══════════════ */

    public function muatData(): void
    {
        $this->pesan = '';
        try {
            $tanggal = Carbon::createFromFormat('Y-m-d', $this->tanggal)->format('Y-m-d');
        } catch (\Throwable) {
            $this->pesan = 'Tanggal tidak valid.';
            return;
        }

        try {
            $rows = DB::table('sktxn_rjhdrs as h')
                ->join('skmst_pasiens as p', 'p.reg_no', '=', 'h.reg_no')
                ->leftJoin('skmst_polis as pol', 'pol.poli_id', '=', 'h.poli_id')
                ->leftJoin('skmst_doctors as d', 'd.dr_id', '=', 'h.dr_id')
                ->select(['h.rj_no', 'h.reg_no', 'p.reg_name', 'p.nokartu_bpjs', 'pol.poli_desc', 'd.dr_name', 'h.no_antrian', 'h.rj_status', 'h.datadaftarpolirj_json'])
                ->where('h.klaim_id', 'JM')
                ->whereRaw("h.rj_date >= to_date(?, 'yyyy-mm-dd')", [$tanggal])
                ->whereRaw("h.rj_date < to_date(?, 'yyyy-mm-dd') + 1", [$tanggal])
                ->orderBy('h.no_antrian')
                ->get();
        } catch (\Throwable $e) {
            $this->pesan = 'Gagal membaca kunjungan: ' . Str::limit($e->getMessage(), 180);
            return;
        }

        $this->daftar = [];
        foreach ($rows as $row) {
            $json = OracleLob::read($row->datadaftarpolirj_json ?? null, 'sktxn_rjhdrs', 'rj_no', $row->rj_no, 'datadaftarpolirj_json');
            $data = json_decode($json ?: '{}', true) ?: [];
            $this->daftar[] = $this->susunBaris($row, $data);
        }

        $this->sudahMuat = true;
    }

    private function susunBaris(object $row, array $data): array
    {
        $task = $data['taskIdPelayanan'] ?? [];
        $daftarCode = (int) ($task['pcarePendaftaran']['code'] ?? 0);
        $kunjCode = (int) ($task['pcareKunjungan']['code'] ?? 0);
        $dirujuk = EmrPcare::dirujukVertikal($data);
        $kurangTv = EmrPcare::tandaVitalKurang($data);

        $okDaftar = in_array($daftarCode, [200, 201], true);
        $okKunj = in_array($kunjCode, [200, 201], true);

        $status = match (true) {
            // Batal di kasir / sudah Batal Layanan: tidak dikirim, pembatalannya lewat menu Batal Layanan.
            $row->rj_status === 'F' || TaskIdAntrean::waktuTask99($data) !== '' => 'batal',
            $okDaftar && $okKunj => 'lengkap',
            $dirujuk && !$okKunj => 'rujuk',
            ($daftarCode !== 0 && !$okDaftar) || ($kunjCode !== 0 && !$okKunj) => 'gagal',
            default => 'belum',
        };

        return [
            'rjNo' => (string) $row->rj_no,
            'antrian' => (string) ($row->no_antrian ?? ''),
            'regNo' => (string) $row->reg_no,
            'nama' => (string) $row->reg_name,
            'noKartu' => (string) ($row->nokartu_bpjs ?? ''),
            'poli' => (string) ($row->poli_desc ?? ''),
            'dokter' => (string) ($row->dr_name ?? ''),
            'pendaftaranCode' => $daftarCode,
            'pendaftaranPesan' => (string) ($task['pcarePendaftaran']['message'] ?? ''),
            'noUrut' => EmrPcare::noUrut($data),
            'kunjunganCode' => $kunjCode,
            'kunjunganPesan' => (string) ($task['pcareKunjungan']['message'] ?? ''),
            'noKunjungan' => EmrPcare::noKunjungan($data),
            'jalur' => (string) ($task['pcareKunjungan']['jalur'] ?? ''),
            'statusPulang' => EmrPcare::statusPulang($data),
            'statusPulangDesc' => (string) ($data['perencanaan']['tindakLanjut']['tindakLanjutDesc'] ?? ''),
            'dirujuk' => $dirujuk,
            'rujukanTerbit' => EmrPcare::rujukanTerbit($data),
            'tandaVitalKurang' => $kurangTv,
            'jumlahTindakan' => count($task['pcareTindakan']['list'] ?? []),
            'adaMcu' => !empty($task['pcareMcu']['kdMCU']),
            'status' => $status,
        ];
    }

    #[On('bridging-pcare.diperbarui')]
    public function muatUlang(): void
    {
        if ($this->sudahMuat) {
            $this->muatData();
        }
    }

    /* ═══════════════ AKSI PER BARIS (PcareKirimRJTrait) ═══════════════ */

    private function siapkan(string $rjNo): bool
    {
        $data = $this->findDataRJ($rjNo);
        if (empty($data)) {
            $this->dispatch('toast', type: 'error', message: "Kunjungan {$rjNo} tidak ditemukan.");
            return false;
        }
        $this->rjNo = $rjNo;
        $this->dataDaftarPoliRJ = $data;
        $this->dataPasien = $this->findDataMasterPasien($data['regNo'] ?? '') ?? [];

        return true;
    }

    #[Authorize('bridging.pcare.kirim')]
    public function kirimPendaftaran(string $rjNo): void
    {
        if ($this->siapkan($rjNo)) {
            $this->pushPendaftaranBPJS(manual: true);
            $this->muatData();
        }
    }

    #[Authorize('bridging.pcare.kirim')]
    public function kirimKunjungan(string $rjNo): void
    {
        if ($this->siapkan($rjNo)) {
            $this->pushKunjunganBPJS();
            $this->muatData();
        }
    }

    #[Authorize('bridging.pcare.kirim')]
    public function editKunjungan(string $rjNo): void
    {
        if ($this->siapkan($rjNo)) {
            $this->editKunjunganBPJS();
            $this->muatData();
        }
    }

    #[Authorize('bridging.pcare.kirim')]
    public function hapusKunjungan(string $rjNo): void
    {
        if ($this->siapkan($rjNo)) {
            $this->deleteKunjunganBPJS();
            $this->muatData();
        }
    }

    public function bukaLayanan(string $rjNo): void
    {
        $this->dispatch('pcare-layanan-kunjungan.open', rjNo: $rjNo);
    }

    /**
     * Kirim massal yang BELUM/GAGAL: pendaftaran dulu, lalu kunjungan bila pendaftaran sudah sukses
     * dan Tindak Lanjut terisi. Pasien dirujuk dilewati (jalurnya panel RBKP).
     */
    #[Authorize('bridging.pcare.kirim')]
    public function kirimSemuaTertunda(): void
    {
        if (!$this->sudahMuat) {
            $this->muatData();
        }

        $this->tahanToast = true;
        $this->toastTertahan = [];
        $hitung = ['pendaftaran' => 0, 'kunjungan' => 0, 'dilewati' => 0];

        foreach ($this->daftar as $baris) {
            if (in_array($baris['status'], ['lengkap', 'rujuk', 'batal'], true)) {
                continue;
            }
            if (!$this->siapkan($baris['rjNo'])) {
                continue;
            }

            if (!EmrPcare::terkirim($this->dataDaftarPoliRJ, 'pcarePendaftaran')) {
                $this->pushPendaftaranBPJS();
                $this->siapkan($baris['rjNo']);
                $hitung['pendaftaran'] += EmrPcare::terkirim($this->dataDaftarPoliRJ, 'pcarePendaftaran') ? 1 : 0;
            }

            if (EmrPcare::terkirim($this->dataDaftarPoliRJ, 'pcarePendaftaran')
                && !EmrPcare::terkirim($this->dataDaftarPoliRJ, 'pcareKunjungan')
                && EmrPcare::statusPulang($this->dataDaftarPoliRJ) !== ''
                && !EmrPcare::dirujukVertikal($this->dataDaftarPoliRJ)) {
                $this->pushKunjunganBPJS();
                $this->siapkan($baris['rjNo']);
                $hitung['kunjungan'] += EmrPcare::terkirim($this->dataDaftarPoliRJ, 'pcareKunjungan') ? 1 : 0;
            } else {
                $hitung['dilewati']++;
            }
        }

        $this->tahanToast = false;
        $this->muatData();

        $gagal = count(array_filter($this->toastTertahan, fn ($m) => str_contains($m, 'Gagal') || str_contains($m, 'Error') || str_contains($m, 'belum')));
        $this->dispatch('toast', type: 'info', duration: 9000, title: 'Kirim Massal PCare',
            message: "Pendaftaran terkirim {$hitung['pendaftaran']}, kunjungan terkirim {$hitung['kunjungan']}, belum siap/dilewati {$hitung['dilewati']}"
                . ($gagal ? " — {$gagal} pesan peringatan, lihat kolom status." : '.'));
    }

    /* ═══════════════ TAMPIL ═══════════════ */

    #[Computed]
    public function rows(): array
    {
        $kata = mb_strtoupper(trim($this->searchKeyword));

        return array_values(array_filter($this->daftar, function ($b) use ($kata) {
            if ($this->filterStatus !== '' && $b['status'] !== $this->filterStatus) {
                return false;
            }
            return $kata === '' || str_contains(mb_strtoupper("{$b['rjNo']} {$b['regNo']} {$b['nama']} {$b['noKartu']} {$b['noKunjungan']}"), $kata);
        }));
    }

    #[Computed]
    public function rekap(): array
    {
        $rekap = ['total' => count($this->daftar), 'lengkap' => 0, 'belum' => 0, 'gagal' => 0, 'rujuk' => 0, 'batal' => 0];
        foreach ($this->daftar as $b) {
            $rekap[$b['status']]++;
        }

        return $rekap;
    }

    public function badgeKode(int $code): string
    {
        return match (true) {
            in_array($code, [200, 201], true) => 'success',
            $code === 0 => 'gray',
            default => 'danger',
        };
    }
};
?>

<div>
    <x-page-title title="Bridging PCare" subtitle="Pendaftaran, kunjungan, tindakan, MCU, Prolanis & cek peserta BPJS PCare" />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-white dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-0 pb-6">

            <x-tabs variant="underline" class="mt-1">
                <x-tab :active="$tab === 'monitoring'" wire:click="setTab('monitoring')">Monitoring Kunjungan</x-tab>
                <x-tab :active="$tab === 'prolanis'" color="purple" wire:click="setTab('prolanis')">Prolanis / Kelompok</x-tab>
                <x-tab :active="$tab === 'peserta'" color="blue" wire:click="setTab('peserta')">Cek Peserta</x-tab>
            </x-tabs>

            @if (config('bpjs.pcare.simulasi'))
                <div class="px-3 py-2 mt-2 text-xs border rounded-lg text-amber-800 bg-amber-50 border-amber-200 dark:bg-amber-900/20 dark:text-amber-300 dark:border-amber-900/50">
                    Mode SIMULASI aktif (PCARE_SIMULASI=true) — Tindakan, MCU & Prolanis tidak dikirim ke BPJS.
                    Pendaftaran & kunjungan tetap ke server PCare sungguhan.
                </div>
            @endif

            @if ($tab === 'monitoring')
                {{-- ══ TOOLBAR ══ --}}
                <div class="flex flex-wrap items-end gap-3 py-3 border-b border-gray-200 dark:border-gray-700">
                    <div class="w-full sm:flex-1">
                        <x-text-input wire:model.live.debounce.400ms="searchKeyword" type="search" class="block w-full"
                            placeholder="Cari No. RJ / RM / nama / No. Kartu / No. Kunjungan" />
                    </div>
                    <div>
                        <x-input-label value="Tanggal Kunjungan" />
                        <x-text-input type="date" wire:model="tanggal" class="block mt-1 w-44" />
                    </div>
                    <div>
                        <x-input-label value="Status" />
                        <x-select-input wire:model.live="filterStatus" class="mt-1 w-44">
                            <option value="">Semua</option>
                            <option value="belum">Belum dikirim</option>
                            <option value="gagal">Gagal</option>
                            <option value="lengkap">Lengkap</option>
                            <option value="rujuk">Rujukan RBKP belum dikirim</option>
                            <option value="batal">Batal</option>
                        </x-select-input>
                    </div>
                    <div class="flex items-center gap-2 ml-auto">
                        <x-primary-button type="button" wire:click="muatData" wire:loading.attr="disabled" wire:target="muatData">
                            <span wire:loading.remove wire:target="muatData">Muat Data</span>
                            <span wire:loading wire:target="muatData" class="inline-flex items-center gap-2"><x-loading size="md" /> Memuat...</span>
                        </x-primary-button>
                        @can('bridging.pcare.kirim')
                        <x-confirm-button variant="outline" action="kirimSemuaTertunda" title="Kirim Massal"
                            message="Kirim pendaftaran & kunjungan PCare untuk semua pasien yang BELUM/GAGAL pada tanggal ini? Pasien dirujuk (RBKP) dan kunjungan Batal dilewati."
                            confirmText="Kirim">
                            Kirim Semua Tertunda
                        </x-confirm-button>
                        @endcan
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 py-2 text-xs">
                    <x-badge variant="gray">Total {{ $this->rekap['total'] }}</x-badge>
                    <x-badge variant="success">Lengkap {{ $this->rekap['lengkap'] }}</x-badge>
                    <x-badge variant="warning">Belum {{ $this->rekap['belum'] }}</x-badge>
                    <x-badge variant="danger">Gagal {{ $this->rekap['gagal'] }}</x-badge>
                    <x-badge variant="purple">Rujukan belum dikirim {{ $this->rekap['rujuk'] }}</x-badge>
                    <x-badge variant="gray">Batal {{ $this->rekap['batal'] }}</x-badge>
                </div>

                @if ($pesan !== '')
                    <div class="px-3 py-2 mb-2 text-sm text-red-700 border border-red-200 rounded-lg bg-red-50 dark:bg-red-900/20 dark:text-red-300">{{ $pesan }}</div>
                @endif

                {{-- ══ TABEL ══ --}}
                <div class="flex flex-col flex-1 min-h-0 bg-white border border-gray-200 shadow-sm rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                    <div class="flex-1 min-h-0 overflow-auto rounded-2xl">
                        <table class="ds-table ds-table-rapat">
                            <thead class="sticky top-0 z-10 bg-gray-50 dark:bg-gray-800">
                                <tr class="text-sm font-semibold tracking-wide text-left text-gray-600 uppercase dark:text-gray-300">
                                    <th>Antrian / RJ</th>
                                    <th>Pasien</th>
                                    <th>Pendaftaran</th>
                                    <th>Kunjungan</th>
                                    <th>Status Pulang</th>
                                    <th class="ds-c">Tindakan / MCU</th>
                                    <th class="ds-c">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($this->rows as $b)
                                    <tr wire:key="pcare-mon-{{ $b['rjNo'] }}">
                                        <td class="whitespace-nowrap">
                                            <div class="font-semibold">{{ $b['antrian'] ?: '-' }}</div>
                                            <div class="font-mono text-xs text-gray-500">{{ $b['rjNo'] }}</div>
                                            @if ($b['status'] === 'batal')
                                                <x-badge variant="danger">Batal</x-badge>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="font-medium">{{ strtoupper($b['nama']) }}</div>
                                            <div class="text-xs text-gray-500">RM {{ $b['regNo'] }} · {{ $b['noKartu'] ?: 'No. Kartu kosong' }}</div>
                                            <div class="text-xs text-gray-500">{{ $b['poli'] }} · {{ $b['dokter'] }}</div>
                                        </td>
                                        <td class="text-xs">
                                            <x-badge :variant="$this->badgeKode($b['pendaftaranCode'])">{{ $b['pendaftaranCode'] ?: 'Belum' }}</x-badge>
                                            @if ($b['noUrut'])
                                                <span class="ml-1 font-mono">No. {{ $b['noUrut'] }}</span>
                                            @endif
                                            @if ($b['pendaftaranCode'] && !in_array($b['pendaftaranCode'], [200, 201]))
                                                <div class="mt-1 text-red-600 dark:text-red-400">{{ Str::limit($b['pendaftaranPesan'], 90) }}</div>
                                            @elseif ($b['tandaVitalKurang'])
                                                <div class="mt-1 text-amber-600 dark:text-amber-400">TTV kurang: {{ implode(', ', $b['tandaVitalKurang']) }}</div>
                                            @endif
                                        </td>
                                        <td class="text-xs">
                                            <x-badge :variant="$this->badgeKode($b['kunjunganCode'])">{{ $b['kunjunganCode'] ?: 'Belum' }}</x-badge>
                                            @if ($b['jalur'] === 'sisrute')
                                                <x-badge variant="purple">RBKP</x-badge>
                                            @endif
                                            @if ($b['noKunjungan'])
                                                <div class="mt-1 font-mono">{{ $b['noKunjungan'] }}</div>
                                            @endif
                                            @if ($b['kunjunganCode'] && !in_array($b['kunjunganCode'], [200, 201]))
                                                <div class="mt-1 text-red-600 dark:text-red-400">{{ Str::limit($b['kunjunganPesan'], 90) }}</div>
                                            @endif
                                        </td>
                                        <td class="text-xs">
                                            @if ($b['statusPulang'] === '')
                                                <span class="text-amber-600 dark:text-amber-400">Belum diisi dokter</span>
                                            @else
                                                {{ $b['statusPulang'] }} · {{ $b['statusPulangDesc'] ?: '-' }}
                                            @endif
                                            @if ($b['dirujuk'] && !$b['rujukanTerbit'])
                                                <div class="mt-1 text-purple-700 dark:text-purple-300">Kirim lewat panel Rujukan di EMR</div>
                                            @endif
                                        </td>
                                        <td class="text-xs ds-c">
                                            {{ $b['jumlahTindakan'] }} tindakan
                                            @if ($b['adaMcu'])
                                                <div><x-badge variant="info">MCU</x-badge></div>
                                            @endif
                                        </td>
                                        <td class="ds-c">
                                            <div class="flex flex-wrap items-center justify-center gap-1">
                                                @can('bridging.pcare.kirim')
                                                @if (!in_array($b['pendaftaranCode'], [200, 201]) && $b['status'] !== 'batal')
                                                    <x-outline-button type="button" class="!px-3 !py-1.5 text-xs" wire:click="kirimPendaftaran('{{ $b['rjNo'] }}')">Daftar</x-outline-button>
                                                @elseif (!in_array($b['kunjunganCode'], [200, 201]) && !$b['dirujuk'] && $b['status'] !== 'batal')
                                                    <x-outline-button type="button" class="!px-3 !py-1.5 text-xs" wire:click="kirimKunjungan('{{ $b['rjNo'] }}')">Kunjungan</x-outline-button>
                                                @elseif ($b['jalur'] !== 'sisrute' && in_array($b['kunjunganCode'], [200, 201]))
                                                    <x-outline-button type="button" class="!px-3 !py-1.5 text-xs" wire:click="editKunjungan('{{ $b['rjNo'] }}')">Edit</x-outline-button>
                                                    <x-hapus-button action="hapusKunjungan('{{ $b['rjNo'] }}')" title="Hapus Kunjungan PCare"
                                                        message="Hapus kunjungan PCare {{ $b['noKunjungan'] }}? Tindakan & MCU kunjungan ini ikut terhapus di PCare." />
                                                @endif
                                                @endcan
                                                @if ($b['noKunjungan'])
                                                    <x-secondary-button type="button" class="!px-3 !py-1.5 text-xs" wire:click="bukaLayanan('{{ $b['rjNo'] }}')">Tindakan / MCU</x-secondary-button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="px-6 py-16 text-center text-gray-500 dark:text-gray-400">
                                            {{ $sudahMuat ? 'Tidak ada kunjungan BPJS pada tanggal & filter ini.' : 'Pilih tanggal lalu tekan Muat Data.' }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @elseif ($tab === 'prolanis')
                <div class="flex-1 min-h-0 mt-3 overflow-auto">
                    <livewire:pages::transaksi.bridging-pcare.pcare-prolanis wire:key="pcare-prolanis" />
                </div>
            @else
                <div class="flex-1 min-h-0 mt-3 overflow-auto">
                    <livewire:pages::transaksi.bridging-pcare.pcare-peserta wire:key="pcare-peserta" />
                </div>
            @endif
        </div>
    </div>

    <livewire:pages::transaksi.bridging-pcare.pcare-layanan-kunjungan wire:key="pcare-layanan-kunjungan" />
</div>
