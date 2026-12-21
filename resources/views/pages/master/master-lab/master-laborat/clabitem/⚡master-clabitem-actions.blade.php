<?php

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use App\Support\KategoriNilaiRujukanLab;
use App\Support\Terminologi\D01SpecimenJenisLab;
use Illuminate\Validation\Rule;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;

new class extends Component {
    use WithRenderVersioningTrait;

    #[Locked]
    public string $formMode      = 'create';
    public array  $renderVersions = [];
    protected array $renderAreas = ['modal'];

    /**
     * Baris kategori untuk Jenis Nilai Rujukan Semikuantitatif (lowhigh_status 'K'), mis. HBS AG:
     * [['nilaiTeks' => 'NON-REACTIVE|NEGATIF|-', 'nilaiMin' => '', 'nilaiMax' => '', 'label' => 'NON-REACTIVE',
     *   'status' => 'N', 'kritis' => false], ...]. Disimpan ke SKMST_CLABITEM_KATEGORIS (App\Support\KategoriNilaiRujukanLab).
     */
    public array $kategoriList = [];

    /** Teks nilai rujukan untuk cetakan (normal_m/normal_f) pada jenis Semikuantitatif; kosong = dibuat dari kategori. */
    public string $teksRujukanKategori = '';

    /** Jenis tersimpan saat form dibuka — untuk peringatan "baris kategori akan dihapus" saat jenis diganti. */
    public string $jenisAwal = '';

    public array $formClabitem = [
        'clabitem_id'    => '',
        'clabitem_desc'  => '',
        'clab_id'        => '',
        'product_id'     => '',
        'is_group'       => '',
        'clabitem_group' => '',
        'price'          => '0',
        'dosage'         => '0',
        'unit_desc'      => '',
        'item_seq'       => '',
        'item_code'      => '',
        'normal_m'       => '',
        'normal_f'       => '',
        'lowhigh_status' => '',
        'hidden_status'  => '',
        'low_limit_m'    => '',
        'high_limit_m'   => '',
        'low_limit_f'    => '',
        'high_limit_f'   => '',
        'low_limit_k'    => '',
        'high_limit_k'   => '',
        'unit_convert'   => '',
        'loinc_code'     => '',
        'loinc_display'  => '',
        'spesimen_kode'  => '', // SNOMED jenis spesimen SATUSEHAT; kosong = darah
        'nilai_kritis'   => 'N',
        'status'         => '',
    ];

    /* --- Kunci baris lama (untuk edit). HARUS public: properti private tidak dibawa
       Livewire antar-request, jadi Simpan mode edit dulu meng-UPDATE where clabitem_id = ''
       (0 baris, diam saja). PK SKMST_CLABITEMS hanya clabitem_id (CLABITEMS_PK). --- */
    #[Locked]
    public string $oldClabitemId = '';
    #[Locked]
    public string $oldClabId     = '';
    #[Locked]
    public string $oldProductId  = '';

    public function mount(): void
    {
        $this->registerAreas(['modal']);
    }

    // =========================================================
    // CLABITEM
    // =========================================================

    #[On('master.laborat.openCreateClabitem')]
    #[Authorize('master.laborat.tambah')]
    public function openCreateClabitem(string $clabId): void
    {
        $this->resetAll();
        $this->formMode = 'create';
        $this->formClabitem['clab_id'] = $clabId;
        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-laborat-clabitem');
        $this->dispatch('focus-clabitem-id');
    }

    #[On('master.laborat.openEditClabitem')]
    #[Authorize('master.laborat.ubah')]
    public function openEditClabitem(string $clabitemId, string $clabId, string $productId): void
    {
        $row = DB::table('skmst_clabitems')
            ->where('clabitem_id', $clabitemId)
            ->where('clab_id', $clabId)
            ->where('product_id', $productId)
            ->first();

        if (! $row) {
            return;
        }

        $this->resetAll();
        $this->formMode = 'edit';
        $this->oldClabitemId = $clabitemId;
        $this->oldClabId     = $clabId;
        $this->oldProductId  = $productId;

        $this->formClabitem = [
            'clabitem_id'    => (string) $row->clabitem_id,
            'clabitem_desc'  => (string) ($row->clabitem_desc ?? ''),
            'clab_id'        => (string) $row->clab_id,
            'product_id'     => (string) $row->product_id,
            // "Bagian dari Paket?" = clabitem_group terisi. Kolom IS_GROUP berarti lain (penanda paket induk).
            'is_group'       => filled($row->clabitem_group) ? '1' : '',
            'clabitem_group' => (string) ($row->clabitem_group ?? ''),
            'price'          => (string) ($row->price ?? '0'),
            'dosage'         => (string) ($row->dosage ?? '0'),
            'unit_desc'      => (string) ($row->unit_desc ?? ''),
            'item_seq'       => (string) ($row->item_seq ?? ''),
            'item_code'      => (string) ($row->item_code ?? ''),
            'normal_m'       => (string) ($row->normal_m ?? ''),
            'normal_f'       => (string) ($row->normal_f ?? ''),
            'lowhigh_status' => (string) ($row->lowhigh_status ?? ''),
            'hidden_status'  => (string) ($row->hidden_status ?? ''),
            'low_limit_m'    => (string) ($row->low_limit_m ?? ''),
            'high_limit_m'   => (string) ($row->high_limit_m ?? ''),
            'low_limit_f'    => (string) ($row->low_limit_f ?? ''),
            'high_limit_f'   => (string) ($row->high_limit_f ?? ''),
            'low_limit_k'    => (string) ($row->low_limit_k ?? ''),
            'high_limit_k'   => (string) ($row->high_limit_k ?? ''),
            'unit_convert'   => (string) ($row->unit_convert ?? ''),
            'loinc_code'     => (string) ($row->loinc_code ?? ''),
            'loinc_display'  => (string) ($row->loinc_display ?? ''),
            'spesimen_kode'  => (string) ($row->spesimen_kode ?? ''),
            'nilai_kritis'   => (string) ($row->nilai_kritis ?? 'N'),
            'status'         => (string) ($row->status ?? ''),
        ];

        $this->jenisAwal = $this->formClabitem['lowhigh_status'];
        if ($this->jenisAwal === KategoriNilaiRujukanLab::JENIS) {
            KategoriNilaiRujukanLab::lupakan($clabitemId);
            $this->kategoriList = array_map(fn(array $kategori) => [
                'nilaiTeks' => $kategori['nilaiTeks'] ?? '',
                'nilaiMin'  => $kategori['nilaiMin'] === null ? '' : (string) (0 + $kategori['nilaiMin']),
                'nilaiMax'  => $kategori['nilaiMax'] === null ? '' : (string) (0 + $kategori['nilaiMax']),
                'label'     => $kategori['label'],
                'status'    => $kategori['status'],
                'kritis'    => $kategori['kritis'],
            ], KategoriNilaiRujukanLab::untukItem($clabitemId));
            $this->teksRujukanKategori = (string) ($row->normal_m ?? '');
        }

        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'master-laborat-clabitem');
        $this->dispatch('focus-clabitem-desc');
    }

    /* =========================================================
     * JENIS NILAI RUJUKAN SEMIKUANTITATIF (KATEGORI)
     * ========================================================= */
    public function updatedFormClabitemLowhighStatus(string $jenis): void
    {
        // Pindah ke Semikuantitatif dengan daftar kosong → siapkan satu baris supaya langsung bisa diisi.
        if ($jenis === KategoriNilaiRujukanLab::JENIS && $this->kategoriList === []) {
            $this->tambahKategori();
        }
    }

    public function tambahKategori(): void
    {
        $this->kategoriList[] = ['nilaiTeks' => '', 'nilaiMin' => '', 'nilaiMax' => '', 'label' => '', 'status' => 'N', 'kritis' => false];
    }

    public function hapusKategori(int $index): void
    {
        unset($this->kategoriList[$index]);
        $this->kategoriList = array_values($this->kategoriList);
        $this->resetValidation();
    }

    /** Kategori bentuk numerik (untuk teks normal & simpan). Baris kosong total dilewati. */
    private function kategoriTerisi(): array
    {
        $daftar = [];
        foreach ($this->kategoriList as $kategori) {
            $teks  = mb_strtoupper(trim((string) ($kategori['nilaiTeks'] ?? '')));
            $min   = trim((string) ($kategori['nilaiMin'] ?? ''));
            $max   = trim((string) ($kategori['nilaiMax'] ?? ''));
            $label = mb_strtoupper(trim((string) ($kategori['label'] ?? '')));
            if ($teks === '' && $min === '' && $max === '' && $label === '') {
                continue;
            }
            $daftar[] = [
                'nilaiTeks' => $teks,
                'nilaiMin'  => $teks === '' && is_numeric($min) ? (float) $min : null,
                'nilaiMax'  => $teks === '' && is_numeric($max) ? (float) $max : null,
                'label'     => $label,
                'status'    => in_array($kategori['status'] ?? '', ['N', 'B', 'A'], true) ? $kategori['status'] : 'N',
                'kritis'    => (bool) ($kategori['kritis'] ?? false),
            ];
        }

        return $daftar;
    }

    /** Validasi baris kategori; error ditaruh per baris (kategoriList.{i}.{kolom}). */
    private function kategoriValid(array $kategoriSimpan): bool
    {
        $this->resetValidation('kategoriList');
        $valid = true;

        if ($kategoriSimpan === []) {
            $this->addError('kategoriList', 'Isi minimal satu kategori.');
            return false;
        }

        foreach ($this->kategoriList as $index => $kategori) {
            $teks  = trim((string) ($kategori['nilaiTeks'] ?? ''));
            $min   = trim((string) ($kategori['nilaiMin'] ?? ''));
            $max   = trim((string) ($kategori['nilaiMax'] ?? ''));
            $label = trim((string) ($kategori['label'] ?? ''));
            if ($teks === '' && $min === '' && $max === '' && $label === '') {
                continue;
            }
            if ($teks !== '' && ($min !== '' || $max !== '')) {
                $this->addError("kategoriList.{$index}.nilaiTeks", 'Isi Teks Hasil ATAU Min/Max, bukan keduanya.');
                $valid = false;
                continue;
            }
            if (mb_strlen($teks) > 100) {
                $this->addError("kategoriList.{$index}.nilaiTeks", 'Teks Hasil maksimal 100 karakter.');
                $valid = false;
            }
            if ($label === '' || mb_strlen($label) > 50) {
                $this->addError("kategoriList.{$index}.label", 'Label wajib diisi, maks. 50 karakter.');
                $valid = false;
            }
            foreach (['nilaiMin' => $min, 'nilaiMax' => $max] as $kolom => $nilai) {
                if ($nilai !== '' && !is_numeric($nilai)) {
                    $this->addError("kategoriList.{$index}.{$kolom}", 'Harus angka.');
                    $valid = false;
                }
            }
            if ($teks === '' && $min === '' && $max === '') {
                $this->addError("kategoriList.{$index}.nilaiTeks", 'Isi Teks Hasil, atau Min/Max untuk hasil angka.');
                $valid = false;
            } elseif (is_numeric($min) && is_numeric($max) && (float) $min > (float) $max) {
                $this->addError("kategoriList.{$index}.nilaiMax", 'Max tidak boleh lebih kecil dari Min.');
                $valid = false;
            }
        }

        // Teks hasil yang sama di dua baris → hasil berpindah baris tiap kali form hasil disimpan ulang.
        if ($valid && ($ganda = KategoriNilaiRujukanLab::teksGanda($this->kategoriList)) !== null) {
            $this->addError(
                "kategoriList.{$ganda['barisKedua']}.nilaiTeks",
                "Teks \"{$ganda['teks']}\" sudah dipakai di baris " . ($ganda['barisPertama'] + 1)
                    . '. Satu teks hasil hanya boleh di satu baris (huruf besar/kecil, spasi & kurung dianggap sama).'
            );
            $valid = false;
        }

        if ($valid && mb_strlen($this->teksRujukanUntukSimpan($kategoriSimpan)) > 100) {
            $this->addError('teksRujukanKategori', 'Nilai rujukan di cetakan maksimal 100 karakter. Persingkat teksnya.');
            $valid = false;
        }

        return $valid;
    }

    /** Teks rujukan yang disimpan: isian manual bila ada, selain itu dibuat dari kategori (ASCII, maks 100). */
    private function teksRujukanUntukSimpan(array $kategoriSimpan): string
    {
        $manual = trim($this->teksRujukanKategori);

        return $manual !== '' ? mb_strtoupper($manual) : KategoriNilaiRujukanLab::teksNormal($kategoriSimpan);
    }

    public function isiTeksRujukanDariKategori(): void
    {
        $this->teksRujukanKategori = KategoriNilaiRujukanLab::teksNormal($this->kategoriTerisi());
        $this->resetValidation('teksRujukanKategori');
    }

    /** Pratinjau teks nilai rujukan yang akan ditulis ke normal_m/normal_f. */
    public function teksNormalKategori(): string
    {
        return KategoriNilaiRujukanLab::teksNormal($this->kategoriTerisi());
    }

    /** Tab form tempat sebuah isian berada — untuk membuka tab yang memuat error saat Simpan gagal. */
    private function tabUntukIsian(string $kunci): string
    {
        return match (true) {
            str_starts_with($kunci, 'kategoriList'), $kunci === 'teksRujukanKategori' => 'nilai-rujukan',
            (bool) preg_match('/\.(unit_desc|lowhigh_status|normal_[mf]|low_limit_|high_limit_|unit_convert)/', $kunci) => 'nilai-rujukan',
            (bool) preg_match('/\.(price|status|hidden_status|product_id|dosage|item_seq)$/', $kunci) => 'tarif',
            (bool) preg_match('/\.(item_code|loinc_|spesimen_kode)/', $kunci) => 'mapping',
            default => 'pemeriksaan',
        };
    }

    #[On('master.laborat.deleteClabitem')]
    #[Authorize('master.laborat.hapus')]
    public function deleteClabitem(string $clabitemId, string $clabId, string $productId): void
    {
        try {
            $deleted = DB::table('skmst_clabitems')
                ->where('clabitem_id', $clabitemId)
                ->where('clab_id', $clabId)
                ->where('product_id', $productId)
                ->delete();

            if ($deleted === 0) {
                $this->dispatch('toast', type: 'error', message: 'Data pemeriksaan tidak ditemukan.');
                return;
            }

            // Baris SKMST_CLABITEM_KATEGORIS ikut terhapus (FK ON DELETE CASCADE).
            KategoriNilaiRujukanLab::lupakan($clabitemId);

            $this->dispatch('toast', type: 'success', message: 'Pemeriksaan berhasil dihapus.');
            $this->dispatch('master.laborat.saved', entity: 'clabitem');
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'ORA-02292')) {
                $this->dispatch('toast', type: 'error', message: 'Pemeriksaan tidak bisa dihapus karena masih dipakai di data lain.');
                return;
            }
            throw $e;
        }
    }

    public function save(): void
    {
        Gate::authorize($this->formMode === 'create' ? 'master.laborat.tambah' : 'master.laborat.ubah');
        // Produk/Reagen opsional. Kode yang sudah tersimpan dibiarkan walau tidak ada di
        // master obat & barang (semua product_id selain '0' di data lama memang tidak ada
        // di skmst_products); hanya kode BARU yang dicek ke master.
        $produkBaru = trim($this->formClabitem['product_id'] ?? '');
        $aturanProduk = 'nullable|string|max:10';
        if ($produkBaru !== '' && $produkBaru !== '0' && $produkBaru !== $this->oldProductId) {
            $aturanProduk .= '|exists:skmst_products,product_id';
        }

        try {
        $this->validate(
            [
                'formClabitem.clabitem_id'    => 'required|string|max:10',
                'formClabitem.clabitem_desc'  => 'required|string|max:100',
                'formClabitem.clab_id'        => 'required|string|max:5',
                'formClabitem.product_id'     => $aturanProduk,
                'formClabitem.is_group'       => 'nullable|string|max:10',
                'formClabitem.clabitem_group' => 'nullable|string|max:10',
                'formClabitem.price'          => 'nullable|integer|min:0',
                'formClabitem.dosage'         => 'nullable|integer|min:0',
                'formClabitem.unit_desc'      => 'nullable|string|max:50',
                'formClabitem.item_seq'       => 'nullable|numeric|min:0',
                'formClabitem.item_code'      => 'nullable|string|max:25',
                'formClabitem.normal_m'       => 'nullable|string|max:100',
                'formClabitem.normal_f'       => 'nullable|string|max:100',
                'formClabitem.lowhigh_status' => 'nullable|string|max:3',
                'formClabitem.hidden_status'  => 'nullable|string|max:3',
                'formClabitem.low_limit_m'    => 'nullable|numeric',
                'formClabitem.high_limit_m'   => 'nullable|numeric',
                'formClabitem.low_limit_f'    => 'nullable|numeric',
                'formClabitem.high_limit_f'   => 'nullable|numeric',
                'formClabitem.low_limit_k'    => 'nullable|numeric',
                'formClabitem.high_limit_k'   => 'nullable|numeric',
                'formClabitem.unit_convert'   => 'nullable|numeric',
                'formClabitem.loinc_code'     => 'nullable|string|max:20',
                'formClabitem.loinc_display'  => 'nullable|string|max:200',
                'formClabitem.spesimen_kode'  => ['nullable', Rule::in(array_keys(D01SpecimenJenisLab::pilihanList()))],
                'formClabitem.status'         => 'nullable|string|max:10',
            ],
            [
                'formClabitem.product_id.exists' => 'Produk/Reagen tidak ditemukan di master obat & barang.',
            ],
            [
                'formClabitem.clabitem_id'    => 'Kode Pemeriksaan',
                'formClabitem.clabitem_desc'  => 'Nama Pemeriksaan',
                'formClabitem.clab_id'        => 'Kategori Lab',
                'formClabitem.product_id'     => 'Produk/Reagen',
                'formClabitem.price'          => 'Tarif Pemeriksaan',
                'formClabitem.unit_desc'      => 'Satuan Hasil',
            ],
        );
        } catch (ValidationException $e) {
            $this->dispatch('master-lab-buka-tab', tab: $this->tabUntukIsian((string) (array_keys($e->errors())[0] ?? '')));
            $this->dispatch('toast', type: 'error', message: $e->validator->errors()->first() . ' Periksa isian yang ditandai merah.');
            throw $e;
        }

        $jenisKategori = ($this->formClabitem['lowhigh_status'] ?? '') === KategoriNilaiRujukanLab::JENIS;
        $kategoriSimpan = [];
        if ($jenisKategori) {
            $kategoriSimpan = $this->kategoriTerisi();
            if (!$this->kategoriValid($kategoriSimpan)) {
                $this->dispatch('master-lab-buka-tab', tab: 'nilai-rujukan');
                $this->dispatch('toast', type: 'error', message: 'Periksa baris Kategori Hasil yang ditandai merah.');
                return;
            }
        }

        // product_id bukan bagian PK (PK hanya clabitem_id). Kolom NOT NULL: kosong disimpan
        // '0' seperti mayoritas item lama ('0' = tanpa produk).
        $payload = [
            'clabitem_desc'  => $this->formClabitem['clabitem_desc'],
            'product_id'     => $produkBaru ?: '0',
            // Pilihan "Bagian dari Paket?" (formClabitem.is_group) hanya status form; kolom IS_GROUP di tabel
            // dibaca daftar & kirim-lab sebagai penanda PAKET INDUK, jadi tidak ditulis dari sini.
            // "Tidak" → lepas dari paket induk.
            'clabitem_group' => $this->formClabitem['is_group'] === '1' ? ($this->formClabitem['clabitem_group'] ?: null) : null,
            'price'          => (int) ($this->formClabitem['price'] ?: 0),
            'dosage'         => (int) ($this->formClabitem['dosage'] ?: 0),
            'unit_desc'      => $this->formClabitem['unit_desc'] ?: null,
            'item_seq'       => $this->formClabitem['item_seq'] !== '' ? (int) $this->formClabitem['item_seq'] : null,
            'item_code'      => $this->formClabitem['item_code'] ?: null,
            'normal_m'       => $this->formClabitem['normal_m'] ?: null,
            'normal_f'       => $this->formClabitem['normal_f'] ?: null,
            'lowhigh_status' => $jenisKategori ? KategoriNilaiRujukanLab::JENIS : (in_array($this->formClabitem['lowhigh_status'], ['Y', '1']) ? 'Y' : null),
            'hidden_status'  => $this->formClabitem['hidden_status'] ?: null,
            'low_limit_m'    => $this->formClabitem['low_limit_m'] !== '' ? (float) $this->formClabitem['low_limit_m'] : null,
            'high_limit_m'   => $this->formClabitem['high_limit_m'] !== '' ? (float) $this->formClabitem['high_limit_m'] : null,
            'low_limit_f'    => $this->formClabitem['low_limit_f'] !== '' ? (float) $this->formClabitem['low_limit_f'] : null,
            'high_limit_f'   => $this->formClabitem['high_limit_f'] !== '' ? (float) $this->formClabitem['high_limit_f'] : null,
            'low_limit_k'    => $this->formClabitem['low_limit_k'] !== '' ? (float) $this->formClabitem['low_limit_k'] : null,
            'high_limit_k'   => $this->formClabitem['high_limit_k'] !== '' ? (float) $this->formClabitem['high_limit_k'] : null,
            'unit_convert'   => $this->formClabitem['unit_convert'] !== '' ? (float) $this->formClabitem['unit_convert'] : null,
            'loinc_code'     => $this->formClabitem['loinc_code'] ?: null,
            'loinc_display'  => $this->formClabitem['loinc_display'] ?: null,
            'spesimen_kode'  => $this->formClabitem['spesimen_kode'] ?: null,
            'spesimen_display' => $this->formClabitem['spesimen_kode'] ? D01SpecimenJenisLab::jenis($this->formClabitem['spesimen_kode'])['display'] : null,
            'status'         => $this->formClabitem['status'] ?: null,
        ];

        if ($jenisKategori) {
            // Semikuantitatif: rentang & kritis ada di tabel kategori. Teks rujukan diisi otomatis supaya
            // cetakan, siklik-lite, dan kode yang belum mengenal 'K' tetap menampilkan keterangan benar.
            $teksNormal = $this->teksRujukanUntukSimpan($kategoriSimpan);
            $payload = [
                ...$payload,
                'normal_m'     => $teksNormal,
                'normal_f'     => $teksNormal,
                'low_limit_m'  => null, 'high_limit_m' => null,
                'low_limit_f'  => null, 'high_limit_f' => null,
                'low_limit_k'  => null, 'high_limit_k' => null,
                'nilai_kritis' => collect($kategoriSimpan)->contains(fn($kategori) => $kategori['kritis']) ? 'Y' : 'N',
            ];
        } elseif ($this->jenisAwal === KategoriNilaiRujukanLab::JENIS) {
            // Keluar dari Semikuantitatif: kategori dihapus, tanda kritis ikut hilang.
            $payload['nilai_kritis'] = 'N';
        }
        // Item lain tidak menulis nilai_kritis, supaya master tetap bisa disimpan di DB yang belum menjalankan
        // database/sql/upgrade-produksi/upgrade_siklik_php82.sql.

        if ($this->formMode === 'create' && DB::table('skmst_clabitems')->where('clabitem_id', $this->formClabitem['clabitem_id'])->exists()) {
            $this->addError('formClabitem.clabitem_id', 'Kode Pemeriksaan sudah dipakai.');
            $this->dispatch('master-lab-buka-tab', tab: 'pemeriksaan');
            return;
        }

        $clabitemId = $this->formMode === 'create' ? $this->formClabitem['clabitem_id'] : $this->oldClabitemId;

        try {
            $tersimpan = DB::transaction(function () use ($payload, $jenisKategori, $kategoriSimpan, $clabitemId) {
                if ($this->formMode === 'create') {
                    DB::table('skmst_clabitems')->insert([
                        'clabitem_id' => $this->formClabitem['clabitem_id'],
                        'clab_id'     => $this->formClabitem['clab_id'],
                        ...$payload,
                    ]);
                } else {
                    $diubah = DB::table('skmst_clabitems')
                        ->where('clabitem_id', $this->oldClabitemId)
                        ->update($payload);
                    if ($diubah === 0) {
                        return false;
                    }
                }

                // Baris kategori hanya disentuh bila item ini Semikuantitatif sekarang ATAU sebelumnya, supaya
                // item lain tetap bisa disimpan di DB yang belum punya tabel kategori.
                if ($jenisKategori || $this->jenisAwal === KategoriNilaiRujukanLab::JENIS) {
                    DB::table('skmst_clabitem_kategoris')->where('clabitem_id', $clabitemId)->delete();
                    foreach (array_values($kategoriSimpan) as $urutan => $kategori) {
                        DB::table('skmst_clabitem_kategoris')->insert([
                            'clabitem_id' => $clabitemId,
                            'urut'        => $urutan + 1,
                            'nilai_teks'  => $kategori['nilaiTeks'] !== '' ? $kategori['nilaiTeks'] : null,
                            'nilai_min'   => $kategori['nilaiMin'],
                            'nilai_max'   => $kategori['nilaiMax'],
                            'label'       => $kategori['label'],
                            'status'      => $kategori['status'],
                            'kritis'      => $kategori['kritis'] ? 'Y' : 'N',
                        ]);
                    }
                }

                return true;
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'ORA-00001')) {
                $this->addError('formClabitem.clabitem_id', 'Kode Pemeriksaan sudah dipakai.');
                $this->dispatch('master-lab-buka-tab', tab: 'pemeriksaan');
                return;
            }
            if (str_contains($e->getMessage(), 'ORA-00942') || str_contains($e->getMessage(), 'ORA-00904')) {
                $this->dispatch('toast', type: 'error', message: 'Tabel/kolom kategori nilai rujukan belum ada di database ini. Jalankan database/sql/upgrade-produksi/upgrade_siklik_php82.sql dulu.');
                return;
            }
            throw $e;
        }

        if (!$tersimpan) {
            $this->dispatch('toast', type: 'error', message: 'Data pemeriksaan tidak ditemukan, simpan dibatalkan.');
            return;
        }

        KategoriNilaiRujukanLab::lupakan($clabitemId);
        $this->dispatch('toast', type: 'success', message: 'Data pemeriksaan berhasil disimpan.');
        $this->closeModal();
        $this->dispatch('master.laborat.saved', entity: 'clabitem');
    }

    /* =========================================================
     * LOV — Grup Induk
     * ========================================================= */
    #[On('lov.selected.clabitemGroup')]
    public function onClabitemGroupSelected(string $target, ?array $payload): void
    {
        $this->formClabitem['clabitem_group'] = $payload['clabitem_id'] ?? '';
    }

    /* =========================================================
     * LOV — Produk/Reagen (opsional)
     * ========================================================= */
    #[On('lov.selected.clabitemProduct')]
    public function onClabitemProductSelected(string $target, ?array $payload): void
    {
        $this->formClabitem['product_id'] = $payload['product_id'] ?? '';
        $this->resetValidation('formClabitem.product_id');
    }

    // lov-product tidak mengirim event saat Ubah/kosongkan, jadi "tanpa produk" lewat tombol sendiri
    public function kosongkanProduk(): void
    {
        $this->formClabitem['product_id'] = '';
        $this->resetValidation('formClabitem.product_id');
        $this->incrementVersion('modal');
    }

    /* =========================================================
     * LOV — LOINC (Satu Sehat)
     * ========================================================= */
    #[On('lov.selected.loincLab')]
    public function onLoincLabSelected(string $target, ?array $payload): void
    {
        $this->formClabitem['loinc_code']    = $payload['loinc_code'] ?? '';
        $this->formClabitem['loinc_display'] = $payload['display'] ?? '';
    }

    #[On('lov.cleared.loincLab')]
    public function onLoincLabCleared(string $target): void
    {
        $this->formClabitem['loinc_code']    = '';
        $this->formClabitem['loinc_display'] = '';
    }

    public function closeModal(): void
    {
        $this->resetAll();
        $this->dispatch('close-modal', name: 'master-laborat-clabitem');
        $this->resetVersion();
    }

    private function resetAll(): void
    {
        $this->formClabitem = [
            'clabitem_id' => '', 'clabitem_desc' => '', 'clab_id' => '', 'product_id' => '',
            'is_group' => '', 'clabitem_group' => '', 'price' => '0', 'dosage' => '0',
            'unit_desc' => '', 'item_seq' => '', 'item_code' => '', 'normal_m' => '',
            'normal_f' => '', 'lowhigh_status' => '', 'hidden_status' => '',
            'low_limit_m' => '', 'high_limit_m' => '', 'low_limit_f' => '', 'high_limit_f' => '',
            'low_limit_k' => '', 'high_limit_k' => '', 'unit_convert' => '',
            'loinc_code' => '', 'loinc_display' => '', 'spesimen_kode' => '', 'nilai_kritis' => 'N', 'status' => '',
        ];
        $this->kategoriList = [];
        $this->teksRujukanKategori = '';
        $this->jenisAwal = '';
        $this->oldClabitemId = '';
        $this->oldClabId     = '';
        $this->oldProductId  = '';
        $this->resetValidation();
    }
};
?>

<div>
    <x-modal name="master-laborat-clabitem" size="full" height="full" focusable>
        <x-dirty-modal-content
            name="master-laborat-clabitem"
            event="master.laborat.saved"
            label="Pemeriksaan"
            :wireKey="$this->renderKey('modal', [$formMode])">

            {{-- HEADER --}}
            <x-modul-dokumen.header
                :judul="$formMode === 'edit' ? 'Ubah Pemeriksaan Lab' : 'Tambah Pemeriksaan Lab'"
                ikon="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                tutupAlpine="tryClose()">
                Lengkapi data pemeriksaan laboratorium lalu klik Simpan.
                <x-slot:badge>
                    <x-badge :variant="$formMode === 'edit' ? 'warning' : 'success'">
                        {{ $formMode === 'edit' ? 'Mode: Edit' : 'Mode: Tambah' }}
                    </x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            {{-- BODY — bertab (pola sirus: Alpine, instan tanpa reload). Simpan yang gagal validasi membuka tab
                 berisi error pertama lewat event master-lab-buka-tab. --}}
            <div class="flex-1 px-4 py-4 overflow-y-auto bg-gray-50/70 dark:bg-gray-950/20 max-h-[calc(100dvh-300px)]"
                x-data="{ activeTab: 'pemeriksaan' }"
                x-on:master-lab-buka-tab.window="activeTab = $event.detail.tab"
                x-on:focus-clabitem-id.window="activeTab = 'pemeriksaan'; $nextTick(() => setTimeout(() => $refs.inputClabitemId?.focus(), 150))"
                x-on:focus-clabitem-desc.window="activeTab = 'pemeriksaan'; $nextTick(() => setTimeout(() => $refs.inputClabitemDesc?.focus(), 150))">

                <x-tabs variant="underline" class="mb-4">
                    <x-tab active-expr="activeTab === 'pemeriksaan'" x-on:click="activeTab = 'pemeriksaan'">Pemeriksaan</x-tab>
                    <x-tab active-expr="activeTab === 'nilai-rujukan'" x-on:click="activeTab = 'nilai-rujukan'">Nilai Rujukan</x-tab>
                    <x-tab active-expr="activeTab === 'tarif'" x-on:click="activeTab = 'tarif'">Tarif &amp; Reagen</x-tab>
                    <x-tab active-expr="activeTab === 'mapping'" x-on:click="activeTab = 'mapping'">Mapping Alat &amp; SATUSEHAT</x-tab>
                </x-tabs>

                {{-- ═══ TAB 1: Pemeriksaan ═══ --}}
                <div x-show="activeTab === 'pemeriksaan'" x-cloak x-transition.opacity.duration.200ms>
                <x-border-form title="Pemeriksaan">
                    <div class="space-y-4">

                        {{-- Kode Pemeriksaan + Nama Pemeriksaan + Paket? --}}
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-6 items-start">
                            <div>
                                <x-input-label value="Kode Pemeriksaan" />
                                <x-text-input wire:model.live="formClabitem.clabitem_id" x-ref="inputClabitemId"
                                    :disabled="$formMode === 'edit'" maxlength="10" :error="$errors->has('formClabitem.clabitem_id')"
                                    class="w-full mt-1 uppercase"
                                    x-on:keydown.enter.prevent="$refs.inputClabitemDesc?.focus()" />
                                <x-input-error :messages="$errors->get('formClabitem.clabitem_id')" class="mt-1" />
                                <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Kode unik pemeriksaan</p>
                            </div>
                            <div class="sm:col-span-4">
                                <x-input-label value="Nama Pemeriksaan" />
                                <x-text-input wire:model.live="formClabitem.clabitem_desc" x-ref="inputClabitemDesc"
                                    maxlength="100" :error="$errors->has('formClabitem.clabitem_desc')" class="w-full mt-1"
                                    x-on:keydown.enter.prevent="$refs.inputIsGroup?.focus()" />
                                <x-input-error :messages="$errors->get('formClabitem.clabitem_desc')" class="mt-1" />
                                <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Nama yang tampil di hasil lab pasien</p>
                            </div>
                            <div>
                                <x-input-label value="Bagian dari Paket?" />
                                <x-select-input wire:model.live="formClabitem.is_group" x-ref="inputIsGroup" class="w-full mt-1"
                                    x-on:keydown.enter.prevent="activeTab = 'nilai-rujukan'; $nextTick(() => $refs.inputLowHighStatus?.focus())">
                                    <option value="">Tidak</option>
                                    <option value="1">Ya</option>
                                </x-select-input>
                                <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Jika Ya, pilih paket induk di bawah. Item otomatis ikut saat paket induk dipilih di transaksi</p>
                            </div>
                        </div>

                        {{-- Paket Induk LOV (muncul jika Ya - bagian dari paket) --}}
                        @if ($formClabitem['is_group'] === '1')
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 items-start">
                            <div>
                                <livewire:lov.clabitem-group.lov-clabitem-group
                                    target="clabitemGroup"
                                    label="Paket Induk"
                                    placeholder="Ketik nama paket pemeriksaan..."
                                    :clabId="$formClabitem['clab_id']"
                                    :initialClabitemId="$formClabitem['clabitem_group'] ?: null"
                                    :disabled="false"
                                    wire:key="lov-clabgrp-{{ $formClabitem['clab_id'] }}-{{ $renderVersions['modal'] ?? 0 }}"
                                />
                                <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Pilih paket induk yang menaungi pemeriksaan ini</p>
                            </div>
                        </div>
                        @endif

                    </div>
                </x-border-form>
                </div>

                {{-- ═══ TAB 2: Nilai Rujukan ═══ --}}
                <div x-show="activeTab === 'nilai-rujukan'" x-cloak x-transition.opacity.duration.200ms>
                <x-border-form title="Satuan & Nilai Rujukan">
                    <div class="space-y-4">

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div class="sm:col-span-2">
                                <x-input-label value="Jenis Hasil & Nilai Rujukan" />
                                <x-select-input wire:model.live="formClabitem.lowhigh_status" x-ref="inputLowHighStatus" class="w-full mt-1"
                                    x-on:keydown.enter.prevent="$refs.inputNormalM?.focus() || $refs.inputLowM?.focus() || $refs.inputUnitDesc?.focus()">
                                    <option value="">Kualitatif (teks, mis. NEGATIF / POSITIF)</option>
                                    <option value="Y">Kuantitatif (rentang angka bawah - atas)</option>
                                    <option value="K">Semikuantitatif (skor / kategori berlabel)</option>
                                </x-select-input>
                                <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Kuantitatif: hasil angka, sistem menandai
                                    Tinggi/Rendah. Kualitatif: hasil teks dibandingkan dengan nilai rujukan (huruf besar-kecil &amp; spasi
                                    diabaikan). Semikuantitatif: kategori berlabel seperti dipstik urine (+1..+4), serologi
                                    NON-REACTIVE/REACTIVE, atau skor (0-2 NEGATIF, 3 BORDERLINE, &gt;= 4 POSITIF).</p>
                                @if ($jenisAwal === 'K' && $formClabitem['lowhigh_status'] !== 'K')
                                    <p class="mt-1 text-xs font-medium text-red-700 dark:text-red-300">Baris kategori item ini akan dihapus saat disimpan.</p>
                                @endif
                            </div>
                            <div>
                                <x-input-label value="Satuan Hasil" />
                                <x-text-input wire:model.live="formClabitem.unit_desc" x-ref="inputUnitDesc"
                                    maxlength="50" :error="$errors->has('formClabitem.unit_desc')" class="w-full mt-1"
                                    placeholder="g/dL, mg/dL, %"
                                    x-on:keydown.enter.prevent="if ($refs.inputUnitConvert) { $refs.inputUnitConvert.focus() } else { activeTab = 'tarif'; $nextTick(() => $refs.inputPrice?.focus()) }" />
                                <x-input-error :messages="$errors->get('formClabitem.unit_desc')" class="mt-1" />
                                <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Tampil di belakang angka hasil, misal: 12.5 <strong>g/dL</strong></p>
                            </div>
                        </div>

                        @if ($formClabitem['lowhigh_status'] === 'Y' || $formClabitem['lowhigh_status'] === '1')
                            {{-- Kuantitatif: batas per kelompok, angka ALAT (sama dengan yang diketik petugas) --}}
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                <div>
                                    <x-input-label value="Laki-laki (Batas Bawah - Atas)" />
                                    <div class="flex items-center gap-2 mt-1">
                                        <x-text-input wire:model.live="formClabitem.low_limit_m" x-ref="inputLowM" type="number" step="0.01" class="w-full" placeholder="Bawah"
                                            x-on:keydown.enter.prevent="$refs.inputHighM?.focus()" />
                                        <span class="text-gray-400">-</span>
                                        <x-text-input wire:model.live="formClabitem.high_limit_m" x-ref="inputHighM" type="number" step="0.01" class="w-full" placeholder="Atas"
                                            x-on:keydown.enter.prevent="$refs.inputLowF?.focus()" />
                                    </div>
                                    <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Hasil di luar rentang ini ditandai Tinggi/Rendah</p>
                                </div>
                                <div>
                                    <x-input-label value="Perempuan (Batas Bawah - Atas)" />
                                    <div class="flex items-center gap-2 mt-1">
                                        <x-text-input wire:model.live="formClabitem.low_limit_f" x-ref="inputLowF" type="number" step="0.01" class="w-full" placeholder="Bawah"
                                            x-on:keydown.enter.prevent="$refs.inputHighF?.focus()" />
                                        <span class="text-gray-400">-</span>
                                        <x-text-input wire:model.live="formClabitem.high_limit_f" x-ref="inputHighF" type="number" step="0.01" class="w-full" placeholder="Atas"
                                            x-on:keydown.enter.prevent="$refs.inputLowK?.focus()" />
                                    </div>
                                </div>
                                <div>
                                    <x-input-label value="Anak (Batas Bawah - Atas)" />
                                    <div class="flex items-center gap-2 mt-1">
                                        <x-text-input wire:model.live="formClabitem.low_limit_k" x-ref="inputLowK" type="number" step="0.01" class="w-full" placeholder="Bawah"
                                            x-on:keydown.enter.prevent="$refs.inputHighK?.focus()" />
                                        <span class="text-gray-400">-</span>
                                        <x-text-input wire:model.live="formClabitem.high_limit_k" x-ref="inputHighK" type="number" step="0.01" class="w-full" placeholder="Atas"
                                            x-on:keydown.enter.prevent="$refs.inputUnitConvert?.focus()" />
                                    </div>
                                    <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Tersimpan, belum dipakai menilai (penilaian memakai Laki-laki/Perempuan)</p>
                                </div>
                            </div>
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                <div>
                                    <x-input-label value="Faktor Konversi Satuan Alat" />
                                    <x-text-input wire:model.live="formClabitem.unit_convert" x-ref="inputUnitConvert" type="number" step="0.01" class="w-full mt-1"
                                        x-on:keydown.enter.prevent="activeTab = 'tarif'; $nextTick(() => $refs.inputPrice?.focus())" />
                                    <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Hasil &amp; batas disimpan dalam angka alat; saat tampil/cetak
                                        dikali nilai ini (mis. Eritrosit 4.5 &times; 1.000.000). Kosong/1 = tanpa konversi.</p>
                                </div>
                            </div>
                        @elseif ($formClabitem['lowhigh_status'] === 'K')
                            {{-- Semikuantitatif: baris kategori (SKMST_CLABITEM_KATEGORIS) --}}
                            <div class="space-y-3">
                                <div class="overflow-x-auto bg-white border rounded-2xl border-gray-200 dark:bg-gray-900 dark:border-gray-700">
                                    <table class="ds-table ds-table-entri">
                                        <thead>
                                            <tr>
                                                <th class="ds-c w-10">No</th>
                                                <th class="w-56">Teks Hasil</th>
                                                <th class="w-24">Min</th>
                                                <th class="w-24">Max</th>
                                                <th>Label</th>
                                                <th class="w-40">Status</th>
                                                <th class="ds-c w-20">Kritis</th>
                                                <th class="ds-c w-16">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($kategoriList as $index => $kategori)
                                                <tr wire:key="kategori-nilai-rujukan-{{ $index }}" class="align-top">
                                                    <td class="ds-c text-gray-500">{{ $index + 1 }}</td>
                                                    <td>
                                                        <x-text-input wire:model.live.debounce.500ms="kategoriList.{{ $index }}.nilaiTeks" maxlength="100"
                                                            :error="$errors->has('kategoriList.' . $index . '.nilaiTeks')" class="w-full px-2" placeholder="mis. NEGATIF|NEG atau *"
                                                            style="text-transform:uppercase" />
                                                        <x-input-error :messages="$errors->get('kategoriList.' . $index . '.nilaiTeks')" class="mt-1" />
                                                    </td>
                                                    <td>
                                                        <x-text-input type="number" step="0.01" wire:model.live.debounce.500ms="kategoriList.{{ $index }}.nilaiMin"
                                                            :error="$errors->has('kategoriList.' . $index . '.nilaiMin')" class="w-full px-2" placeholder="kosong = -" />
                                                        <x-input-error :messages="$errors->get('kategoriList.' . $index . '.nilaiMin')" class="mt-1" />
                                                    </td>
                                                    <td>
                                                        <x-text-input type="number" step="0.01" wire:model.live.debounce.500ms="kategoriList.{{ $index }}.nilaiMax"
                                                            :error="$errors->has('kategoriList.' . $index . '.nilaiMax')" class="w-full px-2" placeholder="kosong = tak terbatas" />
                                                        <x-input-error :messages="$errors->get('kategoriList.' . $index . '.nilaiMax')" class="mt-1" />
                                                    </td>
                                                    <td>
                                                        <x-text-input wire:model.live.debounce.500ms="kategoriList.{{ $index }}.label" maxlength="50"
                                                            :error="$errors->has('kategoriList.' . $index . '.label')" class="w-full px-2" placeholder="NEGATIF / BORDERLINE / POSITIF"
                                                            style="text-transform:uppercase" />
                                                        <x-input-error :messages="$errors->get('kategoriList.' . $index . '.label')" class="mt-1" />
                                                    </td>
                                                    <td>
                                                        <x-select-input wire:model.live="kategoriList.{{ $index }}.status" class="w-full px-2">
                                                            @foreach (\App\Support\KategoriNilaiRujukanLab::STATUS_KATEGORI as $kodeStatus => $namaStatus)
                                                                <option value="{{ $kodeStatus }}">{{ $namaStatus }}</option>
                                                            @endforeach
                                                        </x-select-input>
                                                    </td>
                                                    <td class="ds-c">
                                                        <div class="flex justify-center mt-2" title="Hasil di kategori ini ditandai NILAI KRITIS">
                                                            <x-toggle wire:model.live="kategoriList.{{ $index }}.kritis" :trueValue="true" :falseValue="false" />
                                                        </div>
                                                    </td>
                                                    <td class="ds-c">
                                                        <x-hapus-button :action="'hapusKategori(' . $index . ')'" title="Hapus Kategori"
                                                            :message="'Hapus kategori ke-' . ($index + 1) . '?'" />
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                <x-input-error :messages="$errors->get('kategoriList')" />
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-secondary-button type="button" wire:click="tambahKategori">+ Tambah Kategori</x-secondary-button>
                                </div>
                                <div>
                                    <x-input-label value="Nilai Rujukan di Cetakan" />
                                    <div class="flex gap-1 mt-1">
                                        <x-text-input wire:model.blur="teksRujukanKategori" maxlength="100" class="w-full"
                                            :error="$errors->has('teksRujukanKategori')" :placeholder="$this->teksNormalKategori() ?: 'mis. NEGATIF'"
                                            style="text-transform:uppercase" />
                                        <x-secondary-button type="button" wire:click="isiTeksRujukanDariKategori" class="!px-3 shrink-0 whitespace-nowrap"
                                            title="Isi dari gabungan kategori">Isi dari Kategori</x-secondary-button>
                                    </div>
                                    <x-input-error :messages="$errors->get('teksRujukanKategori')" class="mt-1" />
                                    <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Tampil di kolom Nilai Rujukan hasil lab (maks. 100 karakter, tanpa simbol khusus).
                                        Kosong = otomatis dari kategori: <span class="font-mono">{{ $this->teksNormalKategori() ?: '-' }}</span></p>
                                </div>
                                <p class="text-xs text-gray-600 dark:text-gray-400">
                                    Tiap baris diisi <strong>Teks Hasil</strong> ATAU <strong>Min/Max</strong>; baris dicocokkan dari atas, yang pertama cocok dipakai.
                                    <strong>Teks Hasil</strong>: beberapa pilihan dipisah <span class="font-mono">|</span>, <span class="font-mono">*</span> = apa saja
                                    (mis. <span class="font-mono">NEGATIF|NEG</span>, <span class="font-mono">+1|+2|+3</span>, <span class="font-mono">*</span> untuk "selain di atas");
                                    huruf besar-kecil, spasi, dan tanda kurung diabaikan, jadi "(+1)" sama dengan "+1".
                                    <strong>Pilihan pertama</strong> tiap Teks Hasil = penulisan baku: muncul sebagai pilihan saat input hasil, dan
                                    hasil yang cocok disimpan dengan tulisan itu (mis. <span class="font-mono">NEGATIF|NEG|-</span>: "neg" &rarr; NEGATIF).
                                    Bila tidak ada baris <span class="font-mono">*</span> dan semua baris berupa teks, isian hasil berupa pilihan tertutup (dropdown).
                                    <strong>Min/Max</strong>: angka diambil dari hasil ("SKOR : 2" &rarr; 2, "1/200" &rarr; 200, "1-2" &rarr; 2), batas termasuk.
                                    Label = yang tampil di hasil; Status menentukan tanda (Normal tanpa tanda, Borderline kuning, Abnormal oranye).
                                </p>
                            </div>
                        @else
                            {{-- Kualitatif --}}
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <x-input-label value="Nilai Rujukan Laki-laki" />
                                    <x-text-input wire:model.live="formClabitem.normal_m" x-ref="inputNormalM"
                                        maxlength="100" class="w-full mt-1" placeholder="Contoh: NEGATIF atau 0-3"
                                        x-on:keydown.enter.prevent="$refs.inputNormalF?.focus()" />
                                    <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Tampil di kolom Nilai Rujukan pada hasil lab pasien laki-laki</p>
                                </div>
                                <div>
                                    <x-input-label value="Nilai Rujukan Perempuan" />
                                    <x-text-input wire:model.live="formClabitem.normal_f" x-ref="inputNormalF"
                                        maxlength="100" class="w-full mt-1" placeholder="Contoh: NEGATIF atau 0-3"
                                        x-on:keydown.enter.prevent="activeTab = 'tarif'; $nextTick(() => $refs.inputPrice?.focus())" />
                                    <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Tampil di kolom Nilai Rujukan pada hasil lab pasien perempuan</p>
                                </div>
                            </div>
                        @endif

                    </div>
                </x-border-form>
                </div>

                {{-- ═══ TAB 3: Tarif & Reagen ═══ --}}
                <div x-show="activeTab === 'tarif'" x-cloak x-transition.opacity.duration.200ms>
                <x-border-form title="Tarif & Konfigurasi">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
                        <div>
                            <x-input-label value="Tarif" />
                            <x-text-input-number wire:model="formClabitem.price" x-ref="inputPrice"
                                :error="$errors->has('formClabitem.price')" class="mt-1"
                                x-on:keydown.enter.prevent="$refs.inputItemSeq?.focus()" />
                            <x-input-error :messages="$errors->get('formClabitem.price')" class="mt-1" />
                            <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Biaya tagihan pasien</p>
                        </div>
                        <div>
                            <x-input-label value="Urutan" />
                            <x-text-input-number wire:model="formClabitem.item_seq" x-ref="inputItemSeq"
                                :error="$errors->has('formClabitem.item_seq')" class="mt-1"
                                x-on:keydown.enter.prevent="$refs.inputStatus?.focus()" />
                            <x-input-error :messages="$errors->get('formClabitem.item_seq')" class="mt-1" />
                            <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Posisi di cetakan</p>
                        </div>
                        <div>
                            <x-input-label value="Status" />
                            <x-select-input wire:model.live="formClabitem.status" x-ref="inputStatus" class="w-full mt-1"
                                x-on:keydown.enter.prevent="$refs.inputHiddenStatus?.focus()">
                                <option value="">Aktif</option>
                                <option value="0">Non Aktif</option>
                            </x-select-input>
                            <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Non Aktif = tidak bisa dipilih</p>
                        </div>
                        <div>
                            <x-input-label value="Tampil di Hasil" />
                            <x-select-input wire:model.live="formClabitem.hidden_status" x-ref="inputHiddenStatus" class="w-full mt-1"
                                x-on:keydown.enter.prevent="$refs.inputDosage?.focus()">
                                <option value="">Ya</option>
                                <option value="1">Sembunyikan</option>
                            </x-select-input>
                            <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Sembunyi = tidak di cetakan</p>
                        </div>
                    </div>

                    @php
                        $produkTerpilih = trim($formClabitem['product_id'] ?? '');
                    @endphp
                    <div class="grid grid-cols-1 gap-4 mt-4 sm:grid-cols-4 items-start">
                        <div class="sm:col-span-2">
                            <livewire:lov.product.lov-product target="clabitemProduct" label="Produk/Reagen (opsional)"
                                placeholder="Ketik nama/kode produk reagen..."
                                :initialProductId="$produkTerpilih !== '' && $produkTerpilih !== '0' ? $produkTerpilih : null"
                                wire:key="lov-clabitem-product-{{ $renderVersions['modal'] ?? 0 }}" />
                            <x-input-error :messages="$errors->get('formClabitem.product_id')" class="mt-1" />
                            <div class="flex flex-wrap items-center gap-2 mt-1 text-xs text-gray-600 dark:text-gray-400">
                                <span>Tersimpan:
                                    <span class="font-semibold text-gray-700 dark:text-gray-200">{{ $produkTerpilih === '' || $produkTerpilih === '0' ? 'tanpa produk' : $produkTerpilih }}</span></span>
                                @if ($produkTerpilih !== '' && $produkTerpilih !== '0')
                                    <button type="button" wire:click="kosongkanProduk"
                                        class="font-medium text-brand-green hover:underline dark:text-brand-lime">Kosongkan</button>
                                @endif
                            </div>
                            <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Reagen/BHP dari master obat &amp;
                                barang. Boleh dikosongkan.</p>
                        </div>
                        <div>
                            <x-input-label value="Volume Reagen" />
                            <x-text-input-number wire:model="formClabitem.dosage" x-ref="inputDosage"
                                :error="$errors->has('formClabitem.dosage')" class="mt-1"
                                x-on:keydown.enter.prevent="activeTab = 'mapping'; $nextTick(() => $refs.inputItemCode?.focus())" />
                            <x-input-error :messages="$errors->get('formClabitem.dosage')" class="mt-1" />
                            <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Kebutuhan reagen per pemeriksaan, untuk perhitungan stok</p>
                        </div>
                    </div>
                </x-border-form>
                </div>

                {{-- ═══ TAB 4: Mapping Alat & SATUSEHAT ═══ --}}
                <div x-show="activeTab === 'mapping'" x-cloak x-transition.opacity.duration.200ms>
                <x-border-form title="Mapping Alat & SATUSEHAT">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div>
                            <x-input-label value="Kode Analyzer" />
                            <x-text-input wire:model.live="formClabitem.item_code" x-ref="inputItemCode"
                                maxlength="25" :error="$errors->has('formClabitem.item_code')"
                                class="w-full mt-1" placeholder="HGB, WBC, RBC..."
                                x-on:keydown.enter.prevent="$wire.save()" />
                            <x-input-error :messages="$errors->get('formClabitem.item_code')" class="mt-1" />
                            <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Kode dari alat (Mindray dll) untuk import hasil otomatis</p>
                        </div>
                        <div class="sm:col-span-2">
                            <livewire:lov.loinc.lov-loinc
                                target="loincLab"
                                label="Kode LOINC (Satu Sehat)"
                                placeholder="Ketik nama pemeriksaan / kode LOINC..."
                                :initialLoincCode="$formClabitem['loinc_code'] ?: null"
                                :disabled="false"
                                wire:key="lov-loinc-{{ $renderVersions['modal'] ?? 0 }}"
                            />
                            <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Cari kode LOINC dari database lokal atau FHIR server. Dipakai untuk kirim ke Satu Sehat</p>
                        </div>

                        <div class="sm:col-span-3">
                            <x-input-label value="Jenis Spesimen (SATUSEHAT)" />
                            <div class="mt-1 max-w-md">
                                <x-select-input wire:model="formClabitem.spesimen_kode" :error="$errors->has('formClabitem.spesimen_kode')">
                                    <option value="">— Belum dipilih (dikirim sebagai Darah) —</option>
                                    @foreach (D01SpecimenJenisLab::pilihanList() as $kode => $label)
                                        <option value="{{ $kode }}">{{ $label }}</option>
                                    @endforeach
                                </x-select-input>
                            </div>
                            <x-input-error :messages="$errors->get('formClabitem.spesimen_kode')" class="mt-1" />
                            <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Jenis sampel pemeriksaan ini untuk
                                Specimen SATUSEHAT (mis. Urinalisa = Urin, Plano Test = Urin, BTA = Sputum).</p>
                        </div>
                    </div>
                </x-border-form>
                </div>
            </div>

            {{-- FOOTER --}}
            <div class="sticky bottom-0 z-10 px-6 py-4 mt-auto bg-white border-t border-gray-200 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex items-center justify-between gap-3">
                    <div class="text-xs text-gray-500 dark:text-gray-400">
                        <kbd class="px-1.5 py-0.5 text-xs font-semibold bg-gray-100 border border-gray-300 rounded dark:bg-gray-800 dark:border-gray-600">Enter</kbd>
                        <span class="mx-0.5">untuk berpindah field</span>
                    </div>
                    <div class="flex justify-end gap-2">
                        <x-secondary-button type="button" x-on:click="tryClose()"><x-ikon nama="batal" /> Batal</x-secondary-button>
                        <x-primary-button type="button" wire:click="save" wire:loading.attr="disabled">
                            <span wire:loading.remove class="inline-flex items-center gap-1.5"><x-ikon nama="simpan" /> Simpan</span>
                            <span wire:loading>Saving...</span>
                        </x-primary-button>
                    </div>
                </div>
            </div>

        </x-dirty-modal-content>
    </x-modal>
</div>
