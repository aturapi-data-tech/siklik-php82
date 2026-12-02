<?php

/**
 * Topup Supplier Non-Medis (ATK, alat tulis, dll) — setor uang muka (DP) ke supplier.
 *
 * Port sirus-php82 keuangan/topup-supplier-non-medis ke skema siklik (DDL database/sql/2026_12_02_dp_supplier.sql):
 *   - INSERT 1x SKTXN_CASHOUTHDRTOPUPNONS (saldo titipan, tidak terikat nota), nomor dari CASHOUTNON_SEQ
 *   - Jurnal "BAYAR DIMUKA NON MEDIS" (JurnalCabang): kas cara bayar berkurang, uang muka (1153) bertambah
 *
 * Beda dengan sirus: kas sumber = cara bayar (CB_ID) + KASIR_ID dari profil user (pola Pembayaran
 * Hutang Non-Medis siklik); kas keluar siklik tidak bershift; tidak ada saldo awal DP dari Forms; supplier
 * siklik tidak dibedakan medis/non-medis.
 *
 * Saldo DP = App\Support\Keuangan\SaldoDpSupplier (satu rumus untuk semua layar):
 *   setor − terpakai + Σ opname. Pemakaian DP ada di menu Pembayaran Hutang Non-Medis (DP dipakai sendirian,
 *   tak dicampur tunai). Hapus salah setor ditolak bila saldo DP jadi minus (DP sudah terpakai).
 *
 * Opname saldo DP ada di menu Kartu DP Supplier (keuangan/kartu-dp-supplier, hak di Role Control);
 * di sini barisnya hanya tampil di riwayat & rekap.
 */

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\QueryException;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;
use App\Support\Keuangan\SaldoDpSupplier;

new class extends Component {
    use WithRenderVersioningTrait;

    private const JENIS = SaldoDpSupplier::JENIS_NON_MEDIS;
    /** Hapus salah setor — kolom Hapus halaman ini di Role Control. */
    private const IZIN_HAPUS_SETOR = 'keuangan.topup-supplier-non-medis.hapus';

    /** Naik tiap setoran tersimpan → input nominal dipasang ulang (kosong). */
    public int $formKe = 0;

    public ?string $suppId   = null;
    public ?array  $supplier = null;
    public ?string $cbId     = null;

    public ?string $tanggal    = null;
    public ?string $keterangan = null;
    public ?int    $nominal    = null;
    /** Ringkasan untuk dialog konfirmasi — kosong = dialog tertutup. Hanya tampilan. */
    public array   $pratinjau  = [];

    /* ── Rekap saldo DP semua supplier (tampil selama belum ada supplier dipilih) ── */
    public string  $cariRekap  = '';
    /** false = hanya supplier yang saldonya masih ada / bertransaksi; true = semua supplier. */
    public bool    $rekapSemua = false;
    /** Tahun rekap (pola saldo kas): saldo awal 1 Jan → mutasi tahun itu → saldo akhir. */
    public int     $tahunRekap = 0;

    public array $renderVersions = [];

    public function mount(): void
    {
        $this->registerAreas(['form']);
        $this->setTanggalSekarang();
        $this->tahunRekap = (int) now()->year;
    }

    /* ── LOV Listeners ── */
    #[On('lov.selected.topup-non-medis-supplier')]
    public function onSupplierSelected(string $target, ?array $payload): void
    {
        $this->suppId   = $payload['supp_id'] ?? null;
        $this->supplier = $payload;
        $this->resetErrorBag('suppId');
        unset($this->riwayat, $this->ringkasan, $this->rekapSaldo);
    }

    #[On('lov.selected.topup-non-medis-cb')]
    public function onCbSelected(string $target, ?array $payload): void
    {
        $this->cbId = $payload['cb_id'] ?? null;
        $this->resetErrorBag('cbId');
    }

    public function clearSupplier(): void
    {
        $this->reset(['suppId', 'supplier', 'cbId', 'nominal', 'keterangan', 'pratinjau']);
        $this->setTanggalSekarang();
        $this->resetValidation();
        $this->incrementVersion('form');
        unset($this->riwayat, $this->ringkasan, $this->rekapSaldo);
    }

    public function setTanggalSekarang(): void
    {
        $this->tanggal = Carbon::now()->format('d/m/Y H:i:s');
    }

    /** Klik baris rekap → supplier itu dibuka (sama dengan memilih lewat LOV). */
    public function pilihDariRekap(string $suppId): void
    {
        $row = DB::table('skmst_suppliers')->where('supp_id', $suppId)
            ->first(['supp_id', 'supp_name', 'supp_phone1', 'supp_address']);
        if (!$row) {
            $this->dispatch('toast', type: 'error', message: 'Supplier tidak ditemukan.');
            return;
        }
        $this->onSupplierSelected('rekap', [
            'supp_id'   => (string) $row->supp_id,
            'supp_name' => (string) ($row->supp_name ?? ''),
            'phone'     => (string) ($row->supp_phone1 ?? ''),
            'address'   => (string) ($row->supp_address ?? ''),
        ]);
    }

    /* ── Data ── */

    /** Saldo DP semua supplier per tahun — SaldoDpSupplier::rekapTahun, transaksi terakhir di atas. */
    #[Computed]
    public function rekapSaldo(): array
    {
        if ($this->suppId) {
            return [];
        }

        $this->tahunRekap = max(2020, min((int) $this->tahunRekap, (int) now()->year));

        return SaldoDpSupplier::rekapTahun(self::JENIS, $this->tahunRekap, $this->cariRekap, $this->rekapSemua);
    }

    #[Computed]
    public function ringkasan(): array
    {
        if (!$this->suppId) {
            return ['setor' => 0, 'pakai' => 0, 'opname' => 0, 'saldo' => 0];
        }

        return SaldoDpSupplier::rincian(self::JENIS, $this->suppId);
    }

    /** Setor, pemakaian, & opname DP supplier ini (60 terakhir), terbaru di atas. */
    #[Computed]
    public function riwayat(): array
    {
        if (!$this->suppId) {
            return [];
        }

        $setor = DB::table(SaldoDpSupplier::tabel(self::JENIS, 'setor') . ' as t')
            ->leftJoin('skacc_carabayars as cb', 'cb.cb_id', '=', 't.cb_id')
            ->leftJoin('skmst_kasirs as k', 'k.kasir_id', '=', 't.kasir_id')
            ->where('t.supp_id', $this->suppId)
            ->orderByDesc('t.cashout_date')
            ->limit(60)
            ->get([
                't.cashout_no', 't.cashout_desc', 't.cb_id', 'cb.cb_desc', 'k.kasir_name',
                DB::raw('NVL(t.cashout_value,0) as nilai'),
                DB::raw("to_char(t.cashout_date,'dd/mm/yyyy hh24:mi:ss') as tgl"),
                DB::raw("to_char(t.cashout_date,'yyyymmddhh24miss') as urut"),
            ])
            ->map(fn ($row) => [
                'jenis' => 'setor',
                'no' => (int) $row->cashout_no,
                'tgl' => (string) $row->tgl,
                'urut' => (string) $row->urut,
                'ket' => (string) ($row->cashout_desc ?? ''),
                'kas' => (string) ($row->cb_desc ?? $row->cb_id),
                'oleh' => (string) ($row->kasir_name ?? '-'),
                'nilai' => (int) round((float) $row->nilai),
                'bolehHapus' => $this->bolehHapusSetor((string) $row->tgl),
            ]);

        $pakai = DB::table(SaldoDpSupplier::tabel(self::JENIS, 'pakai') . ' as c')
            ->leftJoin('skmst_kasirs as k', 'k.kasir_id', '=', 'c.kasir_id')
            ->where('c.supp_id', $this->suppId)
            ->whereRaw('NVL(c.cashout_value_topup,0) > 0')
            ->orderByDesc('c.cashout_date')
            ->limit(60)
            ->get([
                'c.cashout_no', 'k.kasir_name',
                DB::raw('NVL(c.cashout_value_topup,0) as nilai'),
                DB::raw("to_char(c.cashout_date,'dd/mm/yyyy hh24:mi:ss') as tgl"),
                DB::raw("to_char(c.cashout_date,'yyyymmddhh24miss') as urut"),
            ]);

        $notaPerKas = DB::table(SaldoDpSupplier::tabel(self::JENIS, 'dtl'))
            ->whereIn('cashout_no', $pakai->pluck('cashout_no')->all() ?: [-1])
            ->get(['cashout_no', 'rcv_no'])
            ->groupBy('cashout_no')
            ->map(fn ($baris) => $baris->pluck('rcv_no')->implode(', '));

        $pakai = $pakai->map(fn ($row) => [
            'jenis' => 'pakai',
            'no' => (int) $row->cashout_no,
            'tgl' => (string) $row->tgl,
            'urut' => (string) $row->urut,
            'ket' => 'Pelunasan nota ' . ($notaPerKas[$row->cashout_no] ?? '-'),
            'kas' => 'Saldo DP',
            'oleh' => (string) ($row->kasir_name ?? '-'),
            'nilai' => (int) round((float) $row->nilai),
            'bolehHapus' => false, // dihapus dari menu Pembayaran Hutang Non-Medis
        ]);

        $opname = DB::table(SaldoDpSupplier::tabel(self::JENIS, 'opname') . ' as o')
            ->leftJoin('users as u', 'u.myuser_code', '=', 'o.user_code')
            ->where('o.supp_id', $this->suppId)
            ->orderByDesc('o.so_date')
            ->limit(60)
            ->get([
                'o.so_no', 'o.so_desc', 'o.saldo_sistem', 'o.saldo_fisik', 'o.user_code', 'u.myuser_name',
                DB::raw('NVL(o.so_d,0) - NVL(o.so_k,0) as nilai'),
                DB::raw("to_char(o.so_date,'dd/mm/yyyy hh24:mi:ss') as tgl"),
                DB::raw("to_char(o.so_date,'yyyymmddhh24miss') as urut"),
            ])
            ->map(fn ($row) => [
                'jenis' => 'opname',
                'no' => (int) $row->so_no,
                'tgl' => (string) $row->tgl,
                'urut' => (string) $row->urut,
                'ket' => 'Sistem Rp ' . number_format((float) $row->saldo_sistem, 0, ',', '.')
                    . ' → sebenarnya Rp ' . number_format((float) $row->saldo_fisik, 0, ',', '.')
                    . ' · ' . $row->so_desc,
                'kas' => 'Opname',
                'oleh' => (string) ($row->myuser_name ?: ($row->user_code ?: '-')),
                'nilai' => (int) round((float) $row->nilai),
                'bolehHapus' => false, // jejak koreksi — tidak dihapus (pola opname stok)
            ]);

        return $setor->concat($pakai)->concat($opname)->sortByDesc('urut')->take(60)->values()->all();
    }

    /* ── Simpan: langkah 1 konfirmasi, langkah 2 tulis ── */

    protected function rules(): array
    {
        return [
            'suppId'  => 'required|string',
            'tanggal' => 'required|date_format:d/m/Y H:i:s',
            'cbId'    => 'required|string|exists:skacc_carabayars,cb_id',
            'nominal' => 'required|integer|min:1',
        ];
    }

    protected function messages(): array
    {
        return [
            'suppId.required'     => 'Supplier wajib dipilih.',
            'tanggal.required'    => 'Tanggal wajib diisi.',
            'tanggal.date_format' => 'Format tanggal harus dd/mm/yyyy hh:mm:ss.',
            'cbId.required'       => 'Cara bayar wajib dipilih.',
            'cbId.exists'         => 'Cara bayar tidak valid.',
            'nominal.required'    => 'Nominal wajib diisi.',
            'nominal.min'         => 'Nominal minimal Rp 1.',
        ];
    }

    #[Authorize('keuangan.topup-supplier-non-medis.tambah')]
    public function siapkanKonfirmasi(): void
    {
        $this->validate();

        $this->pratinjau = [
            'nominal' => (int) $this->nominal,
            'cbDesc' => (string) (DB::table('skacc_carabayars')->where('cb_id', $this->cbId)->value('cb_desc') ?? $this->cbId),
            'saldoSesudah' => $this->ringkasan['saldo'] + (int) $this->nominal,
        ];
    }

    public function batalKonfirmasi(): void
    {
        $this->pratinjau = [];
    }

    #[Authorize('keuangan.topup-supplier-non-medis.tambah')]
    public function simpan(): void
    {
        $this->validate();
        $this->pratinjau = [];

        // Resolve kasir_id dari USERS.kasir_id (pola Pembayaran Hutang Non-Medis)
        $kasirId = auth()->user()->kasir_id ?? null;
        if ($kasirId) {
            $valid = DB::table('skmst_kasirs')
                ->where('kasir_id', $kasirId)
                ->where('active_status', '1')
                ->exists();
            if (!$valid) $kasirId = null;
        }
        if (!$kasirId) {
            $this->dispatch('toast', type: 'error',
                message: 'Profil kasir Anda belum di-mapping (kasir_id). Hubungi admin via User Control.');
            return;
        }

        $tanggalDb = "to_date('{$this->tanggal}','dd/mm/yyyy hh24:mi:ss')";
        // cashout_desc VARCHAR2(100)
        $desc = mb_substr('Topup Atas Nama "' . ($this->supplier['supp_name'] ?? '-') . '"'
            . (!empty($this->keterangan) ? ' - ' . $this->keterangan : ''), 0, 100);

        try {
            DB::transaction(function () use ($kasirId, $tanggalDb, $desc) {
                $seq = SaldoDpSupplier::tabel(self::JENIS, 'seqKas');
                $cashoutNo = (int) DB::selectOne("SELECT {$seq}.nextval AS val FROM dual")->val;

                DB::table(SaldoDpSupplier::tabel(self::JENIS, 'setor'))->insert([
                    'cashout_no'    => $cashoutNo,
                    'cashout_date'  => DB::raw($tanggalDb),
                    'cashout_desc'  => $desc,
                    'cashout_value' => (int) $this->nominal,
                    'kasir_id'      => $kasirId,
                    'supp_id'       => $this->suppId,
                    'cb_id'         => $this->cbId,
                ]);
            });

            $this->dispatch('toast', type: 'success',
                message: 'Topup Rp ' . number_format($this->nominal) . ' tersimpan untuk ' . ($this->supplier['supp_name'] ?? '-') . '.');
            // supplier + cara bayar tetap (user mungkin mau topup lagi)
            $this->reset(['nominal', 'keterangan']);
            $this->formKe++; // pasang ulang input nominal — tampilan angkanya tak ikut reset dari server
            $this->setTanggalSekarang();
            unset($this->riwayat, $this->ringkasan, $this->rekapSaldo);
        } catch (QueryException $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal: ' . $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal simpan topup: ' . $e->getMessage());
        }
    }

    /* ── Hapus salah setor ── */

    protected function bolehHapusSetor(string $tanggal): bool
    {
        if (!auth()->user()?->can(self::IZIN_HAPUS_SETOR)) {
            return false;
        }
        try {
            return Carbon::createFromFormat('d/m/Y H:i:s', $tanggal)->year === (int) now()->year;
        } catch (\Throwable) {
            return false;
        }
    }

    #[Authorize('keuangan.topup-supplier-non-medis.hapus')]
    public function hapusSetor(int $cashoutNo): void
    {
        $tabelSetor = SaldoDpSupplier::tabel(self::JENIS, 'setor');

        try {
            $hasil = DB::transaction(function () use ($cashoutNo, $tabelSetor) {
                // Kunci supplier: cegah DP dipakai bersamaan di Pembayaran Hutang saat setoran dicabut.
                DB::table('skmst_suppliers')->where('supp_id', $this->suppId)->lockForUpdate()->first(['supp_id']);

                $setor = DB::table($tabelSetor)->where('cashout_no', $cashoutNo)->lockForUpdate()->first([
                    'cashout_no', 'supp_id', 'cb_id', 'kasir_id',
                    DB::raw('NVL(cashout_value,0) as nilai'),
                    DB::raw("to_char(cashout_date,'dd/mm/yyyy hh24:mi:ss') as tgl"),
                ]);
                if (!$setor || (string) $setor->supp_id !== (string) $this->suppId) {
                    throw new \RuntimeException('Data setoran tidak ditemukan.');
                }
                if (!$this->bolehHapusSetor((string) $setor->tgl)) {
                    throw new \RuntimeException('Setoran ini tidak boleh dihapus (beda tahun atau Anda tidak berwenang).');
                }

                $nilai = (int) round((float) $setor->nilai);
                $saldo = SaldoDpSupplier::saldo(self::JENIS, $this->suppId);
                if ($saldo - $nilai < 0) {
                    throw new \RuntimeException('Tidak bisa dihapus — saldo DP tinggal Rp ' . number_format($saldo)
                        . ', sebagian setoran ini sudah dipakai melunasi hutang. Hapus dulu pelunasannya di menu Pembayaran Hutang Non-Medis.');
                }

                DB::table($tabelSetor)->where('cashout_no', $cashoutNo)->delete();

                return ['nilai' => $nilai, 'setor' => $setor];
            });
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
            return;
        } catch (QueryException $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal menghapus setoran: ' . $e->getMessage());
            return;
        }

        Log::info('Hapus setoran DP supplier Non-Medis (salah setor)', [
            'cashout_no' => $cashoutNo,
            'supp_id' => $this->suppId,
            'nilai' => $hasil['nilai'],
            'tanggal' => $hasil['setor']->tgl,
            'cb_id' => $hasil['setor']->cb_id,
            'kasir_id' => $hasil['setor']->kasir_id,
            'user' => auth()->user()?->myuser_code ?? auth()->id(),
        ]);

        unset($this->riwayat, $this->ringkasan, $this->rekapSaldo);
        $this->dispatch('toast', type: 'success', message: 'Setoran DP Rp ' . number_format($hasil['nilai'])
            . ' dihapus. Saldo kas pada tanggal setor tersebut ikut berubah.');
    }
};
?>

<div>
    <x-page-title
        title="Topup Supplier Non-Medis"
        subtitle="Setor DP/uang muka ke supplier non-medis — saldonya dipakai melunasi hutang di menu Pembayaran Hutang Non-Medis" />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-surface-soft dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-2 pb-6">
            <div class="flex flex-col flex-1 min-h-0 gap-4 mt-2 lg:flex-row">

                {{-- KOLOM KIRI — supplier, saldo DP, form setor --}}
                <div class="flex flex-col gap-5 p-5 overflow-y-auto border shadow-sm shrink-0 lg:w-96 bg-canvas border-hairline rounded-2xl dark:bg-gray-900 dark:border-gray-700"
                    wire:key="{{ $this->renderKey('form', [$suppId]) }}">

                    {{-- PANDUAN (biru-info, bisa dibuka-tutup, awalnya tertutup) --}}
                    <div x-data="{ open: false }"
                        class="overflow-hidden border shrink-0 rounded-2xl bg-blue-50 border-blue-200 dark:bg-blue-900/20 dark:border-blue-700">
                        <button type="button" @click="open = !open"
                            class="flex items-center justify-between w-full px-3 py-2 text-sm font-semibold text-blue-900 transition-colors hover:bg-blue-100 dark:text-blue-200 dark:hover:bg-blue-900/30">
                            <span class="flex items-center gap-2">
                                <svg class="w-4 h-4 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                Cara Pakai — Topup (Uang Muka) Supplier
                            </span>
                            <svg class="w-4 h-4 text-blue-600 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>
                        <div x-show="open" x-collapse class="px-3 pb-3 text-xs text-blue-900 dark:text-blue-200">
                            <ul class="ml-4 space-y-1 list-disc">
                                <li>Pakai layar ini bila klinik membayar <strong>uang muka (DP)</strong> ke supplier barang non-medis (ATK, alat kebersihan, dll) sebelum barangnya datang. Uangnya keluar dari kas yang dipilih, dan <strong>Saldo DP</strong> supplier bertambah.</li>
                                <li>Langkahnya: cari supplier → isi tanggal, cara bayar (kas asal uang), dan nominal → <strong>Simpan Setoran</strong> → periksa ringkasan → <strong>Ya, simpan</strong>.</li>
                                <li>Saldo DP nanti dipakai untuk melunasi nota di menu <strong>Pembayaran Hutang Non-Medis</strong> dengan memilih Sumber Dana: Saldo DP.</li>
                                <li>Sebelum memilih supplier, bagian kanan menampilkan <strong>Rekap Saldo DP</strong> per tahun: saldo awal 1 Januari, disetor, terpakai, opname, dan saldo akhir. Klik salah satu baris untuk membuka supplier tersebut.</li>
                                <li>Saldo DP = semua setoran − yang sudah terpakai ± opname. Riwayat di kanan menampilkan setoran (+), pemakaian (−), dan opname.</li>
                                <li>Bila saldo DP tidak cocok dengan catatan supplier, betulkan lewat menu <strong>Kartu DP Supplier</strong> → Opname (khusus petugas yang diberi hak).</li>
                                <li><strong>Salah setor?</strong> Tekan tombol hapus pada barisnya (hanya tahun ini dan bagi yang diberi hak). Bila DP-nya sudah terpakai, hapus dulu pelunasannya di menu Pembayaran Hutang Non-Medis.</li>
                            </ul>
                        </div>
                    </div>

                    <div>
                        @if ($suppId)
                            <div class="flex items-start justify-between gap-2">
                                <x-input-label value="Supplier" />
                                <x-secondary-button type="button" wire:click="clearSupplier"
                                    title="Ganti supplier / mulai transaksi baru"><x-ikon nama="ubah" /> Ganti</x-secondary-button>
                            </div>
                            <div class="px-4 py-3 mt-2 border rounded-xl border-hairline bg-surface-soft dark:bg-gray-800 dark:border-gray-700">
                                <div class="font-semibold text-ink dark:text-gray-100">{{ $supplier['supp_name'] ?? '-' }}</div>
                                <div class="font-mono text-xs text-muted dark:text-gray-400">Kode {{ $suppId }}</div>
                                @if (filled($supplier['phone'] ?? null))
                                    <div class="text-xs text-muted dark:text-gray-400">Telp {{ $supplier['phone'] }}</div>
                                @endif
                            </div>
                        @else
                            <livewire:lov.supplier.lov-supplier
                                target="topup-non-medis-supplier"
                                label="Cari Supplier"
                                placeholder="Ketik kode / nama / telp supplier..."
                                wire:key="lov-supplier-topup-non-medis" />
                        @endif
                    </div>

                    @if ($suppId)
                        <div class="pt-4 space-y-4 border-t border-hairline dark:border-gray-700">
                            <div class="text-sm font-semibold tracking-wide uppercase text-muted dark:text-gray-300">Setor DP</div>

                            <div>
                                <x-input-label value="Tanggal" :required="true" />
                                <div class="flex items-center gap-2 mt-1">
                                    <x-text-input type="text" wire:model="tanggal"
                                        placeholder="dd/mm/yyyy hh:mm:ss" class="w-full text-sm" :error="$errors->has('tanggal')" />
                                    <x-now-button wire:click.prevent="setTanggalSekarang" />
                                </div>
                                <x-input-error :messages="$errors->get('tanggal')" class="mt-1" />
                            </div>

                            {{-- Cara Bayar & Nominal bertumpuk — kolom kiri sempit, nama cara bayar tak terpotong --}}
                            <div class="grid items-start grid-cols-1 gap-4">
                                <div>
                                    <livewire:lov.cara-bayar.lov-cara-bayar
                                        target="topup-non-medis-cb"
                                        label="Cara Bayar (sumber dana)"
                                        :required="true"
                                        placeholder="Cari cara bayar..."
                                        :initialCbId="$cbId"
                                        wire:key="lov-cb-topup-non-medis-{{ $suppId }}-{{ $renderVersions['form'] ?? 0 }}" />
                                    <x-input-error :messages="$errors->get('cbId')" class="mt-1" />
                                </div>

                                <div>
                                    <x-input-label value="Nominal Setor (Rp)" :required="true" />
                                    <div class="mt-1">
                                        <x-text-input-number wire:model="nominal" :error="$errors->has('nominal')" wire:key="nominal-setor-{{ $formKe }}" />
                                    </div>
                                    <x-input-error :messages="$errors->get('nominal')" class="mt-1" />
                                </div>
                            </div>

                            <div>
                                <x-input-label value="Keterangan (opsional)" />
                                <x-text-input type="text" wire:model="keterangan" maxlength="60"
                                    placeholder="Misal: DP order ATK batch 2026-12" class="w-full mt-1" />
                            </div>

                            @can('keuangan.topup-supplier-non-medis.tambah')
                                <x-primary-button type="button" wire:click="siapkanKonfirmasi" class="justify-center w-full h-11"
                                    wire:loading.attr="disabled" wire:target="siapkanKonfirmasi">
                                    <span wire:loading.remove wire:target="siapkanKonfirmasi" class="inline-flex items-center gap-2"><x-ikon nama="simpan" /> Simpan Setoran</span>
                                    <span wire:loading wire:target="siapkanKonfirmasi"><x-loading /> Memeriksa...</span>
                                </x-primary-button>
                            @endcan
                        </div>
                    @endif
                </div>

                {{-- KOLOM KANAN — rekap saldo DP (belum pilih supplier) / riwayat setor & pemakaian --}}
                @if (!$suppId)
                    @php
                        $rekap = $this->rekapSaldo;
                        $totalRekap = collect($rekap);
                    @endphp
                    <div class="flex flex-col flex-1 min-w-0 min-h-0 border shadow-sm bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 border-b border-hairline dark:border-gray-700">
                            <div class="text-sm font-semibold tracking-wide uppercase text-muted dark:text-gray-300">
                                Rekap Saldo DP Supplier Non-Medis {{ $tahunRekap }}
                                <span class="font-normal normal-case">({{ count($rekap) }} supplier{{ $tahunRekap === (int) now()->year ? ', s.d. hari ini' : '' }})</span>
                            </div>
                            <div class="flex items-center gap-3 flex-nowrap">
                                <div class="w-24 shrink-0">
                                    <x-select-input wire:model.live="tahunRekap" class="text-sm" title="Tahun rekap">
                                        @for ($th = (int) now()->year; $th >= 2020; $th--)
                                            <option value="{{ $th }}">{{ $th }}</option>
                                        @endfor
                                    </x-select-input>
                                </div>
                                <div class="w-44 shrink-0">
                                    <x-text-input type="text" wire:model.live.debounce.400ms="cariRekap"
                                        placeholder="Cari supplier..." class="text-sm" />
                                </div>
                                <x-toggle wire:model.live="rekapSemua" :trueValue="true" :falseValue="false" label="Tampilkan saldo 0" class="shrink-0 whitespace-nowrap"
                                    title="Nyala = semua supplier, mati = hanya yang bersaldo / bertransaksi tahun ini" />
                            </div>
                        </div>

                        <div class="flex-1 min-h-0 overflow-auto">
                            <table class="ds-table">
                                <thead class="sticky top-0 z-10">
                                    <tr>
                                        <th>Supplier</th>
                                        <th>Transaksi Terakhir</th>
                                        <th class="text-right">Saldo Awal {{ $tahunRekap }}</th>
                                        <th class="text-right">Disetor</th>
                                        <th class="text-right">Terpakai</th>
                                        <th class="text-right">Opname</th>
                                        <th class="text-right">Saldo Akhir</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($rekap as $row)
                                        <tr wire:key="rekap-dp-{{ $row['suppId'] }}"
                                            wire:click="pilihDariRekap(@js($row['suppId']))"
                                            title="Klik untuk membuka saldo & riwayat DP supplier ini"
                                            class="cursor-pointer">
                                            <td>
                                                <div class="font-medium text-ink dark:text-gray-100">{{ $row['nama'] }}</div>
                                                <div class="font-mono text-xs text-muted dark:text-gray-400">{{ $row['suppId'] }}</div>
                                            </td>
                                            <td class="whitespace-nowrap text-muted dark:text-gray-400">{{ $row['terakhir'] ?: '-' }}</td>
                                            <td class="font-mono text-right whitespace-nowrap">{{ number_format($row['awal'], 0, ',', '.') }}</td>
                                            <td class="font-mono text-right whitespace-nowrap">{{ number_format($row['setor'], 0, ',', '.') }}</td>
                                            <td class="font-mono text-right whitespace-nowrap">{{ number_format($row['pakai'], 0, ',', '.') }}</td>
                                            <td class="font-mono text-right whitespace-nowrap {{ $row['opname'] !== 0 ? 'text-violet-700 dark:text-violet-300' : 'text-muted-soft' }}">{{ $row['opname'] === 0 ? '-' : ($row['opname'] > 0 ? '+' : '−') . number_format(abs($row['opname']), 0, ',', '.') }}</td>
                                            <td class="font-mono font-bold text-right whitespace-nowrap {{ $row['akhir'] < 0 ? 'text-rose-700 dark:text-rose-300' : 'text-brand-green dark:text-brand-lime' }}">
                                                {{ number_format($row['akhir'], 0, ',', '.') }}
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="7" class="py-16 text-center text-muted dark:text-gray-400">
                                                {{ trim($cariRekap) !== '' ? 'Tidak ada supplier yang cocok.' : 'Tidak ada saldo / transaksi DP di tahun ' . $tahunRekap . '.' }}
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                                @if (count($rekap) > 0)
                                    <tfoot class="sticky bottom-0 z-10 font-semibold border-t text-body bg-surface-soft border-hairline dark:bg-gray-800 dark:text-gray-200 dark:border-gray-700">
                                        <tr>
                                            <td colspan="2" class="px-6 py-3 text-right">TOTAL</td>
                                            <td class="px-6 py-3 font-mono text-right whitespace-nowrap">{{ number_format($totalRekap->sum('awal'), 0, ',', '.') }}</td>
                                            <td class="px-6 py-3 font-mono text-right whitespace-nowrap">{{ number_format($totalRekap->sum('setor'), 0, ',', '.') }}</td>
                                            <td class="px-6 py-3 font-mono text-right whitespace-nowrap">{{ number_format($totalRekap->sum('pakai'), 0, ',', '.') }}</td>
                                            <td class="px-6 py-3 font-mono text-right whitespace-nowrap">{{ number_format($totalRekap->sum('opname'), 0, ',', '.') }}</td>
                                            <td class="px-6 py-3 font-mono text-right whitespace-nowrap text-brand-green dark:text-brand-lime">{{ number_format($totalRekap->sum('akhir'), 0, ',', '.') }}</td>
                                        </tr>
                                    </tfoot>
                                @endif
                            </table>
                        </div>
                    </div>
                @else
                    <div class="flex flex-col flex-1 min-w-0 min-h-0 border shadow-sm bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                        {{-- Ringkasan saldo DP — satu baris ringkas di atas riwayat --}}
                        @php $rk = $this->ringkasan; @endphp
                        <div class="flex flex-wrap items-baseline gap-x-6 gap-y-1 px-5 py-2.5 text-sm border-b border-hairline bg-surface-soft dark:bg-gray-800/60 dark:border-gray-700">
                            <span class="text-muted dark:text-gray-400">Disetor
                                <span class="ml-1 font-mono font-medium text-body dark:text-gray-200">Rp {{ number_format($rk['setor'], 0, ',', '.') }}</span></span>
                            <span class="text-muted dark:text-gray-400">Terpakai
                                <span class="ml-1 font-mono font-medium text-body dark:text-gray-200">Rp {{ number_format($rk['pakai'], 0, ',', '.') }}</span></span>
                            @if ($rk['opname'] !== 0)
                                <span class="text-muted dark:text-gray-400">Opname
                                    <span class="ml-1 font-mono font-medium text-violet-700 dark:text-violet-300">{{ $rk['opname'] > 0 ? '+' : '−' }}Rp {{ number_format(abs($rk['opname']), 0, ',', '.') }}</span></span>
                            @endif
                            <span class="text-muted dark:text-gray-400">Saldo DP
                                <span class="ml-1 font-mono text-base font-bold {{ $rk['saldo'] < 0 ? 'text-rose-700 dark:text-rose-300' : 'text-brand-green dark:text-brand-lime' }}">Rp {{ number_format($rk['saldo'], 0, ',', '.') }}</span></span>
                        </div>
                        <div class="px-5 py-3 border-b border-hairline dark:border-gray-700">
                            <div class="text-sm font-semibold tracking-wide uppercase text-muted dark:text-gray-300">Riwayat Setor, Pemakaian &amp; Opname DP</div>
                        </div>

                        <div class="flex-1 min-h-0 overflow-auto">
                            <table class="ds-table">
                                <thead class="sticky top-0 z-10">
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Jenis</th>
                                        <th>Keterangan</th>
                                        <th>Kas / Petugas</th>
                                        <th class="text-right">Nominal</th>
                                        <th class="text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($this->riwayat as $row)
                                        <tr wire:key="riwayat-dp-{{ $row['jenis'] }}-{{ $row['no'] }}">
                                            <td class="whitespace-nowrap">
                                                <div>{{ $row['tgl'] }}</div>
                                                <div class="text-xs text-muted dark:text-gray-400">No {{ $row['no'] }}</div>
                                            </td>
                                            <td>
                                                @if ($row['jenis'] === 'setor')
                                                    <x-badge variant="success">Setor</x-badge>
                                                @elseif ($row['jenis'] === 'opname')
                                                    <x-badge variant="purple">Opname</x-badge>
                                                @else
                                                    <x-badge variant="warning">Dipakai</x-badge>
                                                @endif
                                            </td>
                                            <td>{{ $row['ket'] ?: '-' }}</td>
                                            <td class="text-muted dark:text-gray-400">
                                                <div>{{ $row['kas'] }}</div>
                                                <div class="text-xs">{{ $row['oleh'] }}</div>
                                            </td>
                                            @php
                                                [$warnaNilai, $tanda, $angka] = match ($row['jenis']) {
                                                    'setor' => ['text-emerald-700 dark:text-emerald-400', '+', $row['nilai']],
                                                    'pakai' => ['text-amber-700 dark:text-amber-400', '−', $row['nilai']],
                                                    default => ['text-violet-700 dark:text-violet-300', $row['nilai'] >= 0 ? '+' : '−', abs($row['nilai'])],
                                                };
                                            @endphp
                                            <td class="font-mono text-right whitespace-nowrap {{ $warnaNilai }}">
                                                {{ $tanda }} {{ number_format($angka, 0, ',', '.') }}
                                            </td>
                                            <td class="text-center">
                                                @if ($row['bolehHapus'])
                                                    <x-hapus-button action="hapusSetor({{ $row['no'] }})"
                                                        title="Hapus Setoran (salah setor)"
                                                        :message="'Hapus setoran DP Rp ' . number_format($row['nilai']) . ' tanggal ' . $row['tgl'] . ' (' . $row['kas'] . ')? PERHATIAN: saldo kas pada tanggal tersebut ikut BERUBAH MUNDUR, dan saldo DP supplier berkurang. Ditolak bila DP-nya sudah terpakai.'"
                                                        confirmText="Ya, hapus setoran" />
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="py-16 text-center text-muted dark:text-gray-400">
                                                Belum ada setoran, pemakaian, atau opname DP untuk supplier ini.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- KONFIRMASI SETOR --}}
    @if (!empty($pratinjau))
        <div class="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-gray-900/50"
            x-data x-init="$nextTick(() => $refs.btnYaSetor?.focus())">
            <div class="w-full max-w-md overflow-hidden border shadow-xl bg-canvas rounded-2xl border-hairline dark:bg-gray-900 dark:border-gray-700">
                <x-modul-dokumen.header judul="Konfirmasi Setor DP" tutup="batalKonfirmasi"
                    ikon="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z">
                    Uang keluar dari kas sebagai uang muka ke supplier.
                </x-modul-dokumen.header>
                <dl class="px-5 py-4 space-y-2 text-sm">
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted dark:text-gray-400">Supplier</dt>
                        <dd class="font-medium text-right text-ink dark:text-gray-100">{{ $supplier['supp_name'] ?? '-' }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted dark:text-gray-400">Nominal</dt>
                        <dd class="font-mono font-semibold text-brand-green dark:text-brand-lime">Rp {{ number_format($pratinjau['nominal']) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted dark:text-gray-400">Cara bayar</dt>
                        <dd class="text-right text-ink dark:text-gray-100">{{ $pratinjau['cbDesc'] }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted dark:text-gray-400">Tanggal</dt>
                        <dd class="text-ink dark:text-gray-100">{{ $tanggal }}</dd>
                    </div>
                    <div class="flex justify-between gap-3 pt-2 border-t border-hairline dark:border-gray-700">
                        <dt class="text-muted dark:text-gray-400">Saldo DP sesudahnya</dt>
                        <dd class="font-mono font-semibold text-ink dark:text-gray-100">Rp {{ number_format($pratinjau['saldoSesudah']) }}</dd>
                    </div>
                </dl>
                <div class="flex justify-end gap-2 px-5 py-4 border-t border-hairline bg-surface-soft dark:bg-gray-800/50 dark:border-gray-700">
                    <x-secondary-button type="button" wire:click="batalKonfirmasi"><x-ikon nama="batal" /> Batal</x-secondary-button>
                    @can('keuangan.topup-supplier-non-medis.tambah')
                        <x-primary-button type="button" wire:click="simpan" x-ref="btnYaSetor"
                            wire:loading.attr="disabled" wire:target="simpan">
                            <span wire:loading.remove wire:target="simpan" class="inline-flex items-center gap-2"><x-ikon nama="simpan" /> Ya, simpan</span>
                            <span wire:loading wire:target="simpan"><x-loading /> Menyimpan...</span>
                        </x-primary-button>
                    @endcan
                </div>
            </div>
        </div>
    @endif

</div>
