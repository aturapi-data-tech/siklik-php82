<?php
// resources/views/pages/transaksi/bridging-pcare/pcare-peserta.blade.php
//
// CEK PESERTA PCare (checklist WS PCare 4.0 bagian 8) + riwayat kunjungan peserta (10.4).
// No. Kartu = 13 digit, NIK = 16 digit — divalidasi di sini supaya pesan jelas sebelum ke BPJS.

use Livewire\Component;
use App\Http\Traits\BPJS\PcareTrait;

new class extends Component {
    use PcareTrait;

    public string $jenis = 'noka'; // noka | nik
    public string $nomor = '';
    public array $peserta = [];
    public array $riwayat = [];
    public string $pesan = '';

    public function cari(): void
    {
        $this->reset(['peserta', 'riwayat', 'pesan']);
        $nomor = trim($this->nomor);
        $panjang = $this->jenis === 'nik' ? 16 : 13;

        if (!preg_match('/^\d+$/', $nomor)) {
            $this->pesan = ($this->jenis === 'nik' ? 'NIK' : 'No. Kartu') . ' harus angka.';
            return;
        }
        if (strlen($nomor) !== $panjang) {
            $this->pesan = ($this->jenis === 'nik' ? 'NIK' : 'No. Kartu') . " harus {$panjang} digit (sekarang " . strlen($nomor) . ').';
            return;
        }

        try {
            $isi = $this->getPesertabyJenisKartu($this->jenis, $nomor)->getOriginalContent();
        } catch (\Throwable $e) {
            $this->pesan = 'Gagal terhubung ke PCare: ' . $e->getMessage();
            return;
        }

        $code = (int) ($isi['metadata']['code'] ?? 0);
        if ($code !== 200 || empty($isi['response'])) {
            $this->pesan = 'PCare: ' . ($isi['metadata']['message'] ?? "code {$code}");
            return;
        }
        $this->peserta = (array) $isi['response'];
    }

    public function muatRiwayat(): void
    {
        $noKartu = (string) ($this->peserta['noKartu'] ?? '');
        if ($noKartu === '') {
            return;
        }
        try {
            $isi = $this->getRiwayatKunjungan($noKartu)->getOriginalContent();
        } catch (\Throwable $e) {
            $this->pesan = 'Gagal terhubung ke PCare: ' . $e->getMessage();
            return;
        }
        $list = $isi['response']['list'] ?? ($isi['response'] ?? []);
        $this->riwayat = is_array($list) && array_is_list($list) ? $list : [];
        if ($this->riwayat === []) {
            $this->pesan = 'Riwayat kunjungan: ' . ($isi['metadata']['message'] ?? 'tidak ada data');
        }
    }

    /**
     * Nilai bersarang PCare ({kdPoli,nmPoli}, {kdDiag,nmDiag}, {kdProvider,nmProvider}, …) → "kode · nama".
     * Bentuk kuncinya beda-beda per objek, jadi ambil dua nilai skalar pertama yang terisi.
     */
    public function kodeNama(mixed $nilai): string
    {
        if (!is_array($nilai)) {
            return (string) $nilai;
        }
        $teks = array_filter(array_values($nilai), fn ($v) => is_scalar($v) && trim((string) $v) !== '');

        return implode(' · ', array_slice(array_map('strval', $teks), 0, 2));
    }
};
?>

<div class="space-y-4">
    <div class="flex flex-wrap items-end gap-3 p-4 border border-hairline rounded-xl dark:border-gray-700">
        <div>
            <x-input-label value="Cari dengan" />
            <x-select-input wire:model.live="jenis" class="mt-1 w-36">
                <option value="noka">No. Kartu</option>
                <option value="nik">NIK</option>
            </x-select-input>
        </div>
        <div class="flex-1 min-w-[14rem]">
            <x-input-label :value="$jenis === 'nik' ? 'NIK (16 digit)' : 'No. Kartu (13 digit)'" />
            <x-text-input wire:model="nomor" wire:keydown.enter="cari" inputmode="numeric" class="w-full mt-1" />
        </div>
        <x-primary-button type="button" wire:click="cari" wire:loading.attr="disabled" wire:target="cari">Cek Peserta</x-primary-button>
    </div>

    @if ($pesan !== '')
        <div class="px-3 py-2 text-sm border rounded-lg text-amber-800 bg-amber-50 border-amber-200 dark:bg-amber-900/20 dark:text-amber-300">{{ $pesan }}</div>
    @endif

    @if ($peserta !== [])
        <div class="p-4 border border-hairline rounded-xl dark:border-gray-700">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <div class="text-lg font-semibold">{{ $peserta['nama'] ?? '-' }}</div>
                    <div class="font-mono text-sm text-gray-500">{{ $peserta['noKartu'] ?? '' }} · NIK {{ $peserta['noKTP'] ?? '-' }}</div>
                </div>
                <x-badge :variant="!empty($peserta['aktif']) ? 'success' : 'danger'">{{ $peserta['ketAktif'] ?? (!empty($peserta['aktif']) ? 'AKTIF' : 'TIDAK AKTIF') }}</x-badge>
            </div>
            <dl class="grid grid-cols-1 gap-2 mt-3 text-sm md:grid-cols-3">
                <div><dt class="text-xs text-gray-500">Jenis Kelamin / Tgl Lahir</dt><dd>{{ $peserta['sex'] ?? '-' }} · {{ $peserta['tglLahir'] ?? '-' }}</dd></div>
                <div><dt class="text-xs text-gray-500">Jenis Peserta</dt><dd>{{ $this->kodeNama($peserta['jnsPeserta'] ?? '') ?: '-' }}</dd></div>
                <div><dt class="text-xs text-gray-500">Kelas</dt><dd>{{ $this->kodeNama($peserta['jnsKelas'] ?? '') ?: '-' }}</dd></div>
                <div class="md:col-span-2"><dt class="text-xs text-gray-500">Faskes Pertama</dt><dd>{{ $this->kodeNama($peserta['kdProviderPst'] ?? '') ?: '-' }}</dd></div>
                <div><dt class="text-xs text-gray-500">Tunggakan</dt><dd>{{ $peserta['tunggakan'] ?? 0 }}</dd></div>
                <div><dt class="text-xs text-gray-500">Prolanis</dt><dd>{{ !empty($peserta['pstProl']) ? $peserta['pstProl'] : '-' }} {{ !empty($peserta['pstPrb']) ? '· PRB ' . $peserta['pstPrb'] : '' }}</dd></div>
                <div><dt class="text-xs text-gray-500">No. HP</dt><dd>{{ $peserta['noHP'] ?? '-' }}</dd></div>
                <div><dt class="text-xs text-gray-500">Asuransi</dt><dd>{{ $this->kodeNama($peserta['asuransi'] ?? '') ?: '-' }}</dd></div>
            </dl>
            @php $provider = (string) ($peserta['kdProviderPst']['kdProvider'] ?? ''); @endphp
            @if ($provider !== '' && $provider !== (string) config('bpjs.pcare.provider'))
                <p class="mt-2 text-xs text-amber-600">Peserta terdaftar di faskes lain ({{ $provider }}) — kunjungan di sini dihitung kunjungan antar-faskes.</p>
            @endif
            <div class="flex justify-end mt-3">
                <x-outline-button type="button" wire:click="muatRiwayat" wire:loading.attr="disabled" wire:target="muatRiwayat">Riwayat Kunjungan</x-outline-button>
            </div>
        </div>
    @endif

    @if ($riwayat !== [])
        <table class="ds-table ds-table-rapat">
            <thead class="bg-gray-50 dark:bg-gray-800">
                <tr class="text-xs font-semibold text-left text-gray-600 uppercase dark:text-gray-300">
                    <th>Tgl</th><th>No. Kunjungan</th><th>Faskes / Poli</th><th>Diagnosa</th><th>Status Pulang</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($riwayat as $r)
                    <tr>
                        <td class="whitespace-nowrap">{{ $r['tglKunjungan'] ?? '-' }}</td>
                        <td class="font-mono text-xs">{{ $r['noKunjungan'] ?? '-' }}</td>
                        <td class="text-xs">{{ $this->kodeNama($r['providerPelayanan'] ?? '') }}<div class="text-gray-500">{{ $this->kodeNama($r['poli'] ?? '') }}</div></td>
                        <td class="text-xs">{{ $this->kodeNama($r['diagnosa1'] ?? '') }}</td>
                        <td class="text-xs">{{ $this->kodeNama($r['statusPulang'] ?? '') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
