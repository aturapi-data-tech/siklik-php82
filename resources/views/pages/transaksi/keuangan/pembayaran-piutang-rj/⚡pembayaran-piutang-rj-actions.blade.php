<?php

/**
 * Pembayaran Piutang RJ — Modal Proses Pembayaran (banyak nota sekaligus).
 *
 * Asal: xtogle button + g_rj procedure di Oracle Forms SKVIEW_RJKASIR. Port sirus dd89e5285
 * (jalur RJ saja; siklik tanpa UGD/RI & tanpa shift aktif):
 *  - nominal bebas, dialokasikan FIFO ke nota tercentang (cek_bayar='1', rj_status='L',
 *    txn_status='H') — nota terlama dulu; nota terakhir boleh cicilan (txn_status tetap 'H');
 *  - dialog konfirmasi alokasi sebelum uang tercatat; nominal > sisa langsung merah;
 *  - kwitansi otomatis setelah proses (¼ A4), riwayat pembayaran per nota / per pasien,
 *    cetak ulang per baris, hapus pembayaran salah bayar.
 *
 * Baris kas: SKTXN_RJCASHINS g_status='G' (penanda "dari menu piutang", warisan Forms g_rj),
 * rjc_desc 'PIUT <reg_no> / <rj_no>'. Bayar kasir saat pulang (g_status kosong) TIDAK bisa
 * dihapus dari sini — dibatalkan lewat Batal Transaksi kasir.
 *
 * Jendela Riwayat satu nota (event piutang-rj.openRiwayatNota) — dari tombol "Riwayat" di daftar, termasuk
 * nota LUNAS lewat piutang (port sirus 1c23b1772). Baris kapitasi (cara bayar KAP) tidak dihapus/dicetak
 * satuan di sini: dibatalkan per proses di Pelunasan Kapitasi BPJS.
 *
 * Sisa tiap nota selalu dihitung ulang dari database SETELAH baris header dikunci —
 * angka di layar tidak pernah dipakai menulis.
 */

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Database\QueryException;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Http\Traits\Txn\Rj\EmrRJTrait;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;

new class extends Component {
    use EmrRJTrait, WithRenderVersioningTrait;

    /** Hapus salah bayar — kolom Hapus halaman ini di Role Control. */
    private const IZIN_HAPUS_BAYAR = 'keuangan.pembayaran-piutang-rj.hapus';

    /** Cara bayar penutup Pelunasan Kapitasi BPJS — barisnya dibatalkan per proses di halaman itu, bukan di sini. */
    private const CB_KAPITASI = 'KAP';

    /** Batas baris riwayat per pasien (tampilan). */
    private const BATAS_RIWAYAT = 100;

    #[Locked] // kunci record: hanya diisi event pembuka modal
    public ?string $regNo = null;
    public ?string $regName = null;
    /** Nota tercentang dengan sisa > 0, urut FIFO — hanya tampilan. */
    public array $baris = [];
    public int $totalSisa = 0;
    /** rj_no yang riwayatnya sedang dibuka; null = riwayat seluruh nota pasien. */
    public ?string $notaDipilih = null;
    /** Pembayaran yang sudah masuk (hanya tampil), terbaru di atas. */
    public array $riwayatBayar = [];
    /** Jendela Riwayat satu nota (bukan modal Proses) sedang terbuka. */
    public bool $modeRiwayat = false;
    /** Kepala jendela Riwayat: rjNo, tgl, lunas, sisa — hanya tampil. */
    public array $kepalaRiwayat = [];

    public ?string $tanggal = null;
    public ?string $cbId = null;
    public ?string $keterangan = null;
    public ?int $bayar = null;
    /** Pratinjau alokasi FIFO untuk dialog konfirmasi — kosong = dialog tertutup. Hanya tampilan. */
    public array $pratinjau = [];

    public array $renderVersions = [];

    public function mount(): void
    {
        $this->registerAreas(['modal']);
    }

    /* ── Buka modal proses (nota tercentang) ── */
    #[On('piutang-rj.openGrouping')]
    public function openGrouping(string $regNo, string $regName = '', float $totsisa = 0, int $jumlah = 0): void
    {
        $this->resetFormFields();
        $this->regNo = $regNo;
        $this->regName = $regName;

        $baris = $this->ambilBarisPiutang();
        if ($baris->isEmpty()) {
            $this->dispatch('toast', type: 'info', message: 'Tidak ada nota dengan sisa piutang untuk diproses.');
            $this->dispatch('piutang-rj.refresh');
            return;
        }

        $this->isiBaris($baris);
        // Satu nota → riwayat nota itu; banyak nota → riwayat seluruh pasien sampai nota diklik.
        if (count($this->baris) === 1) {
            $this->pilihNota($this->baris[0]['rjNo']);
        } else {
            $this->riwayatBayar = $this->ambilRiwayatBayar();
        }

        $this->tanggal = Carbon::now()->format('d/m/Y H:i:s');
        $this->bayar = $this->totalSisa;
        $this->keterangan = '';

        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'pembayaran-piutang-rj-actions');
        $this->dispatch('focus-piutang-tanggal');
    }

    /* ── Jendela Riwayat SATU nota (tombol "Riwayat" di daftar — belum lunas maupun LUNAS lewat piutang) ── */
    #[On('piutang-rj.openRiwayatNota')]
    public function openRiwayatNota(string $rjNo): void
    {
        $this->resetFormFields();

        if (!ctype_digit($rjNo)) {
            $this->dispatch('toast', type: 'error', message: 'Nota tidak dikenali.');
            return;
        }

        $this->modeRiwayat = true;
        $this->notaDipilih = $rjNo;
        if (!$this->muatNotaRiwayat()) {
            $this->resetFormFields();
            $this->dispatch('toast', type: 'error', message: 'Nota tidak ditemukan.');
            return;
        }

        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'pembayaran-piutang-rj-riwayat');
    }

    /** Isi kepala nota + riwayat jendela Riwayat dari DB. False bila nota tak ada. */
    protected function muatNotaRiwayat(): bool
    {
        $header = DB::table('sktxn_rjhdrs as h')
            ->leftJoin('skmst_pasiens as p', 'p.reg_no', '=', 'h.reg_no')
            ->where('h.rj_no', (int) $this->notaDipilih)
            ->first(['h.reg_no', 'p.reg_name', 'h.txn_status', DB::raw("to_char(h.rj_date,'dd/mm/yyyy hh24:mi:ss') as tgl")]);
        if (!$header) {
            return false;
        }

        // regNo dipakai ambilBarisKas() sebagai pagar kepemilikan baris kas.
        $this->regNo = (string) $header->reg_no;
        $this->regName = (string) ($header->reg_name ?? '');
        $lunas = $header->txn_status === 'L';

        $this->kepalaRiwayat = [
            'rjNo' => (string) $this->notaDipilih,
            'tgl' => (string) $header->tgl,
            'lunas' => $lunas,
            // Sisa hanya bermakna untuk nota berstatus hutang (H).
            'sisa' => $lunas ? 0 : $this->sisaNota((int) $this->notaDipilih),
        ];
        $this->riwayatBayar = $this->ambilRiwayatBayar($this->notaDipilih);

        return true;
    }

    public function closeRiwayat(): void
    {
        $this->resetFormFields();
        $this->dispatch('close-modal', name: 'pembayaran-piutang-rj-riwayat');
        $this->resetVersion();
    }

    /* ── Riwayat per nota (klik baris nota); klik lagi = kembali ke seluruh pasien ── */
    public function pilihNota(string $rjNo): void
    {
        $ada = collect($this->baris)->contains(fn ($item) => $item['rjNo'] === $rjNo);
        if (!$ada || $this->notaDipilih === $rjNo) {
            $this->notaDipilih = null;
            $this->riwayatBayar = $this->ambilRiwayatBayar();
            return;
        }

        $this->notaDipilih = $rjNo;
        $this->riwayatBayar = $this->ambilRiwayatBayar($rjNo);
    }

    /* ── LOV cara bayar ── */
    #[On('lov.selected.piutang-rj-cb')]
    public function onCbSelected(string $target, ?array $payload): void
    {
        $this->cbId = $payload['cb_id'] ?? null;
        $this->dispatch('focus-piutang-nominal');
    }

    public function setTanggalSekarang(): void
    {
        $this->tanggal = Carbon::now()->format('d/m/Y H:i:s');
    }

    /* ── Cek nominal langsung (sync saat blur) ── */
    public function updatedBayar(): void
    {
        $this->resetErrorBag('bayar');
        if ((int) $this->bayar > $this->totalSisa) {
            $this->addError('bayar', 'Melebihi total sisa piutang Rp ' . number_format($this->totalSisa, 0, ',', '.') . '.');
        }
    }

    protected function rules(): array
    {
        return [
            'regNo' => 'required|string',
            'tanggal' => 'required|date_format:d/m/Y H:i:s',
            'cbId' => 'required|string|exists:skacc_carabayars,cb_id',
            'bayar' => 'required|integer|min:1',
        ];
    }

    protected function messages(): array
    {
        return [
            'regNo.required' => 'Pasien tidak terdeteksi.',
            'tanggal.required' => 'Tanggal pembayaran wajib diisi.',
            'tanggal.date_format' => 'Format tanggal harus dd/mm/yyyy hh:mm:ss.',
            'cbId.required' => 'Cara bayar wajib dipilih.',
            'cbId.exists' => 'Cara bayar tidak valid.',
            'bayar.required' => 'Nominal bayar wajib diisi.',
            'bayar.min' => 'Nominal bayar minimal Rp 1.',
        ];
    }

    /**
     * Langkah 1 Proses: validasi + pratinjau alokasi FIFO dari DB tanpa menulis, lalu dialog
     * konfirmasi — salah ketik nominal terlihat sebelum uang tercatat.
     */
    #[Authorize('keuangan.pembayaran-piutang-rj.tambah')]
    public function siapkanKonfirmasi(): void
    {

        $this->validate();

        $baris = $this->ambilBarisPiutang();
        if ($baris->isEmpty()) {
            $this->dispatch('toast', type: 'error', message: 'Semua nota terpilih sudah lunas / diproses user lain.');
            return;
        }

        $totalKini = (int) $baris->sum('sisa');
        $bayar = (int) $this->bayar;
        if ($bayar > $totalKini) {
            $this->addError('bayar', 'Melebihi total sisa piutang Rp ' . number_format($totalKini, 0, ',', '.') . '.');
            return;
        }

        $sisaBayar = $bayar;
        $alokasi = [];
        foreach ($baris as $row) {
            if ($sisaBayar <= 0) {
                break;
            }
            $nominal = min($sisaBayar, (int) $row->sisa);
            $alokasi[] = [
                'rjNo' => (string) $row->rj_no,
                'tgl' => (string) $row->tgl,
                'nominal' => $nominal,
                'sisaSesudah' => (int) $row->sisa - $nominal,
            ];
            $sisaBayar -= $nominal;
        }

        $this->pratinjau = [
            'bayar' => $bayar,
            'totalSisa' => $totalKini,
            'cbDesc' => DB::table('skacc_carabayars')->where('cb_id', $this->cbId)->value('cb_desc') ?? $this->cbId,
            'alokasi' => $alokasi,
        ];
    }

    public function batalKonfirmasi(): void
    {
        $this->pratinjau = [];
        $this->dispatch('focus-piutang-nominal');
    }

    /* ── Langkah 2: tulis + kwitansi ── */
    #[Authorize('keuangan.pembayaran-piutang-rj.tambah')]
    public function prosesBayar(): mixed
    {

        $this->pratinjau = [];
        $this->validate();

        // Resolve kasir_id dari USERS.kasir_id
        $kasirId = auth()->user()->kasir_id ?? null;
        if ($kasirId && !DB::table('skmst_kasirs')->where('kasir_id', $kasirId)->where('active_status', '1')->exists()) {
            $kasirId = null;
        }
        if (!$kasirId) {
            $this->dispatch('toast', type: 'error', message: 'Profil kasir Anda belum di-mapping (kasir_id). Hubungi admin via User Control.');
            return null;
        }

        // Shift dari SKTXN_SHIFTCTLS menurut jam bayar (siklik: tabel kosong → '1').
        $jam = Carbon::createFromFormat('d/m/Y H:i:s', $this->tanggal)->format('H:i:s');
        $shift = (string) (DB::table('sktxn_shiftctls')
            ->whereNotNull('shift_start')
            ->whereNotNull('shift_end')
            ->whereRaw('? BETWEEN shift_start AND shift_end', [$jam])
            ->value('shift') ?? '1');

        $tanggalDb = "to_date('{$this->tanggal}','dd/mm/yyyy hh24:mi:ss')";
        $bayar = (int) $this->bayar;

        $terbayar = 0;
        $jumlahLunas = 0;
        $jumlahCicilan = 0;
        // Rincian alokasi untuk kwitansi — direkam dari hasil proses (bukan angka layar).
        $rincianKwitansi = [];

        try {
            DB::transaction(function () use ($kasirId, $shift, $tanggalDb, $bayar, &$terbayar, &$jumlahLunas, &$jumlahCicilan, &$rincianKwitansi) {
                // 1. Kunci baris header tercentang dulu, lalu hitung ulang sisa dari DB.
                $rjNoList = DB::table('sktxn_rjhdrs')
                    ->where('reg_no', $this->regNo)->where('rj_status', 'L')->where('txn_status', 'H')->where('cek_bayar', '1')
                    ->pluck('rj_no')->all();
                foreach ($rjNoList as $rjNo) {
                    $this->lockRJRow((int) $rjNo);
                }

                $barisKini = $this->ambilBarisPiutang();
                if ($barisKini->isEmpty()) {
                    throw new \RuntimeException('Semua nota terpilih sudah lunas / diproses user lain.');
                }

                $totalKini = (int) $barisKini->sum('sisa');
                if ($bayar > $totalKini) {
                    throw new \RuntimeException('Nominal bayar (Rp ' . number_format($bayar, 0, ',', '.') . ') melebihi total sisa piutang saat ini (Rp ' . number_format($totalKini, 0, ',', '.') . ').');
                }

                // 2. Alokasi FIFO ke tiap nota.
                $sisaBayar = $bayar;
                foreach ($barisKini as $row) {
                    if ($sisaBayar <= 0) {
                        break;
                    }

                    $rjNo = (int) $row->rj_no;
                    $sisaNota = (int) $row->sisa;
                    $nominal = min($sisaBayar, $sisaNota);
                    $lunas = $nominal >= $sisaNota;

                    DB::table('sktxn_rjcashins')->insert([
                        'cb_id' => $this->cbId,
                        'rjc_dtl' => DB::raw('rjcdtl_seq.nextval'),
                        'rjc_date' => DB::raw($tanggalDb),
                        // Format mengikuti kasir (reg_no / rj_no) + penanda PIUT (pola sirus); rjc_desc VARCHAR2(100).
                        'rjc_desc' => 'PIUT ' . $this->regNo . ' / ' . $rjNo,
                        'rjc_nominal' => $nominal,
                        'kasir_id' => $kasirId,
                        'rj_no' => $rjNo,
                        'shift' => $shift,
                        'g_status' => 'G',
                    ]);

                    $ubahHeader = ['cek_bayar' => '0'];
                    if ($lunas) {
                        $ubahHeader += [
                            'txn_status' => 'L',
                            'pay_date' => DB::raw($tanggalDb),
                            'cb_id' => $this->cbId,
                            'kasir_id' => $kasirId,
                        ];
                    }
                    DB::table('sktxn_rjhdrs')->where('rj_no', $rjNo)->update($ubahHeader);

                    $this->appendAdminLogRJ($rjNo, 'Pembayaran piutang: Rp ' . number_format($nominal, 0, ',', '.')
                        . ($lunas ? ' (LUNAS)' : ' (sisa Rp ' . number_format($sisaNota - $nominal, 0, ',', '.') . ')')
                        . (filled($this->keterangan) ? ' — ' . $this->keterangan : ''));

                    $rincianKwitansi[] = [
                        'rjNo' => (string) $rjNo,
                        'tgl' => (string) $row->tgl,
                        'dibayar' => $nominal,
                        'lunas' => $lunas,
                    ];

                    $lunas ? $jumlahLunas++ : $jumlahCicilan++;
                    $terbayar += $nominal;
                    $sisaBayar -= $nominal;
                }
            });
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
            return null;
        } catch (QueryException $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal menyimpan pembayaran: ' . $e->getMessage());
            return null;
        }

        $pesan = 'Pembayaran Rp ' . number_format($terbayar, 0, ',', '.') . ' berhasil — ' . $jumlahLunas . ' nota lunas';
        if ($jumlahCicilan > 0) {
            $pesan .= ', ' . $jumlahCicilan . ' nota cicilan';
        }
        $this->dispatch('toast', type: 'success', message: $pesan . '.');

        // Kwitansi dirakit SEBELUM closeModal() (yang mereset cbId/keterangan/regNo).
        $kwitansi = $this->kwitansiPembayaran($rincianKwitansi, $kasirId, [
            'tanggal' => $this->tanggal,
            'cbId' => $this->cbId,
            'keterangan' => $this->keterangan,
        ]);

        $this->closeModal();
        $this->dispatch('piutang-rj.grouped');

        return $kwitansi;
    }

    /* ===============================
     | KWITANSI PEMBAYARAN PIUTANG (¼ A4, layout-kwitansi)
     | Saat proses: dari hasil alokasi (banyak nota satu kwitansi).
     | Cetak ulang: per baris riwayat (satu baris kas) — satu pembayaran tersebar di beberapa
     | baris rjcashins tanpa nomor bersama, jadi tak bisa digabung ulang.
     =============================== */
    protected function kwitansiPembayaran(array $rincian, string $kasirId, array $konteks): mixed
    {
        if (empty($rincian) || !$this->regNo) {
            return null;
        }

        $cetakUlang = (bool) ($konteks['cetakUlang'] ?? false);

        try {
            $pasien = DB::table('skmst_pasiens')
                ->where('reg_no', $this->regNo)
                ->first(['reg_no', 'reg_name', 'sex', 'birth_place', 'address', DB::raw("to_char(birth_date,'dd/mm/yyyy') as birth_date")]);

            $umur = null;
            if (!empty($pasien?->birth_date)) {
                try {
                    $selisih = Carbon::createFromFormat('d/m/Y', $pasien->birth_date)->diff(now());
                    $umur = "{$selisih->y} Thn {$selisih->m} Bln {$selisih->d} Hr";
                } catch (\Throwable) {
                    $umur = null;
                }
            }

            $data = [
                'judul' => 'KWITANSI PEMBAYARAN PIUTANG',
                'cetakUlang' => $cetakUlang,
                'pasien' => $pasien,
                'umur' => $umur,
                'tanggal' => $konteks['tanggal'],
                'cbDesc' => DB::table('skacc_carabayars')->where('cb_id', $konteks['cbId'])->value('cb_desc') ?? $konteks['cbId'],
                'keterangan' => $konteks['keterangan'] ?? null,
                'rincian' => $rincian,
                'total' => (int) array_sum(array_column($rincian, 'dibayar')),
                'kasirName' => DB::table('skmst_kasirs')->where('kasir_id', $kasirId)->value('kasir_name') ?? $kasirId,
                'kota' => DB::table('skmst_identitases')->value('int_city'),
                'tglCetak' => Carbon::now(config('app.timezone'))->format('d/m/Y'),
                'jamCetak' => Carbon::now(config('app.timezone'))->format('H:i'),
                'cetakOleh' => auth()->user()->myuser_name ?: (auth()->user()->name ?: '-'),
            ];

            $pdf = Pdf::loadView('pages.transaksi.keuangan.pembayaran-piutang-rj.pembayaran-piutang-rj-kwitansi-print', ['data' => $data])
                ->setPaper('A4');

            $namaFile = 'kwitansi-piutang-' . $this->regNo . '-'
                . Carbon::createFromFormat('d/m/Y H:i:s', $konteks['tanggal'])->format('YmdHis') . ($cetakUlang ? '-ulang' : '') . '.pdf';

            return response()->streamDownload(fn () => print $pdf->output(), $namaFile, ['Content-Type' => 'application/pdf']);
        } catch (\Throwable $e) {
            // Pembayaran SUDAH tersimpan — gagal cetak tak boleh terbaca sebagai gagal bayar.
            $this->dispatch('toast', type: 'warning', message: ($cetakUlang ? 'Kwitansi gagal dicetak: ' : 'Pembayaran tersimpan, tetapi kwitansi gagal dicetak: ') . $e->getMessage());
            return null;
        }
    }

    /**
     * Cetak ulang kwitansi SATU baris riwayat. Baris dibaca ulang dari DB berdasar rjc_dtl
     * (properti publik riwayatBayar tidak dipakai mencetak — bisa diubah dari browser).
     */
    public function cetakRiwayat(int $rjcDtl): mixed
    {
        $bayar = $this->ambilBarisKas($rjcDtl);
        if (!$bayar) {
            $this->dispatch('toast', type: 'error', message: 'Data pembayaran tidak ditemukan.');
            return null;
        }
        if ((string) ($bayar->cb_id ?? '') === self::CB_KAPITASI) {
            $this->dispatch('toast', type: 'info', message: 'Baris kapitasi BPJS tidak punya kwitansi pasien.');
            return null;
        }

        return $this->kwitansiPembayaran([[
            'rjNo' => (string) $bayar->rj_no,
            'tgl' => (string) $bayar->tgl_kunjungan,
            'dibayar' => (int) round((float) $bayar->nominal),
            'lunas' => false,
            // Status lunas/angsuran saat itu tak tersimpan per baris kas → kata umum.
            'jenis' => 'Pembayaran',
        ]], (string) ($bayar->kasir_id ?? ''), [
            'tanggal' => $bayar->tgl,
            'cbId' => $bayar->cb_id,
            'keterangan' => null,
            'cetakUlang' => true,
        ]);
    }

    /* ===============================
     | HAPUS PEMBAYARAN PIUTANG (salah bayar) — model HAPUS BARIS KAS (pola sirus)
     | Arus kas membaca baris kas langsung (JurnalCabang BAYAR RJ, tanpa tutup kas), jadi
     | menghapus baris = saldo kas pada tanggal bayar asli ikut berubah mundur. Karena itu:
     |  - hanya baris dari MENU PIUTANG (g_status='G'); bayar kasir dibatalkan lewat Batal Transaksi;
     |  - hanya pembayaran TAHUN BERJALAN (saldo awal tahun SKTXN_SALDOAWALAKUNS tak disentuh);
     |  - hanya pemegang keuangan.pembayaran-piutang-rj.hapus; layar memberi peringatan dampak.
     =============================== */
    protected function bolehHapusRiwayat(string $gStatus, string $tanggal, string $cbId): bool
    {
        // Baris kapitasi milik satu proses Pelunasan Kapitasi BPJS — hapus satuan akan memecah batch.
        if ($gStatus !== 'G' || $cbId === self::CB_KAPITASI || !Gate::allows(self::IZIN_HAPUS_BAYAR)) {
            return false;
        }

        try {
            return Carbon::createFromFormat('d/m/Y H:i:s', $tanggal)->year === (int) now()->year;
        } catch (\Throwable) {
            return false;
        }
    }

    public function hapusRiwayat(int $rjcDtl): void
    {
        Gate::authorize(self::IZIN_HAPUS_BAYAR);

        try {
            $hasil = DB::transaction(function () use ($rjcDtl) {
                $bayar = $this->ambilBarisKas($rjcDtl);
                if (!$bayar) {
                    throw new \RuntimeException('Data pembayaran tidak ditemukan.');
                }
                if (!$this->bolehHapusRiwayat((string) ($bayar->g_status ?? ''), (string) $bayar->tgl, (string) ($bayar->cb_id ?? ''))) {
                    throw new \RuntimeException('Pembayaran ini tidak boleh dihapus (bukan dari menu piutang, kapitasi BPJS, beda tahun, atau Anda tidak berwenang).');
                }

                $rjNo = (int) $bayar->rj_no;
                $nominal = (int) round((float) $bayar->nominal);

                $this->lockRJRow($rjNo);

                // Urut mundur: hanya pembayaran TERBARU nota ini yang boleh dihapus. Menghapus yang lebih lama
                // membuat kwitansi sesudahnya mencetak sisa yang tak pernah terjadi.
                if ($this->idBayarTerbaru($rjNo) !== $rjcDtl) {
                    throw new \RuntimeException('Hapus dimulai dari pembayaran TERBARU nota RJ ' . $rjNo . '. Hapus dulu pembayaran sesudahnya.');
                }
                DB::table('sktxn_rjcashins')->where('rjc_dtl', $rjcDtl)->delete();

                // Uang dicabut → nota tak mungkin lagi lunas penuh oleh baris ini: kembalikan ke piutang.
                DB::table('sktxn_rjhdrs')->where('rj_no', $rjNo)->where('txn_status', 'L')
                    ->update(['txn_status' => 'H', 'pay_date' => null]);

                $this->appendAdminLogRJ($rjNo, 'Hapus pembayaran piutang Rp ' . number_format($nominal, 0, ',', '.')
                    . ' (' . $bayar->tgl . ', cara bayar ' . ($bayar->cb_id ?? '-') . ') — salah bayar');

                return $nominal;
            });
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
            return;
        } catch (QueryException $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal menghapus pembayaran: ' . $e->getMessage());
            return;
        }

        // Segarkan sisa nota, riwayat, & daftar di halaman (pasien tetap).
        if ($this->modeRiwayat) {
            $this->muatNotaRiwayat();
        } else {
            $this->isiBaris($this->ambilBarisPiutang());
            $this->bayar = $this->totalSisa;
            $this->resetErrorBag('bayar');
            $this->riwayatBayar = $this->ambilRiwayatBayar($this->notaDipilih);
        }

        $this->dispatch('piutang-rj.refresh');
        $this->dispatch('toast', type: 'success', message: 'Pembayaran Rp ' . number_format($hasil, 0, ',', '.') . ' dihapus. Saldo kas pada tanggal bayar tersebut ikut berkurang.');
    }

    public function closeModal(): void
    {
        $this->resetFormFields();
        $this->dispatch('close-modal', name: 'pembayaran-piutang-rj-actions');
        $this->resetVersion();
    }

    protected function resetFormFields(): void
    {
        $this->reset(['regNo', 'regName', 'baris', 'totalSisa', 'notaDipilih', 'riwayatBayar', 'modeRiwayat', 'kepalaRiwayat',
            'tanggal', 'cbId', 'keterangan', 'bayar', 'pratinjau']);
        $this->resetValidation();
    }

    /* ── Data ── */

    /**
     * Nota tercentang pasien ini (rj_status L, txn_status H, cek_bayar 1) dengan sisa > 0,
     * urut FIFO (tanggal kunjungan terlama dulu). Rumus total sama dengan daftar halaman.
     */
    protected function ambilBarisPiutang(): Collection
    {
        if (!$this->regNo) {
            return collect();
        }

        $headers = DB::table('sktxn_rjhdrs')
            ->select([
                'rj_no',
                DB::raw("to_char(rj_date,'dd/mm/yyyy hh24:mi:ss') as tgl"),
                DB::raw('NVL(rj_admin,0) as rj_admin'),
                DB::raw('NVL(rs_admin,0) as rs_admin'),
                DB::raw('NVL(poli_price,0) as poli_price'),
                DB::raw('NVL(rj_diskon,0) as rj_diskon'),
            ])
            ->where('reg_no', $this->regNo)
            ->where('rj_status', 'L')
            ->where('txn_status', 'H')
            ->where('cek_bayar', '1')
            ->orderBy('rj_date')
            ->orderBy('rj_no')
            ->get();

        if ($headers->isEmpty()) {
            return collect();
        }

        $rjNos = $headers->pluck('rj_no')->all();
        $jumlahPerRj = function (string $tabel, string $ekspresi) use ($rjNos) {
            return DB::table($tabel)
                ->select('rj_no', DB::raw("NVL(SUM($ekspresi),0) as total"))
                ->whereIn('rj_no', $rjNos)
                ->groupBy('rj_no')
                ->pluck('total', 'rj_no');
        };

        $komponenList = [
            $jumlahPerRj('sktxn_rjaccdocs', 'accdoc_price'),
            $jumlahPerRj('sktxn_rjobats', 'qty*price'),
            $jumlahPerRj('sktxn_rjactemps', 'acte_price'),
            $jumlahPerRj('sktxn_rjlabs', 'lab_price'),
            $jumlahPerRj('sktxn_rjactparams', 'pact_price'),
            $jumlahPerRj('sktxn_rjrads', 'rad_price'),
            $jumlahPerRj('sktxn_rjothers', 'other_price'),
        ];
        $titipan = $jumlahPerRj('sktxn_rjcashins', 'rjc_nominal');

        return $headers->map(function ($hdr) use ($komponenList, $titipan) {
            $total = (float) $hdr->rj_admin + (float) $hdr->rs_admin + (float) $hdr->poli_price - (float) $hdr->rj_diskon;
            foreach ($komponenList as $komponen) {
                $total += (float) ($komponen[$hdr->rj_no] ?? 0);
            }
            // Int rupiah — selisih sub-1 rupiah tak boleh membuat nota nyangkut di 'H'.
            $hdr->sisa = (int) round($total - (float) ($titipan[$hdr->rj_no] ?? 0));

            return $hdr;
        })->filter(fn ($hdr) => $hdr->sisa > 0)->values();
    }

    protected function isiBaris(Collection $baris): void
    {
        $this->baris = $baris->map(fn ($row) => [
            'rjNo' => (string) $row->rj_no,
            'tgl' => (string) $row->tgl,
            'sisa' => (int) $row->sisa,
        ])->all();
        $this->totalSisa = (int) $baris->sum('sisa');
    }

    /**
     * Riwayat pembayaran (semua baris kas RJ: kasir & piutang) milik pasien ini — satu nota bila
     * $rjNo diisi —, terbaru di atas, dibatasi BATAS_RIWAYAT baris.
     */
    protected function ambilRiwayatBayar(?string $rjNo = null): array
    {
        if (!$this->regNo) {
            return [];
        }

        $query = DB::table('sktxn_rjcashins as c')
            ->join('sktxn_rjhdrs as h', 'h.rj_no', '=', 'c.rj_no')
            ->leftJoin('skacc_carabayars as cb', 'cb.cb_id', '=', 'c.cb_id')
            ->leftJoin('skmst_kasirs as k', 'k.kasir_id', '=', 'c.kasir_id')
            ->where('h.reg_no', $this->regNo)
            ->select([
                'c.rjc_dtl', 'c.rj_no', 'c.cb_id', 'cb.cb_desc', 'c.kasir_id', 'k.kasir_name', 'c.g_status',
                DB::raw("to_char(c.rjc_date,'dd/mm/yyyy hh24:mi:ss') as tgl"),
                DB::raw('NVL(c.rjc_nominal,0) as nominal'),
            ])
            ->orderByDesc('c.rjc_date')
            ->orderByDesc('c.rjc_dtl');

        if ($rjNo !== null) {
            $query->where('c.rj_no', (int) $rjNo);
        }

        // Batas baris tanpa FETCH FIRST (Oracle 10g): bungkus ROWNUM.
        $sqlDalam = $query->toSql();
        $rows = DB::select("select * from ({$sqlDalam}) where rownum <= " . self::BATAS_RIWAYAT, $query->getBindings());

        // Baris diurut terbaru dulu, jadi kemunculan pertama per nota = pembayaran terbarunya (hanya itu yang boleh dihapus).
        $terbaruPerNota = [];
        foreach ($rows as $row) {
            $terbaruPerNota[(string) $row->rj_no] ??= (int) $row->rjc_dtl;
        }

        return collect($rows)->map(fn ($row) => [
            'id' => (int) $row->rjc_dtl,
            'rjNo' => (string) $row->rj_no,
            'tgl' => (string) $row->tgl,
            'cbId' => (string) ($row->cb_id ?? ''),
            'cbDesc' => (string) ($row->cb_desc ?? ''),
            'kasir' => (string) ($row->kasir_name ?: ($row->kasir_id ?? '')),
            'nominal' => (int) round((float) $row->nominal),
            'label' => ((string) ($row->g_status ?? '')) === 'G' ? 'Piutang' : 'Kasir',
            'kapitasi' => ((string) ($row->cb_id ?? '')) === self::CB_KAPITASI,
            'bolehHapus' => $this->bolehHapusRiwayat((string) ($row->g_status ?? ''), (string) $row->tgl, (string) ($row->cb_id ?? ''))
                && $terbaruPerNota[(string) $row->rj_no] === (int) $row->rjc_dtl,
        ])->all();
    }

    /** Sisa satu nota (rumus sama dengan daftar halaman), int rupiah. */
    protected function sisaNota(int $rjNo): int
    {
        $row = DB::selectOne("
            SELECT NVL(h.rj_admin,0) + NVL(h.rs_admin,0) + NVL(h.poli_price,0) - NVL(h.rj_diskon,0)
                 + NVL((SELECT SUM(accdoc_price) FROM sktxn_rjaccdocs x WHERE x.rj_no = h.rj_no),0)
                 + NVL((SELECT SUM(qty*price) FROM sktxn_rjobats x WHERE x.rj_no = h.rj_no),0)
                 + NVL((SELECT SUM(acte_price) FROM sktxn_rjactemps x WHERE x.rj_no = h.rj_no),0)
                 + NVL((SELECT SUM(lab_price) FROM sktxn_rjlabs x WHERE x.rj_no = h.rj_no),0)
                 + NVL((SELECT SUM(pact_price) FROM sktxn_rjactparams x WHERE x.rj_no = h.rj_no),0)
                 + NVL((SELECT SUM(rad_price) FROM sktxn_rjrads x WHERE x.rj_no = h.rj_no),0)
                 + NVL((SELECT SUM(other_price) FROM sktxn_rjothers x WHERE x.rj_no = h.rj_no),0)
                 - NVL((SELECT SUM(rjc_nominal) FROM sktxn_rjcashins x WHERE x.rj_no = h.rj_no),0) AS sisa
              FROM sktxn_rjhdrs h WHERE h.rj_no = ?", [$rjNo]);

        return (int) round((float) ($row->sisa ?? 0));
    }

    /** rjc_dtl pembayaran terbaru satu nota (tanggal bayar, lalu nomor baris). */
    protected function idBayarTerbaru(int $rjNo): ?int
    {
        $baris = DB::table('sktxn_rjcashins')
            ->where('rj_no', $rjNo)
            ->orderByDesc('rjc_date')
            ->orderByDesc('rjc_dtl')
            ->first(['rjc_dtl']);

        return $baris ? (int) $baris->rjc_dtl : null;
    }

    /** Satu baris kas milik pasien yang sedang dibuka (null bila bukan miliknya / tak ada). */
    protected function ambilBarisKas(int $rjcDtl): ?object
    {
        if (!$this->regNo) {
            return null;
        }

        return DB::table('sktxn_rjcashins as c')
            ->join('sktxn_rjhdrs as h', 'h.rj_no', '=', 'c.rj_no')
            ->where('c.rjc_dtl', $rjcDtl)
            ->where('h.reg_no', $this->regNo)
            ->first([
                'c.rj_no', 'c.cb_id', 'c.kasir_id', 'c.g_status',
                DB::raw("to_char(c.rjc_date,'dd/mm/yyyy hh24:mi:ss') as tgl"),
                DB::raw("to_char(h.rj_date,'dd/mm/yyyy hh24:mi:ss') as tgl_kunjungan"),
                DB::raw('NVL(c.rjc_nominal,0) as nominal'),
            ]);
    }
};
?>

<div>
    <x-modal name="pembayaran-piutang-rj-actions" size="full" height="full" focusable>
        <div class="flex flex-col min-h-[calc(100vh-8rem)]"
            wire:key="{{ $this->renderKey('modal', [$regNo]) }}"
            x-data
            x-on:focus-piutang-tanggal.window="$nextTick(() => setTimeout(() => $refs.inputTanggal?.focus(), 150))"
            x-on:focus-piutang-nominal.window="$nextTick(() => setTimeout(() => { $refs.inputBayar?.focus(); $refs.inputBayar?.select(); }, 150))">

            {{-- HEADER --}}
            <x-modul-dokumen.header judul="Pembayaran Piutang RJ" jalur="RJ"
                ikon="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                Nominal dialokasikan FIFO ke nota tercentang (kunjungan terlama dulu); kwitansi tercetak otomatis setelah proses.
                <x-slot:badge>
                    @if (filled($regName))
                        <x-badge variant="info">{{ $regName }} · {{ $regNo }}</x-badge>
                    @endif
                    <x-badge variant="gray">{{ count($baris) }} nota</x-badge>
                    <x-badge variant="warning">Sisa Rp {{ number_format($totalSisa, 0, ',', '.') }}</x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            {{-- BODY --}}
            <div class="flex-1 px-4 py-4 bg-surface-soft/70 dark:bg-gray-950/20">
                <div class="grid items-start grid-cols-1 gap-4 xl:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">

                    {{-- KIRI: data pembayaran --}}
                    <x-border-form title="Data Pembayaran">
                        @if (count($baris) > 0)
                            <div class="space-y-4">
                                <div>
                                    <x-input-label value="Tanggal Pembayaran" :required="true" />
                                    <div class="flex items-center gap-2 mt-1">
                                        <x-text-input type="text" wire:model="tanggal"
                                            placeholder="dd/mm/yyyy hh:mm:ss" class="w-full text-sm"
                                            x-ref="inputTanggal" :error="$errors->has('tanggal')"
                                            x-on:keydown.enter.prevent="($refs.lovCbWrapper?.querySelector('input:not([disabled])') || $refs.inputBayar)?.focus()" />
                                        <x-now-button wire:click.prevent="setTanggalSekarang" />
                                    </div>
                                    <x-input-error :messages="$errors->get('tanggal')" class="mt-1" />
                                </div>

                                <div class="grid items-start grid-cols-1 gap-4 sm:grid-cols-12">
                                    <div class="sm:col-span-7" x-ref="lovCbWrapper">
                                        <livewire:lov.cara-bayar.lov-cara-bayar target="piutang-rj-cb" label="Cara Bayar" :required="true"
                                            placeholder="Cari cara bayar..." :initialCbId="$cbId"
                                            wire:key="lov-cb-piutang-{{ $regNo ?? 'empty' }}-{{ $renderVersions['modal'] ?? 0 }}" />
                                        <x-input-error :messages="$errors->get('cbId')" class="mt-1" />
                                    </div>

                                    <div class="sm:col-span-5">
                                        <x-input-label value="Nominal Bayar (Rp)" :required="true" />
                                        <div class="mt-1">
                                            <x-text-input-number wire:model="bayar" class="text-sm"
                                                x-ref="inputBayar" :error="$errors->has('bayar')"
                                                x-on:keydown.enter.prevent="$el.blur(); $refs.inputKet?.focus()" />
                                        </div>
                                        <x-input-error :messages="$errors->get('bayar')" class="mt-1" />
                                        <p class="mt-1 text-xs text-muted dark:text-gray-400">
                                            Default = total sisa nota terpilih. Boleh lebih kecil untuk angsuran.
                                        </p>
                                    </div>

                                    <div class="sm:col-span-12">
                                        <x-input-label value="Untuk Pembayaran (tercetak di kwitansi, opsional)" />
                                        <x-text-input type="text" wire:model="keterangan" maxlength="100"
                                            placeholder="mis. Pelunasan tagihan obat" class="w-full mt-1 text-sm"
                                            x-ref="inputKet"
                                            x-on:keydown.enter.prevent="$refs.btnProses?.focus()" />
                                    </div>
                                </div>
                            </div>
                        @else
                            <p class="text-sm text-muted dark:text-gray-400">
                                Tidak ada nota tercentang dengan sisa piutang. Centang nota di halaman lalu klik
                                <strong>Proses Pembayaran</strong>.
                            </p>
                        @endif
                    </x-border-form>

                    {{-- KANAN: nota + riwayat --}}
                    <div class="space-y-4">
                        @if (count($baris) > 0)
                            <div class="space-y-2">
                                <div class="px-1">
                                    <h3 class="text-sm font-semibold tracking-wide uppercase text-muted dark:text-gray-400">
                                        Nota yang diproses ({{ count($baris) }}) — urut kunjungan
                                    </h3>
                                </div>
                                <div class="overflow-x-auto overflow-y-auto border border-hairline rounded-2xl bg-canvas dark:bg-gray-900 dark:border-gray-700 max-h-[35vh]">
                                    <table class="w-full text-sm">
                                        <thead class="sticky top-0 z-10 text-left text-muted bg-surface-card dark:bg-gray-800 dark:text-gray-300">
                                            <tr>
                                                <th class="px-4 py-2 font-semibold">No RJ</th>
                                                <th class="px-4 py-2 font-semibold">Tgl Kunjungan</th>
                                                <th class="px-4 py-2 font-semibold text-right">Sisa</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-hairline dark:divide-gray-700">
                                            @foreach ($baris as $item)
                                                @php $notaAktif = $notaDipilih === $item['rjNo']; @endphp
                                                <tr wire:key="nota-piutang-{{ $item['rjNo'] }}"
                                                    wire:click="pilihNota('{{ $item['rjNo'] }}')"
                                                    title="Klik untuk melihat riwayat pembayaran nota ini (klik lagi = seluruh pasien)"
                                                    class="transition cursor-pointer {{ $notaAktif ? 'bg-brand-green/10 dark:bg-brand-lime/10' : 'hover:bg-surface-soft dark:hover:bg-gray-800/40' }}">
                                                    <td class="px-4 py-2 font-mono">{{ $item['rjNo'] }}</td>
                                                    <td class="px-4 py-2 whitespace-nowrap text-muted dark:text-gray-400">{{ $item['tgl'] }}</td>
                                                    <td class="px-4 py-2 font-mono text-right text-rose-700 dark:text-rose-300 whitespace-nowrap">
                                                        Rp {{ number_format($item['sisa'], 0, ',', '.') }}
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                        <tfoot class="border-t border-hairline bg-surface-soft dark:bg-gray-800/50 dark:border-gray-700">
                                            <tr>
                                                <td colspan="2" class="px-4 py-2 font-semibold text-muted dark:text-gray-400">Total Sisa</td>
                                                <td class="px-4 py-2 font-mono font-bold text-right text-ink dark:text-white whitespace-nowrap">
                                                    Rp {{ number_format($totalSisa, 0, ',', '.') }}
                                                </td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                        @endif

                        <div class="space-y-2">
                            <div class="flex items-center justify-between gap-2 px-1">
                                <h3 class="text-sm font-semibold tracking-wide uppercase text-muted dark:text-gray-400">
                                    Riwayat Pembayaran{{ $notaDipilih ? ' — Nota ' . $notaDipilih : ' — Semua Nota Pasien' }}
                                </h3>
                                <x-badge variant="gray">{{ count($riwayatBayar) }} pembayaran</x-badge>
                            </div>
                            <div class="overflow-x-auto overflow-y-auto border border-hairline rounded-2xl bg-canvas dark:bg-gray-900 dark:border-gray-700 max-h-[40vh]">
                                @unless ($modeRiwayat)
                                    @include('pages.transaksi.keuangan.pembayaran-piutang-rj.pembayaran-piutang-rj-riwayat-tabel')
                                @endunless
                            </div>
                            <p class="px-4 py-2 text-xs border-t text-muted border-hairline dark:text-gray-400 dark:border-gray-700">
                                Hapus hanya untuk pembayaran dari menu ini (label Piutang) di tahun berjalan, urut dari yang terbaru per nota. Pembayaran kasir dibatalkan lewat Batal Transaksi di kasir RJ — setelah semua pembayaran piutang nota itu dihapus.
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            {{-- FOOTER --}}
            <div class="sticky bottom-0 z-10 px-6 py-4 mt-auto border-t bg-canvas border-hairline dark:bg-gray-900 dark:border-gray-700">
                <div class="flex items-center justify-between gap-3">
                    <div class="text-xs text-muted dark:text-gray-400">
                        Urutan <span class="px-1.5 py-0.5 font-semibold rounded border border-hairline bg-canvas text-body dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">Enter</span>:
                        Tanggal → Cara Bayar → Nominal → Untuk Pembayaran → tombol Proses.
                    </div>
                    <div class="flex justify-end gap-2">
                        <x-secondary-button type="button" wire:click="closeModal"><x-ikon nama="batal" /> Tutup</x-secondary-button>
                        @if (count($baris) > 0)
                            @can('keuangan.pembayaran-piutang-rj.tambah')
                            <x-primary-button type="button" wire:click="siapkanKonfirmasi" x-ref="btnProses"
                                :disabled="(int) $bayar > $totalSisa"
                                wire:loading.attr="disabled" wire:target="siapkanKonfirmasi">
                                <span wire:loading.remove wire:target="siapkanKonfirmasi" class="inline-flex items-center gap-1.5"><x-ikon nama="pembayaran" /> Proses Pembayaran</span>
                                <span wire:loading wire:target="siapkanKonfirmasi"><x-loading /> Memeriksa...</span>
                            </x-primary-button>
                            @endcan
                        @endif
                    </div>
                </div>
            </div>

            {{-- KONFIRMASI — ringkasan alokasi FIFO sebelum uang tercatat --}}
            @if (!empty($pratinjau))
                <div class="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-gray-900/50"
                    x-data
                    x-init="$nextTick(() => $refs.btnYaProses?.focus())">
                    <div class="w-full max-w-lg overflow-hidden border shadow-xl bg-canvas rounded-2xl border-hairline dark:bg-gray-900 dark:border-gray-700">
                        <div class="px-5 py-4 border-b border-hairline dark:border-gray-700">
                            <h3 class="text-base font-semibold text-ink dark:text-gray-100">Konfirmasi Pembayaran Piutang</h3>
                            <p class="mt-0.5 text-sm text-muted dark:text-gray-400">
                                Periksa nominal &amp; nota yang akan lunas sebelum diproses.
                            </p>
                        </div>

                        <div class="px-5 py-4 space-y-3">
                            <div class="flex items-baseline justify-between gap-3">
                                <span class="text-sm text-muted dark:text-gray-400">
                                    {{ $regName }} · {{ count($pratinjau['alokasi']) }} nota
                                </span>
                                <span class="text-2xl font-bold text-brand-green dark:text-brand-lime whitespace-nowrap">
                                    Rp {{ number_format($pratinjau['bayar'], 0, ',', '.') }}
                                </span>
                            </div>

                            <div class="overflow-y-auto border divide-y max-h-64 rounded-xl border-hairline divide-hairline dark:border-gray-700 dark:divide-gray-700">
                                @foreach ($pratinjau['alokasi'] as $row)
                                    <div class="flex items-center justify-between gap-3 px-3 py-2 text-sm" wire:key="pratinjau-piutang-{{ $row['rjNo'] }}">
                                        <div class="text-ink dark:text-gray-200">
                                            <span class="font-mono">RJ {{ $row['rjNo'] }}</span>
                                            <span class="text-xs text-muted dark:text-gray-400">{{ \Illuminate\Support\Str::before($row['tgl'], ' ') }}</span>
                                        </div>
                                        <div class="text-right shrink-0">
                                            <div class="font-mono text-ink dark:text-gray-200">Rp {{ number_format($row['nominal'], 0, ',', '.') }}</div>
                                            @if ($row['sisaSesudah'] === 0)
                                                <x-badge variant="success">LUNAS</x-badge>
                                            @else
                                                <span class="text-xs text-amber-700 dark:text-amber-300">sisa Rp {{ number_format($row['sisaSesudah'], 0, ',', '.') }}</span>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <div class="text-sm text-muted dark:text-gray-400">
                                Cara Bayar: <strong class="text-ink dark:text-gray-200">{{ $pratinjau['cbDesc'] }}</strong>
                                · {{ $tanggal }}
                            </div>
                        </div>

                        <div class="flex justify-end gap-2 px-5 py-4 border-t border-hairline bg-surface-soft dark:bg-gray-800/50 dark:border-gray-700">
                            <x-secondary-button type="button" wire:click="batalKonfirmasi"><x-ikon nama="batal" /> Batal</x-secondary-button>
                            @can('keuangan.pembayaran-piutang-rj.tambah')
                            <x-primary-button type="button" wire:click="prosesBayar" x-ref="btnYaProses"
                                wire:loading.attr="disabled" wire:target="prosesBayar">
                                <span wire:loading.remove wire:target="prosesBayar">Ya, proses &amp; cetak kwitansi</span>
                                <span wire:loading wire:target="prosesBayar"><x-loading /> Memproses...</span>
                            </x-primary-button>
                            @endcan
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </x-modal>

    {{-- JENDELA RIWAYAT — satu nota, dari tombol "Riwayat" di daftar (belum lunas maupun LUNAS lewat
         piutang). Hanya lihat / cetak ulang / hapus salah bayar. --}}
    <x-modal name="pembayaran-piutang-rj-riwayat" size="4xl" focusable>
        <div class="flex flex-col" wire:key="{{ $this->renderKey('modal', ['riwayat', $notaDipilih ?? 'none']) }}">
            <x-modul-dokumen.header judul="Riwayat Pembayaran Nota" jalur="RJ" tutup="closeRiwayat"
                ikon="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01">
                Cetak ulang kwitansi atau hapus pembayaran yang salah. Setelah dihapus, nota kembali menjadi piutang.
                <x-slot:badge>
                    @if (!empty($kepalaRiwayat))
                        <x-badge variant="info">RJ {{ $kepalaRiwayat['rjNo'] }}</x-badge>
                        @if ($kepalaRiwayat['lunas'])
                            <x-badge variant="success">LUNAS</x-badge>
                        @else
                            <x-badge variant="warning">Sisa Rp {{ number_format($kepalaRiwayat['sisa'], 0, ',', '.') }}</x-badge>
                        @endif
                    @endif
                </x-slot:badge>
            </x-modul-dokumen.header>

            <div class="px-4 py-4 space-y-3 bg-surface-soft/70 dark:bg-gray-950/20">
                @if (!empty($kepalaRiwayat))
                    <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1 text-sm">
                        <span class="font-semibold text-ink dark:text-gray-100">{{ $regName ?: '-' }}</span>
                        <span class="font-mono text-muted dark:text-gray-400">{{ $regNo }}</span>
                        <span class="text-muted dark:text-gray-400">Kunjungan {{ $kepalaRiwayat['tgl'] }}</span>
                    </div>
                @endif

                <div class="overflow-hidden border border-hairline rounded-2xl bg-canvas dark:bg-gray-900 dark:border-gray-700">
                    <div class="overflow-x-auto overflow-y-auto max-h-[55vh]">
                        @if ($modeRiwayat)
                            @include('pages.transaksi.keuangan.pembayaran-piutang-rj.pembayaran-piutang-rj-riwayat-tabel')
                        @endif
                    </div>
                </div>

                <p class="text-xs text-muted dark:text-gray-400">
                    Hapus hanya untuk pembayaran dari menu piutang (label Piutang) di tahun berjalan, urut dari yang terbaru, dan bagi
                    pemegang hak hapus. Pembayaran kasir dibatalkan lewat Batal Transaksi kasir RJ; baris Kapitasi dibatalkan per proses
                    di Riwayat Pelunasan halaman Pelunasan Kapitasi BPJS.
                </p>
            </div>

            <div class="flex justify-end px-6 py-4 border-t bg-canvas border-hairline dark:bg-gray-900 dark:border-gray-700">
                <x-secondary-button type="button" wire:click="closeRiwayat"><x-ikon nama="batal" /> Tutup</x-secondary-button>
            </div>
        </div>
    </x-modal>
</div>
