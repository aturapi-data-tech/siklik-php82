-- =============================================================================
-- File   : 2026_12_01_create_skmst_integrasis.sql
-- Tujuan : Tabel SKMST_INTEGRASIS — pengaturan koneksi ke aplikasi LUAR (BPJS PCare/
--          Sisrute/Antrean/i-Care, SATUSEHAT, Mindray, API SIKEU) yang dulu hanya bisa
--          diubah lewat .env. Diatur dari menu Sistem → Pengaturan Integrasi.
--
-- Cara kerja (App\Support\Integrasi\PengaturanIntegrasi):
--   - Satu baris = satu kunci config Laravel (mis. 'bpjs.pcare.cons_id').
--   - Baris ADA → menimpa nilai .env saat aplikasi berjalan; baris TIDAK ada → nilai .env.
--     "Kembalikan ke .env" di layar = hapus barisnya.
--   - RAHASIA = '1' → NILAI terenkripsi APP_KEY (Laravel Crypt). Ganti APP_KEY = rahasia
--     harus diisi ulang dari layar. Nilai rahasia tak pernah dikirim ke browser.
--   - Yang TETAP di .env: APP_KEY & koneksi DB siklik sendiri (dibutuhkan untuk membaca tabel ini).
--
-- Perilaku app sebelum SQL ini dijalankan: TIDAK error — semua dari .env seperti biasa,
-- layar Pengaturan Integrasi menampilkan peringatan tabel belum dibuat.
--
-- Idempotent ✅ — existence check. Tanpa DROP.
-- =============================================================================

SET SERVEROUTPUT ON SIZE UNLIMITED;
SET DEFINE OFF;
SET FEEDBACK ON;
SET SQLBLANKLINES ON;

PROMPT
PROMPT ─── Pengaturan integrasi aplikasi luar: SKMST_INTEGRASIS ─────────────

DECLARE
    v_count NUMBER;
BEGIN
    SELECT COUNT(*) INTO v_count FROM user_tables WHERE table_name = 'SKMST_INTEGRASIS';
    IF v_count = 0 THEN
        EXECUTE IMMEDIATE q'[
            CREATE TABLE skmst_integrasis (
                kunci       VARCHAR2(150)  NOT NULL,
                nilai       VARCHAR2(4000),
                rahasia     CHAR(1)        DEFAULT '0' NOT NULL,
                updated_at  DATE,
                updated_by  VARCHAR2(100),
                CONSTRAINT skmst_integrasis_pk PRIMARY KEY (kunci),
                CONSTRAINT skmst_integrasis_rahasia_ck CHECK (rahasia IN ('0', '1'))
            )]';
        EXECUTE IMMEDIATE q'[COMMENT ON TABLE skmst_integrasis IS 'Pengaturan koneksi aplikasi luar (menimpa .env). Kunci = kunci config Laravel. Diatur dari Sistem > Pengaturan Integrasi']';
        EXECUTE IMMEDIATE q'[COMMENT ON COLUMN skmst_integrasis.kunci IS 'Kunci config Laravel, mis. bpjs.pcare.cons_id - daftar sah di App\Support\Integrasi\KatalogIntegrasi']';
        EXECUTE IMMEDIATE q'[COMMENT ON COLUMN skmst_integrasis.nilai IS 'Nilai; bila RAHASIA=1 terenkripsi APP_KEY (Laravel Crypt)']';
        EXECUTE IMMEDIATE q'[COMMENT ON COLUMN skmst_integrasis.rahasia IS '1 = nilai terenkripsi & tak pernah ditampilkan']';
        EXECUTE IMMEDIATE q'[COMMENT ON COLUMN skmst_integrasis.updated_by IS 'myuser_code / nama user yang terakhir mengubah']';
        DBMS_OUTPUT.PUT_LINE('  + tabel SKMST_INTEGRASIS dibuat');
    ELSE
        DBMS_OUTPUT.PUT_LINE('  = SKMST_INTEGRASIS sudah ada — skip');
    END IF;
END;
/

COMMIT;

PROMPT
PROMPT Verifikasi:
PROMPT   SELECT kunci, rahasia, updated_at, updated_by FROM skmst_integrasis ORDER BY kunci;
PROMPT
