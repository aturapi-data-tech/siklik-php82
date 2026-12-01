-- =============================================================================
-- File   : 2026_12_01_lab_kategori_nilai_rujukan.sql
-- Tujuan : Jenis Nilai Rujukan SEMIKUANTITATIF (Kategori) untuk master laboratorium —
--          port model sirus-php82 (commit 91692c460, c67d0ccad, 169b36107;
--          sirus docs/ddl-lab-kategori-nilai-rujukan.sql) ke skema siklik.
--
--   SKMST_CLABITEMS.LOWHIGH_STATUS : 'Y' Kuantitatif · NULL/'N' Kualitatif · 'K' Semikuantitatif (baru)
--   SKMST_CLABITEM_KATEGORIS (baru) : kategori per item — Teks Hasil (alternatif "A|B", "*" wildcard)
--                                     ATAU rentang angka; dicocokkan menurut URUT; STATUS N/B/A; KRITIS Y/N
--   SKMST_CLABITEMS.NILAI_KRITIS (baru) : 'Y' bila ada kategori kritis (diisi form master untuk item 'K')
--   SKMST_CLABITEMS.NORMAL_M/NORMAL_F   : 50 → 100 karakter (teks gabungan kategori, mis.
--                                          "0-2 NEGATIF ; 3 BORDERLINE ; >= 4 POSITIF")
--   SKTXN_CHECKUPDTLS.LAB_RESULT_STATUS : nilai baru 'B' (Borderline) — tanpa perubahan struktur
--
-- Kode   : App\Support\KategoriNilaiRujukanLab. Detail: docs/laborat-architecture.md.
--
-- Data awal: kategori dari sirus HANYA untuk item yang kodenya ada di siklik DAN namanya sama
--   (31 item / 125 baris). Dilewati karena nama beda di siklik (kode sama, pemeriksaan lain):
--   PE00113 (sirus "NS 1" / siklik "PEMERIKSAAN NS1"), PR00148 (SYPHILIS TREPOCHECK / HIV-SD DIN),
--   PR00149 (HIV D3TEKSI / HIV-FOKUS DIN), PR00150 (HIV FASTCLEAR Q / HIV-INTEC DIN).
--   Tiap INSERT juga mencocokkan nama, jadi di server yang namanya beda baris itu dilewati.
-- TIDAK menghitung ulang status hasil lama (keputusan 2026-12-01; Bagian C sirus tidak di-port).
--
-- Cara pakai (sebagai pemilik schema SIKLIK — BUKAN user lain; synonym publik LBMST_* menunjuk
-- schema BENGKEL di Oracle lokal):
--   sqlplus siklik/<password>@//<host>:1521/<service> @2026_12_01_lab_kategori_nilai_rujukan.sql
--
-- Idempotent ✅ — tiap langkah dicek dulu (tabel/kolom/baris), aman dijalankan ulang.
-- Kode aplikasi aman SEBELUM file ini jalan: kategori dibaca kosong (tanpa ORA-00942), hanya
-- simpan item Semikuantitatif di master yang ditolak. Tapi kolom NILAI_KRITIS dibaca kode lab →
-- jalankan file ini SEBELUM / BERSAMAAN deploy kode.
-- =============================================================================

SET SERVEROUTPUT ON SIZE UNLIMITED;
SET DEFINE OFF;
SET FEEDBACK ON;
SET ECHO OFF;
SET LINESIZE 200;
SET PAGESIZE 100;
SET SQLBLANKLINES ON;
WHENEVER SQLERROR EXIT FAILURE ROLLBACK;

PROMPT
PROMPT --- 0. Cek schema & backup SKMST_CLABITEMS

DECLARE
    v_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO v_count FROM user_tables WHERE table_name = 'SKMST_CLABITEMS';
    IF v_count = 0 THEN
        RAISE_APPLICATION_ERROR(-20001, 'SKMST_CLABITEMS tidak ada di schema ' || USER || ' - login sebagai pemilik schema siklik.');
    END IF;

    SELECT COUNT(*) INTO v_count FROM user_tables WHERE table_name = 'BAK_SKMST_CLABITEMS_LAB1201';
    IF v_count = 0 THEN
        EXECUTE IMMEDIATE 'CREATE TABLE bak_skmst_clabitems_lab1201 AS
            SELECT clabitem_id, lowhigh_status, normal_m, normal_f,
                   low_limit_m, high_limit_m, low_limit_f, high_limit_f, low_limit_k, high_limit_k
              FROM skmst_clabitems';
        DBMS_OUTPUT.PUT_LINE('  + backup BAK_SKMST_CLABITEMS_LAB1201 dibuat');
    ELSE
        DBMS_OUTPUT.PUT_LINE('  = backup BAK_SKMST_CLABITEMS_LAB1201 sudah ada - skip (tidak ditimpa)');
    END IF;
END;
/

PROMPT
PROMPT --- A. Struktur

DECLARE
    v_count  NUMBER;
    v_length NUMBER;
BEGIN
    -- A1. Kolom NILAI_KRITIS
    SELECT COUNT(*) INTO v_count FROM user_tab_cols
     WHERE table_name = 'SKMST_CLABITEMS' AND column_name = 'NILAI_KRITIS';
    IF v_count = 0 THEN
        EXECUTE IMMEDIATE q'[ALTER TABLE skmst_clabitems ADD (nilai_kritis VARCHAR2(1) DEFAULT 'N')]';
        EXECUTE IMMEDIATE q'[COMMENT ON COLUMN skmst_clabitems.nilai_kritis IS 'Y = item punya kategori nilai kritis (Semikuantitatif); N = tidak']';
        DBMS_OUTPUT.PUT_LINE('  + kolom SKMST_CLABITEMS.NILAI_KRITIS ditambah');
    ELSE
        DBMS_OUTPUT.PUT_LINE('  = SKMST_CLABITEMS.NILAI_KRITIS sudah ada - skip');
    END IF;

    -- A2. NORMAL_M / NORMAL_F jadi 100 karakter
    FOR kolom IN (SELECT column_name, data_length FROM user_tab_cols
                   WHERE table_name = 'SKMST_CLABITEMS' AND column_name IN ('NORMAL_M', 'NORMAL_F')) LOOP
        IF kolom.data_length < 100 THEN
            EXECUTE IMMEDIATE 'ALTER TABLE skmst_clabitems MODIFY (' || kolom.column_name || ' VARCHAR2(100))';
            DBMS_OUTPUT.PUT_LINE('  + SKMST_CLABITEMS.' || kolom.column_name || ' ' || kolom.data_length || ' -> 100');
        ELSE
            DBMS_OUTPUT.PUT_LINE('  = SKMST_CLABITEMS.' || kolom.column_name || ' sudah ' || kolom.data_length || ' - skip');
        END IF;
    END LOOP;

    -- A3. Tabel kategori
    SELECT COUNT(*) INTO v_count FROM user_tables WHERE table_name = 'SKMST_CLABITEM_KATEGORIS';
    IF v_count = 0 THEN
        EXECUTE IMMEDIATE q'[
            CREATE TABLE skmst_clabitem_kategoris (
                clabitem_id  VARCHAR2(10)  NOT NULL,
                urut         NUMBER(3)     NOT NULL,
                nilai_teks   VARCHAR2(100),
                nilai_min    NUMBER,
                nilai_max    NUMBER,
                label        VARCHAR2(50)  NOT NULL,
                status       VARCHAR2(1)   NOT NULL,
                kritis       VARCHAR2(1)   DEFAULT 'N' NOT NULL,
                CONSTRAINT clabitem_kategoris_pk PRIMARY KEY (clabitem_id, urut),
                CONSTRAINT clabitem_kategoris_clabitem_fk FOREIGN KEY (clabitem_id)
                    REFERENCES skmst_clabitems (clabitem_id) ON DELETE CASCADE,
                CONSTRAINT clabitem_kategoris_status_ck CHECK (status IN ('N', 'B', 'A')),
                CONSTRAINT clabitem_kategoris_kritis_ck CHECK (kritis IN ('Y', 'N')),
                CONSTRAINT clabitem_kategoris_isi_ck CHECK (
                    (nilai_teks IS NOT NULL AND nilai_min IS NULL AND nilai_max IS NULL)
                    OR (nilai_teks IS NULL AND (nilai_min IS NOT NULL OR nilai_max IS NOT NULL)))
            )]';
        EXECUTE IMMEDIATE q'[COMMENT ON TABLE skmst_clabitem_kategoris IS 'Kategori nilai rujukan item lab Semikuantitatif (skmst_clabitems.lowhigh_status = K); baris pertama (URUT) yang cocok dipakai']';
        EXECUTE IMMEDIATE q'[COMMENT ON COLUMN skmst_clabitem_kategoris.nilai_teks IS 'Pola teks hasil: alternatif dipisah |, * = wildcard; NULL = baris rentang angka']';
        EXECUTE IMMEDIATE q'[COMMENT ON COLUMN skmst_clabitem_kategoris.nilai_min IS 'Batas bawah inklusif; NULL = tak terbatas']';
        EXECUTE IMMEDIATE q'[COMMENT ON COLUMN skmst_clabitem_kategoris.nilai_max IS 'Batas atas inklusif; NULL = tak terbatas']';
        EXECUTE IMMEDIATE q'[COMMENT ON COLUMN skmst_clabitem_kategoris.label IS 'Label yang tampil di kolom status (ASCII)']';
        EXECUTE IMMEDIATE q'[COMMENT ON COLUMN skmst_clabitem_kategoris.status IS 'N normal / B borderline / A abnormal']';
        DBMS_OUTPUT.PUT_LINE('  + tabel SKMST_CLABITEM_KATEGORIS dibuat');
    ELSE
        DBMS_OUTPUT.PUT_LINE('  = SKMST_CLABITEM_KATEGORIS sudah ada - skip');
    END IF;
END;
/

PROMPT
PROMPT --- B. Data awal kategori (31 item)

-- AL00031 ALBUMIN
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|NEAGTIF|-', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'AL00031' AND TRIM(m.clabitem_desc) = 'ALBUMIN'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, '+1|+|1+', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'AL00031' AND TRIM(m.clabitem_desc) = 'ALBUMIN'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, '+2|++|2+', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'AL00031' AND TRIM(m.clabitem_desc) = 'ALBUMIN'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 4, '+3|+++|3+', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'AL00031' AND TRIM(m.clabitem_desc) = 'ALBUMIN'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 4);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 5, '+4|++++|4+', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'AL00031' AND TRIM(m.clabitem_desc) = 'ALBUMIN'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 5);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 6, '*', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'AL00031' AND TRIM(m.clabitem_desc) = 'ALBUMIN'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 6);

-- BI00032 BILIRUBIN
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|NEAGTIF|-', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BI00032' AND TRIM(m.clabitem_desc) = 'BILIRUBIN'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, '+1|+|1+', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BI00032' AND TRIM(m.clabitem_desc) = 'BILIRUBIN'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, '+2|++|2+', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BI00032' AND TRIM(m.clabitem_desc) = 'BILIRUBIN'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 4, '+3|+++|3+', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BI00032' AND TRIM(m.clabitem_desc) = 'BILIRUBIN'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 4);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 5, '+4|++++|4+', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BI00032' AND TRIM(m.clabitem_desc) = 'BILIRUBIN'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 5);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 6, '*', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BI00032' AND TRIM(m.clabitem_desc) = 'BILIRUBIN'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 6);

-- BT00064 BTA PAGI
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|-|*NEGATIF*|NEGTAIF', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00064' AND TRIM(m.clabitem_desc) = 'BTA PAGI'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'SCANTY|SCANTY*', NULL, NULL, 'SCANTY', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00064' AND TRIM(m.clabitem_desc) = 'BTA PAGI'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, '+1|1+|POSITIF1|POSITIF+1|*1+*|*+1*', NULL, NULL, 'POSITIF 1+', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00064' AND TRIM(m.clabitem_desc) = 'BTA PAGI'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 4, '+2|2+|POSITIF2|POSITIF+2|*2+*|*+2*', NULL, NULL, 'POSITIF 2+', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00064' AND TRIM(m.clabitem_desc) = 'BTA PAGI'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 4);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 5, '+3|3+|POSITIF3|POSITIF+3|*3+*|*+3*', NULL, NULL, 'POSITIF 3+', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00064' AND TRIM(m.clabitem_desc) = 'BTA PAGI'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 5);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 6, '*', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00064' AND TRIM(m.clabitem_desc) = 'BTA PAGI'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 6);

-- BT00065 BTA SORE
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|-|*NEGATIF*|NEGTAIF', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00065' AND TRIM(m.clabitem_desc) = 'BTA SORE'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'SCANTY|SCANTY*', NULL, NULL, 'SCANTY', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00065' AND TRIM(m.clabitem_desc) = 'BTA SORE'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, '+1|1+|POSITIF1|POSITIF+1|*1+*|*+1*', NULL, NULL, 'POSITIF 1+', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00065' AND TRIM(m.clabitem_desc) = 'BTA SORE'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 4, '+2|2+|POSITIF2|POSITIF+2|*2+*|*+2*', NULL, NULL, 'POSITIF 2+', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00065' AND TRIM(m.clabitem_desc) = 'BTA SORE'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 4);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 5, '+3|3+|POSITIF3|POSITIF+3|*3+*|*+3*', NULL, NULL, 'POSITIF 3+', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00065' AND TRIM(m.clabitem_desc) = 'BTA SORE'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 5);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 6, '*', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00065' AND TRIM(m.clabitem_desc) = 'BTA SORE'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 6);

-- BT00066 BTA SEWAKTU
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|-|*NEGATIF*|NEGTAIF', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00066' AND TRIM(m.clabitem_desc) = 'BTA SEWAKTU'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'SCANTY|SCANTY*', NULL, NULL, 'SCANTY', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00066' AND TRIM(m.clabitem_desc) = 'BTA SEWAKTU'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, '+1|1+|POSITIF1|POSITIF+1|*1+*|*+1*', NULL, NULL, 'POSITIF 1+', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00066' AND TRIM(m.clabitem_desc) = 'BTA SEWAKTU'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 4, '+2|2+|POSITIF2|POSITIF+2|*2+*|*+2*', NULL, NULL, 'POSITIF 2+', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00066' AND TRIM(m.clabitem_desc) = 'BTA SEWAKTU'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 4);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 5, '+3|3+|POSITIF3|POSITIF+3|*3+*|*+3*', NULL, NULL, 'POSITIF 3+', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00066' AND TRIM(m.clabitem_desc) = 'BTA SEWAKTU'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 5);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 6, '*', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00066' AND TRIM(m.clabitem_desc) = 'BTA SEWAKTU'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 6);

-- BT00105 BTA SEWAKTU 1
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|-|*NEGATIF*|NEGTAIF', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00105' AND TRIM(m.clabitem_desc) = 'BTA SEWAKTU 1'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'SCANTY|SCANTY*', NULL, NULL, 'SCANTY', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00105' AND TRIM(m.clabitem_desc) = 'BTA SEWAKTU 1'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, '+1|1+|POSITIF1|POSITIF+1|*1+*|*+1*', NULL, NULL, 'POSITIF 1+', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00105' AND TRIM(m.clabitem_desc) = 'BTA SEWAKTU 1'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 4, '+2|2+|POSITIF2|POSITIF+2|*2+*|*+2*', NULL, NULL, 'POSITIF 2+', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00105' AND TRIM(m.clabitem_desc) = 'BTA SEWAKTU 1'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 4);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 5, '+3|3+|POSITIF3|POSITIF+3|*3+*|*+3*', NULL, NULL, 'POSITIF 3+', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00105' AND TRIM(m.clabitem_desc) = 'BTA SEWAKTU 1'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 5);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 6, '*', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00105' AND TRIM(m.clabitem_desc) = 'BTA SEWAKTU 1'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 6);

-- BT00106 BTA PAGI
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|-|*NEGATIF*|NEGTAIF', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00106' AND TRIM(m.clabitem_desc) = 'BTA PAGI'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'SCANTY|SCANTY*', NULL, NULL, 'SCANTY', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00106' AND TRIM(m.clabitem_desc) = 'BTA PAGI'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, '+1|1+|POSITIF1|POSITIF+1|*1+*|*+1*', NULL, NULL, 'POSITIF 1+', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00106' AND TRIM(m.clabitem_desc) = 'BTA PAGI'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 4, '+2|2+|POSITIF2|POSITIF+2|*2+*|*+2*', NULL, NULL, 'POSITIF 2+', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00106' AND TRIM(m.clabitem_desc) = 'BTA PAGI'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 4);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 5, '+3|3+|POSITIF3|POSITIF+3|*3+*|*+3*', NULL, NULL, 'POSITIF 3+', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00106' AND TRIM(m.clabitem_desc) = 'BTA PAGI'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 5);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 6, '*', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00106' AND TRIM(m.clabitem_desc) = 'BTA PAGI'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 6);

-- BT00107 BTA SEWAKTU 2
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|-|*NEGATIF*|NEGTAIF', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00107' AND TRIM(m.clabitem_desc) = 'BTA SEWAKTU 2'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'SCANTY|SCANTY*', NULL, NULL, 'SCANTY', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00107' AND TRIM(m.clabitem_desc) = 'BTA SEWAKTU 2'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, '+1|1+|POSITIF1|POSITIF+1|*1+*|*+1*', NULL, NULL, 'POSITIF 1+', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00107' AND TRIM(m.clabitem_desc) = 'BTA SEWAKTU 2'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 4, '+2|2+|POSITIF2|POSITIF+2|*2+*|*+2*', NULL, NULL, 'POSITIF 2+', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00107' AND TRIM(m.clabitem_desc) = 'BTA SEWAKTU 2'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 4);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 5, '+3|3+|POSITIF3|POSITIF+3|*3+*|*+3*', NULL, NULL, 'POSITIF 3+', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00107' AND TRIM(m.clabitem_desc) = 'BTA SEWAKTU 2'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 5);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 6, '*', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'BT00107' AND TRIM(m.clabitem_desc) = 'BTA SEWAKTU 2'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 6);

-- DE00083 DENGUE IG G
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|-|-*|NON-REACTIVE', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'DE00083' AND TRIM(m.clabitem_desc) = 'DENGUE IG G'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'POSITIF|POSITIF*|+*|REACTIVE', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'DE00083' AND TRIM(m.clabitem_desc) = 'DENGUE IG G'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);

-- DE00084 DENGUE IG M
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|-|-*|NON-REACTIVE', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'DE00084' AND TRIM(m.clabitem_desc) = 'DENGUE IG M'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'POSITIF|POSITIF*|+*|REACTIVE', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'DE00084' AND TRIM(m.clabitem_desc) = 'DENGUE IG M'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);

-- DE00087 DENGUE CONTROL
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'POSITIF|POSITIF*|+*|P0SITIF', NULL, NULL, 'POSITIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'DE00087' AND TRIM(m.clabitem_desc) = 'DENGUE CONTROL'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'NEGATIF|NEG|-|-*', NULL, NULL, 'NEGATIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'DE00087' AND TRIM(m.clabitem_desc) = 'DENGUE CONTROL'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);

-- EP00038 - EPYTHEL
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|-', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'EP00038' AND TRIM(m.clabitem_desc) = '- EPYTHEL'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'BANYAK*|BYK*|PENUH*|TAK TERHITUNG|+*', NULL, NULL, 'BANYAK', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'EP00038' AND TRIM(m.clabitem_desc) = '- EPYTHEL'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, NULL, 0, 3, 'NORMAL', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'EP00038' AND TRIM(m.clabitem_desc) = '- EPYTHEL'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 4, NULL, 4, NULL, 'MENINGKAT', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'EP00038' AND TRIM(m.clabitem_desc) = '- EPYTHEL'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 4);

-- ER00036 - ERYTROSIT
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|-', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'ER00036' AND TRIM(m.clabitem_desc) = '- ERYTROSIT'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'BANYAK*|BYK*|PENUH*|TAK TERHITUNG|+*', NULL, NULL, 'BANYAK', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'ER00036' AND TRIM(m.clabitem_desc) = '- ERYTROSIT'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, NULL, 0, 3, 'NORMAL', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'ER00036' AND TRIM(m.clabitem_desc) = '- ERYTROSIT'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 4, NULL, 4, NULL, 'MENINGKAT', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'ER00036' AND TRIM(m.clabitem_desc) = '- ERYTROSIT'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 4);

-- GO00056 GOLONGAN DARAH
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'A RH (+)|A RHESUS (+)|A RH POSITIF|A RHESUS POSITIF|A+', NULL, NULL, 'A RH (+)', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'GO00056' AND TRIM(m.clabitem_desc) = 'GOLONGAN DARAH'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'A RH (-)|A RHESUS (-)|A RH NEGATIF|A RHESUS NEGATIF|A-', NULL, NULL, 'A RH (-)', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'GO00056' AND TRIM(m.clabitem_desc) = 'GOLONGAN DARAH'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, 'B RH (+)|B RHESUS (+)|B RH POSITIF|B RHESUS POSITIF|B+', NULL, NULL, 'B RH (+)', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'GO00056' AND TRIM(m.clabitem_desc) = 'GOLONGAN DARAH'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 4, 'B RH (-)|B RHESUS (-)|B RH NEGATIF|B RHESUS NEGATIF|B-', NULL, NULL, 'B RH (-)', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'GO00056' AND TRIM(m.clabitem_desc) = 'GOLONGAN DARAH'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 4);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 5, 'AB RH (+)|AB RHESUS (+)|AB RH POSITIF|AB RHESUS POSITIF|AB+', NULL, NULL, 'AB RH (+)', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'GO00056' AND TRIM(m.clabitem_desc) = 'GOLONGAN DARAH'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 5);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 6, 'AB RH (-)|AB RHESUS (-)|AB RH NEGATIF|AB RHESUS NEGATIF|AB-', NULL, NULL, 'AB RH (-)', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'GO00056' AND TRIM(m.clabitem_desc) = 'GOLONGAN DARAH'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 6);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 7, 'O RH (+)|O RHESUS (+)|O RH POSITIF|O RHESUS POSITIF|O+', NULL, NULL, 'O RH (+)', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'GO00056' AND TRIM(m.clabitem_desc) = 'GOLONGAN DARAH'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 7);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 8, 'O RH (-)|O RHESUS (-)|O RH NEGATIF|O RHESUS NEGATIF|O-', NULL, NULL, 'O RH (-)', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'GO00056' AND TRIM(m.clabitem_desc) = 'GOLONGAN DARAH'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 8);

-- HB00047 HBS AG
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NON-REACTIVE|NON REACTIVE|NONREACTIVE|NEGATIF|-|-*', NULL, NULL, 'NON-REACTIVE', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'HB00047' AND TRIM(m.clabitem_desc) = 'HBS AG'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'REACTIVE|REACTIVE*|POSITIF|+*', NULL, NULL, 'REACTIVE', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'HB00047' AND TRIM(m.clabitem_desc) = 'HBS AG'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, 'MERAGUKAN|EQUIVOCAL', NULL, NULL, 'MERAGUKAN', 'B', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'HB00047' AND TRIM(m.clabitem_desc) = 'HBS AG'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);

-- IG00159 IGG
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NON-REACTIVE|NON REACTIVE|NONREACTIVE|NEGATIF|-|-*', NULL, NULL, 'NON-REACTIVE', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'IG00159' AND TRIM(m.clabitem_desc) = 'IGG'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'REACTIVE|REACTIVE*|POSITIF|+*', NULL, NULL, 'REACTIVE', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'IG00159' AND TRIM(m.clabitem_desc) = 'IGG'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, 'MERAGUKAN|EQUIVOCAL', NULL, NULL, 'MERAGUKAN', 'B', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'IG00159' AND TRIM(m.clabitem_desc) = 'IGG'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);

-- IGM00159 IGM
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NON-REACTIVE|NON REACTIVE|NONREACTIVE|NEGATIF|-|-*', NULL, NULL, 'NON-REACTIVE', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'IGM00159' AND TRIM(m.clabitem_desc) = 'IGM'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'REACTIVE|REACTIVE*|POSITIF|+*', NULL, NULL, 'REACTIVE', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'IGM00159' AND TRIM(m.clabitem_desc) = 'IGM'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, 'MERAGUKAN|EQUIVOCAL', NULL, NULL, 'MERAGUKAN', 'B', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'IGM00159' AND TRIM(m.clabitem_desc) = 'IGM'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);

-- KE00035 KETON
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|NEAGTIF|-', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'KE00035' AND TRIM(m.clabitem_desc) = 'KETON'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, '+1|+|1+', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'KE00035' AND TRIM(m.clabitem_desc) = 'KETON'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, '+2|++|2+', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'KE00035' AND TRIM(m.clabitem_desc) = 'KETON'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 4, '+3|+++|3+', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'KE00035' AND TRIM(m.clabitem_desc) = 'KETON'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 4);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 5, '+4|++++|4+', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'KE00035' AND TRIM(m.clabitem_desc) = 'KETON'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 5);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 6, '*', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'KE00035' AND TRIM(m.clabitem_desc) = 'KETON'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 6);

-- KR00040 - KRISTAL
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|NEAGTIF|-', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'KR00040' AND TRIM(m.clabitem_desc) = '- KRISTAL'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, '*', NULL, NULL, 'DITEMUKAN', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'KR00040' AND TRIM(m.clabitem_desc) = '- KRISTAL'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);

-- LE00037 - LEUKOSIT
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|-', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'LE00037' AND TRIM(m.clabitem_desc) = '- LEUKOSIT'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'BANYAK*|BYK*|PENUH*|TAK TERHITUNG|+*', NULL, NULL, 'BANYAK', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'LE00037' AND TRIM(m.clabitem_desc) = '- LEUKOSIT'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, NULL, 0, 3, 'NORMAL', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'LE00037' AND TRIM(m.clabitem_desc) = '- LEUKOSIT'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 4, NULL, 4, NULL, 'MENINGKAT', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'LE00037' AND TRIM(m.clabitem_desc) = '- LEUKOSIT'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 4);

-- MA00062 *LENDIR
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|-|-*|NON-REACTIVE', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'MA00062' AND TRIM(m.clabitem_desc) = '*LENDIR'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'POSITIF|POSITIF*|+*|REACTIVE', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'MA00062' AND TRIM(m.clabitem_desc) = '*LENDIR'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);

-- PL00088 PLASMADIUM FALCIPARUM
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|-|-*|NON-REACTIVE', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'PL00088' AND TRIM(m.clabitem_desc) = 'PLASMADIUM FALCIPARUM'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'POSITIF|POSITIF*|+*|REACTIVE', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'PL00088' AND TRIM(m.clabitem_desc) = 'PLASMADIUM FALCIPARUM'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);

-- PL00089 PLASMADIUM VIVAX
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|-|-*|NON-REACTIVE', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'PL00089' AND TRIM(m.clabitem_desc) = 'PLASMADIUM VIVAX'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'POSITIF|POSITIF*|+*|REACTIVE', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'PL00089' AND TRIM(m.clabitem_desc) = 'PLASMADIUM VIVAX'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);

-- RE00033 REDUKSI
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|NEAGTIF|-', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'RE00033' AND TRIM(m.clabitem_desc) = 'REDUKSI'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, '+1|+|1+', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'RE00033' AND TRIM(m.clabitem_desc) = 'REDUKSI'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, '+2|++|2+', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'RE00033' AND TRIM(m.clabitem_desc) = 'REDUKSI'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 4, '+3|+++|3+', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'RE00033' AND TRIM(m.clabitem_desc) = 'REDUKSI'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 4);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 5, '+4|++++|4+', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'RE00033' AND TRIM(m.clabitem_desc) = 'REDUKSI'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 5);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 6, '*', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'RE00033' AND TRIM(m.clabitem_desc) = 'REDUKSI'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 6);

-- S.00022 S.TYPHY O
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|-|-*|_', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'S.00022' AND TRIM(m.clabitem_desc) = 'S.TYPHY O'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, '1/200', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'S.00022' AND TRIM(m.clabitem_desc) = 'S.TYPHY O'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, '1/400', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'S.00022' AND TRIM(m.clabitem_desc) = 'S.TYPHY O'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 4, '1/800', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'S.00022' AND TRIM(m.clabitem_desc) = 'S.TYPHY O'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 4);

-- S.00023 S.TYPHY H
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|-|-*|_', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'S.00023' AND TRIM(m.clabitem_desc) = 'S.TYPHY H'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, '1/200', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'S.00023' AND TRIM(m.clabitem_desc) = 'S.TYPHY H'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, '1/400', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'S.00023' AND TRIM(m.clabitem_desc) = 'S.TYPHY H'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 4, '1/800', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'S.00023' AND TRIM(m.clabitem_desc) = 'S.TYPHY H'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 4);

-- S.00024 S.PARATYPHY A
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|-|-*|_', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'S.00024' AND TRIM(m.clabitem_desc) = 'S.PARATYPHY A'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, '1/200', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'S.00024' AND TRIM(m.clabitem_desc) = 'S.PARATYPHY A'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, '1/400', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'S.00024' AND TRIM(m.clabitem_desc) = 'S.PARATYPHY A'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 4, '1/800', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'S.00024' AND TRIM(m.clabitem_desc) = 'S.PARATYPHY A'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 4);

-- S.00025 S.PARATHYPHY B
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|-|-*|_', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'S.00025' AND TRIM(m.clabitem_desc) = 'S.PARATHYPHY B'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, '1/200', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'S.00025' AND TRIM(m.clabitem_desc) = 'S.PARATHYPHY B'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 3, '1/400', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'S.00025' AND TRIM(m.clabitem_desc) = 'S.PARATHYPHY B'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 3);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 4, '1/800', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'S.00025' AND TRIM(m.clabitem_desc) = 'S.PARATHYPHY B'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 4);

-- SY00039 - SYLINDER
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|NEAGTIF|-', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'SY00039' AND TRIM(m.clabitem_desc) = '- SYLINDER'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, '*', NULL, NULL, 'DITEMUKAN', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'SY00039' AND TRIM(m.clabitem_desc) = '- SYLINDER'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);

-- TO00110 TOXOPLASMA IGG
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|-|-*|NON-REACTIVE', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'TO00110' AND TRIM(m.clabitem_desc) = 'TOXOPLASMA IGG'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'POSITIF|POSITIF*|+*|REACTIVE', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'TO00110' AND TRIM(m.clabitem_desc) = 'TOXOPLASMA IGG'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);

-- TO00112 TOXOPLASMA IGM
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 1, 'NEGATIF|NEG|-|-*|NON-REACTIVE', NULL, NULL, 'NEGATIF', 'N', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'TO00112' AND TRIM(m.clabitem_desc) = 'TOXOPLASMA IGM'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 1);
INSERT INTO SKMST_CLABITEM_KATEGORIS (CLABITEM_ID, URUT, NILAI_TEKS, NILAI_MIN, NILAI_MAX, LABEL, STATUS, KRITIS)
SELECT m.clabitem_id, 2, 'POSITIF|POSITIF*|+*|REACTIVE', NULL, NULL, 'POSITIF', 'A', 'N' FROM skmst_clabitems m
 WHERE m.clabitem_id = 'TO00112' AND TRIM(m.clabitem_desc) = 'TOXOPLASMA IGM'
   AND NOT EXISTS (SELECT 1 FROM SKMST_CLABITEM_KATEGORIS k WHERE k.clabitem_id = m.clabitem_id AND k.urut = 2);

-- Jenis Semikuantitatif untuk item di atas (hanya yang benar-benar punya baris kategori).
UPDATE skmst_clabitems SET lowhigh_status = 'K'
 WHERE clabitem_id IN (
                      'AL00031', 'BI00032', 'BT00064', 'BT00065', 'BT00066', 'BT00105', 'BT00106', 'BT00107', 'DE00083', 'DE00084', 
                      'DE00087', 'EP00038', 'ER00036', 'GO00056', 'HB00047', 'IG00159', 'IGM00159', 'KE00035', 'KR00040', 
                      'LE00037', 'MA00062', 'PL00088', 'PL00089', 'RE00033', 'S.00022', 'S.00023', 'S.00024', 'S.00025', 'SY00039', 
                      'TO00110', 'TO00112')
   AND NVL(lowhigh_status, 'N') <> 'K'
   AND EXISTS (SELECT 1 FROM skmst_clabitem_kategoris k WHERE k.clabitem_id = skmst_clabitems.clabitem_id);

-- Batas angka sisa (umumnya 0-0) di item NON-Kuantitatif: tidak dipakai menilai, dulu tercetak "0-0".
UPDATE skmst_clabitems
   SET low_limit_m = NULL, high_limit_m = NULL, low_limit_f = NULL, high_limit_f = NULL, low_limit_k = NULL, high_limit_k = NULL
 WHERE NVL(lowhigh_status, 'N') <> 'Y'
   AND (low_limit_m IS NOT NULL OR high_limit_m IS NOT NULL OR low_limit_f IS NOT NULL OR high_limit_f IS NOT NULL
        OR low_limit_k IS NOT NULL OR high_limit_k IS NOT NULL);

COMMIT;

PROMPT
PROMPT --- C. Cek
SELECT COUNT(DISTINCT clabitem_id) AS item_kategori, COUNT(*) AS baris_kategori FROM skmst_clabitem_kategoris;
SELECT NVL(lowhigh_status, '-') AS jenis, COUNT(*) AS jumlah FROM skmst_clabitems GROUP BY lowhigh_status ORDER BY 1;

-- Batal (hanya bila fitur ditarik) - kembalikan dari backup, lalu buang tabel & kolom baru:
-- UPDATE skmst_clabitems m SET (lowhigh_status, normal_m, normal_f, low_limit_m, high_limit_m, low_limit_f,
--        high_limit_f, low_limit_k, high_limit_k) = (SELECT b.lowhigh_status, b.normal_m, b.normal_f, b.low_limit_m,
--        b.high_limit_m, b.low_limit_f, b.high_limit_f, b.low_limit_k, b.high_limit_k
--        FROM bak_skmst_clabitems_lab1201 b WHERE b.clabitem_id = m.clabitem_id)
--  WHERE m.clabitem_id IN (SELECT clabitem_id FROM bak_skmst_clabitems_lab1201);
-- COMMIT;  DROP TABLE skmst_clabitem_kategoris;  ALTER TABLE skmst_clabitems DROP COLUMN nilai_kritis;
-- (NORMAL_M/F tetap 100 - melebarkan aman.)
--
-- Setelah rilis aman (mis. 1-2 minggu): DROP TABLE bak_skmst_clabitems_lab1201;
