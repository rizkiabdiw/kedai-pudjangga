-- =====================================================================
-- SEED MENU KEDAI PUDJANGGA (34 menu)
-- Sumber : poster di assets/img/Menu Pudjangga (nama, kategori, harga, deskripsi)
-- Cara   : pilih database Anda di phpMyAdmin -> Import / SQL.
--          Aman dijalankan ulang: menu dengan nama yang sama tidak digandakan.
-- Foto   : kolom gambar merujuk ke file di assets/uploads/ (ikut diunggah ke hosting).
-- Catatan: waktu_saji (menit) adalah ESTIMASI, tidak tercantum di poster.
--          Deskripsi V60, Japanese, Kopi Soda, Kopi Tubruk juga tidak ada di poster.
-- =====================================================================
SET NAMES utf8mb4;

START TRANSACTION;

INSERT INTO kategori (nama, urutan)
SELECT s.nama, s.urutan FROM (
  SELECT 'Kopi' AS nama, 1 AS urutan
  UNION ALL SELECT 'Manual Brew', 2
  UNION ALL SELECT 'Non Kopi', 3
  UNION ALL SELECT 'Teh', 4
  UNION ALL SELECT 'Roti Bakar', 5
  UNION ALL SELECT 'Pisang Bakar', 6
  UNION ALL SELECT 'Indomie', 7
) s
ON DUPLICATE KEY UPDATE urutan = s.urutan;

-- "Americano" sudah ada di data contoh bawaan: sesuaikan dengan poster.
-- Hanya mengenai baris contoh yang belum pernah diubah.
UPDATE menu
SET deskripsi = 'Kopi hitam yang kuat dan sederhana, cocok untuk menambah energi harimu',
    harga = 15000, gambar = '03_Americano.png', updated_at = NOW()
WHERE nama = 'Americano' AND gambar IS NULL
  AND deskripsi = 'Espresso dengan air panas/dingin';

INSERT INTO menu (kategori_id, nama, deskripsi, harga, gambar, waktu_saji)
SELECT k.id, s.nama, s.deskripsi, s.harga, s.gambar, s.waktu_saji
FROM (
  -- Kopi
  SELECT 1 AS no, 'Kopi' AS kategori, 'Kopi Pudjangga' AS nama, 'Kopi dengan rasa yang kaya berpadu manisnya gula aren' AS deskripsi, 18000 AS harga, '01_Kopi_Pudjangga.png' AS gambar, 5 AS waktu_saji
  UNION ALL SELECT 2, 'Kopi', 'Kopi Djangga', 'Perpaduan lembut krimer dan sirup hazelnut yang manis', 18000, '02_Kopi_Djangga.png', 5
  UNION ALL SELECT 3, 'Kopi', 'Americano', 'Kopi hitam yang kuat dan sederhana, cocok untuk menambah energi harimu', 15000, '03_Americano.png', 3
  UNION ALL SELECT 4, 'Kopi', 'Kopi Mocca', 'Perpaduan espresso yang kuat, susu creamy, dan cokelat manis', 20000, '04_Kopi_Mocca.png', 5
  UNION ALL SELECT 5, 'Kopi', 'Kopi Cappuccino', 'Kombinasi espresso yang kaya, susu steamed yang lembut, dan busa susu ringan', 20000, '05_Kopi_Cappuccino.png', 5
  UNION ALL SELECT 6, 'Kopi', 'Caramel Latte', 'Espresso yang kaya, susu steamed yang creamy, dan karamel yang nikmat', 20000, '06_Caramel_Latte.png', 5
  UNION ALL SELECT 7, 'Kopi', 'Kopi Latte', 'Perpaduan espresso yang kuat dan susu creamy', 20000, '07_Kopi_Latte.png', 5
  UNION ALL SELECT 8, 'Kopi', 'Espresso', 'Sari kopi yang kaya dan kuat, cocok untuk mengawali harimu', 15000, '08_Espresso.png', 3
  -- Manual Brew
  UNION ALL SELECT 9, 'Manual Brew', 'V60', 'Kopi seduh manual dengan metode V60', 18000, '09_V60.png', 7
  UNION ALL SELECT 10, 'Manual Brew', 'Japanese', 'Kopi seduh manual dingin ala Jepang', 20000, '10_Japanese.png', 7
  UNION ALL SELECT 11, 'Manual Brew', 'Kopi Soda', 'Perpaduan kopi dan soda yang menyegarkan', 18000, '11_Kopi_Soda.png', 5
  UNION ALL SELECT 12, 'Manual Brew', 'Kopi Tubruk', 'Kopi hitam tubruk khas Nusantara', 18000, '12_Kopi_Tubruk.png', 5
  -- Non Kopi
  UNION ALL SELECT 13, 'Non Kopi', 'Chocolate Milk', 'Perpaduan nikmat susu creamy dan cokelat yang kaya rasa', 18000, '13_Chocolate_Milk.png', 4
  UNION ALL SELECT 14, 'Non Kopi', 'Strawberry Milk', 'Campuran segar susu creamy dan rasa stroberi yang manis', 18000, '14_Strawberry_Milk.png', 4
  UNION ALL SELECT 15, 'Non Kopi', 'Avocado Milk', 'Perpaduan creamy alpukat matang dan susu yang lembut', 18000, '15_Avocado_Milk.png', 5
  UNION ALL SELECT 16, 'Non Kopi', 'Red Velvet', 'Rasa kue red velvet dengan perpaduan unik kakao dan buttermilk', 18000, '16_Red_Velvet.png', 4
  UNION ALL SELECT 17, 'Non Kopi', 'Thai Tea', 'Teh hitam pekat dan rempah harum, disajikan dengan susu creamy', 18000, '17_Thai_Tea.png', 4
  UNION ALL SELECT 18, 'Non Kopi', 'Soda Pudjangga', 'Perpaduan manis menyegarkan susu, air soda, dan Fanta', 16000, '18_Soda_Pudjangga.png', 4
  -- Teh
  UNION ALL SELECT 19, 'Teh', 'Teh Pudjangga', 'Perpaduan harmonis teh, krim, sirup gula, dan susu', 15000, '19_Teh_Pudjangga.png', 4
  UNION ALL SELECT 20, 'Teh', 'Teh Djangga', 'Perpaduan segar teh dan sirup gula dengan rasa yang seimbang', 10000, '20_Teh_Djangga.png', 3
  -- Roti Bakar
  UNION ALL SELECT 21, 'Roti Bakar', 'Roti Bakar Pudjangga', 'Perpaduan nikmat pisang manis, keju creamy, cokelat, dan susu', 20000, '21_Roti_Bakar_Pudjangga.png', 10
  UNION ALL SELECT 22, 'Roti Bakar', 'Roti Bakar Blueberry', 'Roti bakar lembut dengan selai blueberry yang manis dan asam', 18000, '22_Roti_Bakar_Blueberry.png', 8
  UNION ALL SELECT 23, 'Roti Bakar', 'Roti Bakar Strawberry', 'Keseimbangan rasa manis dan asam dari stroberi', 18000, '23_Roti_Bakar_Strawberry.png', 8
  UNION ALL SELECT 24, 'Roti Bakar', 'Roti Bakar Keju', 'Kombinasi nikmat keju leleh dan susu', 15000, '24_Roti_Bakar_Keju.png', 8
  UNION ALL SELECT 25, 'Roti Bakar', 'Roti Bakar Coklat', 'Roti bakar unik yang disajikan dengan cokelat leleh melimpah', 15000, '25_Roti_Bakar_Coklat.png', 8
  -- Pisang Bakar
  UNION ALL SELECT 26, 'Pisang Bakar', 'Pisang Bakar Pudjangga', 'Kombinasi pisang manis, cokelat leleh, dan keju creamy', 18000, '26_Pisang_Bakar_Pudjangga.png', 10
  UNION ALL SELECT 27, 'Pisang Bakar', 'Pisang Bakar Blueberry', 'Pisang bakar matang sempurna dengan selai blueberry manis asam', 16000, '27_Pisang_Bakar_Blueberry.png', 10
  UNION ALL SELECT 28, 'Pisang Bakar', 'Pisang Bakar Strawberry', 'Kombinasi pisang bakar dengan manisnya selai stroberi', 16000, '28_Pisang_Bakar_Strawberry.png', 10
  UNION ALL SELECT 29, 'Pisang Bakar', 'Pisang Bakar Keju', 'Kombinasi lezat pisang bakar manis dan keju leleh yang creamy', 16000, '29_Pisang_Bakar_Keju.png', 10
  UNION ALL SELECT 30, 'Pisang Bakar', 'Pisang Bakar Coklat', 'Kombinasi pisang bakar manis dan cokelat leleh yang kaya rasa', 16000, '30_Pisang_Bakar_Coklat.png', 10
  -- Indomie
  UNION ALL SELECT 31, 'Indomie', 'Indomie Pudjangga', 'Kombinasi mie, telur creamy, dan keju leleh', 17000, '31_Indomie_Pudjangga.png', 10
  UNION ALL SELECT 32, 'Indomie', 'Indomie Keju', 'Kelembutan mie berpadu keju leleh yang kaya rasa', 14000, '32_Indomie_Keju.png', 8
  UNION ALL SELECT 33, 'Indomie', 'Indomie Telor', 'Lezatnya mie kenyal dipadukan dengan telur creamy', 14000, '33_Indomie_Telor.png', 9
  UNION ALL SELECT 34, 'Indomie', 'Indomie Polos', 'Mie lembut dan kenyal, pas dinikmati sendiri', 10000, '34_Indomie_Polos.png', 7
) s
JOIN kategori k ON k.nama = s.kategori
WHERE NOT EXISTS (SELECT 1 FROM menu m WHERE m.nama = s.nama)
ORDER BY s.no;

COMMIT;

-- ---------------------------------------------------------------------
-- OPSIONAL: hapus 12 menu contoh bawaan db_pudjangga.sql beserta ulasan dan
-- penilaian contohnya. Riwayat transaksi tetap ada (menu_id menjadi NULL).
-- Hilangkan tanda "-- " di bawah ini bila ingin dijalankan.
-- ---------------------------------------------------------------------
-- DELETE FROM menu WHERE gambar IS NULL AND nama IN (
--   'Kopi Susu Gula Aren', 'Cafe Latte', 'Vietnam Drip', 'Matcha Latte', 'Chocolate',
--   'Lemon Tea', 'Nasi Goreng Pudjangga', 'Mie Goreng Jawa', 'Rice Bowl Ayam Sambal Matah',
--   'French Fries', 'Pisang Goreng Keju', 'Roti Bakar');
-- DELETE FROM kategori WHERE nama IN ('Makanan', 'Snack')
--   AND id NOT IN (SELECT kategori_id FROM menu WHERE kategori_id IS NOT NULL);
