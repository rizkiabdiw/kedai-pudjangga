<?php

/**
 * Admin: Rating & Ulasan Pelanggan.
 * Menampilkan ringkasan per menu (rata-rata Rasa = C4, Tampilan = C3 pada SAW) dan daftar ulasan.
 * Halaman ini hanya membaca data; ulasan tidak dapat diubah dari sini agar data SAW tetap utuh.
 */
require_once __DIR__ . '/includes/functions.php';
require_login();
$pdo = db();

$valid = fn($d) => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d) && strtotime($d) !== false;
$dari = $valid($_GET['dari'] ?? '') ? $_GET['dari'] : date('Y-m-d', strtotime('-29 days'));
$sampai = $valid($_GET['sampai'] ?? '') ? $_GET['sampai'] : date('Y-m-d');
if ($dari > $sampai) [$dari, $sampai] = [$sampai, $dari];
$menuId = (int)($_GET['menu'] ?? 0);
$bintang = (int)($_GET['bintang'] ?? 0);
if ($bintang < 0 || $bintang > 5) $bintang = 0;

/* ---------- Ringkasan per menu (semua waktu, sama dengan data yang dipakai SAW) ---------- */
$ringkas = $pdo->query('SELECT m.id, m.nama, COALESCE(k.nama, \'-\') AS kategori,
        COUNT(p.id) AS jml, AVG(p.skor_rasa) AS rasa, AVG(p.skor_tampilan) AS tampilan
    FROM menu m LEFT JOIN kategori k ON k.id = m.kategori_id
    LEFT JOIN penilaian p ON p.menu_id = m.id
    GROUP BY m.id, m.nama, k.nama
    ORDER BY jml DESC, m.nama')->fetchAll();
$totalUlasan = array_sum(array_map(fn($r) => (int)$r['jml'], $ringkas));
$st = $pdo->query('SELECT AVG(skor_rasa) rasa, AVG(skor_tampilan) tampilan FROM penilaian')->fetch();
$avgRasa = (float)($st['rasa'] ?? 0);
$avgTampil = (float)($st['tampilan'] ?? 0);

/* ---------- Daftar ulasan (sesuai filter) ---------- */
$where = ['p.created_at BETWEEN ? AND ?'];
$params = [$dari . ' 00:00:00', $sampai . ' 23:59:59'];
if ($menuId > 0) {
    $where[] = 'p.menu_id = ?';
    $params[] = $menuId;
}
if ($bintang > 0) {
    $where[] = 'ROUND((p.skor_rasa + p.skor_tampilan) / 2) = ?';
    $params[] = $bintang;
}
$st = $pdo->prepare('SELECT p.*, m.nama AS menu, t.no_nota, t.nama_pemesan, t.sumber
    FROM penilaian p JOIN menu m ON m.id = p.menu_id LEFT JOIN transaksi t ON t.id = p.transaksi_id
    WHERE ' . implode(' AND ', $where) . ' ORDER BY p.created_at DESC, p.id DESC LIMIT 300');
$st->execute($params);
$ulasan = $st->fetchAll();

function bintang_html(int $n): string
{
    $h = '';
    for ($i = 1; $i <= 5; $i++) $h .= '<i class="bi ' . ($i <= $n ? 'bi-star-fill text-warning' : 'bi-star text-muted') . '"></i>';
    return '<span class="text-nowrap small">' . $h . '</span>';
}

$pageTitle = 'Ulasan Pelanggan';
$activeMenu = 'ulasan';
include __DIR__ . '/includes/layout_top.php';
?>
<div class="page-head">
    <div>
        <h1>Ulasan Pelanggan</h1>
        <p>Rating Rasa &amp; Tampilan (1–5) dan komentar dari pelanggan setelah pesanan selesai. Rata-ratanya dipakai
            sebagai kriteria C3 Tampilan dan C4 Rasa pada SPK SAW.</p>
    </div>
    <a href="spk_saw.php" class="btn btn-soft"><i class="bi bi-graph-up-arrow me-1"></i>Lihat Hasil SAW</a>
</div>

<div class="row g-3 mb-3">
    <div class="col-sm-4">
        <div class="card-pj stat">
            <div class="stat-icon blue"><i class="bi bi-chat-square-heart"></i></div>
            <div><small>Total Ulasan</small>
                <div class="val"><?= $totalUlasan ?></div>
            </div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="card-pj stat">
            <div class="stat-icon green"><i class="bi bi-cup-hot"></i></div>
            <div><small>Rata-rata Rasa (C4)</small>
                <div class="val"><?= number_format($avgRasa, 2, ',', '.') ?> <small class="text-muted">/ 5</small></div>
            </div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="card-pj stat">
            <div class="stat-icon amber"><i class="bi bi-eye"></i></div>
            <div><small>Rata-rata Tampilan (C3)</small>
                <div class="val"><?= number_format($avgTampil, 2, ',', '.') ?> <small class="text-muted">/ 5</small>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card-pj mb-3">
    <div class="card-head">
        <h2>Ringkasan Rating per Menu</h2><small class="text-muted">Semua ulasan yang tersimpan</small>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Menu</th>
                    <th>Kategori</th>
                    <th class="text-center">Jumlah Ulasan</th>
                    <th>Rasa (C4)</th>
                    <th>Tampilan (C3)</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($ringkas as $r): $j = (int)$r['jml']; ?>
                    <tr>
                        <td class="fw-semibold"><?= e($r['nama']) ?></td>
                        <td><?= e($r['kategori']) ?></td>
                        <td class="text-center"><?= $j ?></td>
                        <td><?= $j ? bintang_html((int)round((float)$r['rasa'])) . ' <b>' . number_format((float)$r['rasa'], 2, ',', '.') . '</b>' : '<span class="text-muted small">Belum ada</span>' ?>
                        </td>
                        <td><?= $j ? bintang_html((int)round((float)$r['tampilan'])) . ' <b>' . number_format((float)$r['tampilan'], 2, ',', '.') . '</b>' : '<span class="text-muted small">Belum ada</span>' ?>
                        </td>
                        <td class="text-end"><?php if ($j): ?><a class="btn btn-link btn-sm text-decoration-none fw-bold"
                                    href="?<?= e(http_build_query(['menu' => $r['id'], 'dari' => date('Y-m-d', strtotime('-5 years')), 'sampai' => date('Y-m-d')])) ?>#daftar">Lihat
                                    ulasan</a><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card-pj mb-3" id="daftar">
    <form class="card-body-pj row g-2 align-items-end" method="get" action="#daftar">
        <div class="col-6 col-md-2"><label class="form-label">Dari</label><input type="date" class="form-control"
                name="dari" value="<?= e($dari) ?>"></div>
        <div class="col-6 col-md-2"><label class="form-label">Sampai</label><input type="date" class="form-control"
                name="sampai" value="<?= e($sampai) ?>"></div>
        <div class="col-md-4"><label class="form-label">Menu</label>
            <select class="form-select" name="menu">
                <option value="0">Semua menu</option>
                <?php foreach ($ringkas as $r): ?><option value="<?= (int)$r['id'] ?>"
                        <?= $menuId === (int)$r['id'] ? 'selected' : '' ?>><?= e($r['nama']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2"><label class="form-label">Bintang</label>
            <select class="form-select" name="bintang">
                <option value="0">Semua</option>
                <?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>" <?= $bintang === $i ? 'selected' : '' ?>>
                        <?= $i ?> bintang</option><?php endfor; ?>
            </select>
        </div>
        <div class="col-6 col-md-2"><button class="btn btn-primary w-100">Terapkan</button></div>
    </form>
</div>

<div class="card-pj">
    <div class="card-head">
        <h2>Daftar Ulasan</h2><small class="text-muted"><?= count($ulasan) ?> ulasan · <?= e(tgl_indo($dari, false)) ?>
            – <?= e(tgl_indo($sampai, false)) ?></small>
    </div>
    <?php if (!$ulasan): ?>
        <div class="empty-state"><i class="bi bi-chat-square-text"></i>
            <h3>Belum ada ulasan</h3>Ulasan muncul setelah pelanggan menilai pesanan yang sudah ditandai <b>Selesai</b> di
            halaman Pesanan.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Menu</th>
                        <th>Pelanggan</th>
                        <th>Rasa</th>
                        <th>Tampilan</th>
                        <th>Komentar</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ulasan as $u): ?>
                        <tr>
                            <td class="text-nowrap small"><?= e(tgl_indo($u['created_at'])) ?></td>
                            <td class="fw-semibold"><?= e($u['menu']) ?></td>
                            <td>
                                <?php if ($u['transaksi_id']): ?>
                                    <?= e($u['nama_pemesan'] ?: 'Pelanggan') ?><br>
                                    <small class="text-muted"><?= e($u['no_nota']) ?> ·
                                        <?= $u['sumber'] === 'online' ? 'Toko Online' : 'E-Menu' ?></small>
                                <?php else: ?>
                                    <span class="badge badge-soft-secondary">Data contoh</span>
                                <?php endif; ?>
                            </td>
                            <td><?= bintang_html((int)$u['skor_rasa']) ?> <b><?= (int)$u['skor_rasa'] ?></b></td>
                            <td><?= bintang_html((int)$u['skor_tampilan']) ?> <b><?= (int)$u['skor_tampilan'] ?></b></td>
                            <td class="small" style="max-width:320px">
                                <?= $u['komentar'] !== null && $u['komentar'] !== '' ? e($u['komentar']) : '<span class="text-muted">—</span>' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php include __DIR__ . '/includes/layout_bottom.php';
