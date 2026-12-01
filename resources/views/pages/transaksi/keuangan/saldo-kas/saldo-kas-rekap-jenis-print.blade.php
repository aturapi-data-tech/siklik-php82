{{-- resources/views/pages/transaksi/keuangan/saldo-kas/saldo-kas-rekap-jenis-print.blade.php
     Port sirus c167fb7a7 — rekap kas per jenis transaksi (tanpa pemecahan shift: siklik tak bershift).
     Data disusun di cetakPerJenis() / kepalaCetak() — di sini hanya format angka. --}}

<x-pdf.layout-a4-with-out-background title="REKAP KAS PER JENIS TRANSAKSI">

    @php
        $formatAngka = fn($nilai) => number_format((float) $nilai, 0, ',', '.');
        $namaKlinik = $identitas->int_name ?? config('app.name');
        $alamatKlinik = trim(($identitas->int_address ?? '') . (!empty($identitas->int_city) ? ', ' . $identitas->int_city : ''));
    @endphp

    {{-- ── KOP RINGKAS (SKMST_IDENTITASES) ── --}}
    <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:8px; font-size:11px;">
        <tr>
            <td style="font-weight:bold; font-size:12px;">{{ $namaKlinik }}</td>
            <td style="text-align:right; color:#555;">{{ $alamatKlinik }}</td>
        </tr>
        @if (!empty($identitas->int_phone1))
            <tr>
                <td colspan="2" style="text-align:right; color:#555;">Telp. {{ $identitas->int_phone1 }}</td>
            </tr>
        @endif
    </table>

    {{-- ── INFO AKUN & PERIODE ── --}}
    <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:10px; font-size:11px;">
        <tr>
            <td style="width:75px; color:#555; padding:1px 0;">Akun Kas</td>
            <td style="width:8px;">:</td>
            <td style="font-weight:bold;">{{ $accId }} — {{ $accDesc }}</td>
            <td style="width:70px; color:#555;">Tampilan</td>
            <td style="width:8px;">:</td>
            <td style="font-weight:bold; width:120px;">{{ $modeLabel }}</td>
        </tr>
        <tr>
            <td style="color:#555; padding:1px 0;">Cara Bayar</td>
            <td>:</td>
            <td style="font-weight:bold;">{{ $cbId }} — {{ $cbDesc }}</td>
            <td style="color:#555;">Dicetak</td>
            <td>:</td>
            <td>{{ $dicetakPada }}</td>
        </tr>
        <tr>
            <td style="color:#555; padding:1px 0;">Periode</td>
            <td>:</td>
            <td colspan="4" style="font-weight:bold;">{{ $periodeLabel }}</td>
        </tr>
    </table>

    {{-- ── RINGKASAN ── --}}
    <table width="100%" cellpadding="5" cellspacing="0" style="margin-bottom:10px; font-size:11px; border-collapse:collapse; text-align:center;">
        <tr>
            <td style="border:1px solid #999; background:#f3f4f6; width:25%;">Saldo Awal<br><b>{{ $formatAngka($saldoAwal) }}</b></td>
            <td style="border:1px solid #999; background:#eff6ff; width:25%;">Debit<br><b>{{ $formatAngka($totalDebit) }}</b></td>
            <td style="border:1px solid #999; background:#fff1f2; width:25%;">Kredit<br><b>{{ $formatAngka($totalKredit) }}</b></td>
            <td style="border:1px solid #999; background:#ecfdf5; width:25%;">Saldo Akhir<br><b style="font-size:12px;">{{ $formatAngka($saldoAkhir) }}</b></td>
        </tr>
    </table>

    {{-- ── TABEL PER JENIS ── --}}
    <table width="100%" cellpadding="4" cellspacing="0" style="font-size:10px; border-collapse:collapse;">
        <thead>
            <tr style="background:#f3f4f6;">
                <th style="border:1px solid #999; text-align:center; width:24px;">NO</th>
                <th style="border:1px solid #999; text-align:left;">JENIS TRANSAKSI</th>
                <th style="border:1px solid #999; text-align:right; width:50px;">JML TRX</th>
                <th style="border:1px solid #999; text-align:right; width:90px;">DEBIT</th>
                <th style="border:1px solid #999; text-align:right; width:90px;">KREDIT</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td colspan="4" style="border:1px solid #999; font-style:italic; color:#555;">Saldo per {{ $saldoAwalTgl }}</td>
                <td style="border:1px solid #999; text-align:right; font-weight:bold;">{{ $formatAngka($saldoAwal) }}</td>
            </tr>

            @foreach ($rekapJenisList as $nomor => $rekap)
                <tr>
                    <td style="border:1px solid #999; text-align:center;">{{ $nomor + 1 }}</td>
                    <td style="border:1px solid #999;">{{ $rekap->jenis }}</td>
                    <td style="border:1px solid #999; text-align:right;">{{ $rekap->jumlah }}</td>
                    <td style="border:1px solid #999; text-align:right;">{{ $rekap->debit > 0 ? $formatAngka($rekap->debit) : '—' }}</td>
                    <td style="border:1px solid #999; text-align:right;">{{ $rekap->kredit > 0 ? $formatAngka($rekap->kredit) : '—' }}</td>
                </tr>
            @endforeach

            <tr style="background:#ecfdf5;">
                <td colspan="2" style="border:1px solid #999; font-weight:bold;">TOTAL</td>
                <td style="border:1px solid #999; text-align:right; font-weight:bold;">{{ $jumlahTrx }}</td>
                <td style="border:1px solid #999; text-align:right; font-weight:bold;">{{ $formatAngka($totalDebit) }}</td>
                <td style="border:1px solid #999; text-align:right; font-weight:bold;">{{ $formatAngka($totalKredit) }}</td>
            </tr>
            <tr style="background:#ecfdf5;">
                <td colspan="4" style="border:1px solid #999; font-weight:bold;">SALDO PER {{ $sampaiLabel }}</td>
                <td style="border:1px solid #999; text-align:right; font-weight:bold; font-size:11px;">{{ $formatAngka($saldoAkhir) }}</td>
            </tr>
        </tbody>
    </table>

</x-pdf.layout-a4-with-out-background>
