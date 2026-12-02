@props(['huruf' => 'S', 'judul' => ''])
{{-- Judul kelompok SOAP di EMR RJ (pola sirus emr-rj-isi): S Anamnesa, O Pemeriksaan, N Penilaian,
     A Diagnosa, P Perencanaan, R Rekam Medis — warna sama dengan layar Coding SATUSEHAT. --}}
@php
    $warna = [
        'S' => ['bg-blue-100 border-blue-200 dark:bg-blue-900/30 dark:border-blue-800', 'text-blue-700 dark:text-blue-300'],
        'O' => ['bg-emerald-100 border-emerald-200 dark:bg-emerald-900/30 dark:border-emerald-800', 'text-emerald-700 dark:text-emerald-300'],
        'N' => ['bg-purple-100 border-purple-200 dark:bg-purple-900/30 dark:border-purple-800', 'text-purple-700 dark:text-purple-300'],
        'A' => ['bg-amber-100 border-amber-200 dark:bg-amber-900/30 dark:border-amber-800', 'text-amber-700 dark:text-amber-300'],
        'P' => ['bg-rose-100 border-rose-200 dark:bg-rose-900/30 dark:border-rose-800', 'text-rose-700 dark:text-rose-300'],
        'R' => ['bg-gray-100 border-gray-200 dark:bg-gray-800 dark:border-gray-700', 'text-gray-700 dark:text-gray-300'],
    ][$huruf] ?? ['bg-gray-100 border-gray-200', 'text-gray-700'];
@endphp
<div {{ $attributes->merge(['class' => 'mb-2 p-2 flex items-center gap-2 rounded-t-lg border ' . $warna[0]]) }}>
    <span class="inline-flex items-center justify-center w-8 h-8 text-base font-bold bg-white rounded-full dark:bg-gray-900 {{ $warna[1] }}">{{ $huruf }}</span>
    <span class="text-base font-semibold text-gray-700 dark:text-gray-200">{{ $judul }}</span>
</div>
