<?php

use Livewire\Component;
use Carbon\Carbon;
use Livewire\Attributes\Authorize;
use Illuminate\Support\Facades\Gate;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;
use App\Http\Traits\WithValidationToast\WithValidationToastTrait;
use Illuminate\Support\Facades\DB;
use App\Http\Traits\Master\MasterPasien\MasterPasienTrait;
use App\Http\Traits\BPJS\PcareTrait;
use App\Support\Terminologi\C10AllergyIntoleranceSnomed;
use App\Support\Terminologi\AlergiPcare;
use App\Support\RiwayatPenyakitPribadi;
use App\Support\RiwayatPenyakitKeluarga;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;

new class extends Component {
    use EmrRJTrait, MasterPasienTrait, PcareTrait, WithRenderVersioningTrait, WithValidationToastTrait;

    #[Locked]
    public bool $isFormLocked = false;
    #[Locked] // prop dari EMR; dipakai WHERE simpan
    public ?int $rjNo = null;
    public array $dataDaftarPoliRJ = [];

    // renderVersions
    public array $renderVersions = [];
    protected array $renderAreas = ['modal-anamnesa-rj'];

    /* -------------------------
     | LOV alergi BPJS PCare (jenis: 01=Makanan, 02=Udara, 03=Obat)
     * ------------------------- */
    public array $alergiMakananOptions = [];
    public array $alergiUdaraOptions   = [];
    public array $alergiObatOptions    = [];

    /* -------------------------
     | Rekonsiliasi Obat — input row buat add (cleared setelah submit)
     * ------------------------- */
    public array $rekonsiliasiObatInput = ['namaObat' => '', 'dosis' => '', 'rute' => ''];

    /** Node anamnesa yang daftarnya terisi dari master pasien (kunjungan sebelumnya) — untuk catatan di form. */
    public array $dariKunjunganSebelumnya = [];

    /*
     | Entry riwayat penyakit BERSTRUKTUR (model SATUSEHAT Playbook RJ bab 3d/3e), penyakit masih teks:
     | anamnesa.riwayatPenyakitSekarangUmum.daftar[] {penyakit, tglMulai}, riwayatPenyakitDahulu.daftar[]
     | {penyakit, usiaTahun}, riwayatPenyakitKeluarga.daftar[] {hubungan, penyakit, keterangan}.
     | Kode SNOMED-nya diisi TERPISAH di layar Coding SATUSEHAT (snomedList, idEmr = id baris ini).
     */
    public array $riwayatInput = [];

    /* ===============================
     | OPEN REKAM MEDIS PERAWAT - ANAMNESA
     =============================== */
    #[On('open-rm-anamnesa-rj')]
    public function openAnamnesa($rjNo): void
    {
        Gate::authorize('pintu.emr-rj.rekam-medis.open');
        if (empty($rjNo)) {
            return;
        }

        $this->rjNo = $rjNo;

        $this->resetForm();
        $this->resetValidation();
        // Ambil data kunjungan RJ
        $dataDaftarPoliRJ = $this->findDataRJ($rjNo);

        if (!$dataDaftarPoliRJ) {
            $this->dispatch('toast', type: 'error', message: 'Data Rawat Jalan tidak ditemukan.');
            return;
        }

        $this->dataDaftarPoliRJ = $dataDaftarPoliRJ;

        // Lengkapi node anamnesa dengan bawaan SEKARANG (bukan hanya bila kosong): node bisa sudah ada tapi
        // sebagian — mis. layar Coding SATUSEHAT menulis keluhanUtama lebih dulu. Tanpa ini key *Tab hilang,
        // kondisi tab di view gagal dan kolom S tampil kosong pada render pertama (merge di rendering()
        // baru terbaca render berikutnya).
        $this->dataDaftarPoliRJ['anamnesa'] = array_replace_recursive(
            $this->getDefaultAnamnesa(),
            (array) ($this->dataDaftarPoliRJ['anamnesa'] ?? [])
        );

        // ✅ Ambil data pasien dari master pasien (untuk alergi & riwayat penyakit)
        $pasienData = $this->findDataMasterPasien($dataDaftarPoliRJ['regNo']);

        // ✅ Isi alergi jika ada di data pasien
        if (isset($pasienData['pasien']['alergi'])) {
            // Masukkan ke struktur anamnesa
            $this->dataDaftarPoliRJ['anamnesa']['alergi']['alergi'] = $pasienData['pasien']['alergi'];
        }

        // ✅ Isi kode SNOMED alergi dari master pasien — supaya kunjungan berikutnya tak
        // perlu pilih LOV ulang. Kode HANYA ikut kalau teks alerginya juga ikut dari master;
        // kalau tidak, kode bisa "menempel" ke teks alergi lain (mis. dokter mengetik alergi
        // baru) dan salah kode.
        if (isset($pasienData['pasien']['alergi']) && !empty($pasienData['pasien']['alergiSnomedCode'])) {
            $this->dataDaftarPoliRJ['anamnesa']['alergi']['snomedCode'] = $pasienData['pasien']['alergiSnomedCode'];
            $this->dataDaftarPoliRJ['anamnesa']['alergi']['snomedDisplayEn'] = $pasienData['pasien']['alergiSnomedDisplayEn'] ?? '';
            $this->dataDaftarPoliRJ['anamnesa']['alergi']['snomedDisplayId'] = $pasienData['pasien']['alergiSnomedDisplayId'] ?? '';
        }

        // ✅ Riwayat penyakit dahulu & keluarga dari master pasien bila kunjungan ini belum punya daftar:
        // daftar berstruktur (kunjungan sebelumnya) dulu; bila belum ada, teks lama (dahulu saja).
        $this->dariKunjunganSebelumnya = [];
        foreach (['riwayatPenyakitDahulu', 'riwayatPenyakitKeluarga'] as $node) {
            $daftarMaster = array_values((array) ($pasienData['pasien'][$node . 'Daftar'] ?? []));
            if ($daftarMaster !== [] && empty($this->dataDaftarPoliRJ['anamnesa'][$node]['daftar'])) {
                $this->dataDaftarPoliRJ['anamnesa'][$node]['daftar'] = $daftarMaster;
                $this->dariKunjunganSebelumnya[] = $node;
            }
        }
        if (empty($this->dataDaftarPoliRJ['anamnesa']['riwayatPenyakitDahulu']['daftar']) && isset($pasienData['pasien']['riwayatPenyakitDahulu'])) {
            $this->dataDaftarPoliRJ['anamnesa']['riwayatPenyakitDahulu']['riwayatPenyakitDahulu'] = $pasienData['pasien']['riwayatPenyakitDahulu'];
        }

        // ✅ Seragamkan node alergi + turunkan radio "Ada Alergi?" (Tidak -> SNOMED
        // 716186003). Record lama tak punya key adaAlergi -> diturunkan dari teksnya, jadi
        // tak perlu migrasi data. Dipasang di sini (form DIBUKA) supaya petugas MELIHAT
        // jawabannya & bisa mengubah — bukan disisipkan diam-diam saat simpan.
        // Key BPJS PCare di node yang sama dibiarkan utuh. Lihat App\Support\Terminologi\C10AllergyIntoleranceSnomed.
        // Key legacy siklik-lite `alergiMakanan` → `alergiMakan` (harus SEBELUM default '00' di-merge
        // oleh rendering()). Lihat App\Support\Terminologi\AlergiPcare.
        $this->dataDaftarPoliRJ['anamnesa']['alergi'] = C10AllergyIntoleranceSnomed::normalisasi(
            AlergiPcare::normalisasiKey($this->dataDaftarPoliRJ['anamnesa']['alergi'] ?? []),
        );

        // Pre-load 3 alergi options dari cache ref_bpjs_table (silent).
        $this->preloadAlergiOptions();

        // 🔥 INCREMENT: Refresh seluruh modal anamnesa
        $this->incrementVersion('modal-anamnesa-rj');

        // Cek status lock
        if ($this->checkEmrRJStatus($rjNo)) {
            $this->isFormLocked = true;
        }
    }

    /**
     * Radio "Ada Alergi?" diubah -> seragamkan node lewat sumber tunggal.
     * 'Tidak' membuang teks & kode zat lalu memasang 716186003; 'Ya' mengosongkan
     * teks/kode "tidak ada" supaya petugas mengisi zat yang sebenarnya.
     */
    public function updatedDataDaftarPoliRJAnamnesaAlergiAdaAlergi(): void
    {
        $this->dataDaftarPoliRJ['anamnesa']['alergi'] = self::alergiBpjsTidakAda(C10AllergyIntoleranceSnomed::normalisasi(
            $this->dataDaftarPoliRJ['anamnesa']['alergi'] ?? [],
        ));
    }

    /**
     * "Ada Alergi? Tidak" → alergi BPJS (makanan/udara/obat) dipaksa '00' Tidak Ada. Isiannya disembunyikan
     * di form saat Tidak, jadi pilihan lama TIDAK boleh tertinggal tak terlihat lalu ikut payload PCare.
     */
    private static function alergiBpjsTidakAda(array $alergi): array
    {
        if (($alergi['adaAlergi'] ?? '') !== 'Tidak') {
            return $alergi;
        }
        foreach (['alergiMakan', 'alergiUdara', 'alergiObat'] as $kunci) {
            $alergi[$kunci] = '00';
            $alergi[$kunci . 'Desc'] = 'Tidak Ada';
        }

        return $alergi;
    }

    /* ===============================
     | GET DEFAULT ANAMNESA STRUCTURE
     =============================== */
    private function getDefaultAnamnesa(): array
    {
        return [
            'pengkajianPerawatanTab' => 'Pengkajian',
            'pengkajianPerawatan' => [
                'perawatPenerima' => '',
                'jamDatang' => '',
            ],

            'keluhanUtamaTab' => 'Keluhan Utama',
            'keluhanUtama' => [
                'keluhanUtama' => '',
                'snomedCode' => '',
                'snomedDisplayEn' => '',
                'snomedDisplayId' => '',
            ],

            'anamnesaDiperolehTab' => 'Anamnesa Diperoleh',
            'anamnesaDiperoleh' => [
                'autoanamnesa' => [],
                'allonanamnesa' => [],
                'anamnesaDiperolehDari' => '',
            ],

            'riwayatPenyakitSekarangUmumTab' => 'Riwayat Penyakit Sekarang (Umum)',
            'riwayatPenyakitSekarangUmum' => [
                'riwayatPenyakitSekarangUmum' => '',
                'daftar' => [],
            ],

            'riwayatPenyakitDahuluTab' => 'Riwayat Penyakit (Dahulu)',
            'riwayatPenyakitDahulu' => [
                'riwayatPenyakitDahulu' => '',
                'daftar' => [],
            ],

            'rekonsiliasiObatTab' => 'Rekonsiliasi Obat',
            'rekonsiliasiObat'    => [],

            'alergiTab' => 'Alergi',
            'alergi' => [
                'adaAlergi' => '', // diturunkan normalisasi() dari teks — JANGAN preset 'Tidak'
                'alergi' => '',
                'snomedCode' => '',
                'snomedDisplayEn' => '',
                'snomedDisplayId' => '',
                // BPJS PCare alergi (jenis 01/02/03) — default 00 = Tidak Ada
                'alergiMakan'      => '00',
                'alergiMakanDesc'  => 'Tidak Ada',
                'alergiUdara'      => '00',
                'alergiUdaraDesc'  => 'Tidak Ada',
                'alergiObat'       => '00',
                'alergiObatDesc'   => 'Tidak Ada',
            ],

            // Riwayat penyakit keluarga (Playbook RJ bab 3e, FamilyMemberHistory): daftar[] berstruktur;
            // teksnya ringkasan otomatis dari daftar. Kodenya diisi di layar Coding SATUSEHAT (snomedList).
            'riwayatPenyakitKeluarga' => [
                'riwayatPenyakitKeluarga' => '',
                'daftar' => [],
            ],

            // 'rekonsiliasiObatTab' => 'Rekonsiliasi Obat',
            // 'rekonsiliasiObat' => [],

            // 'lainLainTab' => 'lain-Lain',
            // 'lainLain' => [
            //     'merokok' => [],
            //     'terpaparRokok' => [],
            // ],

            // 'faktorResikoTab' => 'Faktor Resiko',
            // 'faktorResiko' => [
            //     'hipertensi' => [],
            //     'diabetesMelitus' => [],
            //     'penyakitJantung' => [],
            //     'asma' => [],
            //     'stroke' => [],
            //     'liver' => [],
            //     'tuberculosisParu' => [],
            //     'rokok' => [],
            //     'minumAlkohol' => [],
            //     'ginjal' => [],
            //     'lainLain' => '',
            // ],

            // 'penyakitKeluargaTab' => 'Riwayat Penyakit Keluarga',
            // 'penyakitKeluarga' => [
            //     'hipertensi' => [],
            //     'diabetesMelitus' => [],
            //     'penyakitJantung' => [],
            //     'asma' => [],
            //     'lainLain' => '',
            // ],

            // 'statusFungsionalTab' => 'Status Fungsional',
            // 'statusFungsional' => [
            //     'tongkat' => [],
            //     'kursiRoda' => [],
            //     'brankard' => [],
            //     'walker' => [],
            //     'lainLain' => '',
            // ],

            // 'cacatTubuhTab' => 'Cacat Tubuh',
            // 'cacatTubuh' => [
            //     'cacatTubuh' => [],
            //     'sebutCacatTubuh' => '',
            // ],

            'statusPsikologisTab' => 'Status Psikologis',
            'statusPsikologis' => [
                'tidakAdaKelainan' => [],
                'marah' => [],
                'ccemas' => [],
                'takut' => [],
                'sedih' => [],
                'cenderungBunuhDiri' => [],
                'sebutstatusPsikologis' => '',
            ],

            'statusMentalTab' => 'Status Mental',
            'statusMental' => [
                'statusMental' => '',
                'statusMentalOption' => [['statusMental' => 'Sadar dan Orientasi Baik'], ['statusMental' => 'Ada Masalah Perilaku'], ['statusMental' => 'Perilaku Kekerasan yang dialami sebelumnya']],
                'keteranganStatusMental' => '',
            ],

            // 'hubunganDgnKeluargaTab' => 'Sosial',
            // 'hubunganDgnKeluarga' => [
            //     'hubunganDgnKeluarga' => '',
            //     'hubunganDgnKeluargaOption' => [['hubunganDgnKeluarga' => 'Baik'], ['hubunganDgnKeluarga' => 'Tidak Baik']],
            // ],

            // 'tempatTinggalTab' => 'Tempat Tinggal',
            // 'tempatTinggal' => [
            //     'tempatTinggal' => '',
            //     'tempatTinggalOption' => [['tempatTinggal' => 'Rumah'], ['tempatTinggal' => 'Panti'], ['tempatTinggal' => 'Lain-lain']],
            //     'keteranganTempatTinggal' => '',
            // ],

            // 'spiritualTab' => 'Spiritual',
            // 'spiritual' => [
            //     'spiritual' => 'Islam',
            //     'ibadahTeratur' => '',
            //     'ibadahTeraturOptions' => [['ibadahTeratur' => 'Ya'], ['ibadahTeratur' => 'Tidak']],
            //     'nilaiKepercayaan' => '',
            //     'nilaiKepercayaanOptions' => [['nilaiKepercayaan' => 'Ya'], ['nilaiKepercayaan' => 'Tidak']],
            //     'keteranganSpiritual' => '',
            // ],

            // 'ekonomiTab' => 'Ekonomi',
            // 'ekonomi' => [
            //     'pengambilKeputusan' => 'Ayah',
            //     'pekerjaan' => 'Swasta',
            //     'penghasilanBln' => '',
            //     'penghasilanBlnOptions' => [['penghasilanBln' => '< 5Jt'], ['penghasilanBln' => '5Jt - 10Jt'], ['penghasilanBln' => '>10Jt']],
            //     'keteranganEkonomi' => '',
            // ],

            // 'edukasiTab' => 'Edukasi',
            // 'edukasi' => [
            //     'pasienKeluargaMenerimaInformasi' => '',
            //     'pasienKeluargaMenerimaInformasiOptions' => [['pasienKeluargaMenerimaInformasi' => 'Ya'], ['pasienKeluargaMenerimaInformasi' => 'Tidak']],
            //     'hambatanEdukasi' => '',
            //     'keteranganHambatanEdukasi' => '',
            //     'hambatanEdukasiOptions' => [['hambatanEdukasi' => 'Ya'], ['hambatanEdukasi' => 'Tidak']],
            //     'penerjemah' => '',
            //     'keteranganPenerjemah' => '',
            //     'penerjemahOptions' => [['penerjemah' => 'Ya'], ['penerjemah' => 'Tidak']],
            //     'diagPenyakit' => [],
            //     'obat' => [],
            //     'dietNutrisi' => [],
            //     'rehabMedik' => [],
            //     'managemenNyeri' => [],
            //     'penggunaanAlatMedis' => [],
            //     'hakKewajibanPasien' => [],
            //     'edukasiFollowUp' => '',
            //     'segeraKembaliRjjika' => '',
            //     'informedConsent' => '',
            //     'keteranganEdukasi' => '',
            // ],

            // 'screeningGiziTab' => 'Screening Gizi',
            // 'screeningGizi' => [
            //     'perubahanBB3Bln' => '',
            //     'perubahanBB3BlnScore' => '0',
            //     'perubahanBB3BlnOptions' => [['perubahanBB3Bln' => 'Ya (1)'], ['perubahanBB3Bln' => 'Tidak (0)']],
            //     'jmlPerubahabBB' => '',
            //     'jmlPerubahabBBScore' => '0',
            //     'jmlPerubahabBBOptions' => [['jmlPerubahabBB' => '0,5Kg-1Kg (1)'], ['jmlPerubahabBB' => '>5Kg-10Kg (2)'], ['jmlPerubahabBB' => '>10Kg-15Kg (3)'], ['jmlPerubahabBB' => '>15Kg-20Kg (4)']],
            //     'intakeMakanan' => '',
            //     'intakeMakananScore' => '0',
            //     'intakeMakananOptions' => [['intakeMakanan' => 'Ya (1)'], ['intakeMakanan' => 'Tidak (0)']],
            //     'keteranganScreeningGizi' => '',
            //     'scoreTotalScreeningGizi' => '0',
            //     'tglScreeningGizi' => '',
            // ],

            'batukTab' => 'Screening Batuk',
            'batuk' => [
                'riwayatDemam' => [],
                'keteranganRiwayatDemam' => '',
                'berkeringatMlmHari' => [],
                'keteranganBerkeringatMlmHari' => '',
                'bepergianDaerahWabah' => [],
                'keteranganBepergianDaerahWabah' => '',
                'riwayatPakaiObatJangkaPanjangan' => [],
                'keteranganRiwayatPakaiObatJangkaPanjangan' => '',
                'BBTurunTanpaSebab' => [],
                'keteranganBBTurunTanpaSebab' => '',
                'pembesaranGetahBening' => [],
                'keteranganPembesaranGetahBening' => '',
            ],
        ];
    }

    /* ===============================
     | CLOSE MODAL
     =============================== */
    public function closeModal(): void
    {
        $this->resetValidation();
        $this->resetForm();
        $this->dispatch('close-modal', name: 'rm-anamnesa-actions');
    }

    protected function rules(): array
    {
        $rules['dataDaftarPoliRJ.anamnesa.pengkajianPerawatan.jamDatang'] = 'date_format:d/m/Y H:i:s';
        return $rules;
    }

    protected function messages(): array
    {
        return [
            'dataDaftarPoliRJ.anamnesa.pengkajianPerawatan.jamDatang.date_format' => ':attribute harus dalam format dd/mm/yyyy hh:mi:ss',
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'dataDaftarPoliRJ.anamnesa.pengkajianPerawatan.jamDatang' => 'Waktu Datang',
        ];
    }

    /* ===============================
 | SAVE ANAMNESA
 =============================== */
    #[On('save-rm-anamnesa-rj')]
    #[Authorize('pintu.emr-rj.rekam-medis.open')]
    public function save(): void
    {
        // 1. Read-only guard — selalu dengan toast
        if ($this->isFormLocked) {
            $this->dispatch('toast', type: 'error', message: 'Form dalam mode read-only, tidak dapat menyimpan data.');
            return;
        }

        // 2. Guard: properti lokal belum ter-load
        if (empty($this->dataDaftarPoliRJ)) {
            $this->dispatch('toast', type: 'error', message: 'Data kunjungan tidak ditemukan, silakan buka ulang form.');
            return;
        }

        // 3. Validasi Livewire rules
        $this->validateWithToast();

        try {
            DB::transaction(function () {
                // 4. Lock row di DB (SELECT FOR UPDATE) — cegah race condition
                $this->lockRJRow($this->rjNo);

                // 5. Ambil data terkini dari DB (setelah lock)
                $data = $this->findDataRJ($this->rjNo) ?? [];

                // 6. Guard: data DB kosong — jangan overwrite JSON dengan array kosong
                if (empty($data)) {
                    $this->dispatch('toast', type: 'error', message: 'Data RJ tidak ditemukan, simpan dibatalkan.');
                    return;
                }

                // Tangkap status baru/lama sebelum overwrite (key anamnesa belum ada saat pertama disimpan)
                $isBaru = empty($data['anamnesa']);

                // 7. Set hanya key 'anamnesa' — key lain tidak tersentuh.
                //    Key legacy alergiMakanan (bila ada) dicerminkan dari alergiMakan (AlergiPcare).
                //    Kode milik layar Coding SATUSEHAT diambil dari DB (bukan salinan form yang mungkin basi).
                $data['anamnesa'] = $this->pertahankanKodeCoding($data['anamnesa'] ?? [], self::ringkasDaftarRiwayat($this->dataDaftarPoliRJ['anamnesa'] ?? []));
                if (isset($data['anamnesa']['alergi']) && is_array($data['anamnesa']['alergi'])) {
                    $data['anamnesa']['alergi'] = AlergiPcare::cerminLegacy(self::alergiBpjsTidakAda($data['anamnesa']['alergi']));
                }

                // 8. Persist + sync properti lokal
                $this->updateJsonRJ($this->rjNo, $data);
                $this->dataDaftarPoliRJ = $data;

                // 9. Side effect: sync alergi & riwayat penyakit ke master pasien
                $this->updateRiwayatMedisPasien();

                // 10. Audit log (kategori Rekam Medis)
                $this->appendAdminLogRJ((int) $this->rjNo, ($isBaru ? 'Buat' : 'Update') . ' Anamnesa — jam datang ' . ($this->dataDaftarPoliRJ['anamnesa']['pengkajianPerawatan']['jamDatang'] ?? '-'), 'MR');
            });

            $this->afterSave('Anamnesa berhasil disimpan.');
        } catch (\RuntimeException $e) {
            // lockRJRow() throws RuntimeException jika row tidak ditemukan
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal menyimpan: ' . $e->getMessage());
        }
    }

    private function updateRiwayatMedisPasien(): void
    {
        $regNo = $this->dataDaftarPoliRJ['regNo'];

        // Ambil data pasien
        $pasienData = $this->findDataMasterPasien($regNo);

        $updated = false;

        // ✅ Update Alergi (text) + kode SNOMED-nya
        if (!empty(($alergi = $this->dataDaftarPoliRJ['anamnesa']['alergi']['alergi'] ?? ''))) {
            $pasienData['pasien']['alergi'] = $alergi;
            // Kode SNOMED ikut teksnya — SELALU ditimpa (termasuk jadi kosong) supaya kode
            // lama tak tertinggal menempel pada teks alergi yang sudah diganti. Tanpa ini,
            // petugas yang mengganti teks jadi "allopurinol" tanpa memilih LOV akan membawa
            // kode 716186003 = "No known allergy" -> melapor pasien TIDAK punya alergi
            // padahal alergi.
            $pasienData['pasien']['alergiSnomedCode'] = $this->dataDaftarPoliRJ['anamnesa']['alergi']['snomedCode'] ?? '';
            $pasienData['pasien']['alergiSnomedDisplayEn'] = $this->dataDaftarPoliRJ['anamnesa']['alergi']['snomedDisplayEn'] ?? '';
            $pasienData['pasien']['alergiSnomedDisplayId'] = $this->dataDaftarPoliRJ['anamnesa']['alergi']['snomedDisplayId'] ?? '';
            $updated = true;
        }

        // ✅ Update Riwayat Penyakit Dahulu (text)
        if (!empty(($riwayat = $this->dataDaftarPoliRJ['anamnesa']['riwayatPenyakitDahulu']['riwayatPenyakitDahulu'] ?? ''))) {
            $pasienData['pasien']['riwayatPenyakitDahulu'] = $riwayat;
            $updated = true;
        }

        // ✅ Daftar riwayat penyakit dahulu & keluarga — dipakai ulang kunjungan berikutnya (riwayat sekarang tidak).
        foreach (['riwayatPenyakitDahulu', 'riwayatPenyakitKeluarga'] as $node) {
            $daftar = array_values((array) ($this->dataDaftarPoliRJ['anamnesa'][$node]['daftar'] ?? []));
            if ($daftar !== []) {
                $pasienData['pasien'][$node . 'Daftar'] = $daftar;
                $pasienData['pasien'][$node] = (string) ($this->dataDaftarPoliRJ['anamnesa'][$node][$node] ?? '');
                $updated = true;
            }
        }

        // ✅ Update jika ada perubahan
        if ($updated) {
            $pasienData['pasien']['regNo'] = $regNo;
            $this->updateJsonMasterPasien($regNo, $pasienData);
        }
    }
    /* ===============================
     | SET PERAWAT PENERIMA
     =============================== */
    public function setPerawatPenerima(): void
    {
        if ($this->isFormLocked) {
            return;
        }

        if (auth()->user()->hasRole('Perawat')) {
            if ($pesanPetugas = \App\Support\PetugasLogin::pesanBelumLengkap()) {
                $this->dispatch('toast', type: 'error', message: $pesanPetugas);
                return;
            }
            $this->dataDaftarPoliRJ['anamnesa']['pengkajianPerawatan']['perawatPenerima'] = auth()->user()->myuser_name;
            $this->dataDaftarPoliRJ['anamnesa']['pengkajianPerawatan']['perawatPenerimaCode'] = auth()->user()->myuser_code;

            // ✅ Auto-isi jam datang saat TTD perawat (hanya jika belum diisi)
            if (empty($this->dataDaftarPoliRJ['anamnesa']['pengkajianPerawatan']['jamDatang'])) {
                $this->dataDaftarPoliRJ['anamnesa']['pengkajianPerawatan']['jamDatang'] = now()->format('d/m/Y H:i:s');
            }

            // 🔥 INCREMENT: Refresh untuk menampilkan perawat yang sudah di-set
            $this->incrementVersion('modal-anamnesa-rj');
        } else {
            $this->dispatch('toast', type: 'error', message: 'Hanya user dengan role Perawat yang dapat melakukan TTD-E.');
        }
    }

    private function afterSave(string $message): void
    {
        // 🔥 INCREMENT: Refresh seluruh modal anamnesa
        $this->incrementVersion('modal-anamnesa-rj');

        $this->dispatch('refresh-after-rj.saved');
        $this->dispatch('toast', type: 'success', message: $message);
    }

    /* ===============================
     | LOV SNOMED — Keluhan Utama
     =============================== */
    #[On('lov.selected.keluhanUtamaSnomed')]
    public function onKeluhanUtamaSnomedSelected(string $target, array $payload): void
    {
        $this->dataDaftarPoliRJ['anamnesa']['keluhanUtama']['snomedCode'] = $payload['snomed_code'] ?? '';
        $this->dataDaftarPoliRJ['anamnesa']['keluhanUtama']['snomedDisplayEn'] = $payload['display_en'] ?? '';
        $this->dataDaftarPoliRJ['anamnesa']['keluhanUtama']['snomedDisplayId'] = $payload['display_id'] ?? '';
    }

    #[On('lov.cleared.keluhanUtamaSnomed')]
    public function onKeluhanUtamaSnomedCleared(string $target): void
    {
        $this->dataDaftarPoliRJ['anamnesa']['keluhanUtama']['snomedCode'] = '';
        $this->dataDaftarPoliRJ['anamnesa']['keluhanUtama']['snomedDisplayEn'] = '';
        $this->dataDaftarPoliRJ['anamnesa']['keluhanUtama']['snomedDisplayId'] = '';
    }

    /* ===============================
     | LOV SNOMED — Alergi
     =============================== */
    #[On('lov.selected.alergiSnomed')]
    public function onAlergiSnomedSelected(string $target, array $payload): void
    {
        $this->dataDaftarPoliRJ['anamnesa']['alergi']['snomedCode'] = $payload['snomed_code'] ?? '';
        $this->dataDaftarPoliRJ['anamnesa']['alergi']['snomedDisplayEn'] = $payload['display_en'] ?? '';
        $this->dataDaftarPoliRJ['anamnesa']['alergi']['snomedDisplayId'] = $payload['display_id'] ?? '';
    }

    #[On('lov.cleared.alergiSnomed')]
    public function onAlergiSnomedCleared(string $target): void
    {
        $this->dataDaftarPoliRJ['anamnesa']['alergi']['snomedCode'] = '';
        $this->dataDaftarPoliRJ['anamnesa']['alergi']['snomedDisplayEn'] = '';
        $this->dataDaftarPoliRJ['anamnesa']['alergi']['snomedDisplayId'] = '';
    }

    /* ===============================
     | LOV Alergi BPJS PCare — Makanan/Udara/Obat
     |
     | jenis: 01=Makanan, 02=Udara, 03=Obat (sesuai BPJS PCare).
     | UI: tombol "Cari BPJS" → loadAlergi(jenis) → muncul dropdown
     |     → selectAlergi(jenis, kdAlergi, nmAlergi) → set anamnesa.
     =============================== */
    public function loadAlergiMakanan(): void { $this->loadAlergi('01'); }
    public function loadAlergiUdara(): void   { $this->loadAlergi('02'); }
    public function loadAlergiObat(): void    { $this->loadAlergi('03'); }

    /** Auto-load 3 alergi options (silent — dipanggil saat openAnamnesa). */
    private function preloadAlergiOptions(): void
    {
        foreach (['01', '02', '03'] as $jenis) {
            try {
                $refKey = ['01' => 'Alergi Makanan', '02' => 'Alergi Udara', '03' => 'Alergi Obat'][$jenis];
                $list = $this->loadRefBpjsCache($refKey);
                if ($list === null) continue; // cache kosong → tetap kosong, user bisa klik "Cari BPJS" manual

                $opts = collect($list)
                    ->map(fn($r) => [
                        'kdAlergi' => (string) ($r['kdAlergi'] ?? $r['kode'] ?? ''),
                        'nmAlergi' => (string) ($r['nmAlergi'] ?? $r['nama'] ?? ''),
                    ])
                    ->filter(fn($o) => $o['kdAlergi'] !== '')
                    ->values()
                    ->all();
                array_unshift($opts, ['kdAlergi' => '00', 'nmAlergi' => 'Tidak Ada']);

                match ($jenis) {
                    '01' => $this->alergiMakananOptions = $opts,
                    '02' => $this->alergiUdaraOptions   = $opts,
                    '03' => $this->alergiObatOptions    = $opts,
                };
            } catch (\Throwable $e) {
                \Log::warning('preloadAlergiOptions cache miss', ['jenis' => $jenis, 'err' => $e->getMessage()]);
            }
        }
    }

    /**
     * Wire dari select alergi → simpan kode + lookup desc dari options array.
     * jenis: '01'/'02'/'03'.
     */
    public function changeAlergi(string $jenis, string $kdAlergi): void
    {
        $opts = match ($jenis) {
            '01' => $this->alergiMakananOptions,
            '02' => $this->alergiUdaraOptions,
            '03' => $this->alergiObatOptions,
        };
        $found = collect($opts)->firstWhere('kdAlergi', $kdAlergi);
        $desc = $found['nmAlergi'] ?? 'Tidak Ada';

        $this->selectAlergi($jenis, $kdAlergi, $desc);
    }

    private function loadAlergi(string $jenis): void
    {
        try {
            // ===== 1) Coba ambil dari cache lokal ref_bpjs_table =====
            $refKey = match ($jenis) {
                '01' => 'Alergi Makanan',
                '02' => 'Alergi Udara',
                '03' => 'Alergi Obat',
            };
            $list = $this->loadRefBpjsCache($refKey);
            $source = 'cache';

            // ===== 2) Cache kosong → fallback hit BPJS API =====
            if ($list === null) {
                $resp = $this->getAlergi($jenis)->getOriginalContent();
                $code = $resp['metadata']['code'] ?? 0;
                if ($code != 200) {
                    $msg = $resp['metadata']['message'] ?? "code {$code}";
                    $this->dispatch('toast', type: 'error',
                        message: 'BPJS getAlergi: ' . $msg, title: 'BPJS');
                    return;
                }
                $list = $resp['response']['list'] ?? $resp['response'] ?? [];
                $source = 'api';
            }

            $opts = collect($list)
                ->map(fn($r) => [
                    'kdAlergi' => (string) ($r['kdAlergi'] ?? $r['kode'] ?? ''),
                    'nmAlergi' => (string) ($r['nmAlergi'] ?? $r['nama'] ?? ''),
                ])
                ->filter(fn($o) => $o['kdAlergi'] !== '')
                ->values()
                ->all();

            // Tambahin opsi "Tidak Ada" di paling atas (siklik-lite default)
            array_unshift($opts, ['kdAlergi' => '00', 'nmAlergi' => 'Tidak Ada']);

            match ($jenis) {
                '01' => $this->alergiMakananOptions = $opts,
                '02' => $this->alergiUdaraOptions   = $opts,
                '03' => $this->alergiObatOptions    = $opts,
            };

            if ($source === 'api') {
                $this->dispatch('toast', type: 'info',
                    message: 'Cache lokal kosong — diambil dari BPJS langsung. Sebaiknya sync via Master > Ref BPJS.',
                    title: 'BPJS', duration: 5000);
            }
        } catch (\Exception $e) {
            \Log::error('PCare getAlergi exception', ['jenis' => $jenis, 'error' => $e->getMessage()]);
            $this->dispatch('toast', type: 'error',
                message: 'Error PCare: ' . $e->getMessage(), title: 'BPJS');
        }
    }

    /**
     * Read decoded list dari ref_bpjs_table. Return null kalau row tidak ada
     * atau JSON invalid (caller harus fallback ke API).
     * Lookup case-insensitive (siklik-lite convention) — toleran terhadap
     * klinik existing yg casing-nya beda.
     */
    private function loadRefBpjsCache(string $refKey): ?array
    {
        $row = DB::table('ref_bpjs_table')
            ->whereRaw('upper(ref_keterangan) = upper(?)', [$refKey])
            ->value('ref_json');

        if (!$row) return null;

        $decoded = json_decode($row, true);
        return is_array($decoded) ? $decoded : null;
    }

    public function selectAlergi(string $jenis, string $kdAlergi, string $nmAlergi): void
    {
        $field = match ($jenis) {
            '01' => ['alergiMakan',  'alergiMakanDesc'],
            '02' => ['alergiUdara',  'alergiUdaraDesc'],
            '03' => ['alergiObat',   'alergiObatDesc'],
            default => null,
        };
        if (!$field) return;

        [$kdField, $descField] = $field;
        $this->dataDaftarPoliRJ['anamnesa']['alergi'][$kdField]   = $kdAlergi;
        $this->dataDaftarPoliRJ['anamnesa']['alergi'][$descField] = $nmAlergi;

        // Tutup dropdown opsi
        match ($jenis) {
            '01' => $this->alergiMakananOptions = [],
            '02' => $this->alergiUdaraOptions   = [],
            '03' => $this->alergiObatOptions    = [],
        };
    }

    /* ===============================
     | REKONSILIASI OBAT (anamnesa)
     |
     | List obat yg sedang dikonsumsi pasien sebelum kunjungan ini —
     | penting buat skrining interaksi obat saat dokter resepkan.
     | Disimpan di dataDaftarPoliRJ.anamnesa.rekonsiliasiObat[] (array of
     | {namaObat, dosis, rute}). Pola contek dari siklik-lite.
     =============================== */
    public function addRekonsiliasiObat(): void
    {
        $namaObat = trim((string) ($this->rekonsiliasiObatInput['namaObat'] ?? ''));
        $dosis    = trim((string) ($this->rekonsiliasiObatInput['dosis'] ?? ''));
        $rute     = trim((string) ($this->rekonsiliasiObatInput['rute'] ?? ''));

        if ($namaObat === '') {
            $this->dispatch('toast', type: 'error', message: 'Nama obat wajib diisi.');
            return;
        }

        $existing = $this->dataDaftarPoliRJ['anamnesa']['rekonsiliasiObat'] ?? [];
        $isDuplicate = collect($existing)
            ->contains(fn($i) => mb_strtolower($i['namaObat'] ?? '') === mb_strtolower($namaObat));

        if ($isDuplicate) {
            $this->dispatch('toast', type: 'warning', message: "Obat '{$namaObat}' sudah ada di daftar.");
            return;
        }

        $existing[] = [
            'namaObat' => $namaObat,
            'dosis'    => $dosis,
            'rute'     => $rute,
        ];
        $this->dataDaftarPoliRJ['anamnesa']['rekonsiliasiObat'] = $existing;

        $this->rekonsiliasiObatInput = ['namaObat' => '', 'dosis' => '', 'rute' => ''];
        $this->dispatch('toast', type: 'success', message: "Obat '{$namaObat}' ditambahkan.");
    }

    public function removeRekonsiliasiObat(string $namaObat): void
    {
        $list = collect($this->dataDaftarPoliRJ['anamnesa']['rekonsiliasiObat'] ?? [])
            ->reject(fn($i) => ($i['namaObat'] ?? '') === $namaObat)
            ->values()
            ->all();

        $this->dataDaftarPoliRJ['anamnesa']['rekonsiliasiObat'] = $list;
        $this->dispatch('toast', type: 'success', message: "Obat '{$namaObat}' dihapus.");
    }

    /* ===============================
     | RIWAYAT PENYAKIT BERSTRUKTUR (sekarang / dahulu / keluarga) — pola Rekonsiliasi Obat:
     | baris ditambah ke form, tersimpan bersama tombol Simpan.
     =============================== */
    private const NODE_RIWAYAT = [
        'sekarang' => 'riwayatPenyakitSekarangUmum',
        'dahulu' => 'riwayatPenyakitDahulu',
        'keluarga' => 'riwayatPenyakitKeluarga',
    ];

    private function resetRiwayatInput(?string $jenis = null): void
    {
        $kosong = [
            'sekarang' => ['penyakit' => '', 'tglMulai' => ''],
            'dahulu' => ['penyakit' => '', 'usiaTahun' => ''],
            'keluarga' => ['hubungan' => '', 'penyakit' => '', 'keterangan' => ''],
        ];
        if ($jenis === null) {
            $this->riwayatInput = $kosong;
            return;
        }
        $this->riwayatInput[$jenis] = $kosong[$jenis];
    }

    public function tambahRiwayat(string $jenis): void
    {
        if ($this->isFormLocked || !isset(self::NODE_RIWAYAT[$jenis])) {
            return;
        }

        $aturan = ["riwayatInput.{$jenis}.penyakit" => ['required', 'string', 'max:200']];
        $aturan += match ($jenis) {
            'sekarang' => ['riwayatInput.sekarang.tglMulai' => ['nullable', 'date_format:d/m/Y', 'before_or_equal:today']],
            'dahulu' => ['riwayatInput.dahulu.usiaTahun' => ['nullable', 'integer', 'min:0', 'max:120']],
            'keluarga' => [
                'riwayatInput.keluarga.hubungan' => ['required', 'in:' . implode(',', array_keys(RiwayatPenyakitKeluarga::HUBUNGAN))],
                'riwayatInput.keluarga.keterangan' => ['nullable', 'string', 'max:200'],
            ],
        };
        $this->validateWithToast($aturan, [], [
            "riwayatInput.{$jenis}.penyakit" => 'Penyakit',
            'riwayatInput.sekarang.tglMulai' => 'Mulai Diderita',
            'riwayatInput.dahulu.usiaTahun' => 'Usia Saat Menderita',
            'riwayatInput.keluarga.hubungan' => 'Hubungan Keluarga',
            'riwayatInput.keluarga.keterangan' => 'Keterangan',
        ]);

        $input = $this->riwayatInput[$jenis];
        $node = self::NODE_RIWAYAT[$jenis];
        $daftar = array_values((array) ($this->dataDaftarPoliRJ['anamnesa'][$node]['daftar'] ?? []));
        $duplikat = collect($daftar)->contains(fn($baris) => mb_strtolower(trim($baris['penyakit'] ?? '')) === mb_strtolower(trim($input['penyakit']))
            && ($jenis !== 'keluarga' || ($baris['hubungan'] ?? '') === $input['hubungan']));
        if ($duplikat) {
            $this->dispatch('toast', type: 'warning', message: "'{$input['penyakit']}' sudah ada di daftar.");
            return;
        }

        $daftar[] = $jenis === 'keluarga'
            ? RiwayatPenyakitKeluarga::barisEmr($input['hubungan'], $input['penyakit'], (string) $input['keterangan'])
            : RiwayatPenyakitPribadi::barisEmr($jenis, $input['penyakit'], (string) ($jenis === 'sekarang' ? $input['tglMulai'] : $input['usiaTahun']));
        $this->dataDaftarPoliRJ['anamnesa'][$node]['daftar'] = $daftar;
        $this->resetRiwayatInput($jenis);
    }

    public function setTglMulaiSekarang(): void
    {
        if (!$this->isFormLocked) {
            $this->riwayatInput['sekarang']['tglMulai'] = Carbon::now(config('app.timezone'))->format('d/m/Y');
        }
    }

    public function hapusRiwayat(string $jenis, string $id): void
    {
        if ($this->isFormLocked || !isset(self::NODE_RIWAYAT[$jenis])) {
            return;
        }
        $node = self::NODE_RIWAYAT[$jenis];
        $this->dataDaftarPoliRJ['anamnesa'][$node]['daftar'] = collect($this->dataDaftarPoliRJ['anamnesa'][$node]['daftar'] ?? [])
            ->reject(fn($baris) => ($baris['id'] ?? '') === $id)->values()->all();
    }

    /**
     * Teks riwayat dahulu & keluarga = ringkasan daftar (dibaca cetak RM, surat rujukan, kelengkapan EMR,
     * master pasien). Daftar kosong → teks dibiarkan (catatan bebas, mis. "Tidak ada", atau data lama).
     */
    private static function ringkasDaftarRiwayat(array $anamnesa): array
    {
        if (!empty($anamnesa['riwayatPenyakitDahulu']['daftar'])) {
            $anamnesa['riwayatPenyakitDahulu']['riwayatPenyakitDahulu'] = RiwayatPenyakitPribadi::teksDaftar($anamnesa['riwayatPenyakitDahulu']['daftar']);
        }
        if (!empty($anamnesa['riwayatPenyakitKeluarga']['daftar'])) {
            $anamnesa['riwayatPenyakitKeluarga']['riwayatPenyakitKeluarga'] = RiwayatPenyakitKeluarga::teksDaftar($anamnesa['riwayatPenyakitKeluarga']['daftar']);
        }

        return $anamnesa;
    }

    protected function resetForm(): void
    {
        $this->resetRiwayatInput();
        $this->resetVersion();
        $this->isFormLocked = false;
        $this->alergiMakananOptions = [];
        $this->alergiUdaraOptions   = [];
        $this->alergiObatOptions    = [];
        $this->rekonsiliasiObatInput = ['namaObat' => '', 'dosis' => '', 'rute' => ''];
    }

    public function mount(?int $rjNo = null): void
    {
        $this->registerAreas(['modal-anamnesa-rj']);
        $this->resetRiwayatInput();
        // Dimuat lazy oleh induk (@if($rjNo)): data dibaca dari prop, bukan menunggu event open-rm-*.
        if (filled($rjNo)) {
            $this->openAnamnesa($rjNo);
        }
    }

    public function rendering(): void
    {
        $default = $this->getDefaultAnamnesa();
        $current = $this->dataDaftarPoliRJ['anamnesa'] ?? [];
        $this->dataDaftarPoliRJ['anamnesa'] = array_replace_recursive($default, $current);
    }

    /**
     * Kode yang ditulis layar Coding SATUSEHAT (coding-fhir-rj) TIDAK boleh tertimpa salinan form EMR:
     * form dibuka sebelum petugas mengisi koding lalu disimpan = kodenya hilang. Pola sirus
     * pertahankanKodeCoding(); di siklik Keluhan Utama & Alergi dikode di EMR sendiri, jadi yang
     * dipertahankan hanya key milik layar Coding: node keluhanPenyerta (EMR siklik tak punya isiannya),
     * snomedList riwayat penyakit sekarang/dahulu/keluarga, dan obatList riwayat pengobatan.
     */
    private function pertahankanKodeCoding(array $anamnesaDb, array $anamnesaForm): array
    {
        if (array_key_exists('keluhanPenyerta', $anamnesaDb)) {
            $anamnesaForm['keluhanPenyerta'] = $anamnesaDb['keluhanPenyerta'];
        }
        foreach (['riwayatPenyakitSekarangUmum', 'riwayatPenyakitDahulu', 'riwayatPenyakitKeluarga'] as $node) {
            if (isset($anamnesaDb[$node]['snomedList'])) {
                $anamnesaForm[$node]['snomedList'] = array_values((array) $anamnesaDb[$node]['snomedList']);
            }
        }
        if (isset($anamnesaDb['riwayatPengobatan']['obatList'])) {
            $anamnesaForm['riwayatPengobatan']['obatList'] = array_values((array) $anamnesaDb['riwayatPengobatan']['obatList']);
        }

        // Kode SNOMED keluhan utama — milik layar Coding (2 Des 2026: tak lagi dipilih di EMR).
        foreach (['snomedCode', 'snomedDisplayEn', 'snomedDisplayId'] as $kunci) {
            if (array_key_exists($kunci, $anamnesaDb['keluhanUtama'] ?? [])) {
                $anamnesaForm['keluhanUtama'][$kunci] = $anamnesaDb['keluhanUtama'][$kunci];
            }
        }

        // Alergi "Ya": kode zat milik Coding, TAPI menempel pada teksnya (pola sirus) — teks diganti perawat =
        // kode lama tak berlaku, kecuali teks baru itu prefill master pasien (kodenya ikut terbawa saat dibuka).
        // "Tidak": 716186003 dipasang otomatis oleh C10AllergyIntoleranceSnomed::normalisasi — form dipakai apa adanya.
        $alergiForm = $anamnesaForm['alergi'] ?? [];
        if (($alergiForm['adaAlergi'] ?? '') === 'Ya') {
            $alergiDb = C10AllergyIntoleranceSnomed::normalisasi($anamnesaDb['alergi'] ?? []);
            $teksForm = trim((string) ($alergiForm['alergi'] ?? ''));
            $teksSama = ($alergiDb['adaAlergi'] ?? '') === 'Ya' && trim((string) ($alergiDb['alergi'] ?? '')) === $teksForm;
            $teksMaster = trim((string) ($this->findDataMasterPasien($this->dataDaftarPoliRJ['regNo'] ?? '')['pasien']['alergi'] ?? ''));

            $sumberKode = match (true) {
                $teksSama && filled($alergiDb['snomedCode'] ?? '') => $alergiDb,
                $teksSama, $teksForm !== '' && $teksForm === $teksMaster => $alergiForm,
                default => [],
            };
            foreach (['snomedCode', 'snomedDisplayEn', 'snomedDisplayId'] as $kunci) {
                $alergiForm[$kunci] = (string) ($sumberKode[$kunci] ?? '');
            }
            // Daftar alergen (Coding SATUSEHAT) — aturan sama: berlaku selama teksnya sama.
            $alergiForm['alergenList'] = $teksSama ? array_values((array) ($alergiDb['alergenList'] ?? [])) : [];
            $anamnesaForm['alergi'] = $alergiForm;
        }

        return $anamnesaForm;
    }
};

?>
<div>
    {{-- CONTAINER UTAMA - SATU-SATUNYA WIRE:KEY --}}
    <div class="flex flex-col w-full" wire:key="{{ $this->renderKey('modal-anamnesa-rj', [$rjNo ?? 'new']) }}">
        {{-- BODY --}}
        <div class="w-full mx-auto">
            <div
                class="w-full p-4 space-y-6 bg-white border border-gray-200 shadow-sm rounded-2xl dark:bg-gray-900 dark:border-gray-700">

                {{-- jika anamnesa ada --}}
                @if (isset($dataDaftarPoliRJ['anamnesa']))
                    <div class="w-full">
                        <div id="TransaksiRawatJalan" x-data="{ activeTab: '{{ $dataDaftarPoliRJ['anamnesa']['pengkajianPerawatanTab'] ?? 'Pengkajian' }}' }" class="w-full">

                            {{-- TAB NAVIGATION --}}
                            <x-scrollable-tabs class="w-full px-2 mb-2 border-b border-gray-200 dark:border-gray-700">
                                <ul
                                    class="flex flex-nowrap whitespace-nowrap w-full gap-1 -mb-px text-sm font-medium text-center text-gray-500 dark:text-gray-400">

                                    {{-- PENGKAJIAN PERAWATAN TAB --}}
                                    <li class="mr-2">
                                        <label
                                            class="inline-block px-3 py-2 border border-b-0 rounded-t-lg cursor-pointer transition-colors"
                                            :class="activeTab === '{{ $dataDaftarPoliRJ['anamnesa']['pengkajianPerawatanTab'] ?? 'Pengkajian' }}'
                                                ?
                                                'text-brand-green border-brand-green bg-brand-green/10 font-semibold dark:text-brand-lime dark:border-brand-lime dark:bg-brand-lime/10' : 'border-gray-200 bg-white text-gray-500 hover:bg-gray-50 hover:text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400'"
                                            @click="activeTab ='{{ $dataDaftarPoliRJ['anamnesa']['pengkajianPerawatanTab'] ?? 'Pengkajian' }}'">
                                            {{ $dataDaftarPoliRJ['anamnesa']['pengkajianPerawatanTab'] ?? 'Pengkajian' }}
                                        </label>
                                    </li>

                                    {{-- STATUS PSIKOLOGIS TAB --}}
                                    <li class="mr-2">
                                        <label
                                            class="inline-block px-3 py-2 border border-b-0 rounded-t-lg cursor-pointer transition-colors"
                                            :class="activeTab === '{{ $dataDaftarPoliRJ['anamnesa']['statusPsikologisTab'] ?? 'Status Psikologis' }}'
                                                ?
                                                'text-brand-green border-brand-green bg-brand-green/10 font-semibold dark:text-brand-lime dark:border-brand-lime dark:bg-brand-lime/10' : 'border-gray-200 bg-white text-gray-500 hover:bg-gray-50 hover:text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400'"
                                            @click="activeTab ='{{ $dataDaftarPoliRJ['anamnesa']['statusPsikologisTab'] ?? 'Status Psikologis' }}'">
                                            {{ $dataDaftarPoliRJ['anamnesa']['statusPsikologisTab'] ?? 'Status Psikologis' }}
                                        </label>
                                    </li>

                                    {{-- BATUK TAB --}}
                                    <li class="mr-2">
                                        <label
                                            class="inline-block px-3 py-2 border border-b-0 rounded-t-lg cursor-pointer transition-colors"
                                            :class="activeTab === '{{ $dataDaftarPoliRJ['anamnesa']['batukTab'] ?? 'Screening Batuk' }}'
                                                ?
                                                'text-brand-green border-brand-green bg-brand-green/10 font-semibold dark:text-brand-lime dark:border-brand-lime dark:bg-brand-lime/10' : 'border-gray-200 bg-white text-gray-500 hover:bg-gray-50 hover:text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400'"
                                            @click="activeTab ='{{ $dataDaftarPoliRJ['anamnesa']['batukTab'] ?? 'Screening Batuk' }}'">
                                            {{ $dataDaftarPoliRJ['anamnesa']['batukTab'] ?? 'Screening Batuk' }}
                                        </label>
                                    </li>

                                    {{-- REKONSILIASI OBAT TAB --}}
                                    <li class="mr-2">
                                        <label
                                            class="inline-block px-3 py-2 border border-b-0 rounded-t-lg cursor-pointer transition-colors"
                                            :class="activeTab === '{{ $dataDaftarPoliRJ['anamnesa']['rekonsiliasiObatTab'] ?? 'Rekonsiliasi Obat' }}'
                                                ?
                                                'text-brand-green border-brand-green bg-brand-green/10 font-semibold dark:text-brand-lime dark:border-brand-lime dark:bg-brand-lime/10' : 'border-gray-200 bg-white text-gray-500 hover:bg-gray-50 hover:text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400'"
                                            @click="activeTab ='{{ $dataDaftarPoliRJ['anamnesa']['rekonsiliasiObatTab'] ?? 'Rekonsiliasi Obat' }}'">
                                            {{ $dataDaftarPoliRJ['anamnesa']['rekonsiliasiObatTab'] ?? 'Rekonsiliasi Obat' }}
                                        </label>
                                    </li>
                                </ul>
                            </x-scrollable-tabs>

                            {{-- TAB CONTENTS --}}
                            <div class="w-full p-2">
                                {{-- PENGKAJIAN PERAWATAN TAB --}}
                                @if (isset($dataDaftarPoliRJ['anamnesa']['pengkajianPerawatanTab']))
                                    <div class="w-full"
                                        x-show.transition.in.opacity.duration.600="activeTab === '{{ $dataDaftarPoliRJ['anamnesa']['pengkajianPerawatanTab'] ?? 'Pengkajian' }}'">
                                        @include('pages.transaksi.rj.emr-rj.anamnesa.tabs.pengkajian-perawatan-tab')
                                    </div>
                                @endif

                                {{-- STATUS PSIKOLOGIS TAB --}}
                                @if (isset($dataDaftarPoliRJ['anamnesa']['statusPsikologisTab']))
                                    <div class="w-full"
                                        x-show.transition.in.opacity.duration.600="activeTab === '{{ $dataDaftarPoliRJ['anamnesa']['statusPsikologisTab'] ?? 'Status Psikologis' }}'">
                                        @include('pages.transaksi.rj.emr-rj.anamnesa.tabs.status-psikologis-tab')
                                    </div>
                                @endif

                                {{-- BATUK TAB --}}
                                @if (isset($dataDaftarPoliRJ['anamnesa']['batukTab']))
                                    <div class="w-full"
                                        x-show.transition.in.opacity.duration.600="activeTab === '{{ $dataDaftarPoliRJ['anamnesa']['batukTab'] ?? 'Screening Batuk' }}'">
                                        @include('pages.transaksi.rj.emr-rj.anamnesa.tabs.batuk-tab')
                                    </div>
                                @endif

                                {{-- REKONSILIASI OBAT TAB (no @if guard — selalu render, visibility via x-show) --}}
                                <div class="w-full"
                                    x-show.transition.in.opacity.duration.600="activeTab === 'Rekonsiliasi Obat'">
                                    @include('pages.transaksi.rj.emr-rj.anamnesa.tabs.rekonsiliasi-obat-tab')
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
