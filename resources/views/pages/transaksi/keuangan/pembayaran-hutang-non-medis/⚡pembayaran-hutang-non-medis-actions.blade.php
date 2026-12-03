<?php

/**
 * Pembayaran Hutang Non-Medis — Modal Proses Pembayaran.
 *
 * Kembar modul Pembayaran Hutang PBF, memakai tabel/sequence *NONS sendiri
 * (cashout & payment non-medis terpisah dari medis).
 *
 * Equivalent dgn Oracle Forms procedure post_transaksi_angsuran:
 *   1. Validasi: bayar <= total sisa hutang nota terpilih
 *   2. INSERT 1x SKTXN_CASHOUTHDRNONS (master cashout)
 *   3. Loop nota terpilih (check_boxstatus='1') urut VCOUNT (urutan klik user):
 *        - Kalau bayar >= sisa nota: bayar full → INSERT cashoutdtlnons + rcvpaymentnons,
 *          UPDATE rcvhdrnons.rcv_status='L', kurangi bayar
 *        - Kalau bayar < sisa nota & bayar > 0: bayar partial (cicilan) → INSERT
 *          cashoutdtlnons + rcvpaymentnons dgn nominal sisa bayar, status tetap 'H', habiskan
 *   4. Reset check_boxstatus='0' & vcount=null untuk supplier ini
 *
 * Pola tampilan & langkah port sirus (ec58a28d7 + 7070a9287, tanpa bagian DP/topup & shift —
 * siklik tak punya tabel DP supplier dan kas keluar tak bershift): daftar nota yang diproses
 * (klik = riwayat pembayarannya), nominal > sisa langsung merah, dan dialog konfirmasi alokasi
 * sebelum menulis. Sisa selalu dihitung ulang dari DB.
 *
 * Hapus salah bayar = hapus SATU kas keluar UTUH beserta seluruh nota yang ditutupnya
 * (jurnal "BAYAR RCV CASH OUT" membaca header kas keluar — menghapus sebagian akan membuat kas
 * dan hutang tak cocok). Angsuran awal dibatalkan lewat menu penerimaan, bukan di sini.
 * Hak: permission halaman `keuangan.pembayaran-hutang-non-medis.hapus` (Role Control), tahun berjalan.
 */

use Livewire\Component;
use Livewire\Attributes\Authorize;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\QueryException;
use App\Http\Traits\WithRenderVersioning\WithRenderVersioningTrait;
use App\Support\Keuangan\SaldoDpSupplier;

new class extends Component {
    use WithRenderVersioningTrait;

    /** Hapus salah bayar — kolom Hapus halaman ini di Role Control. */
    private const IZIN_HAPUS_BAYAR = 'keuangan.pembayaran-hutang-non-medis.hapus';

    #[Locked] // kunci record: hanya diisi event pembuka modal
    public ?string $suppId   = null;
    public ?string $suppName = null;
    public int     $sisaChecked = 0;
    public int     $jumlah  = 0;
    /** Nota terpilih urut VCOUNT — hanya tampilan. */
    public array   $baris = [];
    /** rcv_no yang riwayatnya sedang dibuka — dimuat saat diklik. */
    public ?string $notaDipilih = null;
    /** Pembayaran yang sudah masuk untuk nota dipilih (hanya tampil), terbaru di atas. */
    public array   $riwayatBayar = [];
    /** Jendela Riwayat Bayar per supplier (termasuk nota yang sudah Lunas) — hanya tampilan. */
    public array   $riwayatKas = [];
    public bool    $modeRiwayat = false;

    public ?string $tanggal     = null;
    public ?string $cbId        = null;
    public ?string $keterangan  = null;
    public ?int    $bayar       = null;
    /**
     * 'kas' | 'dp' — sumber dana (port sirus fc1db3308). KAS → cashout_value; SALDO DP → cashout_value NULL
     * + cashout_value_topup (jurnal "TOPUP": uang muka 1153 → hutang, kas tak berubah). Tidak dicampur dalam
     * satu kas keluar. cb_id NOT NULL → untuk DP diisi cara bayar setoran DP terakhir supplier.
     */
    public string  $sumberDana  = 'kas';
    /** Saldo DP supplier saat modal dibuka — tampilan; dihitung ulang saat menulis. */
    public int     $saldoDp     = 0;
    /** Pratinjau alokasi untuk dialog konfirmasi — kosong = dialog tertutup. Hanya tampilan. */
    public array   $pratinjau   = [];

    public array $renderVersions = [];

    public function mount(): void
    {
        $this->registerAreas(['modal']);
    }

    /* ── Open modal ── */
    #[On('hutang-non.openProsesBayar')]
    public function openProsesBayar(string $suppId, string $suppName, float $sisaChecked = 0, int $jumlah = 0): void
    {
        $this->resetFormFields();
        $this->suppId   = $suppId;
        $this->suppName = $suppName;

        $nota = $this->ambilNotaTerpilih();
        if ($nota->isEmpty()) {
            $this->dispatch('toast', type: 'info', message: 'Tidak ada nota terpilih dengan sisa hutang.');
            $this->dispatch('hutang-non.paid');
            return;
        }

        $this->isiBaris($nota);
        if (count($this->baris) === 1) {
            $this->pilihNota($this->baris[0]['rcvNo']);
        }

        $this->tanggal    = Carbon::now()->format('d/m/Y H:i:s');
        $this->saldoDp    = $this->hitungSaldoDp();
        // Saldo DP ada → dipakai dulu (sampai habis / sampai sisa hutang); sisanya bayar kas berikutnya.
        $this->sumberDana = $this->saldoDp > 0 ? 'dp' : 'kas';
        $this->bayar      = $this->nominalDefault();
        $this->keterangan = '';
        $this->incrementVersion('modal');
        $this->dispatch('open-modal', name: 'pembayaran-hutang-non-medis-actions');
        $this->dispatch('focus-bayar-tanggal');
    }

    /* ── Riwayat Bayar per supplier — jalan ke Hapus salah bayar untuk nota yang sudah LUNAS ──
     | Jendela Proses Pembayaran hanya memuat nota berstatus Hutang yang dicentang, jadi pembayaran yang
     | melunasi semua notanya tak terjangkau dari sana. Di sini: semua kas keluar supplier tahun berjalan.
     | Port sirus 489539cda (pola tombol Riwayat di Pembayaran Piutang RJ). */
    #[On('hutang-non.openRiwayat')]
    public function bukaRiwayat(string $suppId, string $suppName): void
    {
        $this->resetFormFields();
        $this->suppId = $suppId;
        $this->suppName = $suppName;
        $this->modeRiwayat = true;
        $this->riwayatKas = $this->ambilRiwayatKas();
        $this->dispatch('open-modal', name: 'riwayat-hutang-non-medis');
    }

    public function tutupRiwayat(): void
    {
        $this->resetFormFields();
        $this->dispatch('close-modal', name: 'riwayat-hutang-non-medis');
    }

    /** Kas keluar pembayaran hutang supplier ini, tahun berjalan, terbaru di atas. */
    protected function ambilRiwayatKas(): array
    {
        $kas = DB::table('sktxn_cashouthdrnons as h')
            ->leftJoin('skacc_carabayars as cb', 'cb.cb_id', '=', 'h.cb_id')
            ->leftJoin('skmst_kasirs as k', 'k.kasir_id', '=', 'h.kasir_id')
            ->select([
                'h.cashout_no', 'h.cb_id', 'cb.cb_desc', 'h.cashout_desc', 'h.kasir_id', 'k.kasir_name',
                DB::raw("to_char(h.cashout_date,'dd/mm/yyyy hh24:mi:ss') as tgl"),
                DB::raw('NVL(h.cashout_value,0) + NVL(h.cashout_value_topup,0) as nilai'),
                DB::raw('NVL(h.cashout_value_topup,0) as nilai_dp'),
            ])
            ->where('h.supp_id', $this->suppId)
            ->whereRaw("h.cashout_date >= TRUNC(SYSDATE,'YYYY')")
            ->orderByDesc('h.cashout_date')
            ->orderByDesc('h.cashout_no')
            ->get();

        $nota = DB::table('sktxn_cashoutdtlnons as d')
            ->join('sktxn_rcvhdrnons as r', 'r.rcv_no', '=', 'd.rcv_no')
            ->whereIn('d.cashout_no', $kas->pluck('cashout_no')->all() ?: [-1])
            ->get(['d.cashout_no', 'd.rcv_no', 'r.rcv_status'])
            ->groupBy('cashout_no');

        return $kas->map(function ($row) use ($nota) {
            $daftar = ($nota[$row->cashout_no] ?? collect())->unique('rcv_no');

            return [
                'cashoutNo'    => (int) $row->cashout_no,
                'tgl'          => (string) $row->tgl,
                'cbDesc'       => (float) $row->nilai_dp > 0 ? 'Saldo DP' : (string) ($row->cb_desc ?? $row->cb_id ?? ''),
                'petugas'      => (string) ($row->kasir_name ?? ($row->kasir_id ?? '')),
                'nominal'      => (int) round((float) $row->nilai),
                'nota'         => $daftar->map(fn ($n) => $n->rcv_no . ($n->rcv_status === 'L' ? ' (Lunas)' : ''))->values()->all(),
                'angsuranAwal' => str_starts_with((string) ($row->cashout_desc ?? ''), 'Angsuran Awal'),
                'bolehHapus'   => $daftar->isNotEmpty() && $this->bolehHapusPembayaran((string) $row->tgl, (string) ($row->cashout_desc ?? '')),
            ];
        })->all();
    }

    /* ── Riwayat per nota (klik baris nota) ── */
    public function pilihNota(string $rcvNo): void
    {
        $ada = collect($this->baris)->contains(fn ($item) => $item['rcvNo'] === $rcvNo);
        if (!$ada || ($this->notaDipilih === $rcvNo && count($this->baris) > 1)) {
            $this->notaDipilih = null;
            $this->riwayatBayar = [];
            return;
        }

        $this->notaDipilih = $rcvNo;
        $this->riwayatBayar = $this->ambilRiwayatBayar($rcvNo);
    }

    protected function nominalDefault(): int
    {
        return $this->sumberDana === 'dp' ? min($this->saldoDp, $this->sisaChecked) : $this->sisaChecked;
    }

    public function updatedSumberDana(): void
    {
        $this->sumberDana = $this->sumberDana === 'dp' && $this->saldoDp > 0 ? 'dp' : 'kas';
        $this->bayar = $this->nominalDefault();
        $this->resetErrorBag(['bayar', 'cbId']);
    }

    /** Saldo DP supplier — satu rumus di SaldoDpSupplier (setor − terpakai + opname). */
    protected function hitungSaldoDp(): int
    {
        return $this->suppId ? SaldoDpSupplier::saldo(SaldoDpSupplier::JENIS_NON_MEDIS, $this->suppId) : 0;
    }

    /* ── LOV Listener ── */
    #[On('lov.selected.hutang-non-cb')]
    public function onCbSelected(string $target, ?array $payload): void
    {
        $this->cbId = $payload['cb_id'] ?? null;
        $this->dispatch('focus-bayar-nominal');
    }

    public function setTanggalSekarang(): void
    {
        $this->tanggal = Carbon::now()->format('d/m/Y H:i:s');
    }

    /* ── Cek nominal langsung (sync saat blur) — tak perlu menunggu ditolak server ── */
    public function updatedBayar(): void
    {
        $this->resetErrorBag('bayar');
        if ((int) $this->bayar > $this->sisaChecked) {
            $this->addError('bayar', 'Melebihi total sisa hutang Rp ' . number_format($this->sisaChecked, 0, ',', '.') . '.');
        } elseif ($this->sumberDana === 'dp' && (int) $this->bayar > $this->saldoDp) {
            $this->addError('bayar', 'Melebihi saldo DP Rp ' . number_format($this->saldoDp, 0, ',', '.') . '.');
        }
    }

    protected function rules(): array
    {
        return [
            'suppId'  => 'required|string',
            'tanggal' => 'required|date_format:d/m/Y H:i:s',
            'cbId'    => $this->sumberDana === 'dp' ? 'nullable' : 'required|string|exists:skacc_carabayars,cb_id',
            'bayar'   => 'required|integer|min:1',
            'sumberDana' => 'required|in:kas,dp',
        ];
    }

    protected function messages(): array
    {
        return [
            'suppId.required'     => 'Supplier tidak terdeteksi.',
            'tanggal.required'    => 'Tanggal wajib diisi.',
            'tanggal.date_format' => 'Format tanggal harus dd/mm/yyyy hh:mm:ss.',
            'cbId.required'       => 'Cara bayar wajib dipilih.',
            'cbId.exists'         => 'Cara bayar tidak valid.',
            'bayar.required'      => 'Nominal bayar wajib diisi.',
            'bayar.min'           => 'Nominal bayar minimal Rp 1.',
        ];
    }

    /**
     * Langkah 1 Proses: validasi + hitung pratinjau alokasi (urutan klik) dari DB tanpa menulis,
     * lalu tampilkan dialog konfirmasi — salah ketik nominal terlihat sebelum uang tercatat.
     */
    #[Authorize('keuangan.pembayaran-hutang-non-medis.tambah')]
    public function siapkanKonfirmasi(): void
    {

        $this->validate();

        $nota = $this->ambilNotaTerpilih();
        if ($nota->isEmpty()) {
            $this->dispatch('toast', type: 'error', message: 'Semua nota terpilih sudah lunas / diproses user lain.');
            return;
        }

        $totalKini = (int) $nota->sum('sisa');
        $bayar = (int) $this->bayar;
        if ($bayar > $totalKini) {
            $this->addError('bayar', 'Melebihi total sisa hutang Rp ' . number_format($totalKini, 0, ',', '.') . '.');
            return;
        }

        if ($this->sumberDana === 'dp') {
            $this->saldoDp = $this->hitungSaldoDp();
            if ($bayar > $this->saldoDp) {
                $this->addError('bayar', 'Melebihi saldo DP Rp ' . number_format($this->saldoDp, 0, ',', '.') . '.');
                return;
            }
        }

        $sisaBayar = $bayar;
        $alokasi = [];
        foreach ($nota as $row) {
            if ($sisaBayar <= 0) {
                break;
            }
            $nominal = min($sisaBayar, (int) $row->sisa);
            $alokasi[] = [
                'rcvNo'       => (string) $row->rcv_no,
                'urut'        => $row->vcount,
                'nominal'     => $nominal,
                'sisaSesudah' => (int) $row->sisa - $nominal,
            ];
            $sisaBayar -= $nominal;
        }

        $this->pratinjau = [
            'bayar'     => $bayar,
            'totalSisa' => $totalKini,
            'cbDesc'    => $this->sumberDana === 'dp'
                ? 'Saldo DP (sisa Rp ' . number_format($this->saldoDp - $bayar, 0, ',', '.') . ')'
                : (DB::table('skacc_carabayars')->where('cb_id', $this->cbId)->value('cb_desc') ?? $this->cbId),
            'alokasi'   => $alokasi,
        ];
    }

    public function batalKonfirmasi(): void
    {
        $this->pratinjau = [];
        $this->dispatch('focus-bayar-nominal');
    }

    /* ── Langkah 2: tulis ── */
    #[Authorize('keuangan.pembayaran-hutang-non-medis.tambah')]
    public function prosesBayar(): void
    {

        $this->validate();
        $this->pratinjau = [];

        $bayar = (int) $this->bayar;

        // Resolve kasir_id dari USERS.kasir_id
        $kasirId = auth()->user()->kasir_id ?? null;
        if ($kasirId) {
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

        $tanggalDb = "to_date('{$this->tanggal}','dd/mm/yyyy hh24:mi:ss')";

        $totalDibayarkan = 0;
        $notaLunas = 0;
        $notaCicilan = 0;

        try {
            DB::transaction(function () use ($kasirId, $tanggalDb, &$totalDibayarkan, &$notaLunas, &$notaCicilan, $bayar) {
                // Re-fetch nota terpilih dgn lock, urut VCOUNT (urutan klik user)
                $nota = $this->ambilNotaTerpilih(true);

                if ($nota->isEmpty()) {
                    throw new \RuntimeException('Tidak ada nota yang ditandai untuk dibayar (check_boxstatus=1).');
                }

                $totalKini = (int) $nota->sum('sisa');
                if ($bayar > $totalKini) {
                    throw new \RuntimeException('Nominal bayar (Rp ' . number_format($bayar, 0, ',', '.')
                        . ') melebihi total sisa hutang nota terpilih (Rp ' . number_format($totalKini, 0, ',', '.') . ').');
                }

                $pakaiDp = $this->sumberDana === 'dp';
                $cbId = $this->cbId;
                if ($pakaiDp) {
                    // Kunci supplier: dua petugas tak bisa memakai saldo DP yang sama bersamaan.
                    DB::table('skmst_suppliers')->where('supp_id', $this->suppId)->lockForUpdate()->first(['supp_id']);
                    $saldo = $this->hitungSaldoDp();
                    if ($bayar > $saldo) {
                        throw new \RuntimeException('Saldo DP tinggal Rp ' . number_format($saldo, 0, ',', '.') . ' — kurang dari nominal bayar.');
                    }
                    // cb_id NOT NULL: cara bayar setoran DP terakhir supplier (jurnal kas mengabaikannya).
                    $cbId = DB::table('sktxn_cashouthdrtopupnons')->where('supp_id', $this->suppId)
                        ->orderByDesc('cashout_date')->value('cb_id');
                    if (!$cbId) {
                        throw new \RuntimeException('Supplier ini belum pernah setor DP.');
                    }
                }

                // Insert master cashout (1x)
                $cashoutNo = (int) DB::selectOne('SELECT cashoutnon_seq.nextval AS val FROM dual')->val;
                $desc = 'Angsuran Atas Nama "' . $this->suppName . '"'
                    . ($pakaiDp ? ' (DP)' : '')
                    . (!empty($this->keterangan) ? ' - ' . $this->keterangan : '');

                DB::table('sktxn_cashouthdrnons')->insert([
                    'cb_id'         => $cbId,
                    'cashout_no'    => $cashoutNo,
                    'cashout_date'  => DB::raw($tanggalDb),
                    'cashout_desc'  => mb_substr($desc, 0, 400),
                    'cashout_value' => $pakaiDp ? null : $bayar,
                    'cashout_value_topup' => $pakaiDp ? $bayar : null,
                    'kasir_id'      => $kasirId,
                    'supp_id'       => $this->suppId,
                ]);

                $sisaBayar = $bayar;

                foreach ($nota as $row) {
                    if ($sisaBayar <= 0) break;

                    $rcvNo = $row->rcv_no;
                    $sisaNota = (int) $row->sisa;

                    if ($sisaBayar >= $sisaNota) {
                        // Bayar full → lunas
                        $nominalBayar = $sisaNota;
                        $rcvStatusBaru = 'L';
                        $payDateRaw = DB::raw($tanggalDb);
                        $notaLunas++;
                    } else {
                        // Bayar partial → cicilan, status tetap H
                        $nominalBayar = $sisaBayar;
                        $rcvStatusBaru = 'H';
                        $payDateRaw = null;
                        $notaCicilan++;
                    }

                    DB::table('sktxn_rcvpaymentnons')->insert([
                        'rcvp_no'    => DB::raw('rcvpnon_seq.nextval'),
                        'rcv_no'     => $rcvNo,
                        'rcvp_date'  => DB::raw($tanggalDb),
                        'rcvp_value' => $nominalBayar,
                    ]);

                    DB::table('sktxn_cashoutdtlnons')->insert([
                        'cashout_no'  => $cashoutNo,
                        'rcv_no'      => $rcvNo,
                        'cashout_dtl' => DB::raw('codtlnon_seq.nextval'),
                    ]);

                    $updateData = ['rcv_status' => $rcvStatusBaru];
                    if ($payDateRaw !== null) {
                        $updateData['pay_date'] = $payDateRaw;
                    }

                    DB::table('sktxn_rcvhdrnons')
                        ->where('rcv_no', $rcvNo)
                        ->update($updateData);

                    $totalDibayarkan += $nominalBayar;
                    $sisaBayar -= $nominalBayar;
                }

                // Reset check_boxstatus & vcount untuk supplier (ekuivalen "menetralkan transaksi")
                DB::table('sktxn_rcvhdrnons')
                    ->where('supp_id', $this->suppId)
                    ->update([
                        'check_boxstatus' => '0',
                        'vcount'          => null,
                    ]);
            });

            $msg = "Pembayaran Rp " . number_format($totalDibayarkan, 0, ',', '.') . ($this->sumberDana === 'dp' ? ' dari saldo DP' : '') . " berhasil. ";
            $msg .= "{$notaLunas} nota lunas";
            if ($notaCicilan > 0) $msg .= ", {$notaCicilan} nota cicilan";
            $msg .= '.';

            $this->dispatch('toast', type: 'success', message: $msg);
            $this->closeModal();
            $this->dispatch('hutang-non.paid');
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        } catch (QueryException $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal: ' . $e->getMessage());
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal memproses pembayaran: ' . $e->getMessage());
        }
    }

    public function closeModal(): void
    {
        $this->resetFormFields();
        $this->dispatch('close-modal', name: 'pembayaran-hutang-non-medis-actions');
        $this->resetVersion();
    }

    protected function resetFormFields(): void
    {
        $this->reset(['suppId', 'suppName', 'sisaChecked', 'jumlah', 'baris', 'notaDipilih', 'riwayatBayar', 'riwayatKas', 'modeRiwayat',
            'tanggal', 'cbId', 'keterangan', 'bayar', 'pratinjau', 'sumberDana', 'saldoDp']);
        $this->resetValidation();
    }

    /* ── Data ── */

    /**
     * Nota tercentang supplier ini (status H) urut VCOUNT, beserta total/titipan/sisa yang dihitung
     * ulang dari DB. Rumus total sama dengan daftar: detail diskon kaskade − diskon + PPN + materai.
     * $kunci = true → header dikunci (dipakai di dalam transaksi tulis).
     */
    protected function ambilNotaTerpilih(bool $kunci = false): Collection
    {
        if (!$this->suppId) {
            return collect();
        }

        $query = DB::table('sktxn_rcvhdrnons')
            ->select([
                'rcv_no', 'vcount',
                DB::raw("to_char(rcv_date,'dd/mm/yyyy') as rcv_date_display"),
                DB::raw("to_char(due_date,'dd/mm/yyyy') as due_date_display"),
                'rcv_desc',
                DB::raw('NVL(rcv_diskon,0) as rcv_diskon'),
                DB::raw('NVL(rcv_ppn,0) as rcv_ppn'),
                DB::raw("NVL(rcv_ppn_status,'1') as rcv_ppn_status"),
                DB::raw('NVL(rcv_materai,0) as rcv_materai'),
            ])
            ->where('supp_id', $this->suppId)
            ->where('rcv_status', 'H')
            ->where('check_boxstatus', '1')
            ->orderBy('vcount')
            ->orderBy('rcv_no');

        if ($kunci) {
            $query->lockForUpdate();
        }

        $headers = $query->get();
        if ($headers->isEmpty()) {
            return collect();
        }

        $rcvNos = $headers->pluck('rcv_no')->all();

        $totalDetailMap = DB::table('sktxn_rcvdtlnons')
            ->select('rcv_no', DB::raw("
                NVL(SUM(
                    (NVL(qty,0)*NVL(cost_price,0))
                    - ((NVL(qty,0)*NVL(cost_price,0)) * NVL(dtl_persen,0)/100)
                    - NVL(dtl_diskon,0)
                    - (((NVL(qty,0)*NVL(cost_price,0))
                        - ((NVL(qty,0)*NVL(cost_price,0)) * NVL(dtl_persen,0)/100)
                        - NVL(dtl_diskon,0))
                      * NVL(dtl_persen1,0)/100)
                    - NVL(dtl_diskon1,0)
                ),0) as total_detail"))
            ->whereIn('rcv_no', $rcvNos)
            ->groupBy('rcv_no')
            ->pluck('total_detail', 'rcv_no');

        $titipanMap = DB::table('sktxn_rcvpaymentnons')
            ->select('rcv_no', DB::raw('NVL(SUM(rcvp_value),0) as titipan'))
            ->whereIn('rcv_no', $rcvNos)
            ->groupBy('rcv_no')
            ->pluck('titipan', 'rcv_no');

        return $headers->map(function ($hdr) use ($totalDetailMap, $titipanMap) {
            $setelahDiskon = (float) ($totalDetailMap[$hdr->rcv_no] ?? 0) - (float) $hdr->rcv_diskon;
            $ppn = ((string) $hdr->rcv_ppn_status) === '1'
                ? ($setelahDiskon * (float) $hdr->rcv_ppn) / 100
                : 0;
            // Int rupiah sejak awal — selisih sub-1 rupiah kaskade PPN/diskon bikin status nyangkut di 'H'.
            $hdr->total   = (int) round($setelahDiskon + $ppn + (float) $hdr->rcv_materai);
            $hdr->titipan = (int) round((float) ($titipanMap[$hdr->rcv_no] ?? 0));
            $hdr->sisa    = $hdr->total - $hdr->titipan;
            $hdr->vcount  = $hdr->vcount !== null ? (int) $hdr->vcount : null;

            return $hdr;
        })->filter(fn ($hdr) => $hdr->sisa > 0)->values();
    }

    protected function isiBaris(Collection $nota): void
    {
        $this->baris = $nota->map(fn ($row) => [
            'rcvNo'   => (string) $row->rcv_no,
            'urut'    => $row->vcount,
            'tgl'     => (string) ($row->rcv_date_display ?? ''),
            'tempo'   => (string) ($row->due_date_display ?? ''),
            'ket'     => (string) ($row->rcv_desc ?? ''),
            'total'   => (int) $row->total,
            'titipan' => (int) $row->titipan,
            'sisa'    => (int) $row->sisa,
        ])->all();

        $this->sisaChecked = (int) $nota->sum('sisa');
        $this->jumlah = count($this->baris);
    }

    /**
     * Riwayat pembayaran satu nota dari rcvpayments (sumber titipan), terbaru di atas.
     * Cara bayar & petugas diambil dari kas keluar pasangannya (cashoutdtls rcv_no + cashout_date
     * sama — rcvpayments tak menyimpan cashout_no/kasir); pembayaran lama tanpa pasangan tetap tampil.
     */
    protected function ambilRiwayatBayar(string $rcvNo): array
    {
        $bayar = DB::table('sktxn_rcvpaymentnons')
            ->select([
                'rcvp_no', 'rcvp_value',
                DB::raw("to_char(rcvp_date,'dd/mm/yyyy hh24:mi:ss') as tgl"),
            ])
            ->where('rcv_no', $rcvNo)
            ->orderByDesc('rcvp_date')
            ->orderByDesc('rcvp_no')
            ->get();

        $cashout = DB::table('sktxn_cashoutdtlnons as d')
            ->join('sktxn_cashouthdrnons as h', 'h.cashout_no', '=', 'd.cashout_no')
            ->leftJoin('skacc_carabayars as cb', 'cb.cb_id', '=', 'h.cb_id')
            ->leftJoin('skmst_kasirs as k', 'k.kasir_id', '=', 'h.kasir_id')
            ->select([
                DB::raw("to_char(h.cashout_date,'dd/mm/yyyy hh24:mi:ss') as tgl"),
                'h.cashout_no', 'h.cb_id', 'cb.cb_desc', 'h.cashout_desc', 'h.kasir_id', 'k.kasir_name',
                DB::raw('NVL(h.cashout_value_topup,0) as nilai_dp'),
            ])
            ->where('d.rcv_no', $rcvNo)
            ->get()
            ->groupBy('tgl');

        // Nota lain yang ikut ditutup kas keluar yang sama — untuk pesan konfirmasi hapus.
        $notaSekas = DB::table('sktxn_cashoutdtlnons')
            ->whereIn('cashout_no', $cashout->flatten()->pluck('cashout_no')->unique()->values()->all() ?: [-1])
            ->get(['cashout_no', 'rcv_no'])
            ->groupBy('cashout_no')
            ->map(fn ($baris) => $baris->pluck('rcv_no')->map(fn ($no) => (string) $no)->unique()->values()->all());

        return $bayar->map(function ($row) use ($cashout, $notaSekas) {
            $pasangan = $cashout->get($row->tgl)?->first();
            $cashoutNo = (string) ($pasangan->cashout_no ?? '');

            return [
                'id'           => (int) $row->rcvp_no,
                'tgl'          => (string) $row->tgl,
                'nominal'      => (int) round((float) $row->rcvp_value),
                'petugas'      => (string) ($pasangan->kasir_name ?? ($pasangan->kasir_id ?? '')),
                'cashoutNo'    => $cashoutNo,
                'cbId'         => (float) ($pasangan->nilai_dp ?? 0) > 0 ? '' : (string) ($pasangan->cb_id ?? ''),
                'cbDesc'       => (float) ($pasangan->nilai_dp ?? 0) > 0 ? 'Saldo DP' : (string) ($pasangan->cb_desc ?? ''),
                'notaSekas'    => $cashoutNo !== '' ? ($notaSekas[$cashoutNo] ?? []) : [],
                'angsuranAwal' => str_starts_with((string) ($pasangan->cashout_desc ?? ''), 'Angsuran Awal'),
                'bolehHapus'   => $cashoutNo !== ''
                    && $this->bolehHapusPembayaran((string) $row->tgl, (string) ($pasangan->cashout_desc ?? '')),
            ];
        })->all();
    }

    protected function bolehHapusPembayaran(string $tanggal, string $keterangan): bool
    {
        if (!Gate::allows(self::IZIN_HAPUS_BAYAR)) {
            return false;
        }
        if (str_starts_with($keterangan, 'Angsuran Awal')) {
            return false; // dibatalkan lewat menu penerimaan (batal posting)
        }
        try {
            return Carbon::createFromFormat('d/m/Y H:i:s', $tanggal)->year === (int) now()->year;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Hapus satu kas keluar (salah bayar) beserta pasangan rcvpayments di SETIAP nota yang
     * ditutupnya. rcvpayments tak menyimpan cashout_no, jadi pasangan = rcv_no + tanggal-jam
     * yang sama dengan cashout_date, satu per nota, Σ = cashout_value (lihat pilihPasanganBayar) —
     * kalau tak bisa dipastikan (data lama Forms), ditolak daripada menghapus baris yang salah.
     */
    public function hapusPembayaran(int $cashoutNo): void
    {
        Gate::authorize(self::IZIN_HAPUS_BAYAR);

        try {
            $hasil = DB::transaction(function () use ($cashoutNo) {
                $kas = DB::table('sktxn_cashouthdrnons')->where('cashout_no', $cashoutNo)->lockForUpdate()->first([
                    'cashout_no', 'supp_id', 'cashout_desc', 'cb_id',
                    DB::raw('NVL(cashout_value,0) + NVL(cashout_value_topup,0) as nilai'),
                    DB::raw('NVL(cashout_value_topup,0) as nilai_dp'),
                    DB::raw("to_char(cashout_date,'dd/mm/yyyy hh24:mi:ss') as tgl"),
                ]);
                if (!$kas || (string) $kas->supp_id !== (string) $this->suppId) {
                    throw new \RuntimeException('Data pembayaran tidak ditemukan.');
                }
                if (!$this->bolehHapusPembayaran((string) $kas->tgl, (string) ($kas->cashout_desc ?? ''))) {
                    throw new \RuntimeException('Pembayaran ini tidak boleh dihapus (angsuran awal, beda tahun, atau Anda tidak berwenang).');
                }

                $notaList = DB::table('sktxn_cashoutdtlnons')->where('cashout_no', $cashoutNo)->pluck('rcv_no')
                    ->map(fn ($no) => (string) $no)->unique()->values()->all();
                if (empty($notaList) || ($this->notaDipilih !== null && !in_array($this->notaDipilih, $notaList, true))) {
                    throw new \RuntimeException('Kas keluar ini tidak terhubung ke nota yang dipilih.');
                }

                DB::table('sktxn_rcvhdrnons')->whereIn('rcv_no', $notaList)->lockForUpdate()->get(['rcv_no']);

                $pasangan = DB::table('sktxn_rcvpaymentnons')
                    ->whereIn('rcv_no', $notaList)
                    ->whereRaw("to_char(rcvp_date,'dd/mm/yyyy hh24:mi:ss') = ?", [$kas->tgl])
                    ->get(['rcvp_no', 'rcv_no', 'rcvp_value']);

                $dipilih = $this->pilihPasanganBayar($pasangan, $notaList, (int) round((float) $kas->nilai));
                if ($dipilih === null) {
                    throw new \RuntimeException('Pasangan pembayaran per nota tidak bisa dipastikan (data lama) — tidak dihapus. Hubungi admin.');
                }

                DB::table('sktxn_rcvpaymentnons')->whereIn('rcvp_no', $dipilih)->delete();
                DB::table('sktxn_cashoutdtlnons')->where('cashout_no', $cashoutNo)->delete();
                DB::table('sktxn_cashouthdrnons')->where('cashout_no', $cashoutNo)->delete();
                // Uang dicabut → nota yang tadinya lunas kembali menjadi hutang.
                DB::table('sktxn_rcvhdrnons')->whereIn('rcv_no', $notaList)->where('rcv_status', 'L')
                    ->update(['rcv_status' => 'H', 'pay_date' => null]);

                return ['nilai' => (int) round((float) $kas->nilai), 'dp' => (int) round((float) $kas->nilai_dp), 'nota' => $notaList, 'kas' => $kas];
            });
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
            return;
        } catch (QueryException $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal menghapus pembayaran: ' . $e->getMessage());
            return;
        }

        Log::info('Hapus pembayaran hutang non-medis (salah bayar)', [
            'cashout_no' => $cashoutNo,
            'nilai'      => $hasil['nilai'],
            'nota'       => $hasil['nota'],
            'tanggal'    => $hasil['kas']->tgl,
            'cb_id'      => $hasil['kas']->cb_id,
            'user'       => auth()->user()?->myuser_code,
        ]);

        // Segarkan nota, riwayat, dan daftar di halaman (tanpa mengosongkan supplier).
        // Nota yang dibuka kembali jadi H tapi belum tercentang → tak masuk daftar modal sampai dicentang.
        $nota = $this->ambilNotaTerpilih();
        $this->isiBaris($nota);
        $this->saldoDp = $this->hitungSaldoDp();
        $this->bayar = $this->nominalDefault();
        $this->resetErrorBag('bayar');
        $this->riwayatBayar = $this->notaDipilih ? $this->ambilRiwayatBayar($this->notaDipilih) : [];
        if ($this->modeRiwayat) {
            $this->riwayatKas = $this->ambilRiwayatKas();
        }
        $this->dispatch('hutang-non.refresh');
        $this->dispatch('toast', type: 'success', message: 'Pembayaran Rp ' . number_format($hasil['nilai'], 0, ',', '.')
            . ' (' . count($hasil['nota']) . ' nota) dihapus. '
            . ($hasil['dp'] > 0 ? 'Saldo DP supplier kembali Rp ' . number_format($hasil['dp'], 0, ',', '.') . '.' : 'Saldo kas pada tanggal bayar tersebut ikut berubah.'));
    }

    /**
     * Pilih satu baris rcvpayments per nota (sama tanggal-jam dengan kas keluar) yang jumlahnya
     * = nilai kas keluar. Bila satu nota punya >1 kandidat (dua pembayaran di detik yang sama),
     * dicoba semua kombinasi; diterima hanya bila setiap kombinasi yang cocok memilih NOMINAL yang sama
     * per nota (baris bernominal sama setara — menghapus yang mana pun hasilnya identik).
     * Mengembalikan daftar rcvp_no, atau null bila tak bisa dipastikan.
     */
    protected function pilihPasanganBayar(Collection $pasangan, array $notaList, int $nilai): ?array
    {
        $kandidat = [];
        foreach ($notaList as $rcvNo) {
            $barisNota = $pasangan->filter(fn ($row) => (string) $row->rcv_no === (string) $rcvNo)->values();
            if ($barisNota->isEmpty()) {
                return null;
            }
            $kandidat[] = $barisNota->all();
        }

        $kombinasi = [[]];
        foreach ($kandidat as $pilihan) {
            $baru = [];
            foreach ($kombinasi as $awal) {
                foreach ($pilihan as $row) {
                    $baru[] = array_merge($awal, [$row]);
                }
            }
            if (count($baru) > 512) {
                return null;
            }
            $kombinasi = $baru;
        }

        $cocok = array_values(array_filter($kombinasi,
            fn ($set) => (int) round(array_sum(array_map(fn ($row) => (float) $row->rcvp_value, $set))) === $nilai));
        if (empty($cocok)) {
            return null;
        }

        $polaNominal = fn ($set) => implode('|', array_map(fn ($row) => $row->rcv_no . '=' . (int) round((float) $row->rcvp_value), $set));
        $acuan = $polaNominal($cocok[0]);
        foreach ($cocok as $set) {
            if ($polaNominal($set) !== $acuan) {
                return null;
            }
        }

        return array_map(fn ($row) => $row->rcvp_no, $cocok[0]);
    }
};
?>

<div>
    <x-modal name="pembayaran-hutang-non-medis-actions" size="full" height="full" focusable>
        <div class="flex flex-col min-h-[calc(100vh-8rem)]"
            wire:key="{{ $this->renderKey('modal', [$suppId]) }}"
            x-data
            x-on:focus-bayar-tanggal.window="$nextTick(() => setTimeout(() => $refs.inputTanggal?.focus(), 150))"
            x-on:focus-bayar-nominal.window="$nextTick(() => setTimeout(() => { $refs.inputBayar?.focus(); $refs.inputBayar?.select(); }, 150))">

            {{-- HEADER --}}
            <x-modul-dokumen.header judul="Proses Pembayaran Hutang Non-Medis"
                ikon="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                Nominal dialokasikan ke nota tercentang sesuai urutan klik — nota urutan 1 dilunasi lebih dulu.
                <x-slot:badge>
                    @if (filled($suppName))
                        <x-badge variant="info">{{ $suppName }}</x-badge>
                    @endif
                    <x-badge variant="gray">{{ $jumlah }} nota</x-badge>
                    <x-badge variant="warning">Sisa Rp {{ number_format($sisaChecked, 0, ',', '.') }}</x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            {{-- BODY --}}
            <div class="flex-1 px-4 py-4 bg-surface-soft/70 dark:bg-gray-950/20">
                {{-- Kiri: data pembayaran · Kanan: nota yang diproses + riwayat --}}
                <div class="grid items-start grid-cols-1 gap-4 xl:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">

                    <x-border-form title="Data Pembayaran">
                        <div class="space-y-4">
                            {{-- Tanggal --}}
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

                            {{-- Sumber dana — kas ATAU saldo DP, tidak dicampur (pola sirus) --}}
                            <div>
                                <x-input-label value="Sumber Dana" :required="true" />
                                <div class="grid grid-cols-2 gap-2 mt-1">
                                    <label class="flex items-center gap-2 px-3 py-2 border cursor-pointer rounded-xl {{ $sumberDana === 'kas' ? 'border-brand-green bg-brand-green/5 dark:border-brand-lime dark:bg-brand-lime/10' : 'border-hairline dark:border-gray-700' }}">
                                        <input type="radio" wire:model.live="sumberDana" value="kas" class="text-brand-green focus:ring-brand-green">
                                        <span class="text-sm text-ink dark:text-gray-100">Kas / Transfer</span>
                                    </label>
                                    <label class="flex items-center gap-2 px-3 py-2 border rounded-xl {{ $saldoDp > 0 ? 'cursor-pointer' : 'opacity-50 cursor-not-allowed' }} {{ $sumberDana === 'dp' ? 'border-brand-green bg-brand-green/5 dark:border-brand-lime dark:bg-brand-lime/10' : 'border-hairline dark:border-gray-700' }}">
                                        <input type="radio" wire:model.live="sumberDana" value="dp" @disabled($saldoDp <= 0) class="text-brand-green focus:ring-brand-green">
                                        <span class="text-sm text-ink dark:text-gray-100">Saldo DP <span class="font-mono text-xs text-muted dark:text-gray-400">Rp {{ number_format($saldoDp, 0, ',', '.') }}</span></span>
                                    </label>
                                </div>
                                <p class="mt-1 text-xs text-muted dark:text-gray-400">
                                    {{ $sumberDana === 'dp'
                                        ? 'Dibayar dari uang muka yang sudah disetor — kas tidak berkurang lagi.'
                                        : 'Saldo DP diisi lewat menu Keuangan → Topup Supplier Non-Medis.' }}
                                </p>
                            </div>

                            <div class="grid items-start grid-cols-1 gap-4 sm:grid-cols-12">
                                {{-- Cara Bayar (hanya sumber Kas) --}}
                                <div class="sm:col-span-7 {{ $sumberDana === 'dp' ? 'hidden' : '' }}" x-ref="lovCbWrapper">
                                    <livewire:lov.cara-bayar.lov-cara-bayar
                                        target="hutang-non-cb"
                                        label="Cara Bayar"
                                        :required="true"
                                        placeholder="Cari cara bayar..."
                                        :initialCbId="$cbId"
                                        wire:key="lov-cb-hutang-non-{{ $suppId ?? 'empty' }}-{{ $renderVersions['modal'] ?? 0 }}" />
                                    <x-input-error :messages="$errors->get('cbId')" class="mt-1" />
                                </div>

                                {{-- Nominal — sebaris dengan Cara Bayar --}}
                                <div class="sm:col-span-5">
                                    <x-input-label value="Nominal Bayar (Rp)" :required="true" />
                                    <div class="mt-1">
                                        <x-text-input-number wire:model="bayar" class="text-sm"
                                            wire:key="nominal-bayar-{{ $renderVersions['modal'] ?? 0 }}-{{ $sumberDana }}"
                                            x-ref="inputBayar" :error="$errors->has('bayar')"
                                            x-on:keydown.enter.prevent="$el.blur(); $refs.inputKet?.focus()" />
                                    </div>
                                    <x-input-error :messages="$errors->get('bayar')" class="mt-1" />
                                    <p class="mt-1 text-xs text-muted dark:text-gray-400">
                                        {{ $sumberDana === 'dp'
                                            ? 'Default = saldo DP atau sisa nota (yang lebih kecil).'
                                            : 'Default = total sisa nota terpilih. Boleh lebih kecil untuk angsuran.' }}
                                    </p>
                                </div>

                                {{-- Keterangan --}}
                                <div class="sm:col-span-12">
                                    <x-input-label value="Keterangan (opsional)" />
                                    <x-text-input type="text" wire:model="keterangan"
                                        placeholder="Keterangan tambahan..." class="w-full mt-1 text-sm"
                                        x-ref="inputKet"
                                        x-on:keydown.enter.prevent="$refs.btnProses?.focus()" />
                                </div>
                            </div>
                        </div>
                    </x-border-form>

                    <div class="space-y-4">
                        {{-- Nota yang akan dibayar --}}
                        <div class="space-y-2">
                            <div class="px-1">
                                <h3 class="text-sm font-semibold tracking-wide uppercase text-muted dark:text-gray-400">
                                    Nota yang diproses ({{ count($baris) }}) — urut klik
                                </h3>
                            </div>
                            <div class="overflow-x-auto overflow-y-auto border border-hairline rounded-2xl bg-canvas dark:bg-gray-900 dark:border-gray-700 max-h-[40vh]">
                                <table class="w-full text-sm">
                                    <thead class="sticky top-0 z-10 text-left text-muted bg-surface-card dark:bg-gray-800 dark:text-gray-300">
                                        <tr>
                                            <th class="w-12 px-4 py-2 font-semibold text-center">#</th>
                                            <th class="px-4 py-2 font-semibold">No Nota</th>
                                            <th class="px-4 py-2 font-semibold">Tgl Beli</th>
                                            <th class="px-4 py-2 font-semibold">Keterangan</th>
                                            <th class="px-4 py-2 font-semibold text-right">Sisa</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-hairline dark:divide-gray-700">
                                        @foreach ($baris as $item)
                                            @php $notaAktif = $notaDipilih === $item['rcvNo']; @endphp
                                            <tr wire:key="nota-hutang-{{ $item['rcvNo'] }}"
                                                wire:click="pilihNota('{{ $item['rcvNo'] }}')"
                                                title="Klik untuk melihat riwayat pembayaran nota ini"
                                                class="transition cursor-pointer {{ $notaAktif ? 'bg-brand-green/10 dark:bg-brand-lime/10' : 'hover:bg-surface-soft dark:hover:bg-gray-800/40' }}">
                                                <td class="px-4 py-2 text-center">
                                                    <span class="inline-flex items-center justify-center w-6 h-6 text-xs font-bold text-white rounded-full bg-brand-green dark:bg-brand-lime dark:text-gray-900">{{ $item['urut'] ?? '-' }}</span>
                                                </td>
                                                <td class="px-4 py-2 font-mono">{{ $item['rcvNo'] }}</td>
                                                <td class="px-4 py-2 whitespace-nowrap text-muted dark:text-gray-400">
                                                    {{ $item['tgl'] }}
                                                    @if (filled($item['tempo']))
                                                        <div class="text-xs text-amber-700 dark:text-amber-400">Tempo {{ $item['tempo'] }}</div>
                                                    @endif
                                                </td>
                                                <td class="px-4 py-2 text-muted dark:text-gray-400">{{ $item['ket'] ?: '-' }}</td>
                                                <td class="px-4 py-2 font-mono text-right text-rose-700 dark:text-rose-300 whitespace-nowrap">
                                                    Rp {{ number_format($item['sisa'], 0, ',', '.') }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot class="border-t border-hairline bg-surface-soft dark:bg-gray-800/50 dark:border-gray-700">
                                        <tr>
                                            <td colspan="4" class="px-4 py-2 font-semibold text-muted dark:text-gray-400">Total Sisa</td>
                                            <td class="px-4 py-2 font-mono font-bold text-right text-ink dark:text-white whitespace-nowrap">
                                                Rp {{ number_format($sisaChecked, 0, ',', '.') }}
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>

                        {{-- Riwayat pembayaran nota terpilih --}}
                        <div class="space-y-2">
                            <div class="flex items-center justify-between gap-2 px-1">
                                <h3 class="text-sm font-semibold tracking-wide uppercase text-muted dark:text-gray-400">
                                    Riwayat Pembayaran{{ $notaDipilih ? ' — Nota ' . $notaDipilih : '' }}
                                </h3>
                                @if ($notaDipilih)
                                    <x-badge variant="gray">{{ count($riwayatBayar) }} pembayaran</x-badge>
                                @endif
                            </div>
                            <div class="overflow-x-auto overflow-y-auto border border-hairline rounded-2xl bg-canvas dark:bg-gray-900 dark:border-gray-700 max-h-[30vh]">
                                <table class="w-full text-sm">
                                    <thead class="sticky top-0 z-10 text-left text-muted bg-surface-card dark:bg-gray-800 dark:text-gray-300">
                                        <tr>
                                            <th class="px-4 py-2 font-semibold">Tanggal</th>
                                            <th class="px-4 py-2 font-semibold">Cara Bayar</th>
                                            <th class="px-4 py-2 font-semibold">Petugas</th>
                                            <th class="px-4 py-2 font-semibold text-right">Nominal</th>
                                            <th class="w-16 px-4 py-2 font-semibold text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-hairline dark:divide-gray-700">
                                        @forelse ($riwayatBayar as $row)
                                            <tr wire:key="riwayat-hutang-{{ $row['id'] }}">
                                                <td class="px-4 py-2 whitespace-nowrap">
                                                    <div class="text-muted dark:text-gray-400">{{ $row['tgl'] }}</div>
                                                    @if ($row['cashoutNo'])
                                                        <div class="text-xs text-muted dark:text-gray-400">Kas keluar {{ $row['cashoutNo'] }}</div>
                                                    @endif
                                                </td>
                                                <td class="px-4 py-2">
                                                    <div class="text-ink dark:text-gray-200">{{ $row['cbDesc'] ?: '-' }}</div>
                                                    <div class="font-mono text-xs text-muted dark:text-gray-400">{{ $row['cbId'] ?: '-' }}</div>
                                                </td>
                                                <td class="px-4 py-2 text-muted dark:text-gray-400">{{ $row['petugas'] ?: '-' }}</td>
                                                <td class="px-4 py-2 font-mono text-right text-ink dark:text-gray-200 whitespace-nowrap">
                                                    Rp {{ number_format($row['nominal'], 0, ',', '.') }}
                                                </td>
                                                <td class="px-4 py-2 text-center">
                                                    @can('keuangan.pembayaran-hutang-non-medis.hapus')
                                                        @if ($row['bolehHapus'])
                                                            @php
                                                                $notaLain = array_values(array_diff($row['notaSekas'], [$notaDipilih]));
                                                            @endphp
                                                            <x-hapus-button action="hapusPembayaran({{ (int) $row['cashoutNo'] }})"
                                                                title="Hapus Pembayaran (salah bayar)"
                                                                :message="'Hapus kas keluar No ' . $row['cashoutNo'] . ' tanggal ' . $row['tgl'] . ' (' . ($row['cbDesc'] ?: $row['cbId']) . ')?' . (count($notaLain) ? ' Kas keluar ini JUGA membayar nota ' . implode(', ', $notaLain) . ' — semuanya ikut kembali menjadi hutang.' : '') . ($row['cbDesc'] === 'Saldo DP' ? ' Saldo DP supplier kembali sebesar nilainya.' : ' PERHATIAN: saldo kas pada tanggal tersebut ikut BERUBAH MUNDUR. Pastikan uangnya memang tidak jadi dibayarkan ke supplier.')"
                                                                confirmText="Ya, hapus pembayaran" />
                                                        @endif
                                                    @endcan
                                                    @if ($row['angsuranAwal'])
                                                        <span class="text-xs text-muted dark:text-gray-400" title="Batalkan lewat menu penerimaan">awal</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="5" class="px-4 py-6 text-sm text-center text-muted-soft dark:text-gray-500">
                                                    {{ $notaDipilih ? 'Belum ada pembayaran untuk nota ini.' : 'Klik salah satu nota di atas untuk melihat riwayat pembayarannya.' }}
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                    @if (!empty($riwayatBayar))
                                        <tfoot class="border-t border-hairline bg-surface-soft dark:bg-gray-800/50 dark:border-gray-700">
                                            <tr>
                                                <td colspan="3" class="px-4 py-2 font-semibold text-muted dark:text-gray-400">Total sudah dibayar</td>
                                                <td class="px-4 py-2 font-mono font-bold text-right text-brand-green dark:text-brand-lime whitespace-nowrap">
                                                    Rp {{ number_format(collect($riwayatBayar)->sum('nominal'), 0, ',', '.') }}
                                                </td>
                                                <td></td>
                                            </tr>
                                        </tfoot>
                                    @endif
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- FOOTER --}}
            <div class="sticky bottom-0 z-10 px-6 py-4 mt-auto border-t bg-canvas border-hairline dark:bg-gray-900 dark:border-gray-700">
                <div class="flex items-center justify-between gap-3">
                    <div class="text-xs text-muted dark:text-gray-400">
                        Urutan <span class="px-1.5 py-0.5 font-semibold rounded border border-hairline bg-canvas text-body dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">Enter</span>:
                        Tanggal → Cara Bayar → Nominal → Keterangan → tombol Proses. Nota yang tertutup penuh berubah menjadi Lunas.
                    </div>

                    <div class="flex justify-end gap-2">
                        <x-secondary-button type="button" wire:click="closeModal"><x-ikon nama="batal" /> Batal</x-secondary-button>
                        @can('keuangan.pembayaran-hutang-non-medis.tambah')
                        <x-primary-button type="button" wire:click="siapkanKonfirmasi" x-ref="btnProses"
                            :disabled="(int) $bayar > $sisaChecked"
                            wire:loading.attr="disabled" wire:target="siapkanKonfirmasi">
                            <span wire:loading.remove wire:target="siapkanKonfirmasi" class="inline-flex items-center gap-1.5"><x-ikon nama="pembayaran" /> Proses Pembayaran</span>
                            <span wire:loading wire:target="siapkanKonfirmasi"><x-loading /> Memeriksa...</span>
                        </x-primary-button>
                        @endcan
                    </div>
                </div>
            </div>

            {{-- KONFIRMASI — ringkasan alokasi sebelum uang tercatat --}}
            @if (!empty($pratinjau))
                <div class="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-gray-900/50"
                    x-data
                    x-init="$nextTick(() => $refs.btnYaProses?.focus())">
                    <div class="w-full max-w-lg overflow-hidden border shadow-xl bg-canvas rounded-2xl border-hairline dark:bg-gray-900 dark:border-gray-700">
                        <div class="px-5 py-4 border-b border-hairline dark:border-gray-700">
                            <h3 class="text-base font-semibold text-ink dark:text-gray-100">Konfirmasi Pembayaran Hutang</h3>
                            <p class="mt-0.5 text-sm text-muted dark:text-gray-400">
                                Periksa nominal &amp; nota yang akan lunas sebelum diproses.
                            </p>
                        </div>

                        <div class="px-5 py-4 space-y-3">
                            <div class="flex items-baseline justify-between gap-3">
                                <span class="text-sm text-muted dark:text-gray-400">
                                    Bayar ke {{ $suppName }} untuk {{ count($pratinjau['alokasi']) }} nota
                                </span>
                                <span class="text-2xl font-bold text-brand-green dark:text-brand-lime whitespace-nowrap">
                                    Rp {{ number_format($pratinjau['bayar'], 0, ',', '.') }}
                                </span>
                            </div>

                            <div class="overflow-y-auto border divide-y max-h-64 rounded-xl border-hairline divide-hairline dark:border-gray-700 dark:divide-gray-700">
                                @foreach ($pratinjau['alokasi'] as $row)
                                    <div class="flex items-center justify-between gap-3 px-3 py-2 text-sm" wire:key="pratinjau-hutang-{{ $row['rcvNo'] }}">
                                        <div class="font-mono text-ink dark:text-gray-200">
                                            <span class="text-muted dark:text-gray-400">{{ $row['urut'] ?? '-' }}.</span> Nota {{ $row['rcvNo'] }}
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
                                {{ $sumberDana === 'dp' ? 'Sumber' : 'Cara Bayar' }}: <strong class="text-ink dark:text-gray-200">{{ $pratinjau['cbDesc'] }}</strong>
                                · {{ $tanggal }}
                            </div>

                            @if ($pratinjau['bayar'] >= $pratinjau['totalSisa'])
                                <p class="px-3 py-2 text-xs border rounded-lg text-amber-800 bg-amber-50 border-amber-200 dark:text-amber-200 dark:bg-amber-900/20 dark:border-amber-700">
                                    Seluruh nota terpilih akan LUNAS dan hilang dari daftar hutang. Pastikan nominalnya benar.
                                </p>
                            @endif
                        </div>

                        <div class="flex justify-end gap-2 px-5 py-4 border-t border-hairline bg-surface-soft dark:bg-gray-800/50 dark:border-gray-700">
                            <x-secondary-button type="button" wire:click="batalKonfirmasi">Batal</x-secondary-button>
                            @can('keuangan.pembayaran-hutang-non-medis.tambah')
                            <x-primary-button type="button" wire:click="prosesBayar" x-ref="btnYaProses"
                                wire:loading.attr="disabled" wire:target="prosesBayar">
                                <span wire:loading.remove wire:target="prosesBayar">Ya, proses</span>
                                <span wire:loading wire:target="prosesBayar"><x-loading /> Memproses...</span>
                            </x-primary-button>
                            @endcan
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </x-modal>

    {{-- RIWAYAT BAYAR per supplier — termasuk nota yang sudah Lunas (jalan ke Hapus salah bayar) --}}
    <x-modal name="riwayat-hutang-non-medis" size="full" height="full" focusable>
        <div class="flex flex-col h-full">
            <x-modul-dokumen.header judul="Riwayat Pembayaran Hutang Non-Medis" tutup="tutupRiwayat"
                ikon="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z">
                Semua kas keluar pembayaran hutang supplier ini tahun berjalan — termasuk yang notanya sudah Lunas.
                <x-slot:badge>
                    @if (filled($suppName))
                        <x-badge variant="info">{{ $suppName }}</x-badge>
                    @endif
                    <x-badge variant="gray">{{ count($riwayatKas) }} pembayaran</x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            <div class="flex-1 min-h-0 p-5 overflow-auto">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 z-10 text-left text-muted bg-surface-card dark:bg-gray-800 dark:text-gray-300">
                        <tr>
                            <th class="px-4 py-2 font-semibold">Tanggal</th>
                            <th class="px-4 py-2 font-semibold">Nota</th>
                            <th class="px-4 py-2 font-semibold">Cara Bayar</th>
                            <th class="px-4 py-2 font-semibold">Petugas</th>
                            <th class="px-4 py-2 font-semibold text-right">Nominal</th>
                            <th class="w-16 px-4 py-2 font-semibold text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-hairline dark:divide-gray-700">
                        @forelse ($riwayatKas as $row)
                            <tr wire:key="riwayat-kas-non-{{ $row['cashoutNo'] }}">
                                <td class="px-4 py-2 whitespace-nowrap">
                                    <div class="text-muted dark:text-gray-400">{{ $row['tgl'] }}</div>
                                    <div class="text-xs text-muted dark:text-gray-400">Kas keluar {{ $row['cashoutNo'] }}</div>
                                </td>
                                <td class="px-4 py-2 font-mono text-xs text-body dark:text-gray-300">{{ implode(', ', $row['nota']) ?: '-' }}</td>
                                <td class="px-4 py-2 text-ink dark:text-gray-200">{{ $row['cbDesc'] ?: '-' }}</td>
                                <td class="px-4 py-2 text-muted dark:text-gray-400">{{ $row['petugas'] ?: '-' }}</td>
                                <td class="px-4 py-2 font-mono text-right text-ink dark:text-gray-200 whitespace-nowrap">Rp {{ number_format($row['nominal'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2 text-center">
                                    @can('keuangan.pembayaran-hutang-non-medis.hapus')
                                        @if ($row['bolehHapus'])
                                            <x-hapus-button action="hapusPembayaran({{ $row['cashoutNo'] }})"
                                                title="Hapus Pembayaran (salah bayar)"
                                                :message="'Hapus kas keluar No ' . $row['cashoutNo'] . ' tanggal ' . $row['tgl'] . ' (Rp ' . number_format($row['nominal'], 0, ',', '.') . ')? Nota ' . implode(', ', $row['nota']) . ' kembali menjadi hutang.' . ($row['cbDesc'] === 'Saldo DP' ? ' Saldo DP supplier kembali sebesar nilainya.' : ' PERHATIAN: saldo kas pada tanggal tersebut ikut BERUBAH MUNDUR. Pastikan uangnya memang tidak jadi dibayarkan ke supplier.')"
                                                confirmText="Ya, hapus pembayaran" />
                                        @endif
                                    @endcan
                                    @if ($row['angsuranAwal'])
                                        <span class="text-xs text-muted dark:text-gray-400" title="Batalkan lewat menu penerimaan">awal</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-6 text-center text-muted-soft dark:text-gray-500">Belum ada pembayaran tahun ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                <p class="mt-3 text-xs text-muted dark:text-gray-400">
                    Hapus hanya untuk pembayaran tahun berjalan, bukan angsuran awal, dan butuh hak hapus pembayaran hutang.
                    Satu kas keluar dihapus utuh beserta semua nota yang dibayarnya.
                </p>
            </div>
        </div>
    </x-modal>
</div>
