-- Kolom kesimpulan hasil laboratorium di header pemeriksaan.
-- Dibaca/ditulis ⚡daftar-laborat-actions (simpan kesimpulan, cetak hasil) & laboratorium-display;
-- siklik-lite juga membacanya, jadi di PRODUKSI kolom ini kemungkinan SUDAH ADA — skrip ini
-- bersyarat: hanya menambah bila belum ada. Di DB dev (dibangun dari DDL create-siklik) kolomnya
-- hilang → cetak hasil lab & simpan kesimpulan ORA-00904 (ditemukan 1 Des 2026).
-- Jalankan sebagai owner skema SIKLIK.
DECLARE
  v_ada NUMBER;
BEGIN
  SELECT COUNT(*) INTO v_ada FROM user_tab_columns
   WHERE table_name = 'SKTXN_CHECKUPHDRS' AND column_name = 'CHECKUP_KESIMPULAN';
  IF v_ada = 0 THEN
    EXECUTE IMMEDIATE 'ALTER TABLE SKTXN_CHECKUPHDRS ADD (CHECKUP_KESIMPULAN VARCHAR2(4000))';
  END IF;
END;
/
