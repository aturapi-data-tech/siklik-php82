{{-- Partial coding-anamnesa-rj — mewarisi VARIABEL induk, BUKAN import: kelas dipanggil lewat @use. --}}
@use('App\Support\RiwayatPenyakitPribadi')
{{-- Riwayat Penyakit Sekarang & Dahulu (3d) — pola Rekonsiliasi Obat: LOV + keterangan → Tambah --}}
@foreach ([
    [RiwayatPenyakitPribadi::JENIS_SEKARANG, 'Riwayat Penyakit Sekarang', 'Riwayat Penyakit Sekarang (3d, masih berjalan)', 'codingRiwayatSekarangSnomed', 'lov-coding-riwayat-sekarang'],
    [RiwayatPenyakitPribadi::JENIS_DAHULU, 'Riwayat Penyakit Dahulu', 'Riwayat Penyakit Dahulu (3d, sudah sembuh)', 'codingRiwayatDahuluSnomed', 'lov-coding-riwayat-dahulu'],
] as [$jenis, $label, $judulKoding, $targetLov, $areaLov])
    <div wire:key="coding-riwayat-{{ $jenis }}-{{ $rjNo }}">
        <x-satu-sehat.baris-baca :label="$label" :isi="$koding[$jenis]['teks'] ?? ''"
            :kode="$jenis === RiwayatPenyakitPribadi::JENIS_SEKARANG && filled($koding[$jenis]['teks'] ?? null)
                ? 'teks ini juga dikirim sebagai Riwayat Perjalanan Penyakit (bab 6) · ClinicalImpression SNOMED 312850006' : null" />
        <x-satu-sehat.kotak-coding :judul="$judulKoding">
            @include('pages.transaksi.rj.coding-fhir-rj.anamnesa.tabs.daftar-emr', ['jenisEmr' => $jenis, 'mengode' => $formRiwayat[$jenis]['penyakitEmr'] ?? ''])
            {{-- Isian satu baris: Kode SNOMED | Mulai/Usia | Tambah --}}
            <div class="flex items-end gap-2">
                <div class="flex-1 min-w-0">
                    <livewire:lov.snomed.lov-snomed :target="$targetLov"
                        label="Kode SNOMED Penyakit" valueSet="condition-code"
                        placeholder="Cari penyakit, mis. diabetes, hipertensi..."
                        :search="$formRiwayat[$jenis]['penyakitEmr'] ?? ''"
                        wire:key="coding-lov-{{ $jenis }}-{{ $rjNo }}-{{ $renderVersions[$areaLov] ?? 0 }}" />
                </div>
                <div class="{{ $jenis === RiwayatPenyakitPribadi::JENIS_SEKARANG ? 'w-48' : 'w-32' }} shrink-0">
                    @if ($jenis === RiwayatPenyakitPribadi::JENIS_SEKARANG)
                        <x-input-label value="Mulai Diderita" :required="true" />
                        <div class="flex gap-2 mt-1">
                            <x-text-input wire:model="formRiwayat.{{ $jenis }}.tglMulai" placeholder="dd/mm/yyyy" maxlength="10"
                                :error="$errors->has('formRiwayat.' . $jenis . '.tglMulai')" class="w-full" />
                            <x-now-button wire:click.prevent="$set('formRiwayat.{{ $jenis }}.tglMulai', '{{ now()->format('d/m/Y') }}')" title="Isi tanggal hari ini" />
                        </div>
                    @else
                        <x-input-label value="Usia (tahun)" :required="true" />
                        <x-text-input wire:model="formRiwayat.{{ $jenis }}.usiaTahun" placeholder="mis. 12" maxlength="3"
                            :error="$errors->has('formRiwayat.' . $jenis . '.usiaTahun')" class="w-full mt-1" />
                    @endif
                </div>
                <div class="shrink-0">
                    <x-primary-button type="button" wire:click="tambahRiwayat('{{ $jenis }}')" wire:loading.attr="disabled"
                        wire:target="tambahRiwayat" class="!py-2.5"><x-ikon nama="tambah" /> Tambah</x-primary-button>
                </div>
            </div>
            <x-input-error :messages="$errors->get('formRiwayat.' . $jenis . '.snomedCode')" />
            <x-input-error :messages="$errors->get('formRiwayat.' . $jenis . '.tglMulai')" />
            <x-input-error :messages="$errors->get('formRiwayat.' . $jenis . '.usiaTahun')" />

            <x-modul-dokumen.tabel-daftar :kolom="['Kode SNOMED', 'Keterangan' => 'w-36', 'Petugas' => 'w-44', 'Aksi' => 'text-center w-14']">
                @forelse ($koding[$jenis]['snomedList'] ?? [] as $index => $riwayatPenyakit)
                    <tbody wire:key="coding-riwayat-baris-{{ $jenis }}-{{ $rjNo }}-{{ $riwayatPenyakit['snomedCode'] ?? $index }}" class="border-b border-hairline dark:border-gray-700">
                        <tr class="align-top hover:bg-surface-soft dark:hover:bg-gray-800/60">
                            <td class="px-4 py-3">
                                <div class="ds-td-strong">{{ RiwayatPenyakitPribadi::namaBaris($riwayatPenyakit) }}</div>
                                <div class="text-muted dark:text-gray-400">{{ $riwayatPenyakit['snomedDisplayEn'] ?? '' }} · <span class="font-mono">{{ $riwayatPenyakit['snomedCode'] ?? '' }}</span></div>
                            </td>
                            <td class="px-4 py-3">{{ RiwayatPenyakitPribadi::keteranganBaris($riwayatPenyakit) }}</td>
                            <td class="px-4 py-3">
                                @if (filled($riwayatPenyakit['petugasCatat'] ?? null))
                                    <div class="ds-td-strong">{{ $riwayatPenyakit['petugasCatat'] }}</div>
                                    <div class="text-muted dark:text-gray-400">{{ $riwayatPenyakit['tglCatat'] ?? '' }}</div>
                                @else
                                    <span class="text-muted-soft">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center">
                                <x-hapus-button :action="'hapusRiwayat(\'' . $jenis . '\', ' . $index . ')'" title="Hapus Kode"
                                    :message="'Hapus ' . RiwayatPenyakitPribadi::namaBaris($riwayatPenyakit) . ' dari daftar riwayat penyakit?'" />
                            </td>
                        </tr>
                    </tbody>
                @empty
                    <x-modul-dokumen.baris-kosong :kolom="4" pesan="Belum ada kode riwayat penyakit (opsional)" />
                @endforelse
            </x-modul-dokumen.tabel-daftar>
        </x-satu-sehat.kotak-coding>
    </div>
@endforeach
