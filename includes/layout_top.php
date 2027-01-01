<?php

/**
 * Header + sidebar halaman admin/kasir.
 * Variabel yang dapat diset sebelum include: $pageTitle, $activeMenu, $bodyClass
 */
$pageTitle = $pageTitle ?? 'Dashboard';
$activeMenu = $activeMenu ?? '';
$bodyClass = $bodyClass ?? '';
$u = current_user();
$set = setting();
$shiftNow = active_shift();
$pendingCount = pending_order_count();

$menuItems = [
    ['__label', '', '', 'Menu Utama', false],
    ['dashboard', 'dashboard.php', 'bi-grid', 'Dashboard', false],
    ['__label', '', '', 'Transaksi', false],
    ['kasir', 'kasir.php', 'bi-receipt', 'Kasir', false],
    ['pesanan', 'pesanan.php', 'bi-box-seam', 'Pesanan', false],
    ['riwayat', 'riwayat.php', 'bi-clock-history', 'Riwayat Penjualan', false],
    ['__label', '', '', 'SPK Metode SAW', false],
    ['penilaian', 'penilaian_menu.php', 'bi-pencil-square', 'Penilaian Menu', true],
    ['ulasan', 'ulasan.php', 'bi-chat-square-heart', 'Ulasan Pelanggan', false],
    ['saw', 'spk_saw.php', 'bi-graph-up-arrow', 'Perhitungan & Ranking', false],
    ['__label', '', '', 'Pengaturan', false],
    ['data', 'perbarui_data.php', 'bi-sliders', 'Perbarui Data', true],
    ['akun', 'akun.php', 'bi-person-circle', 'Akun', false],
];
$flashes = take_flash();
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> · <?= e($set['nama_outlet'] ?? APP_NAME) ?></title>
    <link rel="icon" type="image/svg+xml" href="assets/img/logo.svg">
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Source+Serif+4:wght@600;700&display=swap"
        rel="stylesheet">
    <link href="assets/vendor/fonts/plus-jakarta-sans.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=2" rel="stylesheet">
</head>

<body class="<?= e($bodyClass) ?>">
    <div class="app">
        <aside class="sidebar" id="sidebar">
            <a href="dashboard.php" class="brand">
                <span class="brand-logo"><img src="assets/img/logo.svg" alt="Logo"></span>
                <span class="brand-text"><?= e($set['nama_outlet'] ?? APP_NAME) ?><small>Admin Panel</small></span>
            </a>
            <nav class="side-nav">
                <?php foreach ($menuItems as [$key, $href, $icon, $label, $adminOnly]): ?>
                    <?php if ($key === '__label'): ?>
                        <div class="side-label"><?= e($label) ?></div>
                    <?php continue;
                    endif; ?>
                    <?php if ($adminOnly && !is_admin()) continue; ?>
                    <a href="<?= e($href) ?>" class="side-link <?= $activeMenu === $key ? 'active' : '' ?>">
                        <i class="bi <?= e($icon) ?>"></i><span><?= e($label) ?></span>
                        <?php if ($key === 'pesanan' && $pendingCount > 0): ?>
                            <span class="badge rounded-pill bg-danger ms-auto" id="sidePendingBadge"><?= $pendingCount ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <div class="side-foot">
                <a href="toko/" class="side-link" target="_blank" rel="noopener"><i class="bi bi-shop"></i><span>Lihat
                        Halaman Pelanggan</span></a>
                <a href="logout.php" class="side-link side-logout"><i
                        class="bi bi-box-arrow-left"></i><span>Logout</span></a>
            </div>
        </aside>
        <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

        <div class="main">
            <header class="topbar">
                <button class="btn btn-icon d-lg-none" id="sidebarToggle" aria-label="Menu"><i
                        class="bi bi-list"></i></button>
                <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
                <div class="ms-auto d-flex align-items-center gap-2">
                    <a href="pesanan.php" class="btn btn-icon position-relative" title="Pesanan masuk">
                        <i class="bi bi-bell"></i>
                        <span class="notif-badge <?= $pendingCount ? '' : 'd-none' ?>"
                            id="topPendingBadge"><?= $pendingCount ?></span>
                    </a>
                    <div class="dropdown">
                        <button class="user-chip dropdown-toggle" data-bs-toggle="dropdown">
                            <span class="avatar"><?= e(strtoupper(mb_substr($u['nama'], 0, 1))) ?></span>
                            <span class="d-none d-sm-block text-start lh-sm">
                                <b><?= e($u['nama']) ?></b><br><small
                                    class="text-muted text-capitalize"><?= e($u['role']) ?></small>
                            </span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                            <li><a class="dropdown-item" href="akun.php"><i class="bi bi-person me-2"></i>Akun Saya</a>
                            </li>
                            <li>
                                <hr class="dropdown-divider">
                            </li>
                            <li><a class="dropdown-item text-danger" href="logout.php"><i
                                        class="bi bi-box-arrow-left me-2"></i>Keluar</a></li>
                        </ul>
                    </div>
                </div>
            </header>
            <main class="content">
                <?php foreach ($flashes as $f): ?>
                    <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show" role="alert">
                        <?= e($f['msg']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endforeach; ?>