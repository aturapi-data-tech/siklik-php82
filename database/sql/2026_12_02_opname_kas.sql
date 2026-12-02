-- =============================================================================
-- File   : 2026_12_02_opname_kas.sql
-- Tujuan : Opname Kas (keputusan user 2 Des 2026) — selisih uang fisik vs saldo sistem dicatat sebagai transaksi
--          Kas TU (bukan mengubah saldo awal), sama seperti opname stok:
--            uang fisik LEBIH  → SKTXN_TUCASHINS  kategori OPNL → akun 6101 PENDAPATAN LAIN-LAIN
--            uang fisik KURANG → SKTXN_TUCASHOUTS kategori OPNK → akun 6102 BIAYA LAIN-LAIN
--          Kode: App\Support\Keuangan\OpnameKas (tombol Opname di Keuangan → Saldo Kas).
--
-- Cara pakai (sebagai pemilik schema SIKLIK):
--   sqlplus siklik/<password>@//<host>:1521/<service> @2026_12_02_opname_kas.sql
-- Idempotent — baris yang sudah ada tidak diubah. Jalankan SEBELUM deploy kode.
-- =============================================================================
INSERT INTO SKACC_TUCICOS (TUCICO_ID, TUCICO_DESC, TUCICO_STATUS, ACTIVE_STATUS, ACC_ID)
SELECT 'OPNL', 'SELISIH LEBIH KAS (OPNAME)', 'CI', '1', '6101' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM SKACC_TUCICOS WHERE TUCICO_ID = 'OPNL');

INSERT INTO SKACC_TUCICOS (TUCICO_ID, TUCICO_DESC, TUCICO_STATUS, ACTIVE_STATUS, ACC_ID)
SELECT 'OPNK', 'SELISIH KURANG KAS (OPNAME)', 'CO', '1', '6102' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM SKACC_TUCICOS WHERE TUCICO_ID = 'OPNK');

COMMIT;
