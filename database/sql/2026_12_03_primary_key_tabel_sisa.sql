-- =============================================================================
-- File   : 2026_12_03_primary_key_tabel_sisa.sql
-- Tujuan : PRIMARY KEY untuk 12 tabel yang belum punya (docs/audit-skema.md §3), keputusan 3 Des 2026.
--
--   Kunci dipilih dari isi data dev (3 Des 2026) — semua kolom kunci tanpa NULL & tanpa kembar:
--     INSTALL_TOKOKU            (ID_EX)
--     PASIEN                    (ID)  kolom BARU + PASIEN_SEQ + trigger PASIEN_BIR — NIK & PATIENT_UUID kembar/NULL
--     REFERENSI_MOBILEJKN_BPJS  (NOBOOKING)
--     SKMST_ACCDOCOTHERS        (ACCDOC_ID, OTHER_ID)
--     SKMST_ACCDOCPRODUCTS      (ACCDOC_ID, PRODUCT_ID)
--     SKMST_ACTEPRODS           (ACTE_ID, PRODUCT_ID)
--     SKMST_ACTPAROTHERS        (PACT_ID, OTHER_ID)
--     SKMST_ACTPARPRODUCTS      (PACT_ID, PRODUCT_ID)
--     SKMST_SCPOLIS             (POLI_ID, DR_ID, DAY_ID, SHIFT)
--     SKTXN_RJOBATRACIKANS      (RJ_NO, RJOBAT_DTL)  SEMENTARA — data lama siklik-lite bernomor per kunjungan;
--                                                    sesudah siklik:unikkan-nomor-racikan, 2026_12_03_racikan_dtl_unik.sql
--                                                    memindah PK ke RJOBAT_DTL saja (= sirus).
--                                                    (nomor 1..10 dipakai ulang lintas kunjungan, mis. 6 = 206 baris)
--     SKTXN_SHIFTCTLS           (SHIFT)
--     WEB_LOG_STATUS            (ID)  diisi trigger WEB_LOG_BIR dari DEMO_PROD_SEQ
--
--   Bila ADD PRIMARY KEY gagal ORA-02437 (data kembar di environment lain), cari kembarnya dengan
--   SELECT <kolom kunci>, COUNT(*) FROM <tabel> GROUP BY <kolom kunci> HAVING COUNT(*) > 1; lalu rapikan dulu.
--
-- Cara pakai (sebagai pemilik schema SIKLIK):
--   sqlplus siklik/<password>@//<host>:1521/<service> @2026_12_03_primary_key_tabel_sisa.sql
-- Idempotent — tabel yang sudah punya PK dilewati. Rollback: ALTER TABLE <t> DROP PRIMARY KEY;
-- (PASIEN: juga DROP TRIGGER PASIEN_BIR; DROP SEQUENCE PASIEN_SEQ; ALTER TABLE PASIEN DROP COLUMN ID;)
-- =============================================================================
SET SERVEROUTPUT ON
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

  FUNCTION punya_pk(p_tabel VARCHAR2) RETURN BOOLEAN IS
    n NUMBER;
  BEGIN
    SELECT COUNT(*) INTO n FROM user_constraints WHERE table_name = p_tabel AND constraint_type = 'P';
    RETURN n > 0;
  END;

  PROCEDURE pk(p_tabel VARCHAR2, p_nama VARCHAR2, p_kolom VARCHAR2) IS
  BEGIN
    IF NOT ada('TABLE', p_tabel) THEN
      DBMS_OUTPUT.PUT_LINE('lewati ' || p_tabel || ' (tabel tidak ada)');
    ELSIF punya_pk(p_tabel) THEN
      DBMS_OUTPUT.PUT_LINE('lewati ' || p_tabel || ' (sudah punya PK)');
    ELSE
      jalankan('ALTER TABLE ' || p_tabel || ' ADD CONSTRAINT ' || p_nama || ' PRIMARY KEY (' || p_kolom || ')');
      DBMS_OUTPUT.PUT_LINE('PK ' || p_nama || ' (' || p_kolom || ')');
    END IF;
  END;
BEGIN
  -- ── PASIEN: kunci pengganti ID (pola WEB_LOG_STATUS) ──
  IF ada('TABLE', 'PASIEN') AND NOT punya_pk('PASIEN') THEN
    IF NOT ada('SEQUENCE', 'PASIEN_SEQ') THEN
      jalankan('CREATE SEQUENCE PASIEN_SEQ START WITH 1 INCREMENT BY 1 NOCACHE');
    END IF;
    DECLARE
      n NUMBER;
    BEGIN
      SELECT COUNT(*) INTO n FROM user_tab_columns WHERE table_name = 'PASIEN' AND column_name = 'ID';
      IF n = 0 THEN
        jalankan('ALTER TABLE PASIEN ADD (ID NUMBER)');
      END IF;
    END;
    jalankan('UPDATE PASIEN SET ID = PASIEN_SEQ.NEXTVAL WHERE ID IS NULL');
    jalankan('CREATE OR REPLACE TRIGGER PASIEN_BIR BEFORE INSERT ON PASIEN FOR EACH ROW
              BEGIN
                IF :NEW.ID IS NULL THEN
                  SELECT PASIEN_SEQ.NEXTVAL INTO :NEW.ID FROM DUAL;
                END IF;
              END;');
  END IF;
  pk('PASIEN', 'PASIEN_PK', 'ID');

  pk('INSTALL_TOKOKU', 'INSTALL_TOKOKU_PK', 'ID_EX');
  pk('REFERENSI_MOBILEJKN_BPJS', 'REFERENSI_MOBILEJKN_BPJS_PK', 'NOBOOKING');
  pk('SKMST_ACCDOCOTHERS', 'ACCDOCOTHERS_PK', 'ACCDOC_ID, OTHER_ID');
  pk('SKMST_ACCDOCPRODUCTS', 'ACCDOCPRODUCTS_PK', 'ACCDOC_ID, PRODUCT_ID');
  pk('SKMST_ACTEPRODS', 'ACTEPRODS_PK', 'ACTE_ID, PRODUCT_ID');
  pk('SKMST_ACTPAROTHERS', 'ACTPAROTHERS_PK', 'PACT_ID, OTHER_ID');
  pk('SKMST_ACTPARPRODUCTS', 'ACTPARPRODUCTS_PK', 'PACT_ID, PRODUCT_ID');
  pk('SKMST_SCPOLIS', 'SCPOLIS_PK', 'POLI_ID, DR_ID, DAY_ID, SHIFT');
  pk('SKTXN_RJOBATRACIKANS', 'RJOBATRACIKANS_PK', 'RJ_NO, RJOBAT_DTL');
  pk('SKTXN_SHIFTCTLS', 'SHIFTCTLS_PK', 'SHIFT');
  pk('WEB_LOG_STATUS', 'WEB_LOG_STATUS_PK', 'ID');
  COMMIT;
END;
/

-- ALTER TABLE di atas membuat view yang bergantung jadi INVALID (dev: 15 view). Kompilasi ulang:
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
