<?php

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Computed;
use App\Support\Options\TakarObatOptions;
use App\Support\RacikanEresep;
use App\Support\StokObat;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;

new class extends Component {
    use EmrRJTrait, WithRenderVersioningTrait;

    public array $renderVersions = [];
    protected array $renderAreas = ['modal-obat-rj'];

    #[Locked]
    public bool $isFormLocked = false;
    #[Locked] // prop dari modal Administrasi; dipakai WHERE simpan
    public ?int $rjNo = null;
    public array $rjObat = [];

    /**
     * Komponen racikan e-resep kunjungan ini (sktxn_rjobatracikans) untuk "Ambil dari Racikan".
     * Racikan tidak ikut tagihan/stok; apoteker mengambilnya ke sktxn_rjobats dengan qty yang ia cek.
     */
    public array $racikanEresep = [];
    /** Qty yang akan diambil per komponen racikan, kunci = sktxn_rjobatracikans.rjobat_dtl (awalnya = qty usulan). */
    public array $qtyAmbilRacikan = [];

    // State inline editing
    #[Locked] // diisi server saat mulai edit baris
    public ?int $editingDtl = null;
    public array $editRow = [];

    // Saldo stok obat yang sedang dipilih di form entri. null = belum pilih obat.
    public ?float $stokTersedia = null;

    public array $formEntryObat = [
        'productId' => '',
        'productName' => '',
        'price' => '',
        'qty' => 1,
        'carapakai' => 1,
        'kapsul' => 1,
        'takar' => 'Tablet',
        'ket' => '',
        'expDate' => '',
        'catatanKhusus' => '-',
        'etiketStatus' => 0,
    ];

    /* ===============================
     | LISTENER — sync lock saat parent broadcast (post/batal transaksi)
     =============================== */
    #[On('rj.administrasi-selesai')]
    public function onAdministrasiSelesai(int $rjNo): void
    {
        // Re-check status DB — lock kalau completed, unlock kalau di-batal-kan.
        if ((int) ($this->rjNo ?? 0) === $rjNo) {
            $this->isFormLocked = $this->checkRJStatus($this->rjNo);
        }
    }

    /* ===============================
     | MOUNT
     =============================== */
    public function mount(): void
    {
        $this->registerAreas($this->renderAreas);

        if ($this->rjNo) {
            $this->findData($this->rjNo);
            $this->isFormLocked = $this->checkRJStatus($this->rjNo);
        }
    }

    /* ===============================
     | FIND DATA
     =============================== */
    private function findData(int $rjNo): void
    {
        $this->rjObat = DB::table('sktxn_rjobats')
            ->join('skmst_products', 'skmst_products.product_id', 'sktxn_rjobats.product_id')
            ->select('sktxn_rjobats.rjobat_dtl', 'sktxn_rjobats.product_id', 'skmst_products.product_name', 'sktxn_rjobats.qty', 'sktxn_rjobats.price', 'sktxn_rjobats.rj_carapakai', 'sktxn_rjobats.rj_kapsul', 'sktxn_rjobats.rj_takar', 'sktxn_rjobats.rj_ket', 'sktxn_rjobats.exp_date', 'sktxn_rjobats.catatan_khusus', 'sktxn_rjobats.etiket_status')
            ->where('rj_no', $rjNo)
            ->orderBy('sktxn_rjobats.rjobat_dtl')
            ->get()
            ->map(
                fn($r) => [
                    'rjobatDtl' => (int) $r->rjobat_dtl,
                    'productId' => $r->product_id,
                    'productName' => $r->product_name,
                    'qty' => $r->qty,
                    'price' => $r->price,
                    'total' => $r->price * $r->qty,
                    'carapakai' => $r->rj_carapakai,
                    'kapsul' => $r->rj_kapsul,
                    'takar' => $r->rj_takar,
                    'ket' => $r->rj_ket,
                    'expDate' => $r->exp_date,
                    'catatanKhusus' => $r->catatan_khusus,
                    'etiketStatus' => $r->etiket_status,
                ],
            )
            ->toArray();

        $this->muatRacikanEresep($rjNo);
    }

    /* ===============================
     | RACIKAN E-RESEP → AMBIL KE ADMINISTRASI OBAT
     =============================== */

    /** Penanda "sudah diambil" = sktxn_rjobatracikans.admin_rjobat_dtl (lihat App\Support\RacikanEresep). */
    private function racikanSiap(): bool
    {
        return RacikanEresep::strukturSiap('sktxn_rjobatracikans', 'admin_rjobat_dtl');
    }

    private function muatRacikanEresep(int $rjNo): void
    {
        $this->racikanEresep = [];

        if (!$this->racikanSiap()) {
            return;
        }

        // Bahan racikan dibaca dari JSON e-resep . Qty usulan hanya awal —
        // apoteker bebas mengubah qty / mengganti obat di baris Administrasi Obat.
        $bahanJson = collect($this->findDataRJ($rjNo)['eresepRacikan'] ?? [])->filter(fn($entri) => !empty($entri['rjObatDtl']))->values();
        if ($bahanJson->isEmpty()) {
            return;
        }

        // Penanda "sudah diambil" tetap di tabel racikan (kolom admin_rjobat_dtl), kunci = rjObatDtl.
        $sudahDiambil = DB::table('sktxn_rjobatracikans')->where('rj_no', $rjNo)->whereNotNull('admin_rjobat_dtl')->pluck('rjobat_dtl')->map(fn($kunci) => (int) $kunci)->all();

        $this->racikanEresep = RacikanEresep::susun(
            $bahanJson
                ->map(
                    fn($entri) => [
                        'kunci' => (int) $entri['rjObatDtl'],
                        'noRacikan' => $entri['noRacikan'] ?? '',
                        'productId' => $entri['productId'] ?? null,
                        'productName' => $entri['productName'] ?? '',
                        'dosis' => $entri['dosis'] ?? '',
                        'qty' => $entri['qty'] ?? '',
                        'catatan' => $entri['catatan'] ?? '',
                        'signaX' => $entri['signaX'] ?? '',
                        'signaHari' => $entri['signaHari'] ?? '',
                        'catatanKhusus' => $entri['catatanKhusus'] ?? '',
                        'sudahDiambil' => in_array((int) $entri['rjObatDtl'], $sudahDiambil, true),
                    ],
                )
                ->all(),
        );

        foreach ($this->racikanEresep as $bahan) {
            if (!$bahan['sudahDiambil'] && !array_key_exists($bahan['kunci'], $this->qtyAmbilRacikan)) {
                $this->qtyAmbilRacikan[$bahan['kunci']] = $bahan['qtyUsulan'];
            }
        }
    }

    #[Authorize('pintu.emr-rj.administrasi.open')]
    public function ambilRacikan(int $kunci): void
    {
        if ($this->isFormLocked) {
            $this->dispatch('toast', type: 'error', message: 'Pasien sudah pulang, transaksi terkunci.');
            return;
        }

        $racikan = collect($this->racikanEresep)->firstWhere('kunci', $kunci);
        if (!$racikan || !$this->racikanSiap()) {
            return;
        }
        if ($racikan['sudahDiambil']) {
            $this->dispatch('toast', type: 'info', message: 'Komponen racikan ini sudah diambil.');
            return;
        }
        if (!$racikan['productId']) {
            $this->dispatch('toast', type: 'error', message: 'Kode obat "' . $racikan['productName'] . '" tak dikenali — tambahkan manual lewat Cari Obat.');
            return;
        }

        $kunciQty = 'qtyAmbilRacikan.' . $kunci;
        $this->resetErrorBag($kunciQty);
        $qty = RacikanEresep::qtyValid($this->qtyAmbilRacikan[$kunci] ?? null);
        if ($qty === null) {
            $this->addError($kunciQty, 'Qty 1–999.');
            $this->dispatch('toast', type: 'error', message: 'Isi qty ' . $racikan['productName'] . ' dulu (1–999).');
            return;
        }

        $rjDate = DB::table('sktxn_rjhdrs')->where('rj_no', $this->rjNo)->value('rj_date');
        $rjDate = $rjDate ? Carbon::parse($rjDate) : Carbon::now();

        try {
            DB::transaction(function () use ($racikan, $qty, $rjDate) {
                $this->lockRJRow($this->rjNo);

                // Cek ulang di DB — tab/pengguna lain bisa saja baru mengambilnya.
                $sudahDiambil = DB::table('sktxn_rjobatracikans')
                    ->where('rj_no', $this->rjNo)
                    ->where('rjobat_dtl', $racikan['kunci'])
                    ->value('admin_rjobat_dtl');
                if ($sudahDiambil) {
                    throw new \RuntimeException('Komponen racikan ini sudah diambil.');
                }

                $last = DB::table('sktxn_rjobats')->select(DB::raw('nvl(max(rjobat_dtl)+1,1) as rjobat_dtl_max'))->first();
                $expDate = $rjDate->copy()->addDays(30)->startOfDay()->format('Y-m-d H:i:s');

                DB::table('sktxn_rjobats')->insert([
                    'rjobat_dtl' => $last->rjobat_dtl_max,
                    'rj_no' => $this->rjNo,
                    'product_id' => $racikan['productId'],
                    'qty' => $qty,
                    'price' => $racikan['price'],
                    'rj_carapakai' => mb_substr($racikan['signaX'] !== '' ? $racikan['signaX'] : '1', 0, 25),
                    'rj_kapsul' => mb_substr($racikan['signaHari'] !== '' ? $racikan['signaHari'] : '1', 0, 25),
                    'rj_takar' => RacikanEresep::takaran($racikan),
                    'rj_ket' => 'RACIKAN ' . $racikan['noRacikan'],
                    'catatan_khusus' => '-',
                    'exp_date' => DB::raw("to_date('" . $expDate . "','yyyy-mm-dd hh24:mi:ss')"),
                    // Etiket racikan dicetak per racikan, bukan per bahan
                    'etiket_status' => 0,
                ]);

                $ditandai = DB::table('sktxn_rjobatracikans')->where('rj_no', $this->rjNo)->where('rjobat_dtl', $racikan['kunci'])->update(['admin_rjobat_dtl' => $last->rjobat_dtl_max]);
                if ($ditandai !== 1) {
                    // Tanpa baris tabel penanda tak tersimpan → batalkan supaya tak bisa diambil dobel.
                    throw new \RuntimeException('Bahan racikan tak ditemukan di tabel e-resep — tambahkan manual lewat Cari Obat.');
                }

                $this->appendAdminLogRJ($this->rjNo, 'Ambil Racikan ' . $racikan['noRacikan'] . ': ' . $racikan['productName'] . ' x' . $qty);
            });

            // Hanya peringatan — stok klinik belum rutin diopname (sama dengan insertObat).
            $saldo = StokObat::saldo((string) $racikan['productId'], $rjDate->year);
            if ($saldo < 0) {
                $this->dispatch('toast', type: 'warning', message: 'Stok tercatat ' . $racikan['productName'] . ' kurang (' . StokObat::tampil($saldo) . ') — cek stok fisik / kartu stok.');
            }

            unset($this->qtyAmbilRacikan[$kunci]);
            $this->findData($this->rjNo);
            $this->dispatch('administrasi-rj.updated');
            $this->dispatch('toast', type: 'success', message: $racikan['productName'] . ' x' . $qty . ' diambil dari racikan.');
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
            $this->findData($this->rjNo);
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal: ' . $e->getMessage());
        }
    }

    /* ===============================
     | REFRESH — event dari parent
     =============================== */
    #[On('administrasi-obat-rj.updated')]
    public function onAdministrasiUpdated(): void
    {
        if ($this->rjNo) {
            $this->findData($this->rjNo);
        }
    }

    /* ===============================
     | LOV SELECTED — PRODUCT
     =============================== */
    #[On('lov.selected.obat-rj')]
    public function onProductSelected(?array $payload): void
    {
        if ($this->isFormLocked) {
            $this->dispatch('toast', type: 'error', message: 'Form dalam mode read-only.');
            return;
        }

        if (!$payload) {
            $this->formEntryObat['productId'] = '';
            $this->formEntryObat['productName'] = '';
            $this->formEntryObat['price'] = '';
            $this->stokTersedia = null;
            return;
        }

        $rjDate = DB::table('sktxn_rjhdrs')->where('rj_no', $this->rjNo)->value('rj_date');

        $this->formEntryObat['productId'] = $payload['product_id'];
        $this->formEntryObat['productName'] = $payload['product_name'];
        $this->formEntryObat['price'] = $payload['sales_price'];
        // Takar bawaan dari Master Produk; belum diisi = Tablet.
        $this->formEntryObat['takar'] = DB::table('skmst_products')->where('product_id', $payload['product_id'])->value('takar') ?: 'Tablet';
        $this->formEntryObat['expDate'] = $rjDate ? Carbon::parse($rjDate)->addDays(30)->format('Y-m-d') : Carbon::now()->addDays(30)->format('Y-m-d');

        // Saldo langsung tampil begitu obat dipilih (sebelum qty diketik).
        $this->stokTersedia = StokObat::saldo((string) $payload['product_id'], $rjDate ? Carbon::parse($rjDate)->year : null);

        $this->dispatch('focus-input-qty-obat');
    }

    /**
     * Status stok untuk qty yang sedang diketik: idle (belum pilih obat) | cukup | kurang.
     * Hanya peringatan — stok klinik belum rutin diopname, jadi tidak memblokir simpan.
     */
    #[Computed]
    public function stokStatus(): string
    {
        if ($this->stokTersedia === null) {
            return 'idle';
        }

        return (float) ($this->formEntryObat['qty'] ?? 0) > $this->stokTersedia ? 'kurang' : 'cukup';
    }

    /* ===============================
     | INSERT OBAT
     =============================== */
    #[Authorize('pintu.emr-rj.administrasi.open')]
    public function insertObat(): void
    {
        if ($this->isFormLocked) {
            $this->dispatch('toast', type: 'error', message: 'Pasien sudah pulang, transaksi terkunci.');
            return;
        }

        $this->validate(
            [
                'formEntryObat.productId' => 'bail|required|exists:skmst_products,product_id',
                'formEntryObat.price' => 'bail|required|numeric|min:0',
                'formEntryObat.qty' => 'bail|required|numeric|min:1',
                'formEntryObat.carapakai' => 'bail|required|numeric|min:1',
                'formEntryObat.kapsul' => 'bail|required|numeric|min:1',
                'formEntryObat.takar' => 'bail|required|string',
                'formEntryObat.expDate' => 'bail|required|date',
                'formEntryObat.catatanKhusus' => 'bail|nullable|string',
                'formEntryObat.etiketStatus' => 'bail|required|integer',
            ],
            [
                'formEntryObat.productId.required' => 'Obat harus dipilih.',
                'formEntryObat.productId.exists' => 'Obat tidak valid.',
                'formEntryObat.price.required' => 'Harga harus diisi.',
                'formEntryObat.price.numeric' => 'Harga harus berupa angka.',
                'formEntryObat.qty.required' => 'Jumlah harus diisi.',
                'formEntryObat.qty.min' => 'Jumlah minimal 1.',
                'formEntryObat.carapakai.required' => 'Cara pakai harus diisi.',
                'formEntryObat.kapsul.required' => 'Jumlah per minum harus diisi.',
                'formEntryObat.takar.required' => 'Takaran harus diisi.',
                'formEntryObat.expDate.required' => 'Tanggal kadaluarsa harus diisi.',
                'formEntryObat.expDate.date' => 'Format tanggal kadaluarsa tidak valid.',
            ],
        );

        try {
            DB::transaction(function () {
                // Lock row RJ — cegah race condition sequence rjobat_dtl
                $this->lockRJRow($this->rjNo);

                $last = DB::table('sktxn_rjobats')->select(DB::raw('nvl(max(rjobat_dtl)+1,1) as rjobat_dtl_max'))->first();

                $expDateFormatted = Carbon::parse($this->formEntryObat['expDate'])->format('Y-m-d H:i:s');

                DB::table('sktxn_rjobats')->insert([
                    'rjobat_dtl' => $last->rjobat_dtl_max,
                    'rj_no' => $this->rjNo,
                    'product_id' => $this->formEntryObat['productId'],
                    'qty' => $this->formEntryObat['qty'],
                    'price' => $this->formEntryObat['price'],
                    'rj_carapakai' => $this->formEntryObat['carapakai'],
                    'rj_kapsul' => $this->formEntryObat['kapsul'],
                    'rj_takar' => $this->formEntryObat['takar'],
                    'rj_ket' => $this->formEntryObat['ket'] ?: null,
                    'catatan_khusus' => $this->formEntryObat['catatanKhusus'] ?: '-',
                    'exp_date' => DB::raw("to_date('" . $expDateFormatted . "','yyyy-mm-dd hh24:mi:ss')"),
                    'etiket_status' => $this->formEntryObat['etiketStatus'],
                ]);

                $this->rjObat[] = [
                    'rjobatDtl' => (int) $last->rjobat_dtl_max,
                    'productId' => $this->formEntryObat['productId'],
                    'productName' => $this->formEntryObat['productName'],
                    'qty' => $this->formEntryObat['qty'],
                    'price' => $this->formEntryObat['price'],
                    'total' => $this->formEntryObat['price'] * $this->formEntryObat['qty'],
                    'carapakai' => $this->formEntryObat['carapakai'],
                    'kapsul' => $this->formEntryObat['kapsul'],
                    'takar' => $this->formEntryObat['takar'],
                    'ket' => $this->formEntryObat['ket'],
                    'expDate' => $this->formEntryObat['expDate'],
                    'catatanKhusus' => $this->formEntryObat['catatanKhusus'],
                    'etiketStatus' => $this->formEntryObat['etiketStatus'],
                ];

                $this->appendAdminLogRJ($this->rjNo, 'Tambah Obat: ' . $this->formEntryObat['productName'] . ' x' . $this->formEntryObat['qty']);
            });

            $stokKurang = $this->stokStatus === 'kurang' ? StokObat::tampil((float) $this->stokTersedia) : null;

            $this->resetFormEntry();
            $this->dispatch('focus-lov-obat-rj');
            if ($stokKurang !== null) {
                $this->dispatch('toast', type: 'warning', message: 'Stok tercatat hanya ' . $stokKurang . ' — cek stok fisik / kartu stok.');
            }
            $this->dispatch('administrasi-rj.updated');
            $this->dispatch('toast', type: 'success', message: 'Obat berhasil ditambahkan.');
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal: ' . $e->getMessage());
        }
    }

    /* ===============================
     | INLINE EDIT — START / CANCEL
     =============================== */
    public function startEdit(int $rjobatDtl): void
    {
        if ($this->isFormLocked) {
            return;
        }

        $row = collect($this->rjObat)->firstWhere('rjobatDtl', $rjobatDtl);
        if (!$row) {
            return;
        }

        $this->editingDtl = $rjobatDtl;
        $this->editRow = [
            'qty' => $row['qty'],
            'carapakai' => $row['carapakai'],
            'kapsul' => $row['kapsul'],
            'takar' => $row['takar'],
            'ket' => $row['ket'] ?? '',
            'expDate' => $row['expDate'] ? Carbon::parse($row['expDate'])->format('Y-m-d') : '',
            'catatanKhusus' => $row['catatanKhusus'] ?? '-',
        ];
    }

    public function cancelEdit(): void
    {
        $this->editingDtl = null;
        $this->editRow = [];
        $this->resetValidation();
    }

    /* ===============================
     | INLINE EDIT — SAVE
     =============================== */
    #[Authorize('pintu.emr-rj.administrasi.open')]
    public function saveEdit(): void
    {
        if ($this->isFormLocked || !$this->editingDtl) {
            return;
        }

        $this->validateOnly('editRow.qty', ['editRow.qty' => 'required|numeric|min:1'], ['editRow.qty.required' => 'Qty wajib diisi.', 'editRow.qty.min' => 'Qty minimal 1.']);
        $this->validateOnly('editRow.carapakai', ['editRow.carapakai' => 'required|numeric|min:1'], ['editRow.carapakai.required' => 'x/Hari wajib diisi.']);
        $this->validateOnly('editRow.kapsul', ['editRow.kapsul' => 'required|numeric|min:1'], ['editRow.kapsul.required' => 'Per minum wajib diisi.']);
        $this->validateOnly('editRow.takar', ['editRow.takar' => 'required|string'], ['editRow.takar.required' => 'Takar wajib diisi.']);
        $this->validateOnly('editRow.expDate', ['editRow.expDate' => 'required|date'], ['editRow.expDate.required' => 'Exp. Date wajib diisi.', 'editRow.expDate.date' => 'Format tanggal tidak valid.']);

        try {
            DB::transaction(function () {
                // Lock row RJ — update + array lokal harus atomik
                $this->lockRJRow($this->rjNo);

                $expDateFormatted = Carbon::parse($this->editRow['expDate'])->format('Y-m-d H:i:s');

                DB::table('sktxn_rjobats')
                    ->where('rjobat_dtl', $this->editingDtl)->where('rj_no', $this->rjNo)
                    ->update([
                        'qty' => $this->editRow['qty'],
                        'rj_carapakai' => $this->editRow['carapakai'],
                        'rj_kapsul' => $this->editRow['kapsul'],
                        'rj_takar' => $this->editRow['takar'],
                        'rj_ket' => $this->editRow['ket'] ?: null,
                        'catatan_khusus' => $this->editRow['catatanKhusus'] ?: '-',
                        'exp_date' => DB::raw("to_date('" . $expDateFormatted . "','yyyy-mm-dd hh24:mi:ss')"),
                    ]);

                $this->rjObat = collect($this->rjObat)
                    ->map(function ($item) {
                        if ($item['rjobatDtl'] !== $this->editingDtl) {
                            return $item;
                        }
                        return array_merge($item, [
                            'qty' => $this->editRow['qty'],
                            'total' => $item['price'] * $this->editRow['qty'],
                            'carapakai' => $this->editRow['carapakai'],
                            'kapsul' => $this->editRow['kapsul'],
                            'takar' => $this->editRow['takar'],
                            'ket' => $this->editRow['ket'],
                            'expDate' => $this->editRow['expDate'],
                            'catatanKhusus' => $this->editRow['catatanKhusus'],
                        ]);
                    })
                    ->toArray();

                $this->appendAdminLogRJ($this->rjNo, 'Edit Obat #' . $this->editingDtl);
            });

            $this->editingDtl = null;
            $this->editRow = [];
            $this->dispatch('administrasi-rj.updated');
            $this->dispatch('toast', type: 'success', message: 'Obat berhasil diperbarui.');
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal: ' . $e->getMessage());
        }
    }

    /* ===============================
     | REMOVE OBAT
     =============================== */
    #[Authorize('pintu.emr-rj.administrasi.open')]
    public function removeObat(int $rjobatDtl): void
    {
        // ID detail dikirim dari klien → wajib milik kunjungan yang sedang dibuka (sebelum hapus berantai).
        abort_unless(DB::table('sktxn_rjobats')->where('rjobat_dtl', $rjobatDtl)->where('rj_no', $this->rjNo)->exists(), 403);
        if ($this->isFormLocked) {
            $this->dispatch('toast', type: 'error', message: 'Pasien sudah pulang, transaksi terkunci.');
            return;
        }

        try {
            DB::transaction(function () use ($rjobatDtl) {
                // Lock row RJ dulu
                $this->lockRJRow($this->rjNo);

                DB::table('sktxn_rjobats')->where('rjobat_dtl', $rjobatDtl)->where('rj_no', $this->rjNo)->delete();

                // Baris hasil "Ambil dari Racikan" dihapus → komponen racikannya bisa diambil lagi.
                if ($this->racikanSiap()) {
                    DB::table('sktxn_rjobatracikans')->where('rj_no', $this->rjNo)->where('admin_rjobat_dtl', $rjobatDtl)->update(['admin_rjobat_dtl' => null]);
                }

                $this->rjObat = collect($this->rjObat)->where('rjobatDtl', '!=', $rjobatDtl)->values()->toArray();

                $this->appendAdminLogRJ($this->rjNo, 'Hapus Obat #' . $rjobatDtl);
            });

            if ($this->editingDtl === $rjobatDtl) {
                $this->cancelEdit();
            }

            $this->muatRacikanEresep($this->rjNo);
            $this->dispatch('administrasi-rj.updated');
            $this->dispatch('toast', type: 'success', message: 'Obat berhasil dihapus.');
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal: ' . $e->getMessage());
        }
    }

    /* ===============================
     | CETAK ETIKET
     =============================== */
    public function cetakEtiketItem(int $rjobatDtl): void
    {
        $this->dispatch('cetak-etiket-obat.open', rjObatNo: $rjobatDtl);
    }

    /* ===============================
     | RESET FORM ENTRY
     =============================== */
    public function resetFormEntry(): void
    {
        $this->reset(['formEntryObat', 'stokTersedia']);
        $this->formEntryObat['qty'] = 1;
        $this->formEntryObat['carapakai'] = 1;
        $this->formEntryObat['kapsul'] = 1;
        $this->formEntryObat['takar'] = 'Tablet';
        $this->formEntryObat['catatanKhusus'] = '-';
        $this->formEntryObat['etiketStatus'] = 0;
        $this->resetValidation();
        $this->incrementVersion('modal-obat-rj');
    }
};
?>

<div class="space-y-4" wire:key="{{ $this->renderKey('modal-obat-rj', [$rjNo ?? 'new']) }}" x-data>

    {{-- LOCKED BANNER --}}
    @if ($isFormLocked)
        <div
            class="flex items-center gap-2 px-4 py-2.5 text-sm font-medium text-amber-700 bg-amber-50 border border-amber-200 rounded-xl dark:bg-amber-900/20 dark:border-amber-600 dark:text-amber-300">
            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
            </svg>
            Pasien sudah pulang — data obat terkunci, tidak dapat diubah.
        </div>
    @endif

    {{-- Pola sirus (2 Des 2026): kiri form entri · kanan daftar — entri tanpa scroll; tombol Tambah
         ditiadakan (Enter di kolom terakhir = simpan); baris edit selebar tabel dgn label seperti form. --}}
    <div class="grid items-start grid-cols-1 gap-4 lg:grid-cols-5">
        {{-- Kolom kiri: form entri + racikan dari e-resep --}}
        <div class="space-y-4 lg:col-span-2">
        {{-- FORM INPUT --}}
        <div class="p-4 border border-gray-200 rounded-2xl dark:border-gray-700 bg-gray-50 dark:bg-gray-800/40"
            x-data
            x-on:focus-lov-obat-rj.window="$nextTick(() => $refs.lovObatRj?.querySelector('input')?.focus())"
            x-on:focus-input-qty-obat.window="$nextTick(() => { $refs.inputQty?.focus(); $refs.inputQty?.select(); })">

            @if ($isFormLocked)
                <p class="text-sm italic text-gray-400 dark:text-gray-600">Form input dinonaktifkan.</p>
            @elseif (empty($formEntryObat['productId']))
                {{-- Enter saat pencarian kosong = selesai di tab ini → lompat ke Laboratorium --}}
                <div x-ref="lovObatRj"
                    x-on:keydown.enter="if (!$event.target.value?.trim()) $dispatch('administrasi-rj-goto-tab', { tab: 'Laboratorium', focus: 'focus-panel-laboratorium-rj' })">
                    <livewire:lov.product.lov-product target="obat-rj" label="Cari Obat"
                        placeholder="Ketik nama/kode/kandungan obat..."
                        wire:key="lov-obat-rj-{{ $rjNo }}-{{ $renderVersions['modal-obat-rj'] ?? 0 }}" />
                </div>
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                    Ganti obat (stok kosong dll.): hapus obat lama di daftar, tambah obat pengganti di sini dan isi
                    <strong>Keterangan</strong>. E-resep dokter tidak berubah.
                </p>
            @else
                {{-- Identitas obat terpilih + indikator stok (live saat qty diketik) --}}
                <div class="flex flex-wrap items-center mb-3 gap-x-3 gap-y-1">
                    <span
                        class="px-2 py-0.5 text-xs font-mono rounded-md border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-500 dark:text-gray-300">{{ $formEntryObat['productId'] }}</span>
                    <span
                        class="text-lg font-bold text-gray-900 dark:text-gray-100">{{ $formEntryObat['productName'] }}</span>
                    @if ($this->stokStatus === 'cukup')
                        <span class="inline-flex items-center gap-1 ml-auto text-sm font-medium text-green-700 dark:text-green-400"
                            title="Saldo stok (rumus Kartu Stok)">
                            <x-ikon nama="setujui" ukuran="w-3.5 h-3.5" />
                            Stok: {{ StokObat::tampil((float) $stokTersedia) }}
                        </span>
                    @elseif ($this->stokStatus === 'kurang')
                        <span class="inline-flex items-center gap-1 ml-auto text-sm font-medium text-red-700 dark:text-red-400"
                            title="Stok tercatat kurang dari qty — cek stok fisik / kartu stok">
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 9v2m0 4h.01M4.93 19h14.14a2 2 0 001.74-3l-7.07-12a2 2 0 00-3.48 0l-7.07 12a2 2 0 001.74 3z" />
                            </svg>
                            Stok: {{ StokObat::tampil((float) $stokTersedia) }} (kurang)
                        </span>
                    @endif
                </div>

                <div class="flex flex-wrap items-end gap-2">
                    <div class="w-20">
                        <x-input-label value="Qty" class="mb-1" />
                        <x-text-input wire:model.live.debounce.150ms="formEntryObat.qty" placeholder="Qty"
                            class="w-full text-sm" x-ref="inputQty"
                            x-on:keyup.enter="$nextTick(() => $refs.inputHarga?.focus())" />
                        @error('formEntryObat.qty')
                            <x-input-error :messages="$message" class="mt-1" />
                        @enderror
                    </div>
                    <div class="w-28">
                        <x-input-label value="Harga" class="mb-1" />
                        <x-text-input wire:model="formEntryObat.price" placeholder="Harga" class="w-full text-sm"
                            x-ref="inputHarga" x-on:keyup.enter="$nextTick(() => $refs.inputCarapakai?.focus())" />
                        @error('formEntryObat.price')
                            <x-input-error :messages="$message" class="mt-1" />
                        @enderror
                    </div>
                    <div class="w-16">
                        <x-input-label value="x/Hari" class="mb-1" />
                        <x-text-input wire:model="formEntryObat.carapakai" placeholder="1" class="w-full text-sm"
                            x-ref="inputCarapakai" x-on:keyup.enter="$nextTick(() => $refs.inputKapsul?.focus())" />
                        @error('formEntryObat.carapakai')
                            <x-input-error :messages="$message" class="mt-1" />
                        @enderror
                    </div>
                    <div class="w-20">
                        <x-input-label value="Per Minum" class="mb-1" />
                        <x-text-input wire:model="formEntryObat.kapsul" placeholder="1" class="w-full text-sm"
                            x-ref="inputKapsul" x-on:keyup.enter="$nextTick(() => $refs.inputTakar?.focus())" />
                        @error('formEntryObat.kapsul')
                            <x-input-error :messages="$message" class="mt-1" />
                        @enderror
                    </div>
                    <div class="w-28">
                        <x-input-label value="Takar" class="mb-1" />
                        <x-select-input id="takar" wire:model="formEntryObat.takar" x-ref="inputTakar"
                            x-on:keyup.enter="$nextTick(() => $refs.inputKet?.focus())"
                            class="block w-full text-sm border-gray-300 rounded-lg shadow-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white focus:ring-brand-green focus:border-brand-green">
                            @foreach (TakarObatOptions::daftar() as $opsiTakar)
                                <option value="{{ $opsiTakar }}">{{ $opsiTakar }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div class="flex-1 min-w-[12rem]">
                        <x-input-label value="Keterangan" class="mb-1" />
                        <x-text-input wire:model="formEntryObat.ket" placeholder="mis. pengganti Ambroxol tab (stok kosong)"
                            class="w-full text-sm" x-ref="inputKet"
                            x-on:keyup.enter="$nextTick(() => $refs.inputExpDate?.focus())" />
                    </div>
                    <div class="w-36">
                        <x-input-label value="Exp. Date" class="mb-1" />
                        <x-text-input type="date" wire:model="formEntryObat.expDate" class="w-full text-sm"
                            x-ref="inputExpDate" x-on:keyup.enter="$nextTick(() => $refs.inputCatatan?.focus())" />
                        @error('formEntryObat.expDate')
                            <x-input-error :messages="$message" class="mt-1" />
                        @enderror
                    </div>
                    <div class="flex-1 min-w-[8rem]">
                        <x-input-label value="Catatan Khusus" class="mb-1" />
                        <x-text-input wire:model="formEntryObat.catatanKhusus" placeholder="Catatan..."
                            class="w-full text-sm" x-ref="inputCatatan"
                            x-on:keydown.enter.prevent="$el.blur(); $wire.insertObat()" />
                    </div>
                    <div class="w-24">
                        <x-input-label value="Etiket" class="mb-1" />
                        <x-select-input wire:model="formEntryObat.etiketStatus"
                            class="block w-full text-sm border-gray-300 rounded-lg shadow-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white focus:ring-brand-green focus:border-brand-green">
                            <option value="0">Belum</option>
                            <option value="1">Sudah</option>
                        </x-select-input>
                    </div>
                    <div class="flex items-center gap-2 pb-0.5 shrink-0">
                        <x-icon-button color="gray" type="button" wire:click.prevent="resetFormEntry"
                            title="Batal — kosongkan form entri">
                            <x-ikon nama="batal" />
                        </x-icon-button>
                    </div>
                </div>
                <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                    Tekan <span
                        class="px-1.5 py-0.5 font-semibold rounded border border-gray-200 bg-white text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">Enter</span>
                    di Catatan Khusus untuk menyimpan.
                    <span wire:loading wire:target="insertObat" class="ml-1"><x-loading class="inline w-3 h-3" /> menyimpan…</span>
                </p>
            @endif
        </div>

        {{-- RACIKAN DARI E-RESEP — bahan racikan tak ikut tagihan/stok sampai diambil ke daftar obat --}}
        @if (!$isFormLocked)
            <x-racikan-eresep.panel-ambil :racikanList="$racikanEresep" kunciWire="racikan-rj-{{ $rjNo }}" />
        @endif
        </div>

        {{-- TABEL DATA --}}
        <div class="space-y-2 lg:col-span-3">
            <div class="flex items-center justify-between px-1">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300">Daftar Obat</h3>
                <x-badge variant="gray">{{ count($rjObat) }} item</x-badge>
            </div>

            <div class="overflow-x-auto border bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                <table class="ds-table">
                    <thead
                        class="text-left">
                        <tr>
                            <th>Obat</th>
                            <th class="text-right">Qty</th>
                            <th class="text-right">Total</th>
                            <th>Signa</th>
                            <th class="ds-c">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rjObat as $item)
                            @php $isEditing = $editingDtl === $item['rjobatDtl']; @endphp
                            @if ($isEditing)
                                {{-- BARIS EDIT — selebar tabel, berlabel seperti form entri --}}
                                <tr wire:key="obat-row-{{ $item['rjobatDtl'] }}-edit" x-data
                                    class="bg-blue-50 dark:bg-blue-900/20">
                                    <td colspan="5" class="!px-3 !py-3">
                                        <div class="flex flex-wrap items-center mb-3 gap-x-3 gap-y-1">
                                            <span
                                                class="px-2 py-0.5 text-xs font-mono rounded-md border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-500 dark:text-gray-300">{{ $item['productId'] }}</span>
                                            <span
                                                class="text-base font-bold text-gray-900 dark:text-gray-100">{{ $item['productName'] }}</span>
                                            <span class="ml-auto text-sm text-gray-500 dark:text-gray-400">Total
                                                <span class="font-bold text-gray-900 dark:text-gray-100">Rp
                                                    {{ number_format($item['price'] * (float) ($editRow['qty'] ?? $item['qty']), 0, ',', '.') }}</span>
                                                <span class="text-xs">(@ Rp {{ number_format($item['price'], 0, ',', '.') }})</span>
                                            </span>
                                        </div>
                                        <div class="flex flex-wrap items-end gap-2">
                                            <div class="w-20">
                                                <x-input-label value="Qty" class="mb-1" />
                                                <x-text-input wire:model="editRow.qty" class="w-full text-sm text-right"
                                                    x-ref="editQty" x-init="$el.focus();
                                                    $el.select()"
                                                    x-on:keyup.enter="$nextTick(() => $refs.editCarapakai?.focus())" />
                                            </div>
                                            <div class="w-16">
                                                <x-input-label value="x/Hari" class="mb-1" />
                                                <x-text-input wire:model="editRow.carapakai" class="w-full text-sm text-center"
                                                    x-ref="editCarapakai"
                                                    x-on:keyup.enter="$nextTick(() => $refs.editKapsul?.focus())" />
                                            </div>
                                            <div class="w-20">
                                                <x-input-label value="Per Minum" class="mb-1" />
                                                <x-text-input wire:model="editRow.kapsul" class="w-full text-sm text-center"
                                                    x-ref="editKapsul"
                                                    x-on:keyup.enter="$nextTick(() => $refs.editTakar?.focus())" />
                                            </div>
                                            <div class="w-28">
                                                <x-input-label value="Takar" class="mb-1" />
                                                <x-select-input wire:model="editRow.takar" x-ref="editTakar"
                                                    x-on:keyup.enter="$nextTick(() => $refs.editKet?.focus())"
                                                    class="block w-full text-sm border-gray-300 rounded-lg shadow-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white focus:ring-brand-green focus:border-brand-green">
                                                    @foreach (TakarObatOptions::denganNilai($editRow['takar'] ?? null) as $opsiTakar)
                                                        <option value="{{ $opsiTakar }}">{{ $opsiTakar }}</option>
                                                    @endforeach
                                                </x-select-input>
                                            </div>
                                            <div class="flex-1 min-w-[12rem]">
                                                <x-input-label value="Keterangan" class="mb-1" />
                                                <x-text-input wire:model="editRow.ket" placeholder="Keterangan"
                                                    class="w-full text-sm" x-ref="editKet"
                                                    x-on:keyup.enter="$nextTick(() => $refs.editExpDate?.focus())" />
                                            </div>
                                            <div class="w-36">
                                                <x-input-label value="Exp. Date" class="mb-1" />
                                                <x-text-input type="date" wire:model="editRow.expDate" class="w-full text-sm"
                                                    x-ref="editExpDate"
                                                    x-on:keyup.enter="$nextTick(() => $refs.editCatatan?.focus())" />
                                            </div>
                                            <div class="flex-1 min-w-[8rem]">
                                                <x-input-label value="Catatan Khusus" class="mb-1" />
                                                <x-text-input wire:model="editRow.catatanKhusus" placeholder="Catatan..."
                                                    class="w-full text-sm" x-ref="editCatatan"
                                                    x-on:keydown.enter.prevent="$el.blur(); $wire.saveEdit()" />
                                            </div>
                                            <div class="flex items-center gap-2 pb-0.5 shrink-0">
                                                <x-primary-button type="button" wire:click="saveEdit"
                                                    wire:loading.attr="disabled" wire:target="saveEdit">
                                                    <span wire:loading.remove wire:target="saveEdit"
                                                        class="inline-flex items-center gap-2"><x-ikon nama="simpan" /> Simpan</span>
                                                    <span wire:loading wire:target="saveEdit"><x-loading /></span>
                                                </x-primary-button>
                                                <x-icon-button color="gray" type="button" wire:click="cancelEdit"
                                                    title="Batal — tutup baris edit">
                                                    <x-ikon nama="batal" />
                                                </x-icon-button>
                                            </div>
                                        </div>
                                        @if ($errors->hasAny(['editRow.qty', 'editRow.carapakai', 'editRow.kapsul', 'editRow.takar', 'editRow.expDate']))
                                            <div class="mt-2 space-y-0.5 text-xs text-red-600 dark:text-red-400">
                                                @foreach (['editRow.qty', 'editRow.carapakai', 'editRow.kapsul', 'editRow.takar', 'editRow.expDate'] as $kolomError)
                                                    @error($kolomError)
                                                        <p>{{ $message }}</p>
                                                    @enderror
                                                @endforeach
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @else
                                <tr wire:key="obat-row-{{ $item['rjobatDtl'] }}-view"
                                    class="transition hover:bg-gray-50 dark:hover:bg-gray-800/40">
                                    {{-- Obat: kode di atas nama --}}
                                    <td>
                                        <span class="block font-mono text-[11px] text-gray-500 dark:text-gray-400">{{ $item['productId'] }}</span>
                                        <span class="text-gray-800 dark:text-gray-200">{{ $item['productName'] }}</span>
                                    </td>
                                    <td class="text-right whitespace-nowrap">{{ number_format($item['qty'], 0, ',', '.') }}</td>
                                    <td class="text-right whitespace-nowrap">
                                        <span class="font-semibold text-gray-800 dark:text-gray-200">Rp {{ number_format($item['total'], 0, ',', '.') }}</span>
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">@ Rp {{ number_format($item['price'], 0, ',', '.') }}</span>
                                    </td>
                                    {{-- Signa = aturan pakai + takar · keterangan; exp. date · catatan --}}
                                    <td>
                                        <span class="text-gray-700 dark:text-gray-300">{{ $item['carapakai'] }}x{{ $item['kapsul'] }}
                                            {{ $item['takar'] }}
                                            @if (filled($item['ket'] ?? null) && $item['ket'] !== '-')
                                                <span class="text-gray-500 dark:text-gray-400">&middot; {{ $item['ket'] }}</span>
                                            @endif
                                        </span>
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">
                                            Exp. {{ filled($item['expDate'] ?? null) ? Carbon::parse($item['expDate'])->format('d/m/Y') : '-' }}
                                            @if (filled($item['catatanKhusus'] ?? null) && $item['catatanKhusus'] !== '-')
                                                &middot; {{ $item['catatanKhusus'] }}
                                            @endif
                                        </span>
                                    </td>
                                    {{-- Aksi: Etiket selalu; Edit/Hapus bila belum terkunci --}}
                                    <td class="whitespace-nowrap">
                                        <div class="flex items-center justify-center gap-1">
                                            <x-cetak-button wire:click="cetakEtiketItem({{ $item['rjobatDtl'] }})"
                                                label="Etiket" title="Cetak etiket obat ini" />
                                            @if (!$isFormLocked)
                                                <x-icon-button color="gray" type="button"
                                                    wire:click="startEdit({{ $item['rjobatDtl'] }})"
                                                    title="Edit baris obat ini">
                                                    <x-ikon nama="ubah" />
                                                </x-icon-button>
                                                <x-hapus-button :action="'removeObat(' . $item['rjobatDtl'] . ')'"
                                                    title="Hapus Obat" message="Hapus obat ini?" />
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @empty
                            <tr>
                                <td colspan="5"
                                    class="px-4 py-10 text-sm text-center text-gray-400 dark:text-gray-600">
                                    <svg class="w-8 h-8 mx-auto mb-2 opacity-40" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                                    </svg>
                                    Belum ada data obat
                                </td>
                            </tr>
                        @endforelse
                    </tbody>

                    @if (!empty($rjObat))
                        <tfoot class="border-t border-gray-200 bg-gray-50 dark:bg-gray-800/50 dark:border-gray-700">
                            <tr>
                                <td colspan="2" class="px-3 py-3 text-sm font-semibold text-gray-600 dark:text-gray-400">Total</td>
                                <td class="text-right ds-td-strong whitespace-nowrap">
                                    Rp {{ number_format(collect($rjObat)->sum('total'), 0, ',', '.') }}
                                </td>
                                <td colspan="2"></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    </div>

    <livewire:pages::components.rekam-medis.rj.etiket-obat.cetak-etiket-obat wire:key="cetak-etiket-obat" />

</div>
