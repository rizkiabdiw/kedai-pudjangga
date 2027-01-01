# Pudjangga Cafe – Sistem Kasir, E-Menu QR Code & SPK SAW

Aplikasi web untuk skripsi **"Implementasi Sistem E-Menu Berbasis QR Code dengan Sistem Pendukung Keputusan Menggunakan Metode SAW pada Kedai Pudjangga"**.

Teknologi: PHP Native (PDO), MySQL/MariaDB, Bootstrap 5, JavaScript. Semua library (Bootstrap, Bootstrap Icons, Chart.js, qrcodejs, font) sudah disertakan di `assets/vendor`, jadi aplikasi **tetap berjalan tanpa internet**.

## Tampilan (biru + putih, sesuai logo)
Halaman pelanggan dan panel admin memakai gaya visual biru + putih:
- **Pelanggan** (`toko/` dan `emenu/?meja=KODE`) memakai satu template `includes/pelanggan_page.php` + `assets/css/pelanggan.css` + `assets/js/pelanggan.js`:
  hero *ORDER HERE!* → navbar → carousel → tab **01 Menu Terbaik** (hasil ranking SAW, lengkap dengan nilai V) / **02 Semua Menu** → About → Kontak → footer,
  keranjang bertahap (01 Keranjang → 02 Detail → 03 Bayar untuk Toko Online), bagian **Pesanan Saya**, dan ulasan Rasa & Tampilan.
- **Admin**: sidebar biru tua berkelompok (Menu Utama, Transaksi, SPK Metode SAW, Pengaturan), judul halaman di topbar, login kartu putih.
- **Logo**: `assets/img/logo.svg` (ganti bila kedai punya logo resmi).
- **Foto opsional** (tanpa ubah kode): taruh foto banner di `assets/img/carousel/` (maks. 3, urut nama file) dan foto suasana kedai di `assets/img/galeri/`. Jika kosong, dipakai ilustrasi bawaan.
- Font DM Sans & Source Serif 4 dimuat dari Google Fonts; tanpa internet otomatis memakai font cadangan.

Perhitungan SAW (`includes/saw.php`) dan penyimpanan ulasan (`emenu/nilai.php`) **tidak diubah**.

## Cara Instalasi (XAMPP)
1. Ekstrak folder `kedai-pudjangga` ke `C:\xampp\htdocs\`.
2. Jalankan **Apache** dan **MySQL** di XAMPP Control Panel.
3. Buka `http://localhost/phpmyadmin` → tab **Import** → pilih `database/db_pudjangga.sql` → **Go**.
   (File SQL otomatis membuat database `db_pudjangga`.)
4. Buka `http://localhost/kedai-pudjangga`.
5. Login default (WAJIB diganti di menu **Akun** setelah login):
   - Admin: `admin` / `admin123`
   - Kasir: `kasir` / `kasir123`

Konfigurasi database ada di `config/database.php` (default: root tanpa password).

## Agar QR Code bisa dipindai dari HP
1. Pastikan laptop server dan HP terhubung ke Wi-Fi yang sama.
2. Cek IP laptop: buka CMD → `ipconfig` → lihat *IPv4 Address* (mis. `192.168.1.10`).
3. Login admin → **Akun → Pengaturan Outlet** → isi URL Aplikasi: `http://192.168.1.10/kedai-pudjangga`.
4. Buka **Perbarui Data → Meja & QR Code** → cetak/unduh QR tiap meja.
5. Jika HP tidak bisa membuka, izinkan Apache di Windows Firewall.

## Fitur
| Menu | Fungsi |
|---|---|
| Dashboard | Ringkasan penjualan harian, grafik 7 hari, menu terlaris, top rekomendasi SAW |
| Kasir | POS: pilih produk, kategori, cari, diskon (%/Rp) & catatan per item, pelanggan (pilih/buat baru), tipe penjualan & meja, pajak PB1, simpan pesanan (open bill), bayar Tunai/QRIS/Transfer/Debit, kembalian, cetak struk |
| Pesanan | Pesanan masuk dari E-Menu (terima/tolak/proses) & pesanan tersimpan (ubah, bayar, cetak, hapus). Notifikasi otomatis tiap 15 detik |
| Riwayat Penjualan | Filter periode, status & pencarian, dikelompokkan per hari, detail transaksi, cetak ulang struk, batalkan transaksi (admin), ekspor CSV |
| Keuangan | Total penjualan, rincian per metode bayar, diskon & pajak, pencatatan kas masuk/keluar, saldo periode |
| Layout Cetak Nota | Identitas outlet, header/footer, kertas 58/80 mm, opsi tampil info + pratinjau langsung |
| Tutup Outlet | Buka shift (modal awal), rekap shift, uang seharusnya vs aktual (selisih), riwayat & cetak rekap |
| Penilaian Menu | Sisi admin: nilai Keuntungan & Kerugian per menu (1–5); ringkasan ulasan pelanggan (Rasa, Tampilan, komentar) ditampilkan hanya-baca |
| Perbarui Data | CRUD menu (foto, harga, waktu saji, ketersediaan; rata-rata ulasan pelanggan ditampilkan otomatis), kategori, pelanggan, meja + QR Code |
| SPK Metode SAW | Kriteria & bobot (dalam %, total harus 100%), matriks X, normalisasi R, nilai V, perangkingan + interpretasi, cetak perhitungan |
| Akun | Profil, ubah password, kelola pengguna (admin/kasir), pengaturan pajak, jumlah rekomendasi & URL QR |
| E-Menu (`/emenu/?meja=KODE`) | Halaman pelanggan (mobile): rekomendasi SAW, kategori, pencarian, keranjang, catatan, kirim pesanan, status pesanan real-time, beri ulasan menu (bintang Rasa & Tampilan 1–5 + komentar) setelah pesanan lunas |

## Toko Online Pelanggan (`/toko/`)
Halaman publik untuk pelanggan memesan tanpa login: navbar, carousel, kategori & menu, **5 menu terlaris**, tentang kopi, kontak, footer, keranjang, dan pembayaran **Tunai** atau **QRIS**.

- Pengunjung yang belum login otomatis diarahkan ke `toko/`; staf masuk lewat tautan *Masuk Staf* (`login.php`).
- **QRIS:** admin mengunggah gambar QRIS di menu *Toko Online* (`pengaturan_toko.php`). Pelanggan yang memilih QRIS wajib mengunggah bukti pembayaran, lalu melihat halaman *Pembayaran Berhasil*.
- **Tunai:** pesanan dibuat dan dibayar di kasir.
- Pesanan masuk ke halaman **Pesanan** kasir dengan label *Toko Online*, lengkap dengan nomor WhatsApp dan thumbnail bukti QRIS. Cocokkan bukti dengan mutasi sebelum klik *Proses & Bayar*.
- Menu terlaris dihitung dari penjualan berstatus lunas; bila data belum cukup, sisanya diisi menu dengan rating tertinggi.

> **Sudah pernah mengimpor database?** Jalankan sekali `database/migrasi_toko_online.sql` (menambah kolom bukti bayar, telepon pemesan, dan pengaturan QRIS). Instalasi baru cukup mengimpor `db_pudjangga.sql`.

## Penilaian Menu (dua sisi)
Nilai kriteria SAW berasal dari **dua sisi**:

| Sisi | Kriteria | Cara pengisian |
|---|---|---|
| **Pelanggan** (E-Menu) | C3 Tampilan, C4 Rasa | Setelah pesanan E-Menu berstatus **lunas**, tombol *Beri Ulasan* muncul di *Pesanan Saya*. Pelanggan memberi bintang 1–5 untuk **Rasa** dan **Tampilan** tiap menu, plus komentar opsional (bisa diubah kembali). Rata-rata bintang menjadi nilai C3 dan C4. |
| **Admin** | C1 Keuntungan, C2 Kerugian | Menu **Penilaian Menu**: admin memberi nilai 1–5 per menu. Halaman ini juga menampilkan ringkasan ulasan pelanggan dan komentar terbaru (hanya-baca). |

Menu yang belum memiliki nilai pada suatu kriteria dihitung 0 dan ditandai *belum lengkap* di halaman SPK.

> **Sudah pernah mengimpor database lama?** Jalankan sekali `database/migrasi_penilaian_dua_sisi.sql` di phpMyAdmin (setelah `migrasi_penilaian_bobot.sql` bila belum). Instalasi baru cukup mengimpor `db_pudjangga.sql`.

## Alur Sistem
Pelanggan scan QR meja → lihat menu + rekomendasi SAW → kirim pesanan (status *menunggu*) →
kasir menerima di menu **Pesanan** → **Proses & Bayar** di Kasir → transaksi *lunas* → struk →
data penjualan masuk Riwayat, Keuangan, Tutup Outlet, dan kriteria **Popularitas** pada SAW.

## Metode SAW
- Alternatif: menu yang tersedia.
- Kriteria (nama, atribut, dan bobot dapat diubah; bobot dalam persen dan total harus 100%):
  - C1 Keuntungan (benefit) – dinilai admin, skala 1–5
  - C2 Kerugian (cost) – dinilai admin, skala 1–5
  - C3 Tampilan (benefit) – rata-rata ulasan pelanggan, skala 1–5
  - C4 Rasa (benefit) – rata-rata ulasan pelanggan, skala 1–5
- Normalisasi: benefit `Rij = Xij / max Xj`, cost `Rij = min Xj / Xij`; nilai akhir `Vi = Σ Wj × Rij` dengan `Wj = bobot% / 100`.

> **PENTING untuk skripsi:** data menu, penilaian, waktu saji, dan bobot bawaan adalah **DATA CONTOH**.
> Ganti dengan data asli Kedai Pudjangga (hasil observasi/wawancara pemilik) sebelum dipakai di BAB IV.

## Struktur Database (`db_pudjangga`)
`users`, `outlet_setting`, `kategori`, `menu`, `pelanggan`, `meja`, `kriteria`, `penilaian` (ulasan pelanggan), `penilaian_kriteria` (penilaian admin), `shift`, `transaksi`, `transaksi_detail`, `kas`.

## Keamanan
Password di-hash (bcrypt), query memakai prepared statement (PDO), token CSRF di semua form/AJAX,
escape output (XSS), validasi upload gambar (tipe & ukuran, folder upload tidak bisa menjalankan PHP),
pembatasan percobaan login, hak akses admin/kasir, harga dihitung ulang di server.

## Catatan
- Pembayaran QRIS/Transfer/Debit dicatat manual oleh kasir (belum terhubung payment gateway).
- Ekspor CSV dapat dibuka dengan Microsoft Excel.
