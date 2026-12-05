<?php

/**
 * Pembayaran Piutang RJ.
 *
 * Tujuan: pasien lama datang bayar tagihan RJ yang masih piutang
 * (txn_status='H' AND rj_status='L').
 *
 * Catatan: filter `cek_bayar='1'` di legacy Oracle Forms tidak dipakai —
 * di siklik-php82 kolom itu tidak di-set saat kasir-rj save, jadi cukup
 * pakai txn_status='H' (Hutang/cicilan) + rj_status='L' (pelayanan selesai).
 *
 * Flow:
 *  1) User pilih reg_no pasien via lov-pasien
 *  2) Sistem tampilkan list rj_no piutang + ringkasan tottotal/totbayar/totsisa
 *  3) User klik "Proses Pembayaran" → modal: tanggal, cara bayar, nominal (FIFO, boleh angsuran),
 *     konfirmasi alokasi, lalu kwitansi otomatis (lihat pembayaran-piutang-rj-actions)
 *  4) Per rj_no teralokasi: insert SKTXN_RJCASHINS (g_status='G'); lunas → txn_status='L', pay_date
 *  5) Tombol "Riwayat" per nota (nota yang pernah dicicil + tab "Lunas lewat Piutang" tahun ini) → jendela
 *     riwayat satu nota: cetak ulang / hapus salah bayar (keuangan.pembayaran-piutang-rj.hapus). Port sirus 1c23b1772.
 *
 * Sumber rumus: form Oracle Forms SKVIEW_RJKASIR (xtogle / g_rj / hitung_*).
 */

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Illuminate\Support\Facades\DB;

new class extends Component {
    public ?string $regNo = null;
    public ?array  $pasien = null;

    /** Tab daftar nota: 'belum' = belum lunas (bisa dibayar) | 'lunas' = lunas lewat piutang tahun ini. */
    public string $tampil = 'belum';

    public function gantiTampil(string $tampil): void
    {
        $this->tampil = $tampil === 'lunas' ? 'lunas' : 'belum';
    }

    /* ── LOV Listener ── */
    #[On('lov.selected.piutang-rj-pasien')]
    public function onPasienSelected(string $target, ?array $payload): void
    {
        $this->regNo  = $payload['reg_no'] ?? null;
        $this->pasien = $payload;
    }

    public function clearPasien(): void
    {
        $this->reset(['regNo', 'pasien', 'tampil']);
        unset($this->rjList, $this->rjLunas, $this->summary);
    }

    /** Hapus salah bayar di modal → angka daftar disegarkan, pasien tetap. */
    #[On('piutang-rj.refresh')]
    public function segarkanDaftar(): void
    {
        unset($this->rjList, $this->rjLunas, $this->summary);
    }

    /** Jendela Riwayat satu nota (cetak ulang kwitansi / hapus salah bayar). */
    public function bukaRiwayat(string $rjNo): void
    {
        $this->dispatch('piutang-rj.openRiwayatNota', rjNo: $rjNo);
    }

    /**
     * Nota pasien yang LUNAS dan punya pembayaran dari menu piutang (g_status 'G') tahun ini —
     * hanya untuk membuka riwayat (cetak ulang / hapus salah bayar). Termasuk nota yang ditutup
     * Pelunasan Kapitasi BPJS (cara bayar KAP).
     */
    #[Computed]
    public function rjLunas()
    {
        if (!$this->regNo) return collect();

        $bayarPiutang = DB::table('sktxn_rjcashins as c')
            ->join('sktxn_rjhdrs as hh', 'hh.rj_no', '=', 'c.rj_no')
            ->where('hh.reg_no', $this->regNo)
            ->where('hh.txn_status', 'L')
            ->where('c.g_status', 'G')
            ->whereRaw("c.rjc_date >= TRUNC(SYSDATE, 'YYYY')")
            ->groupBy('c.rj_no')
            ->select('c.rj_no', DB::raw('NVL(SUM(c.rjc_nominal),0) as v'), DB::raw('COUNT(*) as n'),
                DB::raw("SUM(CASE WHEN c.cb_id = 'KAP' THEN 1 ELSE 0 END) as kap"));

        return DB::table('sktxn_rjhdrs as h')
            ->joinSub($bayarPiutang, 'bp', 'bp.rj_no', '=', 'h.rj_no')
            ->where('h.reg_no', $this->regNo)
            ->orderByDesc('h.rj_date')
            ->get([
                'h.rj_no', 'h.klaim_id',
                DB::raw("to_char(h.rj_date,'dd/mm/yyyy hh24:mi:ss') as rj_date_display"),
                DB::raw("to_char(h.pay_date,'dd/mm/yyyy hh24:mi:ss') as tgl_lunas"),
                'bp.v as dibayar_piutang', 'bp.n as kali_bayar', 'bp.kap',
            ]);
    }

    /* ── Listener: setelah modal grouping selesai, refresh data ── */
    #[On('piutang-rj.grouped')]
    public function refreshAfterGrouped(): void
    {
        // Auto-clear pasien setelah pelunasan sukses → user balik ke fresh state.
        $this->reset(['regNo', 'pasien', 'tampil']);
        unset($this->rjList, $this->rjLunas, $this->summary);
    }

    /* ── List rj_no piutang utk pasien terpilih ── */
    #[Computed]
    public function rjList()
    {
        if (!$this->regNo) return collect();

        // Dapatkan rj_no piutang dasar
        $headers = DB::table('sktxn_rjhdrs as h')
            ->leftJoin('skmst_pasiens as p', 'h.reg_no', '=', 'p.reg_no')
            ->select([
                'h.rj_no',
                'h.reg_no',
                'p.reg_name',
                DB::raw("to_char(h.rj_date,'dd/mm/yyyy hh24:mi:ss') as rj_date_display"),
                'h.rj_date',
                DB::raw('NVL(h.rj_admin,0)  as rj_admin'),
                DB::raw('NVL(h.rs_admin,0)  as rs_admin'),
                DB::raw('NVL(h.poli_price,0) as poli_price'),
                DB::raw('NVL(h.rj_diskon,0)  as rj_diskon'),
                'h.cb_id',
                'h.txn_status',
                'h.rj_status',
                'h.cek_bayar',
            ])
            ->where('h.reg_no', $this->regNo)
            ->where('h.rj_status', 'L')
            ->where('h.txn_status', 'H')
            ->orderBy('h.rj_date')
            ->get();

        if ($headers->isEmpty()) return collect();

        $rjNos = $headers->pluck('rj_no')->all();

        // Aggregasi per rj_no untuk semua kategori biaya
        $sumByRj = function (string $table, string $expr) use ($rjNos) {
            return DB::table($table)
                ->select('rj_no', DB::raw("NVL(SUM($expr),0) as total"))
                ->whereIn('rj_no', $rjNos)
                ->groupBy('rj_no')
                ->pluck('total', 'rj_no');
        };

        $hn    = $sumByRj('sktxn_rjaccdocs',  'accdoc_price');
        $obat  = $sumByRj('sktxn_rjobats',    'qty*price');
        $jk    = $sumByRj('sktxn_rjactemps',  'acte_price');
        $lab   = $sumByRj('sktxn_rjlabs',     'lab_price');
        $jm    = $sumByRj('sktxn_rjactparams','pact_price');
        $rad   = $sumByRj('sktxn_rjrads',     'rad_price');
        $other = $sumByRj('sktxn_rjothers',   'other_price');
        $titip = $sumByRj('sktxn_rjcashins',  'rjc_nominal');

        return $headers->map(function ($r) use ($hn, $obat, $jk, $lab, $jm, $rad, $other, $titip) {
            $rj = $r->rj_no;
            $total = (float) ($hn[$rj]    ?? 0)
                   + (float) ($obat[$rj]  ?? 0)
                   + (float) ($jk[$rj]    ?? 0)
                   + (float) ($lab[$rj]   ?? 0)
                   + (float) ($jm[$rj]    ?? 0)
                   + (float) ($rad[$rj]   ?? 0)
                   + (float) ($other[$rj] ?? 0)
                   + (float) ($r->rj_admin ?? 0)
                   + (float) ($r->rs_admin ?? 0)
                   + (float) ($r->poli_price ?? 0)
                   - (float) ($r->rj_diskon  ?? 0);

            $bayar = (float) ($titip[$rj] ?? 0);
            $sisa  = $total - $bayar;

            return (object) [
                'rj_no'           => $rj,
                'rj_date_display' => $r->rj_date_display,
                'reg_name'        => $r->reg_name,
                'hn'              => (float) ($hn[$rj]    ?? 0),
                'obat'            => (float) ($obat[$rj]  ?? 0),
                'jk'              => (float) ($jk[$rj]    ?? 0),
                'lab'             => (float) ($lab[$rj]   ?? 0),
                'jm'              => (float) ($jm[$rj]    ?? 0),
                'rad'             => (float) ($rad[$rj]   ?? 0),
                'other'           => (float) ($other[$rj] ?? 0),
                'admin'           => (float) ($r->rj_admin ?? 0) + (float) ($r->rs_admin ?? 0),
                'poli_price'      => (float) ($r->poli_price ?? 0),
                'diskon'          => (float) ($r->rj_diskon  ?? 0),
                'total'           => $total,
                'bayar'           => $bayar,
                'sisa'            => $sisa,
                'cek_bayar'       => (string) ($r->cek_bayar ?? ''),
                'is_checked'      => ((string) ($r->cek_bayar ?? '')) === '1',
            ];
        });
    }

    /* ── Toggle cek_bayar 0/NULL ↔ 1 ── */
    // Centang nota disimpan ke DB = bagian alur bayar → hak Tambah.
    #[Authorize('keuangan.pembayaran-piutang-rj.tambah')]
    public function toggleCekBayar(int $rjNo): void
    {
        $row = DB::table('sktxn_rjhdrs')
            ->where('rj_no', $rjNo)
            ->where('reg_no', $this->regNo)
            ->where('rj_status', 'L')
            ->where('txn_status', 'H')
            ->first();

        if (!$row) {
            $this->dispatch('toast', type: 'error', message: 'Transaksi tidak valid.');
            return;
        }

        $newVal = ((string) ($row->cek_bayar ?? '')) === '1' ? '0' : '1';

        DB::table('sktxn_rjhdrs')
            ->where('rj_no', $rjNo)
            ->update(['cek_bayar' => $newVal]);

        unset($this->rjList, $this->summary);
    }

    // Centang nota disimpan ke DB = bagian alur bayar → hak Tambah.
    #[Authorize('keuangan.pembayaran-piutang-rj.tambah')]
    public function toggleAllCekBayar(): void
    {
        if (!$this->regNo) return;

        $allChecked = $this->rjList->every(fn ($r) => $r->is_checked);
        $newVal = $allChecked ? '0' : '1';

        DB::table('sktxn_rjhdrs')
            ->where('reg_no', $this->regNo)
            ->where('rj_status', 'L')
            ->where('txn_status', 'H')
            ->update(['cek_bayar' => $newVal]);

        unset($this->rjList, $this->summary);
    }

    #[Computed]
    public function summary(): array
    {
        $list = $this->rjList;
        $checked = $list->where('is_checked', true);
        return [
            'jumlah'         => $list->count(),
            'jumlah_checked' => $checked->count(),
            'tottotal'       => (float) $list->sum('total'),
            'totbayar'       => (float) $list->sum('bayar'),
            'totsisa'        => (float) $list->sum('sisa'),
            'sisa_checked'   => (float) $checked->sum('sisa'),
        ];
    }

    /* ── Trigger ke modal actions ── */
    // Centang nota disimpan ke DB = bagian alur bayar → hak Tambah.
    #[Authorize('keuangan.pembayaran-piutang-rj.tambah')]
    public function openGrouping(): void
    {
        if (!$this->regNo) {
            $this->dispatch('toast', type: 'error', message: 'Pilih pasien terlebih dahulu.');
            return;
        }
        if ($this->summary['jumlah'] === 0) {
            $this->dispatch('toast', type: 'warning', message: 'Tidak ada transaksi piutang untuk pasien ini.');
            return;
        }
        if ($this->summary['jumlah_checked'] === 0) {
            $this->dispatch('toast', type: 'warning', message: 'Centang minimal 1 transaksi yang ingin dilunasi.');
            return;
        }
        if ($this->summary['sisa_checked'] <= 0) {
            $this->dispatch('toast', type: 'warning', message: 'Sisa transaksi terpilih sudah Rp 0.');
            return;
        }

        $this->dispatch('piutang-rj.openGrouping',
            regNo: $this->regNo,
            regName: $this->pasien['reg_name'] ?? '',
            totsisa: $this->summary['sisa_checked'],
            jumlah: $this->summary['jumlah_checked'],
        );
    }
};
?>

<div>
    <x-page-title
        title="Pembayaran Piutang RJ"
        subtitle="Pelunasan tagihan rawat jalan pasien yang belum lunas (status piutang) · riwayat & koreksi salah bayar" />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-surface-soft dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-2 pb-6">

            {{-- DUA KOLOM (pola sirus e073b1007): KIRI = pasien + ringkasan + Proses / Riwayat;
                 KANAN = daftar nota piutang pasien terpilih. --}}
            <div class="flex flex-col flex-1 min-h-0 gap-4 mt-2 lg:flex-row">

                {{-- KOLOM KIRI --}}
                <div class="flex flex-col gap-5 p-5 overflow-y-auto border shadow-sm shrink-0 lg:w-96 bg-canvas border-hairline rounded-2xl dark:bg-gray-900 dark:border-gray-700">
                    <div>
                        @if ($regNo)
                            <div class="flex items-start justify-between gap-2">
                                <x-input-label value="Pasien" />
                                <x-secondary-button type="button" wire:click="clearPasien"
                                    title="Ganti pasien / mulai transaksi baru">Ganti</x-secondary-button>
                            </div>
                            <div class="px-4 py-3 mt-2 border rounded-xl border-hairline bg-surface-soft dark:bg-gray-800 dark:border-gray-700">
                                <div class="font-semibold text-ink dark:text-gray-100">{{ $pasien['reg_name'] ?? '-' }}</div>
                                <div class="font-mono text-xs text-muted dark:text-gray-400">No RM {{ $regNo }}</div>
                                @if (filled($pasien['address'] ?? null))
                                    <div class="text-xs text-muted dark:text-gray-400">{{ $pasien['address'] }}</div>
                                @endif
                            </div>
                        @else
                            <livewire:lov.pasien.lov-pasien
                                target="piutang-rj-pasien"
                                label="Cari Pasien"
                                placeholder="Ketik No RM / Nama / NIK / No BPJS / Alamat..."
                                wire:key="lov-pasien-piutang-rj" />
                        @endif
                    </div>

                    <div class="pt-4 space-y-3 border-t border-hairline dark:border-gray-700">
                        @if ($regNo)
                            <div class="space-y-1.5 text-sm">
                                <div class="flex justify-between gap-3">
                                    <span class="text-muted dark:text-gray-400">Jumlah nota piutang</span>
                                    <span class="font-medium text-ink dark:text-gray-100">{{ $this->summary['jumlah'] }}</span>
                                </div>
                                <div class="flex justify-between gap-3">
                                    <span class="text-muted dark:text-gray-400">Total tagihan</span>
                                    <span class="font-medium text-body dark:text-gray-300">Rp {{ number_format($this->summary['tottotal'], 0, ',', '.') }}</span>
                                </div>
                                <div class="flex justify-between gap-3">
                                    <span class="text-muted dark:text-gray-400">Sudah dibayar (titipan)</span>
                                    <span class="font-medium text-emerald-700 dark:text-emerald-400">Rp {{ number_format($this->summary['totbayar'], 0, ',', '.') }}</span>
                                </div>
                                <div class="flex justify-between gap-3 pt-1.5 border-t border-hairline dark:border-gray-700">
                                    <span class="font-semibold text-rose-700 dark:text-rose-300">Sisa piutang</span>
                                    <span class="font-bold text-rose-700 dark:text-rose-300">Rp {{ number_format($this->summary['totsisa'], 0, ',', '.') }}</span>
                                </div>
                            </div>
                        @endif

                        <div class="px-4 py-3 border rounded-xl bg-brand-green/5 border-brand-green/25 dark:bg-brand-lime/10 dark:border-brand-lime/25">
                            <div class="text-xs font-semibold tracking-wide uppercase text-muted dark:text-gray-400">
                                Terpilih {{ $this->summary['jumlah_checked'] }} Nota
                            </div>
                            <div class="mt-1 text-2xl font-bold leading-none text-brand-green dark:text-brand-lime">
                                Rp {{ number_format($this->summary['sisa_checked'], 0, ',', '.') }}
                            </div>
                        </div>

                        <x-primary-button type="button" wire:click="openGrouping" class="justify-center w-full h-11" :disabled="!auth()->user()?->can('keuangan.pembayaran-piutang-rj.tambah')"
                            wire:loading.attr="disabled" wire:target="openGrouping">
                            Proses Pembayaran
                        </x-primary-button>

                        <p class="text-xs text-muted dark:text-gray-400">
                            Nominal dialokasikan ke nota tercentang mulai kunjungan terlama; nominal boleh lebih kecil (angsuran).
                            Kwitansi tercetak otomatis setelah proses. Cetak ulang / hapus salah bayar lewat tombol
                            <strong>Riwayat</strong> di tiap nota (nota lunas: tab Lunas lewat Piutang).
                        </p>
                    </div>
                </div>

                {{-- KOLOM KANAN — daftar nota piutang --}}
                <div class="flex flex-col flex-1 min-w-0 min-h-0 border shadow-sm bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                    @php $allChecked = $this->rjList->isNotEmpty() && $this->rjList->every(fn ($r) => $r->is_checked); @endphp
                    @if ($regNo)
                        <div class="flex items-center gap-3 px-4 py-3 border-b border-hairline dark:border-gray-700">
                            <x-tabs variant="pill">
                                <x-tab :active="$tampil === 'belum'" wire:click="gantiTampil('belum')">
                                    Belum Lunas ({{ $this->rjList->count() }})
                                </x-tab>
                                <x-tab :active="$tampil === 'lunas'" wire:click="gantiTampil('lunas')"
                                    title="Nota yang lunas lewat menu piutang tahun ini — buka riwayat untuk cetak ulang / hapus salah bayar">
                                    Lunas lewat Piutang · {{ now()->year }} ({{ $this->rjLunas->count() }})
                                </x-tab>
                            </x-tabs>
                        </div>
                    @endif
                    @if ($tampil === 'lunas' && $regNo)
                        <div class="flex-1 min-h-0 overflow-y-auto">
                            <table class="ds-table ds-table-rapat">
                                <thead class="sticky top-0 z-10">
                                    <tr>
                                        <th class="w-20">Status</th>
                                        <th>Kunjungan</th>
                                        <th class="text-right">Dibayar lewat Piutang</th>
                                        <th class="text-right">Pembayaran</th>
                                        <th>Lunas</th>
                                        <th class="w-28 text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($this->rjLunas as $row)
                                        <tr wire:key="piutang-rj-lunas-{{ $row->rj_no }}">
                                            <td>
                                                <x-badge variant="success">LUNAS</x-badge>
                                                @if ((int) $row->kap > 0)
                                                    <div class="mt-1"><x-badge variant="info">Kapitasi</x-badge></div>
                                                @endif
                                            </td>
                                            <td class="whitespace-nowrap">
                                                <div class="ds-td-token">RJ {{ $row->rj_no }}</div>
                                                <div class="text-xs text-muted dark:text-gray-400">{{ $row->rj_date_display }} · {{ $row->klaim_id }}</div>
                                            </td>
                                            <td class="ds-td-strong ds-td-token text-right">{{ number_format($row->dibayar_piutang, 0, ',', '.') }}</td>
                                            <td class="ds-td-token text-right">{{ $row->kali_bayar }}×</td>
                                            <td class="whitespace-nowrap"><span class="text-emerald-700 dark:text-emerald-400">{{ $row->tgl_lunas ?: '-' }}</span></td>
                                            <td class="text-center">
                                                <x-outline-button type="button" class="!px-3 !py-1 text-xs"
                                                    wire:click="bukaRiwayat('{{ $row->rj_no }}')"
                                                    title="Lihat pembayaran nota ini — cetak ulang / hapus salah bayar">
                                                    <x-ikon nama="riwayat" /> Riwayat
                                                </x-outline-button>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="px-6 py-16 text-center text-muted dark:text-gray-400">
                                                Tidak ada nota pasien ini yang lunas lewat menu piutang pada {{ now()->year }}.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @else
                    {{-- Tabel standar ds-table tanpa bilah judul; saklar "centang semua" di kepala kolom Pilih.
                         Komponen tagihan diringkas di kolom Rincian (hanya yang bernilai) → tanpa gulir samping.
                         Warna angka di span: .ds-table td menimpa warna utilitas di td. --}}
                    <div class="flex-1 min-h-0 overflow-y-auto">
                        <table class="ds-table ds-table-rapat">
                            <thead class="sticky top-0 z-10">
                                <tr>
                                    <th class="w-16">
                                        @if ($regNo && $this->rjList->isNotEmpty())
                                            <x-toggle :current="$allChecked ? '1' : '0'" trueValue="1" falseValue="0"
                                                :disabled="!auth()->user()?->can('keuangan.pembayaran-piutang-rj.tambah')" wireClick="toggleAllCekBayar" />
                                        @else
                                            Pilih
                                        @endif
                                    </th>
                                    <th>Kunjungan</th>
                                    <th>Rincian</th>
                                    <th class="text-right">Total</th>
                                    <th class="text-right">Bayar</th>
                                    <th class="text-right">Sisa</th>
                                    <th class="w-28 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($this->rjList as $row)
                                    @php
                                        $rincian = array_filter([
                                            'Dokter' => $row->hn, 'Obat' => $row->obat, 'Jasa Karyawan' => $row->jk,
                                            'Jasa Medis' => $row->jm, 'Lab' => $row->lab, 'Radiologi' => $row->rad,
                                            'Lain' => $row->other, 'Adm/Poli' => $row->admin + $row->poli_price,
                                        ], fn ($nilai) => (float) $nilai != 0);
                                    @endphp
                                    <tr wire:key="piutang-rj-{{ $row->rj_no }}"
                                        class="{{ $row->is_checked ? 'bg-brand-green/5 dark:bg-brand-lime/10' : '' }}">
                                        <td>
                                            <x-toggle :current="$row->is_checked ? '1' : '0'" trueValue="1" falseValue="0"
                                                :disabled="!auth()->user()?->can('keuangan.pembayaran-piutang-rj.tambah')" wireClick="toggleCekBayar({{ $row->rj_no }})" />
                                        </td>
                                        <td class="whitespace-nowrap">
                                            <div class="ds-td-token">RJ {{ $row->rj_no }}</div>
                                            <div class="text-xs text-muted dark:text-gray-400">{{ $row->rj_date_display }}</div>
                                        </td>
                                        <td class="text-xs">
                                            @foreach ($rincian as $nama => $nilai)
                                                <span class="whitespace-nowrap">{{ $nama }} <span class="font-mono">{{ number_format($nilai, 0, ',', '.') }}</span></span>@if (!$loop->last)<span class="text-muted"> · </span>@endif
                                            @endforeach
                                            @if ((float) $row->diskon != 0)
                                                <span class="text-muted"> · </span><span class="whitespace-nowrap text-rose-600 dark:text-rose-400">Diskon <span class="font-mono">-{{ number_format($row->diskon, 0, ',', '.') }}</span></span>
                                            @endif
                                        </td>
                                        <td class="ds-td-strong ds-td-token text-right">{{ number_format($row->total, 0, ',', '.') }}</td>
                                        <td class="ds-td-token text-right"><span class="text-emerald-700 dark:text-emerald-400">{{ number_format($row->bayar, 0, ',', '.') }}</span></td>
                                        <td class="ds-td-strong ds-td-token text-right"><span class="text-rose-700 dark:text-rose-300">{{ number_format($row->sisa, 0, ',', '.') }}</span></td>
                                        <td class="text-center">
                                            {{-- Riwayat hanya bila nota ini sudah pernah dicicil --}}
                                            @if ((float) $row->bayar > 0)
                                                <x-outline-button type="button" class="!px-3 !py-1 text-xs"
                                                    wire:click="bukaRiwayat('{{ $row->rj_no }}')"
                                                    title="Lihat pembayaran nota ini — cetak ulang / hapus salah bayar">
                                                    <x-ikon nama="riwayat" /> Riwayat
                                                </x-outline-button>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="px-6 py-16 text-center text-muted dark:text-gray-400">
                                            {{ $regNo ? 'Pasien ini tidak punya tagihan RJ berstatus piutang.' : 'Pilih pasien dulu untuk melihat daftar piutangnya.' }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if ($this->rjList->isNotEmpty())
                                <tfoot class="sticky bottom-0 z-10 font-semibold border-t text-body bg-surface-soft border-hairline dark:bg-gray-800 dark:text-gray-200 dark:border-gray-700">
                                    <tr>
                                        <td colspan="3" class="px-3 py-3 text-right">TOTAL</td>
                                        <td class="ds-td-token text-right">{{ number_format($this->summary['tottotal'], 0, ',', '.') }}</td>
                                        <td class="ds-td-token text-right"><span class="text-emerald-700 dark:text-emerald-400">{{ number_format($this->summary['totbayar'], 0, ',', '.') }}</span></td>
                                        <td class="ds-td-token text-right"><span class="text-rose-700 dark:text-rose-300">{{ number_format($this->summary['totsisa'], 0, ',', '.') }}</span></td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                    @endif
                </div>
            </div>

            {{-- Modal proses bayar + riwayat --}}
            <livewire:pages::transaksi.keuangan.pembayaran-piutang-rj.pembayaran-piutang-rj-actions
                wire:key="pembayaran-piutang-rj-actions" />
        </div>
    </div>
</div>
