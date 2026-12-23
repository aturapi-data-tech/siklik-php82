<?php
// resources/views/pages/transaksi/rj/coding-fhir-rj/anamnesa/coding-anamnesa-rj.blade.php
//
// Coding SATUSEHAT — kelompok S (Anamnesa), port dari sirus. Teks klinis EMR hanya DIBACA; yang
// diisi di sini kodenya (key = yang dibaca langkah App\Services\SatuSehat\Kirim\Rj\*):
//   Keluhan Penyerta (3b)       anamnesa.keluhanPenyerta.{keluhanPenyerta, snomedList[]}   App\Support\KeluhanPenyerta
//   Riwayat Penyakit Sekarang   anamnesa.riwayatPenyakitSekarangUmum.snomedList[] (+ tglMulai)  ┐ App\Support\RiwayatPenyakitPribadi
//   Riwayat Penyakit Dahulu     anamnesa.riwayatPenyakitDahulu.snomedList[] (+ usiaTahun)       ┘
//   Riwayat Penyakit Keluarga   anamnesa.riwayatPenyakitKeluarga.snomedList[]               App\Support\RiwayatPenyakitKeluarga
//   Riwayat Pengobatan          anamnesa.riwayatPengobatan.obatList[] (KFA master obat)     App\Support\RiwayatPengobatan
//
// Beda dengan sirus (keputusan siklik):
//   - Alergi "Ya" = daftar alergen: Obat (KFA) / Makanan / Lingkungan (SNOMED) + keparahan (App\Support\AlergiAlergen),
//     sama dengan sirus; kode alergi BPJS PCare di node yang sama tidak disentuh.
//   - Form EMR siklik tak punya teks keluhan penyerta, jadi teksnya (opsional) diisi di sini.
//   - Hanya alergi yang disinkron ke master pasien (tanpa DAFTAR_MASTER riwayat milik sirus).
//
// Simpan (event 'save-coding-fhir-rj' dari host) HANYA menulis key kode di atas data segar
// (row lock) — teks klinis EMR tak tersentuh. Tetap boleh walau EMR terkunci.

use Livewire\Component;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Authorize;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Http\Traits\Master\MasterPasien\MasterPasienTrait;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;
use App\Http\Traits\WithValidationToast\WithValidationToastTrait;
use App\Support\KeluhanPenyerta;
use App\Support\RiwayatPenyakitPribadi;
use App\Support\RiwayatPenyakitKeluarga;
use App\Support\RiwayatPengobatan;
use App\Services\SatuSehat\AntreanSatuSehat;
use App\Support\AlergiAlergen;
use App\Support\Terminologi\C10AllergyIntoleranceSnomed;
use App\Support\Terminologi\E01MedicationKfa;
use App\Support\Terminologi\C04ObservationStatusPsikologis;

new class extends Component {
    use EmrRJTrait, MasterPasienTrait, WithRenderVersioningTrait, WithValidationToastTrait;

    #[Locked]
    public ?string $rjNo = null;

    /** Irisan yang dikoding — teks dari EMR (hanya tampil) + kodenya (diisi di sini). */
    public array $koding = [];

    /** Baca saja: keluhan utama, alergi, rekonsiliasi obat, status psikologis dari EMR. */
    public array $bacaEmr = [];

    /** Isian Tambah riwayat penyakit per jenis — kode dari LOV + tanggal mulai / usia. */
    public array $formRiwayat = [];

    /** Isian Tambah riwayat penyakit keluarga — hubungan + kode dari LOV + keterangan. */
    public array $formKeluarga = [];

    /** Isian Tambah riwayat pengobatan — obat dari LOV master (KFA) + status + aturan pakai. */
    public array $formObat = [];

    public array $renderVersions = [];
    /** Isian Tambah alergen — jenis + kode (KFA/SNOMED dari LOV) + keparahan. */
    public array $formAlergi = [];

    protected array $renderAreas = ['lov-coding-keluhan-penyerta', 'lov-coding-riwayat-sekarang', 'lov-coding-riwayat-dahulu', 'lov-coding-riwayat-keluarga', 'lov-coding-riwayat-obat', 'lov-coding-alergi'];

    public function mount(?string $rjNo = null): void
    {
        Gate::authorize('rj.emr.codingFhir');
        $this->registerAreas($this->renderAreas);
        $this->resetFormRiwayat();
        $this->resetFormKeluarga();
        $this->resetFormAlergi();
        $this->resetFormObat();
        $this->rjNo = $rjNo;
        if (!empty($rjNo)) {
            $this->muatDariDokumen($this->findDataRJ($rjNo) ?? []);
        }
    }

    private function resetFormRiwayat(?string $jenis = null): void
    {
        $kosong = [
            RiwayatPenyakitPribadi::JENIS_SEKARANG => ['snomedCode' => '', 'snomedDisplayEn' => '', 'snomedDisplayId' => '', 'tglMulai' => '', 'idEmr' => '', 'penyakitEmr' => ''],
            RiwayatPenyakitPribadi::JENIS_DAHULU => ['snomedCode' => '', 'snomedDisplayEn' => '', 'snomedDisplayId' => '', 'usiaTahun' => '', 'idEmr' => '', 'penyakitEmr' => ''],
        ];
        if ($jenis === null) {
            $this->formRiwayat = $kosong;
            return;
        }
        $this->formRiwayat[$jenis] = $kosong[$jenis];
    }

    private function resetFormKeluarga(): void
    {
        $this->formKeluarga = ['hubungan' => '', 'snomedCode' => '', 'snomedDisplayEn' => '', 'snomedDisplayId' => '', 'keterangan' => '', 'idEmr' => '', 'penyakitEmr' => ''];
    }

    private function resetFormObat(): void
    {
        $this->formObat = ['productId' => '', 'namaObat' => '', 'kfaCode' => '', 'kfaDisplay' => '', 'status' => 'active', 'aturanPakai' => ''];
    }

    private function resetFormAlergi(string $jenis = 'food'): void
    {
        $this->formAlergi = ['jenis' => $jenis, 'kode' => '', 'display' => '', 'nama' => '', 'productId' => '', 'keparahan' => 'low'];
    }

    /**
     * Daftar alergen awal: yang tersimpan; bila kosong → kode tunggal LAMA (kunjungan yang
     * dikode sebelum daftar ini ada); bila tetap kosong → daftar di master pasien, HANYA bila teks
     * alergi master = teks kunjungan ini (kode menempel pada teksnya).
     */
    private function alergenAwal(array $alergi, string $regNo): array
    {
        $alergenList = array_values((array) ($alergi['alergenList'] ?? []));
        if ($alergenList !== [] || ($alergi['adaAlergi'] ?? '') !== 'Ya') {
            return $alergenList;
        }

        if (($barisLama = AlergiAlergen::dariKodeLama($alergi)) !== null) {
            return [$barisLama];
        }

        $pasien = $this->findDataMasterPasien($regNo)['pasien'] ?? [];
        $teks = trim((string) ($alergi['alergi'] ?? ''));

        return $teks !== '' && trim((string) ($pasien['alergi'] ?? '')) === $teks
            ? array_values((array) ($pasien['alergiAlergenList'] ?? []))
            : [];
    }

    private function muatDariDokumen(array $dataRJ): void
    {
        $anamnesa = $dataRJ['anamnesa'] ?? [];
        $alergi = C10AllergyIntoleranceSnomed::normalisasi((array) ($anamnesa['alergi'] ?? []));
        $keluhanUtama = (array) ($anamnesa['keluhanUtama'] ?? []);
        $kodeKeluhanUtama = trim((string) ($keluhanUtama['snomedCode'] ?? ''));
        $kodeAlergi = trim((string) ($alergi['snomedCode'] ?? ''));
        $catatanPsikologis = trim((string) ($anamnesa['statusPsikologis']['sebutstatusPsikologis'] ?? ''));

        $this->bacaEmr = [
            'keluhanUtama' => (string) ($keluhanUtama['keluhanUtama'] ?? ''),
            'keluhanUtamaKode' => $kodeKeluhanUtama !== ''
                ? 'SNOMED ' . $kodeKeluhanUtama . ' · ' . (($keluhanUtama['snomedDisplayEn'] ?? '') ?: ($keluhanUtama['snomedDisplayId'] ?? '')) . ' (dikode di EMR Anamnesa)'
                : 'belum ada kode SNOMED — pilih di EMR Anamnesa (wajib untuk Keluhan Utama)',
            'alergi' => ($alergi['adaAlergi'] ?? '') === 'Ya'
                ? (((string) ($alergi['alergi'] ?? '')) ?: 'Ada (belum dirinci)')
                : (($alergi['adaAlergi'] ?? '') === 'Tidak' ? 'Tidak ada alergi' : ''),
            'alergiKode' => $kodeAlergi !== ''
                ? 'SNOMED ' . $kodeAlergi . ' · ' . (($alergi['snomedDisplayEn'] ?? '') ?: ($alergi['snomedDisplayId'] ?? '')) . ' (otomatis dari jawaban "Tidak" di EMR)'
                : 'Ada Alergi? belum dijawab di EMR',
            'rekonsiliasiObat' => collect((array) ($anamnesa['rekonsiliasiObat'] ?? []))
                ->map(fn($obat) => trim(implode(' · ', array_filter([
                    trim((string) ($obat['namaObat'] ?? '')), trim((string) ($obat['dosis'] ?? '')), trim((string) ($obat['rute'] ?? '')),
                ]))))
                ->filter()->implode("\n"),
            'statusPsikologis' => array_values(array_map(fn($peta) => [
                'isi' => $peta['label'] . ($catatanPsikologis !== '' ? ' — ' . $catatanPsikologis : ''),
                'kode' => 'LOINC 8693-4 Mental status · nilai SNOMED ' . $peta['code'] . ' ' . $peta['display'] . ' (otomatis dari EMR)',
            ], C04ObservationStatusPsikologis::aktif((array) ($anamnesa['statusPsikologis'] ?? [])))),
        ];

        $this->koding = [
            'keluhanPenyerta' => [
                'teks' => (string) ($anamnesa['keluhanPenyerta']['keluhanPenyerta'] ?? ''),
                'snomedList' => array_values((array) ($anamnesa['keluhanPenyerta']['snomedList'] ?? [])),
            ],
            RiwayatPenyakitPribadi::JENIS_SEKARANG => [
                'teks' => (string) ($anamnesa['riwayatPenyakitSekarangUmum']['riwayatPenyakitSekarangUmum'] ?? ''),
                'snomedList' => array_values((array) ($anamnesa['riwayatPenyakitSekarangUmum']['snomedList'] ?? [])),
                'daftarEmr' => array_values((array) ($anamnesa['riwayatPenyakitSekarangUmum']['daftar'] ?? [])),
            ],
            RiwayatPenyakitPribadi::JENIS_DAHULU => [
                'teks' => (string) ($anamnesa['riwayatPenyakitDahulu']['riwayatPenyakitDahulu'] ?? ''),
                'snomedList' => array_values((array) ($anamnesa['riwayatPenyakitDahulu']['snomedList'] ?? [])),
                'daftarEmr' => array_values((array) ($anamnesa['riwayatPenyakitDahulu']['daftar'] ?? [])),
            ],
            'keluarga' => [
                'teks' => (string) ($anamnesa['riwayatPenyakitKeluarga']['riwayatPenyakitKeluarga'] ?? ''),
                'snomedList' => array_values((array) ($anamnesa['riwayatPenyakitKeluarga']['snomedList'] ?? [])),
                'daftarEmr' => array_values((array) ($anamnesa['riwayatPenyakitKeluarga']['daftar'] ?? [])),
            ],
            'pengobatan' => [
                'teks' => (string) ($anamnesa['riwayatPengobatan']['riwayatPengobatan'] ?? ''),
                'obatList' => array_values((array) ($anamnesa['riwayatPengobatan']['obatList'] ?? [])),
            ],
            // Keluhan utama & zat alergi: dikode DI SINI sejak 2 Des 2026 (dulu di EMR Anamnesa).
            'keluhanUtama' => [
                'teks' => (string) ($keluhanUtama['keluhanUtama'] ?? ''),
                'snomedCode' => $kodeKeluhanUtama,
                'snomedDisplayEn' => (string) ($keluhanUtama['snomedDisplayEn'] ?? ''),
                'snomedDisplayId' => (string) ($keluhanUtama['snomedDisplayId'] ?? ''),
            ],
            'alergi' => [
                'adaAlergi' => (string) ($alergi['adaAlergi'] ?? ''),
                'teks' => (string) ($alergi['alergi'] ?? ''),
                'alergenList' => $this->alergenAwal($alergi, (string) ($dataRJ['regNo'] ?? '')),
            ],
        ];
    }

    /* ── Keluhan Utama (3a): satu kode, pilih di LOV ── */
    #[On('lov.selected.codingKeluhanUtamaSnomed')]
    public function onKeluhanUtamaSelected(string $target, array $payload): void
    {
        $this->isiKodeTunggal('keluhanUtama', $payload);
    }

    #[On('lov.cleared.codingKeluhanUtamaSnomed')]
    public function onKeluhanUtamaCleared(string $target): void
    {
        $this->isiKodeTunggal('keluhanUtama', []);
    }

    /**
     * Daftar alergen ikut ke master pasien (dipakai kunjungan berikutnya) — HANYA bila teks alergi di master sama
     * dengan yang dikode, supaya kode tak menempel ke teks alergi lain (skill master-pasien).
     */
    private function sinkronAlergenMaster(string $regNo, string $teks, array $alergenList): void
    {
        if ($regNo === '' || $teks === '') {
            return;
        }
        $pasien = $this->findDataMasterPasien($regNo);
        if (trim((string) ($pasien['pasien']['alergi'] ?? '')) !== $teks) {
            return;
        }
        // Kode tunggal lama dikosongkan: daftar inilah sumbernya sekarang.
        $pasien['pasien'] = [...$pasien['pasien'], 'alergiAlergenList' => $alergenList,
            'alergiSnomedCode' => '', 'alergiSnomedDisplayEn' => '', 'alergiSnomedDisplayId' => '', 'regNo' => $regNo];
        $this->updateJsonMasterPasien($regNo, $pasien);
    }

    private function isiKodeTunggal(string $bagian, array $payload): void
    {
        $this->koding[$bagian]['snomedCode'] = (string) ($payload['snomed_code'] ?? '');
        $this->koding[$bagian]['snomedDisplayEn'] = (string) ($payload['display_en'] ?? '');
        $this->koding[$bagian]['snomedDisplayId'] = (string) ($payload['display_id'] ?? '');
    }

    /* ── Keluhan Penyerta: daftar kode — pilih di LOV = langsung masuk tabel ── */
    #[On('lov.selected.codingKeluhanPenyertaSnomed')]
    public function onKeluhanPenyertaSelected(string $target, array $payload): void
    {
        $snomedCode = trim((string) ($payload['snomed_code'] ?? ''));
        if ($snomedCode === '') {
            return;
        }

        $snomedList = $this->koding['keluhanPenyerta']['snomedList'] ?? [];
        if (KeluhanPenyerta::sudahAda($snomedList, $snomedCode)) {
            $this->dispatch('toast', type: 'info', message: 'Kode keluhan penyerta itu sudah ada di daftar.');
        } else {
            $snomedList[] = KeluhanPenyerta::barisBaru($snomedCode, (string) ($payload['display_en'] ?? ''), (string) ($payload['display_id'] ?? ''));
            $this->koding['keluhanPenyerta']['snomedList'] = $snomedList;
        }

        $this->incrementVersion('lov-coding-keluhan-penyerta');
    }

    public function hapusKeluhanPenyerta(int $index): void
    {
        if (isset($this->koding['keluhanPenyerta']['snomedList'][$index])) {
            unset($this->koding['keluhanPenyerta']['snomedList'][$index]);
            $this->koding['keluhanPenyerta']['snomedList'] = array_values($this->koding['keluhanPenyerta']['snomedList']);
        }
    }

    /* ── Riwayat Penyakit Pribadi (3d): LOV → isi tanggal/usia → Tambah ── */
    #[On('lov.selected.codingRiwayatSekarangSnomed')]
    public function onRiwayatSekarangSelected(string $target, array $payload): void
    {
        $this->isiKodeFormRiwayat(RiwayatPenyakitPribadi::JENIS_SEKARANG, $payload);
    }

    #[On('lov.cleared.codingRiwayatSekarangSnomed')]
    public function onRiwayatSekarangCleared(string $target): void
    {
        $this->isiKodeFormRiwayat(RiwayatPenyakitPribadi::JENIS_SEKARANG, []);
    }

    #[On('lov.selected.codingRiwayatDahuluSnomed')]
    public function onRiwayatDahuluSelected(string $target, array $payload): void
    {
        $this->isiKodeFormRiwayat(RiwayatPenyakitPribadi::JENIS_DAHULU, $payload);
    }

    #[On('lov.cleared.codingRiwayatDahuluSnomed')]
    public function onRiwayatDahuluCleared(string $target): void
    {
        $this->isiKodeFormRiwayat(RiwayatPenyakitPribadi::JENIS_DAHULU, []);
    }

    private function isiKodeFormRiwayat(string $jenis, array $payload): void
    {
        $this->formRiwayat[$jenis]['snomedCode'] = (string) ($payload['snomed_code'] ?? '');
        $this->formRiwayat[$jenis]['snomedDisplayEn'] = (string) ($payload['display_en'] ?? '');
        $this->formRiwayat[$jenis]['snomedDisplayId'] = (string) ($payload['display_id'] ?? '');
    }

    public function tambahRiwayat(string $jenis): void
    {
        if (!array_key_exists($jenis, RiwayatPenyakitPribadi::NODE)) {
            return;
        }

        $sekarang = $jenis === RiwayatPenyakitPribadi::JENIS_SEKARANG;
        $kunciKeterangan = $sekarang ? "formRiwayat.{$jenis}.tglMulai" : "formRiwayat.{$jenis}.usiaTahun";
        $this->validateWithToast(
            [
                "formRiwayat.{$jenis}.snomedCode" => ['required'],
                $kunciKeterangan => $sekarang
                    ? ['required', 'date_format:d/m/Y', 'before_or_equal:today']
                    : ['required', 'integer', 'min:0', 'max:120'],
            ],
            [],
            [
                "formRiwayat.{$jenis}.snomedCode" => 'Kode SNOMED',
                "formRiwayat.{$jenis}.tglMulai" => 'Mulai Diderita',
                "formRiwayat.{$jenis}.usiaTahun" => 'Usia Saat Menderita',
            ],
        );

        $form = $this->formRiwayat[$jenis];
        $snomedList = $this->koding[$jenis]['snomedList'] ?? [];
        if (RiwayatPenyakitPribadi::sudahAda($snomedList, $form['snomedCode'])) {
            $this->dispatch('toast', type: 'info', message: 'Kode riwayat penyakit itu sudah ada di daftar.');
            return;
        }

        $snomedList[] = RiwayatPenyakitPribadi::barisBaru($jenis, $form['snomedCode'], $form['snomedDisplayEn'], $form['snomedDisplayId'],
            (string) ($sekarang ? $form['tglMulai'] : $form['usiaTahun']), (string) ($form['idEmr'] ?? ''));
        $this->koding[$jenis]['snomedList'] = $snomedList;

        $this->resetFormRiwayat($jenis);
        $this->incrementVersion($sekarang ? 'lov-coding-riwayat-sekarang' : 'lov-coding-riwayat-dahulu');
    }

    /**
     * Baris entry EMR (penyakit masih teks) → isi form kode: keterangan/hubungan dari EMR, LOV diprefill teks
     * penyakitnya. Kode yang ditambah lalu menempel ke baris EMR lewat `idEmr`.
     */
    public function kodeBarisEmr(string $jenis, string $id): void
    {
        $riwayatEmr = collect($this->koding[$jenis]['daftarEmr'] ?? [])->firstWhere('id', $id);
        if (!$riwayatEmr) {
            return;
        }
        $penyakit = (string) ($riwayatEmr['penyakit'] ?? '');
        if ($jenis === 'keluarga') {
            $this->resetFormKeluarga();
            $this->formKeluarga = [...$this->formKeluarga, 'hubungan' => (string) ($riwayatEmr['hubungan'] ?? ''),
                'keterangan' => trim($penyakit . (filled($riwayatEmr['keterangan'] ?? null) ? ', ' . $riwayatEmr['keterangan'] : '')),
                'idEmr' => $id, 'penyakitEmr' => $penyakit];
            $this->incrementVersion('lov-coding-riwayat-keluarga');
            return;
        }
        if (!array_key_exists($jenis, RiwayatPenyakitPribadi::NODE)) {
            return;
        }
        $this->resetFormRiwayat($jenis);
        $sekarang = $jenis === RiwayatPenyakitPribadi::JENIS_SEKARANG;
        $this->formRiwayat[$jenis] = [...$this->formRiwayat[$jenis],
            ...($sekarang ? ['tglMulai' => (string) ($riwayatEmr['tglMulai'] ?? '')] : ['usiaTahun' => (string) ($riwayatEmr['usiaTahun'] ?? '')]),
            'idEmr' => $id, 'penyakitEmr' => $penyakit];
        $this->incrementVersion($sekarang ? 'lov-coding-riwayat-sekarang' : 'lov-coding-riwayat-dahulu');
    }

    public function hapusRiwayat(string $jenis, int $index): void
    {
        if (isset($this->koding[$jenis]['snomedList'][$index])) {
            unset($this->koding[$jenis]['snomedList'][$index]);
            $this->koding[$jenis]['snomedList'] = array_values($this->koding[$jenis]['snomedList']);
        }
    }

    /* ── Riwayat Penyakit Keluarga (3e): hubungan + LOV + keterangan → Tambah ── */
    #[On('lov.selected.codingRiwayatKeluargaSnomed')]
    public function onRiwayatKeluargaSelected(string $target, array $payload): void
    {
        $this->formKeluarga['snomedCode'] = (string) ($payload['snomed_code'] ?? '');
        $this->formKeluarga['snomedDisplayEn'] = (string) ($payload['display_en'] ?? '');
        $this->formKeluarga['snomedDisplayId'] = (string) ($payload['display_id'] ?? '');
    }

    #[On('lov.cleared.codingRiwayatKeluargaSnomed')]
    public function onRiwayatKeluargaCleared(string $target): void
    {
        $this->formKeluarga = [...$this->formKeluarga, 'snomedCode' => '', 'snomedDisplayEn' => '', 'snomedDisplayId' => ''];
    }

    public function tambahKeluarga(): void
    {
        $this->validateWithToast(
            [
                'formKeluarga.hubungan' => ['required', 'in:' . implode(',', array_keys(RiwayatPenyakitKeluarga::HUBUNGAN))],
                'formKeluarga.snomedCode' => ['required'],
                'formKeluarga.keterangan' => ['nullable', 'string', 'max:200'],
            ],
            [],
            ['formKeluarga.hubungan' => 'Hubungan Keluarga', 'formKeluarga.snomedCode' => 'Kode SNOMED', 'formKeluarga.keterangan' => 'Keterangan'],
        );

        $form = $this->formKeluarga;
        $snomedList = $this->koding['keluarga']['snomedList'] ?? [];
        if (RiwayatPenyakitKeluarga::sudahAda($snomedList, $form['hubungan'], $form['snomedCode'])) {
            $this->dispatch('toast', type: 'info', message: 'Penyakit itu untuk hubungan yang sama sudah ada di daftar.');
            return;
        }

        $snomedList[] = RiwayatPenyakitKeluarga::barisBaru($form['hubungan'], $form['snomedCode'], $form['snomedDisplayEn'], $form['snomedDisplayId'], (string) $form['keterangan'], (string) ($form['idEmr'] ?? ''));
        $this->koding['keluarga']['snomedList'] = $snomedList;

        $this->resetFormKeluarga();
        $this->incrementVersion('lov-coding-riwayat-keluarga');
    }

    public function hapusKeluarga(int $index): void
    {
        if (isset($this->koding['keluarga']['snomedList'][$index])) {
            unset($this->koding['keluarga']['snomedList'][$index]);
            $this->koding['keluarga']['snomedList'] = array_values($this->koding['keluarga']['snomedList']);
        }
    }

    /* ── Riwayat Pengobatan (3f): obat dari master (KFA) + status + aturan pakai → Tambah ── */
    #[On('lov.selected.codingRiwayatObat')]
    public function onRiwayatObatSelected(string $target, ?array $payload): void
    {
        $productId = trim((string) ($payload['product_id'] ?? ''));
        $this->formObat = [...$this->formObat, 'productId' => $productId, 'namaObat' => (string) ($payload['product_name'] ?? ''), 'kfaCode' => '', 'kfaDisplay' => ''];
        if ($productId === '') {
            return;
        }

        $kfa = RiwayatPengobatan::kfaDariMaster($productId);
        if ($kfa === null) {
            $this->dispatch('toast', type: 'error', message: 'Obat ' . $this->formObat['namaObat'] . ' belum punya kode KFA di master obat — lengkapi dulu di Master Obat.');
            return;
        }
        $this->formObat = [...$this->formObat, ...$kfa];
    }

    #[On('lov.cleared.codingRiwayatObat')]
    public function onRiwayatObatCleared(string $target): void
    {
        $this->resetFormObat();
    }

    public function tambahObat(): void
    {
        $this->validateWithToast(
            [
                'formObat.productId' => ['required'],
                'formObat.kfaCode' => ['required'],
                'formObat.status' => ['required', 'in:' . implode(',', array_keys(RiwayatPengobatan::STATUS))],
                'formObat.aturanPakai' => ['nullable', 'string', 'max:200'],
            ],
            ['formObat.kfaCode.required' => 'Obat ini belum punya kode KFA di master obat.'],
            ['formObat.productId' => 'Obat', 'formObat.kfaCode' => 'Kode KFA', 'formObat.status' => 'Status Konsumsi', 'formObat.aturanPakai' => 'Aturan Pakai'],
        );

        $form = $this->formObat;
        $obatList = $this->koding['pengobatan']['obatList'] ?? [];
        if (RiwayatPengobatan::sudahAda($obatList, $form['productId'])) {
            $this->dispatch('toast', type: 'info', message: 'Obat itu sudah ada di daftar riwayat pengobatan.');
            return;
        }

        $obatList[] = RiwayatPengobatan::barisBaru($form['productId'], $form['namaObat'], $form['kfaCode'], $form['kfaDisplay'], $form['status'], (string) $form['aturanPakai']);
        $this->koding['pengobatan']['obatList'] = $obatList;

        $this->resetFormObat();
        $this->incrementVersion('lov-coding-riwayat-obat');
    }

    public function hapusObat(int $index): void
    {
        if (isset($this->koding['pengobatan']['obatList'][$index])) {
            unset($this->koding['pengobatan']['obatList'][$index]);
            $this->koding['pengobatan']['obatList'] = array_values($this->koding['pengobatan']['obatList']);
        }
    }

    /* ── Alergi (3c): jenis + kode + keparahan → Tambah. Obat = KFA master; lainnya = SNOMED ── */
    public function updatedFormAlergiJenis(): void
    {
        // Ganti jenis = kode lama tak berlaku (sistemnya beda) — LOV yang tampil pun berganti.
        $this->resetFormAlergi((string) $this->formAlergi['jenis']);
        $this->incrementVersion('lov-coding-alergi');
    }

    #[On('lov.selected.codingAlergiSnomed')]
    public function onAlergiSnomedSelected(string $target, array $payload): void
    {
        $this->formAlergi = [...$this->formAlergi, 'kode' => (string) ($payload['snomed_code'] ?? ''),
            'display' => (string) ($payload['display_en'] ?? ''), 'nama' => (string) (($payload['display_id'] ?? '') ?: ($payload['display_en'] ?? '')), 'productId' => ''];
    }

    #[On('lov.cleared.codingAlergiSnomed')]
    public function onAlergiSnomedCleared(string $target): void
    {
        $this->formAlergi = [...$this->formAlergi, 'kode' => '', 'display' => '', 'nama' => ''];
    }

    #[On('lov.selected.codingAlergiObat')]
    public function onAlergiObatSelected(string $target, ?array $payload): void
    {
        $productId = trim((string) ($payload['product_id'] ?? ''));
        $namaObat = (string) ($payload['product_name'] ?? '');
        $this->formAlergi = [...$this->formAlergi, 'productId' => $productId, 'nama' => $namaObat, 'kode' => '', 'display' => ''];
        if ($productId === '') {
            return;
        }

        $kfa = E01MedicationKfa::kfaProduk($productId);
        if ($kfa === null) {
            $this->dispatch('toast', type: 'error', message: 'Obat ' . $namaObat . ' belum punya kode KFA di master obat — lengkapi dulu di Master Obat.');
            return;
        }
        $this->formAlergi = [...$this->formAlergi, 'kode' => $kfa['kfaCode'], 'display' => $kfa['kfaDisplay'] ?: $namaObat];
    }

    public function tambahAlergi(): void
    {
        if (($this->koding['alergi']['adaAlergi'] ?? '') !== 'Ya') {
            return;
        }

        $obat = $this->formAlergi['jenis'] === 'medication';
        $this->validateWithToast(
            [
                'formAlergi.jenis' => ['required', 'in:' . implode(',', array_keys(AlergiAlergen::JENIS))],
                'formAlergi.kode' => ['required'],
                'formAlergi.keparahan' => ['required', 'in:' . implode(',', array_keys(AlergiAlergen::KEPARAHAN))],
            ],
            [
                'formAlergi.kode.required' => $obat ? 'Pilih obat yang sudah punya kode KFA di master obat.' : 'Pilih kode SNOMED alergen.',
                'formAlergi.jenis.required' => ':attribute wajib diisi.',
                'formAlergi.jenis.in' => ':attribute tidak valid.',
                'formAlergi.keparahan.required' => ':attribute wajib diisi.',
                'formAlergi.keparahan.in' => ':attribute tidak valid.',
            ],
            ['formAlergi.jenis' => 'Jenis Alergi', 'formAlergi.kode' => $obat ? 'Obat (KFA)' : 'Alergen (SNOMED)', 'formAlergi.keparahan' => 'Tingkat Keparahan'],
        );

        $form = $this->formAlergi;
        $alergenList = $this->koding['alergi']['alergenList'] ?? [];
        if (AlergiAlergen::sudahAda($alergenList, $form['jenis'], $form['kode'])) {
            $this->dispatch('toast', type: 'info', message: 'Alergen itu sudah ada di daftar.');
            return;
        }

        $alergenList[] = AlergiAlergen::barisBaru($form['jenis'], $form['kode'], $form['display'], $form['nama'], $form['keparahan'], $form['productId']);
        $this->koding['alergi']['alergenList'] = $alergenList;

        $this->resetFormAlergi($form['jenis']);
        $this->incrementVersion('lov-coding-alergi');
    }

    public function hapusAlergi(int $index): void
    {
        if (isset($this->koding['alergi']['alergenList'][$index])) {
            unset($this->koding['alergi']['alergenList'][$index]);
            $this->koding['alergi']['alergenList'] = array_values($this->koding['alergi']['alergenList']);
        }
    }

    /**
     * Simpan kode di atas data segar (row lock). Teks klinis EMR tak ditulis — kecuali teks keluhan
     * penyerta, yang memang tak punya tempat di form EMR siklik. Boleh walau EMR terkunci.
     */
    #[On('save-coding-fhir-rj')]
    #[Authorize('rj.emr.codingFhir')]
    public function save(string $rjNo): void
    {
        if (empty($this->rjNo) || (string) $this->rjNo !== $rjNo) {
            return;
        }

        $this->validateWithToast(
            ['koding.keluhanPenyerta.teks' => ['nullable', 'string', 'max:1000']],
            [],
            ['koding.keluhanPenyerta.teks' => 'Keterangan Keluhan Penyerta'],
        );

        try {
            DB::transaction(function () {
                $this->lockRJRow($this->rjNo);
                $data = $this->findDataRJ($this->rjNo) ?? [];
                if (empty($data)) {
                    throw new \RuntimeException('Data RJ tidak ditemukan, simpan dibatalkan.');
                }

                $data['anamnesa'] = (array) ($data['anamnesa'] ?? []);
                $data['anamnesa']['keluhanPenyerta'] = [
                    ...(array) ($data['anamnesa']['keluhanPenyerta'] ?? []),
                    'keluhanPenyerta' => trim((string) ($this->koding['keluhanPenyerta']['teks'] ?? '')),
                    'snomedList' => array_values($this->koding['keluhanPenyerta']['snomedList'] ?? []),
                ];
                foreach (RiwayatPenyakitPribadi::NODE as $jenis => $node) {
                    $data['anamnesa'][$node] = (array) ($data['anamnesa'][$node] ?? []);
                    $data['anamnesa'][$node]['snomedList'] = array_values($this->koding[$jenis]['snomedList'] ?? []);
                }
                $data['anamnesa']['riwayatPenyakitKeluarga'] = (array) ($data['anamnesa']['riwayatPenyakitKeluarga'] ?? []);
                $data['anamnesa']['riwayatPenyakitKeluarga']['snomedList'] = array_values($this->koding['keluarga']['snomedList'] ?? []);
                $data['anamnesa']['riwayatPengobatan'] = (array) ($data['anamnesa']['riwayatPengobatan'] ?? []);
                $data['anamnesa']['riwayatPengobatan']['obatList'] = array_values($this->koding['pengobatan']['obatList'] ?? []);

                // Kode keluhan utama.
                $data['anamnesa']['keluhanUtama'] = (array) ($data['anamnesa']['keluhanUtama'] ?? []);
                foreach (['snomedCode', 'snomedDisplayEn', 'snomedDisplayId'] as $kunci) {
                    $data['anamnesa']['keluhanUtama'][$kunci] = (string) ($this->koding['keluhanUtama'][$kunci] ?? '');
                }

                // Daftar alergen — hanya bila "Ya" dan teks alergi di DB masih sama dengan yang dikode (perawat bisa
                // mengganti teks sesudah layar ini dibuka). Kode tunggal lama dikosongkan: barisnya sudah masuk daftar.
                $alergiDb = C10AllergyIntoleranceSnomed::normalisasi((array) ($data['anamnesa']['alergi'] ?? []));
                $teksDikode = trim((string) ($this->koding['alergi']['teks'] ?? ''));
                if (($alergiDb['adaAlergi'] ?? '') === 'Ya' && trim((string) ($alergiDb['alergi'] ?? '')) === $teksDikode) {
                    $alergenList = array_values($this->koding['alergi']['alergenList'] ?? []);
                    $data['anamnesa']['alergi'] = [...(array) ($data['anamnesa']['alergi'] ?? []), ...$alergiDb, 'alergenList' => $alergenList,
                        'snomedCode' => '', 'snomedDisplayEn' => '', 'snomedDisplayId' => ''];
                    $this->sinkronAlergenMaster((string) ($data['regNo'] ?? ''), $teksDikode, $alergenList);
                }

                $this->updateJsonRJ((int) $this->rjNo, $data);
                $this->muatDariDokumen($data);

                $this->appendAdminLogRJ((int) $this->rjNo, 'Coding SATUSEHAT Anamnesa — keluhan penyerta ' . count($data['anamnesa']['keluhanPenyerta']['snomedList']) . ' kode'
                    . ', riwayat sekarang ' . count($data['anamnesa']['riwayatPenyakitSekarangUmum']['snomedList']) . ' kode'
                    . ', riwayat dahulu ' . count($data['anamnesa']['riwayatPenyakitDahulu']['snomedList']) . ' kode'
                    . ', riwayat keluarga ' . count($data['anamnesa']['riwayatPenyakitKeluarga']['snomedList']) . ' kode'
                    . ', riwayat pengobatan ' . count($data['anamnesa']['riwayatPengobatan']['obatList']) . ' obat', 'MR');
            });

            $this->dispatch('toast', type: 'success', message: 'Coding SATUSEHAT tersimpan.');
            $this->dispatch('rj-satu-sehat.refresh', rjNo: (string) $this->rjNo);

            // SATUSEHAT otomatis (saklar SATUSEHAT_ANTREAN): kode baru terpasang → keluhan, riwayat, alergi.
            if (!AntreanSatuSehat::jadwalkanPemicuRj((string) $this->rjNo, 'simpan-coding')) {
                $this->dispatch('toast', type: 'warning', message: AntreanSatuSehat::PESAN_TAK_MASUK_ANTREAN, title: 'SATUSEHAT');
            }
        } catch (\Throwable $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal menyimpan coding: ' . $e->getMessage());
        }
    }
};
?>

<x-border-form title="Anamnesa">
    <div class="space-y-3">
        @include('pages.transaksi.rj.coding-fhir-rj.anamnesa.tabs.keluhan')
        @include('pages.transaksi.rj.coding-fhir-rj.anamnesa.tabs.riwayat-penyakit')
        @include('pages.transaksi.rj.coding-fhir-rj.anamnesa.tabs.riwayat-keluarga')
        @include('pages.transaksi.rj.coding-fhir-rj.anamnesa.tabs.riwayat-pengobatan')
        @include('pages.transaksi.rj.coding-fhir-rj.anamnesa.tabs.alergi')
        @include('pages.transaksi.rj.coding-fhir-rj.anamnesa.tabs.status-psikologis')
    </div>
</x-border-form>
