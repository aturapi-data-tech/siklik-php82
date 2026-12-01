{{-- Kwitansi Pembayaran Piutang RJ (port sirus dd89e5285, jalur RJ saja).
     Data dirakit di pembayaran-piutang-rj-actions::kwitansiPembayaran() dari hasil alokasi FIFO
     (atau satu baris kas saat cetak ulang). --}}
<x-pdf.layout-kwitansi :title="$data['judul']">

    @php
        $pasien = $data['pasien'];

        // Terbilang rupiah — siklik belum punya App\Support\Terbilang; cukup lokal di cetakan ini.
        $terbilang = function (int $angka) use (&$terbilang): string {
            $satuan = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
            if ($angka < 12) {
                return $satuan[$angka];
            }
            if ($angka < 20) {
                return $terbilang($angka - 10) . ' belas';
            }
            if ($angka < 100) {
                return $terbilang(intdiv($angka, 10)) . ' puluh' . ($angka % 10 ? ' ' . $terbilang($angka % 10) : '');
            }
            if ($angka < 200) {
                return 'seratus' . ($angka % 100 ? ' ' . $terbilang($angka % 100) : '');
            }
            if ($angka < 1000) {
                return $terbilang(intdiv($angka, 100)) . ' ratus' . ($angka % 100 ? ' ' . $terbilang($angka % 100) : '');
            }
            if ($angka < 2000) {
                return 'seribu' . ($angka % 1000 ? ' ' . $terbilang($angka % 1000) : '');
            }
            if ($angka < 1000000) {
                return $terbilang(intdiv($angka, 1000)) . ' ribu' . ($angka % 1000 ? ' ' . $terbilang($angka % 1000) : '');
            }
            if ($angka < 1000000000) {
                return $terbilang(intdiv($angka, 1000000)) . ' juta' . ($angka % 1000000 ? ' ' . $terbilang($angka % 1000000) : '');
            }

            return $terbilang(intdiv($angka, 1000000000)) . ' miliar' . ($angka % 1000000000 ? ' ' . $terbilang($angka % 1000000000) : '');
        };
        $totalBayar = (int) $data['total'];
        $teksTerbilang = $totalBayar > 0 ? ucfirst(trim($terbilang($totalBayar))) . ' rupiah' : 'Nol rupiah';
    @endphp

    {{-- IDENTITAS (kiri) + DATA PEMBAYARAN (kanan) — tabel, dompdf tak dukung flex/grid --}}
    <table class="w-full mb-2" cellpadding="0" cellspacing="0">
        <tr>
            <td class="w-1/2 align-top">
                @if ($pasien)
                    <x-pdf.identitas-pasien
                        :rm="$pasien->reg_no"
                        :nama="$pasien->reg_name"
                        :jenisKelamin="($pasien->sex ?? '') === 'L' ? 'Laki-laki' : (($pasien->sex ?? '') === 'P' ? 'Perempuan' : null)"
                        :tempatLahir="$pasien->birth_place"
                        :tglLahir="$pasien->birth_date"
                        :umur="$data['umur']"
                        :alamat="$pasien->address"
                        class="w-full text-[8px]" />
                @endif
            </td>

            <td class="w-1/2 pl-2 align-top">
                <table class="w-full" cellpadding="0" cellspacing="0">
                    <tr>
                        <td class="py-0 text-[8px] text-gray-500 whitespace-nowrap align-top">Tgl Bayar</td>
                        <td class="py-0 text-[8px] px-1 align-top">:</td>
                        <td class="py-0 text-[8px] font-bold">{{ $data['tanggal'] }}</td>
                    </tr>
                    <tr>
                        <td class="py-0 text-[8px] text-gray-500 whitespace-nowrap align-top">Cara Bayar</td>
                        <td class="py-0 text-[8px] px-1 align-top">:</td>
                        <td class="py-0 text-[8px]">{{ $data['cbDesc'] ?? '-' }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- UNTUK PEMBAYARAN — keterangan kasir ditonjolkan; kosong = kalimat umum. --}}
    <div class="mb-2 px-2 py-1 border border-gray-400 rounded text-[8px] text-gray-900">
        <span class="text-gray-500">Untuk pembayaran:</span>
        <strong class="text-[9px]">{{ filled($data['keterangan']) ? $data['keterangan'] : 'Tagihan biaya pelayanan rawat jalan yang belum lunas' }}</strong>
    </div>

    {{-- RINCIAN NOTA — urut FIFO (nota terlama dilunasi lebih dulu) --}}
    <table class="w-full mb-1 text-[8px]" cellpadding="0" cellspacing="0">
        <thead>
            <tr class="border-t border-b border-gray-400">
                <th class="w-5 py-0 font-semibold text-left text-gray-900">No.</th>
                <th class="py-0 font-semibold text-left text-gray-900">Keterangan</th>
                <th class="py-0 font-semibold text-right text-gray-900 w-14">Dibayar</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['rincian'] as $indeks => $row)
                <tr class="border-b border-gray-100">
                    <td class="py-0 text-gray-700 align-top">{{ $indeks + 1 }}.</td>
                    <td class="py-0 text-gray-900 align-top">
                        {{ $row['jenis'] ?? ($row['lunas'] ? 'Pelunasan' : 'Angsuran') }} tagihan Rawat Jalan No. {{ $row['rjNo'] }}
                        <span class="text-gray-500">(kunjungan {{ \Illuminate\Support\Str::before($row['tgl'], ' ') ?: '-' }})</span>
                    </td>
                    <td class="py-0 text-right text-gray-900 align-top tabular-nums">
                        {{ number_format($row['dibayar'], 0, ',', '.') }}
                    </td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="border-t-2 border-gray-400">
                <td colspan="2" class="pt-1 pb-1 pr-2 font-bold text-[8px] text-right text-gray-900">Total Dibayar</td>
                <td class="pt-1 pb-1 font-bold text-[9px] text-right tabular-nums text-gray-900">
                    Rp {{ number_format($totalBayar, 0, ',', '.') }}
                </td>
            </tr>
        </tfoot>
    </table>

    {{-- TERBILANG --}}
    <div class="mb-2 px-2 py-1 bg-gray-50 border border-gray-400 rounded text-[7px] text-gray-700 italic">
        Terbilang:
        <strong class="text-gray-900 not-italic">{{ $teksTerbilang }}</strong>
    </div>

    {{-- TANDA TANGAN --}}
    <table class="w-full mt-2 text-[8px]" cellpadding="0" cellspacing="0">
        <tr>
            <td class="w-5/12 text-center align-bottom">
                <p class="mb-6 text-gray-700">Kasir</p>
                <div class="inline-block pt-1 border-t border-gray-300" style="min-width:80px;">
                    <span class="text-gray-900">{{ $data['kasirName'] ?: '( ................................ )' }}</span>
                </div>
            </td>

            <td class="w-2/12"></td>

            <td class="w-5/12 text-center align-bottom">
                <p class="text-gray-700">{{ filled($data['kota']) ? $data['kota'] . ', ' : '' }}{{ $data['tglCetak'] }}</p>
                <p class="mb-6 text-gray-700">Pasien / Wali</p>
                <div class="inline-block pt-1 border-t border-gray-300" style="min-width:80px;">
                    <span class="text-gray-900">{{ $pasien->reg_name ?? '( ................................ )' }}</span>
                </div>
            </td>
        </tr>
    </table>

    {{-- FOOTER --}}
    <div class="mt-2 pt-1 border-t border-gray-400 text-[6px] text-gray-700">
        @if ($data['cetakUlang'] ?? false)
            <strong>CETAK ULANG</strong> —
        @endif
        Dicetak oleh: {{ $data['cetakOleh'] }} — {{ $data['tglCetak'] }}, pukul {{ $data['jamCetak'] }}
    </div>

</x-pdf.layout-kwitansi>
