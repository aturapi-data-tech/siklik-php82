<?php
// resources/views/pages/transaksi/bridging-pcare/pcare-prolanis.blade.php
//
// PROLANIS / KEGIATAN KELOMPOK PCare (checklist WS PCare 4.0 bagian 12).
//   1. Club per program (01 Diabetes Melitus, 02 Hipertensi) — referensi milik faskes di BPJS.
//   2. Kegiatan per BULAN (kelompok/kegiatan/{tgl}) → tambah / hapus.
//   3. Peserta per kegiatan (No. Kartu 13 digit) → tambah / hapus.
// Tidak ada salinan lokal: BPJS sumber tunggal, layar membaca ulang setiap perubahan.
// Kode kegiatan (01 Senam, 10 Penyuluhan, 11 Penyuluhan & Senam) dari katalog PCare —
// bila BPJS menolak, cocokkan dengan katalog terbaru di docs/PCARE_INTEGRATION.md.

use Livewire\Component;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Carbon\Carbon;
use App\Http\Traits\BPJS\PcareTrait;
use App\Http\Traits\BPJS\PcareLayananTrait;

new class extends Component {
    use PcareTrait, PcareLayananTrait;

    public const PROGRAM = ['01' => 'Diabetes Melitus', '02' => 'Hipertensi'];
    public const KEGIATAN = ['01' => 'Senam', '10' => 'Penyuluhan', '11' => 'Penyuluhan dan Senam'];

    public string $kdProgram = '01';
    public array $clubList = [];

    public string $bulan = '';
    public array $kegiatanList = [];

    public array $form = [];

    #[Locked] // diisi server di pilihKegiatan()
    public string $eduIdAktif = '';
    public array $pesertaList = [];
    public string $noKartuPeserta = '';

    public string $pesan = '';

    public function mount(): void
    {
        $this->bulan = Carbon::now(config('app.timezone'))->format('Y-m');
        $this->resetForm();
        $this->muatClub();
        $this->muatKegiatan();
    }

    public function resetForm(): void
    {
        $this->form = [
            'clubId' => '', 'tglPelayanan' => Carbon::now(config('app.timezone'))->format('Y-m-d'),
            'kdKegiatan' => '01', 'materi' => '', 'pembicara' => '', 'lokasi' => '', 'keterangan' => '', 'biaya' => '',
        ];
    }

    public function updatedKdProgram(): void
    {
        $this->form['clubId'] = '';
        $this->muatClub();
    }

    public function updatedBulan(): void
    {
        $this->eduIdAktif = '';
        $this->pesertaList = [];
        $this->muatKegiatan();
    }

    private function muatClub(): void
    {
        $hasil = $this->pcareClubProlanis($this->kdProgram);
        $this->clubList = $this->pcareDaftar($hasil['response'] ?? null);
        $this->pesan = (!$hasil['ok'] && $this->clubList === [] && $hasil['code'] !== 204)
            ? 'Club gagal dimuat: ' . $hasil['message'] : '';
    }

    private function muatKegiatan(): void
    {
        try {
            $tanggal = Carbon::createFromFormat('Y-m-d', $this->bulan . '-01')->format('d-m-Y');
        } catch (\Throwable) {
            return;
        }
        $hasil = $this->pcareKegiatanBulan($tanggal);
        $this->kegiatanList = $this->pcareDaftar($hasil['response'] ?? null);
    }

    public function tambahKegiatan(): void
    {
        Gate::authorize('bridging.pcare.kirim');
        $club = collect($this->clubList)->firstWhere('clubId', (int) $this->form['clubId'])
            ?? collect($this->clubList)->firstWhere('clubId', (string) $this->form['clubId']);
        if (!$club) {
            $this->dispatch('toast', type: 'error', message: 'Pilih club Prolanis.');
            return;
        }
        try {
            $tgl = Carbon::createFromFormat('Y-m-d', $this->form['tglPelayanan']);
        } catch (\Throwable) {
            $this->dispatch('toast', type: 'error', message: 'Tanggal pelayanan tidak valid.');
            return;
        }
        if ($tgl->isAfter(Carbon::now(config('app.timezone'))->endOfDay())) {
            $this->dispatch('toast', type: 'error', message: 'Tanggal kegiatan tidak boleh melebihi hari ini (aturan PCare).');
            return;
        }
        if (trim($this->form['materi']) === '' || trim($this->form['pembicara']) === '' || trim($this->form['lokasi']) === '') {
            $this->dispatch('toast', type: 'error', message: 'Materi, pembicara, dan lokasi wajib diisi.');
            return;
        }

        $hasil = $this->pcareTambahKegiatan([
            'clubId' => $club['clubId'],
            'tglPelayanan' => $tgl->format('d-m-Y'),
            'kdKegiatan' => $this->form['kdKegiatan'],
            // Kelompok = program club (DM/HT) — diambil dari club, bukan diketik.
            'kdKelompok' => (string) ($club['kdProgram'] ?? $this->kdProgram),
            'materi' => trim($this->form['materi']),
            'pembicara' => trim($this->form['pembicara']),
            'lokasi' => trim($this->form['lokasi']),
            'keterangan' => trim($this->form['keterangan']),
            'biaya' => (int) preg_replace('/\D/', '', (string) $this->form['biaya']),
        ]);

        $this->toastHasil($hasil, 'Tambah kegiatan');
        if ($hasil['ok']) {
            $this->resetForm();
            $this->bulan = $tgl->format('Y-m');
            $this->muatKegiatan();
        }
    }

    public function hapusKegiatan(string $eduId): void
    {
        Gate::authorize('bridging.pcare.kirim');
        $hasil = $this->pcareHapusKegiatan($eduId);
        $this->toastHasil($hasil, 'Hapus kegiatan');
        if ($hasil['ok']) {
            if ($this->eduIdAktif === $eduId) {
                $this->eduIdAktif = '';
                $this->pesertaList = [];
            }
            $this->muatKegiatan();
        }
    }

    public function pilihKegiatan(string $eduId): void
    {
        $this->eduIdAktif = $eduId;
        $this->noKartuPeserta = '';
        $this->muatPeserta();
    }

    private function muatPeserta(): void
    {
        $hasil = $this->pcarePesertaKegiatan($this->eduIdAktif);
        $this->pesertaList = $this->pcareDaftar($hasil['response'] ?? null);
    }

    public function tambahPeserta(): void
    {
        Gate::authorize('bridging.pcare.kirim');
        $noKartu = preg_replace('/\D/', '', $this->noKartuPeserta);
        if (strlen($noKartu) !== 13) {
            $this->dispatch('toast', type: 'error', message: 'No. Kartu BPJS harus 13 digit.');
            return;
        }
        $hasil = $this->pcareTambahPesertaKegiatan($this->eduIdAktif, $noKartu);
        $this->toastHasil($hasil, 'Tambah peserta');
        if ($hasil['ok']) {
            $this->noKartuPeserta = '';
            $this->muatPeserta();
        }
    }

    public function hapusPeserta(string $noKartu): void
    {
        Gate::authorize('bridging.pcare.kirim');
        $hasil = $this->pcareHapusPesertaKegiatan($this->eduIdAktif, $noKartu);
        $this->toastHasil($hasil, 'Hapus peserta');
        if ($hasil['ok']) {
            $this->muatPeserta();
        }
    }

    private function toastHasil(array $hasil, string $aksi): void
    {
        $this->dispatch('toast', type: $hasil['ok'] ? 'success' : 'error', title: 'PCare Prolanis',
            message: $aksi . ($hasil['ok'] ? ' berhasil.' : ' gagal: ' . ($hasil['message'] ?: 'code ' . $hasil['code'])));
    }
};
?>

<div class="space-y-4">
    @if ($pesan !== '')
        <div class="px-3 py-2 text-sm border rounded-lg text-amber-800 bg-amber-50 border-amber-200 dark:bg-amber-900/20 dark:text-amber-300">{{ $pesan }}</div>
    @endif

    {{-- ══ TAMBAH KEGIATAN ══ --}}
    <div class="p-4 border border-hairline rounded-xl dark:border-gray-700">
        <div class="mb-3 font-semibold text-gray-800 dark:text-gray-100">Tambah Kegiatan Kelompok</div>
        <div class="grid grid-cols-1 gap-3 md:grid-cols-4">
            <div>
                <x-input-label value="Program" />
                <x-select-input wire:model.live="kdProgram" class="w-full mt-1">
                    @foreach ($this::PROGRAM as $kode => $nama)
                        <option value="{{ $kode }}">{{ $kode }} · {{ $nama }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <div class="md:col-span-2">
                <x-input-label value="Club Prolanis" />
                <x-select-input wire:model="form.clubId" class="w-full mt-1">
                    <option value="">— pilih club —</option>
                    @foreach ($clubList as $c)
                        <option value="{{ $c['clubId'] }}">{{ $c['nama'] ?? ('Club ' . $c['clubId']) }} {{ !empty($c['alamat']) ? '· ' . $c['alamat'] : '' }}</option>
                    @endforeach
                </x-select-input>
                @if ($clubList === [])
                    <p class="mt-1 text-xs text-amber-600">Belum ada club untuk program ini — daftarkan club di PCare web/KC BPJS.</p>
                @endif
            </div>
            <div>
                <x-input-label value="Tanggal" />
                <x-text-input type="date" wire:model="form.tglPelayanan" class="w-full mt-1" />
            </div>
            <div>
                <x-input-label value="Kegiatan" />
                <x-select-input wire:model="form.kdKegiatan" class="w-full mt-1">
                    @foreach ($this::KEGIATAN as $kode => $nama)
                        <option value="{{ $kode }}">{{ $kode }} · {{ $nama }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <div class="md:col-span-3">
                <x-input-label value="Materi" />
                <x-text-input wire:model="form.materi" class="w-full mt-1" />
            </div>
            <div>
                <x-input-label value="Pembicara" />
                <x-text-input wire:model="form.pembicara" class="w-full mt-1" />
            </div>
            <div>
                <x-input-label value="Lokasi" />
                <x-text-input wire:model="form.lokasi" class="w-full mt-1" />
            </div>
            <div>
                <x-input-label value="Biaya" />
                <x-text-input wire:model="form.biaya" inputmode="numeric" class="w-full mt-1" placeholder="0" />
            </div>
            <div>
                <x-input-label value="Keterangan" />
                <x-text-input wire:model="form.keterangan" class="w-full mt-1" />
            </div>
        </div>
        <div class="flex justify-end mt-3">
            @can('bridging.pcare.kirim')
            <x-primary-button type="button" wire:click="tambahKegiatan" wire:loading.attr="disabled" wire:target="tambahKegiatan">Tambah Kegiatan</x-primary-button>
            @endcan
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-5">
        {{-- ══ DAFTAR KEGIATAN ══ --}}
        <div class="p-4 border lg:col-span-3 border-hairline rounded-xl dark:border-gray-700">
            <div class="flex items-center justify-between mb-2">
                <div class="font-semibold text-gray-800 dark:text-gray-100">Kegiatan Bulan</div>
                <x-text-input type="month" wire:model.live="bulan" class="w-44" />
            </div>
            <table class="ds-table ds-table-rapat">
                <thead class="bg-gray-50 dark:bg-gray-800">
                    <tr class="text-xs font-semibold text-left text-gray-600 uppercase dark:text-gray-300">
                        <th>Tanggal</th><th>Kegiatan</th><th>Materi / Pembicara</th><th class="ds-c">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($kegiatanList as $k)
                        @php $eduId = (string) ($k['eduId'] ?? ''); @endphp
                        <tr wire:key="keg-{{ $eduId }}" class="{{ $eduIdAktif === $eduId ? 'bg-brand-green/5' : '' }}">
                            <td class="whitespace-nowrap">{{ $k['tglPelayanan'] ?? '-' }}</td>
                            <td class="text-xs">
                                {{ $k['kegiatan']['nama'] ?? '' ?: ($this::KEGIATAN[$k['kegiatan']['kode'] ?? ''] ?? '-') }}
                                <div class="text-gray-500">{{ $k['clubProl']['nama'] ?? '' }}</div>
                            </td>
                            <td class="text-xs">{{ $k['materi'] ?? '' }}<div class="text-gray-500">{{ $k['pembicara'] ?? '' }} · {{ $k['lokasi'] ?? '' }}</div></td>
                            <td class="ds-c">
                                <div class="flex justify-center gap-1">
                                    <x-outline-button type="button" class="!px-3 !py-1.5 text-xs" wire:click="pilihKegiatan('{{ $eduId }}')">Peserta</x-outline-button>
                                    @can('bridging.pcare.kirim')
                                    <x-hapus-button action="hapusKegiatan('{{ $eduId }}')" title="Hapus Kegiatan" message="Hapus kegiatan ini beserta pesertanya di PCare?" />
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-gray-500">Belum ada kegiatan pada bulan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- ══ PESERTA ══ --}}
        <div class="p-4 border lg:col-span-2 border-hairline rounded-xl dark:border-gray-700">
            <div class="mb-2 font-semibold text-gray-800 dark:text-gray-100">Peserta Kegiatan</div>
            @if ($eduIdAktif === '')
                <p class="text-sm text-gray-500">Pilih kegiatan → tombol <b>Peserta</b>.</p>
            @else
                <div class="flex gap-2 mb-3">
                    <x-text-input wire:model="noKartuPeserta" wire:keydown.enter="tambahPeserta" inputmode="numeric" maxlength="13" class="flex-1" placeholder="No. Kartu BPJS 13 digit" />
                    @can('bridging.pcare.kirim')
                    <x-primary-button type="button" wire:click="tambahPeserta" wire:loading.attr="disabled" wire:target="tambahPeserta">Tambah</x-primary-button>
                    @endcan
                </div>
                <table class="ds-table ds-table-rapat">
                    <tbody>
                        @forelse ($pesertaList as $p)
                            @php $noka = (string) ($p['noKartu'] ?? ($p['peserta']['noKartu'] ?? '')); @endphp
                            <tr wire:key="pst-{{ $noka }}">
                                <td>
                                    <div class="font-medium">{{ $p['nama'] ?? ($p['peserta']['nama'] ?? '-') }}</div>
                                    <div class="font-mono text-xs text-gray-500">{{ $noka }}</div>
                                </td>
                                <td class="ds-c">
                                    @can('bridging.pcare.kirim')
                                    <x-hapus-button action="hapusPeserta('{{ $noka }}')" title="Hapus Peserta" message="Keluarkan peserta {{ $noka }} dari kegiatan ini?" />
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="py-6 text-center text-gray-500">Belum ada peserta.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @endif
        </div>
    </div>
</div>
