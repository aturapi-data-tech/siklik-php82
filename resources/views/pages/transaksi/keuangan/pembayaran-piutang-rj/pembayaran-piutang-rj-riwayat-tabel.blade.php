{{--
    Tabel riwayat pembayaran — dipakai bersama modal Proses Pembayaran dan jendela Riwayat satu nota
    (tombol "Riwayat" di daftar, termasuk nota LUNAS lewat piutang). Variabel dari komponen
    pembayaran-piutang-rj-actions: $riwayatBayar. cetakRiwayat / hapusRiwayat membaca ulang DB.
--}}
<table class="w-full text-sm">
    <thead class="sticky top-0 z-10 text-left text-muted bg-surface-card dark:bg-gray-800 dark:text-gray-300">
        <tr>
            <th class="px-4 py-2 font-semibold">Tanggal</th>
            <th class="px-4 py-2 font-semibold">No RJ</th>
            <th class="px-4 py-2 font-semibold">Cara Bayar</th>
            <th class="px-4 py-2 font-semibold">Kasir</th>
            <th class="px-4 py-2 font-semibold text-right">Nominal</th>
            <th class="w-28 px-4 py-2 font-semibold text-center">Aksi</th>
        </tr>
    </thead>
    <tbody class="divide-y divide-hairline dark:divide-gray-700">
        @forelse ($riwayatBayar as $row)
            <tr wire:key="riwayat-piutang-{{ $row['id'] }}">
                <td class="px-4 py-2 whitespace-nowrap">
                    <div class="text-muted dark:text-gray-400">{{ $row['tgl'] }}</div>
                    <x-badge :variant="$row['label'] === 'Piutang' ? 'brand' : 'gray'">{{ $row['label'] }}</x-badge>
                </td>
                <td class="px-4 py-2 font-mono">{{ $row['rjNo'] }}</td>
                <td class="px-4 py-2">
                    <div class="text-ink dark:text-gray-200">{{ $row['cbDesc'] ?: '-' }}</div>
                    <div class="font-mono text-xs text-muted dark:text-gray-400">{{ $row['cbId'] ?: '-' }}</div>
                </td>
                <td class="px-4 py-2 text-muted dark:text-gray-400">{{ $row['kasir'] ?: '-' }}</td>
                <td class="px-4 py-2 font-mono text-right text-ink dark:text-gray-200 whitespace-nowrap">
                    Rp {{ number_format($row['nominal'], 0, ',', '.') }}
                </td>
                <td class="px-4 py-2">
                    <div class="flex items-center justify-center gap-1">
                        @if ($row['kapitasi'])
                            <span class="text-xs text-muted dark:text-gray-400" title="Ditutup lewat Pelunasan Kapitasi BPJS — dibatalkan per proses di Riwayat Pelunasan halaman itu">Kapitasi</span>
                        @else
                            <x-cetak-button wire:click="cetakRiwayat({{ (int) $row['id'] }})"
                                title="Cetak ulang kwitansi pembayaran ini" />
                        @endif
                        @can('keuangan.pembayaran-piutang-rj.hapus')
                            @if ($row['bolehHapus'])
                                <x-hapus-button action="hapusRiwayat({{ (int) $row['id'] }})"
                                    title="Hapus Pembayaran (salah bayar)"
                                    :message="'Hapus pembayaran Rp ' . number_format($row['nominal'], 0, ',', '.') . ' tanggal ' . $row['tgl'] . ' (' . ($row['cbDesc'] ?: $row['cbId']) . ') untuk nota RJ ' . $row['rjNo'] . '? Nota kembali menjadi piutang. PERHATIAN: saldo kas pada tanggal tersebut ikut BERUBAH MUNDUR. Pastikan uangnya memang tidak diterima.'"
                                    confirmText="Ya, hapus pembayaran" />
                            @endif
                        @endcan
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="px-4 py-6 text-sm text-center text-muted-soft dark:text-gray-500">
                    Belum ada pembayaran.
                </td>
            </tr>
        @endforelse
    </tbody>
</table>
@if (!empty($riwayatBayar))
    <div class="flex justify-between px-4 py-2 text-sm border-t border-hairline bg-surface-soft dark:bg-gray-800/50 dark:border-gray-700">
        <span class="font-semibold text-muted dark:text-gray-400">Total sudah dibayar</span>
        <span class="font-mono font-bold text-brand-green dark:text-brand-lime">Rp {{ number_format(collect($riwayatBayar)->sum('nominal'), 0, ',', '.') }}</span>
    </div>
@endif
