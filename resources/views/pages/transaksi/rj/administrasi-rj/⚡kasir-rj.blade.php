<?php

use Livewire\Component;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;

new class extends Component {
    use EmrRJTrait, WithRenderVersioningTrait;

    public array $renderVersions = [];
    protected array $renderAreas = ['kasir-rj'];

    #[Locked]
    public bool $isFormLocked = false;
    #[Locked] // prop dari modal Administrasi; dipakai WHERE posting/batal
    public ?int $rjNo = null;
    public array $dataDaftarPoliRJ = [];

    // ── Ringkasan Biaya ──
    public int $rjTotal = 0;
    public ?int $rjDiskon = 0;
    public int $dspTotalAll = 0;
    public int $sudahBayar = 0;
    public int $rjSisa = 0;

    // ── Input Kasir (siklik: cara bayar dari SKACC_CARABAYARS) ──
    public ?string $cbId = null;     // cb_id (FK ke skacc_carabayars)
    public ?string $cbDesc = null;   // display deskripsi cara bayar
    public ?int $bayar = null;
    public int $kembalian = 0;

    // ── Status Transaksi ──
    public ?string $txnStatus = null;

    /* ===============================
     | MOUNT
     =============================== */
    public function mount(): void
    {
        $this->registerAreas($this->renderAreas);

        if ($this->rjNo) {
            $this->loadKasirRJ($this->rjNo);
        } else {
            $this->isFormLocked = false;
        }
    }

    /* ===============================
     | EVENT LISTENER
     =============================== */
    #[On('administrasi-kasir-rj.updated')]
    public function onAdministrasiKasirUpdated(): void
    {
        if ($this->rjNo) {
            $this->hitungTotal();
        }
    }

    /* ===============================
     | LOAD KASIR RJ
     =============================== */
    protected function loadKasirRJ($rjNo): void
    {
        $this->resetKasir();
        $this->rjNo = $rjNo;
        $this->resetValidation();

        $this->findData($rjNo);

        if (empty($this->dataDaftarPoliRJ)) {
            $this->dispatch('toast', type: 'error', message: 'Data Rawat Jalan tidak ditemukan.');
            return;
        }

        $hdr = DB::table('sktxn_rjhdrs')->select('rj_status', 'txn_status', 'rj_diskon', 'cb_id')->where('rj_no', $rjNo)->first();

        if (!$hdr) {
            $this->dispatch('toast', type: 'error', message: 'Data transaksi tidak ditemukan.');
            return;
        }

        if ($this->checkRJStatus($rjNo)) {
            $this->isFormLocked = true;
        }

        $this->txnStatus = $hdr->rj_status;
        $this->rjDiskon = (int) ($hdr->rj_diskon ?? 0);

        if ($hdr->cb_id) {
            $this->cbId = $hdr->cb_id;
            $this->cbDesc = DB::table('skacc_carabayars')->where('cb_id', $hdr->cb_id)->value('cb_desc') ?? $hdr->cb_id;
        }

        $this->hitungTotal();
        $this->incrementVersion('kasir-rj');
    }

    private function findData(int $rjNo): void
    {
        $this->dataDaftarPoliRJ = $this->findDataRJ($rjNo) ?? [];
    }

    /* ===============================
     | HITUNG TOTAL
     =============================== */
    public function hitungTotal(): void
    {
        if (!$this->rjNo) {
            return;
        }

        $costs = $this->calculateRJCosts($this->rjNo);
        $this->rjTotal = array_sum($costs);

        $this->recalcSisa();
    }

    private function recalcSisa(): void
    {
        $this->dspTotalAll = max(0, $this->rjTotal - $this->rjDiskon);
        $this->sudahBayar = (int) DB::table('sktxn_rjcashins')->where('rj_no', $this->rjNo)->sum('rjc_nominal');
        $this->rjSisa = max(0, $this->dspTotalAll - $this->sudahBayar);
        $this->hitungKembalian();
    }

    /* ===============================
     | REAKTIF
     =============================== */
    public function updatedRjDiskon(): void
    {
        $this->rjDiskon = max(0, (int) $this->rjDiskon);
        $this->recalcSisa();
    }

    public function updatedBayar(): void
    {
        $this->hitungKembalian();
    }

    private function hitungKembalian(): void
    {
        $bayar = (int) ($this->bayar ?? 0);
        $this->kembalian = $bayar >= $this->rjSisa ? $bayar - $this->rjSisa : 0;
    }

    /* ===============================
     | VALIDASI
     =============================== */
    protected function rules(): array
    {
        return [
            'cbId' => ['required', 'string', 'exists:skacc_carabayars,cb_id'],
            // bayar boleh 0 untuk skenario "hutang penuh" (Dr Piutang Cr Pendapatan).
            // Selisih (rjSisa - bayar) tetap diproses sbg cicilan/hutang oleh logic post.
            'bayar' => ['required', 'integer', 'min:0'],
            'rjDiskon' => ['nullable', 'integer', 'min:0'],
        ];
    }

    protected function messages(): array
    {
        return [
            'cbId.required' => 'Cara bayar belum dipilih.',
            'cbId.exists'   => 'Cara bayar tidak valid.',
            'bayar.required' => 'Kolom Bayar masih kosong (isi 0 untuk hutang penuh).',
            'bayar.min' => 'Nominal bayar tidak boleh negatif.',
        ];
    }

    /* ===============================
     | LOV CARA BAYAR
     =============================== */
    #[On('lov.selected.cb-kasir-rj')]
    public function onCbSelected(string $target, ?array $payload): void
    {
        $this->cbId = $payload['cb_id'] ?? null;
        $this->cbDesc = $payload['cb_desc'] ?? null;
        $this->resetErrorBag('cbId');
        $this->dispatch('focus-input-bayar');
    }

    /* ===============================
     | POST TRANSAKSI
     =============================== */
    public function postTransaksi(): void
    {
        Gate::authorize('administrasi.posting');
        // 1. Read-only guard
        if ($this->isFormLocked) {
            $this->dispatch('toast', type: 'error', message: 'Pasien sudah pulang, transaksi terkunci.');
            return;
        }

        // 2. Cek status RJ sebelum lock
        if ($this->checkRJStatus($this->rjNo)) {
            $this->dispatch('toast', type: 'info', message: 'Data sudah diproses.');
            return;
        }

        // 3. Validasi form
        $this->validate();

        // 4. Cek lab pending
        if ($this->checkLabPending($this->rjNo, 'RJ')) {
            $this->dispatch('toast', type: 'error', message: 'Hasil Lab belum selesai, pembayaran tidak bisa diproses.');
            return;
        }

        // 5. Resolve kasir_id dari USERS.kasir_id (mapping di User Control)
        $kasirId = auth()->user()->kasir_id ?? null;
        if ($kasirId) {
            // Verify masih aktif di master
            $valid = DB::table('skmst_kasirs')
                ->where('kasir_id', $kasirId)
                ->where('active_status', '1')
                ->exists();
            if (!$valid) $kasirId = null;
        }

        if (!$kasirId) {
            $this->dispatch('toast', type: 'error',
                message: 'Profil kasir Anda belum di-mapping (kasir_id). Hubungi admin via User Control.');
            return;
        }

        $bayar = (int) $this->bayar;
        $dspTotalAll = $this->rjSisa;
        $newTxnStatus = null;

        try {
            DB::transaction(function () use ($bayar, $dspTotalAll, $kasirId, &$newTxnStatus) {
                // Lock row
                $this->lockRJRow($this->rjNo);

                // Re-cek setelah lock (cegah double-submit)
                if ($this->checkRJStatus($this->rjNo)) {
                    throw new \RuntimeException('Data sudah diproses oleh user lain.');
                }

                $rjHdr = DB::table('sktxn_rjhdrs')->where('rj_no', $this->rjNo)->first();

                // Shift & rjc_date diambil dari WAKTU BAYAR (bukan rj_date).
                // Use case: pasien pagi periksa, sore bayar — shift ngikut jam bayar.
                $now = \Carbon\Carbon::now();
                $shift = DB::table('sktxn_shiftctls')
                    ->select('shift')
                    ->whereNotNull('shift_start')
                    ->whereNotNull('shift_end')
                    ->whereRaw('? BETWEEN shift_start AND shift_end', [$now->format('H:i:s')])
                    ->value('shift') ?? ($rjHdr->shift ?? 'A');

                // SKTXN_RJCASHINS schema: rjc_dtl, rj_no, rjc_date, rjc_nominal, rjc_desc,
                //                          cb_id, kasir_id, shift, g_status.
                $cashRow = [
                    'rjc_dtl'  => DB::raw('rjcdtl_seq.nextval'),
                    'rjc_date' => $now,
                    'rjc_desc' => $rjHdr->reg_no . ' / ' . $rjHdr->rj_no,
                    'cb_id'    => $this->cbId,
                    'kasir_id' => $kasirId,
                    'rj_no'    => $this->rjNo,
                    'shift'    => $shift,
                ];

                if ($bayar < $dspTotalAll) {
                    // CICILAN / HUTANG PENUH (bayar=0 → cashin tidak di-insert)
                    if ($bayar > 0) {
                        DB::table('sktxn_rjcashins')->insert(array_merge($cashRow, ['rjc_nominal' => $bayar]));
                    }
                    DB::table('sktxn_rjhdrs')
                        ->where('rj_no', $this->rjNo)
                        ->update([
                            'txn_status' => 'H',
                            'pay_date'   => null,
                            'cb_id'      => $this->cbId,
                            'rj_diskon'  => $this->rjDiskon,
                            'rj_status'  => 'L',
                            'kasir_id'   => $kasirId,
                        ]);
                    $newTxnStatus = 'H';
                    $this->appendAdminLogRJ($this->rjNo, 'Bayar Cicilan: Rp ' . number_format($bayar, 0, ',', '.') . ' (sisa Rp ' . number_format($dspTotalAll - $bayar, 0, ',', '.') . ')');
                } else {
                    // LUNAS
                    if ($this->rjTotal > 0) {
                        DB::table('sktxn_rjcashins')->insert(array_merge($cashRow, ['rjc_nominal' => $dspTotalAll]));
                    }
                    DB::table('sktxn_rjhdrs')
                        ->where('rj_no', $this->rjNo)
                        ->update([
                            'txn_status' => 'L',
                            'pay_date'   => $now,
                            'cb_id'      => $this->cbId,
                            'rj_diskon'  => $this->rjDiskon,
                            'rj_status'  => 'L',
                            'kasir_id'   => $kasirId,
                        ]);
                    $newTxnStatus = 'L';

                    DB::table('skmst_pasiens')
                        ->where('reg_no', $rjHdr->reg_no)
                        ->update(['lockstatus' => null]);

                    $this->appendAdminLogRJ($this->rjNo, 'Bayar Lunas: Rp ' . number_format($dspTotalAll, 0, ',', '.'));
                }
            });

            $this->txnStatus = $newTxnStatus;
            $this->hitungTotal();
            $this->isFormLocked = true;
            $this->bayar = null;
            $this->kembalian = 0;
            $this->incrementVersion('kasir-rj');

            $msg = match (true) {
                $newTxnStatus === 'L'              => 'Pembayaran lunas berhasil disimpan.',
                $bayar === 0                       => 'Transaksi disimpan sebagai hutang penuh.',
                default                            => 'Pembayaran sebagian (cicilan) berhasil disimpan.',
            };

            $this->dispatch('toast', type: 'success', message: $msg);
            // Parent (administrasi-rj) listen ke event ini & re-broadcast sync-lock ke siblings.
            $this->dispatch('administrasi-rj.updated');
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal memproses pembayaran: ' . $e->getMessage());
        }
    }

    /* ===============================
     | BATAL TRANSAKSI
     =============================== */
    public function batalTransaksi(): void
    {
        if (!auth()->user()->can('administrasi.batalTransaksi')) {
            $this->dispatch('toast', type: 'error', message: 'Anda tidak memiliki akses untuk membatalkan transaksi.');
            return;
        }

        if (!$this->rjNo) {
            $this->dispatch('toast', type: 'error', message: 'Data transaksi tidak ditemukan.');
            return;
        }

        // Cek lab pending sebelum batal
        if ($this->checkLabPending($this->rjNo, 'RJ')) {
            $this->dispatch('toast', type: 'error', message: 'Hasil Lab belum selesai, transaksi tidak bisa dibatalkan.');
            return;
        }

        try {
            DB::transaction(function () {
                $this->lockRJRow($this->rjNo);

                $hdr = DB::table('sktxn_rjhdrs')->select('rj_status', 'txn_status', 'reg_no')->where('rj_no', $this->rjNo)->first();

                if (!$hdr) {
                    throw new \RuntimeException('Data transaksi tidak ditemukan.');
                }

                DB::table('sktxn_rjcashins')->where('rj_no', $this->rjNo)->delete();

                DB::table('sktxn_rjhdrs')
                    ->where('rj_no', $this->rjNo)
                    ->update([
                        'txn_status' => 'A',
                        'pay_date'   => null,
                        'cb_id'      => null,
                        'rj_diskon'  => 0,
                        'rj_status'  => 'A',
                        'kasir_id'   => null,
                    ]);

                if ($hdr->reg_no) {
                    DB::table('skmst_pasiens')
                        ->where('reg_no', $hdr->reg_no)
                        ->update(['lockstatus' => null]);
                }

                $this->appendAdminLogRJ($this->rjNo, 'Batal Transaksi Pembayaran');
            });

            $this->txnStatus = null;
            $this->rjDiskon = 0;
            $this->cbId = null;
            $this->cbDesc = null;
            $this->bayar = null;
            $this->kembalian = 0;
            $this->isFormLocked = false;

            $this->hitungTotal();
            $this->incrementVersion('kasir-rj');

            $this->dispatch('toast', type: 'success', message: 'Transaksi berhasil dibatalkan.');
            // Parent (administrasi-rj) listen ke event ini & re-broadcast sync-lock ke siblings.
            $this->dispatch('administrasi-rj.updated');
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal membatalkan transaksi: ' . $e->getMessage());
        }
    }

    /* ===============================
     | TRANSFER KE UGD
     =============================== */
    public function transferKeUGD(): void
    {
        Gate::authorize('pintu.emr-rj.administrasi.open'); // tanpa tombol di siklik (klinik tanpa UGD)
        if (!$this->rjNo) {
            $this->dispatch('toast', type: 'error', message: 'Data transaksi tidak ditemukan.');
            return;
        }

        if ($this->isFormLocked) {
            $this->dispatch('toast', type: 'error', message: 'Transaksi sudah selesai, tidak bisa ditransfer.');
            return;
        }

        // Cek RJ masih aktif
        if ($this->checkRJStatus($this->rjNo)) {
            $this->dispatch('toast', type: 'error', message: 'RJ sudah diproses, tidak bisa ditransfer.');
            return;
        }

        // Cek lab pending
        if ($this->checkLabPending($this->rjNo, 'RJ')) {
            $this->dispatch('toast', type: 'error', message: 'Hasil Lab belum selesai, transfer tidak bisa dilakukan.');
            return;
        }

        // Cek sudah pernah transfer
        $sudahTransfer = DB::table('sktxn_ugdbiayaselamadirjs')
            ->where('rj_no', $this->rjNo)
            ->exists();

        if ($sudahTransfer) {
            $this->dispatch('toast', type: 'error', message: 'Transfer ke UGD sudah pernah dilakukan untuk RJ ini.');
            return;
        }

        try {
            DB::transaction(function () {
                // Lock RJ row
                $this->lockRJRow($this->rjNo);

                // Re-check setelah lock
                if ($this->checkRJStatus($this->rjNo)) {
                    throw new \RuntimeException('Data sudah diproses oleh user lain.');
                }

                $rjHdr = DB::table('sktxn_rjhdrs')->where('rj_no', $this->rjNo)->first();
                if (!$rjHdr) {
                    throw new \RuntimeException('Data RJ tidak ditemukan.');
                }

                // Cek lockstatus pasien
                $pasien = DB::table('skmst_pasiens')
                    ->where('reg_no', $rjHdr->reg_no)
                    ->lockForUpdate()
                    ->first();

                if ($pasien->lockstatus && !in_array($pasien->lockstatus, ['RJ', null])) {
                    throw new \RuntimeException("Pasien sedang dalam status {$pasien->lockstatus}, tidak bisa transfer.");
                }

                // Hitung biaya RJ
                $costs = $this->calculateRJCosts($this->rjNo);
                $totalBiayaRJ = array_sum($costs);

                // Generate UGD rj_no
                $ugdRjNo = (int) DB::table('sktxn_ugdhdrs')->max('rj_no') + 1;

                // Insert UGD header (minimal — bisa diedit oleh admin UGD)
                DB::table('sktxn_ugdhdrs')->insert([
                    'rj_no'       => $ugdRjNo,
                    'rj_date'     => $rjHdr->rj_date,
                    'reg_no'      => $rjHdr->reg_no,
                    'klaim_id'    => $rjHdr->klaim_id,
                    'dr_id'       => $rjHdr->dr_id,
                    'shift'       => $rjHdr->shift,
                    'txn_status'  => 'A',
                    'rj_status'   => 'A',
                    'pass_status' => $rjHdr->pass_status ?? 'O',
                    'sl_codefrom' => '02',
                    'cek_lab'     => 0,
                ]);

                // Generate tempadm_no
                $tempadmNo = (int) DB::table('sktxn_ugdtempadmins')->max('tempadm_no') + 1;

                // Insert temp admin biaya RJ
                DB::table('sktxn_ugdtempadmins')->insert([
                    'tempadm_no'   => $tempadmNo,
                    'tempadm_date' => $rjHdr->rj_date,
                    'tempadm_flag' => 'RJ',
                    'tempadm_ref'  => $this->rjNo,
                    'rj_no'        => $ugdRjNo,
                    'rj_admin'     => $costs['rjAdmin'],
                    'poli_price'   => $costs['poliPrice'],
                    'acte_price'   => $costs['actePrice'],
                    'actp_price'   => $costs['actpPrice'],
                    'actd_price'   => $costs['actdPrice'],
                    'obat'         => $costs['obat'],
                    'lab'          => $costs['lab'],
                    'rad'          => $costs['rad'],
                    'other'        => $costs['other'],
                    'rs_admin'     => $costs['rsAdmin'],
                ]);

                // Insert biaya selama di RJ
                DB::table('sktxn_ugdbiayaselamadirjs')->insert([
                    'rj_no'              => $this->rjNo,
                    'rj_no_rsugd'        => $ugdRjNo,
                    'tanggal_rj'         => $rjHdr->rj_date,
                    'total_biayarj'      => $totalBiayaRJ,
                    'keterangan_biayarj' => 'RAWAT JALAN',
                ]);

                // Update RJ status → 'I' (Inap/Rujuk)
                DB::table('sktxn_rjhdrs')
                    ->where('rj_no', $this->rjNo)
                    ->update([
                        'rj_status'  => 'I',
                        'txn_status' => 'I',
                    ]);

                // Update lockstatus pasien → UGD
                DB::table('skmst_pasiens')
                    ->where('reg_no', $rjHdr->reg_no)
                    ->update(['lockstatus' => 'UGD']);
            });

            $this->isFormLocked = true;
            $this->txnStatus = 'I';
            $this->hitungTotal();
            $this->incrementVersion('kasir-rj');

            $this->dispatch('toast', type: 'success', message: 'Transfer biaya RJ ke UGD berhasil.');
            $this->dispatch('administrasi-rj.updated');
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal transfer ke UGD: ' . $e->getMessage());
        }
    }

    /* ===============================
     | BATAL TRANSFER UGD
     =============================== */
    public function batalTransferUGD(): void
    {
        if (!auth()->user()->can('administrasi.batalTransfer')) {
            $this->dispatch('toast', type: 'error', message: 'Anda tidak memiliki akses untuk membatalkan transfer.');
            return;
        }

        if (!$this->rjNo) {
            $this->dispatch('toast', type: 'error', message: 'Data transaksi tidak ditemukan.');
            return;
        }

        // Cari data transfer
        $transfer = DB::table('sktxn_ugdbiayaselamadirjs')
            ->where('rj_no', $this->rjNo)
            ->first();

        if (!$transfer) {
            $this->dispatch('toast', type: 'error', message: 'Tidak ada data transfer untuk RJ ini.');
            return;
        }

        $ugdRjNo = $transfer->rj_no_rsugd;

        // Cek status UGD masih aktif
        $ugdHdr = DB::table('sktxn_ugdhdrs')->where('rj_no', $ugdRjNo)->first();
        if ($ugdHdr && $ugdHdr->rj_status !== 'A') {
            $this->dispatch('toast', type: 'error', message: 'UGD #' . $ugdRjNo . ' sudah diproses (status: ' . $ugdHdr->rj_status . '). Tidak bisa dibatalkan.');
            return;
        }

        // Cek UGD belum ada transaksi (semua komponen biaya + pembayaran)
        $ugdAdaTransaksi =
            DB::table('sktxn_ugdobats')->where('rj_no', $ugdRjNo)->exists()
            || DB::table('sktxn_ugdlabs')->where('rj_no', $ugdRjNo)->exists()
            || DB::table('sktxn_ugdrads')->where('rj_no', $ugdRjNo)->exists()
            || DB::table('sktxn_ugdactemps')->where('rj_no', $ugdRjNo)->exists()
            || DB::table('sktxn_ugdaccdocs')->where('rj_no', $ugdRjNo)->exists()
            || DB::table('sktxn_ugdactparams')->where('rj_no', $ugdRjNo)->exists()
            || DB::table('sktxn_ugdothers')->where('rj_no', $ugdRjNo)->exists()
            || DB::table('sktxn_ugdcashins')->where('rj_no', $ugdRjNo)->exists();

        if ($ugdAdaTransaksi) {
            $this->dispatch('toast', type: 'error', message: 'UGD #' . $ugdRjNo . ' sudah ada transaksi (obat/lab/tindakan/lain-lain/pembayaran). Tidak bisa dibatalkan.');
            return;
        }

        // Cek lab pending di RJ
        if ($this->checkLabPending($this->rjNo, 'RJ')) {
            $this->dispatch('toast', type: 'error', message: 'Hasil Lab RJ belum selesai, batal transfer tidak bisa dilakukan.');
            return;
        }

        try {
            DB::transaction(function () use ($ugdRjNo) {
                $this->lockRJRow($this->rjNo);

                $rjHdr = DB::table('sktxn_rjhdrs')->where('rj_no', $this->rjNo)->first();
                if (!$rjHdr || $rjHdr->rj_status !== 'I') {
                    throw new \RuntimeException('Status RJ bukan Inap/Rujuk, tidak bisa dibatalkan.');
                }

                // Hapus data transfer
                DB::table('sktxn_ugdbiayaselamadirjs')->where('rj_no', $this->rjNo)->delete();
                DB::table('sktxn_ugdtempadmins')->where('tempadm_flag', 'RJ')->where('tempadm_ref', $this->rjNo)->delete();

                // Hapus UGD header yang dibuat saat transfer
                DB::table('sktxn_ugdhdrs')->where('rj_no', $ugdRjNo)->delete();

                // Kembalikan status RJ → 'A'
                DB::table('sktxn_rjhdrs')
                    ->where('rj_no', $this->rjNo)
                    ->update([
                        'rj_status'  => 'A',
                        'txn_status' => 'A',
                    ]);

                // Kembalikan lockstatus pasien → 'RJ'
                DB::table('skmst_pasiens')
                    ->where('reg_no', $rjHdr->reg_no)
                    ->update(['lockstatus' => 'RJ']);
            });

            $this->isFormLocked = false;
            $this->txnStatus = 'A';
            $this->hitungTotal();
            $this->incrementVersion('kasir-rj');

            $this->dispatch('toast', type: 'success', message: 'Batal transfer berhasil. RJ kembali aktif.');
            $this->dispatch('administrasi-rj.updated');
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal batal transfer: ' . $e->getMessage());
        }
    }

    /* ===============================
     | HELPERS
     =============================== */
    private function resetKasir(): void
    {
        $this->reset(['rjNo', 'dataDaftarPoliRJ', 'bayar', 'cbId', 'cbDesc', 'txnStatus']);
        $this->resetVersion();
        $this->isFormLocked = false;
        $this->rjTotal = 0;
        $this->rjDiskon = 0;
        $this->dspTotalAll = 0;
        $this->sudahBayar = 0;
        $this->rjSisa = 0;
        $this->kembalian = 0;
    }
};
?>

<div class="space-y-4" wire:key="{{ $this->renderKey('kasir-rj', [$rjNo ?? 'new']) }}">

    {{-- LOCKED BANNER --}}
    @if ($isFormLocked)
        <div
            class="flex items-center gap-2 px-4 py-2.5 text-sm font-medium text-amber-700 bg-amber-50 border border-amber-200 rounded-xl dark:bg-amber-900/20 dark:border-amber-600 dark:text-amber-300">
            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
            </svg>
            Transaksi sudah lunas — data terkunci, tidak dapat diubah.
        </div>
    @endif

    {{-- RINGKASAN BIAYA --}}
    <div class="p-4 border border-gray-200 rounded-2xl dark:border-gray-700 bg-gray-50 dark:bg-gray-800/40">
        <div class="flex items-stretch gap-3">

            <div
                class="flex-1 px-4 py-3 bg-white border border-gray-200 rounded-xl dark:bg-gray-900 dark:border-gray-700">
                <p class="text-xs text-gray-500 dark:text-gray-400 mb-0.5">Total Tagihan</p>
                <p class="text-base font-bold text-gray-800 dark:text-gray-100">Rp {{ number_format($rjTotal) }}</p>
            </div>

            <div class="flex items-center text-gray-300 dark:text-gray-600">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                </svg>
            </div>

            <div
                class="flex-1 px-4 py-3 border border-amber-200 rounded-xl dark:border-amber-800/40 bg-amber-50 dark:bg-amber-900/10">
                <p class="mb-1 text-xs font-medium text-amber-600 dark:text-amber-400">
                    Diskon @if (!$isFormLocked)
                        <span class="opacity-60">(dapat diubah)</span>
                    @endif
                </p>
                @if (!$isFormLocked)
                    <x-text-input wire:model.live="rjDiskon" type="number" min="0"
                        class="w-full px-0 py-0 text-base font-bold text-amber-700 bg-transparent border-0
                            dark:text-amber-300 focus:ring-0 focus:outline-none
                            [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none
                            [&::-webkit-inner-spin-button]:appearance-none"
                        placeholder="0" x-on:keyup.enter="$dispatch('focus-lov-cb-kasir-rj')" />
                    <x-input-error :messages="$errors->get('rjDiskon')" class="mt-1" />
                @else
                    <p class="text-base font-bold text-amber-700 dark:text-amber-300">Rp {{ number_format($rjDiskon) }}
                    </p>
                @endif
            </div>

            <div class="flex items-center text-gray-300 dark:text-gray-600">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                </svg>
            </div>

            <div
                class="flex-1 px-4 py-3 border border-blue-200 rounded-xl dark:border-blue-800/40 bg-blue-50 dark:bg-blue-900/10">
                <p class="text-xs text-blue-600 dark:text-blue-400 mb-0.5">Setelah Diskon</p>
                <p class="text-base font-bold text-blue-700 dark:text-blue-300">Rp {{ number_format($dspTotalAll) }}</p>
            </div>

            <div class="flex items-center text-gray-300 dark:text-gray-600">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                </svg>
            </div>

            @if ($sudahBayar > 0)
                <div
                    class="flex-1 px-4 py-3 border border-violet-200 rounded-xl dark:border-violet-800/40 bg-violet-50 dark:bg-violet-900/10">
                    <p class="text-xs text-violet-600 dark:text-violet-400 mb-0.5">Sudah Dibayar</p>
                    <p class="text-base font-bold text-violet-700 dark:text-violet-300">Rp
                        {{ number_format($sudahBayar) }}</p>
                </div>
                <div class="flex items-center text-gray-300 dark:text-gray-600">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                    </svg>
                </div>
            @endif

            <div
                class="flex-1 px-4 py-3 border rounded-xl
                {{ $rjSisa > 0
                    ? 'border-rose-200 dark:border-rose-800/40 bg-rose-50 dark:bg-rose-900/10'
                    : 'border-emerald-200 dark:border-emerald-800/40 bg-emerald-50 dark:bg-emerald-900/10' }}">
                <p
                    class="text-xs mb-0.5 {{ $rjSisa > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                    Sisa Tagihan
                </p>
                <p
                    class="text-base font-bold {{ $rjSisa > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-emerald-700 dark:text-emerald-300' }}">
                    Rp {{ number_format($rjSisa) }}
                </p>
            </div>

        </div>
    </div>

    {{-- FORM INPUT PEMBAYARAN --}}
    <div class="p-4 border border-gray-200 rounded-2xl dark:border-gray-700 bg-gray-50 dark:bg-gray-800/40" x-data
        x-on:focus-input-bayar.window="$nextTick(() => $refs.inputBayar?.focus())">

        @if ($isFormLocked)
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <p class="text-sm italic text-gray-400 dark:text-gray-600">Form input dinonaktifkan.</p>
                    @canany(['administrasi.batalTransfer', 'administrasi.batalTransaksi'])
                    <div class="flex gap-2">
                        @if ($txnStatus === 'I')
                            @can('administrasi.batalTransfer')
                            <x-confirm-button variant="warning" :action="'batalTransferUGD()'" title="Batal Transfer UGD"
                                message="Yakin ingin membatalkan transfer ke UGD? Data UGD yang dibuat dari transfer akan dihapus dan RJ kembali aktif. Hanya bisa jika UGD belum ada transaksi (obat/lab/tindakan/lain-lain/pembayaran)."
                                confirmText="Ya, batalkan transfer" cancelText="Batal">
                                Batal Transfer UGD
                            </x-confirm-button>
                            @endcan
                        @else
                            @can('administrasi.batalTransaksi')
                            <x-confirm-button variant="danger" :action="'batalTransaksi()'" title="Batal Transaksi"
                                message="Yakin ingin membatalkan transaksi? Semua data pembayaran akan dihapus."
                                confirmText="Ya, batalkan" cancelText="Batal">
                                Batal Transaksi
                            </x-confirm-button>
                            @endcan
                        @endif
                    </div>
                    @endcanany
                </div>

                {{-- Keterangan status --}}
                @if ($txnStatus === 'I')
                    <div class="flex items-start gap-2 px-3 py-2 text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg dark:bg-amber-900/20 dark:border-amber-700 dark:text-amber-300">
                        <svg class="w-4 h-4 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <div>
                            <p class="font-semibold">Status: Sudah ditransfer ke UGD</p>
                            <p class="mt-1">Biaya RJ telah dipindahkan ke UGD. Jika perlu membatalkan transfer:</p>
                            <ol class="mt-1 ml-4 space-y-0.5 list-decimal">
                                <li>Pastikan di UGD <strong>belum ada transaksi</strong> apapun (obat, lab, tindakan, lain-lain, pembayaran).</li>
                                <li>Pastikan <strong>hasil lab RJ sudah selesai</strong> (tidak ada lab pending).</li>
                                <li>Klik tombol <strong>"Batal Transfer UGD"</strong> di atas, lalu konfirmasi.</li>
                                <li>Status RJ akan kembali aktif dan bisa diproses ulang (bayar atau transfer ulang).</li>
                            </ol>
                        </div>
                    </div>
                @elseif ($txnStatus === 'L')
                    <div class="flex items-start gap-2 px-3 py-2 text-xs text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg dark:bg-emerald-900/20 dark:border-emerald-700 dark:text-emerald-300">
                        <svg class="w-4 h-4 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <div>
                            <p class="font-semibold">Status: Lunas</p>
                            <p class="mt-0.5">Pembayaran sudah selesai. Klik "Batal Transaksi" jika perlu membatalkan pembayaran.</p>
                        </div>
                    </div>
                @elseif ($txnStatus === 'H')
                    <div class="flex items-start gap-2 px-3 py-2 text-xs text-violet-700 bg-violet-50 border border-violet-200 rounded-lg dark:bg-violet-900/20 dark:border-violet-700 dark:text-violet-300">
                        <svg class="w-4 h-4 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <div>
                            <p class="font-semibold">Status: Cicilan (Belum Lunas)</p>
                            <p class="mt-0.5">Masih ada sisa pembayaran. Klik "Batal Transaksi" untuk membatalkan semua pembayaran.</p>
                        </div>
                    </div>
                @endif
            </div>
        @else
            {{-- Panduan penggunaan --}}
            @if ($txnStatus === null || $txnStatus === 'A')
                <div class="flex items-start gap-2 px-3 py-2 mb-3 text-xs text-gray-600 bg-gray-100 border border-gray-200 rounded-lg dark:bg-gray-800 dark:border-gray-700 dark:text-gray-400">
                    <svg class="w-4 h-4 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <div>
                        <p class="font-semibold text-gray-700 dark:text-gray-300">Panduan Kasir RJ:</p>
                        <ul class="mt-1 space-y-0.5 list-disc list-inside">
                            <li><strong>Post Transaksi</strong> — Pilih Akun Kas, isi nominal bayar, lalu klik "Post Transaksi". Bisa cicilan (bayar sebagian) atau lunas (bayar penuh).</li>
                        </ul>
                    </div>
                </div>
            @endif

            <div class="flex items-end gap-3">

                {{-- LOV Akun Kas — tipe="rj" agar hanya tampil kas yang aktif untuk RJ --}}
                <div class="w-80"
                    x-on:focus-lov-cb-kasir-rj.window="$nextTick(() => $el.querySelector('input')?.focus())">
                    <livewire:lov.cara-bayar.lov-cara-bayar target="cb-kasir-rj" label="Cara Bayar" :initialCbId="$cbId"
                        wire:key="lov-cb-kasir-rj-{{ $rjNo }}-{{ $renderVersions['kasir-rj'] ?? 0 }}" />
                    <x-input-error :messages="$errors->get('cbId')" class="mt-1" />
                </div>

                {{-- Input Bayar — debounce 400ms supaya ngetik cepat nggak
                     kepotong AJAX roundtrip Livewire (issue: 25000 → 200). --}}
                <div class="w-52">
                    <x-input-label value="Nominal Bayar (Rp)" class="mb-1" />
                    <x-text-input type="number" wire:model.live.debounce.400ms="bayar"
                        placeholder="0"
                        class="w-full font-mono text-right" min="1" x-ref="inputBayar"
                        x-on:keydown.enter.prevent="$el.blur(); $wire.postTransaksi()" />
                    <x-input-error :messages="$errors->get('bayar')" class="mt-1" />
                </div>

                {{-- Kembalian / Kurang Bayar --}}
                @if ((int) ($bayar ?? 0) >= $rjSisa && $rjSisa > 0)
                    <div
                        class="flex-1 px-4 py-2.5 rounded-xl border border-emerald-200 dark:border-emerald-800/40 bg-emerald-50 dark:bg-emerald-900/10">
                        <p class="text-xs font-medium text-emerald-600 dark:text-emerald-400">Kembalian</p>
                        <p class="text-lg font-bold text-emerald-700 dark:text-emerald-300">Rp
                            {{ number_format($kembalian) }}</p>
                    </div>
                @elseif ((int) ($bayar ?? 0) > 0 && (int) ($bayar ?? 0) < $rjSisa)
                    <div
                        class="flex-1 px-4 py-2.5 rounded-xl border border-amber-200 dark:border-amber-800/40 bg-amber-50 dark:bg-amber-900/10">
                        <p class="text-xs font-medium text-amber-600 dark:text-amber-400">Kurang Bayar</p>
                        <p class="text-lg font-bold text-amber-700 dark:text-amber-300">Rp
                            {{ number_format($rjSisa - (int) ($bayar ?? 0)) }}</p>
                    </div>
                @else
                    <div class="flex-1"></div>
                @endif

                {{-- Tombol Post --}}
                <div class="flex gap-2 pb-0.5">
                    @can('administrasi.posting')
                    <x-primary-button wire:click="postTransaksi" wire:loading.attr="disabled"
                        wire:target="postTransaksi">
                        <span wire:loading.remove wire:target="postTransaksi">Post Transaksi</span>
                        <span wire:loading wire:target="postTransaksi"><x-loading /></span>
                    </x-primary-button>
                    @endcan

                    {{-- "Transfer ke UGD" dihapus — klinik pratama tidak ada UGD --}}
                </div>

            </div>

            {{-- Badge status pembayaran --}}
            @if ((int) ($bayar ?? 0) >= $rjSisa && $rjSisa > 0)
                <div class="flex items-center gap-1.5 mt-3">
                    <svg class="w-4 h-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400">
                        Pembayaran akan diproses sebagai LUNAS
                    </span>
                </div>
            @elseif ((int) ($bayar ?? 0) > 0 && (int) ($bayar ?? 0) < $rjSisa)
                <div class="flex items-center gap-1.5 mt-3">
                    <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span class="text-xs font-semibold text-amber-600 dark:text-amber-400">
                        Pembayaran akan diproses sebagai CICILAN — sisa Rp
                        {{ number_format($rjSisa - (int) ($bayar ?? 0)) }}
                    </span>
                </div>
            @endif
        @endif

    </div>

    {{-- TABEL RIWAYAT PEMBAYARAN --}}
    <div class="overflow-hidden bg-white border border-gray-200 rounded-2xl dark:border-gray-700 dark:bg-gray-900">

        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-200 dark:border-gray-700">
            <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300">Riwayat Pembayaran</h3>
            @php $cashins = DB::table('sktxn_rjcashins')->where('rj_no', $rjNo)->orderBy('rjc_date')->get(); @endphp
            <x-badge variant="gray">{{ $cashins->count() }} transaksi</x-badge>
        </div>

        <div class="overflow-x-auto">
            <table class="ds-table">
                <thead
                    class="text-xs font-semibold text-gray-500 uppercase dark:text-gray-400 bg-gray-50 dark:bg-gray-800/50">
                    <tr>
                        <th>Tanggal</th>
                        <th>Akun Kas</th>
                        <th>Keterangan</th>
                        <th class="text-right">Nominal</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($cashins as $cash)
                        <tr wire:key="cashin-rj-{{ $cash->rjc_dtl ?? $loop->index }}" class="transition hover:bg-gray-50 dark:hover:bg-gray-800/40">
                            <td class="text-muted dark:text-gray-400 whitespace-nowrap">
                                {{ Carbon::parse($cash->rjc_date)->format('d/m/Y') }}
                            </td>
                            <td class="ds-td-meta whitespace-nowrap">
                                {{ $cash->cb_id ?? '—' }}
                            </td>
                            <td>{{ $cash->rjc_desc }}</td>
                            <td
                                class="px-4 py-3 font-semibold text-right text-gray-800 dark:text-gray-200 whitespace-nowrap">
                                Rp {{ number_format($cash->rjc_nominal) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4"
                                class="px-4 py-10 text-sm text-center text-gray-400 dark:text-gray-600">
                                <svg class="w-8 h-8 mx-auto mb-2 opacity-40" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                                </svg>
                                Belum ada riwayat pembayaran
                            </td>
                        </tr>
                    @endforelse
                </tbody>

                @if ($cashins->isNotEmpty())
                    <tfoot class="border-t border-gray-200 bg-gray-50 dark:bg-gray-800/50 dark:border-gray-700">
                        <tr>
                            <td colspan="3"
                                class="px-4 py-3 text-sm font-semibold text-gray-600 dark:text-gray-400">
                                Total Dibayar
                            </td>
                            <td class="ds-td-strong text-right text-brand-green dark:text-brand-lime">
                                Rp {{ number_format($cashins->sum('rjc_nominal')) }}
                            </td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>

</div>
