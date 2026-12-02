-- =============================================================================
-- File   : 2026_12_03_racikan_dtl_unik.sql
-- Tujuan : SKTXN_RJOBATRACIKANS.RJOBAT_DTL unik di seluruh tabel (= sirus, = SKTXN_RJOBATS) — 3 Des 2026.
--
--   URUTAN WAJIB:
--     1. 2026_12_03_primary_key_tabel_sisa.sql      (PK sementara RJ_NO + RJOBAT_DTL)
--     2. php artisan siklik:unikkan-nomor-racikan --jalankan
--        (nomor per-kunjungan buatan siklik-lite → nomor baru unik; JSON e-resep ikut)
--     3. skrip ini: PK pindah ke RJOBAT_DTL saja.
--   Skrip MENOLAK jalan (RAISE) bila masih ada nomor kembar — artinya langkah 2 belum dijalankan.
--
--   Sesudah ini siklik-lite TIDAK bisa lagi menyimpan racikan (nomornya per kunjungan → ORA-00001).
--   Sengaja: siklik-lite sudah pensiun (synonym nama lama dibuang 3 Des 2026).
--
-- Cara pakai (sebagai pemilik schema SIKLIK):
--   sqlplus siklik/<password>@//<host>:1521/<service> @2026_12_03_racikan_dtl_unik.sql
-- Idempotent. Rollback: ALTER TABLE SKTXN_RJOBATRACIKANS DROP PRIMARY KEY;
--   ALTER TABLE SKTXN_RJOBATRACIKANS ADD CONSTRAINT RJOBATRACIKANS_PK PRIMARY KEY (RJ_NO, RJOBAT_DTL);
-- =============================================================================
SET SERVEROUTPUT ON
DECLARE
  n_kembar NUMBER;
  v_kolom  VARCHAR2(200);
  n        NUMBER;
BEGIN
  SELECT COUNT(*) INTO n_kembar FROM (
    SELECT rjobat_dtl FROM sktxn_rjobatracikans GROUP BY rjobat_dtl HAVING COUNT(*) > 1);
  IF n_kembar > 0 THEN
    RAISE_APPLICATION_ERROR(-20001, n_kembar || ' nomor RJOBAT_DTL masih kembar - jalankan dulu: php artisan siklik:unikkan-nomor-racikan --jalankan');
  END IF;

  -- kolom PK sekarang (dipisah koma, urut posisi)
  v_kolom := NULL;
  FOR k IN (SELECT cc.column_name FROM user_constraints c
              JOIN user_cons_columns cc ON cc.constraint_name = c.constraint_name
             WHERE c.table_name = 'SKTXN_RJOBATRACIKANS' AND c.constraint_type = 'P'
             ORDER BY cc.position) LOOP
    v_kolom := v_kolom || CASE WHEN v_kolom IS NULL THEN '' ELSE ',' END || k.column_name;
  END LOOP;

  IF v_kolom = 'RJOBAT_DTL' THEN
    DBMS_OUTPUT.PUT_LINE('lewati - PK sudah RJOBAT_DTL');
    RETURN;
  END IF;

  IF v_kolom IS NOT NULL THEN
    EXECUTE IMMEDIATE 'ALTER TABLE SKTXN_RJOBATRACIKANS DROP PRIMARY KEY DROP INDEX';
    DBMS_OUTPUT.PUT_LINE('PK lama dibuang (' || v_kolom || ')');
  END IF;

  -- index non-unik lama di kolom yang sama menghalangi index PK (ORA-01408) → buang
  SELECT COUNT(*) INTO n FROM user_indexes WHERE index_name = 'RJOBATRACIKANS_RJOBAT_DTL_IX';
  IF n > 0 THEN
    EXECUTE IMMEDIATE 'DROP INDEX RJOBATRACIKANS_RJOBAT_DTL_IX';
  END IF;

  EXECUTE IMMEDIATE 'ALTER TABLE SKTXN_RJOBATRACIKANS ADD CONSTRAINT RJOBATRACIKANS_PK PRIMARY KEY (RJOBAT_DTL)';
  DBMS_OUTPUT.PUT_LINE('PK RJOBATRACIKANS_PK (RJOBAT_DTL)');
END;
/

-- view yang bergantung bisa jadi INVALID sesudah ALTER TABLE → kompilasi ulang
BEGIN
  FOR v IN (SELECT object_name FROM user_objects WHERE object_type = 'VIEW' AND status = 'INVALID') LOOP
    BEGIN
      EXECUTE IMMEDIATE 'ALTER VIEW ' || v.object_name || ' COMPILE';
    EXCEPTION WHEN OTHERS THEN
      DBMS_OUTPUT.PUT_LINE('view masih INVALID: ' || v.object_name || ' - ' || SQLERRM);
    END;
  END LOOP;
END;
/
