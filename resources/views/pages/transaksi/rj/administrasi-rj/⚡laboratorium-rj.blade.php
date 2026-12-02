<?php

use Livewire\Component;
use Livewire\Attributes\On;
use Illuminate\Support\Facades\DB;
use App\Http\Traits\Txn\Rj\EmrRJTrait;

/*
 * Tab Laboratorium di Administrasi RJ — BACA-SAJA (pola sirus, 2 Des 2026).
 *
 * Alur lab: dokter order dari EMR (checkup P = Terdaftar) → petugas lab "Proses Administrasi"
 * (P → C, tarif masuk SKTXN_RJLABS dengan checkup_no) → entri hasil (C → H). Batal di modul Laborat
 * menghapus tarifnya lagi. Karena itu tarif lab TIDAK dientri/diubah di sini — dulu bisa, tapi
 * 0 dari 203 baris memakainya, dan baris manual tak punya checkup_no sehingga lepas dari alur lab.
 * Kasir terkunci selama masih ada order P (checkLabPending di kasir-rj).
 */
new class extends Component {
    use EmrRJTrait;

    public ?int $rjNo = null;
    public array $rjLab = [];
    /** Order lab yang belum diproses petugas lab (status P) — tarifnya belum masuk tagihan. */
    public array $orderBelumDikirim = [];

    public function mount(): void
    {
        if ($this->rjNo) {
            $this->findData($this->rjNo);
        }
    }

    #[On('administrasi-lab-rj.updated')]
    public function onAdministrasiUpdated(): void
    {
        if ($this->rjNo) {
            $this->findData($this->rjNo);
        }
    }

    private function findData(int $rjNo): void
    {
        $this->rjLab = DB::table('sktxn_rjlabs as l')
            ->leftJoin('sktxn_checkuphdrs as c', 'c.checkup_no', '=', 'l.checkup_no')
            ->select('l.lab_dtl', 'l.lab_desc', 'l.lab_price', 'l.checkup_no', 'c.checkup_status')
            ->where('l.rj_no', $rjNo)
            ->orderBy('l.lab_dtl')
            ->get()
            ->map(
                fn($r) => [
                    'labDtl' => (int) $r->lab_dtl,
                    'labDesc' => $r->lab_desc,
                    'labPrice' => $r->lab_price,
                    'checkupNo' => $r->checkup_no,
                    'status' => $r->checkup_status,
                ],
            )
            ->toArray();

        $this->orderBelumDikirim = DB::table('sktxn_checkuphdrs')
            ->where('status_rjri', 'RJ')
            ->where('checkup_status', 'P')
            ->where('ref_no', $rjNo)
            ->orderBy('checkup_no')
            ->pluck('checkup_no')
            ->map(fn($no) => (string) $no)
            ->all();
    }
};
?>

{{-- Tab baca-saja: panel fokusable supaya rantai Enter antar-tab tidak putus di sini. --}}
<div class="space-y-4 outline-none" tabindex="-1" x-data
    x-on:focus-panel-laboratorium-rj.window="$nextTick(() => setTimeout(() => $el.focus(), 150))"
    x-on:keydown.enter="if ($event.target === $el) $dispatch('administrasi-rj-goto-tab', { tab: 'Radiologi', focus: 'focus-lov-radiologi-rj' })">

    @if (!empty($orderBelumDikirim))
        <div
            class="flex items-start gap-2 px-4 py-3 text-sm text-amber-800 border border-amber-200 bg-amber-50 rounded-xl dark:bg-amber-900/20 dark:border-amber-700 dark:text-amber-300">
            <svg class="w-4 h-4 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M12 9v2m0 4h.01M4.93 19h14.14a2 2 0 001.74-3l-7.07-12a2 2 0 00-3.48 0l-7.07 12a2 2 0 001.74 3z" />
            </svg>
            <div>
                <strong>{{ count($orderBelumDikirim) }} order lab belum diproses</strong>
                (No. Lab {{ implode(', ', $orderBelumDikirim) }}) — tarifnya belum masuk tagihan dan
                <strong>pembayaran terkunci</strong> sampai petugas Laboratorium menekan Proses Administrasi
                (atau membatalkan order).
            </div>
        </div>
    @endif

    <div class="overflow-hidden bg-white border border-gray-200 rounded-2xl dark:border-gray-700 dark:bg-gray-900">
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-200 dark:border-gray-700">
            <div>
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300">Daftar Laboratorium</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400">Tarif dikirim dari modul Laboratorium — tambah,
                    ubah & batal dilakukan di sana.</p>
            </div>
            <x-badge variant="gray">{{ count($rjLab) }} item</x-badge>
        </div>

        <div class="overflow-x-auto">
            <table class="ds-table">
                <thead
                    class="text-xs font-semibold text-gray-500 uppercase dark:text-gray-400 bg-gray-50 dark:bg-gray-800/50">
                    <tr>
                        <th>No. Lab</th>
                        <th>Keterangan</th>
                        <th>Status Hasil</th>
                        <th class="text-right">Tarif Laborat</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rjLab as $item)
                        @php
                            [$statusLabel, $statusVarian] = match ($item['status']) {
                                'H' => ['Hasil selesai', 'success'],
                                'C' => ['Hasil belum ada', 'warning'],
                                default => ['-', 'gray'],
                            };
                        @endphp
                        <tr wire:key="lab-row-{{ $item['labDtl'] }}"
                            class="transition hover:bg-gray-50 dark:hover:bg-gray-800/40">
                            <td class="ds-td-meta whitespace-nowrap">{{ $item['checkupNo'] ?? '-' }}</td>
                            <td><span class="text-gray-800 dark:text-gray-200">{{ $item['labDesc'] }}</span></td>
                            <td class="whitespace-nowrap"><x-badge :variant="$statusVarian">{{ $statusLabel }}</x-badge></td>
                            <td class="whitespace-nowrap">
                                <span class="block font-semibold text-right text-gray-800 dark:text-gray-200">
                                    Rp {{ number_format($item['labPrice']) }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-10 text-sm text-center text-gray-400 dark:text-gray-600">
                                Belum ada tarif laboratorium
                            </td>
                        </tr>
                    @endforelse
                </tbody>

                @if (!empty($rjLab))
                    <tfoot class="border-t border-gray-200 bg-gray-50 dark:bg-gray-800/50 dark:border-gray-700">
                        <tr>
                            <td colspan="3" class="ds-td-strong text-muted dark:text-gray-400">Total</td>
                            <td class="text-right ds-td-strong">
                                Rp {{ number_format(collect($rjLab)->sum('labPrice')) }}
                            </td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>
