{{--
    Tabel riwayat pembayaran SATU nota hutang supplier — dipakai bersama Pembayaran Hutang PBF dan
    Non-Medis (modal Proses Pembayaran + jendela Riwayat nota). Variabel dari komponen *-actions:
    $riwayatBayar, $notaDipilih. hapusPembayaran() dijalankan komponen itu (membaca ulang DB, menghapus
    satu kas keluar utuh); bolehHapus sudah memuat cek hak hapus halaman masing-masing. Port sirus 91e41b04a.
--}}
<table class="w-full text-sm">
    <thead class="sticky top-0 z-10 text-left text-muted bg-surface-card dark:bg-gray-800 dark:text-gray-300">
        <tr>
            <th class="px-4 py-2 font-semibold">Tanggal</th>
            <th class="px-4 py-2 font-semibold">Cara Bayar</th>
            <th class="px-4 py-2 font-semibold">Petugas</th>
            <th class="px-4 py-2 font-semibold text-right">Nominal</th>
            <th class="w-16 px-4 py-2 font-semibold text-center">Aksi</th>
        </tr>
    </thead>
    <tbody class="divide-y divide-hairline dark:divide-gray-700">
        @forelse ($riwayatBayar as $row)
            <tr wire:key="riwayat-hutang-{{ $row['id'] }}">
                <td class="px-4 py-2 whitespace-nowrap">
                    <div class="text-muted dark:text-gray-400">{{ $row['tgl'] }}</div>
                    @if ($row['cashoutNo'])
                        <div class="text-xs text-muted dark:text-gray-400">Kas keluar {{ $row['cashoutNo'] }}</div>
                    @endif
                </td>
                <td class="px-4 py-2">
                    <div class="text-ink dark:text-gray-200">{{ $row['cbDesc'] ?: '-' }}</div>
                    <div class="font-mono text-xs text-muted dark:text-gray-400">{{ $row['cbId'] ?: '-' }}</div>
                </td>
                <td class="px-4 py-2 text-muted dark:text-gray-400">{{ $row['petugas'] ?: '-' }}</td>
                <td class="px-4 py-2 font-mono text-right text-ink dark:text-gray-200 whitespace-nowrap">
                    Rp {{ number_format($row['nominal'], 0, ',', '.') }}
                </td>
                <td class="px-4 py-2 text-center">
                    @if ($row['bolehHapus'])
                        @php
                            $notaLain = array_values(array_diff($row['notaSekas'], [$notaDipilih]));
                        @endphp
                        <x-hapus-button action="hapusPembayaran({{ (int) $row['cashoutNo'] }})"
                            title="Hapus Pembayaran (salah bayar)"
                            :message="'Hapus kas keluar No ' . $row['cashoutNo'] . ' tanggal ' . $row['tgl'] . ' (' . ($row['cbDesc'] ?: $row['cbId']) . ')?' . (count($notaLain) ? ' Kas keluar ini JUGA membayar nota ' . implode(', ', $notaLain) . ' — semuanya ikut kembali menjadi hutang.' : '') . ($row['cbDesc'] === 'Saldo DP' ? ' Saldo DP supplier kembali sebesar nilainya.' : ' PERHATIAN: saldo kas pada tanggal tersebut ikut BERUBAH MUNDUR. Pastikan uangnya memang tidak jadi dibayarkan ke supplier.')"
                            confirmText="Ya, hapus pembayaran" />
                    @endif
                    @if ($row['angsuranAwal'])
                        <span class="text-xs text-muted dark:text-gray-400" title="Batalkan lewat menu penerimaan">awal</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="5" class="px-4 py-6 text-sm text-center text-muted-soft dark:text-gray-500">
                    {{ $notaDipilih ? 'Belum ada pembayaran untuk nota ini.' : 'Klik salah satu nota di atas untuk melihat riwayat pembayarannya.' }}
                </td>
            </tr>
        @endforelse
    </tbody>
    @if (!empty($riwayatBayar))
        <tfoot class="border-t border-hairline bg-surface-soft dark:bg-gray-800/50 dark:border-gray-700">
            <tr>
                <td colspan="3" class="px-4 py-2 font-semibold text-muted dark:text-gray-400">Total sudah dibayar</td>
                <td class="px-4 py-2 font-mono font-bold text-right text-brand-green dark:text-brand-lime whitespace-nowrap">
                    Rp {{ number_format(collect($riwayatBayar)->sum('nominal'), 0, ',', '.') }}
                </td>
                <td></td>
            </tr>
        </tfoot>
    @endif
</table>
