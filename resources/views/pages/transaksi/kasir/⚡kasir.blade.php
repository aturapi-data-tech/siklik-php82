<?php
// Kasir gabungan — port sirus-php82 pages/transaksi/kasir (55f5df873): satu halaman bertab supaya kasir/TU
// tidak buka-tutup menu. Tiap tab = komponen halaman asal apa adanya; tab tampil hanya bila user boleh
// Lihat halaman asalnya (WithTabHakAksesTrait). Menu asal di Rawat Jalan / Keuangan tetap ada.
// siklik = klinik rawat jalan: tanpa tab UGD / Resep Inap / Pasien Rawat Inap / List Piutang.

use Livewire\Component;
use Livewire\Attributes\Locked;
use App\Http\Traits\Concerns\WithTabHakAksesTrait;
use App\Support\AksesHalaman;

new class extends Component {
    use WithTabHakAksesTrait;

    /** Diganti hanya lewat setTab() — tab yang tak boleh tak bisa dipilih dari klien. */
    #[Locked]
    public string $activeTab = 'rj';

    /** Lazy-mount: komponen saldo kas baru dirender saat modal dibuka (query berat ditunda). */
    #[Locked]
    public bool $showCekSaldo = false;

    /** Tab → route halaman asal yang komponennya ditanam. */
    protected function petaTabHalaman(): array
    {
        return [
            'rj' => 'transaksi.rj.antrian-kasir-rj',
            'cash-in' => 'keuangan.penerimaan-kas-tu',
            'cash-out' => 'keuangan.pengeluaran-kas-tu',
            'piutang' => 'keuangan.pembayaran-piutang-rj',
            'hutang-pbf' => 'keuangan.pembayaran-hutang-pbf',
            'hutang-non-medis' => 'keuangan.pembayaran-hutang-non-medis',
            'dp-pbf' => 'keuangan.topup-supplier-pbf',
            'dp-non-medis' => 'keuangan.topup-supplier-non-medis',
        ];
    }

    public function mount(): void
    {
        $this->pastikanTabBoleh();
    }

    public function setTab(string $tab): void
    {
        if (!$this->bolehTab($tab)) {
            return;
        }
        $this->activeTab = $tab;
    }

    /** Cek Saldo Kas = isi halaman Saldo Kas → ikut hak Lihat-nya. */
    public function bolehCekSaldo(): bool
    {
        return AksesHalaman::boleh(auth()->user(), 'keuangan.saldo-kas');
    }

    public function openCekSaldo(): void
    {
        if (!$this->bolehCekSaldo()) {
            $this->dispatch('toast', type: 'error', message: 'Anda tidak memiliki hak melihat Saldo Kas.');
            return;
        }
        $this->showCekSaldo = true;
        $this->dispatch('open-modal', name: 'cek-saldo-kas');
    }
};
?>

<div class="min-h-screen bg-surface-soft dark:bg-gray-900">
    <div class="px-4 pt-3">
        {{-- TAB NAV + AKSI — flex-wrap: tab turun ke baris kedua, bukan menggeser halaman --}}
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <x-tabs variant="underline" class="flex-wrap flex-1 min-w-0">
                @if ($this->bolehTab('rj'))
                    <x-tab :active="$activeTab === 'rj'" color="emerald" wire:click="setTab('rj')">Kasir Rawat Jalan</x-tab>
                @endif
                @if ($this->bolehTab('cash-in'))
                    <x-tab :active="$activeTab === 'cash-in'" color="brand" wire:click="setTab('cash-in')">Cash In</x-tab>
                @endif
                @if ($this->bolehTab('cash-out'))
                    <x-tab :active="$activeTab === 'cash-out'" color="violet" wire:click="setTab('cash-out')">Cash Out</x-tab>
                @endif
                @if ($this->bolehTab('piutang'))
                    <x-tab :active="$activeTab === 'piutang'" color="blue" wire:click="setTab('piutang')">Pembayaran Piutang</x-tab>
                @endif
                @if ($this->bolehTab('hutang-pbf'))
                    <x-tab :active="$activeTab === 'hutang-pbf'" color="rose" wire:click="setTab('hutang-pbf')">Bayar Hutang PBF</x-tab>
                @endif
                @if ($this->bolehTab('hutang-non-medis'))
                    <x-tab :active="$activeTab === 'hutang-non-medis'" color="rose" wire:click="setTab('hutang-non-medis')">Bayar Hutang Non-Medis</x-tab>
                @endif
                @if ($this->bolehTab('dp-pbf'))
                    <x-tab :active="$activeTab === 'dp-pbf'" color="emerald" wire:click="setTab('dp-pbf')">Bayar DP PBF</x-tab>
                @endif
                @if ($this->bolehTab('dp-non-medis'))
                    <x-tab :active="$activeTab === 'dp-non-medis'" color="emerald" wire:click="setTab('dp-non-medis')">Bayar DP Non-Medis</x-tab>
                @endif
            </x-tabs>

            @if ($this->bolehCekSaldo())
                <x-outline-button type="button" wire:click="openCekSaldo"
                    wire:loading.attr="disabled" wire:target="openCekSaldo" class="shrink-0 px-3 py-1.5 text-sm">
                    <x-ikon nama="cari" />
                    Cek Saldo Kas
                </x-outline-button>
            @endif
        </div>
    </div>

    {{-- TAB CONTENT — komponen halaman asal apa adanya --}}
    <div class="mt-2">
        @if ($activeTab === '')
            <div class="p-6 mx-4 text-sm text-center border border-dashed rounded-xl border-hairline text-muted bg-canvas dark:border-gray-600 dark:bg-gray-900 dark:text-gray-400">
                Anda belum memiliki hak akses ke tab mana pun di halaman ini.
            </div>
        @elseif ($activeTab === 'rj')
            <livewire:pages::transaksi.rj.antrian-kasir-rj.antrian-kasir-rj wire:key="kasir-tab-rj" />
        @elseif ($activeTab === 'cash-in')
            <livewire:pages::transaksi.keuangan.penerimaan-kas-tu.penerimaan-kas-tu wire:key="kasir-tab-cash-in" />
        @elseif ($activeTab === 'cash-out')
            <livewire:pages::transaksi.keuangan.pengeluaran-kas-tu.pengeluaran-kas-tu wire:key="kasir-tab-cash-out" />
        @elseif ($activeTab === 'piutang')
            <livewire:pages::transaksi.keuangan.pembayaran-piutang-rj.pembayaran-piutang-rj wire:key="kasir-tab-piutang" />
        @elseif ($activeTab === 'hutang-pbf')
            <livewire:pages::transaksi.keuangan.pembayaran-hutang-pbf.pembayaran-hutang-pbf wire:key="kasir-tab-hutang-pbf" />
        @elseif ($activeTab === 'hutang-non-medis')
            <livewire:pages::transaksi.keuangan.pembayaran-hutang-non-medis.pembayaran-hutang-non-medis wire:key="kasir-tab-hutang-non-medis" />
        @elseif ($activeTab === 'dp-pbf')
            <livewire:pages::transaksi.keuangan.topup-supplier-pbf.topup-supplier-pbf wire:key="kasir-tab-dp-pbf" />
        @elseif ($activeTab === 'dp-non-medis')
            <livewire:pages::transaksi.keuangan.topup-supplier-non-medis.topup-supplier-non-medis wire:key="kasir-tab-dp-non-medis" />
        @endif
    </div>

    {{-- MODAL CEK SALDO KAS --}}
    <x-modal name="cek-saldo-kas" size="full" height="full" focusable>
        <div class="flex flex-col h-full">
            <x-modul-dokumen.header judul="Cek Saldo Kas" namaModal="cek-saldo-kas"
                ikon="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2-8h8a2 2 0 012 2v6a2 2 0 01-2 2H9a2 2 0 01-2-2v-6a2 2 0 012-2zm5 5a1 1 0 11-2 0 1 1 0 012 0z">
                Saldo tiap kas per tanggal — Riwayat = arus kas harian/bulanan.
            </x-modul-dokumen.header>
            <div class="flex-1 min-h-0">
                @if ($showCekSaldo && $this->bolehCekSaldo())
                    <livewire:pages::transaksi.keuangan.saldo-kas.saldo-kas :embedded="true" wire:key="cek-saldo-kas-inner" />
                @endif
            </div>
        </div>
    </x-modal>
</div>
