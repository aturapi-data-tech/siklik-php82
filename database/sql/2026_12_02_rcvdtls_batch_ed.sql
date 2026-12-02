-- Nomor batch & tanggal kedaluwarsa per item penerimaan obat dari PBF (⚡penerimaan-medis-actions).
-- Form sudah mewajibkan Batch & ED sejak port awal, tapi SKTXN_RCVDTLS tak punya kolomnya → nilai dibuang
-- diam-diam (ditemukan 2 Des 2026). Tipe sama dengan sirus IMTXN_RECEIVEDTLS: RCV_ED teks dd/mm/yyyy.
-- Bersyarat: kolom yang sudah ada dilewati. Jalankan sebagai owner skema SIKLIK.
DECLARE
  PROCEDURE tambah(p_kolom VARCHAR2, p_tipe VARCHAR2) IS
    v_ada NUMBER;
  BEGIN
    SELECT COUNT(*) INTO v_ada FROM user_tab_columns
     WHERE table_name = 'SKTXN_RCVDTLS' AND column_name = p_kolom;
    IF v_ada = 0 THEN
      EXECUTE IMMEDIATE 'ALTER TABLE SKTXN_RCVDTLS ADD (' || p_kolom || ' ' || p_tipe || ')';
    END IF;
  END;
BEGIN
  tambah('RCV_BATH', 'VARCHAR2(25)');
  tambah('RCV_ED', 'VARCHAR2(15)');
END;
/
