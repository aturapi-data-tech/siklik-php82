-- Penanda pilih-nota untuk Pembayaran Hutang Non-Medis (⚡pembayaran-hutang-non-medis-actions):
-- CHECK_BOXSTATUS ('1' = dipilih) & VCOUNT (urutan klik), sama persis dengan SKTXN_RCVHDRS (medis).
-- Tabel non-medis tidak punya keduanya → memilih supplier ORA-00904 (ditemukan 1 Des 2026).
-- Bersyarat: kolom yang sudah ada dilewati. Jalankan sebagai owner skema SIKLIK.
DECLARE
  PROCEDURE tambah(p_kolom VARCHAR2, p_tipe VARCHAR2) IS
    v_ada NUMBER;
  BEGIN
    SELECT COUNT(*) INTO v_ada FROM user_tab_columns
     WHERE table_name = 'SKTXN_RCVHDRNONS' AND column_name = p_kolom;
    IF v_ada = 0 THEN
      EXECUTE IMMEDIATE 'ALTER TABLE SKTXN_RCVHDRNONS ADD (' || p_kolom || ' ' || p_tipe || ')';
    END IF;
  END;
BEGIN
  tambah('CHECK_BOXSTATUS', 'VARCHAR2(3)');
  tambah('VCOUNT', 'NUMBER');
END;
/
