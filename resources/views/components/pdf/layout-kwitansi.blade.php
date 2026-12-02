{{-- resources/views/components/pdf/layout-kwitansi.blade.php --}}
@props([
    'title' => null,
    // Kode formulir RM (mis. "RM-02.01 · Rev.0") — kiri bawah tiap halaman bila diisi.
    'kode' => null,
    'data' => [],
])
@php
    $manifestPath = public_path('build/manifest.json');
    $pdfCss = null;
    if (file_exists($manifestPath)) {
        $manifest = json_decode(file_get_contents($manifestPath), true);
        $pdfCss = $manifest['resources/css/app.css']['file'] ?? null;
    }
@endphp
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>{{ $title ?? 'Kwitansi' }}</title>
    <style>
        @page {
            width: 105mm;
            height: 148.5mm;
            margin: 0;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            font-size: 9px;
            font-family: sans-serif;
        }

        .kwitansi-wrapper {
            padding: 6mm 8mm;
        }

        /* ── KAKI CETAKAN (pojok bawah tiap halaman): kode kiri · tanggal & pencetak kanan ── */
        .kode-formulir,
        .dicetak-oleh {
            position: fixed;
            bottom: 2mm;
            font-size: 6px;
            color: #6b7280;
        }

        .kode-formulir {
            left: 8mm;
        }

        .dicetak-oleh {
            right: 8mm;
            text-align: right;
        }

        {!! $pdfCss ? file_get_contents(public_path('build/' . $pdfCss)) : '' !!}
    </style>
</head>

<body>
    {{-- KAKI CETAKAN — SETIAP halaman (port sirus, 2 Des 2026): kode formulir RM kiri bila ada; kanan
         "Dicetak: … oleh <user>" SELALU. Pasangannya Log Cetak (App\Support\LogCetak). --}}
    @if (filled($kode))
        <div class="kode-formulir">{{ $kode }}</div>
    @endif
    <div class="dicetak-oleh">
        Dicetak: {{ \Carbon\Carbon::now(config('app.timezone'))->format('d/m/Y H:i:s') }}
        @if (filled($pencetak = auth()->user()?->myuser_name ?: auth()->user()?->name))
            oleh {{ $pencetak }}
        @endif
    </div>
    <div class="kwitansi-wrapper">

        {{-- KOP: Identitas + Judul sejajar --}}
        <table class="w-full border-collapse">
            <tr>
                <td class="align-middle">
                    <x-logo.identitas-horisontal :showGaris="false" />
                </td>
                <td
                    class="align-middle text-right text-[14px] font-bold uppercase tracking-wide w-auto whitespace-nowrap text-gray-900">
                    {{ $title ?? 'Kwitansi Pembayaran' }}
                </td>
            </tr>
        </table>

        {{-- Garis --}}
        <div class="mt-0.5 border-t border-gray-400"></div>

        {{-- Konten utama (dari blade view) --}}
        {{ $slot }}

    </div>
</body>

</html>
