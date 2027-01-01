-- =====================================================================
-- MIGRASI TOKO ONLINE untuk database db_pudjangga yang SUDAH diimpor.
-- Jalankan SEKALI saja di phpMyAdmin (pilih database db_pudjangga -> SQL).
-- Instalasi baru cukup impor db_pudjangga.sql (tidak perlu file ini).
-- =====================================================================
USE db_pudjangga;

ALTER TABLE transaksi
  MODIFY sumber ENUM('kasir','emenu','online') NOT NULL DEFAULT 'kasir',
  ADD COLUMN telepon_pemesan VARCHAR(30) NULL AFTER nama_pemesan,
  ADD COLUMN bukti_bayar VARCHAR(255) NULL COMMENT 'Nama file bukti pembayaran QRIS (toko online)' AFTER telepon_pemesan;

ALTER TABLE outlet_setting
  ADD COLUMN qris_gambar VARCHAR(255) NULL COMMENT 'Gambar QRIS untuk pembayaran toko online' AFTER base_url,
  ADD COLUMN qris_nama VARCHAR(100) NULL AFTER qris_gambar;
