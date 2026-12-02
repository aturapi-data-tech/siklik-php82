-- =============================================================================
-- File   : 2026_12_02_ruangan_pengeluaran_non_medis.sql
-- Tujuan : Master Ruangan + Pengeluaran Barang Non-Medis ke Ruangan (keputusan user 2 Des 2026).
--
--   Konsep klinik = satu stok gudang yang langsung dipakai (tanpa transfer / stok per ruangan). Ruangan hanya
--   TUJUAN pemakaian, termasuk ruangan non-poli (mis. IPS, TU, Lab). Padanan sirus: Transfer Stock Non-Medis
--   (imtxn_trfhdrnonmedes), disederhanakan: Simpan = langsung mengurangi stok.
--
--   SKMST_RUANGANS       : master ruangan (RUANGAN_ID kode bebas huruf besar, RUANGAN_DESC, ACTIVE_STATUS).
--   SKTXN_KELUARHDRNONS  : header pengeluaran. KELUAR_STATUS 'L' = tercatat (stok berkurang), 'F' = dibatalkan.
--   SKTXN_KELUARDTLNONS  : detail barang (PRODUCT_ID → SKMST_PRODUCTNONS) & QTY.
--   KELUARNON_SEQ / KELUARDTLNON_SEQ : nomor dokumen & detail.
--
-- Stok non-medis = App\Support\Keuangan\MutasiStok (cabang KLR, status 'L'); kode juga menyesuaikan
-- SKMST_PRODUCTNONS.QTY_BOX (pola Penerimaan Non-Medis, tabel non-medis tanpa trigger).
--
-- Cara pakai (sebagai pemilik schema SIKLIK):
--   sqlplus siklik/<password>@//<host>:1521/<service> @2026_12_02_ruangan_pengeluaran_non_medis.sql
-- Idempotent — tiap objek dicek dulu, aman dijalankan ulang. Jalankan SEBELUM deploy kode.
-- =============================================================================
DECLARE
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

  PROCEDURE buat_seq(p VARCHAR2) IS
    n NUMBER;
  BEGIN
    SELECT COUNT(*) INTO n FROM user_sequences WHERE sequence_name = p;
    IF n = 0 THEN
      jalankan('CREATE SEQUENCE ' || p || ' START WITH 1 INCREMENT BY 1 NOCACHE');
    END IF;
  END;
BEGIN
  IF NOT ada_tabel('SKMST_RUANGANS') THEN
    jalankan('CREATE TABLE SKMST_RUANGANS (
        RUANGAN_ID     VARCHAR2(10)  NOT NULL,
        RUANGAN_DESC   VARCHAR2(100) NOT NULL,
        ACTIVE_STATUS  VARCHAR2(1)   DEFAULT ''1'' NOT NULL,
        CONSTRAINT PK_SKMST_RUANGANS PRIMARY KEY (RUANGAN_ID))');
  END IF;

  IF NOT ada_tabel('SKTXN_KELUARHDRNONS') THEN
    jalankan('CREATE TABLE SKTXN_KELUARHDRNONS (
        KELUAR_NO      NUMBER(12)    NOT NULL,
        KELUAR_DATE    DATE          NOT NULL,
        RUANGAN_ID     VARCHAR2(10)  NOT NULL,
        KELUAR_DESC    VARCHAR2(200),
        KELUAR_STATUS  VARCHAR2(1)   DEFAULT ''L'' NOT NULL,
        KASIR_ID       VARCHAR2(25),
        USER_CODE      VARCHAR2(50),
        CONSTRAINT PK_KELUARHDRNONS PRIMARY KEY (KELUAR_NO),
        CONSTRAINT FK_KELUARHDRNONS_RUANGAN FOREIGN KEY (RUANGAN_ID) REFERENCES SKMST_RUANGANS (RUANGAN_ID))');
    jalankan('CREATE INDEX IX_KELUARHDRNONS_TGL ON SKTXN_KELUARHDRNONS (KELUAR_DATE)');
  END IF;

  IF NOT ada_tabel('SKTXN_KELUARDTLNONS') THEN
    jalankan('CREATE TABLE SKTXN_KELUARDTLNONS (
        KELUAR_DTL     NUMBER(12)    NOT NULL,
        KELUAR_NO      NUMBER(12)    NOT NULL,
        PRODUCT_ID     NUMBER        NOT NULL,
        QTY            NUMBER(12)    NOT NULL,
        CONSTRAINT PK_KELUARDTLNONS PRIMARY KEY (KELUAR_DTL),
        CONSTRAINT FK_KELUARDTLNONS_HDR FOREIGN KEY (KELUAR_NO) REFERENCES SKTXN_KELUARHDRNONS (KELUAR_NO) ON DELETE CASCADE,
        CONSTRAINT FK_KELUARDTLNONS_PRD FOREIGN KEY (PRODUCT_ID) REFERENCES SKMST_PRODUCTNONS (PRODUCT_ID))');
    jalankan('CREATE INDEX IX_KELUARDTLNONS_PRD ON SKTXN_KELUARDTLNONS (PRODUCT_ID, KELUAR_NO)');
  END IF;

  buat_seq('KELUARNON_SEQ');
  buat_seq('KELUARDTLNON_SEQ');
END;
/
