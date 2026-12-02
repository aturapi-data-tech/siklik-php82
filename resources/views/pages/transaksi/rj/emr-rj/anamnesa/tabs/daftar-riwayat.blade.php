{{-- Entry riwayat penyakit BERSTRUKTUR (model SATUSEHAT Playbook RJ bab 3d/3e) — penyakit ditulis teks,
     kode SNOMED-nya diisi TERPISAH di layar Coding SATUSEHAT. Parameter: $jenis = sekarang | dahulu | keluarga.
     Mewarisi variabel induk rm-anamnesa-rj-actions ($dataDaftarPoliRJ, $riwayatInput, $isFormLocked). --}}
@php
    $nodeRiwayat = ['sekarang' => 'riwayatPenyakitSekarangUmum', 'dahulu' => 'riwayatPenyakitDahulu', 'keluarga' => 'riwayatPenyakitKeluarga'][$jenis];
    $daftarRiwayat = $dataDaftarPoliRJ['anamnesa'][$nodeRiwayat]['daftar'] ?? [];
    $kodeRiwayat = $dataDaftarPoliRJ['anamnesa'][$nodeRiwayat]['snomedList'] ?? [];
    $judulFrame = [
        'sekarang' => 'Penyakit yang Sedang Diderita',
        'dahulu' => 'Riwayat Penyakit Dahulu',
        'keluarga' => 'Riwayat Penyakit Keluarga',
    ][$jenis] . (count($daftarRiwayat) ? ' (' . count($daftarRiwayat) . ')' : '');
    $petunjuk = [
        'sekarang' => 'Penyakit yang masih berjalan, mis. hipertensi, diabetes.',
        'dahulu' => 'Penyakit yang pernah diderita & sudah sembuh.',
        'keluarga' => 'Dari siapa (ayah/ibu/…) dan penyakit apa.',
    ][$jenis];
    $teksCatatan = trim((string) ($dataDaftarPoliRJ['anamnesa'][$nodeRiwayat][$nodeRiwayat] ?? ''));
@endphp
{{-- Satu frame buka-tutup per jenis: tertutup bila kosong, terbuka bila sudah ada isinya. --}}
<x-border-form :title="$judulFrame" :collapsible="true" padding="p-3" :open="count($daftarRiwayat) > 0 || ($jenis === 'dahulu' && $teksCatatan !== '')"
    wire:key="frame-riwayat-{{ $jenis }}">
<div class="space-y-2">
    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $petunjuk }} Kode SATUSEHAT diisi di Coding SATUSEHAT.</p>
    @unless ($isFormLocked)
        {{-- Isian satu baris: [Hubungan] Penyakit | Mulai/Usia/Keterangan | Tambah --}}
        <div class="flex items-end gap-2">
            @if ($jenis === 'keluarga')
                <div class="w-36 shrink-0">
                    <x-input-label value="Hubungan" :required="true" />
                    <x-select-input wire:model="riwayatInput.keluarga.hubungan" class="w-full mt-1">
                        <option value="">— pilih —</option>
                        @foreach (\App\Support\RiwayatPenyakitKeluarga::HUBUNGAN as $kodeHubungan => $hubungan)
                            <option value="{{ $kodeHubungan }}">{{ $hubungan['label'] }}</option>
                        @endforeach
                    </x-select-input>
                </div>
            @endif
            <div class="flex-1 min-w-0">
                <x-input-label value="Penyakit" :required="true" />
                <x-text-input wire:model="riwayatInput.{{ $jenis }}.penyakit" maxlength="200"
                    wire:keydown.enter.prevent="tambahRiwayat('{{ $jenis }}')"
                    placeholder="{{ $jenis === 'keluarga' ? 'Mis. diabetes' : 'Mis. hipertensi, TBC paru' }}" class="w-full mt-1" />
            </div>
            @if ($jenis === 'sekarang')
                <div class="w-44 shrink-0">
                    <x-input-label value="Mulai Diderita" />
                    <div class="flex gap-1 mt-1">
                        <x-text-input wire:model="riwayatInput.sekarang.tglMulai" placeholder="dd/mm/yyyy" maxlength="10"
                            :error="$errors->has('riwayatInput.sekarang.tglMulai')" class="w-full" />
                        <x-now-button wire:click.prevent="setTglMulaiSekarang" title="Isi tanggal hari ini" />
                    </div>
                </div>
            @elseif ($jenis === 'dahulu')
                <div class="w-28 shrink-0">
                    <x-input-label value="Usia (tahun)" />
                    <x-text-input wire:model="riwayatInput.dahulu.usiaTahun" type="number" min="0" max="120" placeholder="Mis. 12" class="w-full mt-1" />
                </div>
            @else
                <div class="flex-1 min-w-0">
                    <x-input-label value="Keterangan" />
                    <x-text-input wire:model="riwayatInput.keluarga.keterangan" maxlength="200" placeholder="Mis. sejak 10 th" class="w-full mt-1" />
                </div>
            @endif
            <x-secondary-button type="button" wire:click="tambahRiwayat('{{ $jenis }}')" wire:loading.attr="disabled"
                wire:target="tambahRiwayat('{{ $jenis }}')" class="shrink-0" title="Tambah ke daftar"><x-ikon nama="tambah" /> Tambah</x-secondary-button>
        </div>
        <x-input-error :messages="$errors->get('riwayatInput.sekarang.tglMulai')" />
    @endunless

    <div class="overflow-x-auto bg-white border border-gray-200 rounded-lg dark:border-gray-700 dark:bg-gray-900">
        <table class="ds-table ds-table-entri">
            <thead>
                <tr>
                    @if ($jenis === 'keluarga')<th>Hubungan</th>@endif
                    <th>Penyakit</th>
                    <th>{{ ['sekarang' => 'Mulai', 'dahulu' => 'Usia', 'keluarga' => 'Ket.'][$jenis] }}</th>
                    <th class="w-14 ds-c">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($daftarRiwayat as $baris)
                    @php $sudahDikode = collect($kodeRiwayat)->contains(fn($k) => ($k['idEmr'] ?? '') === ($baris['id'] ?? '')); @endphp
                    <tr wire:key="riwayat-{{ $jenis }}-{{ $baris['id'] ?? $loop->index }}">
                        @if ($jenis === 'keluarga')
                            <td>{{ \App\Support\RiwayatPenyakitKeluarga::labelHubungan($baris['hubungan'] ?? null) }}</td>
                        @endif
                        <td class="ds-td-strong">
                            {{ $baris['penyakit'] ?? '-' }}
                            <div class="text-[11px] font-normal {{ $sudahDikode ? 'text-brand-green' : 'text-gray-400' }}">
                                {{ $sudahDikode ? '✓ sudah dikode SATUSEHAT' : 'belum dikode' }}</div>
                        </td>
                        <td>{{ $jenis === 'keluarga' ? ($baris['keterangan'] ?: '-') : (['sekarang' => $baris['tglMulai'] ?? '', 'dahulu' => filled($baris['usiaTahun'] ?? null) ? $baris['usiaTahun'] . ' th' : ''][$jenis] ?: '-') }}</td>
                        <td class="ds-c">
                            <x-hapus-button :action="'hapusRiwayat(\'' . $jenis . '\', \'' . ($baris['id'] ?? '') . '\')'"
                                title="Hapus" message="Hapus '{{ $baris['penyakit'] ?? '' }}' dari daftar?" confirmText="Ya, hapus"
                                :disabled="$isFormLocked" />
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $jenis === 'keluarga' ? 4 : 3 }}" class="px-3 py-4 text-center text-gray-400">Belum ada.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if (in_array($nodeRiwayat, $dariKunjunganSebelumnya ?? [], true))
        <p class="text-xs text-amber-700 dark:text-amber-200">Terisi dari kunjungan sebelumnya — periksa dan ubah bila sudah berbeda.</p>
    @endif
    @if ($jenis === 'dahulu' && empty($daftarRiwayat))
        <x-text-input id="dataDaftarPoliRJ.anamnesa.riwayatPenyakitDahulu.riwayatPenyakitDahulu"
            wire:model.live="dataDaftarPoliRJ.anamnesa.riwayatPenyakitDahulu.riwayatPenyakitDahulu"
            placeholder="Atau tulis: Tidak ada (bila tidak punya riwayat)" :disabled="$isFormLocked" class="w-full" />
    @endif
    @if ($jenis === 'keluarga' && empty($daftarRiwayat) && $teksCatatan !== '')
        <p class="text-xs text-gray-500">Catatan lama: {{ $teksCatatan }}</p>
    @endif
</div>
</x-border-form>
