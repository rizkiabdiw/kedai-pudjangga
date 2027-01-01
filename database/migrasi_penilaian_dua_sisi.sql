-- =====================================================================
-- MIGRASI: Penilaian menu dibagi 2 sisi
--   * PELANGGAN (E-Menu) : ulasan Rasa (C4) & Tampilan (C3) + komentar
--   * ADMIN              : Keuntungan (C1) & Kerugian (C2)
--
-- Jalankan SEKALI saja di phpMyAdmin (pilih database db_pudjangga -> SQL).
-- Syarat: migrasi_penilaian_bobot.sql sudah pernah dijalankan (tabel penilaian
-- masih memiliki kolom `skor`). Instalasi baru cukup mengimpor db_pudjangga.sql.
-- Butuh MariaDB 10.2.1+ (XAMPP terbaru) atau MySQL 8.0.19+.
-- =====================================================================
USE db_pudjangga;

-- 1) Ulasan pelanggan: kolom skor tunggal -> skor_rasa + skor_tampilan + komentar
ALTER TABLE penilaian
  ADD COLUMN skor_rasa TINYINT NOT NULL DEFAULT 0 AFTER transaksi_id,
  ADD COLUMN skor_tampilan TINYINT NOT NULL DEFAULT 0 AFTER skor_rasa,
  ADD COLUMN komentar VARCHAR(255) NULL AFTER skor_tampilan;

-- skor lama dipertahankan sebagai nilai awal rasa dan tampilan
UPDATE penilaian SET skor_rasa = skor, skor_tampilan = skor;

ALTER TABLE penilaian DROP CONSTRAINT chk_skor;
ALTER TABLE penilaian DROP COLUMN skor;
ALTER TABLE penilaian
  ADD CONSTRAINT chk_skor_rasa CHECK (skor_rasa BETWEEN 1 AND 5),
  ADD CONSTRAINT chk_skor_tampilan CHECK (skor_tampilan BETWEEN 1 AND 5);

-- 2) Penilaian admin untuk C1 Keuntungan & C2 Kerugian
CREATE TABLE IF NOT EXISTS penilaian_kriteria (
  id INT AUTO_INCREMENT PRIMARY KEY,
  menu_id INT NOT NULL,
  kriteria_id INT NOT NULL,
  nilai TINYINT NOT NULL,
  UNIQUE KEY uq_menu_kriteria (menu_id, kriteria_id),
  CONSTRAINT chk_nilai_krit CHECK (nilai BETWEEN 1 AND 5),
  CONSTRAINT fk_pk_menu FOREIGN KEY (menu_id) REFERENCES menu(id) ON DELETE CASCADE,
  CONSTRAINT fk_pk_krit FOREIGN KEY (kriteria_id) REFERENCES kriteria(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3) Kriteria: kolom `sumber` menunjukkan asal nilai (admin / ulasan pelanggan)
ALTER TABLE kriteria MODIFY sumber ENUM('harga','rating','terjual','waktu_saji','keuntungan','kerugian','tampilan','rasa') NOT NULL;

-- Bobot di bawah adalah CONTOH (30/20/20/30). Sesuaikan di menu SPK Metode SAW
-- atau dengan hasil wawancara pemilik kedai.
INSERT INTO kriteria (kode, nama, atribut, bobot, sumber, keterangan) VALUES
('C1', 'Keuntungan', 'benefit', 30.00, 'keuntungan', 'Dinilai admin: semakin besar keuntungan menu bagi kedai, semakin baik'),
('C2', 'Kerugian', 'cost', 20.00, 'kerugian', 'Dinilai admin: semakin kecil potensi kerugian menu, semakin baik'),
('C3', 'Tampilan', 'benefit', 20.00, 'tampilan', 'Rata-rata ulasan pelanggan: semakin menarik penyajian menu, semakin baik'),
('C4', 'Rasa', 'benefit', 30.00, 'rasa', 'Rata-rata ulasan pelanggan: semakin enak rasa menu, semakin baik')
ON DUPLICATE KEY UPDATE
  nama = VALUES(nama), atribut = VALUES(atribut), bobot = VALUES(bobot),
  sumber = VALUES(sumber), keterangan = VALUES(keterangan);

ALTER TABLE kriteria MODIFY sumber ENUM('keuntungan','kerugian','tampilan','rasa') NOT NULL;

-- 4) Nilai admin lama untuk Tampilan/Rasa tidak dipakai lagi (diganti ulasan pelanggan)
DELETE pk FROM penilaian_kriteria pk
  JOIN kriteria k ON k.id = pk.kriteria_id
  WHERE k.sumber IN ('tampilan', 'rasa');
