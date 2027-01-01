<?php

/**
 * Template halaman pelanggan (tampilan gaya biru-putih: hero ORDER HERE, navbar, carousel,
 * tab Menu Terbaik / Menu, About, Kontak, footer, keranjang bertahap).
 *
 * Dipakai oleh dua pintu masuk:
 *   - emenu/index.php  -> $PJ_MODE = 'meja'   (scan QR meja, pesanan dikirim ke kasir, bayar di kasir,
 *                                              setelah lunas pelanggan memberi ulasan Rasa & Tampilan)
 *   - toko/index.php   -> $PJ_MODE = 'online' (pesan tanpa QR meja, bayar tunai / QRIS + unggah bukti)
 *
 * "Menu Terbaik" = hasil perangkingan metode SAW (includes/saw.php), BUKAN berdasarkan penjualan.
 * Perhitungan SAW tidak diubah sama sekali.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/saw.php';

$PJ_MODE = (isset($PJ_MODE) && $PJ_MODE === 'meja') ? 'meja' : 'online';
$pdo = db();
$set = setting();
$nama = $set['nama_outlet'] ?? 'Kedai Pudjangga';

/* ---------- Meja (khusus E-Menu QR) ---------- */
$meja = null;
$kodeMeja = '';
if ($PJ_MODE === 'meja') {
    $kodeMeja = trim((string)($_GET['meja'] ?? ''));
    if ($kodeMeja !== '') {
        $st = $pdo->prepare('SELECT id, nomor, kode FROM meja WHERE kode=? AND aktif=1');
        $st->execute([$kodeMeja]);
        $meja = $st->fetch() ?: null;
        if ($meja) $_SESSION['emenu_meja'] = $meja['kode'];
    }
}

/* ---------- Kategori & menu ---------- */
$kategori = $pdo->query('SELECT k.id, k.nama, (SELECT COUNT(*) FROM menu m WHERE m.kategori_id=k.id AND m.tersedia=1) AS jml
    FROM kategori k WHERE EXISTS (SELECT 1 FROM menu m WHERE m.kategori_id=k.id AND m.tersedia=1) ORDER BY k.urutan, k.nama')->fetchAll();
$menus = $pdo->query('SELECT m.id, m.kategori_id, m.nama, m.deskripsi, m.harga, m.gambar, m.waktu_saji, COALESCE(k.nama, \'Lainnya\') AS kategori, '
    . sql_rating('m') . ' FROM menu m LEFT JOIN kategori k ON k.id=m.kategori_id WHERE m.tersedia=1 ORDER BY m.nama')->fetchAll();

/* ---------- Rekomendasi SAW (Menu Terbaik) ---------- */
$saw = saw_hitung($pdo);
$topN = max(1, (int)($set['saw_top_n'] ?? 5));
$rekom = [];
$rankMap = [];
foreach ($saw['alternatif'] as $a) {
    $rankMap[(int)$a['id']] = ['rank' => (int)$a['rank'], 'v' => round((float)$a['v'], 4)];
    if (count($rekom) < $topN) $rekom[] = (int)$a['id'];
}

$products = [];
foreach ($menus as $m) {
    $products[] = [
        'id' => (int)$m['id'],
        'kategori_id' => (int)$m['kategori_id'],
        'kategori' => (string)$m['kategori'],
        'nama' => $m['nama'],
        'deskripsi' => (string)$m['deskripsi'],
        'harga' => (float)$m['harga'],
        'rating' => round((float)$m['rating'], 2),
        'rasa' => round((float)$m['rating_rasa'], 2),
        'tampilan' => round((float)$m['rating_tampil'], 2),
        'jml_nilai' => (int)$m['jml_nilai'],
        'waktu' => (int)$m['waktu_saji'],
        'img' => menu_image($m['gambar'], '../'),
        'rank' => $rankMap[(int)$m['id']]['rank'] ?? null,
        'v' => $rankMap[(int)$m['id']]['v'] ?? null,
    ];
}

/* ---------- Gambar opsional (taruh file sendiri, tanpa ubah kode) ----------
   assets/img/carousel/  : foto banner carousel (urut nama file, maks. 3 dipakai)
   assets/img/galeri/    : foto suasana kedai untuk bagian About
   Bila folder kosong, tampilan memakai latar ilustrasi bawaan. */
function pj_gambar_folder(string $sub): array
{
    $files = glob(__DIR__ . '/../assets/img/' . $sub . '/*') ?: [];
    $files = array_filter($files, fn($f) => is_file($f) && preg_match('/\.(jpe?g|png|webp)$/i', $f));
    sort($files);
    return array_map(fn($f) => '../assets/img/' . $sub . '/' . rawurlencode(basename($f)), array_values($files));
}
$fotoCarousel = array_slice(pj_gambar_folder('carousel'), 0, 3);
$fotoGaleri = pj_gambar_folder('galeri');

/* ---------- Kontak ---------- */
$alamat = trim((string)($set['alamat'] ?? ''));
$tel = trim((string)($set['telepon'] ?? ''));
$telDigits = preg_replace('/\D+/', '', $tel);
$telValid = strlen($telDigits) >= 8;
$wa = $telValid ? (str_starts_with($telDigits, '0') ? '62' . substr($telDigits, 1) : $telDigits) : '';
$mapsUrl = $alamat !== '' ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($nama . ' ' . $alamat) : '';
$qris = !empty($set['qris_gambar']) && is_file(__DIR__ . '/../assets/uploads/' . $set['qris_gambar']) ? $set['qris_gambar'] : '';
$pajak = (int)($set['pajak_default'] ?? 0) ? (float)$set['pajak_persen'] : 0;
$pajakTxt = rtrim(rtrim(number_format($pajak, 2, '.', ''), '0'), '.');

/* Pesanan milik sesi ini (E-Menu + Toko Online) untuk bagian "Pesanan Saya" */
$pesananSaya = array_values(array_unique(array_merge($_SESSION['emenu_orders'] ?? [], $_SESSION['toko_orders'] ?? [])));

$kriteriaInfo = array_map(fn($k) => [
    'kode' => $k['kode'],
    'nama' => $k['nama'],
    'bobot' => round((float)$k['bobot'], 2),
    'atribut' => $k['atribut'],
    'sumber' => in_array($k['sumber'] ?? '', ['rasa', 'tampilan'], true) ? 'Ulasan pelanggan' : 'Penilaian admin',
], $saw['kriteria']);

$cfg = [
    'mode' => $PJ_MODE,
    'products' => $products,
    'rekom' => $rekom,
    'meja' => $meja ? ['nomor' => $meja['nomor'], 'kode' => $meja['kode']] : null,
    'bisaPesan' => $PJ_MODE === 'online' || (bool)$meja,
    'pajak' => $pajak,
    'qris' => $qris !== '',
    'csrf' => csrf_token(),
    'pesananSaya' => $pesananSaya,
    'api' => [
        'order' => $PJ_MODE === 'meja' ? '../emenu/order.php' : '../toko/order.php',
        'status' => '../emenu/status.php',
        'nilai' => '../emenu/nilai.php',
        'sukses' => '../toko/sukses.php',
    ],
];

$subjudul = $PJ_MODE === 'meja' && $meja ? 'Meja ' . $meja['nomor'] : 'Citra Raya';
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f2e45">
    <title><?= e($nama) ?> — <?= $PJ_MODE === 'meja' ? 'E-Menu' : 'Order Here!' ?></title>
    <link rel="icon" type="image/svg+xml" href="../assets/img/logo.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Source+Serif+4:wght@600;700&display=swap"
        rel="stylesheet">
    <link href="../assets/vendor/fonts/plus-jakarta-sans.css" rel="stylesheet">
    <link href="../assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../assets/css/pelanggan.css?v=1" rel="stylesheet">
</head>

<body class="pj-pelanggan mode-<?= e($PJ_MODE) ?>">

    <!-- ===================== HALAMAN 1 : HERO ===================== -->
    <div id="pageHero">
        <section class="hero">
            <div class="hero-bg"></div>
            <div class="hero-content">
                <div class="hero-logo-img"><img src="../assets/img/logo.svg" alt="Logo <?= e($nama) ?>"></div>
                <h1 class="hero-title">Kedai<br><span>Pudjangga</span></h1>
                <p class="hero-tagline">
                    <?php if ($PJ_MODE === 'meja' && $meja): ?>
                        Selamat datang! Anda memesan dari <b>Meja <?= e($meja['nomor']) ?></b>
                    <?php else: ?>
                        Kopi &amp; hidangan pilihan, dipesan langsung dari ponselmu
                    <?php endif; ?>
                </p>
                <button class="btn-order" id="btnOrderHere" type="button">
                    <i class="bi bi-bag"></i> ORDER HERE!
                </button>
            </div>
            <div class="scroll-hint"><span>↓</span><span>TAP UNTUK ORDER</span></div>
        </section>
    </div>

    <!-- ===================== HALAMAN 2 : MENU ===================== -->
    <div id="pageMenu">

        <nav class="top-navbar">
            <div class="navbar-container">
                <a href="#beranda" class="navbar-brand" data-scroll="beranda">
                    <img src="../assets/img/logo.svg" alt="<?= e($nama) ?>">
                    <span
                        class="navbar-brand-text"><strong><?= e($nama) ?></strong><small><?= e($subjudul) ?></small></span>
                </a>
                <div class="navbar-menu" id="navMenu">
                    <a href="#beranda" class="nav-link active" data-scroll="beranda"><i
                            class="bi bi-house"></i><span>Home</span></a>
                    <a href="#menuSection" class="nav-link" data-tab-go="menu"><i
                            class="bi bi-cup-hot"></i><span>Menu</span></a>
                    <a href="#menuSection" class="nav-link" data-tab-go="best"><i class="bi bi-stars"></i><span>Menu
                            Terbaik</span></a>
                    <a href="#about" class="nav-link" data-scroll="about"><i
                            class="bi bi-info-circle"></i><span>About</span></a>
                    <a href="#kontak" class="nav-link" data-scroll="kontak"><i
                            class="bi bi-chat"></i><span>Kontak</span></a>
                </div>
                <div class="navbar-actions">
                    <button type="button" class="navbar-orders d-none" id="btnMyOrders" title="Pesanan Saya"
                        aria-label="Pesanan saya">
                        <i class="bi bi-receipt"></i><span class="navbar-cart-badge alt" id="ordersCount">0</span>
                    </button>
                    <button type="button" class="navbar-cart" id="btnCart" aria-label="Buka keranjang">
                        <i class="bi bi-bag"></i><span class="navbar-cart-badge" id="cartCount">0</span>
                    </button>
                </div>
            </div>
        </nav>

        <main class="main-content" id="beranda">

            <?php if ($PJ_MODE === 'meja' && !$meja): ?>
                <div class="container">
                    <div class="notice">
                        <i class="bi bi-qr-code-scan"></i>
                        <div>
                            <b><?= $kodeMeja !== '' ? 'QR Code meja tidak valid atau sudah tidak aktif.' : 'Anda sedang melihat menu.' ?></b>
                            Untuk memesan dari meja, silakan pindai QR Code yang ada di meja, atau
                            <a href="../toko/">pesan melalui Toko Online</a>.
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- ============ CAROUSEL ============ -->
            <section class="carousel" id="heroCarousel" aria-label="Promosi <?= e($nama) ?>">
                <div class="carousel-track" id="carouselTrack">
                    <?php
                    $slides = [
                        ['Kedai Pudjangga', 'Mulai Harimu dengan Kopi yang Tepat', 'Diseduh dengan sepenuh hati, siap menemani setiap obrolan.', 'Lihat Menu', 'menu'],
                        ['Rekomendasi SAW', 'Bingung Pilih Menu? Coba Menu Terbaik', 'Peringkat menu dihitung dengan metode Simple Additive Weighting.', 'Menu Terbaik', 'best'],
                        [$PJ_MODE === 'meja' ? 'Scan · Pesan · Nikmati' : 'Tunai atau QRIS', $PJ_MODE === 'meja' ? 'Pesan dari Meja, Tanpa Antre' : 'Pesan Online, Bayar Mudah', $PJ_MODE === 'meja' ? 'Pesanan langsung masuk ke kasir, bayar setelah dikonfirmasi.' : 'Pilih tunai di kasir atau QRIS dengan unggah bukti bayar.', 'Pesan Sekarang', 'menu'],
                    ];
                    foreach ($slides as $i => [$eyebrow, $judul, $desk, $cta, $tab]):
                        $foto = $fotoCarousel[$i] ?? null; ?>
                        <div class="carousel-slide slide-<?= $i + 1 ?>">
                            <div class="carousel-bg"
                                <?= $foto ? 'style="background-image:linear-gradient(90deg,rgba(20,28,12,.72),rgba(20,28,12,.15)),url(\'' . e($foto) . '\')"' : '' ?>>
                            </div>
                            <?php if (!$foto): ?><div class="carousel-art" aria-hidden="true"><span
                                        class="ring"></span><span class="dot"></span><i
                                        class="bi <?= ['bi-cup-hot', 'bi-stars', 'bi-qr-code-scan'][$i] ?>"></i></div>
                            <?php endif; ?>
                            <div class="carousel-slide-content">
                                <div class="carousel-eyebrow"><?= e($eyebrow) ?></div>
                                <h2 class="carousel-title"><?= e($judul) ?></h2>
                                <p class="carousel-desc"><?= e($desk) ?></p>
                                <button type="button" class="carousel-cta" data-tab-go="<?= $tab ?>"><?= e($cta) ?></button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="carousel-arrow prev" data-slide="prev"
                    aria-label="Slide sebelumnya">‹</button>
                <button type="button" class="carousel-arrow next" data-slide="next"
                    aria-label="Slide berikutnya">›</button>
                <div class="carousel-dots" id="carouselDots">
                    <?php foreach ($slides as $i => $_): ?><button type="button"
                            class="carousel-dot <?= $i ? '' : 'active' ?>" data-dot="<?= $i ?>"
                            aria-label="Slide <?= $i + 1 ?>"></button><?php endforeach; ?>
                </div>
            </section>

            <!-- ============ PESANAN SAYA ============ -->
            <section class="container orders-section d-none" id="myOrdersSection">
                <h2 class="section-heading"><span class="section-mark">✓</span> Pesanan Saya</h2>
                <div id="myOrders"></div>
            </section>

            <!-- ============ MENU ============ -->
            <section class="menu-section" id="menuSection">
                <div class="container">
                    <div class="tab-wrapper">
                        <div class="tab-group">
                            <button class="tab-btn active" data-tab="best"><span class="section-mark">01</span> Menu
                                Terbaik</button>
                            <button class="tab-btn" data-tab="menu"><span class="section-mark">02</span> Semua
                                Menu</button>
                        </div>
                    </div>

                    <!-- Menu Terbaik (SAW) -->
                    <div id="bestPane">
                        <div class="best-head">
                            <div>
                                <h2>Rekomendasi Menu Terbaik</h2>
                                <p>Top <?= count($rekom) ?> hasil perangkingan metode <b>Simple Additive Weighting
                                        (SAW)</b>.</p>
                            </div>
                            <button type="button" class="link-btn" id="btnSawInfo"><i class="bi bi-info-circle"></i>
                                Cara kerja</button>
                        </div>
                        <div class="menu-grid" id="bestGrid"></div>
                    </div>

                    <!-- Semua Menu -->
                    <div id="menuPane" hidden>
                        <div class="menu-tools">
                            <div class="sub-kategori" id="subKategori">
                                <button class="sub-btn active" data-cat="0">Semua
                                    <span><?= count($menus) ?></span></button>
                                <?php foreach ($kategori as $k): ?>
                                    <button class="sub-btn" data-cat="<?= (int)$k['id'] ?>"><?= e($k['nama']) ?>
                                        <span><?= (int)$k['jml'] ?></span></button>
                                <?php endforeach; ?>
                            </div>
                            <label class="search-pill"><i class="bi bi-search"></i><input type="search" id="cari"
                                    placeholder="Cari menu..."></label>
                        </div>
                        <div class="menu-grid" id="menuGrid"></div>
                    </div>
                    <p class="menu-note">Harga belum termasuk pajak<?= $pajak > 0 ? ' ' . e($pajakTxt) . '%' : '' ?>.
                    </p>
                </div>
            </section>

            <!-- ============ ABOUT ============ -->
            <section class="about-section" id="about">
                <div class="container">
                    <div class="about-wrapper">
                        <div class="about-image-wrap">
                            <div class="about-image-main <?= $fotoGaleri ? '' : 'kosong' ?>">
                                <?php if ($fotoGaleri): foreach ($fotoGaleri as $i => $g): ?>
                                        <img src="<?= e($g) ?>" class="about-slide <?= $i ? '' : 'active' ?>"
                                            alt="Suasana <?= e($nama) ?>">
                                    <?php endforeach;
                                else: ?>
                                    <div class="about-illust"><img src="../assets/img/logo.svg" alt=""><span>Foto kedai
                                            dapat ditambahkan di folder <code>assets/img/galeri</code></span></div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="about-text">
                            <div class="eyebrow">About <?= e($nama) ?></div>
                            <h2>Lebih dari Sekadar <span>Secangkir Kopi.</span></h2>
                            <p><?= e($nama) ?> menyajikan kopi, minuman, dan hidangan untuk menemani waktu santai maupun
                                obrolan bersama teman di kawasan Citra Raya.</p>
                            <p>Melalui E-Menu berbasis QR Code, pelanggan dapat melihat menu, memesan langsung dari
                                meja, dan melihat status pesanan tanpa harus antre di kasir.</p>
                            <p>Bagian <b>Menu Terbaik</b> menampilkan rekomendasi yang dihitung dengan metode SAW
                                berdasarkan penilaian kedai dan ulasan pelanggan.</p>
                            <div class="about-sign"><span></span>Diseduh dengan hati, disajikan untukmu.</div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- ============ KONTAK ============ -->
            <section class="contact-section" id="kontak">
                <div class="container">
                    <div class="contact-head">
                        <div class="eyebrow center">Contact Us</div>
                        <h2>Yuk, ngopi bareng.</h2>
                        <p>Mau ngopi, ngobrol, atau sekadar mencari tempat untuk menikmati hari? <?= e($nama) ?> siap
                            menyambutmu.</p>
                    </div>
                    <div class="contact-grid">
                        <div class="contact-card"><span class="ic"><i class="bi bi-geo-alt"></i></span>
                            <h3>Alamat</h3>
                            <p><?= e($alamat ?: 'Alamat belum diatur') ?></p>
                        </div>
                        <div class="contact-card"><span class="ic"><i class="bi bi-telephone"></i></span>
                            <h3>Telepon / WhatsApp</h3>
                            <p><?= $telValid ? e($tel) : 'Nomor belum diatur' ?></p>
                        </div>
                        <div class="contact-card"><span class="ic"><i class="bi bi-qr-code"></i></span>
                            <h3>Pesan dari Meja</h3>
                            <p>Pindai QR Code di meja untuk membuka E-Menu dan memesan langsung.</p>
                        </div>
                        <div class="contact-card"><span class="ic"><i class="bi bi-wallet2"></i></span>
                            <h3>Pembayaran</h3>
                            <p>Tunai di kasir<?= $qris ? ' atau QRIS' : '' ?>.</p>
                        </div>
                    </div>
                    <div class="contact-actions">
                        <?php if ($wa): ?><a class="pill-btn dark" target="_blank" rel="noopener"
                                href="https://wa.me/<?= e($wa) ?>"><i class="bi bi-whatsapp"></i>
                                WhatsApp</a><?php endif; ?>
                        <?php if ($mapsUrl): ?><a class="pill-btn soft" target="_blank" rel="noopener"
                                href="<?= e($mapsUrl) ?>"><i class="bi bi-map"></i> Google Maps</a><?php endif; ?>
                        <?php if ($PJ_MODE === 'meja'): ?><a class="pill-btn light" href="../toko/"><i
                                    class="bi bi-bag"></i> Toko Online</a><?php endif; ?>
                    </div>
                </div>
            </section>
        </main>

        <footer class="site-footer">
            <div class="container">
                <div class="footer-grid">
                    <div>
                        <div class="footer-brand"><img src="../assets/img/logo.svg" alt=""><b><?= e($nama) ?></b></div>
                        <p>Kopi dan hidangan pilihan, kini bisa dipesan langsung dari meja maupun secara online.</p>
                    </div>
                    <div>
                        <h4>Explore</h4>
                        <a href="#beranda" data-scroll="beranda">Home</a>
                        <a href="#menuSection" data-tab-go="menu">Menu</a>
                        <a href="#menuSection" data-tab-go="best">Menu Terbaik</a>
                        <a href="#kontak" data-scroll="kontak">Kontak</a>
                    </div>
                    <div>
                        <h4>Visit Us</h4>
                        <p><i class="bi bi-geo-alt"></i> <?= e($alamat ?: '-') ?></p>
                        <?php if ($telValid): ?><p><i class="bi bi-telephone"></i> <?= e($tel) ?></p><?php endif; ?>
                    </div>
                </div>
                <div class="footer-bottom"><span>&copy; <?= date('Y') ?> <?= e($nama) ?></span><a href="../login.php"><i
                            class="bi bi-person-lock"></i> Masuk Staf</a></div>
            </div>
        </footer>
    </div>

    <!-- ===================== DRAWER KERANJANG ===================== -->
    <div class="drawer-backdrop" id="drawerBackdrop"></div>
    <aside class="drawer" id="cartDrawer" aria-hidden="true">
        <div class="drawer-handle"></div>
        <div class="drawer-header">
            <h3 id="drawerTitle">Keranjang</h3>
            <button type="button" class="drawer-close" data-close-drawer aria-label="Tutup"><i
                    class="bi bi-x-lg"></i></button>
        </div>
        <div class="steps" id="steps">
            <span class="step active" data-step="1"><b>01</b> Keranjang</span><i></i>
            <span class="step" data-step="2"><b>02</b> Detail</span>
            <?php if ($PJ_MODE === 'online'): ?><i></i><span class="step" data-step="3"><b>03</b>
                    Bayar</span><?php endif; ?>
        </div>

        <!-- STEP 1 -->
        <div class="drawer-step" data-pane="1">
            <div id="cartList"></div>
            <div class="sum">
                <div class="sum-row"><span id="sumLabel">Subtotal (0 item)</span><span id="sSub">Rp 0</span></div>
                <div class="sum-row" id="sTaxRow"><span>Pajak (<?= e($pajakTxt) ?>%)</span><span id="sTax">Rp 0</span>
                </div>
                <div class="sum-row total"><span>TOTAL</span><span id="sTotal">Rp 0</span></div>
            </div>
            <button type="button" class="btn-main" id="toStep2" disabled>Lanjut Checkout <i
                    class="bi bi-arrow-right"></i></button>
        </div>

        <!-- STEP 2 -->
        <div class="drawer-step" data-pane="2" hidden>
            <?php if ($PJ_MODE === 'meja' && $meja): ?><div class="meja-chip"><i class="bi bi-qr-code"></i> Meja
                    <?= e($meja['nomor']) ?> · Makan di tempat</div><?php endif; ?>
            <label class="fld"><span>Nama Pemesan *</span><input id="custName" maxlength="100" placeholder="Nama kamu"
                    autocomplete="name"></label>
            <?php if ($PJ_MODE === 'online'): ?>
                <div class="fld"><span>Tipe Pesanan</span>
                    <div class="opt-grid two">
                        <label class="opt"><input type="radio" name="tipe" value="dine_in" checked><span><i
                                    class="bi bi-shop"></i>Makan di Tempat</span></label>
                        <label class="opt"><input type="radio" name="tipe" value="take_away"><span><i
                                    class="bi bi-bag"></i>Bungkus</span></label>
                        <label class="fld" id="fldMeja"><span>Nomor Meja *</span><input id="mejaPilih" maxlength="20"
                                placeholder="Contoh: Meja 05"></label>
                    </div>
                </div>
            <?php endif; ?>
            <label class="fld"><span>Catatan (opsional)</span><input id="orderNote" maxlength="200"
                    placeholder="Kurang manis, tanpa es, dll..."></label>
            <div class="sum compact">
                <div class="sum-row total"><span>TOTAL</span><span id="sTotal2">Rp 0</span></div>
            </div>
            <div class="btn-row">
                <button type="button" class="btn-ghost" data-back="1"><i class="bi bi-arrow-left"></i> Kembali</button>
                <?php if ($PJ_MODE === 'online'): ?>
                    <button type="button" class="btn-main" id="toStep3">Pilih Metode Bayar <i
                            class="bi bi-arrow-right"></i></button>
                <?php else: ?>
                    <button type="button" class="btn-main" id="btnKirim"
                        <?= $meja ? '' : 'disabled' ?>><?= $meja ? '<i class="bi bi-send"></i> Kirim Pesanan' : 'Pindai QR meja untuk memesan' ?></button>
                <?php endif; ?>
            </div>
            <?php if ($PJ_MODE === 'meja'): ?><p class="hint">Pembayaran dilakukan di kasir setelah pesanan
                    dikonfirmasi.</p><?php endif; ?>
        </div>

        <?php if ($PJ_MODE === 'online'): ?>
            <!-- STEP 3 -->
            <div class="drawer-step" data-pane="3" hidden>
                <div class="opt-grid two">
                    <label class="opt big"><input type="radio" name="metode" value="tunai" checked><span><i
                                class="bi bi-cash-coin"></i>Tunai<small>Bayar di kasir</small></span></label>
                    <label class="opt big <?= $qris ? '' : 'disabled' ?>"><input type="radio" name="metode" value="qris"
                            <?= $qris ? '' : 'disabled' ?>><span><i
                                class="bi bi-qr-code"></i>QRIS<small><?= $qris ? 'Unggah bukti bayar' : 'Belum tersedia' ?></small></span></label>
                </div>
                <?php if ($qris): ?>
                    <div class="qris-box" id="qrisBox" hidden>
                        <img src="../assets/uploads/<?= e(rawurlencode($qris)) ?>" alt="QRIS <?= e($nama) ?>">
                        <?php if (!empty($set['qris_nama'])): ?><b><?= e($set['qris_nama']) ?></b><?php endif; ?>
                        <small>Pindai QRIS, lalu bayar sebesar</small>
                        <div class="qris-total" id="qrisTotal">Rp 0</div>
                        <label class="fld"><span>Upload Bukti Pembayaran *</span><input type="file" id="bukti"
                                accept="image/jpeg,image/png,image/webp"></label>
                        <small>JPG/PNG/WEBP, maks. 2 MB.</small>
                        <img id="buktiPreview" class="bukti-preview" alt="Pratinjau bukti" hidden>
                    </div>
                <?php endif; ?>
                <div class="sum compact">
                    <div class="sum-row total"><span>TOTAL</span><span id="sTotal3">Rp 0</span></div>
                </div>
                <div class="btn-row">
                    <button type="button" class="btn-ghost" data-back="2"><i class="bi bi-arrow-left"></i> Kembali</button>
                    <button type="button" class="btn-main" id="btnKirim"><i class="bi bi-check2-circle"></i> Konfirmasi
                        Pesanan</button>
                </div>
            </div>
        <?php endif; ?>
    </aside>

    <!-- ===================== MODAL ===================== -->
    <div class="modal" id="sawModal" hidden>
        <div class="modal-box">
            <button type="button" class="drawer-close" data-close-modal aria-label="Tutup"><i
                    class="bi bi-x-lg"></i></button>
            <h3>Bagaimana Menu Terbaik ditentukan?</h3>
            <p>Rekomendasi dihitung dengan metode <b>Simple Additive Weighting (SAW)</b> menggunakan kriteria berikut:
            </p>
            <ul class="krit-list">
                <?php foreach ($kriteriaInfo as $k): ?>
                    <li><b><?= e($k['kode']) ?> <?= e($k['nama']) ?></b><span><?= e($k['bobot'] + 0) ?>% ·
                            <?= $k['atribut'] === 'benefit' ? 'benefit (makin tinggi makin baik)' : 'cost (makin rendah makin baik)' ?>
                            · <?= e($k['sumber']) ?></span></li>
                <?php endforeach; ?>
            </ul>
            <p class="small">Nilai tiap menu dinormalisasi (benefit: X/max, cost: min/X), dikalikan bobot, lalu
                dijumlahkan menjadi nilai preferensi V. Menu dengan V tertinggi menjadi rekomendasi.</p>
        </div>
    </div>

    <div class="modal" id="rateModal" hidden>
        <div class="modal-box">
            <button type="button" class="drawer-close" data-close-modal aria-label="Tutup"><i
                    class="bi bi-x-lg"></i></button>
            <h3>Beri Ulasan Menu</h3>
            <p class="small">Pesanan <b id="rateNo"></b> · Beri bintang 1 (kurang) sampai 5 (sangat baik) untuk
                <b>Rasa</b> dan <b>Tampilan</b> tiap menu. Komentar boleh dikosongkan.
            </p>
            <div id="rateList"></div>
            <div class="btn-row">
                <button type="button" class="btn-ghost" data-close-modal>Nanti</button>
                <button type="button" class="btn-main" id="btnRateSave">Kirim Ulasan</button>
            </div>
        </div>
    </div>

    <div class="modal" id="doneModal" hidden>
        <div class="modal-box center">
            <div class="success-check"><i class="bi bi-check-lg"></i></div>
            <h3>Pesanan Terkirim!</h3>
            <p class="small">Nomor pesanan</p>
            <div class="done-no" id="doneNo"></div>
            <p class="small">Kasir akan mengonfirmasi pesananmu. Status pesanan dapat dilihat di bagian <b>Pesanan
                    Saya</b>.</p>
            <button type="button" class="btn-main" data-close-modal>Oke</button>
        </div>
    </div>

    <div class="toast-area" id="toastArea"></div>

    <script>
        window.PJ =
            <?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    </script>
    <script src="../assets/js/pelanggan.js?v=1"></script>
</body>

</html>