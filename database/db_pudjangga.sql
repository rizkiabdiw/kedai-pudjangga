-- =====================================================================
-- Database : db_pudjangga
-- Sistem   : Pudjangga Cafe - Kasir (POS) + E-Menu QR Code + SPK SAW
-- Catatan  : Data menu, penilaian, waktu saji, dan bobot kriteria di bawah
--            adalah DATA CONTOH / SIMULASI. Ganti dengan data asli
--            Kedai Pudjangga hasil observasi/wawancara penelitian.
-- =====================================================================

DROP DATABASE IF EXISTS db_pudjangga;
CREATE DATABASE db_pudjangga CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_pudjangga;

-- ---------------------------------------------------------------------
-- Pengguna sistem (admin & kasir)
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin','kasir') NOT NULL DEFAULT 'kasir',
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  last_login DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Pengaturan outlet & layout nota (satu baris, id = 1)
-- ---------------------------------------------------------------------
CREATE TABLE outlet_setting (
  id INT PRIMARY KEY,
  nama_outlet VARCHAR(100) NOT NULL,
  alamat VARCHAR(255) NULL,
  telepon VARCHAR(30) NULL,
  nota_header VARCHAR(255) NULL,
  nota_footer VARCHAR(255) NULL,
  ukuran_kertas ENUM('58','80') NOT NULL DEFAULT '58',
  tampil_alamat TINYINT(1) NOT NULL DEFAULT 1,
  tampil_telepon TINYINT(1) NOT NULL DEFAULT 1,
  tampil_kasir TINYINT(1) NOT NULL DEFAULT 1,
  tampil_pelanggan TINYINT(1) NOT NULL DEFAULT 1,
  tampil_meja TINYINT(1) NOT NULL DEFAULT 1,
  pajak_persen DECIMAL(5,2) NOT NULL DEFAULT 10.00,
  pajak_default TINYINT(1) NOT NULL DEFAULT 1,
  saw_top_n INT NOT NULL DEFAULT 5,
  base_url VARCHAR(255) NULL,
  qris_gambar VARCHAR(255) NULL COMMENT 'Gambar QRIS untuk pembayaran toko online',
  qris_nama VARCHAR(100) NULL,
  updated_at DATETIME NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Master data
-- ---------------------------------------------------------------------
CREATE TABLE kategori (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(60) NOT NULL UNIQUE,
  urutan INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE menu (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kategori_id INT NULL,
  nama VARCHAR(100) NOT NULL,
  deskripsi VARCHAR(255) NULL,
  harga DECIMAL(12,2) NOT NULL DEFAULT 0,
  gambar VARCHAR(255) NULL,
  waktu_saji INT NOT NULL DEFAULT 10 COMMENT 'Kriteria SAW: estimasi waktu penyajian (menit)',
  tersedia TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  CONSTRAINT fk_menu_kategori FOREIGN KEY (kategori_id) REFERENCES kategori(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE pelanggan (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  telepon VARCHAR(30) NULL,
  email VARCHAR(100) NULL,
  member TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE meja (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nomor VARCHAR(20) NOT NULL UNIQUE,
  kode VARCHAR(32) NOT NULL UNIQUE COMMENT 'Kode unik yang ditanam di QR Code',
  aktif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- SPK SAW: kriteria & bobot
-- sumber = asal nilai Xij:
--   keuntungan, kerugian -> dinilai ADMIN (tabel penilaian_kriteria, skala 1-5)
--   tampilan, rasa       -> rata-rata ULASAN PELANGGAN (tabel penilaian, skala 1-5)
-- ---------------------------------------------------------------------
CREATE TABLE kriteria (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kode VARCHAR(5) NOT NULL UNIQUE,
  nama VARCHAR(60) NOT NULL,
  atribut ENUM('benefit','cost') NOT NULL,
  bobot DECIMAL(5,2) NOT NULL COMMENT 'Bobot dalam persen; total semua kriteria = 100',
  sumber ENUM('keuntungan','kerugian','tampilan','rasa') NOT NULL UNIQUE,
  keterangan VARCHAR(255) NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Operasional: shift (buka/tutup outlet), transaksi, kas
-- ---------------------------------------------------------------------
CREATE TABLE shift (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_buka INT NULL,
  user_tutup INT NULL,
  waktu_buka DATETIME NOT NULL,
  waktu_tutup DATETIME NULL,
  modal_awal DECIMAL(12,2) NOT NULL DEFAULT 0,
  total_penjualan DECIMAL(12,2) NOT NULL DEFAULT 0,
  total_tunai DECIMAL(12,2) NOT NULL DEFAULT 0,
  total_nontunai DECIMAL(12,2) NOT NULL DEFAULT 0,
  kas_masuk DECIMAL(12,2) NOT NULL DEFAULT 0,
  kas_keluar DECIMAL(12,2) NOT NULL DEFAULT 0,
  uang_seharusnya DECIMAL(12,2) NOT NULL DEFAULT 0,
  uang_aktual DECIMAL(12,2) NOT NULL DEFAULT 0,
  selisih DECIMAL(12,2) NOT NULL DEFAULT 0,
  jumlah_transaksi INT NOT NULL DEFAULT 0,
  catatan VARCHAR(255) NULL,
  status ENUM('buka','tutup') NOT NULL DEFAULT 'buka',
  CONSTRAINT fk_shift_buka FOREIGN KEY (user_buka) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_shift_tutup FOREIGN KEY (user_tutup) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE transaksi (
  id INT AUTO_INCREMENT PRIMARY KEY,
  no_nota VARCHAR(30) NOT NULL UNIQUE,
  sumber ENUM('kasir','emenu','online') NOT NULL DEFAULT 'kasir',
  status ENUM('menunggu','disimpan','lunas','batal') NOT NULL DEFAULT 'disimpan',
  tipe ENUM('dine_in','take_away','delivery') NOT NULL DEFAULT 'dine_in',
  user_id INT NULL,
  shift_id INT NULL,
  pelanggan_id INT NULL,
  meja_id INT NULL,
  nama_pemesan VARCHAR(100) NULL,
  telepon_pemesan VARCHAR(30) NULL,
  bukti_bayar VARCHAR(255) NULL COMMENT 'Nama file bukti pembayaran QRIS (toko online)',
  subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
  diskon DECIMAL(12,2) NOT NULL DEFAULT 0,
  pajak_persen DECIMAL(5,2) NOT NULL DEFAULT 0,
  pajak DECIMAL(12,2) NOT NULL DEFAULT 0,
  total DECIMAL(12,2) NOT NULL DEFAULT 0,
  metode_bayar ENUM('tunai','qris','transfer','debit') NULL,
  bayar DECIMAL(12,2) NOT NULL DEFAULT 0,
  kembali DECIMAL(12,2) NOT NULL DEFAULT 0,
  catatan VARCHAR(255) NULL,
  alasan_batal VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  paid_at DATETIME NULL,
  selesai_at DATETIME NULL COMMENT 'Waktu pesanan diserahkan ke pelanggan',
  INDEX idx_status (status),
  INDEX idx_paid (paid_at),
  CONSTRAINT fk_trx_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_trx_shift FOREIGN KEY (shift_id) REFERENCES shift(id) ON DELETE SET NULL,
  CONSTRAINT fk_trx_pelanggan FOREIGN KEY (pelanggan_id) REFERENCES pelanggan(id) ON DELETE SET NULL,
  CONSTRAINT fk_trx_meja FOREIGN KEY (meja_id) REFERENCES meja(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE transaksi_detail (
  id INT AUTO_INCREMENT PRIMARY KEY,
  transaksi_id INT NOT NULL,
  menu_id INT NULL,
  nama_menu VARCHAR(100) NOT NULL,
  harga DECIMAL(12,2) NOT NULL,
  qty INT NOT NULL,
  diskon DECIMAL(12,2) NOT NULL DEFAULT 0,
  subtotal DECIMAL(12,2) NOT NULL,
  catatan VARCHAR(255) NULL,
  CONSTRAINT fk_det_trx FOREIGN KEY (transaksi_id) REFERENCES transaksi(id) ON DELETE CASCADE,
  CONSTRAINT fk_det_menu FOREIGN KEY (menu_id) REFERENCES menu(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Ulasan menu oleh PELANGGAN (E-Menu, setelah pesanan lunas)
-- skor_rasa & skor_tampilan (1-5) + komentar opsional.
-- Rata-rata skor_rasa  -> nilai kriteria C4 Rasa pada SPK SAW.
-- Rata-rata skor_tampilan -> nilai kriteria C3 Tampilan pada SPK SAW.
-- transaksi_id NULL = data contoh / ulasan tanpa transaksi.
-- ---------------------------------------------------------------------
CREATE TABLE penilaian (
  id INT AUTO_INCREMENT PRIMARY KEY,
  menu_id INT NOT NULL,
  transaksi_id INT NULL,
  skor_rasa TINYINT NOT NULL,
  skor_tampilan TINYINT NOT NULL,
  komentar VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_nilai_trx_menu (transaksi_id, menu_id),
  INDEX idx_nilai_menu (menu_id),
  CONSTRAINT chk_skor_rasa CHECK (skor_rasa BETWEEN 1 AND 5),
  CONSTRAINT chk_skor_tampilan CHECK (skor_tampilan BETWEEN 1 AND 5),
  CONSTRAINT fk_nilai_menu FOREIGN KEY (menu_id) REFERENCES menu(id) ON DELETE CASCADE,
  CONSTRAINT fk_nilai_trx FOREIGN KEY (transaksi_id) REFERENCES transaksi(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Penilaian menu oleh ADMIN (skala 1-5) untuk kriteria C1 Keuntungan & C2 Kerugian
-- ---------------------------------------------------------------------
CREATE TABLE penilaian_kriteria (
  id INT AUTO_INCREMENT PRIMARY KEY,
  menu_id INT NOT NULL,
  kriteria_id INT NOT NULL,
  nilai TINYINT NOT NULL,
  UNIQUE KEY uq_menu_kriteria (menu_id, kriteria_id),
  CONSTRAINT chk_nilai_krit CHECK (nilai BETWEEN 1 AND 5),
  CONSTRAINT fk_pk_menu FOREIGN KEY (menu_id) REFERENCES menu(id) ON DELETE CASCADE,
  CONSTRAINT fk_pk_krit FOREIGN KEY (kriteria_id) REFERENCES kriteria(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE kas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  shift_id INT NULL,
  user_id INT NULL,
  jenis ENUM('masuk','keluar') NOT NULL,
  kategori VARCHAR(60) NOT NULL,
  jumlah DECIMAL(12,2) NOT NULL,
  keterangan VARCHAR(255) NULL,
  tanggal DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_kas_shift FOREIGN KEY (shift_id) REFERENCES shift(id) ON DELETE SET NULL,
  CONSTRAINT fk_kas_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================================
-- DATA AWAL
-- =====================================================================

-- Akun default (WAJIB diganti setelah login pertama)
-- admin / admin123  |  kasir / kasir123
INSERT INTO users (nama, username, password, role) VALUES
('Administrator', 'admin', '$2y$10$DqGJRT1Ip02i0VF6bIM9TuyCPtco/a3g2pXdrtXmWbLNGKDnm4eKK', 'admin'),
('Kasir Pudjangga', 'kasir', '$2y$10$bhHBqMIsKaYNuhQi6ppBUuVRmQzcsJ.RZ5XPEfQPpRWyEnmtVebVi', 'kasir');

INSERT INTO outlet_setting (id, nama_outlet, alamat, telepon, nota_header, nota_footer) VALUES
(1, 'Kedai Pudjangga', 'Citra Raya, Panongan, Kab. Tangerang, Banten', '-', 'Selamat datang di Kedai Pudjangga', 'Terima kasih atas kunjungan Anda');

INSERT INTO kategori (nama, urutan) VALUES
('Kopi', 1), ('Non Kopi', 2), ('Makanan', 3), ('Snack', 4);

-- DATA CONTOH (bukan data asli kedai)
INSERT INTO menu (kategori_id, nama, deskripsi, harga, waktu_saji) VALUES
(1, 'Kopi Susu Gula Aren', 'Espresso, susu segar, gula aren', 22000, 5),
(1, 'Americano', 'Espresso dengan air panas/dingin', 18000, 3),
(1, 'Cafe Latte', 'Espresso dengan susu steamed', 25000, 5),
(1, 'Vietnam Drip', 'Kopi robusta tetes dengan susu kental manis', 20000, 8),
(2, 'Matcha Latte', 'Bubuk matcha dengan susu segar', 26000, 5),
(2, 'Chocolate', 'Cokelat premium panas/dingin', 23000, 4),
(2, 'Lemon Tea', 'Teh dengan perasan lemon segar', 15000, 3),
(3, 'Nasi Goreng Pudjangga', 'Nasi goreng spesial dengan telur & ayam', 30000, 15),
(3, 'Mie Goreng Jawa', 'Mie goreng bumbu jawa', 27000, 12),
(3, 'Rice Bowl Ayam Sambal Matah', 'Nasi, ayam crispy, sambal matah', 32000, 12),
(4, 'French Fries', 'Kentang goreng renyah', 18000, 7),
(4, 'Pisang Goreng Keju', 'Pisang goreng topping keju & cokelat', 20000, 8),
(4, 'Roti Bakar', 'Roti bakar cokelat keju', 19000, 8);

INSERT INTO meja (nomor, kode) VALUES
('01', 'MJ01A7K2'), ('02', 'MJ02B8L3'), ('03', 'MJ03C9M4'), ('04', 'MJ04D1N5'), ('05', 'MJ05E2P6');

-- Kriteria & bobot SAW dalam PERSEN, total harus 100 (CONTOH - sesuaikan dengan hasil wawancara pemilik)
INSERT INTO kriteria (kode, nama, atribut, bobot, sumber, keterangan) VALUES
('C1', 'Keuntungan', 'benefit', 30.00, 'keuntungan', 'Dinilai admin: semakin besar keuntungan menu bagi kedai, semakin baik'),
('C2', 'Kerugian', 'cost', 20.00, 'kerugian', 'Dinilai admin: semakin kecil potensi kerugian menu, semakin baik'),
('C3', 'Tampilan', 'benefit', 20.00, 'tampilan', 'Rata-rata ulasan pelanggan: semakin menarik penyajian menu, semakin baik'),
('C4', 'Rasa', 'benefit', 30.00, 'rasa', 'Rata-rata ulasan pelanggan: semakin enak rasa menu, semakin baik');

-- Penilaian ADMIN contoh (C1 Keuntungan = kriteria id 1, C2 Kerugian = kriteria id 2), urutan sesuai id menu
INSERT INTO penilaian_kriteria (menu_id, kriteria_id, nilai) VALUES
(1,1,5),(1,2,1),(2,1,5),(2,2,1),(3,1,4),(3,2,2),(4,1,4),(4,2,2),
(5,1,4),(5,2,2),(6,1,4),(6,2,2),(7,1,5),(7,2,2),(8,1,3),(8,2,3),
(9,1,3),(9,2,3),(10,1,3),(10,2,4),(11,1,4),(11,2,2),(12,1,4),(12,2,3),
(13,1,4),(13,2,2);

-- Ulasan pelanggan contoh (skor_rasa, skor_tampilan 1-5) per menu, sesuai urutan id menu di atas
INSERT INTO penilaian (menu_id, skor_rasa, skor_tampilan) VALUES
(1,5,5),(1,5,4),(1,4,4),
(2,4,4),(2,4,4),(2,5,4),
(3,4,5),(3,5,5),(3,4,4),
(4,4,4),(4,4,3),(4,4,4),
(5,5,5),(5,4,5),(5,5,5),
(6,4,4),(6,5,4),(6,4,5),
(7,4,4),(7,4,5),(7,4,4),
(8,5,4),(8,5,4),(8,4,4),
(9,4,4),(9,4,3),(9,5,4),
(10,5,5),(10,4,5),(10,5,4),
(11,4,4),(11,4,4),(11,4,3),
(12,5,5),(12,4,5),(12,4,4),
(13,4,4),(13,4,4),(13,4,4);
