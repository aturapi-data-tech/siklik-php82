<?php

namespace App\Support\Keuangan;

/**
 * KATALOG CABANG JURNAL siklik — SUMBER KEBENARAN definisi jurnal untuk laporan keuangan web.
 *
 * Diturunkan 2026-09-11 secara mekanis dari DDL view SKVIEW_ACCOUNTS (46 cabang = 23 pasang cermin), lalu dirawat DI SINI.
 * 2026-12-01: +2 cabang sumber WEB (BAYAR NON MEDIS, tidak ada di view) → 48 cabang = 24 pasang.
 * 2026-12-02: +8 cabang WEB uang muka (DP) supplier PBF & non-medis → 56 cabang = 28 pasang.
 * Cabang baru ditambahkan BERPASANGAN di AKHIR daftar (siklik:cek-invarian membaca pasangan per dua urutan).
 * SIKEU mengenali cabang dari `kunci` (Jurnal::kunciCabang), bukan nomor urut. Cara lengkap: docs/jurnal-keuangan.md.
 * View SKVIEW_ACCOUNTS / _LABARUGI / _NERACA kini hanya untuk form Oracle 6i; halaman web (Buku Besar,
 * Cek Saldo Kas, Laba Rugi, Neraca) membaca tabel transaksi langsung lewat App\Support\Keuangan\Jurnal.
 *
 * Tiap cabang = satu SELECT 6 kolom (urutan sama dengan view; siklik tidak punya kolom SHIFT):
 *   label      : ekspresi TXN_NAME (kata pertama dipakai rekap per jenis)
 *   akun       : TXN_ACC   — akun pemilik baris (debit/kredit = D/K akun ini)
 *   akunLawan  : TXN_ACC_K — akun lawan
 *   tanggal    : kolom tanggal tabel sumber   debit/kredit : ekspresi TXN_D / TXN_K
 *   from / where : klausa FROM / WHERE (boleh kosong)
 * Akun ditulis 'conf:N' = akun konfigurasi skacc_confacctxns.conf_id = N (dipangkas di PHP bila bukan akun
 * yang diminta), atau kolom akun tabel sumber (b.acc_id = skacc_carabayars / skacc_tucicos) yang diberi predikat.
 * HPP (cabang view SKVIEW_ACCOUNTS_LABARUGI) TIDAK di sini — dihitung App\Support\Keuangan\Hpp dan disisipkan
 * Jurnal sebagai cabang semu per tahun, karena view HPP-nya membaca SKVIEW_ACCOUNTS (hasil tak stabil di 10g).
 *
 * Catatan asimetri warisan view (dipertahankan apa adanya, tinjau bila ingin diseragamkan):
 *   - RCV DISKON TOTAL / MATERAI / PPN: cabang cermin kedua memfilter nilai > 0, cabang pertama tidak.
 *   - BAYAR APOTEK/RJ (cash in) dan BAYAR RCV (cash out) tidak memfilter status dokumen.
 *   - Label 'SLS DISKON ITEM TRANSAKSI' dipakai kedua cabang cermin (view aslinya begitu).
 */
final class JurnalCabang
{
    /**
     * conf_id semu akun hutang supplier NON-MEDIS (siklik tak punya baris konfigurasinya; sirus: RCVNON1).
     * Diselesaikan Jurnal::konfigurasiAkun(): baris skacc_confacctxns dengan conf_id ini bila kelak dibuat →
     * config('keuangan.akun_hutang_non_medis') → akun conf 8 (HUTANG, sama dengan hutang PBF).
     */
    public const CONF_HUTANG_NON_MEDIS = 'HUTANG_NON_MEDIS';

    /** conf_id akun UANG MUKA PEMBELIAN (DP supplier PBF & non-medis) — baris dibuat DDL upgrade_siklik_php82.sql bagian 4h (akun 1153). */
    public const CONF_UANG_MUKA = '14';

    /**
     * Netto nota penerimaan obat (alias tabel `a` = SKTXN_RCVHDRS) = Σ detail setelah diskon kaskade − diskon nota.
     * Dasar kolom TOTALPPN & TOTALALL view SKVIEW_RCVHDRS, ditulis langsung supaya jurnal/arus kas & tutup buku
     * tidak membaca view (2026-12-02). NULL bila nota tanpa detail (sama dengan view).
     */
    public const RCV_NETTO = '((select sum((nvl(qty,0)*nvl(cost_price,0))-((nvl(qty,0)*nvl(cost_price,0))*nvl(dtl_persen,0)/100)-nvl(dtl_diskon,0)-(((nvl(qty,0)*nvl(cost_price,0))-((nvl(qty,0)*nvl(cost_price,0))*nvl(dtl_persen,0)/100)-nvl(dtl_diskon,0))*(nvl(dtl_persen1,0)/100))-nvl(dtl_diskon1,0)) from sktxn_rcvdtls z where z.rcv_no=a.rcv_no)-nvl(a.rcv_diskon,0))';

    /** PPN nota = netto × rcv_ppn / 100 (kolom TOTALPPN view). Join supplier (b) dipertahankan seperti view. */
    private const RCV_TOTAL_PPN = self::RCV_NETTO.'*nvl(a.rcv_ppn,0)/100';

    /**
     * 'sumber' (opsional, hanya cabang 'WEB') = cabang tanpa padanan di view 6i; siklik:verif-jurnal mengecualikannya.
     *
     * @return list<array{sumber?:string,label:string,akun:string,akunLawan:string,tanggal:string,debit:string,kredit:string,from:string,where:string}>
     */
    public static function semua(): array
    {
        return [
            [
                'label'     => '\'BAYAR APOTEK NOTA No\'||(select string_AGG(sls_no) from SKTXN_CASHINDTLS where cashin_no=a.cashin_no)',
                'akun'      => 'b.acc_id',
                'akunLawan' => 'conf:7',
                'tanggal'   => 'cashin_date',
                'debit'     => 'cashin_value',
                'kredit'    => '0',
                'from'      => 'SKTXN_CASHINHDRS a, SKACC_CARABAYARS b',
                'where'     => 'a.cb_id=b.cb_id',
            ],
            [
                'label'     => '\'BAYAR PIUTANG APOTEK NOTA No\'||(select string_AGG(sls_no) from SKTXN_CASHINDTLS where cashin_no=a.cashin_no)',
                'akun'      => 'conf:7',
                'akunLawan' => 'b.acc_id',
                'tanggal'   => 'cashin_date',
                'debit'     => '0',
                'kredit'    => 'cashin_value',
                'from'      => 'SKTXN_CASHINHDRS a, SKACC_CARABAYARS b',
                'where'     => 'a.cb_id=b.cb_id',
            ],
            [
                'label'     => '\'SLS TRANSAKSI\'',
                'akun'      => 'conf:1',
                'akunLawan' => 'conf:7',
                'tanggal'   => 'sls_date',
                'debit'     => '0',
                'kredit'    => '(select nvl(sum(nvl(qty,0)*nvl(sales_price,0)),0) from sktxn_slsdtls where sls_no=a.sls_no)',
                'from'      => 'SKTXN_SLSHDRS a',
                'where'     => 'sls_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'SLS PIUTANG TRANSAKSI\'',
                'akun'      => 'conf:7',
                'akunLawan' => 'conf:1',
                'tanggal'   => 'sls_date',
                'debit'     => '(select nvl(sum(nvl(qty,0)*nvl(sales_price,0)),0) from sktxn_slsdtls where sls_no=a.sls_no)',
                'kredit'    => '0',
                'from'      => 'SKTXN_SLSHDRS a',
                'where'     => 'sls_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'SLS DISKON ITEM TRANSAKSI\'',
                'akun'      => 'conf:5',
                'akunLawan' => 'conf:7',
                'tanggal'   => 'sls_date',
                'debit'     => '(select nvl( sum(/**/((nvl(qty,0)*nvl(sales_price,0))*nvl(dtl_persen,0)/100)/**/+/**/nvl(dtl_diskon,0)/**/),0) from sktxn_slsdtls where sls_no=a.sls_no)',
                'kredit'    => '0',
                'from'      => 'SKTXN_SLSHDRS a',
                'where'     => 'sls_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'SLS DISKON ITEM TRANSAKSI\'',
                'akun'      => 'conf:7',
                'akunLawan' => 'conf:5',
                'tanggal'   => 'sls_date',
                'debit'     => '0',
                'kredit'    => '(select nvl( sum(/**/((nvl(qty,0)*nvl(sales_price,0))*nvl(dtl_persen,0)/100)/**/+/**/nvl(dtl_diskon,0)/**/),0) from sktxn_slsdtls where sls_no=a.sls_no)',
                'from'      => 'SKTXN_SLSHDRS a',
                'where'     => 'sls_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'SLS DISKON TOTAL TRANSAKSI\'',
                'akun'      => 'conf:5',
                'akunLawan' => 'conf:7',
                'tanggal'   => 'sls_date',
                'debit'     => 'nvl(sls_diskon,0)',
                'kredit'    => '0',
                'from'      => 'SKTXN_SLSHDRS a',
                'where'     => 'sls_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'SLS DISKON TOTAL TRANSAKSI\'',
                'akun'      => 'conf:7',
                'akunLawan' => 'conf:5',
                'tanggal'   => 'sls_date',
                'debit'     => '0',
                'kredit'    => 'nvl(sls_diskon,0)',
                'from'      => 'SKTXN_SLSHDRS a',
                'where'     => 'sls_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'BAYAR RCV CASH OUT\'',
                'akun'      => 'b.acc_id',
                'akunLawan' => 'conf:8',
                'tanggal'   => 'cashout_date',
                'debit'     => '0',
                'kredit'    => 'cashout_value',
                'from'      => 'SKTXN_CASHOUTHDRS a, SKACC_CARABAYARS b',
                // Bayar dari saldo DP (cashout_value NULL + topup) bukan kas keluar → dikecualikan; data lama tak berubah.
                'where'     => 'a.cb_id=b.cb_id and (cashout_value is not null or cashout_value_topup is null)',
            ],
            [
                'label'     => '\'BAYAR HUTANG RCV\'',
                'akun'      => 'conf:8',
                'akunLawan' => 'b.acc_id',
                'tanggal'   => 'cashout_date',
                'debit'     => 'cashout_value',
                'kredit'    => '0',
                'from'      => 'SKTXN_CASHOUTHDRS a, SKACC_CARABAYARS b',
                // Bayar dari saldo DP (cashout_value NULL + topup) bukan kas keluar → dikecualikan; data lama tak berubah.
                'where'     => 'a.cb_id=b.cb_id and (cashout_value is not null or cashout_value_topup is null)',
            ],
            [
                'label'     => '\'RCV TRANSAKSI\'',
                'akun'      => 'conf:2',
                'akunLawan' => 'conf:8',
                'tanggal'   => 'RCV_date',
                'debit'     => '(select nvl(sum(nvl(qty,0)*nvl(cost_price,0)),0) from sktxn_RCVdtls where RCV_no=a.RCV_no)',
                'kredit'    => '0',
                'from'      => 'SKTXN_RCVHDRS a',
                'where'     => 'RCV_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RCV HUTANG TRANSAKSI\'',
                'akun'      => 'conf:8',
                'akunLawan' => 'conf:2',
                'tanggal'   => 'RCV_date',
                'debit'     => '0',
                'kredit'    => '(select nvl(sum(nvl(qty,0)*nvl(cost_price,0)),0) from sktxn_RCVdtls where RCV_no=a.RCV_no)',
                'from'      => 'SKTXN_RCVHDRS a',
                'where'     => 'RCV_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RCV DISKON ITEM TRANSAKSI\'',
                'akun'      => 'conf:6',
                'akunLawan' => 'conf:8',
                'tanggal'   => 'RCV_date',
                'debit'     => '0',
                'kredit'    => '(select sum(nvl(qty,0)*nvl(cost_price,0))- sum( /*persen1*/(nvl(qty,0)*nvl(cost_price,0))/**/-/**/((nvl(qty,0)*nvl(cost_price,0))*nvl(dtl_persen,0)/100)/**/-/**/nvl(dtl_diskon,0)- /*persen2*/(((nvl(qty,0)*nvl(cost_price,0))/**/-/**/((nvl(qty,0)*nvl(cost_price,0))*nvl(dtl_persen,0)/100)/**/-/**/nvl(dtl_diskon,0))* (nvl(dtl_persen1,0)/100))-/**/nvl(dtl_diskon1,0)) from sktxn_RCVdtls where RCV_no=a.RCV_no)',
                'from'      => 'SKTXN_RCVHDRS a',
                'where'     => 'RCV_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RCV DISKON ITEM TRANSAKSI\'',
                'akun'      => 'conf:8',
                'akunLawan' => 'conf:6',
                'tanggal'   => 'RCV_date',
                'debit'     => '(select sum(nvl(qty,0)*nvl(cost_price,0))- sum( /*persen1*/(nvl(qty,0)*nvl(cost_price,0))/**/-/**/((nvl(qty,0)*nvl(cost_price,0))*nvl(dtl_persen,0)/100)/**/-/**/nvl(dtl_diskon,0)- /*persen2*/(((nvl(qty,0)*nvl(cost_price,0))/**/-/**/((nvl(qty,0)*nvl(cost_price,0))*nvl(dtl_persen,0)/100)/**/-/**/nvl(dtl_diskon,0))* (nvl(dtl_persen1,0)/100))-/**/nvl(dtl_diskon1,0)) from sktxn_RCVdtls where RCV_no=a.RCV_no)',
                'kredit'    => '0',
                'from'      => 'SKTXN_RCVHDRS a',
                'where'     => 'RCV_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RCV DISKON TOTAL TRANSAKSI\'',
                'akun'      => 'conf:6',
                'akunLawan' => 'conf:8',
                'tanggal'   => 'RCV_date',
                'debit'     => '0',
                'kredit'    => 'nvl(RCV_diskon,0)',
                'from'      => 'SKTXN_RCVHDRS a',
                'where'     => 'RCV_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RCV DISKON TOTAL TRANSAKSI\'',
                'akun'      => 'conf:8',
                'akunLawan' => 'conf:6',
                'tanggal'   => 'RCV_date',
                'debit'     => 'nvl(RCV_diskon,0)',
                'kredit'    => '0',
                'from'      => 'SKTXN_RCVHDRS a',
                'where'     => 'RCV_status in (\'H\',\'L\') and nvl(RCV_diskon,0)>0',
            ],
            [
                'label'     => '\'RCV MATERAI TOTAL TRANSAKSI\'',
                'akun'      => 'conf:8',
                'akunLawan' => 'conf:12',
                'tanggal'   => 'RCV_date',
                'debit'     => '0',
                'kredit'    => 'nvl(RCV_materai,0)',
                'from'      => 'SKTXN_RCVHDRS a',
                'where'     => 'RCV_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RCV MATERAI TOTAL TRANSAKSI\'',
                'akun'      => 'conf:12',
                'akunLawan' => 'conf:8',
                'tanggal'   => 'RCV_date',
                'debit'     => 'nvl(RCV_materai,0)',
                'kredit'    => '0',
                'from'      => 'SKTXN_RCVHDRS a',
                'where'     => 'RCV_status in (\'H\',\'L\') and nvl(RCV_materai,0)>0',
            ],
            [
                'label'     => '\'RCV PPN TOTAL TRANSAKSI\'',
                'akun'      => 'conf:8',
                'akunLawan' => 'conf:13',
                'tanggal'   => 'RCV_date',
                'debit'     => '0',
                'kredit'    => 'nvl('.self::RCV_TOTAL_PPN.',0)',
                'from'      => 'SKTXN_RCVHDRS a, SKMST_SUPPLIERS b',
                'where'     => 'a.supp_id=b.supp_id and RCV_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RCV PPN TOTAL TRANSAKSI\'',
                'akun'      => 'conf:13',
                'akunLawan' => 'conf:8',
                'tanggal'   => 'RCV_date',
                'debit'     => 'nvl('.self::RCV_TOTAL_PPN.',0)',
                'kredit'    => '0',
                'from'      => 'SKTXN_RCVHDRS a, SKMST_SUPPLIERS b',
                'where'     => 'a.supp_id=b.supp_id and RCV_status in (\'H\',\'L\') and nvl('.self::RCV_TOTAL_PPN.',0)>0',
            ],
            [
                // Keterangan petugas ikut dalam kurung (pola BAYAR RJ): rekap per jenis tetap 'CASH OUT' (2 kata pertama).
                'label'     => '\'CASH OUT (\'||a.co_desc||\')\'',
                'akun'      => 'b.acc_id',
                'akunLawan' => '(select y.acc_id from SKTXN_TUCASHOUTS x,SKACC_CARABAYARS y where x.CB_ID=y.CB_ID and CO_STATUS=\'L\' and CO_NO=a.co_no)',
                'tanggal'   => 'co_date',
                'debit'     => 'nvl(co_nominal,0)',
                'kredit'    => '0',
                'from'      => 'SKTXN_TUCASHOUTS a, SKACC_TUCICOS b',
                'where'     => 'a.TUCICO_ID=b.TUCICO_ID and CO_STATUS=\'L\'',
            ],
            [
                // Keterangan petugas ikut dalam kurung (pola BAYAR RJ): rekap per jenis tetap 'CASH OUT' (2 kata pertama).
                'label'     => '\'CASH OUT (\'||a.co_desc||\')\'',
                'akun'      => 'b.acc_id',
                'akunLawan' => '(select y.acc_id from SKTXN_TUCASHOUTS x,SKACC_TUCICOS y where x.TUCICO_ID=y.TUCICO_ID and CO_STATUS=\'L\' and CO_NO=a.co_no)',
                'tanggal'   => 'co_date',
                'debit'     => '0',
                'kredit'    => 'nvl(co_nominal,0)',
                'from'      => 'SKTXN_TUCASHOUTS a, SKACC_CARABAYARS b',
                'where'     => 'a.CB_ID=b.CB_ID and CO_STATUS=\'L\'',
            ],
            [
                // Keterangan petugas ikut dalam kurung (pola BAYAR RJ): rekap per jenis tetap 'CASH IN' (2 kata pertama).
                'label'     => '\'CASH IN (\'||a.ci_desc||\')\'',
                'akun'      => 'b.acc_id',
                'akunLawan' => '(select y.acc_id from SKTXN_TUCASHINS x,SKACC_CARABAYARS y where x.CB_ID=y.CB_ID and CI_STATUS=\'L\' and CI_NO=a.ci_no)',
                'tanggal'   => 'ci_date',
                'debit'     => '0',
                'kredit'    => 'nvl(ci_nominal,0)',
                'from'      => 'SKTXN_TUCASHINS a, SKACC_TUCICOS b',
                'where'     => 'a.TUCIco_ID=b.TUCIco_ID and ci_STATUS=\'L\'',
            ],
            [
                // Keterangan petugas ikut dalam kurung (pola BAYAR RJ): rekap per jenis tetap 'CASH IN' (2 kata pertama).
                'label'     => '\'CASH IN (\'||a.ci_desc||\')\'',
                'akun'      => 'b.acc_id',
                'akunLawan' => '(select y.acc_id from SKTXN_TUCASHINS x,SKACC_TUCICOS y where x.TUCICO_ID=y.TUCICO_ID and CI_STATUS=\'L\' and CI_NO=a.ci_no)',
                'tanggal'   => 'ci_date',
                'debit'     => 'nvl(ci_nominal,0)',
                'kredit'    => '0',
                'from'      => 'SKTXN_TUCASHINS a, SKACC_CARABAYARS b',
                'where'     => 'a.CB_ID=b.CB_ID and ci_STATUS=\'L\'',
            ],
            [
                // Label 2026-12-01 (pola sirus c27078403): nama pasien / no RM / no RJ dari tabel saat query, bukan rjc_desc
                // (isi rjc_desc tak seragam: siklik-lite 'NAMA / rj_no', kasir web 'reg_no / rj_no'). Dua kata pertama
                // tetap 'BAYAR RJ' (rekap per jenis); siklik tak punya penanda PIUT di rjc_desc seperti sirus.
                'label'     => '\'BAYAR RJ (\'||(select p.reg_name||\' / \'||h.reg_no from sktxn_rjhdrs h, skmst_pasiens p where h.rj_no=a.rj_no and p.reg_no(+)=h.reg_no)||\' / \'||a.rj_no||\')\'',
                'akun'      => 'b.acc_id',
                'akunLawan' => 'conf:7',
                'tanggal'   => 'RJC_DATE',
                'debit'     => 'RJC_NOMINAL',
                'kredit'    => '0',
                'from'      => 'SKTXN_RJCASHINS a, SKACC_CARABAYARS b',
                'where'     => 'a.cb_id=b.cb_id',
            ],
            [
                'label'     => '\'BAYAR PIUTANG RJ (\'||(select p.reg_name||\' / \'||h.reg_no from sktxn_rjhdrs h, skmst_pasiens p where h.rj_no=a.rj_no and p.reg_no(+)=h.reg_no)||\' / \'||a.rj_no||\')\'',
                'akun'      => 'conf:7',
                'akunLawan' => 'b.acc_id',
                'tanggal'   => 'RJC_DATE',
                'debit'     => '0',
                'kredit'    => 'RJC_NOMINAL',
                'from'      => 'SKTXN_RJCASHINS a, SKACC_CARABAYARS b',
                'where'     => 'a.cb_id=b.cb_id',
            ],
            [
                'label'     => '\'RJ JD TRANSAKSI\'',
                'akun'      => 'conf:1',
                'akunLawan' => 'conf:7',
                'tanggal'   => 'rj_date',
                'debit'     => '0',
                'kredit'    => '(select nvl(sum(ACCDOC_price),0) from sktxn_rjaccdocs where rj_no=a.rj_no)',
                'from'      => 'sktxn_rjhdrs a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ JD PIUTANG TRANSAKSI\'',
                'akun'      => 'conf:7',
                'akunLawan' => 'conf:1',
                'tanggal'   => 'rj_date',
                'debit'     => '(select nvl(sum(ACCDOC_price),0) from sktxn_rjaccdocs where rj_no=a.rj_no)',
                'kredit'    => '0',
                'from'      => 'sktxn_rjhdrs a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ OBAT TRANSAKSI\'',
                'akun'      => 'conf:1',
                'akunLawan' => 'conf:7',
                'tanggal'   => 'rj_date',
                'debit'     => '0',
                'kredit'    => '(select nvl(sum(qty*price),0) from sktxn_rjobats where rj_no=a.rj_no)',
                'from'      => 'sktxn_rjhdrs a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ OBAT PIUTANG TRANSAKSI\'',
                'akun'      => 'conf:7',
                'akunLawan' => 'conf:1',
                'tanggal'   => 'rj_date',
                'debit'     => '(select nvl(sum(qty*price),0) from sktxn_rjobats where rj_no=a.rj_no)',
                'kredit'    => '0',
                'from'      => 'sktxn_rjhdrs a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ JK TRANSAKSI\'',
                'akun'      => 'conf:1',
                'akunLawan' => 'conf:7',
                'tanggal'   => 'rj_date',
                'debit'     => '0',
                'kredit'    => '(select nvl(sum(ACTE_price),0) from SKTXN_RJACTEMPS where rj_no=a.rj_no)',
                'from'      => 'sktxn_rjhdrs a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ JK PIUTANG TRANSAKSI\'',
                'akun'      => 'conf:7',
                'akunLawan' => 'conf:1',
                'tanggal'   => 'rj_date',
                'debit'     => '(select nvl(sum(ACTE_price),0) from SKTXN_RJACTEMPS where rj_no=a.rj_no)',
                'kredit'    => '0',
                'from'      => 'sktxn_rjhdrs a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ LAB TRANSAKSI\'',
                'akun'      => 'conf:1',
                'akunLawan' => 'conf:7',
                'tanggal'   => 'rj_date',
                'debit'     => '0',
                'kredit'    => '(select nvl(sum(lab_price),0) from sktxn_rjlabs where rj_no=a.rj_no)',
                'from'      => 'sktxn_rjhdrs a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ LAB PIUTANG TRANSAKSI\'',
                'akun'      => 'conf:7',
                'akunLawan' => 'conf:1',
                'tanggal'   => 'rj_date',
                'debit'     => '(select nvl(sum(lab_price),0) from sktxn_rjlabs where rj_no=a.rj_no)',
                'kredit'    => '0',
                'from'      => 'sktxn_rjhdrs a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ JM TRANSAKSI\'',
                'akun'      => 'conf:1',
                'akunLawan' => 'conf:7',
                'tanggal'   => 'rj_date',
                'debit'     => '0',
                'kredit'    => '(select nvl(sum(pact_price),0) from SKTXN_RJACTPARAMS where rj_no=a.rj_no)',
                'from'      => 'sktxn_rjhdrs a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ JM PIUTANG TRANSAKSI\'',
                'akun'      => 'conf:7',
                'akunLawan' => 'conf:1',
                'tanggal'   => 'rj_date',
                'debit'     => '(select nvl(sum(pact_price),0) from SKTXN_RJACTPARAMS where rj_no=a.rj_no)',
                'kredit'    => '0',
                'from'      => 'sktxn_rjhdrs a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ RAD TRANSAKSI\'',
                'akun'      => 'conf:1',
                'akunLawan' => 'conf:7',
                'tanggal'   => 'rj_date',
                'debit'     => '0',
                'kredit'    => '(select nvl(sum(rad_price),0) from sktxn_rjrads where rj_no=a.rj_no)',
                'from'      => 'sktxn_rjhdrs a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ RAD PIUTANG TRANSAKSI\'',
                'akun'      => 'conf:7',
                'akunLawan' => 'conf:1',
                'tanggal'   => 'rj_date',
                'debit'     => '(select nvl(sum(rad_price),0) from sktxn_rjrads where rj_no=a.rj_no)',
                'kredit'    => '0',
                'from'      => 'sktxn_rjhdrs a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ LAIN TRANSAKSI\'',
                'akun'      => 'conf:1',
                'akunLawan' => 'conf:7',
                'tanggal'   => 'rj_date',
                'debit'     => '0',
                'kredit'    => '(select nvl(sum(other_price),0) from sktxn_rjothers where rj_no=a.rj_no)',
                'from'      => 'sktxn_rjhdrs a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ LAIN PIUTANG TRANSAKSI\'',
                'akun'      => 'conf:7',
                'akunLawan' => 'conf:1',
                'tanggal'   => 'rj_date',
                'debit'     => '(select nvl(sum(other_price),0) from sktxn_rjothers where rj_no=a.rj_no)',
                'kredit'    => '0',
                'from'      => 'sktxn_rjhdrs a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ RJ ADMIN TRANSAKSI\'',
                'akun'      => 'conf:1',
                'akunLawan' => 'conf:7',
                'tanggal'   => 'rj_date',
                'debit'     => '0',
                'kredit'    => 'rj_admin',
                'from'      => 'sktxn_rjhdrs a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ RJ ADMIN PIUTANG TRANSAKSI\'',
                'akun'      => 'conf:7',
                'akunLawan' => 'conf:1',
                'tanggal'   => 'rj_date',
                'debit'     => 'rj_admin',
                'kredit'    => '0',
                'from'      => 'sktxn_rjhdrs a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ RS ADMIN TRANSAKSI\'',
                'akun'      => 'conf:1',
                'akunLawan' => 'conf:7',
                'tanggal'   => 'rj_date',
                'debit'     => '0',
                'kredit'    => 'rs_admin',
                'from'      => 'sktxn_rjhdrs a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ RS ADMIN PIUTANG TRANSAKSI\'',
                'akun'      => 'conf:7',
                'akunLawan' => 'conf:1',
                'tanggal'   => 'rj_date',
                'debit'     => 'rs_admin',
                'kredit'    => '0',
                'from'      => 'sktxn_rjhdrs a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ DISKON TOTAL TRANSAKSI\'',
                'akun'      => 'conf:5',
                'akunLawan' => 'conf:7',
                'tanggal'   => 'rj_date',
                'debit'     => 'nvl(RJ_DISKON,0)',
                'kredit'    => '0',
                'from'      => 'SKTXN_RJHDRS a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],
            [
                'label'     => '\'RJ DISKON TOTAL TRANSAKSI\'',
                'akun'      => 'conf:7',
                'akunLawan' => 'conf:5',
                'tanggal'   => 'rj_date',
                'debit'     => '0',
                'kredit'    => 'nvl(RJ_DISKON,0)',
                'from'      => 'SKTXN_RJHDRS a',
                'where'     => 'txn_status in (\'H\',\'L\')',
            ],

            // ── NON-MEDIS (sumber WEB — tidak ada di view SKVIEW_ACCOUNTS / form 6i) ──
            // Ditambahkan 2026-12-01, paritas sirus 7acfc5b1b: bayar hutang supplier non-medis (menu Pembayaran
            // Hutang Non-Medis & bayar langsung di Penerimaan Non-Medis → SKTXN_CASHOUTHDRNONS) harus mengurangi kas.
            //   BAYAR NON MEDIS : kas (cara bayar b.acc_id) K ↔ hutang non-medis D
            // Akun hutang non-medis = 'conf:'.CONF_HUTANG_NON_MEDIS, diselesaikan Jurnal::konfigurasiAkun()
            // (baris skacc_confacctxns conf_id itu bila ada → config keuangan.akun_hutang_non_medis → akun conf 8 HUTANG).
            // Penerimaan non-medis (SKTXN_RCVHDRNONS) BELUM dijurnal (siklik tak punya akun persediaan non-medis) —
            // hutang di Neraca berkurang oleh bayar non-medis tanpa pasangan kreditnya; lihat docs/jurnal-keuangan.md.
            // Cabang DP/topup (BAYAR … TOPUP / DIMUKA) ada di akhir daftar (2026-12-02).
            [
                'sumber'    => 'WEB',
                'label'     => '\'BAYAR NON MEDIS / \'||(select supp_name from skmst_suppliers x where x.supp_id=a.supp_id)',
                'akun'      => 'b.acc_id',
                'akunLawan' => 'conf:'.self::CONF_HUTANG_NON_MEDIS,
                'tanggal'   => 'cashout_date',
                'debit'     => '0',
                'kredit'    => 'cashout_value',
                'from'      => 'SKTXN_CASHOUTHDRNONS a, SKACC_CARABAYARS b',
                'where'     => 'a.cb_id=b.cb_id and nvl(cashout_value,0)>0',
            ],
            [
                'sumber'    => 'WEB',
                'label'     => '\'BAYAR NON MEDIS / \'||(select supp_name from skmst_suppliers x where x.supp_id=a.supp_id)',
                'akun'      => 'conf:'.self::CONF_HUTANG_NON_MEDIS,
                'akunLawan' => 'b.acc_id',
                'tanggal'   => 'cashout_date',
                'debit'     => 'cashout_value',
                'kredit'    => '0',
                'from'      => 'SKTXN_CASHOUTHDRNONS a, SKACC_CARABAYARS b',
                'where'     => 'a.cb_id=b.cb_id and nvl(cashout_value,0)>0',
            ],

            // ── UANG MUKA (DP) SUPPLIER — sumber WEB, port sirus 2026-12-02 (DDL upgrade_siklik_php82.sql bagian 4h) ──
            //   BAYAR PBF TOPUP        : uang muka (conf 14 → 1153) K ↔ hutang (conf 8) D — kas TIDAK berubah
            //   BAYAR DIMUKA PBF       : kas (cara bayar b.acc_id) K ↔ uang muka D
            //   BAYAR NON MEDIS TOPUP  : uang muka K ↔ hutang non-medis D
            //   BAYAR DIMUKA NON MEDIS : kas K ↔ uang muka D (akun uang muka dipakai bersama PBF)
            [
                'sumber'    => 'WEB',
                'label'     => '\'BAYAR PBF TOPUP / \'||(select supp_name from skmst_suppliers x where x.supp_id=a.supp_id)',
                'akun'      => 'conf:'.self::CONF_UANG_MUKA,
                'akunLawan' => 'conf:8',
                'tanggal'   => 'cashout_date',
                'debit'     => '0',
                'kredit'    => 'cashout_value_topup',
                'from'      => 'SKTXN_CASHOUTHDRS a',
                'where'     => 'nvl(cashout_value_topup,0)>0',
            ],
            [
                'sumber'    => 'WEB',
                'label'     => '\'BAYAR PBF TOPUP / \'||(select supp_name from skmst_suppliers x where x.supp_id=a.supp_id)',
                'akun'      => 'conf:8',
                'akunLawan' => 'conf:'.self::CONF_UANG_MUKA,
                'tanggal'   => 'cashout_date',
                'debit'     => 'cashout_value_topup',
                'kredit'    => '0',
                'from'      => 'SKTXN_CASHOUTHDRS a',
                'where'     => 'nvl(cashout_value_topup,0)>0',
            ],
            [
                'sumber'    => 'WEB',
                'label'     => '\'BAYAR DIMUKA PBF / \'||(select supp_name from skmst_suppliers x where x.supp_id=a.supp_id)',
                'akun'      => 'b.acc_id',
                'akunLawan' => 'conf:'.self::CONF_UANG_MUKA,
                'tanggal'   => 'cashout_date',
                'debit'     => '0',
                'kredit'    => 'cashout_value',
                'from'      => 'SKTXN_CASHOUTHDRTOPUPS a, SKACC_CARABAYARS b',
                'where'     => 'a.cb_id=b.cb_id',
            ],
            [
                'sumber'    => 'WEB',
                'label'     => '\'BAYAR DIMUKA PBF / \'||(select supp_name from skmst_suppliers x where x.supp_id=a.supp_id)',
                'akun'      => 'conf:'.self::CONF_UANG_MUKA,
                'akunLawan' => 'b.acc_id',
                'tanggal'   => 'cashout_date',
                'debit'     => 'cashout_value',
                'kredit'    => '0',
                'from'      => 'SKTXN_CASHOUTHDRTOPUPS a, SKACC_CARABAYARS b',
                'where'     => 'a.cb_id=b.cb_id',
            ],
            [
                'sumber'    => 'WEB',
                'label'     => '\'BAYAR NON MEDIS TOPUP / \'||(select supp_name from skmst_suppliers x where x.supp_id=a.supp_id)',
                'akun'      => 'conf:'.self::CONF_UANG_MUKA,
                'akunLawan' => 'conf:'.self::CONF_HUTANG_NON_MEDIS,
                'tanggal'   => 'cashout_date',
                'debit'     => '0',
                'kredit'    => 'cashout_value_topup',
                'from'      => 'SKTXN_CASHOUTHDRNONS a',
                'where'     => 'nvl(cashout_value_topup,0)>0',
            ],
            [
                'sumber'    => 'WEB',
                'label'     => '\'BAYAR NON MEDIS TOPUP / \'||(select supp_name from skmst_suppliers x where x.supp_id=a.supp_id)',
                'akun'      => 'conf:'.self::CONF_HUTANG_NON_MEDIS,
                'akunLawan' => 'conf:'.self::CONF_UANG_MUKA,
                'tanggal'   => 'cashout_date',
                'debit'     => 'cashout_value_topup',
                'kredit'    => '0',
                'from'      => 'SKTXN_CASHOUTHDRNONS a',
                'where'     => 'nvl(cashout_value_topup,0)>0',
            ],
            [
                'sumber'    => 'WEB',
                'label'     => '\'BAYAR DIMUKA NON MEDIS / \'||(select supp_name from skmst_suppliers x where x.supp_id=a.supp_id)',
                'akun'      => 'b.acc_id',
                'akunLawan' => 'conf:'.self::CONF_UANG_MUKA,
                'tanggal'   => 'cashout_date',
                'debit'     => '0',
                'kredit'    => 'cashout_value',
                'from'      => 'SKTXN_CASHOUTHDRTOPUPNONS a, SKACC_CARABAYARS b',
                'where'     => 'a.cb_id=b.cb_id',
            ],
            [
                'sumber'    => 'WEB',
                'label'     => '\'BAYAR DIMUKA NON MEDIS / \'||(select supp_name from skmst_suppliers x where x.supp_id=a.supp_id)',
                'akun'      => 'conf:'.self::CONF_UANG_MUKA,
                'akunLawan' => 'b.acc_id',
                'tanggal'   => 'cashout_date',
                'debit'     => 'cashout_value',
                'kredit'    => '0',
                'from'      => 'SKTXN_CASHOUTHDRTOPUPNONS a, SKACC_CARABAYARS b',
                'where'     => 'a.cb_id=b.cb_id',
            ],
        ];
    }
}
