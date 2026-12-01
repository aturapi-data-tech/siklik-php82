-- Cabut FK tahap 3 yang SALAH: SKTXN_RJOBATRACIKANS.RJOBAT_DTL → SKTXN_RJOBATS.RJOBAT_DTL.
--
-- Tabel racikan memberi nomor RJOBAT_DTL SENDIRI (max(rjobat_dtl)+1 dari tabel racikan — lihat
-- ⚡eresep-rj-racikan insert), jadi kolom itu BUKAN rujukan ke baris obat; FK dibuat 11 Sep 2026 hanya karena
-- nama kolomnya sama (01_fk_implisit.sql, "48 yatim" = tanda kebetulan). Akibatnya (ditemukan 1 Des 2026):
--   * hapus baris obat di Administrasi RJ → ORA-02292 bila nomornya kebetulan sama dengan nomor racikan;
--   * simpan racikan baru → ORA-02291 bila nomornya belum ada di SKTXN_RJOBATS.
-- Indeks RJOBATRACIKANS_RJOBAT_DTL_IX dibiarkan (tetap berguna untuk hapus racikan per nomor).
-- Idempoten. Jalankan sebagai owner skema SIKLIK.
DECLARE
  v_ada NUMBER;
BEGIN
  SELECT COUNT(*) INTO v_ada FROM user_constraints
   WHERE table_name = 'SKTXN_RJOBATRACIKANS' AND constraint_name = 'RJOBATRACIKANS_RJOBAT_DTL_FK';
  IF v_ada > 0 THEN
    EXECUTE IMMEDIATE 'ALTER TABLE SKTXN_RJOBATRACIKANS DROP CONSTRAINT RJOBATRACIKANS_RJOBAT_DTL_FK';
  END IF;
END;
/
