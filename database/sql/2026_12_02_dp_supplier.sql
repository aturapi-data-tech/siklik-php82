-- =============================================================================
-- File   : 2026_12_02_dp_supplier.sql
-- Tujuan : Uang muka (DP / topup) supplier PBF & non-medis — port model sirus-php82
--          (fc1db3308, 7cc702ede, 934924154; sirus docs/ddl-opname-dp-supplier.sql) ke skema siklik.
--
--   SKTXN_CASHOUTHDRTOPUPS / ...TOPUPNONS (baru) : setoran DP ke supplier, tidak terikat nota.
--        Pola SKTXN_CASHOUTHDRS siklik (KASIR_ID + CB_ID = kas sumber), nomor dari CASHOUT_SEQ /
--        CASHOUTNON_SEQ (sama dengan kas keluar pembayaran hutang).
--   SKTXN_CASHOUTHDRS[NONS].CASHOUT_VALUE_TOPUP (baru) : bagian pembayaran hutang yang diambil dari
--        saldo DP. Bayar dari DP: CASHOUT_VALUE NULL + CASHOUT_VALUE_TOPUP terisi (DP tak dicampur tunai).
--   SKTXN_SODPSUPPS / SKTXN_SODPSUPPNONS (baru) : opname saldo DP (koreksi bertanggal, TIDAK dijurnal).
--   Akun 1153 UANG MUKA PEMBELIAN + SKACC_CONFACCTXNS conf_id 14 → dipakai jurnal DP
--        (App\Support\Keuangan\JurnalCabang::CONF_UANG_MUKA), bersama PBF & non-medis.
--
--   SKTXN_SALDOAWALHUTANGS.SAH_VALUE_TOP (baru) : saldo awal DP per supplier PBF, ditulis Tutup Buku Hutang.
--
-- Saldo DP = SAH_VALUE_TOP tahun terakhir + setor − CASHOUT_VALUE_TOPUP sejak 1 Jan tahun itu + Σ opname
-- (App\Support\Keuangan\SaldoDpSupplier, pola sirus). Non-medis: tanpa tabel saldo awal → semua transaksi.
--
-- Cara pakai (sebagai pemilik schema SIKLIK):
--   sqlplus siklik/<password>@//<host>:1521/<service> @2026_12_02_dp_supplier.sql
-- Idempotent — tiap objek dicek dulu, aman dijalankan ulang. Jalankan SEBELUM deploy kode:
-- jurnal & pembayaran hutang membaca CASHOUT_VALUE_TOPUP.
-- =============================================================================
DECLARE
  v_ada NUMBER;

  PROCEDURE jalankan(p_sql VARCHAR2) IS
  BEGIN
    EXECUTE IMMEDIATE p_sql;
  END;

  FUNCTION ada_tabel(p VARCHAR2) RETURN BOOLEAN IS
    n NUMBER;
  BEGIN
    SELECT COUNT(*) INTO n FROM user_tables WHERE table_name = p;
    RETURN n > 0;
  END;

  PROCEDURE tambah_kolom(p_tabel VARCHAR2, p_kolom VARCHAR2, p_tipe VARCHAR2) IS
    n NUMBER;
  BEGIN
    SELECT COUNT(*) INTO n FROM user_tab_columns WHERE table_name = p_tabel AND column_name = p_kolom;
    IF n = 0 THEN
      jalankan('ALTER TABLE ' || p_tabel || ' ADD (' || p_kolom || ' ' || p_tipe || ')');
    END IF;
  END;

  PROCEDURE buat_seq(p VARCHAR2) IS
    n NUMBER;
  BEGIN
    SELECT COUNT(*) INTO n FROM user_sequences WHERE sequence_name = p;
    IF n = 0 THEN
      jalankan('CREATE SEQUENCE ' || p || ' START WITH 1 INCREMENT BY 1 NOCACHE');
    END IF;
  END;

  PROCEDURE buat_topup(p_tabel VARCHAR2, p_singkat VARCHAR2) IS
  BEGIN
    IF NOT ada_tabel(p_tabel) THEN
      jalankan('CREATE TABLE ' || p_tabel || ' (
          CASHOUT_NO     NUMBER(15)    NOT NULL,
          CASHOUT_DATE   DATE          NOT NULL,
          CASHOUT_DESC   VARCHAR2(100),
          CASHOUT_VALUE  NUMBER(15)    NOT NULL,
          KASIR_ID       VARCHAR2(25)  NOT NULL,
          SUPP_ID        VARCHAR2(25)  NOT NULL,
          CB_ID          VARCHAR2(25)  NOT NULL,
          CONSTRAINT PK_' || p_singkat || ' PRIMARY KEY (CASHOUT_NO),
          CONSTRAINT FK_' || p_singkat || '_SUPP FOREIGN KEY (SUPP_ID) REFERENCES SKMST_SUPPLIERS (SUPP_ID),
          CONSTRAINT FK_' || p_singkat || '_CB FOREIGN KEY (CB_ID) REFERENCES SKACC_CARABAYARS (CB_ID))');
      jalankan('CREATE INDEX IX_' || p_singkat || '_SUPP ON ' || p_tabel || ' (SUPP_ID, CASHOUT_DATE)');
    END IF;
  END;

  PROCEDURE buat_opname(p_tabel VARCHAR2, p_singkat VARCHAR2) IS
  BEGIN
    IF NOT ada_tabel(p_tabel) THEN
      jalankan('CREATE TABLE ' || p_tabel || ' (
          SO_NO         NUMBER(12)     NOT NULL,
          SUPP_ID       VARCHAR2(25)   NOT NULL,
          SO_DATE       DATE           NOT NULL,
          SALDO_SISTEM  NUMBER(18,2)   DEFAULT 0 NOT NULL,
          SALDO_FISIK   NUMBER(18,2)   DEFAULT 0 NOT NULL,
          SO_D          NUMBER(18,2)   DEFAULT 0 NOT NULL,
          SO_K          NUMBER(18,2)   DEFAULT 0 NOT NULL,
          SO_DESC       VARCHAR2(200)  NOT NULL,
          USER_CODE     VARCHAR2(25),
          CONSTRAINT PK_' || p_singkat || ' PRIMARY KEY (SO_NO),
          CONSTRAINT FK_' || p_singkat || '_SUPP FOREIGN KEY (SUPP_ID) REFERENCES SKMST_SUPPLIERS (SUPP_ID))');
      jalankan('CREATE INDEX IX_' || p_singkat || '_SUPP ON ' || p_tabel || ' (SUPP_ID, SO_DATE)');
    END IF;
  END;
BEGIN
  -- 1. Setoran DP
  buat_topup('SKTXN_CASHOUTHDRTOPUPS', 'SKTXN_COTOPUPS');
  buat_topup('SKTXN_CASHOUTHDRTOPUPNONS', 'SKTXN_COTOPUPNONS');

  -- 2. Bagian pembayaran hutang dari DP
  tambah_kolom('SKTXN_CASHOUTHDRS', 'CASHOUT_VALUE_TOPUP', 'NUMBER(15)');
  tambah_kolom('SKTXN_CASHOUTHDRNONS', 'CASHOUT_VALUE_TOPUP', 'NUMBER(15)');
  -- Saldo awal DP per supplier PBF, ditulis Tutup Buku Hutang (pola sirus SAH_VALUE_TOP).
  tambah_kolom('SKTXN_SALDOAWALHUTANGS', 'SAH_VALUE_TOP', 'NUMBER');

  -- 3. Opname saldo DP
  buat_opname('SKTXN_SODPSUPPS', 'SKTXN_SODPSUPPS');
  buat_opname('SKTXN_SODPSUPPNONS', 'SKTXN_SODPSUPPNONS');
  buat_seq('SODPSUPP_SEQ');
  buat_seq('SODPSUPPNON_SEQ');

  -- 4. Akun & konfigurasi uang muka
  SELECT COUNT(*) INTO v_ada FROM skacc_accountses WHERE acc_id = '1153';
  IF v_ada = 0 THEN
    INSERT INTO skacc_accountses (acc_id, acc_desc, active_status, kas_status, gra_id, acc_dk_status)
    VALUES ('1153', 'UANG MUKA PEMBELIAN', '1', '0', '1', 'D');
  END IF;
  SELECT COUNT(*) INTO v_ada FROM skacc_confacctxns WHERE conf_id = '14';
  IF v_ada = 0 THEN
    INSERT INTO skacc_confacctxns (conf_id, conf_desc, acc_id) VALUES ('14', 'UANG MUKA PEMBELIAN', '1153');
  END IF;
  COMMIT;
END;
/
