-- =============================================================================
-- File   : 2026_12_02_log_cetak.sql
-- Tujuan : LOG CETAK — jejak siapa mencetak apa, kapan (port sirus docs/ddl-log-cetak.sql, 2 Des 2026).
--
--   SATU BARIS = SATU PDF dibuat server. Dicatat otomatis oleh App\Support\PdfTercatat (pembungkus
--   Pdf::loadView) lewat App\Support\LogCetak — berkas cetak tidak diubah satu per satu. Mencetak ulang PDF
--   yang sama dari viewer browser tidak terlacak. Pasangannya: kaki "Dicetak: dd/mm/yyyy hh:mi:ss oleh <user>"
--   di layout PDF (resources/views/components/pdf/). Halaman baca: Sistem → Log Cetak.
--
--   Sengaja TIDAK menumpang Log Aktivitas EMR (JSON kunjungan): banyak cetakan tak terikat kunjungan
--   (laporan, kas), dan menulis CLOB EMR tiap cetak rawan bentrok dengan petugas yang sedang menyimpan.
--
--   AMAN DIPASANG KAPAN SAJA: selama tabel belum ada, pencatatan dilewati diam-diam (cetak tidak pernah
--   gagal karena log) dan halaman Log Cetak menampilkan peringatan.
--
-- Cara pakai (sebagai pemilik schema SIKLIK):
--   sqlplus siklik/<password>@//<host>:1521/<service> @2026_12_02_log_cetak.sql
-- Idempotent — objek yang sudah ada dilewati. TIDAK ada bagian DROP: tabel ini bukti audit.
-- =============================================================================
DECLARE
  PROCEDURE jalankan(p_sql VARCHAR2) IS
  BEGIN
    EXECUTE IMMEDIATE p_sql;
  END;

  FUNCTION ada(p_jenis VARCHAR2, p_nama VARCHAR2) RETURN BOOLEAN IS
    n NUMBER;
  BEGIN
    SELECT COUNT(*) INTO n FROM user_objects WHERE object_type = p_jenis AND object_name = p_nama;
    RETURN n > 0;
  END;
BEGIN
  IF NOT ada('TABLE', 'SKTXN_LOG_CETAKS') THEN
    jalankan('CREATE TABLE SKTXN_LOG_CETAKS (
        LOG_NO         NUMBER          NOT NULL,
        LOG_DATE       DATE            NOT NULL,
        USER_ID        NUMBER,
        USER_LOGIN     VARCHAR2(100),
        USER_NAME      VARCHAR2(100),
        JUDUL          VARCHAR2(200),
        KODE_FORMULIR  VARCHAR2(50),
        VIEW_CETAK     VARCHAR2(200),
        SUMBER         VARCHAR2(500),
        REG_NO         VARCHAR2(20),
        REG_NAME       VARCHAR2(100),
        REF_KEY        VARCHAR2(20),
        REF_NO         VARCHAR2(30),
        IP_ADDRESS     VARCHAR2(45),
        CONSTRAINT PK_SKTXN_LOG_CETAKS PRIMARY KEY (LOG_NO))');
  END IF;

  IF NOT ada('SEQUENCE', 'LOG_CETAKS_SEQ') THEN
    jalankan('CREATE SEQUENCE LOG_CETAKS_SEQ START WITH 1 INCREMENT BY 1 CACHE 20');
  END IF;

  IF NOT ada('INDEX', 'IX_LOG_CETAKS_DATE') THEN
    jalankan('CREATE INDEX IX_LOG_CETAKS_DATE ON SKTXN_LOG_CETAKS (LOG_DATE)');
  END IF;
  IF NOT ada('INDEX', 'IX_LOG_CETAKS_REGNO') THEN
    jalankan('CREATE INDEX IX_LOG_CETAKS_REGNO ON SKTXN_LOG_CETAKS (REG_NO)');
  END IF;
  IF NOT ada('INDEX', 'IX_LOG_CETAKS_USER') THEN
    jalankan('CREATE INDEX IX_LOG_CETAKS_USER ON SKTXN_LOG_CETAKS (USER_NAME)');
  END IF;
END;
/

-- CEK:
-- SELECT TRUNC(LOG_DATE), COUNT(*) FROM SKTXN_LOG_CETAKS GROUP BY TRUNC(LOG_DATE) ORDER BY 1 DESC;
