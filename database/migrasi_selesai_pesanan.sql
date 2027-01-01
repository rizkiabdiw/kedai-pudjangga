-- =====================================================================
-- MIGRASI SELESAI PESANAN untuk database yang SUDAH diimpor.
-- Jalankan SEKALI saja di phpMyAdmin (pilih database Anda -> SQL).
-- Instalasi baru cukup impor db_pudjangga.sql (tidak perlu file ini).
-- =====================================================================
ALTER TABLE transaksi
  ADD COLUMN selesai_at DATETIME NULL COMMENT 'Waktu pesanan diserahkan ke pelanggan' AFTER paid_at;
