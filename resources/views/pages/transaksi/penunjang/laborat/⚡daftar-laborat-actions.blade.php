<?php

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Services\SatuSehat\AntreanSatuSehat;
use App\Services\SatuSehat\Kirim\Rj\LabRj;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;
use App\Http\Traits\Txn\Rj\EmrRJTrait;

new class extends Component {
    use WithRenderVersioningTrait, EmrRJTrait;

    public array $renderVersions = [];
    protected array $renderAreas = ['lab-actions-modal'];

    /* =======================
     | State
     * ======================= */
    #[Locked] // kunci record yang di-UPDATE (status, kesimpulan, batal)
    public string $checkupNo = '';
    public string $activeTab = 'PemeriksaanLab'; // PemeriksaanLab | PemeriksaanLuar | Obat
    #[Locked] // diisi server; status di dalamnya menentukan aksi yang boleh
    public array $headerData = [];

    /** Alasan tombol batal dimatikan (kunjungan induk sudah lunas/batal) — '' = boleh. Guard sesungguhnya tetap di method batal. */
    #[Locked]
    public string $indukTerkunciAlasan = '';

    // -- Tab Badge Counts --
    public int $countDtl = 0;
    public int $countOutDtl = 0;
    public int $countObat = 0;

    // -- Ringkasan Biaya --
    public int $sumPemeriksaan = 0;
    public int $sumPemeriksaanLuar = 0;
    public int $sumObat = 0;
    public int $sumTotal = 0;

    // -- Sub-Tab Menu --
    public array $EmrMenuLab = [
        ['ermMenuId' => 'PemeriksaanLab', 'ermMenuName' => 'Pemeriksaan Laboratorium'],
        ['ermMenuId' => 'PemeriksaanLuar', 'ermMenuName' => 'Pemeriksaan Luar'],
        ['ermMenuId' => 'Obat', 'ermMenuName' => 'Obat dan Bahan'],
    ];

    /* =======================
     | Mount
     * ======================= */
    public function mount(): void
    {
        $this->registerAreas($this->renderAreas);
    }

    /* =======================
     | Open from parent
     * ======================= */
    #[On('lab-actions.open')]
    public function openActions(string $checkupNo): void
    {
        // Membuka = hak Lihat halaman (dijaga middleware akses.halaman); tombol tulis dijaga per aksi.
        // Cek emp_id user
        if (empty(auth()->user()->kasir_id)) {
            $this->dispatch('toast', type: 'warning', message: 'EMP ID belum diisi di profil user Anda. Data pemeriksa tidak bisa otomatis terisi. Hubungi administrator.');
        }

        $this->checkupNo = $checkupNo;
        $this->activeTab = 'PemeriksaanLab';

        $this->loadHeader();
        $this->loadCounts();
        $this->loadSums();

        $this->incrementVersion('lab-actions-modal');
        $this->dispatch('open-modal', name: 'lab-actions');
    }

    /* =======================
     | Close
     * ======================= */
    public function closeActions(): void
    {
        $this->dispatch('close-modal', name: 'lab-actions');
        $this->reset(['checkupNo', 'headerData', 'countDtl', 'countOutDtl', 'countObat']);
    }

    /* =======================
     | LOAD HEADER
     * ======================= */
    private function loadHeader(): void
    {
        $header = DB::table('sktxn_checkuphdrs as a')
            ->join('skmst_pasiens as c', 'a.reg_no', '=', 'c.reg_no')
            ->leftJoin('skmst_doctors as f', 'a.dr_id', '=', 'f.dr_id')
            ->select(
                'a.checkup_no',
                DB::raw("to_char(a.checkup_date,'dd/mm/yyyy hh24:mi:ss') as checkup_date"),
                'a.reg_no',
                'c.reg_name',
                'c.sex',
                DB::raw("to_char(c.birth_date,'dd/mm/yyyy') as birth_date"),
                'c.address',
                'a.dr_id',
                'f.dr_name',
                'a.kasir_id',
                'a.checkup_status',
                'a.status_rjri',
                'a.ref_no',
                'a.checkup_kesimpulan',
            )
            ->where('a.checkup_no', $this->checkupNo)
            ->first();

        $this->headerData = $header ? (array) $header : [];
        $this->indukTerkunciAlasan = $this->alasanIndukTerkunci(
            strtoupper($this->headerData['status_rjri'] ?? ''),
            $this->headerData['ref_no'] ?? null
        );
    }

    /* =======================
     | KUNJUNGAN INDUK TERKUNCI (pola sirus evaluasiIndukTerkunci) — biaya lab tak boleh ditarik/ditambah
     | lagi bila kunjungan RJ sudah lunas (L), dibatalkan (F), atau ditransfer (I). Dipakai tombol (UX)
     | DAN method batal (guard).
     * ======================= */
    private function alasanIndukTerkunci(string $statusRjri, $refNo): string
    {
        if ($statusRjri !== 'RJ' || empty($refNo)) {
            return '';
        }

        return match (DB::table('sktxn_rjhdrs')->where('rj_no', $refNo)->value('rj_status')) {
            'L' => 'Tidak bisa dibatalkan — kunjungan RJ sudah dibayar. Batalkan dulu pembayarannya di kasir.',
            'F' => 'Tidak bisa dibatalkan — kunjungan RJ sudah dibatalkan.',
            'I' => 'Tidak bisa dibatalkan — kunjungan RJ ditransfer ke rawat inap.',
            default => '',
        };
    }

    /* =======================
     | JEJAK AUDIT ke Log Aktivitas kunjungan induk (pola sirus logKeParent). Panggil DI DALAM transaksi.
     | Kategori MR (aksi layanan penunjang). Diam bila bukan RJ / induk tak diketahui.
     * ======================= */
    private function logKeParent(string $statusRjri, $refNo, string $keterangan): void
    {
        if ($statusRjri !== 'RJ' || empty($refNo)) {
            return;
        }

        $this->lockRJRow((int) $refNo);
        $this->appendAdminLogRJ((int) $refNo, $keterangan, 'MR');
    }

    /* =======================
     | LOAD COUNTS (tab badges)
     * ======================= */
    private function loadCounts(): void
    {
        if (empty($this->checkupNo)) {
            return;
        }

        $this->countDtl = (int) DB::table('sktxn_checkupdtls')
            ->where('checkup_no', $this->checkupNo)
            ->count();

        $this->countOutDtl = (int) DB::table('sktxn_checkupoutdtls')
            ->where('checkup_no', $this->checkupNo)
            ->count();

        $this->countObat = (int) DB::table('sktxn_checkupobats')
            ->where('checkup_no', $this->checkupNo)
            ->count();
    }

    /* =======================
     | LOAD SUMS (ringkasan biaya)
     * ======================= */
    private function loadSums(): void
    {
        if (empty($this->checkupNo)) {
            return;
        }

        // Total pemeriksaan lab (price dari SKTXN_CHECKUPDTLS)
        $this->sumPemeriksaan = (int) DB::table('sktxn_checkupdtls')
            ->where('checkup_no', $this->checkupNo)
            ->sum('price');

        // Total pemeriksaan luar (labout_price dari SKTXN_CHECKUPOUTDTLS)
        $this->sumPemeriksaanLuar = (int) DB::table('sktxn_checkupoutdtls')
            ->where('checkup_no', $this->checkupNo)
            ->sum('labout_price');

        // Total obat/bahan (qty * price dari SKTXN_CHECKUPOBATS)
        $this->sumObat = (int) DB::table('sktxn_checkupobats')
            ->where('checkup_no', $this->checkupNo)
            ->selectRaw('NVL(SUM(NVL(price, 0) * NVL(qty, 0)), 0) as total')
            ->value('total');

        $this->sumTotal = $this->sumPemeriksaan + $this->sumPemeriksaanLuar + $this->sumObat;
    }

    /* =======================
     | Listener: refresh counts on child tab update
     * ======================= */
    #[On('lab-tab.updated')]
    public function onLabTabUpdated(): void
    {
        $this->loadCounts();
        $this->loadSums();
    }

    /* =======================
     | UPDATE STATUS CHECKUP
     * ======================= */
    /** Nama item yang hasilnya masih kosong — untuk dialog konfirmasi Simpan Hasil Laboratorium. */
    public array $itemHasilKosong = [];

    /** rj_no pemilik paket lab: ref_no, atau baris tagihan sktxn_rjlabs (record lama ref_no-nya kosong). '' = bukan RJ. */
    private function noKunjunganRj(): string
    {
        if (strtoupper((string) ($this->headerData['status_rjri'] ?? '')) !== 'RJ') {
            return '';
        }

        return trim((string) ($this->headerData['ref_no'] ?? ''))
            ?: trim((string) DB::table('sktxn_rjlabs')->where('checkup_no', $this->checkupNo)->value('rj_no'));
    }

    /**
     * Item hasil yang wajib dicek saat Simpan Hasil: bukan baris judul paket (punya anak), bukan sub-judul
     * berbintang ("*SEDIMEN"), dan tidak disembunyikan dari hasil. Mengembalikan [total, daftar nama yang kosong].
     *
     * @return array{0: int, 1: list<string>}
     */
    private function periksaHasilKosong(): array
    {
        $itemList = DB::table('sktxn_checkupdtls as d')
            ->join('skmst_clabitems as b', 'b.clabitem_id', '=', 'd.clabitem_id')
            ->where('d.checkup_no', $this->checkupNo)
            ->whereRaw("NVL(b.hidden_status, 'N') NOT IN ('Y', '1')")
            ->whereRaw('NOT EXISTS (SELECT 1 FROM skmst_clabitems c WHERE c.clabitem_group = d.clabitem_id)')
            ->whereRaw("SUBSTR(TRIM(b.clabitem_desc), 1, 1) <> '*'")
            ->orderBy('d.checkup_dtl')
            ->get(['b.clabitem_desc', 'd.lab_result']);

        $kosong = $itemList
            ->filter(fn($row) => trim((string) ($row->lab_result ?? '')) === '')
            ->map(fn($row) => ltrim(trim((string) $row->clabitem_desc), '- '))
            ->values()
            ->all();

        return [$itemList->count(), $kosong];
    }

    public function tutupKonfirmasiHasilKosong(): void
    {
        $this->itemHasilKosong = [];
        $this->dispatch('close-modal', name: 'konfirmasi-hasil-kosong');
    }

    /** $tetapSimpan = true dari dialog konfirmasi "sebagian hasil kosong". */
    #[Authorize('transaksi.penunjang.laborat.ubah')]
    public function updateCheckupStatus(string $status, bool $tetapSimpan = false): void
    {

        $currentStatus = $this->headerData['checkup_status'] ?? '';

        // -- Proses Administrasi (P -> C) --
        if ($status === 'C') {
            if ($currentStatus === 'F') {
                $this->dispatch('toast', type: 'error', message: 'Data pasien sudah dibatalkan, tidak dapat melanjutkan.');
                return;
            }

            if ($currentStatus !== 'P') {
                $this->dispatch('toast', type: 'error', message: 'Data pasien sudah tersimpan.');
                return;
            }

            try {
                DB::transaction(function () {
                    $hdr = DB::table('sktxn_checkuphdrs')
                        ->where('checkup_no', $this->checkupNo)
                        ->lockForUpdate()
                        ->first();

                    if (!$hdr || $hdr->checkup_status !== 'P') {
                        throw new \RuntimeException('Status sudah berubah, silakan refresh.');
                    }

                    $statusRjri = strtoupper($hdr->status_rjri ?? '');
                    $refNo = $hdr->ref_no;

                    // Hitung total biaya lab (pemeriksaan + luar + obat)
                    $totalCheckup = (int) DB::table('sktxn_checkupdtls')
                        ->where('checkup_no', $this->checkupNo)
                        ->sum('price');

                    $totalCheckupOut = (int) DB::table('sktxn_checkupoutdtls')
                        ->where('checkup_no', $this->checkupNo)
                        ->sum('labout_price');

                    $totalBahanAlat = (int) DB::table('sktxn_checkupobats')
                        ->where('checkup_no', $this->checkupNo)
                        ->selectRaw('NVL(SUM(NVL(price, 0) * NVL(qty, 0)), 0) as total')
                        ->value('total');

                    $totalLabPrice = $totalCheckup + $totalCheckupOut + $totalBahanAlat;

                    // Keterangan yang dibaca petugas Administrasi/Kasir & kwitansi: nomor lab + nama pemeriksaan
                    // (dulu "CHECKUP PERTANGGAL <tgl mentah> /NO CHECKUP <no>"). Kolom VARCHAR2(100), charset
                    // Latin-1 → dipotong ASCII "...".
                    $namaPemeriksaan = DB::table('sktxn_checkupdtls as d')
                        ->join('skmst_clabitems as i', 'i.clabitem_id', '=', 'd.clabitem_id')
                        ->where('d.checkup_no', $this->checkupNo)
                        ->orderBy('d.checkup_dtl')
                        ->pluck('i.clabitem_desc')
                        ->map(fn ($nama) => trim((string) $nama))
                        ->filter()
                        ->implode(', ');
                    if ($totalCheckupOut > 0) {
                        $namaPemeriksaan .= ($namaPemeriksaan !== '' ? ', ' : '') . 'PEMERIKSAAN LUAR';
                    }
                    $labDesc = 'LAB ' . $this->checkupNo . ($namaPemeriksaan !== '' ? ': ' . $namaPemeriksaan : '');
                    if (strlen($labDesc) > 100) {
                        $labDesc = substr($labDesc, 0, 97) . '...';
                    }

                    // Insert biaya lab ke RJ (klinik pratama hanya RJ; cabang UGD/RI warisan sirus dihapus — tabelnya tak ada)
                    if ($statusRjri === 'RJ' && $refNo) {
                        $dtlNo = DB::scalar('SELECT NVL(MAX(lab_dtl) + 1, 1) FROM sktxn_rjlabs');
                        DB::table('sktxn_rjlabs')->insert([
                            'lab_desc' => $labDesc,
                            'lab_dtl' => $dtlNo,
                            'lab_price' => $totalLabPrice,
                            'rj_no' => $refNo,
                            'checkup_no' => $this->checkupNo,
                        ]);
                    }

                    // Update header: status, kasir_id, waktu_masuk
                    // (siklik: kolom di SKTXN_CHECKUPHDRS = kasir_id, bukan emp_id;
                    //  USERS.emp_id user di-mapping ke SKMST_KASIRS.kasir_id)
                    $updateData = ['checkup_status' => 'C'];

                    if (empty($hdr->kasir_id)) {
                        $authEmpId = auth()->user()->kasir_id ?? null;
                        if (!$authEmpId) {
                            throw new \RuntimeException('EMP ID belum diisi di profil user Anda. Hubungi administrator.');
                        }
                        $updateData['kasir_id'] = $authEmpId;
                    }

                    if (empty($hdr->waktu_masuk_pelayanan)) {
                        $updateData['waktu_masuk_pelayanan'] = DB::raw('SYSDATE');
                    }

                    DB::table('sktxn_checkuphdrs')
                        ->where('checkup_no', $this->checkupNo)
                        ->update($updateData);

                    $this->logKeParent($statusRjri, $refNo, 'Lab ' . $this->checkupNo . ' diproses administrasi — biaya Rp '
                        . number_format($totalLabPrice, 0, ',', '.') . ' masuk tagihan');
                });

                $this->loadHeader();
                $this->loadCounts();
                $this->loadSums();
                $this->dispatch('refresh-after-lab.saved');
                $regName = $this->headerData['reg_name'] ?? '';
                $this->dispatch('toast', type: 'success', message: "Administrasi lab {$regName} diproses — biaya masuk ke tagihan. Silakan isi hasil.");
            } catch (\RuntimeException $e) {
                $this->dispatch('toast', type: 'error', message: $e->getMessage());
            } catch (\Exception $e) {
                $this->dispatch('toast', type: 'error', message: 'Gagal memproses: ' . $e->getMessage());
            }

            return;
        }

        // -- Selesai Hasil Lab (C -> H) --
        if ($status === 'H') {
            if ($currentStatus === 'H') {
                $this->dispatch('toast', type: 'error', message: 'Hasil LAB sudah tersimpan.');
                return;
            }

            if ($currentStatus !== 'C') {
                $this->dispatch('toast', type: 'error', message: 'Status harus Proses sebelum bisa diselesaikan.');
                return;
            }

            // Validasi kasir_id harus terisi
            $empId = DB::table('sktxn_checkuphdrs')
                ->where('checkup_no', $this->checkupNo)
                ->value('kasir_id');

            if (empty($empId)) {
                $this->dispatch('toast', type: 'error', message: 'Kolom pemeriksa masih kosong. Pastikan EMP ID sudah diisi di profil user, lalu proses ulang pemeriksaan.');
                return;
            }

            // Hasil kosong: semua kosong → ditolak; sebagian kosong → konfirmasi dulu (parameter paket seperti
            // LED/P-LCC memang sering tidak dikerjakan, jadi tidak diwajibkan).
            [$jumlahItem, $kosong] = $this->periksaHasilKosong();
            if ($jumlahItem > 0 && count($kosong) === $jumlahItem) {
                $this->dispatch('toast', type: 'error', message: 'Belum ada hasil yang diisi. Isi hasil pemeriksaan dulu sebelum Simpan Hasil Laboratorium.');
                return;
            }
            if ($kosong !== [] && !$tetapSimpan) {
                $this->itemHasilKosong = $kosong;
                $this->dispatch('open-modal', name: 'konfirmasi-hasil-kosong');
                return;
            }
            $this->itemHasilKosong = [];
            $this->dispatch('close-modal', name: 'konfirmasi-hasil-kosong');

            try {
                DB::transaction(function () {
                    $hdr = DB::table('sktxn_checkuphdrs')
                        ->where('checkup_no', $this->checkupNo)
                        ->lockForUpdate()
                        ->first();

                    if (!$hdr || $hdr->checkup_status !== 'C') {
                        throw new \RuntimeException('Status sudah berubah, silakan refresh.');
                    }

                    $updateData = ['checkup_status' => 'H'];

                    // Set waktu_masuk_pelayanan dari checkup_date jika belum ada
                    if (empty($hdr->waktu_masuk_pelayanan)) {
                        $updateData['waktu_masuk_pelayanan'] = DB::raw(
                            "TO_DATE(TO_CHAR(checkup_date,'dd/mm/yyyy hh24:mi:ss'),'dd/mm/yyyy hh24:mi:ss')"
                        );
                    }

                    // Set waktu_selesai_pelayanan
                    if (empty($hdr->waktu_selesai_pelayanan)) {
                        $updateData['waktu_selesai_pelayanan'] = DB::raw('SYSDATE');
                    }

                    DB::table('sktxn_checkuphdrs')
                        ->where('checkup_no', $this->checkupNo)
                        ->update($updateData);

                    $this->logKeParent(strtoupper($hdr->status_rjri ?? ''), $hdr->ref_no, 'Hasil lab ' . $this->checkupNo . ' disimpan (selesai)');
                });

                $this->loadHeader();
                $this->dispatch('refresh-after-lab.saved');
                $this->dispatch('toast', type: 'success', message: 'Proses hasil LAB sudah tersimpan.');

                // SATUSEHAT otomatis: hasil lab selesai → kirim paket lab kunjungannya.
                if ($this->noKunjunganRj() !== '' && !AntreanSatuSehat::jadwalkanPemicuRj($this->noKunjunganRj(), 'hasil-lab')) {
                    $this->dispatch('toast', type: 'warning', message: AntreanSatuSehat::PESAN_TAK_MASUK_ANTREAN, title: 'SATUSEHAT');
                }
            } catch (\RuntimeException $e) {
                $this->dispatch('toast', type: 'error', message: $e->getMessage());
            } catch (\Exception $e) {
                $this->dispatch('toast', type: 'error', message: 'Gagal menyimpan: ' . $e->getMessage());
            }

            return;
        }
    }

    /* =======================
     | SAVE KESIMPULAN
     * ======================= */
    #[Authorize('transaksi.penunjang.laborat.ubah')]
    public function saveKesimpulan(string $value): void
    {

        DB::table('sktxn_checkuphdrs')
            ->where('checkup_no', $this->checkupNo)
            ->update(['checkup_kesimpulan' => $value]);

        $this->headerData['checkup_kesimpulan'] = $value;
        $this->dispatch('toast', type: 'success', message: 'Kesimpulan berhasil disimpan.');
    }

    /* =======================
     | BATALKAN TRANSAKSI (H/C -> P, biaya ditarik dari tagihan)
     * ======================= */
    #[Authorize('transaksi.penunjang.laborat.batal')]
    public function batalkanTransaksi(): void
    {

        $currentStatus = $this->headerData['checkup_status'] ?? '';

        // Sudah dibatalkan
        if ($currentStatus === 'F') {
            $this->dispatch('toast', type: 'error', message: 'Transaksi sudah dibatalkan.');
            return;
        }

        // Hanya bisa batal dari H atau C
        if (!in_array($currentStatus, ['H', 'C'])) {
            $this->dispatch('toast', type: 'error', message: 'Transaksi tidak bisa dibatalkan dari status ini.');
            return;
        }

        try {
            DB::transaction(function () {
                $hdr = DB::table('sktxn_checkuphdrs')
                    ->where('checkup_no', $this->checkupNo)
                    ->lockForUpdate()
                    ->first();

                if (!$hdr) {
                    throw new \RuntimeException('Data tidak ditemukan.');
                }

                if ($hdr->checkup_status === 'F') {
                    throw new \RuntimeException('Transaksi sudah dibatalkan.');
                }

                $statusRjri = strtoupper($hdr->status_rjri ?? '');
                $refNo = $hdr->ref_no;

                // Kunjungan induk sudah lunas/batal/transfer → biaya lab tak boleh ditarik lagi.
                $alasan = $this->alasanIndukTerkunci($statusRjri, $refNo);
                if ($alasan !== '') {
                    throw new \RuntimeException($alasan);
                }
                if ($statusRjri === 'RJ' && $refNo) {
                    // Hapus biaya lab dari RJ
                    DB::table('sktxn_rjlabs')->where('checkup_no', $this->checkupNo)->delete();
                }

                // Reset status lab ke P, hapus waktu pelayanan
                DB::table('sktxn_checkuphdrs')
                    ->where('checkup_no', $this->checkupNo)
                    ->update([
                        'checkup_status' => 'P',
                        'waktu_masuk_pelayanan' => null,
                        'waktu_selesai_pelayanan' => null,
                    ]);

                $this->logKeParent($statusRjri, $refNo, 'Lab ' . $this->checkupNo . ' dibatalkan dari status '
                    . ($hdr->checkup_status === 'H' ? 'Selesai' : 'Proses') . ' — biaya ditarik dari tagihan, kembali ke Terdaftar');
            });

            $this->loadHeader();
            $this->loadCounts();
            $this->loadSums();
            $this->dispatch('refresh-after-lab.saved');
            $this->dispatch('toast', type: 'success', message: 'Transaksi berhasil dibatalkan.');
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal membatalkan: ' . $e->getMessage());
        }
    }

    /* =======================
     | BATALKAN PENDAFTARAN (P -> F) — port sirus batalkanPendaftaran. Untuk order salah/dobel: di status
     | Terdaftar belum ada biaya lab di tagihan, jadi cukup tandai F. Order F tak lagi mengunci kasir
     | (checkLabPending hanya membaca P) dan disembunyikan dari rekam medis.
     * ======================= */
    #[Authorize('transaksi.penunjang.laborat.batal')]
    public function batalkanPendaftaran(): void
    {
        if (($this->headerData['checkup_status'] ?? '') !== 'P') {
            $this->dispatch('toast', type: 'error', message: 'Hanya order berstatus Terdaftar yang bisa dibatalkan di sini.');
            return;
        }

        try {
            DB::transaction(function () {
                $hdr = DB::table('sktxn_checkuphdrs')->where('checkup_no', $this->checkupNo)->lockForUpdate()->first();

                if (!$hdr) {
                    throw new \RuntimeException('Data tidak ditemukan.');
                }
                if ($hdr->checkup_status !== 'P') {
                    throw new \RuntimeException('Status sudah berubah, silakan refresh.');
                }

                $statusRjri = strtoupper($hdr->status_rjri ?? '');
                $alasan = $this->alasanIndukTerkunci($statusRjri, $hdr->ref_no);
                if ($alasan !== '') {
                    throw new \RuntimeException($alasan);
                }

                DB::table('sktxn_checkuphdrs')->where('checkup_no', $this->checkupNo)->update(['checkup_status' => 'F']);

                $this->logKeParent($statusRjri, $hdr->ref_no, 'Order lab ' . $this->checkupNo . ' dibatalkan (Terdaftar → Batal)');
            });

            $this->loadHeader();
            $this->dispatch('refresh-after-lab.saved');
            $this->dispatch('toast', type: 'success', message: 'Order lab ' . $this->checkupNo . ' dibatalkan.');

            // SATUSEHAT: paket ini pernah terkirim (dibuka lagi lalu dibatalkan) → laporannya dicabut lewat antrean.
            $noKunjunganRj = $this->noKunjunganRj();
            if ($noKunjunganRj !== ''
                && (app(LabRj::class)->statusPaketList([$this->checkupNo], $noKunjunganRj)[trim((string) $this->checkupNo)]['kode'] ?? '') === 'perluBatal'
                && !AntreanSatuSehat::jadwalkanPemicuRj($noKunjunganRj, 'hasil-lab')) {
                $this->dispatch('toast', type: 'warning', message: AntreanSatuSehat::PESAN_TAK_MASUK_ANTREAN, title: 'SATUSEHAT');
            }
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal membatalkan: ' . $e->getMessage());
        }
    }

    /* =======================
     | CETAK HASIL LABORATORIUM
     * ======================= */
    #[Authorize('lab.cetak')]
    public function cetakHasilLab(): mixed
    {

        if (empty($this->checkupNo)) {
            return null;
        }

        $header = collect(
            DB::select("
                SELECT DISTINCT a.kasir_id, a.checkup_no,
                       to_char(checkup_date,'dd/mm/yyyy hh24:mi:ss') AS checkup_date,
                       a.reg_no, reg_name, a.dr_id, dr_name,
                       sex, birth_date, c.address, kasir_name,
                       waktu_selesai_pelayanan, checkup_kesimpulan
                FROM sktxn_checkuphdrs a
                JOIN skmst_pasiens c ON a.reg_no = c.reg_no
                JOIN skmst_doctors f ON a.dr_id = f.dr_id
                LEFT JOIN skmst_kasirs g ON a.kasir_id = g.kasir_id
                WHERE a.checkup_no = :cno
            ", ['cno' => $this->checkupNo]),
        )->first();

        if (!$header) {
            $this->dispatch('toast', type: 'error', message: 'Data pemeriksaan tidak ditemukan.');
            return null;
        }

        $txn = DB::select("
            SELECT b.clabitem_id, clabitem_desc, clab_desc, app_seq, item_seq,
                   lab_result, unit_desc, unit_convert, item_code,
                   normal_f, normal_m, high_limit_m, high_limit_f,
                   low_limit_m, low_limit_f, lowhigh_status, lab_result_status,
                   sex, a.dr_id, dr_name, a.kasir_id, kasir_name
            FROM sktxn_checkuphdrs a
            JOIN sktxn_checkupdtls b ON a.checkup_no = b.checkup_no
            JOIN skmst_pasiens c ON a.reg_no = c.reg_no
            JOIN skmst_clabitems d ON b.clabitem_id = d.clabitem_id
            JOIN skmst_clabs e ON d.clab_id = e.clab_id
            JOIN skmst_doctors f ON a.dr_id = f.dr_id
            LEFT JOIN skmst_kasirs g ON a.kasir_id = g.kasir_id
            WHERE a.checkup_no = :cno
              AND nvl(hidden_status,'N') = 'N'
            ORDER BY app_seq, item_seq, clabitem_desc
        ", ['cno' => $this->checkupNo]);

        $txnLuar = DB::select("
            SELECT ('  ' || labout_desc) AS labout_desc, labout_result, labout_normal
            FROM sktxn_checkuphdrs a
            JOIN sktxn_checkupoutdtls b ON a.checkup_no = b.checkup_no
            WHERE a.checkup_no = :cno
            ORDER BY labout_dtl, labout_desc
        ", ['cno' => $this->checkupNo]);

        $pdf = Pdf::loadView(
            'pages.components.rekam-medis.penunjang.laboratorium-display.laboratorium-display-print',
            compact('header', 'txn', 'txnLuar')
        )->setPaper('a4', 'portrait');

        return response()->streamDownload(
            fn() => print $pdf->output(),
            'hasil-laboratorium-' . $this->checkupNo . '.pdf'
        );
    }

};
?>

<div>
    {{-- Modal Lab Actions --}}
    <x-modal name="lab-actions" size="full" height="full" focusable>
        <div class="flex flex-col h-full"
            wire:key="{{ $this->renderKey('lab-actions-modal', [$checkupNo ?: 'empty']) }}">

            {{-- MODAL HEADER --}}
            <div class="relative px-6 py-4 border-b border-gray-200 dark:border-gray-700">
                <div class="absolute inset-0 opacity-[0.05]"
                    style="background-image: radial-gradient(currentColor 1px, transparent 1px); background-size: 14px 14px;">
                </div>
                <div class="relative flex items-center justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <div
                            class="flex items-center justify-center w-10 h-10 rounded-xl bg-brand-green/10 dark:bg-brand-green/15">
                            <svg class="w-5 h-5 text-brand-green dark:text-brand-lime" fill="none"
                                stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                            </svg>
                        </div>
                        <div>
                            <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                                Transaksi Laboratorium
                            </h2>
                            <p class="text-xs text-gray-500">No. Checkup:
                                <span class="font-mono font-medium">{{ $checkupNo }}</span>
                            </p>
                        </div>
                    </div>

                    {{-- TENGAH: Ringkasan Biaya --}}
                    <div
                        class="flex-1 p-2 border border-gray-200 rounded-2xl dark:border-gray-700 bg-gray-50 dark:bg-gray-800/40">
                        <div class="flex items-center gap-3">

                            {{-- Grid biaya --}}
                            <div class="grid flex-1 grid-cols-3 gap-1.5">
                                @foreach ([
                                    ['label' => 'Pemeriksaan', 'value' => $sumPemeriksaan],
                                    ['label' => 'Pemeriksaan Luar', 'value' => $sumPemeriksaanLuar],
                                    ['label' => 'Obat dan Bahan', 'value' => $sumObat],
                                ] as $item)
                                    <div
                                        class="px-2.5 py-1.5 bg-white border border-gray-200 rounded-xl dark:bg-gray-900 dark:border-gray-700">
                                        <p class="text-xs text-gray-500 dark:text-gray-400 mb-0.5 truncate">
                                            {{ $item['label'] }}</p>
                                        <p class="text-sm font-semibold text-gray-800 dark:text-gray-200 tabular-nums">
                                            Rp {{ number_format($item['value'], 0, ',', '.') }}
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
                                    Rp {{ number_format($sumTotal, 0, ',', '.') }}
                                </p>
                            </div>
                        </div>
                    </div>

                    {{-- STATUS BADGE + CLOSE --}}
                    <div class="flex items-center gap-3 flex-shrink-0">
                        @if (!empty($headerData))
                            @php
                                $st = $headerData['checkup_status'] ?? '';
                                $stText = match($st) {
                                    'H' => 'Selesai',
                                    'C' => 'Proses',
                                    'P' => 'Terdaftar',
                                    'F' => 'Dibatalkan',
                                    default => '-',
                                };
                                $stVariant = match($st) {
                                    'H' => 'success',
                                    'C' => 'warning',
                                    'F' => 'danger',
                                    default => 'gray',
                                };
                            @endphp
                            <x-badge :variant="$stVariant">{{ $stText }}</x-badge>
                        @endif

                        <x-icon-button color="gray" type="button" wire:click="closeActions">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 20 20"
                                fill="currentColor">
                                <path fill-rule="evenodd"
                                    d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                                    clip-rule="evenodd" />
                            </svg>
                        </x-icon-button>
                    </div>
                </div>
            </div>

            {{-- BODY --}}
            <div class="flex-1 px-4 py-4 overflow-y-auto bg-gray-50/70 dark:bg-gray-950/20">
                <div class="max-w-full mx-auto space-y-4">

                    <div class="grid grid-cols-1 gap-3">

                        {{-- Display Pasien --}}
                        <div>
                            <livewire:pages::transaksi.penunjang.laborat.display-pasien-laborat.display-pasien-laborat
                                :checkupNo="$checkupNo" :statusCheckup="$headerData['checkup_status'] ?? null"
                                wire:key="display-pasien-laborat-{{ $checkupNo }}" />
                        </div>

                        {{-- SUB-TAB --}}
                        <div x-data="{ tab: @entangle('activeTab') }"
                            class="overflow-hidden bg-white border border-gray-200 rounded-2xl dark:border-gray-700 dark:bg-gray-900">

                            <div class="flex flex-wrap p-2 border-b border-gray-200 dark:border-gray-700">
                                @foreach ($EmrMenuLab as $menu)
                                    <button type="button" x-on:click="tab = '{{ $menu['ermMenuId'] }}'"
                                        x-bind:class="tab === '{{ $menu['ermMenuId'] }}'
                                            ?
                                            'border-b-2 border-brand-green text-brand-green dark:border-brand-lime dark:text-brand-lime font-semibold bg-brand-green/5 dark:bg-brand-lime/5' :
                                            'border-b-2 border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-800/50'"
                                        class="px-4 py-2.5 -mb-px text-sm transition-all whitespace-nowrap rounded-t-lg">
                                        {{ $menu['ermMenuName'] }}
                                        @php
                                            $count = match($menu['ermMenuId']) {
                                                'PemeriksaanLab' => $countDtl,
                                                'PemeriksaanLuar' => $countOutDtl,
                                                'Obat' => $countObat,
                                                default => 0,
                                            };
                                        @endphp
                                        @if ($count > 0)
                                            <span class="ml-1 px-1.5 py-0.5 text-xs rounded-full bg-brand-green/20 text-brand-green">{{ $count }}</span>
                                        @endif
                                    </button>
                                @endforeach
                            </div>

                            <div class="p-4 min-h-[300px]">

                                {{-- TAB 1: PEMERIKSAAN LAB --}}
                                <div x-show="tab === 'PemeriksaanLab'" x-cloak
                                    x-transition:enter="transition ease-out duration-150"
                                    x-transition:enter-start="opacity-0 translate-y-1"
                                    x-transition:enter-end="opacity-100 translate-y-0">
                                    @php
                                        $labStatus = $headerData['checkup_status'] ?? 'P';
                                        // P = administrasi (bisa tambah/hapus item, tidak bisa input hasil)
                                        // C = proses (bisa input hasil, tidak bisa tambah/hapus item)
                                        // H = selesai (semua terkunci)
                                    @endphp
                                    <livewire:pages::transaksi.penunjang.laborat.pemeriksaan-laborat
                                        :checkupNo="$checkupNo"
                                        :sex="$headerData['sex'] ?? 'L'"
                                        :labStatus="$labStatus"
                                        wire:key="tab-pemeriksaan-laborat-{{ $checkupNo }}" />
                                </div>

                                {{-- TAB 2: PEMERIKSAAN LUAR --}}
                                <div x-show="tab === 'PemeriksaanLuar'" x-cloak
                                    x-transition:enter="transition ease-out duration-150"
                                    x-transition:enter-start="opacity-0 translate-y-1"
                                    x-transition:enter-end="opacity-100 translate-y-0">
                                    <livewire:pages::transaksi.penunjang.laborat.pemeriksaan-luar-laborat
                                        :checkupNo="$checkupNo"
                                        :labStatus="$labStatus"
                                        wire:key="tab-pemeriksaan-luar-laborat-{{ $checkupNo }}" />
                                </div>

                                {{-- TAB 3: OBAT --}}
                                <div x-show="tab === 'Obat'" x-cloak
                                    x-transition:enter="transition ease-out duration-150"
                                    x-transition:enter-start="opacity-0 translate-y-1"
                                    x-transition:enter-end="opacity-100 translate-y-0">
                                    <livewire:pages::transaksi.penunjang.laborat.obat-laborat
                                        :checkupNo="$checkupNo"
                                        :labStatus="$labStatus"
                                        wire:key="tab-obat-laborat-{{ $checkupNo }}" />
                                </div>

                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- MODAL FOOTER --}}
            <div
                class="sticky bottom-0 z-10 px-6 py-4 bg-white border-t border-gray-200 dark:bg-gray-900 dark:border-gray-700">
                <div class="flex flex-wrap items-center justify-between gap-3">

                    {{-- KESIMPULAN --}}
                    <div class="flex items-center gap-2 flex-1">
                        <label class="text-sm font-medium text-gray-700 dark:text-gray-300 whitespace-nowrap">Kesimpulan:</label>
                        <x-text-input type="text"
                            value="{{ $headerData['checkup_kesimpulan'] ?? '' }}"
                            wire:change="saveKesimpulan($event.target.value)"
                            :disabled="!auth()->user()?->can('transaksi.penunjang.laborat.ubah')"
                            class="flex-1 text-sm"
                            placeholder="Masukkan kesimpulan..." />
                    </div>

                    {{-- KANAN: STATUS BUTTONS --}}
                    <div class="flex items-center gap-2">
                        @php $st = $headerData['checkup_status'] ?? ''; @endphp

                        {{-- Batal (terpisah jauh dari tombol utama). Mati bila kunjungan induk sudah lunas/batal. --}}
                        @php $bolehBatalLab = auth()->user()?->can('transaksi.penunjang.laborat.batal'); @endphp
                        @if ($indukTerkunciAlasan !== '' && in_array($st, ['P', 'H'], true) && $bolehBatalLab)
                            <span class="text-xs text-amber-700 dark:text-amber-400 max-w-xs">{{ $indukTerkunciAlasan }}</span>
                        @endif

                        @if ($st === 'P' && $bolehBatalLab)
                            <x-confirm-button variant="danger" action="batalkanPendaftaran()" :disabled="$indukTerkunciAlasan !== ''"
                                title="Batalkan Order Lab"
                                message="Order lab ini ditandai Dibatalkan (untuk order salah/dobel). Belum ada biaya di tagihan, jadi tidak ada yang ditarik. Order batal tidak lagi mengunci pembayaran kasir dan tidak bisa diaktifkan kembali — buat order baru bila perlu."
                                confirmText="Ya, batalkan order" cancelText="Batal"
                                class="text-xs">
                                <x-ikon nama="batal" /> Batalkan Order
                            </x-confirm-button>

                            <div class="w-px h-6 bg-gray-300 dark:bg-gray-600 mx-1"></div>
                        @endif

                        @if ($st === 'H' && $bolehBatalLab)
                            <x-confirm-button variant="danger" action="batalkanTransaksi()" :disabled="$indukTerkunciAlasan !== ''"
                                title="Batalkan Transaksi"
                                message="Biaya lab ditarik dari tagihan kunjungan dan status kembali ke Terdaftar (bisa diubah lalu diproses ulang). Hasil yang sudah diisi tetap tersimpan. Tidak bisa bila kunjungan sudah dibayar."
                                confirmText="Ya, batalkan" cancelText="Batal"
                                class="text-xs">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                                </svg>
                                Batalkan Transaksi
                            </x-confirm-button>

                            <div class="w-px h-6 bg-gray-300 dark:bg-gray-600 mx-1"></div>
                        @endif

                        {{-- Tombol utama --}}
                        @php $bolehUbahLab = auth()->user()?->can('transaksi.penunjang.laborat.ubah'); @endphp
                        @if ($st === 'P' && $bolehUbahLab)
                            <x-secondary-button type="button" wire:click="updateCheckupStatus('C')"
                                wire:loading.attr="disabled"
                                class="text-xs !bg-amber-50 !text-amber-700 !border-amber-300 hover:!bg-amber-100">
                                <span wire:loading.remove wire:target="updateCheckupStatus('C')" class="inline-flex items-center gap-1.5"><x-ikon nama="pembayaran" /> Proses Administrasi</span>
                                <span wire:loading wire:target="updateCheckupStatus('C')" class="flex items-center gap-1.5">
                                    <x-loading /> Memproses Administrasi...
                                </span>
                            </x-secondary-button>
                        @elseif ($st === 'C' && $bolehUbahLab)
                            <x-primary-button type="button" wire:click="updateCheckupStatus('H')"
                                wire:loading.attr="disabled"
                                class="text-xs">
                                <span wire:loading.remove wire:target="updateCheckupStatus('H')" class="inline-flex items-center gap-1.5"><x-ikon nama="simpan" /> Simpan Hasil Laboratorium</span>
                                <span wire:loading wire:target="updateCheckupStatus('H')" class="flex items-center gap-1.5">
                                    <x-loading /> Menyimpan Hasil...
                                </span>
                            </x-primary-button>
                        @elseif ($st === 'H')
                            <x-badge variant="success">Sudah Selesai</x-badge>
                            @can('lab.cetak')
                            <x-primary-button type="button" wire:click="cetakHasilLab"
                                wire:loading.attr="disabled" wire:target="cetakHasilLab"
                                class="text-xs">
                                <span wire:loading.remove wire:target="cetakHasilLab" class="flex items-center gap-1.5">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                    </svg>
                                    Cetak Hasil Laboratorium
                                </span>
                                <span wire:loading wire:target="cetakHasilLab" class="flex items-center gap-1.5">
                                    <x-loading /> Mencetak...
                                </span>
                            </x-primary-button>
                            @endcan
                        @endif

                        <x-secondary-button type="button" wire:click="closeActions">
                            <x-ikon nama="batal" /> Tutup
                        </x-secondary-button>
                    </div>
                </div>
            </div>

        </div>
    </x-modal>

    {{-- Konfirmasi Simpan Hasil saat sebagian hasil masih kosong — header & banner standar modul dokumen --}}
    <x-modal name="konfirmasi-hasil-kosong" size="2xl" focusable>
        <x-modul-dokumen.header judul="Simpan Hasil Laboratorium" tutup="tutupKonfirmasiHasilKosong"
            ikon="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z">
            No. Lab: <span class="font-mono font-semibold">{{ $checkupNo ?: '-' }}</span>
            &middot; {{ $headerData['reg_name'] ?? '' }}
            <x-slot:badge>
                <x-badge variant="warning">{{ count($itemHasilKosong) }} belum diisi</x-badge>
            </x-slot:badge>
        </x-modul-dokumen.header>

        <div class="p-6 space-y-4">
            <x-modul-dokumen.banner jenis="terkunci">
                Setelah disimpan, hasil terkunci. Pemeriksaan yang masih kosong tercetak tanpa nilai.
            </x-modul-dokumen.banner>

            <div>
                <x-input-label value="Pemeriksaan yang belum diisi" />
                <ul class="grid grid-cols-1 gap-x-6 gap-y-1 p-3 mt-1 overflow-y-auto text-sm border sm:grid-cols-2 lg:grid-cols-3 max-h-64 rounded-xl border-gray-200 bg-gray-50 text-gray-700 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-300">
                    @foreach ($itemHasilKosong as $namaItem)
                        <li class="flex items-center gap-2">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500 shrink-0"></span>{{ $namaItem }}
                        </li>
                    @endforeach
                </ul>
                <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Parameter yang memang tidak dikerjakan (mis. LED, P-LCC) boleh dibiarkan kosong.</p>
            </div>

            <div class="flex justify-end gap-2 pt-4 border-t border-gray-200 dark:border-gray-800">
                <x-secondary-button type="button" wire:click="tutupKonfirmasiHasilKosong">
                    Kembali Isi Hasil
                </x-secondary-button>
                <x-primary-button type="button" wire:click="updateCheckupStatus('H', true)" wire:loading.attr="disabled"
                    wire:target="updateCheckupStatus">
                    <span wire:loading.remove wire:target="updateCheckupStatus">Tetap Simpan Hasil</span>
                    <span wire:loading wire:target="updateCheckupStatus" class="flex items-center gap-1.5"><x-loading /> Menyimpan...</span>
                </x-primary-button>
            </div>
        </div>
    </x-modal>
</div>
