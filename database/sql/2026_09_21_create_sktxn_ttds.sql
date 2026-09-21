-- =============================================================================
-- File   : 2026_09_21_create_sktxn_ttds.sql
-- Tujuan : Tabel SKTXN_TTDS + sequence SEQ_TTDS — gambar tanda tangan
--          PASIEN / WALI / SAKSI (hasil signature-pad) dipindah dari JSON EMR.
--
-- Kenapa : Selama ini TTD pasien di General Consent & Inform Consent disimpan
--          sebagai data-URL (teks base64, ±27.000 karakter per TTD) LANGSUNG di
--          dalam JSON kunjungan SKTXN_RJHDRS.DATADAFTARPOLIRJ_JSON. Akibatnya:
--            1. CLOB kunjungan membengkak — tiap findDataRJ() ikut memikulnya
--               di SEMUA komponen EMR, bukan cuma modul dokumen;
--            2. properti publik Livewire ($signature, tiap entri di $consentList)
--               membawa teks itu bolak-balik tiap request → PayloadTooLarge.
--          Dengan tabel ini JSON cukup menyimpan REFERENSI "TTD:<TTD_NO>";
--          gambarnya tinggal di sini dan hanya dibaca saat form dibuka / dicetak.
--
--          Padanan di sirus-php82: RSTXN_TTDS (docs/ddl-ttd-pasien.sql).
--
-- Data lama TIDAK dimigrasi dan tidak perlu. Field JSON yang sama menampung dua
-- format, dibedakan App\Support\TtdPasien:
--            "data:image/..."  -> TTD lama, tersimpan inline, dipakai apa adanya
--            "TTD:184223"      -> TTD baru, gambarnya di tabel ini
--
-- Sifatnya seperti LOG: baris TIDAK PERNAH di-UPDATE maupun dihapus aplikasi.
-- "Hapus & Ulangi TTD" membuat baris BARU; baris lama tetap ada sebagai jejak.
-- Baris yatim itu wajar (petugas batal simpan) — kecil, TTD_DATE tersedia
-- sebagai penyaring bila kelak ingin dibersihkan.
--
-- Perilaku app sebelum SQL ini dijalankan:
--          TIDAK error. TtdPasien::tabelTersedia() (cache 5 menit) → false,
--          TTD tetap disimpan inline seperti sebelumnya.
--
-- Cara pakai:
--   sqlplus siklik/<password>@//<host>:1521/<service> @2026_09_21_create_sktxn_ttds.sql
--
-- Idempotent  ✅ — existence check per objek. TANPA bagian DROP: tabel ini berisi
--               bukti tanda tangan, jangan pernah di-DROP oleh skrip.
-- =============================================================================

SET SERVEROUTPUT ON SIZE UNLIMITED;
SET DEFINE OFF;
SET FEEDBACK ON;
SET ECHO OFF;
SET LINESIZE 200;
SET PAGESIZE 100;
SET SQLBLANKLINES ON;

PROMPT
PROMPT ─── TTD pasien/wali/saksi: SKTXN_TTDS + SEQ_TTDS ─────────────

DECLARE
    v_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO v_count FROM user_tables WHERE table_name = 'SKTXN_TTDS';
    IF v_count = 0 THEN
        EXECUTE IMMEDIATE q'[
            CREATE TABLE sktxn_ttds (
                ttd_no    NUMBER        NOT NULL,
                reg_no    VARCHAR2(10),
                ttd_date  DATE          NOT NULL,
                ttd_data  CLOB,
                CONSTRAINT sktxn_ttds_pk PRIMARY KEY (ttd_no)
            )]';
        EXECUTE IMMEDIATE q'[COMMENT ON TABLE sktxn_ttds IS 'Gambar TTD pasien/wali/saksi dari signature-pad. JSON EMR menyimpan referensi TTD:<TTD_NO>. Baris tak pernah diubah/dihapus aplikasi (TTD ulang = baris baru)']';
        EXECUTE IMMEDIATE q'[COMMENT ON COLUMN sktxn_ttds.ttd_no IS 'PK dari SEQ_TTDS - angka di referensi TTD:<no> dalam JSON dokumen']';
        EXECUTE IMMEDIATE q'[COMMENT ON COLUMN sktxn_ttds.reg_no IS 'No. RM pemilik dokumen (SKMST_PASIENS.REG_NO) - satu-satunya penyaring lewat SQL']';
        EXECUTE IMMEDIATE q'[COMMENT ON COLUMN sktxn_ttds.ttd_date IS 'Waktu goresan diterima server']';
        EXECUTE IMMEDIATE q'[COMMENT ON COLUMN sktxn_ttds.ttd_data IS 'data-URL apa adanya (image/png). Peran penanda tangan & modul tetap di JSON dokumen']';
        DBMS_OUTPUT.PUT_LINE('  + tabel SKTXN_TTDS dibuat');
    ELSE
        DBMS_OUTPUT.PUT_LINE('  = SKTXN_TTDS sudah ada — skip');
    END IF;

    SELECT COUNT(*) INTO v_count FROM user_indexes WHERE index_name = 'SKTXN_TTDS_REG_NO_IX';
    IF v_count = 0 THEN
        EXECUTE IMMEDIATE 'CREATE INDEX sktxn_ttds_reg_no_ix ON sktxn_ttds (reg_no)';
        DBMS_OUTPUT.PUT_LINE('  + index SKTXN_TTDS_REG_NO_IX dibuat');
    ELSE
        DBMS_OUTPUT.PUT_LINE('  = SKTXN_TTDS_REG_NO_IX sudah ada — skip');
    END IF;

    SELECT COUNT(*) INTO v_count FROM user_sequences WHERE sequence_name = 'SEQ_TTDS';
    IF v_count = 0 THEN
        EXECUTE IMMEDIATE 'CREATE SEQUENCE seq_ttds START WITH 1 INCREMENT BY 1 NOCACHE';
        DBMS_OUTPUT.PUT_LINE('  + sequence SEQ_TTDS dibuat');
    ELSE
        DBMS_OUTPUT.PUT_LINE('  = SEQ_TTDS sudah ada — skip');
    END IF;
END;
/

COMMIT;

PROMPT
PROMPT Verifikasi:
PROMPT   SELECT COUNT(*) FROM sktxn_ttds;
PROMPT   SELECT sequence_name, last_number FROM user_sequences WHERE sequence_name = 'SEQ_TTDS';
PROMPT
