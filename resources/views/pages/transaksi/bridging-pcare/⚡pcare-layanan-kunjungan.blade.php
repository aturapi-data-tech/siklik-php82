<?php
// resources/views/pages/transaksi/bridging-pcare/pcare-layanan-kunjungan.blade.php
//
// Modal TINDAKAN & MCU PCare untuk satu kunjungan yang SUDAH punya No. Kunjungan PCare.
// Dibuka:  $this->dispatch('pcare-layanan-kunjungan.open', rjNo: $rjNo);
//
// Sumber kebenaran = server PCare (dibaca ulang tiap modal dibuka / setelah ubah). Salinan
// ringkas disimpan di CLOB taskIdPelayanan.pcareTindakan / pcareMcu hanya untuk kolom monitoring.
// Kode tindakan = referensi tindakan BPJS (tindakan lokal SKMST_ACCDOCS tak punya padanan kode
// BPJS, dan tabel siklik tidak dimigrasi) — dipilih langsung oleh petugas.

use Livewire\Component;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Support\Pcare\EmrPcare;
use App\Support\Pcare\McuPcare;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Http\Traits\BPJS\PcareTrait;
use App\Http\Traits\BPJS\PcareLayananTrait;

new class extends Component {
    use EmrRJTrait, PcareTrait, PcareLayananTrait;

    #[Locked] // diisi server di buka()
    public string $rjNo = '';
    #[Locked]
    public string $noKunjungan = '';
    public string $judul = '';
    public string $tglPelayanan = '';
    public string $kdTkp = '10';

    public array $refTindakan = [];
    public array $tindakanList = [];
    public array $formTindakan = ['kdTindakanSK' => 0, 'kdTindakan' => '', 'biaya' => '', 'keterangan' => '', 'hasil' => ''];

    public array $mcuList = [];
    public array $formMcu = [];
    public int $kdMcu = 0;

    public string $pesan = '';

    #[On('pcare-layanan-kunjungan.open')]
    public function buka(string $rjNo): void
    {
        $data = $this->findDataRJ($rjNo);
        $noKunjungan = EmrPcare::noKunjungan($data ?: []);
        if (empty($data) || $noKunjungan === '') {
            $this->dispatch('toast', type: 'warning', message: 'Kunjungan PCare belum terkirim — Tindakan & MCU butuh No. Kunjungan PCare.');
            return;
        }

        $this->reset(['pesan', 'tindakanList', 'mcuList', 'kdMcu']);
        $this->rjNo = $rjNo;
        $this->noKunjungan = $noKunjungan;
        $this->kdTkp = (string) ($data['kdTkp'] ?? '10');
        $this->judul = trim(($data['regName'] ?? '') . ' · RM ' . ($data['regNo'] ?? '-'));
        $this->tglPelayanan = Carbon::createFromFormat('d/m/Y H:i:s', $data['rjDate'])->format('d-m-Y');
        $this->resetFormTindakan();
        $this->formMcu = McuPcare::isianAwal($data);

        if ($this->refTindakan === []) {
            $ref = $this->pcareRefTindakan($this->kdTkp);
            $this->refTindakan = $this->pcareDaftar($ref['response'] ?? null);
            if (!$ref['ok'] && $this->refTindakan === []) {
                $this->pesan = 'Referensi tindakan gagal dimuat: ' . $ref['message'];
            }
        }

        $this->muatTindakan();
        $this->muatMcu();
        $this->dispatch('open-modal', name: 'pcare-layanan-kunjungan');
    }

    public function closeModal(): void
    {
        $this->reset(['rjNo', 'noKunjungan', 'tindakanList', 'mcuList', 'pesan']);
        $this->dispatch('close-modal', name: 'pcare-layanan-kunjungan');
        $this->dispatch('bridging-pcare.diperbarui');
    }

    /* ═══════════════ TINDAKAN ═══════════════ */

    private function muatTindakan(): void
    {
        $hasil = $this->pcareTindakanKunjungan($this->noKunjungan);
        $this->tindakanList = $this->pcareDaftar($hasil['response'] ?? null);
        $this->simpanSalinan('pcareTindakan', ['list' => $this->tindakanList]);
    }

    public function resetFormTindakan(): void
    {
        $this->formTindakan = ['kdTindakanSK' => 0, 'kdTindakan' => '', 'biaya' => '', 'keterangan' => '', 'hasil' => ''];
    }

    public function refTerpilih(): array
    {
        return collect($this->refTindakan)->firstWhere('kdTindakan', $this->formTindakan['kdTindakan']) ?? [];
    }

    public function ubahTindakan(int $indeks): void
    {
        $baris = $this->tindakanList[$indeks] ?? null;
        if (!$baris) {
            return;
        }
        $this->formTindakan = [
            'kdTindakanSK' => (int) ($baris['kdTindakanSK'] ?? 0),
            'kdTindakan' => (string) ($baris['kdTindakan'] ?? ''),
            'biaya' => (string) ($baris['biaya'] ?? ''),
            'keterangan' => (string) ($baris['keterangan'] ?? ''),
            'hasil' => (string) ($baris['hasil'] ?? ''),
        ];
    }

    public function simpanTindakan(): void
    {
        Gate::authorize('bridging.pcare.kirim');
        $ref = $this->refTerpilih();
        if ($ref === []) {
            $this->dispatch('toast', type: 'error', message: 'Pilih tindakan dari referensi BPJS.');
            return;
        }
        $biaya = (int) preg_replace('/\D/', '', (string) $this->formTindakan['biaya']);
        $maxTarif = (int) ($ref['maxTarif'] ?? 0);
        if ($maxTarif > 0 && $biaya > $maxTarif) {
            $this->dispatch('toast', type: 'error', message: 'Biaya melebihi tarif maksimal BPJS (Rp ' . number_format($maxTarif, 0, ',', '.') . ').');
            return;
        }

        $hasil = $this->pcareSimpanTindakan(
            $this->noKunjungan,
            (string) $ref['kdTindakan'],
            $biaya,
            trim((string) $this->formTindakan['keterangan']),
            !empty($ref['withValue']) ? (int) $this->formTindakan['hasil'] : 0,
            (int) $this->formTindakan['kdTindakanSK'],
        );

        $this->toastHasil($hasil, $this->formTindakan['kdTindakanSK'] ? 'Edit tindakan' : 'Tambah tindakan');
        if ($hasil['ok']) {
            $this->resetFormTindakan();
            $this->muatTindakan();
        }
    }

    public function hapusTindakan(string $kdTindakanSK): void
    {
        Gate::authorize('bridging.pcare.kirim');
        $hasil = $this->pcareHapusTindakan($kdTindakanSK, $this->noKunjungan);
        $this->toastHasil($hasil, 'Hapus tindakan');
        if ($hasil['ok']) {
            $this->muatTindakan();
        }
    }

    /* ═══════════════ MCU ═══════════════ */

    private function muatMcu(): void
    {
        $hasil = $this->pcareMcuKunjungan($this->noKunjungan);
        $this->mcuList = $this->pcareDaftar($hasil['response'] ?? null);
        $mcu = $this->mcuList[0] ?? null;
        $this->kdMcu = (int) ($mcu['kdMCU'] ?? 0);
        if ($mcu) {
            $this->formMcu = McuPcare::isianDariRespons($mcu);
        }
        $this->simpanSalinan('pcareMcu', ['kdMCU' => $this->kdMcu ?: null]);
    }

    public function simpanMcu(): void
    {
        Gate::authorize('bridging.pcare.kirim');
        $badan = McuPcare::badan($this->formMcu, $this->noKunjungan, $this->tglPelayanan, $this->kdMcu);
        $hasil = $this->pcareSimpanMcu($badan);
        $this->toastHasil($hasil, $this->kdMcu ? 'Edit MCU' : 'Simpan MCU');
        if ($hasil['ok']) {
            $this->muatMcu();
        }
    }

    public function hapusMcu(): void
    {
        Gate::authorize('bridging.pcare.kirim');
        if (!$this->kdMcu) {
            return;
        }
        $hasil = $this->pcareHapusMcu((string) $this->kdMcu, $this->noKunjungan);
        $this->toastHasil($hasil, 'Hapus MCU');
        if ($hasil['ok']) {
            $this->kdMcu = 0;
            $this->formMcu = McuPcare::isianAwal($this->findDataRJ($this->rjNo) ?: []);
            $this->muatMcu();
        }
    }

    /* ═══════════════ BANTUAN ═══════════════ */

    private function toastHasil(array $hasil, string $aksi): void
    {
        $this->dispatch('toast', type: $hasil['ok'] ? 'success' : 'error', title: 'PCare',
            message: $aksi . ($hasil['ok'] ? ' berhasil.' : ' gagal: ' . ($hasil['message'] ?: 'code ' . $hasil['code'])));
    }

    /** Salinan ringkas untuk kolom monitoring — bukan sumber kebenaran. */
    private function simpanSalinan(string $node, array $isi): void
    {
        try {
            DB::transaction(function () use ($node, $isi) {
                $this->lockRJRow($this->rjNo);
                $data = $this->findDataRJ($this->rjNo);
                if (empty($data)) {
                    return;
                }
                $data['taskIdPelayanan'] ??= [];
                $data['taskIdPelayanan'][$node] = $isi + ['noKunjungan' => $this->noKunjungan, 'diperbarui' => now()->format('Y-m-d H:i:s')];
                $this->updateJsonRJ((int) $this->rjNo, $data);
            });
        } catch (\Throwable $e) {
            $this->pesan = 'Status lokal gagal disimpan: ' . $e->getMessage();
        }
    }
};
?>

<div>
    <x-modal name="pcare-layanan-kunjungan" size="5xl" height="full" focusable>
        <div class="flex flex-col h-full">
            <div class="flex items-start justify-between gap-3 px-6 py-4 border-b border-gray-200 dark:border-gray-700">
                <div>
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Tindakan & MCU PCare</h2>
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $judul }} · No. Kunjungan <span class="font-mono">{{ $noKunjungan }}</span> · {{ $tglPelayanan }}</p>
                </div>
                <x-icon-button color="gray" type="button" wire:click="closeModal" title="Tutup">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                </x-icon-button>
            </div>

            <div class="flex-1 px-6 py-4 space-y-6 overflow-y-auto">
                @if ($pesan !== '')
                    <div class="px-3 py-2 text-sm border rounded-lg text-amber-800 bg-amber-50 border-amber-200 dark:bg-amber-900/20 dark:text-amber-300">{{ $pesan }}</div>
                @endif

                {{-- ══ TINDAKAN ══ --}}
                <section>
                    <h3 class="mb-2 font-semibold text-gray-800 dark:text-gray-100">Tindakan</h3>
                    @php $ref = $this->refTerpilih(); @endphp
                    <div class="grid grid-cols-1 gap-3 p-4 border md:grid-cols-12 border-hairline rounded-xl dark:border-gray-700">
                        <div class="md:col-span-5">
                            <x-input-label value="Tindakan (referensi BPJS)" />
                            <x-select-input wire:model.live="formTindakan.kdTindakan" class="w-full mt-1">
                                <option value="">— pilih —</option>
                                @foreach ($refTindakan as $r)
                                    <option value="{{ $r['kdTindakan'] }}">{{ $r['kdTindakan'] }} · {{ $r['nmTindakan'] }}</option>
                                @endforeach
                            </x-select-input>
                            @if (($ref['maxTarif'] ?? 0) > 0)
                                <p class="mt-1 text-xs text-gray-500">Tarif maks Rp {{ number_format($ref['maxTarif'], 0, ',', '.') }}</p>
                            @endif
                        </div>
                        <div class="md:col-span-2">
                            <x-input-label value="Biaya" />
                            <x-text-input wire:model="formTindakan.biaya" inputmode="numeric" class="w-full mt-1" placeholder="0" />
                        </div>
                        @if (!empty($ref['withValue']))
                            <div class="md:col-span-2">
                                <x-input-label value="Hasil" />
                                <x-text-input wire:model="formTindakan.hasil" inputmode="numeric" class="w-full mt-1" />
                            </div>
                        @endif
                        <div class="{{ !empty($ref['withValue']) ? 'md:col-span-3' : 'md:col-span-5' }}">
                            <x-input-label value="Keterangan" />
                            <x-text-input wire:model="formTindakan.keterangan" class="w-full mt-1" />
                        </div>
                        <div class="flex justify-end gap-2 md:col-span-12">
                            @if ($formTindakan['kdTindakanSK'])
                                <x-secondary-button type="button" wire:click="resetFormTindakan">Batal Edit</x-secondary-button>
                            @endif
                            @can('bridging.pcare.kirim')
                            <x-primary-button type="button" wire:click="simpanTindakan" wire:loading.attr="disabled" wire:target="simpanTindakan">
                                {{ $formTindakan['kdTindakanSK'] ? 'Simpan Perubahan' : 'Tambah Tindakan' }}
                            </x-primary-button>
                            @endcan
                        </div>
                    </div>

                    <table class="mt-3 ds-table ds-table-rapat">
                        <thead class="bg-gray-50 dark:bg-gray-800">
                            <tr class="text-xs font-semibold text-left text-gray-600 uppercase dark:text-gray-300">
                                <th>Kode</th><th>Tindakan</th><th class="ds-r">Biaya</th><th>Hasil</th><th>Keterangan</th><th class="ds-c">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($tindakanList as $i => $t)
                                <tr wire:key="tind-{{ $t['kdTindakanSK'] ?? $i }}">
                                    <td class="font-mono text-xs">{{ $t['kdTindakan'] ?? '-' }}</td>
                                    <td>{{ $t['nmTindakan'] ?? '-' }}</td>
                                    <td class="ds-r">{{ number_format((float) ($t['biaya'] ?? 0), 0, ',', '.') }}</td>
                                    <td>{{ $t['hasil'] ?? '' }}</td>
                                    <td class="text-xs">{{ $t['keterangan'] ?? '' }}</td>
                                    <td class="ds-c">
                                        <div class="flex justify-center gap-1">
                                            <x-outline-button type="button" class="!px-3 !py-1.5 text-xs" wire:click="ubahTindakan({{ $i }})">Edit</x-outline-button>
                                            @can('bridging.pcare.kirim')
                                            <x-hapus-button action="hapusTindakan('{{ $t['kdTindakanSK'] ?? '' }}')" title="Hapus Tindakan"
                                                message="Hapus tindakan {{ $t['nmTindakan'] ?? '' }} dari kunjungan PCare?" />
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="py-6 text-center text-gray-500">Belum ada tindakan PCare pada kunjungan ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </section>

                {{-- ══ MCU ══ --}}
                <section>
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="font-semibold text-gray-800 dark:text-gray-100">
                            MCU @if ($kdMcu)<x-badge variant="success">Tersimpan · {{ $kdMcu }}</x-badge>@endif
                        </h3>
                        <p class="text-xs text-gray-500">Kosong = tidak diperiksa (dikirim 0). Tensi & GDS dipra-isi dari tanda vital EMR.</p>
                    </div>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        @foreach (\App\Support\Pcare\McuPcare::GRUP as $grup => $fields)
                            <div class="p-3 border border-hairline rounded-xl dark:border-gray-700">
                                <div class="mb-2 text-xs font-semibold text-gray-600 uppercase dark:text-gray-300">{{ $grup }}</div>
                                <div class="grid grid-cols-2 gap-2">
                                    @foreach ($fields as $nama => $label)
                                        @php $kunci = rtrim($nama, '*'); @endphp
                                        <div class="{{ str_ends_with($nama, '*') ? 'col-span-2' : '' }}">
                                            <x-input-label :value="$label" class="text-xs" />
                                            <x-text-input wire:model="formMcu.{{ $kunci }}" class="w-full mt-0.5 text-sm"
                                                :inputmode="str_ends_with($nama, '*') ? 'text' : 'decimal'" />
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                    @can('bridging.pcare.kirim')
                    <div class="flex justify-end gap-2 mt-3">
                        @if ($kdMcu)
                            <x-hapus-button action="hapusMcu" title="Hapus MCU" message="Hapus data MCU kunjungan ini di PCare?" label="Hapus MCU" />
                        @endif
                        <x-primary-button type="button" wire:click="simpanMcu" wire:loading.attr="disabled" wire:target="simpanMcu">
                            {{ $kdMcu ? 'Simpan Perubahan MCU' : 'Kirim MCU' }}
                        </x-primary-button>
                    </div>
                    @endcan
                </section>
            </div>

            <div class="flex justify-end px-6 py-3 border-t border-gray-200 dark:border-gray-700">
                <x-secondary-button type="button" wire:click="closeModal">Tutup</x-secondary-button>
            </div>
        </div>
    </x-modal>
</div>
