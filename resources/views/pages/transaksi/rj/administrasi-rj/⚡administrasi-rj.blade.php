<?php

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;

new class extends Component {
    use EmrRJTrait, WithRenderVersioningTrait;

    #[Locked]
    public bool $isFormLocked = false;
    #[Locked] // diisi server di openAdministrasiPasien(); dipakai WHERE simpan
    public ?int $rjNo = null;
    public array $dataDaftarPoliRJ = [];
    public array $renderVersions = [];
    protected array $renderAreas = ['modal'];

    // ── Sum Biaya ──
    public int $sumRsAdmin = 0;
    public int $sumRjAdmin = 0;
    public int $sumPoliPrice = 0;
    public int $sumJasaKaryawan = 0;
    public int $sumJasaDokter = 0;
    public int $sumJasaMedis = 0;
    public int $sumObat = 0;
    public int $sumLaboratorium = 0;
    public int $sumRadiologi = 0;
    public int $sumLainLain = 0;
    public int $sumTotalRJ = 0;

    public int $editRsAdmin = 0;
    public int $editRjAdmin = 0;
    public int $editPoliPrice = 0;

    // ── Status Resep ──
    public array $statusResep = [
        'status' => 'DITUNGGU',
        'keterangan' => '',
    ];

    // ── Sub-Tab ──
    public string $activeTabAdministrasi = 'JasaKaryawan';
    public array $EmrMenuAdministrasi = [['ermMenuId' => 'JasaKaryawan', 'ermMenuName' => 'Jasa Karyawan'], ['ermMenuId' => 'JasaDokter', 'ermMenuName' => 'Jasa Dokter'], ['ermMenuId' => 'JasaMedis', 'ermMenuName' => 'Jasa Medis'], ['ermMenuId' => 'Obat', 'ermMenuName' => 'Obat'], ['ermMenuId' => 'Laboratorium', 'ermMenuName' => 'Laboratorium'], ['ermMenuId' => 'Radiologi', 'ermMenuName' => 'Radiologi'], ['ermMenuId' => 'LainLain', 'ermMenuName' => 'Lain-Lain'], ['ermMenuId' => 'Kasir', 'ermMenuName' => 'Kasir']];

    /* ===============================
     | MOUNT
     =============================== */
    public function mount(): void
    {
        $this->registerAreas(['modal']);
    }

    /* ===============================
     | OPEN MODAL
     =============================== */
    #[On('emr-rj.administrasi.open')]
    #[Authorize('pintu.emr-rj.administrasi.open')] // Pelayanan/EMR, Kasir RJ, Antrian Apotek RJ
    public function openAdministrasiPasien(int $rjNo): void
    {
        $this->resetForm();
        $this->rjNo = $rjNo;
        $this->resetValidation();

        $dataDaftarPoliRJ = $this->findDataRJ($rjNo);
        if (!$dataDaftarPoliRJ) {
            $this->dispatch('toast', type: 'error', message: 'Data Rawat Jalan tidak ditemukan.');
            return;
        }

        $this->dataDaftarPoliRJ = $dataDaftarPoliRJ;
        $this->statusResep = [
            'status' => $this->dataDaftarPoliRJ['statusResep']['status'] ?? 'DITUNGGU',
            'keterangan' => $this->dataDaftarPoliRJ['statusResep']['keterangan'] ?? '',
        ];

        if ($this->checkRJStatus($rjNo)) {
            $this->isFormLocked = true;
        }

        // Kunjungan yang masih bisa diubah: tarif dokter kosong langsung diisi supaya kasir melihat angka benar.
        if (!$this->isFormLocked && $this->isiTarifDokterBilaKosong($rjNo)['diisi'] > 0) {
            $this->dispatch('toast', type: 'info', message: 'Tarif poli, RS admin & admin pasien baru diisi otomatis. Periksa bila perlu.');
        }

        $this->sumAll();

        $this->editRsAdmin = $this->sumRsAdmin;
        $this->editRjAdmin = $this->sumRjAdmin;
        $this->editPoliPrice = $this->sumPoliPrice;

        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'emr-rj-administrasi');
    }

    /* ===============================
     | CLOSE MODAL
     =============================== */
    public function closeModal(): void
    {
        $this->resetValidation();
        $this->resetForm();
        $this->dispatch('close-modal', name: 'emr-rj-administrasi');
    }

    /* ===============================
     | SUM ALL — query langsung dari DB (bukan dari JSON agar selalu akurat)
     =============================== */
    public function sumAll(): void
    {
        if (!$this->rjNo) {
            return;
        }

        $rjNo = $this->rjNo;

        // Admin dari header
        $hdr = DB::table('sktxn_rjhdrs')->select('rs_admin', 'rj_admin', 'poli_price')->where('rj_no', $rjNo)->first();

        $this->sumRsAdmin = (int) ($hdr->rs_admin ?? 0);
        $this->sumRjAdmin = (int) ($hdr->rj_admin ?? 0);
        $this->sumPoliPrice = (int) ($hdr->poli_price ?? 0);

        $this->sumJasaKaryawan = (int) DB::table('sktxn_rjactemps')->where('rj_no', $rjNo)->sum('acte_price');
        $this->sumJasaDokter = (int) DB::table('sktxn_rjaccdocs')->where('rj_no', $rjNo)->sum('accdoc_price');
        $this->sumJasaMedis = (int) DB::table('sktxn_rjactparams')->where('rj_no', $rjNo)->sum('pact_price');
        $this->sumObat = (int) DB::table('sktxn_rjobats')->where('rj_no', $rjNo)->selectRaw('nvl(sum(qty * price), 0) as total')->value('total');
        $this->sumLaboratorium = (int) DB::table('sktxn_rjlabs')->where('rj_no', $rjNo)->sum('lab_price');
        $this->sumRadiologi = (int) DB::table('sktxn_rjrads')->where('rj_no', $rjNo)->sum('rad_price');
        $this->sumLainLain = (int) DB::table('sktxn_rjothers')->where('rj_no', $rjNo)->sum('other_price');

        $this->sumTotalRJ = $this->sumRsAdmin + $this->sumRjAdmin + $this->sumPoliPrice + $this->sumJasaKaryawan + $this->sumJasaDokter + $this->sumJasaMedis + $this->sumObat + $this->sumLaboratorium + $this->sumRadiologi + $this->sumLainLain;
    }

    /* ===============================
     | FIND DATA — kalkulasi & set rs_admin, rj_admin, poli_price
     |
     | ⚠️  Method ini melakukan DB update ke sktxn_rjhdrs.
     |     Selalu panggil DI DALAM DB::transaction + setelah lockRJRow().
     =============================== */
    private function findData(int $rjNo): array
    {
        $data = $this->findDataRJ($rjNo) ?? [];

        $hdr = DB::table('sktxn_rjhdrs')->select('rs_admin', 'rj_admin', 'poli_price', 'klaim_id', 'pass_status')->where('rj_no', $rjNo)->first();

        // ── RJ Admin ──
        if ($hdr->pass_status === 'N') {
            $data['rjAdmin'] = isset($data['rjAdmin']) ? (int) $hdr->rj_admin : (int) DB::table('skmst_parameters')->where('par_id', 1)->value('par_value');

            DB::table('sktxn_rjhdrs')
                ->where('rj_no', $rjNo)
                ->update(['rj_admin' => $data['rjAdmin']]);
        } else {
            $data['rjAdmin'] = 0;
        }

        // ── RS Admin & Tarif Poli (header = sumber tagihan kasir) ──
        $tarif = $this->isiTarifDokterBilaKosong($rjNo);
        $data['rsAdmin'] = $tarif['rs_admin'];
        $data['poliPrice'] = $tarif['poli_price'];

        // ── Status Resep ──
        $this->statusResep = $data['statusResep'] ?? ['status' => null, 'keterangan' => ''];
        if (!isset($data['statusResep'])) {
            $data['statusResep'] = $this->statusResep;
        }

        return $data;
    }

    /**
     * Klinik pratama: 1 tarif (poli_price) untuk semua penjamin, seperti data lama. Kolom header yang masih NULL
     * (kunjungan baru dari web — pendaftaran tidak mengisinya) disalin dari master dokter; nilai yang sudah ada,
     * termasuk 0 / hasil edit kasir, dihormati. Dulu syaratnya `!isset($data[..])` sesudah $data[..] diisi → tak
     * pernah benar → kunjungan web tertagih tarif poli Rp0. Pola sirus backfillAdminPricesIfNull.
     *
     * @return array{rs_admin:int, poli_price:int, diisi:int}
     */
    private function isiTarifDokterBilaKosong(int $rjNo): array
    {
        $hdr = DB::table('sktxn_rjhdrs')->select('rs_admin', 'poli_price', 'rj_admin', 'pass_status', 'dr_id')->where('rj_no', $rjNo)->first();
        $isi = [];
        // Admin pasien baru (Master Parameter 1 "PASIEN BARU RJ") — sama seperti sirus, diisi saat modal dibuka
        // supaya kasir langsung melihat tagihan lengkap (dulu baru terisi saat "Administrasi Selesai").
        if ($hdr && is_null($hdr->rj_admin)) {
            $isi['rj_admin'] = $hdr->pass_status === 'N'
                ? (int) (DB::table('skmst_parameters')->where('par_id', 1)->value('par_value') ?? 0)
                : 0;
        }
        if ($hdr && (is_null($hdr->rs_admin) || is_null($hdr->poli_price))) {
            $dokter = DB::table('skmst_doctors')->select('rs_admin', 'poli_price')->where('dr_id', $hdr->dr_id ?? '')->first();
            if (is_null($hdr->rs_admin)) {
                $isi['rs_admin'] = (int) ($dokter->rs_admin ?? 0);
            }
            if (is_null($hdr->poli_price)) {
                $isi['poli_price'] = (int) ($dokter->poli_price ?? 0);
            }
        }
        if ($isi !== []) {
            DB::table('sktxn_rjhdrs')->where('rj_no', $rjNo)->update($isi);
        }

        return [
            'rs_admin'   => $isi['rs_admin'] ?? (int) ($hdr->rs_admin ?? 0),
            'poli_price' => $isi['poli_price'] ?? (int) ($hdr->poli_price ?? 0),
            'diisi'      => count($isi),
        ];
    }

    /* ===============================
     | SELESAI ADMINISTRASI
     =============================== */
    #[Authorize('pintu.emr-rj.administrasi.open')]
    public function setSelesaiAdministrasiStatus(int $rjNo): void
    {
        // Nomor dari klien harus kunjungan yang sedang dibuka modal ini.
        if ($rjNo !== (int) $this->rjNo) {
            throw new \Illuminate\Auth\Access\AuthorizationException();
        }

        try {
            DB::transaction(function () use ($rjNo) {
                // 1. Lock row dulu — findData() akan update sktxn_rjhdrs di dalam transaksi ini
                $this->lockRJRow($rjNo);

                // 2. Kalkulasi & ambil data (update rs_admin, rj_admin, poli_price jika perlu)
                $data = $this->findData($rjNo);

                // 3. Guard: cegah duplikasi
                if (isset($data['AdministrasiRj'])) {
                    $this->dispatch('toast', type: 'error', message: 'Administrasi sudah tersimpan oleh ' . $data['AdministrasiRj']['userLog']);
                    return;
                }

                // 4. Patch hanya key AdministrasiRj
                $data['AdministrasiRj'] = [
                    'userLog' => auth()->user()->myuser_name,
                    'userLogDate' => Carbon::now(config('app.timezone'))->format('d/m/Y H:i:s'),
                ];

                $this->updateJsonRJ($rjNo, $data);
                $this->dataDaftarPoliRJ = $data;
            });

            $this->dispatch('toast', type: 'success', message: 'Administrasi berhasil disimpan.');
            $this->sumAll();

            // Self-lock parent saja (RS Admin / Admin OB / Uang Periksa). Sibling
            // form tidak di-propagate — kasir masih perlu kerja sampai Post Transaksi.
            $this->isFormLocked = true;
            $this->incrementVersion('modal');
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal menyimpan: ' . $e->getMessage());
        }
    }

    /* ===============================
     | STATUS RESEP — AUTO-SAVE
     =============================== */
    public function updatedStatusResepStatus(): void
    {
        $this->autoSaveStatusResep();
    }

    public function updatedStatusResepKeterangan(): void
    {
        $this->autoSaveStatusResep();
    }

    protected function autoSaveStatusResep(): void
    {
        if (!$this->rjNo || empty($this->statusResep['status'])) {
            return;
        }

        // Simpan nilai lokal sebelum findData() menimpa $this->statusResep
        $status = $this->statusResep['status'];
        $keterangan = $this->statusResep['keterangan'] ?? '';

        try {
            DB::transaction(function () use ($status, $keterangan) {
                // 1. Lock row dulu — findData() akan update sktxn_rjhdrs di dalam transaksi ini
                $this->lockRJRow($this->rjNo);

                // 2. Kalkulasi & ambil data
                $data = $this->findData($this->rjNo);

                // 3. Patch key statusResep — pakai variable lokal karena findData() menimpa $this->statusResep
                $data['statusResep'] = [
                    'status' => $status,
                    'keterangan' => $keterangan,
                    'userLog' => auth()->user()->myuser_name,
                    'userLogDate' => Carbon::now(config('app.timezone'))->format('d/m/Y H:i:s'),
                ];

                $this->updateJsonRJ($this->rjNo, $data);
            });

            $this->dispatch('toast', type: 'success', message: 'Status resep "' . $status . '" berhasil disimpan.');

            if (!empty($keterangan)) {
                $this->dispatch('toast', type: 'success', message: 'Keterangan "' . $keterangan . '" berhasil disimpan.');
            }
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal menyimpan status resep: ' . $e->getMessage());
        }
    }

    /* ===============================
     | SAVE ADMIN PRICES (rs_admin, rj_admin, poli_price)
     =============================== */
    #[Authorize('pintu.emr-rj.administrasi.open')]
    public function saveAdminPrices(): void
    {
        if (!$this->rjNo) {
            return;
        }

        try {
            DB::transaction(function () {
                // 1. Baca nilai terkini dengan lock
                $hdr = DB::table('sktxn_rjhdrs')->select('rs_admin', 'rj_admin', 'poli_price')->where('rj_no', $this->rjNo)->lockForUpdate()->first();

                // 2. Skip jika tidak ada perubahan
                if ((int) $hdr->rs_admin === $this->editRsAdmin && (int) $hdr->rj_admin === $this->editRjAdmin && (int) $hdr->poli_price === $this->editPoliPrice) {
                    return;
                }

                // 3. Update header
                DB::table('sktxn_rjhdrs')
                    ->where('rj_no', $this->rjNo)
                    ->update([
                        'rs_admin' => $this->editRsAdmin,
                        'rj_admin' => $this->editRjAdmin,
                        'poli_price' => $this->editPoliPrice,
                    ]);
            });

            $this->onAdministrasiUpdated();
            $this->dispatch('toast', type: 'success', message: 'Biaya admin berhasil diperbarui.');
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal menyimpan: ' . $e->getMessage());
        }
    }

    /* ===============================
     | LISTENER — dari semua child (insertObat, removeLab, dst.)
     =============================== */
    #[On('administrasi-rj.updated')]
    public function onAdministrasiUpdated(): void
    {
        $this->sumAll();

        // Cek lock state — $isFormLocked binding ke disabled inputs ter-update via Livewire diff,
        // tidak perlu incrementVersion('modal') (yang sebelumnya bikin race "request already contains"
        // saat parent re-render semua child di area modal mid-tick).
        $this->isFormLocked = $this->checkRJStatus($this->rjNo);

        // Single dispatcher ke siblings (jasa-medis/jasa-dokter/jasa-karyawan/lab/radiologi)
        // — re-check status & sync lock state. Cegah cross-talk antar sibling.
        $this->dispatch('rj.administrasi-selesai', rjNo: $this->rjNo);

        // Refresh data (3 child yg butuh re-fetch listing setelah update)
        $this->dispatch('administrasi-obat-rj.updated');
        $this->dispatch('administrasi-lain-lain-rj.updated');
        $this->dispatch('administrasi-kasir-rj.updated');
    }

    /* ===============================
     | CETAK
     =============================== */
    public function cetakKwitansi(): void
    {
        if (!$this->rjNo) {
            return;
        }
        $this->dispatch('cetak-kwitansi.open', rjNo: $this->rjNo);
    }

    public function cetakKwitansiObat(): void
    {
        if (!$this->rjNo) {
            return;
        }
        $this->dispatch('cetak-kwitansi-obat.open', rjNo: $this->rjNo);
    }

    /* ===============================
     | HELPERS
     =============================== */
    protected function resetForm(): void
    {
        $this->reset(['rjNo', 'dataDaftarPoliRJ']);
        $this->resetVersion();
        $this->isFormLocked = false;
        $this->sumRsAdmin = $this->sumRjAdmin = $this->sumPoliPrice = 0;
        $this->sumJasaKaryawan = $this->sumJasaDokter = $this->sumJasaMedis = 0;
        $this->sumObat = $this->sumLaboratorium = $this->sumRadiologi = 0;
        $this->sumLainLain = $this->sumTotalRJ = 0;
        $this->statusResep = ['status' => 'DITUNGGU', 'keterangan' => ''];
    }
};
?>

<div>
    <x-modal name="emr-rj-administrasi" size="full" height="full" focusable>
        {{-- Anak hanya di-mount saat modal terbuka: tertutup = nol komponen, buka = mount sekali, tutup = dihapus. --}}
        @if ($rjNo)
        <div class="flex flex-col min-h-[calc(100vh-8rem)]" wire:key="{{ $this->renderKey('modal', [$rjNo ?? 'new']) }}">

            {{-- ═══════════ HEADER ═══════════ --}}
            <div class="relative px-6 py-5 border-b border-gray-200 dark:border-gray-700">
                <div class="absolute inset-0 opacity-[0.06] dark:opacity-[0.10]"
                    style="background-image: radial-gradient(currentColor 1px, transparent 1px); background-size: 14px 14px;">
                </div>

                <div class="relative flex items-center justify-between gap-4">

                    {{-- KIRI: Logo + Judul --}}
                    <div class="flex items-center flex-shrink-0 gap-3">
                        <div
                            class="flex items-center justify-center w-10 h-10 rounded-xl bg-brand-green/10 dark:bg-brand-lime/15">
                            <img src="{{ asset('images/Logogram black solid.png') }}" alt="RSI Madinah"
                                class="block w-6 h-6 dark:hidden" />
                            <img src="{{ asset('images/Logogram white solid.png') }}" alt="RSI Madinah"
                                class="hidden w-6 h-6 dark:block" />
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="text-xl font-semibold text-gray-900 dark:text-gray-100">Administrasi Pasien
                                </h2>
                                <x-badge variant="brand" class="flex items-center gap-1.5 px-2 py-0.5 text-xs">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                    Administrasi
                                </x-badge>
                                @if ($isFormLocked)
                                    <x-badge variant="danger" class="text-xs">Read Only</x-badge>
                                @endif
                            </div>
                            <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                                Kelola administrasi dan berkas pasien rawat jalan
                            </p>
                        </div>
                    </div>

                    {{-- TENGAH: Ringkasan Biaya --}}
                    <div
                        class="flex-1 p-2 border border-gray-200 rounded-2xl dark:border-gray-700 bg-gray-50 dark:bg-gray-800/40">
                        <div class="flex items-center gap-3">

                            {{-- Grid biaya --}}
                            <div class="grid flex-1 grid-cols-5 gap-1.5">
                                {{-- 3 Item Editable --}}
                                @foreach ([['label' => 'RS Admin', 'model' => 'editRsAdmin', 'value' => $editRsAdmin], ['label' => 'Admin OB', 'model' => 'editRjAdmin', 'value' => $editRjAdmin], ['label' => 'Uang Periksa', 'model' => 'editPoliPrice', 'value' => $editPoliPrice]] as $item)
                                    <div
                                        class="px-2.5 py-1.5 bg-white border border-brand-green/40 rounded-xl dark:bg-gray-900 dark:border-brand-lime/30">
                                        <p class="text-xs text-gray-500 dark:text-gray-400 mb-0.5 truncate">
                                            {{ $item['label'] }}</p>
                                        <x-text-input type="text" x-data x-ref="input_{{ $loop->index }}"
                                            x-on:focus="$el.value = $el.value.replace('Rp ', '').replace(/\./g, '')"
                                            x-on:input="$el.value = $el.value.replace(/\D/g, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.')"
                                            x-on:keydown.enter="$el.blur()"
                                            x-on:blur="
                                                let raw = parseInt($el.value.replace(/\./g, '')) || 0;
                                                $wire.set('{{ $item['model'] }}', raw).then(() => {
                                                    $wire.saveAdminPrices();
                                                    $el.value = 'Rp ' + new Intl.NumberFormat('id-ID').format(raw);
                                                })
                                            "
                                            value="Rp {{ number_format($item['value'], 0, ',', '.') }}"
                                            :disabled="$isFormLocked" class="w-full text-xs font-semibold tabular-nums" />
                                    </div>
                                @endforeach

                                {{-- 7 Item Read Only --}}
                                @foreach ([['label' => 'Jasa Karyawan', 'value' => $sumJasaKaryawan], ['label' => 'Jasa Dokter', 'value' => $sumJasaDokter], ['label' => 'Jasa Medis', 'value' => $sumJasaMedis], ['label' => 'Obat', 'value' => $sumObat], ['label' => 'Laboratorium', 'value' => $sumLaboratorium], ['label' => 'Radiologi', 'value' => $sumRadiologi], ['label' => 'Lain-Lain', 'value' => $sumLainLain]] as $item)
                                    <div
                                        class="px-2.5 py-1.5 bg-white border border-gray-200 rounded-xl dark:bg-gray-900 dark:border-gray-700">
                                        <p class="text-xs text-gray-500 dark:text-gray-400 mb-0.5 truncate">
                                            {{ $item['label'] }}</p>
                                        <p class="text-xs font-semibold text-gray-800 dark:text-gray-200 tabular-nums">
                                            Rp {{ number_format($item['value']) }}
                                        </p>
                                    </div>
                                @endforeach
                            </div>

                            {{-- Total Tagihan --}}
                            <div
                                class="flex-shrink-0 px-5 py-3 text-right border rounded-2xl bg-brand-green/10 dark:bg-brand-lime/10 border-brand-green/20 dark:border-brand-lime/20">
                                <p
                                    class="mb-1 text-xs font-medium tracking-wide uppercase text-brand-green dark:text-brand-lime whitespace-nowrap">
                                    Total Tagihan
                                </p>
                                <p
                                    class="text-2xl font-bold text-gray-900 dark:text-white tabular-nums whitespace-nowrap">
                                    Rp {{ number_format($sumTotalRJ) }}
                                </p>
                            </div>
                        </div>
                    </div>

                    {{-- KANAN: Close --}}
                    <x-icon-button color="gray" type="button" wire:click="closeModal" class="flex-shrink-0">
                        <span class="sr-only">Close</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd"
                                d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                                clip-rule="evenodd" />
                        </svg>
                    </x-icon-button>
                </div>
            </div>

            {{-- ═══════════ BODY ═══════════ --}}
            <div class="flex-1 px-4 py-4 overflow-y-auto bg-gray-50/70 dark:bg-gray-950/20">
                <div class="max-w-full mx-auto space-y-4">

                    <div class="grid grid-cols-1 gap-3">

                        {{-- Info Pasien --}}
                        <div>
                            <livewire:pages::transaksi.rj.display-pasien-rj.display-pasien-rj :rjNo="$rjNo"
                                wire:key="display-pasien-rj-{{ $rjNo }}" />
                        </div>

                        {{-- SUB-TAB --}}
                        <div x-data="{ tab: @entangle('activeTabAdministrasi') }"
                            class="overflow-hidden bg-white border border-gray-200 rounded-2xl dark:border-gray-700 dark:bg-gray-900">

                            {{-- Standar UI v2: x-tabs/x-tab (underline, mode Alpine) --}}
                            <x-tabs variant="underline" class="flex-wrap p-2">
                                @foreach ($EmrMenuAdministrasi as $menu)
                                    <x-tab active-expr="tab === '{{ $menu['ermMenuId'] }}'"
                                        x-on:click="tab = '{{ $menu['ermMenuId'] }}'">
                                        {{ $menu['ermMenuName'] }}
                                    </x-tab>
                                @endforeach
                            </x-tabs>

                            <div class="p-4 min-h-[300px]">

                                <div x-show="tab === 'JasaKaryawan'" x-cloak
                                    x-transition:enter="transition ease-out duration-150"
                                    x-transition:enter-start="opacity-0 translate-y-1"
                                    x-transition:enter-end="opacity-100 translate-y-0">
                                    <livewire:pages::transaksi.rj.administrasi-rj.jasa-karyawan-rj :rjNo="$rjNo"
                                        wire:key="tab-jasa-karyawan-{{ $rjNo }}" />
                                </div>

                                <div x-show="tab === 'JasaDokter'" x-cloak
                                    x-transition:enter="transition ease-out duration-150"
                                    x-transition:enter-start="opacity-0 translate-y-1"
                                    x-transition:enter-end="opacity-100 translate-y-0">
                                    <livewire:pages::transaksi.rj.administrasi-rj.jasa-dokter-rj :rjNo="$rjNo"
                                        wire:key="tab-jasa-dokter-{{ $rjNo }}" />
                                </div>

                                <div x-show="tab === 'JasaMedis'" x-cloak
                                    x-transition:enter="transition ease-out duration-150"
                                    x-transition:enter-start="opacity-0 translate-y-1"
                                    x-transition:enter-end="opacity-100 translate-y-0">
                                    <livewire:pages::transaksi.rj.administrasi-rj.jasa-medis-rj :rjNo="$rjNo"
                                        wire:key="tab-jasa-medis-{{ $rjNo }}" />
                                </div>

                                <div x-show="tab === 'Obat'" x-cloak
                                    x-transition:enter="transition ease-out duration-150"
                                    x-transition:enter-start="opacity-0 translate-y-1"
                                    x-transition:enter-end="opacity-100 translate-y-0">
                                    <livewire:pages::transaksi.rj.administrasi-rj.obat-rj :rjNo="$rjNo"
                                        wire:key="tab-obat-{{ $rjNo }}" />
                                </div>

                                <div x-show="tab === 'Laboratorium'" x-cloak
                                    x-transition:enter="transition ease-out duration-150"
                                    x-transition:enter-start="opacity-0 translate-y-1"
                                    x-transition:enter-end="opacity-100 translate-y-0">
                                    <livewire:pages::transaksi.rj.administrasi-rj.laboratorium-rj :rjNo="$rjNo"
                                        wire:key="tab-laboratorium-{{ $rjNo }}" />
                                </div>

                                <div x-show="tab === 'Radiologi'" x-cloak
                                    x-transition:enter="transition ease-out duration-150"
                                    x-transition:enter-start="opacity-0 translate-y-1"
                                    x-transition:enter-end="opacity-100 translate-y-0">
                                    <livewire:pages::transaksi.rj.administrasi-rj.radiologi-rj :rjNo="$rjNo"
                                        wire:key="tab-radiologi-{{ $rjNo }}" />
                                </div>

                                <div x-show="tab === 'LainLain'" x-cloak
                                    x-transition:enter="transition ease-out duration-150"
                                    x-transition:enter-start="opacity-0 translate-y-1"
                                    x-transition:enter-end="opacity-100 translate-y-0">
                                    <livewire:pages::transaksi.rj.administrasi-rj.lain-lain-rj :rjNo="$rjNo"
                                        wire:key="tab-lain-lain-{{ $rjNo }}" />
                                </div>

                                <div x-show="tab === 'Kasir'" x-cloak
                                    x-transition:enter="transition ease-out duration-150"
                                    x-transition:enter-start="opacity-0 translate-y-1"
                                    x-transition:enter-end="opacity-100 translate-y-0">
                                    <livewire:pages::transaksi.rj.administrasi-rj.kasir-rj :rjNo="$rjNo"
                                        wire:key="tab-kasir-{{ $rjNo }}" />
                                </div>

                            </div>
                        </div>
                    </div>

                    {{-- STATUS RESEP + SELESAI --}}
                    <div
                        class="flex items-end justify-between gap-4 p-4 bg-white border border-gray-200 rounded-2xl dark:border-gray-700 dark:bg-gray-900">

                        <div class="grid flex-1 grid-cols-2 gap-4">
                            <div>
                                <x-input-label value="Status Pengambilan Obat" class="mb-2" />
                                <x-select-input wire:model.live="statusResep.status">
                                    <option value="">-- Pilih Status --</option>
                                    <option value="DITUNGGU">Ditunggu</option>
                                    <option value="DITINGGAL">Ditinggal</option>
                                </x-select-input>
                            </div>

                            <div>
                                <x-input-label for="keteranganResep" value="Keterangan Pasien" class="mb-1" />
                                <x-text-input id="keteranganResep"
                                    wire:model.live.debounce.800ms="statusResep.keterangan"
                                    placeholder="Masukkan catatan pasien…" class="w-full text-sm" />
                            </div>
                        </div>

                        <div class="flex-shrink-0">
                            @if (isset($dataDaftarPoliRJ['AdministrasiRj']))
                                <div
                                    class="flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-semibold
                                    text-emerald-700 dark:text-emerald-400
                                    bg-emerald-50 dark:bg-emerald-900/20
                                    border border-emerald-200 dark:border-emerald-800">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                    <span>Selesai oleh
                                        <strong>{{ $dataDaftarPoliRJ['AdministrasiRj']['userLog'] }}</strong></span>
                                    <span class="text-xs font-normal text-emerald-500 dark:text-emerald-400">
                                        {{ $dataDaftarPoliRJ['AdministrasiRj']['userLogDate'] }}
                                    </span>
                                </div>
                            @else
                                <x-primary-button type="button"
                                    wire:click.prevent="setSelesaiAdministrasiStatus({{ $rjNo }})"
                                    wire:loading.attr="disabled" wire:target="setSelesaiAdministrasiStatus"
                                    class="gap-2">
                                    <span wire:loading.remove wire:target="setSelesaiAdministrasiStatus">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </span>
                                    <span wire:loading wire:target="setSelesaiAdministrasiStatus">
                                        <x-loading class="w-4 h-4" />
                                    </span>
                                    Administrasi Selesai
                                </x-primary-button>
                            @endif
                        </div>
                    </div>

                </div>
            </div>

            {{-- ═══════════ FOOTER ═══════════ --}}
            <div
                class="sticky bottom-0 z-10 px-6 py-4 bg-white border-t border-gray-200 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex items-center justify-end gap-2">

                    {{-- Cetak Kwitansi Obat --}}
                    <x-primary-button type="button" wire:click="cetakKwitansiObat" wire:loading.attr="disabled"
                        wire:target="cetakKwitansiObat" class="gap-2">
                        <span wire:loading.remove wire:target="cetakKwitansiObat">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                        </span>
                        <span wire:loading wire:target="cetakKwitansiObat"><x-loading class="w-4 h-4" /></span>
                        Cetak Kwitansi Obat
                    </x-primary-button>

                    {{-- Cetak Kwitansi --}}
                    <x-primary-button type="button" wire:click="cetakKwitansi" wire:loading.attr="disabled"
                        wire:target="cetakKwitansi" class="gap-2">
                        <span wire:loading.remove wire:target="cetakKwitansi">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                            </svg>
                        </span>
                        <span wire:loading wire:target="cetakKwitansi"><x-loading class="w-4 h-4" /></span>
                        Cetak Kwitansi
                    </x-primary-button>

                    {{-- Tutup --}}
                    <x-secondary-button wire:click="closeModal" type="button">Tutup</x-secondary-button>

                </div>
            </div>

        </div>
        @endif
    </x-modal>

    {{-- Cetak components — daftar sekali di parent/modal --}}
    <livewire:pages::components.modul-dokumen.rj.kwitansi.cetak-kwitansi-rj wire:key="cetak-kwitansi-rj" />
    <livewire:pages::components.modul-dokumen.rj.kwitansi.cetak-kwitansi-rj-obat wire:key="cetak-kwitansi-rj-obat" />
</div>
