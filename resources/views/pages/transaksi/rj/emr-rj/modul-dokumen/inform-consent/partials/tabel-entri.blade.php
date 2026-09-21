{{-- Partial: tabel-entri — dipakai ⚡rm-inform-consent-rj-actions.blade.php lewat @include; variabel & $this milik komponen induk. --}}
{{-- ══ DAFTAR ENTRI TERSIMPAN (layar daftar) ══
     Komponen baku x-modul-dokumen.{tabel-daftar, status-ttd, status-entri, aksi-entri, baris-kosong}:
     tanpa kolom No, kolom pertama panah rincian, entri TERBARU DI ATAS (daftarEntri()),
     sel Aksi satu baris rata kanan dengan kelompok berisiko dipisah garis (Gate di komponen,
     guard server tetap di method). --}}
@unless ($this->diForm())
<x-modul-dokumen.tabel-daftar :kolom="['', 'Tanggal', 'Tindakan', 'Persetujuan', 'Petugas (TTD)', 'Status', 'Aksi' => 'ds-c']">
    @forelse ($this->daftarEntri() as $entri)
        @php
            $entriTgl = $entri['signatureDate'] ?? '';
            $entriIsFinal = $this->entriFinal($entri);
        @endphp

        {{-- Satu <tbody> per entri: baris ringkas + baris rincian yang mulai TERTUTUP (x-data di tbody). --}}
        <tbody wire:key="ic-entri-{{ $loop->index }}-{{ $entriTgl }}" x-data="{ open: false }">
            <tr class="cursor-pointer {{ $editingKey && $editingKey === $entriTgl ? 'bg-brand-lime/10 dark:bg-brand-lime/5' : '' }}" @click="open = !open">
                <td class="ds-c">
                    <svg class="w-4 h-4 transition-transform text-muted" :class="{ 'rotate-90': open }"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                    </svg>
                </td>
                <td class="ds-td-token">{{ $entriTgl ?: '-' }}</td>
                <td class="ds-td-strong">{{ Str::limit($entri['tindakan'] ?? '-', 50) }}</td>
                <td>
                    @if (($entri['agreement'] ?? '1') === '1')
                        <x-badge variant="success">Menyetujui</x-badge>
                    @else
                        <x-badge variant="danger">Menolak</x-badge>
                    @endif
                </td>
                <td>
                    {{-- Nama petugas hanya dikirim bila entri final (aturan #8) --}}
                    <x-modul-dokumen.status-ttd :nama="$entriIsFinal ? ($entri['dokter'] ?? '') : ''" />
                </td>
                <td><x-modul-dokumen.status-entri :final="$entriIsFinal" /></td>
                <td class="whitespace-nowrap" @click.stop>
                    <x-modul-dokumen.aksi-entri kunci="{{ $entriTgl }}" :final="$entriIsFinal" :terkunci="$isFormLocked"
                        judulBukaKunci="Buka Kunci Inform Consent"
                        pesanBukaKunci="TTD pemberi informasi akan dicabut & entri kembali menjadi draft untuk dikoreksi. TTD pasien/wali dan saksi tetap dipertahankan. Lanjutkan?"
                        judulHapus="Hapus Inform Consent"
                        konfirmasiHapus="Entri Inform Consent ini akan dihapus beserta tanda tangannya. Lanjutkan?" />
                </td>
            </tr>

            {{-- Baris rincian — ringkasan isian yang tidak muat di kolom --}}
            <tr x-show="open" x-cloak>
                <td colspan="7">
                    <dl class="grid grid-cols-1 gap-x-6 gap-y-2 md:grid-cols-2">
                        <div>
                            <dt class="ds-caption-up">Diagnosa</dt>
                            <dd class="text-muted">{{ $entri['diagnosa'] ?: '-' }}</dd>
                        </div>
                        <div>
                            <dt class="ds-caption-up">Komplikasi</dt>
                            <dd class="text-muted">{{ $entri['komplikasi'] ?: '-' }}</dd>
                        </div>
                        <div>
                            <dt class="ds-caption-up">Tujuan Tindakan</dt>
                            <dd class="text-muted">{{ $entri['tujuan'] ?: '-' }}</dd>
                        </div>
                        <div>
                            <dt class="ds-caption-up">Risiko Tindakan</dt>
                            <dd class="text-muted">{{ $entri['resiko'] ?: '-' }}</dd>
                        </div>
                        <div>
                            <dt class="ds-caption-up">Alternatif Tindakan</dt>
                            <dd class="text-muted">{{ $entri['alternatif'] ?: '-' }}</dd>
                        </div>
                        <div>
                            <dt class="ds-caption-up">PPA</dt>
                            <dd class="text-muted">{{ $entri['petugasPemeriksa'] ?: '-' }}</dd>
                        </div>
                        <div>
                            <dt class="ds-caption-up">Pasien / Wali</dt>
                            <dd class="text-muted">
                                {{ $entri['wali'] ?: '-' }}
                                @if (!empty($entri['waliHubungan']))
                                    ({{ $entri['waliHubungan'] }})
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="ds-caption-up">Saksi</dt>
                            <dd class="text-muted">{{ $entri['saksi'] ?: '-' }}</dd>
                        </div>
                        <div>
                            <dt class="ds-caption-up">TTD Pasien/Wali</dt>
                            <dd><x-modul-dokumen.status-ttd :sudah="!empty($entri['signature'])" :waktu="$entri['signatureDate'] ?? null" gaya="biasa" /></dd>
                        </div>
                        <div>
                            <dt class="ds-caption-up">Pemberi Informasi (TTD)</dt>
                            <dd><x-modul-dokumen.status-ttd :nama="$entriIsFinal ? ($entri['dokter'] ?? '') : ''" :waktu="$entriIsFinal ? ($entri['dokterDate'] ?? null) : null" gaya="biasa" /></dd>
                        </div>
                    </dl>
                </td>
            </tr>
        </tbody>
    @empty
        <x-modul-dokumen.baris-kosong :kolom="7" />
    @endforelse
</x-modul-dokumen.tabel-daftar>
@endunless
