-- =====================================================================
-- MIGRASI untuk database db_pudjangga yang SUDAH terlanjur diimpor.
-- Jalankan SEKALI saja di phpMyAdmin (pilih database db_pudjangga -> SQL).
-- Jika memakai instalasi baru, cukup impor db_pudjangga.sql (tidak perlu file ini).
-- =====================================================================
USE db_pudjangga;

-- 1) Tabel penilaian menu (skor 1-5 dari pelanggan)
CREATE TABLE IF NOT EXISTS penilaian (
  id INT AUTO_INCREMENT PRIMARY KEY,
  menu_id INT NOT NULL,
  transaksi_id INT NULL,
  skor TINYINT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_nilai_trx_menu (transaksi_id, menu_id),
  INDEX idx_nilai_menu (menu_id),
  CONSTRAINT chk_skor CHECK (skor BETWEEN 1 AND 5),
  CONSTRAINT fk_nilai_menu FOREIGN KEY (menu_id) REFERENCES menu(id) ON DELETE CASCADE,
  CONSTRAINT fk_nilai_trx FOREIGN KEY (transaksi_id) REFERENCES transaksi(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 2) Pertahankan rating lama sebagai satu penilaian awal (dibulatkan 1-5), lalu hapus kolomnya
INSERT INTO penilaian (menu_id, skor)
  SELECT id, LEAST(5, GREATEST(1, ROUND(rating))) FROM menu;
ALTER TABLE menu DROP COLUMN rating;

-- 3) Bobot kriteria: dari pecahan (0-1) menjadi persen (total 100)
ALTER TABLE kriteria MODIFY bobot DECIMAL(5,2) NOT NULL COMMENT 'Bobot dalam persen; total semua kriteria = 100';
UPDATE kriteria SET bobot = bobot * 100;
UPDATE kriteria SET nama = 'Rating (Penilaian Pelanggan)', keterangan = 'Rata-rata penilaian pelanggan skala 1-5' WHERE sumber = 'rating';
