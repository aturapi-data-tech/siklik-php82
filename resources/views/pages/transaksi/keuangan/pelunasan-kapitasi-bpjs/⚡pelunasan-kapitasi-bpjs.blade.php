<?php

/**
 * Pelunasan Kapitasi BPJS — nota BPJS sebulan ditutup SEKALIGUS (port pola Pelunasan Klaim Bulanan sirus).
 *
 * Klinik dibayar kapitasi, bukan per kunjungan: tagihan tarif nota BPJS (klaim_status 'BPJS') tetap
 * tercatat sebagai piutang, lalu sebulan sekali ditutup bersama.
 *   - Setiap nota mendapat satu baris SKTXN_RJCASHINS sebesar sisanya, cara bayar KAP (akun 4103
 *     PENDAPATAN KAPITASI BPJS — bukan kas), g_status 'G', semua bertanggal SAMA PERSIS sampai detik.
 *     Jurnal (JurnalCabang "BAYAR RJ"/"BAYAR PIUTANG RJ"): debit 4103, kredit Piutang 1131.
 *   - Uang kapitasi yang cair → satu baris SKTXN_TUCASHINS kategori KAP di detik yang sama
 *     (debit kas cara bayar terpilih, kredit 4103). Saldo 4103 = selisih tarif vs kapitasi.
 *   - Satu proses = satu batch = baris cara bayar KAP di detik itu. Detik yang sudah dipakai ditolak.
 *   - Batal batch: hapus baris batch + baris pencairannya, nota L → H. Ditolak bila ada nota yang
 *     menerima pembayaran lain SESUDAH batch itu. Tahun berjalan saja.
 * Data awal (akun 4103, cara bayar KAP nonaktif, Kas TU KAP): upgrade_siklik_php82.sql bagian 4j.
 *
 * Sisa nota dihitung ulang dari database SETELAH baris header dikunci — angka layar tak dipakai menulis.
 */

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use App\Http\Traits\Txn\Rj\EmrRJTrait;

new class extends Component {
    use WithPagination, EmrRJTrait;

    /** Cara bayar penutup nota (akun 4103) & kategori Kas TU pencairan — bagian 4j skrip upgrade. */
    private const CB_PENUTUP = 'KAP';
    private const TUCICO_CAIR = 'KAP';
    private const IZIN_LUNAS = 'keuangan.pelunasan-kapitasi-bpjs.tambah';
    private const IZIN_BATAL = 'keuangan.pelunasan-kapitasi-bpjs.hapus';

    public string $bulan = '';           // mm/yyyy
    public int $itemsPerPage = 25;
    /** Nota yang TIDAK ikut (pending): rj_no => sisa. Default kosong = semua ikut. */
    public array $dikecualikan = [];

    /* ── form pelunasan ── */
    public array $ringkasan = [];
    public ?string $tanggal = null;
    public ?int $cair = null;
    public ?string $cbIdKas = null;
    public ?string $namaKas = null;
    public ?string $keterangan = null;
    public bool $konfirmasi = false;

    /** Batch tahun berjalan (hanya tampil). */
    public array $daftarBatch = [];

    public function mount(): void
    {
        $this->bulan = Carbon::now()->subMonthNoOverflow()->format('m/Y');
    }

    public function updatedBulan(): void
    {
        $this->dikecualikan = [];
        $this->resetPage();
    }

    public function updatedItemsPerPage(): void
    {
        $this->resetPage();
    }

    public function toggle(string $rjNo, int $sisa): void
    {
        if (array_key_exists($rjNo, $this->dikecualikan)) {
            unset($this->dikecualikan[$rjNo]);
            return;
        }
        $this->dikecualikan[$rjNo] = $sisa;
    }

    /* ================= DATA ================= */

    protected function awalBulan(): ?Carbon
    {
        if (!preg_match('/^\d{2}\/\d{4}$/', $this->bulan)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('!m/Y', $this->bulan)->startOfMonth();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Nota BPJS bulan ini yang masih piutang (rj_status L, txn_status H) dengan sisa > 0, urut tanggal.
     * Rumus total = daftar Pembayaran Piutang RJ (komponen rincian + admin + poli − diskon).
     */
    protected function notaBulan(): Collection
    {
        $awal = $this->awalBulan();
        if (!$awal) {
            return collect();
        }

        $rows = DB::select("
            SELECT h.rj_no, h.reg_no, p.reg_name, h.klaim_id,
                   to_char(h.rj_date,'dd/mm/yyyy hh24:mi:ss') AS tgl,
                   NVL(h.rj_admin,0) + NVL(h.rs_admin,0) + NVL(h.poli_price,0) - NVL(h.rj_diskon,0)
                 + NVL((SELECT SUM(accdoc_price) FROM sktxn_rjaccdocs x WHERE x.rj_no = h.rj_no),0)
                 + NVL((SELECT SUM(qty*price) FROM sktxn_rjobats x WHERE x.rj_no = h.rj_no),0)
                 + NVL((SELECT SUM(acte_price) FROM sktxn_rjactemps x WHERE x.rj_no = h.rj_no),0)
                 + NVL((SELECT SUM(lab_price) FROM sktxn_rjlabs x WHERE x.rj_no = h.rj_no),0)
                 + NVL((SELECT SUM(pact_price) FROM sktxn_rjactparams x WHERE x.rj_no = h.rj_no),0)
                 + NVL((SELECT SUM(rad_price) FROM sktxn_rjrads x WHERE x.rj_no = h.rj_no),0)
                 + NVL((SELECT SUM(other_price) FROM sktxn_rjothers x WHERE x.rj_no = h.rj_no),0) AS total,
                   NVL((SELECT SUM(rjc_nominal) FROM sktxn_rjcashins x WHERE x.rj_no = h.rj_no),0) AS bayar
              FROM sktxn_rjhdrs h
              JOIN skmst_klaimtypes k ON k.klaim_id = h.klaim_id
              LEFT JOIN skmst_pasiens p ON p.reg_no = h.reg_no
             WHERE k.klaim_status = 'BPJS'
               AND h.rj_status = 'L'
               AND h.txn_status = 'H'
               AND h.rj_date >= to_date(?, 'dd/mm/yyyy')
               AND h.rj_date <  to_date(?, 'dd/mm/yyyy')
             ORDER BY h.rj_date, h.rj_no", [$awal->format('d/m/Y'), $awal->copy()->addMonth()->format('d/m/Y')]);

        return collect($rows)->map(function ($row) {
            $row->total = (int) round((float) $row->total);
            $row->bayar = (int) round((float) $row->bayar);
            // Int rupiah — selisih sub-1 rupiah tak boleh membuat nota nyangkut di 'H'.
            $row->sisa = $row->total - $row->bayar;

            return $row;
        })->filter(fn($row) => $row->sisa > 0)->values();
    }

    #[Computed]
    public function semuaNota(): Collection
    {
        return $this->notaBulan();
    }

    #[Computed]
    public function rows(): LengthAwarePaginator
    {
        $page = Paginator::resolveCurrentPage();
        $semua = $this->semuaNota;

        return new LengthAwarePaginator($semua->forPage($page, $this->itemsPerPage)->values(), $semua->count(), $this->itemsPerPage, $page, [
            'path' => Paginator::resolveCurrentPath(),
        ]);
    }

    protected function hitungRingkasan(Collection $nota): array
    {
        $ringkasan = ['jumlah' => 0, 'total' => 0, 'jumlahKecuali' => 0, 'totalKecuali' => 0];
        foreach ($nota as $row) {
            $bagian = array_key_exists((string) $row->rj_no, $this->dikecualikan) ? 'Kecuali' : '';
            $ringkasan['jumlah' . $bagian]++;
            $ringkasan['total' . $bagian] += (int) $row->sisa;
        }

        return $ringkasan;
    }

    #[Computed]
    public function ringkasanLayar(): array
    {
        return $this->hitungRingkasan($this->semuaNota);
    }

    protected function shiftPadaJam(string $tanggal): string
    {
        $jam = Carbon::createFromFormat('d/m/Y H:i:s', $tanggal)->format('H:i:s');

        return (string) (DB::table('sktxn_shiftctls')
            ->whereNotNull('shift_start')
            ->whereNotNull('shift_end')
            ->whereRaw('? BETWEEN shift_start AND shift_end', [$jam])
            ->value('shift') ?? '1');
    }

    /** Ada baris KAP (piutang atau pencairan) di detik ini → detik milik batch lain. */
    protected function detikSudahDipakai(string $tanggal): bool
    {
        return DB::table('sktxn_rjcashins')->where('cb_id', self::CB_PENUTUP)
                ->whereRaw("rjc_date = to_date(?, 'dd/mm/yyyy hh24:mi:ss')", [$tanggal])->exists()
            || DB::table('sktxn_tucashins')->where('tucico_id', self::TUCICO_CAIR)
                ->whereRaw("ci_date = to_date(?, 'dd/mm/yyyy hh24:mi:ss')", [$tanggal])->exists();
    }

    protected function kasirAktif(): ?string
    {
        $kasirId = auth()->user()->kasir_id ?? null;

        return $kasirId && DB::table('skmst_kasirs')->where('kasir_id', $kasirId)->where('active_status', '1')->exists()
            ? (string) $kasirId
            : null;
    }

    /* ================= PELUNASAN ================= */

    public function bukaLunas(): void
    {
        if (!Gate::allows(self::IZIN_LUNAS)) {
            $this->dispatch('toast', type: 'error', message: 'Anda tidak berhak melunasi kapitasi.');
            return;
        }
        if (!$this->awalBulan()) {
            $this->dispatch('toast', type: 'error', message: 'Isi Bulan dulu (mm/yyyy).');
            return;
        }
        if (!DB::table('skacc_carabayars')->where('cb_id', self::CB_PENUTUP)->exists()) {
            $this->dispatch('toast', type: 'error', message: 'Cara bayar KAP (akun 4103) belum ada — jalankan bagian 4j skrip upgrade.');
            return;
        }

        $this->ringkasan = $this->ringkasanLayar;
        if ($this->ringkasan['jumlah'] === 0) {
            $this->dispatch('toast', type: 'info', message: 'Tidak ada nota BPJS yang akan dilunasi pada ' . $this->bulan . '.');
            return;
        }

        $this->reset(['cair', 'cbIdKas', 'namaKas', 'keterangan', 'konfirmasi']);
        $this->resetValidation();
        $this->tanggal = Carbon::now()->format('d/m/Y H:i:s');
        $this->dispatch('open-modal', name: 'pelunasan-kapitasi-bpjs');
    }

    #[On('lov.selected.kas-pencairan-kapitasi')]
    public function onKasSelected(string $target, ?array $payload): void
    {
        $this->cbIdKas = $payload['cb_id'] ?? null;
        $this->namaKas = $payload['cb_desc'] ?? null;
        $this->konfirmasi = false;
    }

    public function updatedCair(): void
    {
        $this->konfirmasi = false;
    }

    public function updatedTanggal(): void
    {
        $this->konfirmasi = false;
    }

    public function setTanggalSekarang(): void
    {
        $this->tanggal = Carbon::now()->format('d/m/Y H:i:s');
        $this->konfirmasi = false;
    }

    protected function rules(): array
    {
        return [
            'tanggal' => 'required|date_format:d/m/Y H:i:s',
            'cair' => 'required|integer|min:0',
            'cbIdKas' => 'required_unless:cair,0|nullable|string|exists:skacc_carabayars,cb_id',
            'keterangan' => 'nullable|string|max:60',
        ];
    }

    protected function messages(): array
    {
        return [
            'tanggal.required' => 'Tanggal pelunasan wajib diisi.',
            'tanggal.date_format' => 'Format tanggal harus dd/mm/yyyy hh:mm:ss.',
            'cair.required' => 'Isi uang kapitasi yang cair (0 bila belum cair).',
            'cair.min' => 'Uang cair tidak boleh minus.',
            'cbIdKas.required_unless' => 'Pilih kas penerima uang kapitasi.',
            'cbIdKas.exists' => 'Cara bayar tidak valid.',
            'keterangan.max' => 'Keterangan maksimal 60 karakter.',
        ];
    }

    public function siapkanKonfirmasi(): void
    {
        $this->validate();

        if ($this->detikSudahDipakai($this->tanggal)) {
            $this->addError('tanggal', 'Detik ini sudah dipakai proses pelunasan lain — ubah jam/detiknya.');
            return;
        }

        $this->ringkasan = $this->hitungRingkasan($this->notaBulan());
        $this->konfirmasi = true;
    }

    public function batalKonfirmasi(): void
    {
        $this->konfirmasi = false;
    }

    public function prosesLunas(): void
    {
        Gate::authorize(self::IZIN_LUNAS);
        $this->konfirmasi = false;
        $this->validate();

        $kasirId = $this->kasirAktif();
        if (!$kasirId) {
            $this->dispatch('toast', type: 'error', message: 'Profil kasir Anda belum di-mapping (kasir_id). Hubungi admin via User Control.');
            return;
        }

        @set_time_limit(600);
        $tanggalDb = "to_date('{$this->tanggal}','dd/mm/yyyy hh24:mi:ss')";
        $shift = $this->shiftPadaJam($this->tanggal);

        try {
            $hasil = DB::transaction(function () use ($kasirId, $tanggalDb, $shift) {
                if ($this->detikSudahDipakai($this->tanggal)) {
                    throw new \RuntimeException('Detik ' . $this->tanggal . ' sudah dipakai proses pelunasan lain — ubah jam/detiknya.');
                }

                $calon = $this->notaBulan()->reject(fn($row) => array_key_exists((string) $row->rj_no, $this->dikecualikan));
                if ($calon->isEmpty()) {
                    throw new \RuntimeException('Tidak ada nota yang akan dilunasi.');
                }
                foreach ($calon as $row) {
                    $this->lockRJRow((int) $row->rj_no);
                }

                // Sisa dihitung ulang SETELAH baris dikunci.
                $baris = $this->notaBulan()->reject(fn($row) => array_key_exists((string) $row->rj_no, $this->dikecualikan));
                $catatanTambahan = filled($this->keterangan) ? ' — ' . $this->keterangan : '';
                $total = 0;

                foreach ($baris as $row) {
                    $rjNo = (int) $row->rj_no;
                    $nominal = (int) $row->sisa;

                    DB::table('sktxn_rjcashins')->insert([
                        'cb_id' => self::CB_PENUTUP,
                        'rjc_dtl' => DB::raw('rjcdtl_seq.nextval'),
                        'rjc_date' => DB::raw($tanggalDb),
                        // rjc_desc VARCHAR2(100): pola 'PIUT reg_no / rj_no' + penanda kapitasi.
                        'rjc_desc' => 'PIUT KAP ' . $this->bulan . ' ' . $row->reg_no . ' / ' . $rjNo,
                        'rjc_nominal' => $nominal,
                        'kasir_id' => $kasirId,
                        'rj_no' => $rjNo,
                        'shift' => $shift,
                        'g_status' => 'G',
                    ]);

                    // cb_id & kasir_id header TIDAK diubah: Kasir RJ memuat cb_id header sebagai cara bayar
                    // awal — KAP di sana akan ditawarkan ke kasir setelah batch dibatalkan.
                    DB::table('sktxn_rjhdrs')->where('rj_no', $rjNo)->update([
                        'cek_bayar' => '0',
                        'txn_status' => 'L',
                        'pay_date' => DB::raw($tanggalDb),
                    ]);

                    $this->appendAdminLogRJ($rjNo, 'Pelunasan kapitasi BPJS ' . $this->bulan . ': Rp ' . number_format($nominal, 0, ',', '.')
                        . ' (LUNAS, cara bayar KAP / akun 4103)' . $catatanTambahan);
                    $total += $nominal;
                }

                $cair = (int) $this->cair;
                if ($cair > 0) {
                    // ci_no NVL(MAX)+1 — pola Penerimaan Kas TU siklik (tanpa sequence).
                    DB::table('sktxn_tucashins')->insert([
                        'ci_no' => (int) DB::table('sktxn_tucashins')->max('ci_no') + 1,
                        'ci_date' => DB::raw($tanggalDb),
                        // VARCHAR2 Latin-1: pemisah ASCII.
                        'ci_desc' => mb_substr('PENCAIRAN KAPITASI BPJS BULAN ' . $this->bulan . (filled($this->keterangan) ? ' - ' . $this->keterangan : ''), 0, 100),
                        'ci_nominal' => $cair,
                        'ci_status' => 'L',
                        'tucico_id' => self::TUCICO_CAIR,
                        'kasir_id' => $kasirId,
                        'cb_id' => $this->cbIdKas,
                    ]);
                }

                return ['jumlah' => $baris->count(), 'total' => $total, 'cair' => $cair];
            });
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
            return;
        } catch (QueryException $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal memproses pelunasan: ' . $e->getMessage());
            return;
        }

        Log::info('Pelunasan kapitasi BPJS', [
            'bulan' => $this->bulan, 'tanggal' => $this->tanggal, 'jumlah' => $hasil['jumlah'], 'total' => $hasil['total'],
            'cair' => $hasil['cair'], 'kas' => $this->cbIdKas, 'dikecualikan' => array_keys($this->dikecualikan),
            'user' => auth()->user()?->myuser_code,
        ]);

        $selisih = $hasil['cair'] - $hasil['total'];
        $this->dispatch('toast', type: 'success', message: $hasil['jumlah'] . ' nota BPJS ' . $this->bulan . ' dilunasi (tagihan Rp '
            . number_format($hasil['total'], 0, ',', '.') . '), kapitasi cair Rp ' . number_format($hasil['cair'], 0, ',', '.')
            . ' — ' . ($selisih < 0 ? 'kurang' : 'lebih') . ' Rp ' . number_format(abs($selisih), 0, ',', '.') . ' (akun 4103).');

        $this->dikecualikan = [];
        $this->tutup();
        unset($this->semuaNota, $this->rows, $this->ringkasanLayar);
    }

    public function tutup(): void
    {
        $this->reset(['ringkasan', 'tanggal', 'cair', 'cbIdKas', 'namaKas', 'keterangan', 'konfirmasi']);
        $this->resetValidation();
        $this->dispatch('close-modal', name: 'pelunasan-kapitasi-bpjs');
    }

    /* ================= PEMBALIK: BATAL SATU PROSES ================= */

    public function bukaRiwayat(): void
    {
        $this->daftarBatch = $this->ambilDaftarBatch();
        $this->dispatch('open-modal', name: 'riwayat-pelunasan-kapitasi');
    }

    public function tutupRiwayat(): void
    {
        $this->daftarBatch = [];
        $this->dispatch('close-modal', name: 'riwayat-pelunasan-kapitasi');
    }

    protected function ambilDaftarBatch(): array
    {
        $rows = DB::table('sktxn_rjcashins as c')
            ->leftJoin('skmst_kasirs as k', 'k.kasir_id', '=', 'c.kasir_id')
            ->where('c.cb_id', self::CB_PENUTUP)
            ->whereRaw("c.rjc_date >= TRUNC(SYSDATE,'YYYY')")
            ->groupBy(DB::raw("to_char(c.rjc_date,'dd/mm/yyyy hh24:mi:ss')"))
            ->get([
                DB::raw("to_char(c.rjc_date,'dd/mm/yyyy hh24:mi:ss') as tgl"),
                DB::raw('COUNT(DISTINCT c.rj_no) as jumlah'),
                DB::raw('NVL(SUM(c.rjc_nominal),0) as total'),
                DB::raw('MAX(k.kasir_name) as petugas'),
                DB::raw('MAX(c.rjc_desc) as contoh_desc'),
            ]);

        $cairPerDetik = DB::table('sktxn_tucashins')
            ->where('tucico_id', self::TUCICO_CAIR)
            ->whereRaw("ci_date >= TRUNC(SYSDATE,'YYYY')")
            ->groupBy(DB::raw("to_char(ci_date,'dd/mm/yyyy hh24:mi:ss')"))
            ->get([DB::raw("to_char(ci_date,'dd/mm/yyyy hh24:mi:ss') as t"), DB::raw('NVL(SUM(ci_nominal),0) as v')])
            ->pluck('v', 't');

        $boleh = Gate::allows(self::IZIN_BATAL);

        return $rows->map(fn($row) => [
            'tgl' => (string) $row->tgl,
            // Bulan klaim dibaca dari rjc_desc 'PIUT KAP mm/yyyy …'.
            'bulan' => preg_match('/KAP (\d{2}\/\d{4})/', (string) $row->contoh_desc, $m) ? $m[1] : '-',
            'jumlah' => (int) $row->jumlah,
            'total' => (int) round((float) $row->total),
            'cair' => (int) round((float) ($cairPerDetik[(string) $row->tgl] ?? 0)),
            'petugas' => (string) ($row->petugas ?? ''),
            'boleh' => $boleh,
        ])->sortByDesc(fn($batch) => Carbon::createFromFormat('d/m/Y H:i:s', $batch['tgl'])->timestamp)->values()->all();
    }

    public function batalBatch(string $tanggal): void
    {
        Gate::authorize(self::IZIN_BATAL);

        try {
            $waktu = Carbon::createFromFormat('d/m/Y H:i:s', $tanggal);
        } catch (\Throwable) {
            $this->dispatch('toast', type: 'error', message: 'Tanggal batch tidak valid.');
            return;
        }
        if ($waktu->year !== (int) now()->year) {
            $this->dispatch('toast', type: 'error', message: 'Hanya pelunasan tahun berjalan yang boleh dibatalkan.');
            return;
        }

        @set_time_limit(600);

        try {
            $hasil = DB::transaction(function () use ($tanggal) {
                $baris = DB::table('sktxn_rjcashins')
                    ->where('cb_id', self::CB_PENUTUP)
                    ->whereRaw("rjc_date = to_date(?, 'dd/mm/yyyy hh24:mi:ss')", [$tanggal])
                    ->get(['rjc_dtl', 'rj_no', DB::raw('NVL(rjc_nominal,0) as nominal')]);
                if ($baris->isEmpty()) {
                    throw new \RuntimeException('Batch ' . $tanggal . ' tidak ditemukan (mungkin sudah dibatalkan).');
                }

                $daftarNo = $baris->pluck('rj_no')->map(fn($no) => (int) $no)->unique()->values()->all();
                foreach ($daftarNo as $rjNo) {
                    $this->lockRJRow($rjNo);
                }

                $terhalang = [];
                foreach (array_chunk($daftarNo, 900) as $potongan) {
                    $lebihBaru = DB::table('sktxn_rjcashins')
                        ->whereIn('rj_no', $potongan)
                        ->whereRaw("rjc_date > to_date(?, 'dd/mm/yyyy hh24:mi:ss')", [$tanggal])
                        ->distinct()->pluck('rj_no')->all();
                    array_push($terhalang, ...$lebihBaru);
                }
                if (!empty($terhalang)) {
                    throw new \RuntimeException(count($terhalang) . ' nota sudah punya pembayaran lain sesudah batch ini (RJ '
                        . implode(', ', array_slice($terhalang, 0, 8)) . (count($terhalang) > 8 ? ', …' : '')
                        . '). Hapus pembayaran yang lebih baru dulu lewat Pembayaran Piutang RJ.');
                }

                foreach (array_chunk($baris->pluck('rjc_dtl')->all(), 900) as $potongan) {
                    DB::table('sktxn_rjcashins')->whereIn('rjc_dtl', $potongan)->delete();
                }

                $total = 0;
                foreach ($baris->groupBy('rj_no') as $rjNo => $grup) {
                    $nominal = (int) round((float) $grup->sum('nominal'));
                    DB::table('sktxn_rjhdrs')->where('rj_no', $rjNo)->where('txn_status', 'L')
                        ->update(['txn_status' => 'H', 'pay_date' => null]);
                    $this->appendAdminLogRJ((int) $rjNo, 'Batal pelunasan kapitasi BPJS ' . $tanggal . ': Rp '
                        . number_format($nominal, 0, ',', '.') . ' — salah proses');
                    $total += $nominal;
                }

                $pencairan = DB::table('sktxn_tucashins')->where('tucico_id', self::TUCICO_CAIR)
                    ->whereRaw("ci_date = to_date(?, 'dd/mm/yyyy hh24:mi:ss')", [$tanggal]);
                $cair = (int) round((float) (clone $pencairan)->sum('ci_nominal'));
                $pencairan->delete();

                return ['jumlah' => count($daftarNo), 'total' => $total, 'cair' => $cair];
            });
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
            return;
        } catch (QueryException $e) {
            $this->dispatch('toast', type: 'error', message: 'Gagal membatalkan pelunasan: ' . $e->getMessage());
            return;
        }

        Log::info('Batal pelunasan kapitasi BPJS', ['tanggal' => $tanggal] + $hasil + ['user' => auth()->user()?->myuser_code]);

        $this->daftarBatch = $this->ambilDaftarBatch();
        unset($this->semuaNota, $this->rows, $this->ringkasanLayar);
        $this->dispatch('toast', type: 'success', message: 'Pelunasan ' . $tanggal . ' dibatalkan — ' . $hasil['jumlah']
            . ' nota (Rp ' . number_format($hasil['total'], 0, ',', '.') . ') kembali menjadi piutang'
            . ($hasil['cair'] > 0 ? ', pencairan Rp ' . number_format($hasil['cair'], 0, ',', '.') . ' di Penerimaan Kas TU ikut dihapus.' : '.'));
    }
};
?>

<div>
    <x-page-title
        title="Pelunasan Kapitasi BPJS"
        subtitle="Nota BPJS sebulan ditutup sekaligus ke akun 4103 Pendapatan Kapitasi BPJS; uang kapitasi yang cair masuk Kas TU" />

    <div class="w-full h-[calc(100vh-5rem)] flex flex-col bg-surface-soft dark:bg-gray-800">
        <div class="flex flex-col flex-1 min-h-0 px-6 pt-2 pb-6">
            <div class="flex flex-col flex-1 min-h-0 gap-4 mt-2 lg:flex-row">

                {{-- KOLOM KIRI — bulan, ringkasan, aksi --}}
                <div class="flex flex-col gap-5 p-5 overflow-y-auto border shadow-sm shrink-0 lg:w-96 bg-canvas border-hairline rounded-2xl dark:bg-gray-900 dark:border-gray-700">
                    <div>
                        <x-input-label value="Bulan Pelayanan (mm/yyyy)" :required="true" />
                        <div class="mt-1">
                            <x-text-input type="text" wire:model.live.debounce.600ms="bulan" placeholder="mm/yyyy" class="w-full" />
                        </div>
                    </div>

                    @php $ringkasanLayar = $this->ringkasanLayar; @endphp
                    <div class="pt-4 space-y-3 border-t border-hairline dark:border-gray-700">
                        <div class="px-4 py-3 border rounded-xl bg-brand-green/5 border-brand-green/25 dark:bg-brand-lime/10 dark:border-brand-lime/25">
                            <div class="text-xs font-semibold tracking-wide uppercase text-muted dark:text-gray-400">
                                Akan dilunasi {{ number_format($ringkasanLayar['jumlah'], 0, ',', '.') }} nota
                            </div>
                            <div class="mt-1 text-2xl font-bold leading-none text-brand-green dark:text-brand-lime">
                                Rp {{ number_format($ringkasanLayar['total'], 0, ',', '.') }}
                            </div>
                        </div>
                        @if ($ringkasanLayar['jumlahKecuali'] > 0)
                            <div class="flex justify-between gap-3 text-sm">
                                <span class="text-muted dark:text-gray-400">Dikecualikan {{ $ringkasanLayar['jumlahKecuali'] }} nota (tetap piutang)</span>
                                <span class="font-medium text-body dark:text-gray-300">Rp {{ number_format($ringkasanLayar['totalKecuali'], 0, ',', '.') }}</span>
                            </div>
                        @endif

                        <x-primary-button type="button" wire:click="bukaLunas" class="justify-center w-full h-11"
                            :disabled="!auth()->user()?->can('keuangan.pelunasan-kapitasi-bpjs.tambah')"
                            wire:loading.attr="disabled" wire:target="bukaLunas">
                            <x-ikon nama="proses" /> Lunaskan Kapitasi {{ $bulan }}
                        </x-primary-button>
                        <x-secondary-button type="button" wire:click="bukaRiwayat" class="justify-center w-full"
                            title="Proses pelunasan tahun ini — batalkan bila salah proses">
                            <x-ikon nama="riwayat" /> Riwayat Pelunasan
                        </x-secondary-button>

                        <p class="text-xs text-muted dark:text-gray-400">
                            Semua nota BPJS bulan ini yang masih piutang (semua halaman) ikut dilunasi. Matikan saklar nota yang
                            belum boleh ditutup. Nota ditutup ke akun 4103 (bukan kas); uang kapitasi yang cair dicatat sekaligus di
                            Penerimaan Kas TU — selisihnya terlihat sebagai saldo akun 4103.
                        </p>
                    </div>
                </div>

                {{-- KOLOM KANAN — daftar nota BPJS bulan ini --}}
                <div class="flex flex-col flex-1 min-w-0 min-h-0 border shadow-sm bg-canvas border-hairline rounded-2xl dark:border-gray-700 dark:bg-gray-900">
                    <div class="flex-1 min-h-0 overflow-y-auto">
                        <table class="ds-table ds-table-rapat">
                            <thead class="sticky top-0 z-10">
                                <tr>
                                    <th class="w-16">Ikut</th>
                                    <th>Kunjungan</th>
                                    <th>Pasien</th>
                                    <th class="text-right">Total</th>
                                    <th class="text-right">Bayar</th>
                                    <th class="text-right">Sisa</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($this->rows as $row)
                                    @php $ikut = !array_key_exists((string) $row->rj_no, $dikecualikan); @endphp
                                    <tr wire:key="kapitasi-{{ $row->rj_no }}" class="{{ $ikut ? '' : 'opacity-60' }}">
                                        <td>
                                            <x-toggle :current="$ikut ? '1' : '0'" trueValue="1" falseValue="0"
                                                wireClick="toggle('{{ $row->rj_no }}', {{ (int) $row->sisa }})" />
                                        </td>
                                        <td class="whitespace-nowrap">
                                            <div class="ds-td-token">RJ {{ $row->rj_no }}</div>
                                            <div class="text-xs text-muted dark:text-gray-400">{{ $row->tgl }} · {{ $row->klaim_id }}</div>
                                        </td>
                                        <td>
                                            <div class="text-ink dark:text-gray-100">{{ $row->reg_name ?? '-' }}</div>
                                            <div class="font-mono text-xs text-muted dark:text-gray-400">{{ $row->reg_no }}</div>
                                        </td>
                                        <td class="ds-td-token text-right">{{ number_format($row->total, 0, ',', '.') }}</td>
                                        <td class="ds-td-token text-right"><span class="text-emerald-700 dark:text-emerald-400">{{ number_format($row->bayar, 0, ',', '.') }}</span></td>
                                        <td class="ds-td-strong ds-td-token text-right"><span class="text-rose-700 dark:text-rose-300">{{ number_format($row->sisa, 0, ',', '.') }}</span></td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="px-6 py-16 text-center text-muted dark:text-gray-400">
                                            Tidak ada nota BPJS berstatus piutang pada bulan {{ $bulan }}.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="flex items-center justify-between gap-3 px-4 py-3 border-t border-hairline dark:border-gray-700">
                        <div class="w-28">
                            <x-select-input wire:model.live="itemsPerPage">
                                <option value="25">25</option>
                                <option value="50">50</option>
                                <option value="100">100</option>
                            </x-select-input>
                        </div>
                        <div>{{ $this->rows->links() }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ============ MODAL PELUNASAN ============ --}}
    <x-modal name="pelunasan-kapitasi-bpjs" size="2xl" focusable>
        <div class="flex flex-col">
            <x-modul-dokumen.header judul="Lunaskan Kapitasi BPJS" tutup="tutup"
                ikon="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z">
                Nota BPJS bulan ini ditutup sekaligus ke akun 4103 — bukan kas.
                <x-slot:badge>
                    <x-badge variant="info">BPJS · {{ $bulan }}</x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            @if (!empty($ringkasan))
                <div class="px-6 py-5 space-y-4">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="px-4 py-3 border rounded-xl bg-brand-green/5 border-brand-green/25 dark:bg-brand-lime/10 dark:border-brand-lime/25">
                            <div class="text-xs font-semibold tracking-wide uppercase text-muted dark:text-gray-400">Dilunasi {{ number_format($ringkasan['jumlah'], 0, ',', '.') }} nota</div>
                            <div class="mt-1 text-2xl font-bold text-brand-green dark:text-brand-lime">Rp {{ number_format($ringkasan['total'], 0, ',', '.') }}</div>
                        </div>
                        <div class="px-4 py-3 border rounded-xl bg-surface-soft border-hairline dark:bg-gray-800 dark:border-gray-700">
                            <div class="text-xs font-semibold tracking-wide uppercase text-muted dark:text-gray-400">Dikecualikan {{ number_format($ringkasan['jumlahKecuali'], 0, ',', '.') }} nota</div>
                            <div class="mt-1 text-lg font-semibold text-body dark:text-gray-300">Rp {{ number_format($ringkasan['totalKecuali'], 0, ',', '.') }}</div>
                            <div class="text-xs text-muted dark:text-gray-400">tetap piutang</div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-12">
                        <div class="sm:col-span-6">
                            <x-input-label value="Tanggal Pelunasan" :required="true" />
                            <div class="flex items-center gap-2 mt-1">
                                <x-text-input type="text" wire:model.live.debounce.500ms="tanggal" placeholder="dd/mm/yyyy hh:mm:ss"
                                    class="w-full text-sm" :error="$errors->has('tanggal')" />
                                <x-now-button wire:click.prevent="setTanggalSekarang" />
                            </div>
                            <x-input-error :messages="$errors->get('tanggal')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-6">
                            <x-input-label value="Uang Kapitasi Cair (Rp)" :required="true" />
                            <div class="mt-1">
                                <x-text-input-number wire:model.live.debounce.500ms="cair" :error="$errors->has('cair')" />
                            </div>
                            <x-input-error :messages="$errors->get('cair')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-12">
                            <livewire:lov.cara-bayar.lov-cara-bayar target="kas-pencairan-kapitasi" label="Kas Penerima"
                                wire:key="lov-kas-kapitasi-{{ $bulan }}" />
                            <x-input-error :messages="$errors->get('cbIdKas')" class="mt-1" />
                        </div>
                        @if ($cair !== null)
                            @php $selisih = (int) $cair - (int) $ringkasan['total']; @endphp
                            <div class="flex flex-wrap items-center px-4 py-2 text-sm border sm:col-span-12 gap-x-6 gap-y-1 rounded-xl border-hairline bg-canvas dark:bg-gray-900 dark:border-gray-700">
                                <span class="text-muted dark:text-gray-400">Tagihan <strong class="text-ink dark:text-gray-100">Rp {{ number_format($ringkasan['total'], 0, ',', '.') }}</strong></span>
                                <span class="text-muted dark:text-gray-400">Cair <strong class="text-ink dark:text-gray-100">Rp {{ number_format((int) $cair, 0, ',', '.') }}</strong></span>
                                <span class="{{ $selisih < 0 ? 'text-rose-700 dark:text-rose-300' : 'text-emerald-700 dark:text-emerald-400' }}">
                                    Selisih <strong>{{ $selisih < 0 ? 'kurang' : 'lebih' }} Rp {{ number_format(abs($selisih), 0, ',', '.') }}</strong>
                                </span>
                            </div>
                        @endif
                        <div class="sm:col-span-12">
                            <x-input-label value="Keterangan (No. bukti transfer / BA kapitasi)" />
                            <x-text-input type="text" wire:model="keterangan" maxlength="60" class="w-full mt-1 text-sm"
                                :error="$errors->has('keterangan')" />
                            <x-input-error :messages="$errors->get('keterangan')" class="mt-1" />
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-2 px-6 py-4 border-t bg-surface-soft border-hairline dark:bg-gray-800/50 dark:border-gray-700">
                    <x-secondary-button type="button" wire:click="tutup"><x-ikon nama="batal" /> Batal</x-secondary-button>
                    <x-primary-button type="button" wire:click="siapkanKonfirmasi" wire:loading.attr="disabled" wire:target="siapkanKonfirmasi">
                        <x-ikon nama="proses" /> Lunaskan {{ number_format($ringkasan['jumlah'], 0, ',', '.') }} Nota
                    </x-primary-button>
                </div>
            @endif

            @if ($konfirmasi)
                <div class="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-gray-900/50"
                    x-data x-init="$nextTick(() => $refs.btnYaLunas?.focus())">
                    <div class="w-full max-w-lg overflow-hidden border shadow-xl bg-canvas rounded-2xl border-hairline dark:bg-gray-900 dark:border-gray-700">
                        <div class="px-5 py-4 border-b border-hairline dark:border-gray-700">
                            <h3 class="text-base font-semibold text-ink dark:text-gray-100">Konfirmasi Pelunasan Kapitasi</h3>
                        </div>
                        <div class="px-5 py-4 space-y-2 text-sm text-body dark:text-gray-300">
                            <p>
                                <strong>{{ number_format($ringkasan['jumlah'], 0, ',', '.') }} nota</strong> BPJS {{ $bulan }}
                                senilai <strong>Rp {{ number_format($ringkasan['total'], 0, ',', '.') }}</strong> akan LUNAS (akun 4103).
                            </p>
                            <p>Tanggal {{ $tanggal }}</p>
                            <p>
                                Kapitasi cair <strong>Rp {{ number_format((int) $cair, 0, ',', '.') }}</strong>{{ (int) $cair > 0 ? ' masuk ' . ($namaKas ?: $cbIdKas) : ' (tidak ada baris Kas TU)' }}
                            </p>
                            @if ($ringkasan['jumlahKecuali'] > 0)
                                <p>{{ number_format($ringkasan['jumlahKecuali'], 0, ',', '.') }} nota dikecualikan dan tetap menjadi piutang.</p>
                            @endif
                            <p class="px-3 py-2 text-xs border rounded-lg text-amber-800 bg-amber-50 border-amber-200 dark:text-amber-200 dark:bg-amber-900/20 dark:border-amber-700">
                                Salah proses bisa dibatalkan utuh lewat <strong>Riwayat Pelunasan</strong>.
                            </p>
                        </div>
                        <div class="flex justify-end gap-2 px-5 py-4 border-t border-hairline bg-surface-soft dark:bg-gray-800/50 dark:border-gray-700">
                            <x-secondary-button type="button" wire:click="batalKonfirmasi"><x-ikon nama="batal" /> Batal</x-secondary-button>
                            <x-primary-button type="button" wire:click="prosesLunas" x-ref="btnYaLunas"
                                wire:loading.attr="disabled" wire:target="prosesLunas">
                                <span wire:loading.remove wire:target="prosesLunas" class="inline-flex items-center gap-2"><x-ikon nama="proses" /> Ya, lunaskan</span>
                                <span wire:loading wire:target="prosesLunas"><x-loading /> Memproses...</span>
                            </x-primary-button>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </x-modal>

    {{-- ============ RIWAYAT PELUNASAN (pembalik) ============ --}}
    <x-modal name="riwayat-pelunasan-kapitasi" size="4xl" focusable>
        <div class="flex flex-col">
            <x-modul-dokumen.header judul="Riwayat Pelunasan Kapitasi" tutup="tutupRiwayat"
                ikon="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z">
                Satu baris = satu proses pelunasan (semua nota bertanggal sama sampai detik). Batalkan bila salah proses.
                <x-slot:badge>
                    <x-badge variant="info">{{ now()->year }}</x-badge>
                    <x-badge variant="gray">{{ count($daftarBatch) }} proses</x-badge>
                </x-slot:badge>
            </x-modul-dokumen.header>

            <div class="px-4 py-4 space-y-3 bg-surface-soft/70 dark:bg-gray-950/20">
                <div class="overflow-hidden border border-hairline rounded-2xl bg-canvas dark:bg-gray-900 dark:border-gray-700">
                    <div class="overflow-x-auto overflow-y-auto max-h-[60vh]">
                        <table class="w-full text-sm">
                            <thead class="sticky top-0 z-10 text-left text-muted bg-surface-soft dark:bg-gray-800 dark:text-gray-300">
                                <tr>
                                    <th class="px-4 py-2 font-semibold">Tanggal Proses</th>
                                    <th class="px-4 py-2 font-semibold">Bulan</th>
                                    <th class="px-4 py-2 font-semibold text-right">Nota</th>
                                    <th class="px-4 py-2 font-semibold text-right">Tagihan</th>
                                    <th class="px-4 py-2 font-semibold text-right">Cair</th>
                                    <th class="px-4 py-2 font-semibold text-right">Selisih</th>
                                    <th class="w-16 px-4 py-2 font-semibold text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-hairline dark:divide-gray-700">
                                @forelse ($daftarBatch as $batch)
                                    @php $selisihBatch = $batch['cair'] - $batch['total']; @endphp
                                    <tr wire:key="batch-kapitasi-{{ $loop->index }}-{{ str_replace([' ', '/', ':'], '', $batch['tgl']) }}">
                                        <td class="px-4 py-2 whitespace-nowrap">
                                            <div class="text-ink dark:text-gray-200">{{ $batch['tgl'] }}</div>
                                            <div class="text-xs text-muted dark:text-gray-400">{{ $batch['petugas'] ?: '-' }}</div>
                                        </td>
                                        <td class="px-4 py-2 font-mono text-ink dark:text-gray-200">{{ $batch['bulan'] }}</td>
                                        <td class="px-4 py-2 font-mono text-right text-ink dark:text-gray-200">{{ number_format($batch['jumlah'], 0, ',', '.') }}</td>
                                        <td class="px-4 py-2 font-mono text-right text-ink dark:text-gray-200 whitespace-nowrap">{{ number_format($batch['total'], 0, ',', '.') }}</td>
                                        <td class="px-4 py-2 font-mono text-right text-ink dark:text-gray-200 whitespace-nowrap">{{ number_format($batch['cair'], 0, ',', '.') }}</td>
                                        <td class="px-4 py-2 font-mono text-right whitespace-nowrap {{ $selisihBatch < 0 ? 'text-rose-700 dark:text-rose-300' : 'text-emerald-700 dark:text-emerald-400' }}">{{ number_format($selisihBatch, 0, ',', '.') }}</td>
                                        <td class="px-4 py-2 text-center">
                                            @if ($batch['boleh'])
                                                <x-hapus-button action="batalBatch('{{ $batch['tgl'] }}')"
                                                    title="Batalkan pelunasan ini (salah proses)"
                                                    :message="'Batalkan pelunasan ' . $batch['tgl'] . '? ' . number_format($batch['jumlah'], 0, ',', '.') . ' nota (Rp ' . number_format($batch['total'], 0, ',', '.') . ') kembali menjadi piutang' . ($batch['cair'] > 0 ? ' dan pencairan Rp ' . number_format($batch['cair'], 0, ',', '.') . ' di Penerimaan Kas TU ikut dihapus.' : '.')"
                                                    confirmText="Ya, batalkan pelunasan" />
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="px-4 py-6 text-center text-muted-soft dark:text-gray-500">Belum ada pelunasan kapitasi tahun ini.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <p class="text-xs text-muted dark:text-gray-400">
                    Pembatalan butuh hak Hapus halaman ini (Role Control) dan hanya untuk tahun berjalan. Ditolak bila ada nota yang
                    sudah menerima pembayaran lain sesudah proses tersebut.
                </p>
            </div>

            <div class="flex justify-end px-6 py-4 border-t bg-canvas border-hairline dark:bg-gray-900 dark:border-gray-700">
                <x-secondary-button type="button" wire:click="tutupRiwayat"><x-ikon nama="batal" /> Tutup</x-secondary-button>
            </div>
        </div>
    </x-modal>
</div>
