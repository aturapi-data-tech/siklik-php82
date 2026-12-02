<?php

/**
 * Kartu DP Supplier (PBF & Non-Medis) — pola Kartu Stock Apotek. Port sirus-php82 keuangan/kartu-dp-supplier.
 *
 *   - Tahun + jenis + cari supplier → kiri: daftar supplier saldo awal / akhir tahun itu
 *   - Pilih supplier → kanan: saldo awal 1 Jan + mutasi bertanggal (Setor = masuk, Dipakai bayar nota
 *     = keluar, Opname = masuk/keluar) dengan saldo berjalan, ringkasan, dan form Opname.
 *   - Opname (pola stock opname): saldo sebenarnya + alasan → selisih dicatat di
 *     SKTXN_SODPSUPPS / SKTXN_SODPSUPPNONS bertanggal SYSDATE; hanya tahun berjalan; TIDAK dijurnal;
 *     tidak bisa dihapus (salah input dibetulkan dengan opname berikutnya).
 *
 * Hak (Role Control): Lihat = halaman, Ubah = opname. Centang awal khusus Admin (sama dengan sirus).
 * Beda dengan sirus: kolom opname siklik hanya USER_CODE (tanpa emp_id/shift).
 *
 * Angka = App\Support\Keuangan\SaldoDpSupplier (rekapTahun / kartu / saldo) — satu rumus dengan
 * halaman Topup & pilihan Saldo DP di Pembayaran Hutang.
 */

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\Computed;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\QueryException;
use App\Support\Keuangan\SaldoDpSupplier;

new class extends Component {
    private const IZIN_OPNAME = 'keuangan.kartu-dp-supplier.ubah';

    public string $jenis = SaldoDpSupplier::JENIS_PBF;
    public int $tahun = 0;
    public string $cari = '';
    /** false = hanya supplier bersaldo / bertransaksi di tahun itu. */
    public bool $semua = false;

    public ?string $suppId = null;
    public ?string $suppName = null;

    /* ── Opname ── */
    public ?int $saldoSebenarnya = null;
    public ?string $alasan = null;
    /** Ringkasan dialog konfirmasi — kosong = tertutup. Hanya tampilan. */
    public array $pratinjau = [];

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('keuangan.kartu-dp-supplier.lihat'), 403, 'Anda tidak memiliki akses ke Kartu DP Supplier.');
        $this->tahun = (int) Carbon::now()->year;
    }

    public function updatedJenis(): void
    {
        $this->jenis = $this->jenis === SaldoDpSupplier::JENIS_NON_MEDIS ? SaldoDpSupplier::JENIS_NON_MEDIS : SaldoDpSupplier::JENIS_PBF;
        $this->tutupSupplier();
    }

    public function updatedTahun(): void
    {
        $this->tahun = max(2020, min((int) $this->tahun, (int) Carbon::now()->year));
        $this->reset(['saldoSebenarnya', 'alasan', 'pratinjau']);
        $this->resetValidation();
    }

    public function pilihSupplier(string $suppId): void
    {
        $this->suppId = $suppId;
        $this->suppName = (string) (DB::table('skmst_suppliers')->where('supp_id', $suppId)->value('supp_name') ?? $suppId);
        $this->reset(['saldoSebenarnya', 'alasan', 'pratinjau']);
        $this->resetValidation();
    }

    public function tutupSupplier(): void
    {
        $this->reset(['suppId', 'suppName', 'saldoSebenarnya', 'alasan', 'pratinjau']);
        $this->resetValidation();
    }

    #[Computed]
    public function daftar(): array
    {
        return SaldoDpSupplier::rekapTahun($this->jenis, $this->tahun, $this->cari, $this->semua);
    }

    #[Computed]
    public function kartu(): ?array
    {
        return $this->suppId ? SaldoDpSupplier::kartu($this->jenis, $this->suppId, $this->tahun) : null;
    }

    public function bolehOpname(): bool
    {
        return $this->suppId !== null && $this->tahun === (int) Carbon::now()->year
            && (bool) auth()->user()?->can(self::IZIN_OPNAME);
    }

    /* ── Opname: langkah 1 hitung selisih & konfirmasi ── */
    #[Authorize('keuangan.kartu-dp-supplier.ubah')]
    public function siapkanOpname(): void
    {
        if (!$this->bolehOpname()) {
            $this->dispatch('toast', type: 'error', message: 'Opname hanya untuk tahun berjalan (' . Carbon::now()->year . ') dan bagi yang memiliki hak opname.');
            return;
        }
        $this->validate([
            'saldoSebenarnya' => 'required|integer',
            'alasan' => 'required|string|min:5|max:200',
        ], [
            'saldoSebenarnya.required' => 'Saldo DP sebenarnya wajib diisi (boleh 0).',
            'saldoSebenarnya.integer' => 'Saldo DP sebenarnya harus angka.',
            'alasan.required' => 'Alasan opname wajib diisi.',
            'alasan.min' => 'Alasan minimal 5 karakter.',
            'alasan.max' => 'Alasan maksimal 200 karakter.',
        ]);

        $sistem = SaldoDpSupplier::saldo($this->jenis, $this->suppId);
        $selisih = (int) $this->saldoSebenarnya - $sistem;
        if ($selisih === 0) {
            $this->dispatch('toast', type: 'info', message: 'Saldo sebenarnya sama dengan saldo sistem — tidak ada selisih untuk dicatat.');
            return;
        }
        $this->pratinjau = ['sistem' => $sistem, 'fisik' => (int) $this->saldoSebenarnya, 'selisih' => $selisih];
    }

    public function batalOpname(): void
    {
        $this->pratinjau = [];
    }

    /* ── Opname: langkah 2 tulis (saldo dihitung ulang setelah supplier dikunci) ── */
    #[Authorize('keuangan.kartu-dp-supplier.ubah')]
    public function simpanOpname(): void
    {
        $this->pratinjau = [];
        if (!$this->bolehOpname() || $this->saldoSebenarnya === null || blank($this->alasan)) {
            $this->dispatch('toast', type: 'error', message: 'Data opname belum lengkap / bukan tahun berjalan / Anda tidak berwenang.');
            return;
        }

        $userCode = auth()->user()?->myuser_code;
        $tabel = SaldoDpSupplier::tabel($this->jenis, 'opname');
        $seq = SaldoDpSupplier::tabel($this->jenis, 'seq');

        try {
            $hasil = DB::transaction(function () use ($userCode, $tabel, $seq) {
                DB::table('skmst_suppliers')->where('supp_id', $this->suppId)->lockForUpdate()->first(['supp_id']);

                $sistem = SaldoDpSupplier::saldo($this->jenis, $this->suppId);
                $fisik = (int) $this->saldoSebenarnya;
                $selisih = $fisik - $sistem;
                if ($selisih === 0) {
                    throw new \RuntimeException('Saldo sebenarnya sama dengan saldo sistem — tidak ada selisih untuk dicatat.');
                }

                $soNo = (int) DB::selectOne("SELECT {$seq}.nextval AS val FROM dual")->val;
                DB::table($tabel)->insert([
                    'so_no' => $soNo,
                    'supp_id' => $this->suppId,
                    'so_date' => DB::raw('SYSDATE'),
                    'saldo_sistem' => $sistem,
                    'saldo_fisik' => $fisik,
                    'so_d' => max($selisih, 0),
                    'so_k' => max(-$selisih, 0),
                    'so_desc' => mb_substr(trim((string) $this->alasan), 0, 200),
                    'user_code' => $userCode,
                ]);

                return ['no' => $soNo, 'sistem' => $sistem, 'fisik' => $fisik, 'selisih' => $selisih];
            });
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
            return;
        } catch (QueryException $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal menyimpan opname: ' . $e->getMessage());
            return;
        }

        Log::info('Opname saldo DP supplier', $hasil + ['jenis' => $this->jenis, 'supp_id' => $this->suppId, 'user' => $userCode ?? auth()->id()]);

        $this->reset(['saldoSebenarnya', 'alasan']);
        unset($this->daftar, $this->kartu);
        $this->dispatch('toast', type: 'success', message: 'Opname tercatat: saldo DP Rp ' . number_format($hasil['sistem'], 0, ',', '.')
            . ' → Rp ' . number_format($hasil['fisik'], 0, ',', '.') . ' (selisih ' . ($hasil['selisih'] > 0 ? '+' : '−') . 'Rp ' . number_format(abs($hasil['selisih']), 0, ',', '.') . ').');
    }
};
?>

<div>
    <x-page-title title="Kartu DP Supplier"
        subtitle="Saldo uang muka per supplier — saldo awal, setor, pemakaian, opname, saldo berjalan (pola kartu stok)" />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-surface-soft dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 gap-3 px-6 pt-2 pb-6">

            {{-- TOOLBAR --}}
            <div class="flex flex-wrap items-end gap-4 p-4 border shadow-sm bg-canvas border-hairline rounded-2xl dark:bg-gray-900 dark:border-gray-700">
                <div class="w-28 shrink-0">
                    <x-input-label value="Tahun" />
                    <x-select-input wire:model.live="tahun" class="mt-1">
                        @for ($th = (int) now()->year; $th >= 2020; $th--)
                            <option value="{{ $th }}">{{ $th }}</option>
                        @endfor
                    </x-select-input>
                </div>
                <div>
                    <x-input-label value="Jenis" />
                    <x-tabs variant="pill" class="mt-1">
                        <x-tab :active="$jenis === 'pbf'" wire:click="$set('jenis', 'pbf')">PBF (Obat)</x-tab>
                        <x-tab :active="$jenis === 'non-medis'" wire:click="$set('jenis', 'non-medis')">Non-Medis</x-tab>
                    </x-tabs>
                </div>
                <div class="w-56 shrink-0">
                    <x-input-label value="Cari supplier" />
                    <x-text-input type="text" wire:model.live.debounce.400ms="cari" placeholder="Nama / kode..." class="mt-1 text-sm" />
                </div>
                <div class="pb-1.5">
                    <x-toggle wire:model.live="semua" :trueValue="true" :falseValue="false" label="Tampilkan saldo 0" class="whitespace-nowrap" />
                </div>
            </div>

            {{-- PANDUAN (biru-info, bisa dibuka-tutup, awalnya tertutup) --}}
            <div x-data="{ open: false }"
                class="overflow-hidden border shrink-0 rounded-2xl bg-blue-50 border-blue-200 dark:bg-blue-900/20 dark:border-blue-700">
                <button type="button" @click="open = !open"
                    class="flex items-center justify-between w-full px-3 py-2 text-sm font-semibold text-blue-900 transition-colors hover:bg-blue-100 dark:text-blue-200 dark:hover:bg-blue-900/30">
                    <span class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        Cara Pakai — Kartu DP Supplier
                    </span>
                    <svg class="w-4 h-4 text-blue-600 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>
                <div x-show="open" x-collapse class="px-3 pb-3 text-xs text-blue-900 dark:text-blue-200">
                    <ul class="ml-4 space-y-1 list-disc">
                        <li>Pilih tahun dan jenis (PBF obat / Non-Medis), lalu klik supplier di daftar kiri. Kartu di kanan menampilkan saldo awal 1 Januari, setiap setoran (masuk), pemakaian untuk melunasi nota (keluar), dan opname, lengkap dengan saldo berjalan.</li>
                        <li>Setoran DP dicatat di menu <strong>Topup Supplier PBF / Non-Medis</strong>; pemakaiannya di menu <strong>Pembayaran Hutang</strong>. Layar ini hanya untuk melihat dan mencocokkan.</li>
                        <li><strong>Opname</strong> dipakai bila saldo DP di sistem tidak sama dengan catatan supplier: isi saldo yang sebenarnya dan alasannya, periksa selisihnya, lalu simpan. Selisih dicatat sebagai baris Opname hari ini.</li>
                        <li>Opname <strong>tidak mengubah kas atau laporan keuangan</strong>, hanya saldo DP supplier. Hanya bisa untuk tahun berjalan dan tidak bisa dihapus — bila salah, betulkan dengan opname berikutnya.</li>
                    </ul>
                </div>
            </div>

            <div class="grid flex-1 min-h-0 grid-cols-1 gap-4 lg:grid-cols-12">

                {{-- KIRI: daftar supplier --}}
                {{-- Judul di luar bingkai — bingkai hanya berisi tabel (standar) --}}
                <div class="flex flex-col min-h-0 gap-2 lg:col-span-3">
                    @php $daftar = $this->daftar; @endphp
                    <div class="px-1 text-sm font-semibold tracking-wide uppercase text-muted dark:text-gray-300">
                        Supplier {{ $tahun }} <span class="font-normal normal-case">({{ count($daftar) }})</span>
                    </div>
                    <div class="flex-1 min-h-0 overflow-auto border shadow-sm bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                        <table class="ds-table">
                            <thead class="sticky top-0 z-10">
                                <tr>
                                    <th>Supplier</th>
                                    <th class="text-right">Awal</th>
                                    <th class="text-right">Akhir</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($daftar as $row)
                                    <tr wire:key="kartu-dp-supp-{{ $row['suppId'] }}" wire:click="pilihSupplier(@js($row['suppId']))"
                                        class="cursor-pointer {{ $suppId === $row['suppId'] ? 'bg-brand-green/10 dark:bg-brand-lime/10' : '' }}">
                                        <td>
                                            <div class="text-ink dark:text-gray-100">{{ $row['nama'] }}</div>
                                            <div class="font-mono text-xs text-muted dark:text-gray-400">{{ $row['suppId'] }} · {{ $row['terakhir'] ?? '-' }}</div>
                                        </td>
                                        <td class="font-mono text-right whitespace-nowrap">{{ number_format($row['awal'], 0, ',', '.') }}</td>
                                        <td class="font-mono font-semibold text-right whitespace-nowrap {{ $row['akhir'] < 0 ? 'text-rose-700 dark:text-rose-300' : 'text-brand-green dark:text-brand-lime' }}">{{ number_format($row['akhir'], 0, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="py-12 text-center text-muted dark:text-gray-400">Tidak ada supplier dengan saldo / transaksi DP di {{ $tahun }}.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- KANAN: kartu --}}
                <div class="flex flex-col min-h-0 gap-3 lg:col-span-9">
                    @if (!$suppId)
                        <div class="flex items-center justify-center flex-1 px-6 py-16 text-sm text-center border border-dashed rounded-2xl text-muted border-hairline bg-canvas dark:bg-gray-900 dark:border-gray-700 dark:text-gray-400">
                            Pilih supplier di kiri untuk melihat kartu DP-nya.
                        </div>
                    @else
                        @php $k = $this->kartu; @endphp
                        <div class="grid flex-1 min-h-0 grid-cols-1 gap-3 lg:grid-cols-12">

                            {{-- Riwayat mutasi --}}
                            <div class="flex flex-col min-h-0 gap-2 lg:col-span-8">
                                <div class="flex items-center justify-between gap-2 px-1">
                                    <div>
                                        <div class="font-semibold text-ink dark:text-gray-100">{{ $suppName }}</div>
                                        <div class="font-mono text-xs text-muted dark:text-gray-400">{{ $suppId }} · {{ $jenis === 'pbf' ? 'PBF' : 'Non-Medis' }} · {{ $tahun }}</div>
                                    </div>
                                    <x-secondary-button type="button" wire:click="tutupSupplier"><x-ikon nama="batal" /> Tutup</x-secondary-button>
                                </div>
                                <div class="flex-1 min-h-0 overflow-auto border shadow-sm bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                                    {{-- Pola Kartu Stock: tanggal + jenis + keterangan satu kolom → Masuk/Keluar/Saldo tanpa gulir samping.
                                         Warna angka di span: .ds-table td menimpa warna utilitas di td. --}}
                                    <table class="ds-table ds-table-rapat">
                                        <thead class="sticky top-0 z-10">
                                            <tr>
                                                <th>Transaksi</th>
                                                <th class="text-right">Masuk</th>
                                                <th class="text-right">Keluar</th>
                                                <th class="text-right">Saldo</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr class="bg-surface-soft/60 dark:bg-gray-800/40">
                                                <td>
                                                    <div class="font-mono text-xs text-muted dark:text-gray-400">01/01/{{ $tahun }}</div>
                                                    <x-badge variant="gray">Saldo Awal</x-badge>
                                                </td>
                                                <td></td><td></td>
                                                <td class="font-mono font-semibold text-right whitespace-nowrap">{{ number_format($k['awal'], 0, ',', '.') }}</td>
                                            </tr>
                                            @foreach ($k['mutasi'] as $m)
                                                <tr wire:key="kartu-dp-{{ $m['jenis'] }}-{{ $m['no'] }}">
                                                    <td>
                                                        <div class="flex flex-wrap items-center gap-2">
                                                            <span class="font-mono text-xs text-muted dark:text-gray-400">{{ $m['tgl'] }}</span>
                                                            @if ($m['jenis'] === 'setor')
                                                                <x-badge variant="success">Setor DP</x-badge>
                                                            @elseif ($m['jenis'] === 'pakai')
                                                                <x-badge variant="warning">Dipakai</x-badge>
                                                            @else
                                                                <x-badge variant="purple">Opname</x-badge>
                                                            @endif
                                                        </div>
                                                        <div class="mt-0.5">{{ $m['ket'] }}</div>
                                                        <div class="text-xs text-muted dark:text-gray-400">No {{ $m['no'] }} · {{ $m['info'] }}</div>
                                                    </td>
                                                    <td class="font-mono text-right whitespace-nowrap"><span class="text-emerald-700 dark:text-emerald-400">{{ $m['masuk'] ? number_format($m['masuk'], 0, ',', '.') : '' }}</span></td>
                                                    <td class="font-mono text-right whitespace-nowrap"><span class="text-rose-700 dark:text-rose-300">{{ $m['keluar'] ? number_format($m['keluar'], 0, ',', '.') : '' }}</span></td>
                                                    <td class="font-mono text-right whitespace-nowrap"><span class="{{ $m['saldo'] < 0 ? 'text-rose-700 dark:text-rose-300' : '' }}">{{ number_format($m['saldo'], 0, ',', '.') }}</span></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            {{-- Ringkasan + Opname --}}
                            <div class="flex flex-col min-h-0 gap-3 overflow-y-auto lg:col-span-4">
                                <div class="p-4 space-y-1.5 text-sm border shadow-sm bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                                    <div class="flex justify-between gap-3"><span class="text-muted dark:text-gray-400">Saldo awal {{ $tahun }}</span><span class="font-mono">{{ number_format($k['awal'], 0, ',', '.') }}</span></div>
                                    <div class="flex justify-between gap-3"><span class="text-muted dark:text-gray-400">Masuk</span><span class="font-mono text-emerald-700 dark:text-emerald-400">{{ number_format($k['masuk'], 0, ',', '.') }}</span></div>
                                    <div class="flex justify-between gap-3"><span class="text-muted dark:text-gray-400">Keluar</span><span class="font-mono text-rose-700 dark:text-rose-300">{{ number_format($k['keluar'], 0, ',', '.') }}</span></div>
                                    <div class="flex justify-between gap-3 pt-1.5 border-t border-hairline dark:border-gray-700">
                                        <span class="font-semibold text-ink dark:text-gray-100">Saldo akhir{{ $tahun === (int) now()->year ? ' (s.d. hari ini)' : '' }}</span>
                                        <span class="font-mono font-bold {{ $k['akhir'] < 0 ? 'text-rose-700 dark:text-rose-300' : 'text-brand-green dark:text-brand-lime' }}">{{ number_format($k['akhir'], 0, ',', '.') }}</span>
                                    </div>
                                </div>

                                <div class="p-4 space-y-3 border shadow-sm bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                                    <div>
                                        <div class="text-sm font-semibold tracking-wide uppercase text-muted dark:text-gray-300">Opname Saldo DP</div>
                                        <p class="mt-0.5 text-xs text-muted dark:text-gray-400">Isi saldo DP sebenarnya (menurut kartu / rekening koran supplier). Selisihnya dicatat sebagai baris Opname hari ini. Kas &amp; laporan keuangan tidak berubah.</p>
                                    </div>
                                    @if ($this->bolehOpname())
                                        <div>
                                            <x-input-label value="Saldo DP Sebenarnya (Rp)" :required="true" />
                                            <div class="mt-1"><x-text-input-number wire:model="saldoSebenarnya" :error="$errors->has('saldoSebenarnya')" /></div>
                                            <x-input-error :messages="$errors->get('saldoSebenarnya')" class="mt-1" />
                                        </div>
                                        <div>
                                            <x-input-label value="Alasan" :required="true" />
                                            <x-text-input type="text" wire:model="alasan" maxlength="200" class="w-full mt-1"
                                                placeholder="Mis. cocokkan kartu DP supplier per 30/11/2026" :error="$errors->has('alasan')" />
                                            <x-input-error :messages="$errors->get('alasan')" class="mt-1" />
                                        </div>
                                        <x-primary-button type="button" wire:click="siapkanOpname" class="justify-center w-full h-11"
                                            wire:loading.attr="disabled" wire:target="siapkanOpname">
                                            <span wire:loading.remove wire:target="siapkanOpname" class="inline-flex items-center gap-2"><x-ikon nama="proses" /> Hitung Selisih &amp; Opname</span>
                                            <span wire:loading wire:target="siapkanOpname"><x-loading /> Memeriksa...</span>
                                        </x-primary-button>
                                    @else
                                        <p class="px-3 py-2 text-xs border rounded-lg text-amber-800 bg-amber-50 border-amber-200 dark:text-amber-200 dark:bg-amber-900/20 dark:border-amber-700">
                                            Data terkunci. Opname hanya untuk tahun berjalan ({{ now()->year }}) dan bagi yang diberi hak opname.
                                        </p>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- KONFIRMASI OPNAME --}}
    @if (!empty($pratinjau))
        <div class="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-gray-900/50" x-data x-init="$nextTick(() => $refs.btnYaOpname?.focus())">
            <div class="w-full max-w-md overflow-hidden border shadow-xl bg-canvas rounded-2xl border-hairline dark:bg-gray-900 dark:border-gray-700">
                <x-modul-dokumen.header judul="Konfirmasi Opname Saldo DP" tutup="batalOpname"
                    ikon="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4">
                    Selisih dicatat sebagai baris opname hari ini. Kas &amp; laporan keuangan tidak berubah.
                </x-modul-dokumen.header>
                <dl class="px-5 py-4 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-muted dark:text-gray-400">Supplier</dt><dd class="font-medium text-right text-ink dark:text-gray-100">{{ $suppName }} ({{ $jenis === 'pbf' ? 'PBF' : 'Non-Medis' }})</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted dark:text-gray-400">Saldo sistem</dt><dd class="font-mono text-ink dark:text-gray-100">Rp {{ number_format($pratinjau['sistem'], 0, ',', '.') }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted dark:text-gray-400">Saldo sebenarnya</dt><dd class="font-mono text-ink dark:text-gray-100">Rp {{ number_format($pratinjau['fisik'], 0, ',', '.') }}</dd></div>
                    <div class="flex justify-between gap-3 pt-2 border-t border-hairline dark:border-gray-700">
                        <dt class="text-muted dark:text-gray-400">Selisih dicatat</dt>
                        <dd class="font-mono font-semibold {{ $pratinjau['selisih'] > 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-700 dark:text-rose-300' }}">{{ $pratinjau['selisih'] > 0 ? '+' : '−' }}Rp {{ number_format(abs($pratinjau['selisih']), 0, ',', '.') }}</dd>
                    </div>
                    <div class="flex justify-between gap-3"><dt class="text-muted dark:text-gray-400">Alasan</dt><dd class="text-right text-ink dark:text-gray-100">{{ $alasan }}</dd></div>
                </dl>
                <div class="flex justify-end gap-2 px-5 py-4 border-t border-hairline bg-surface-soft dark:bg-gray-800/50 dark:border-gray-700">
                    <x-secondary-button type="button" wire:click="batalOpname"><x-ikon nama="batal" /> Batal</x-secondary-button>
                    @can('keuangan.kartu-dp-supplier.ubah')
                        <x-primary-button type="button" wire:click="simpanOpname" x-ref="btnYaOpname" wire:loading.attr="disabled" wire:target="simpanOpname">
                            <span wire:loading.remove wire:target="simpanOpname" class="inline-flex items-center gap-2"><x-ikon nama="simpan" /> Ya, catat opname</span>
                            <span wire:loading wire:target="simpanOpname"><x-loading /> Menyimpan...</span>
                        </x-primary-button>
                    @endcan
                </div>
            </div>
        </div>
    @endif
</div>
