<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/saw.php';
require_login();
$pdo = db();

$today = date('Y-m-d');
$st = $pdo->prepare("SELECT COUNT(*) jml, COALESCE(SUM(total),0) omzet FROM transaksi WHERE status='lunas' AND DATE(paid_at)=?");
$st->execute([$today]);
$hariIni = $st->fetch();
$rata = $hariIni['jml'] > 0 ? $hariIni['omzet'] / $hariIni['jml'] : 0;
$menunggu = pending_order_count();
$openBill = (int)$pdo->query("SELECT COUNT(*) FROM transaksi WHERE status='disimpan'")->fetchColumn();

// Grafik 7 hari
$labels = [];
$values = [];
$st = $pdo->prepare("SELECT DATE(paid_at) tgl, SUM(total) total FROM transaksi WHERE status='lunas' AND paid_at >= ? GROUP BY DATE(paid_at)");
$st->execute([date('Y-m-d 00:00:00', strtotime('-6 days'))]);
$map = [];
foreach ($st->fetchAll() as $r) $map[$r['tgl']] = (float)$r['total'];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $labels[] = date('d/m', strtotime($d));
    $values[] = $map[$d] ?? 0;
}

$terlaris = $pdo->query("SELECT d.nama_menu, SUM(d.qty) qty, SUM(d.subtotal) total FROM transaksi_detail d
    JOIN transaksi t ON t.id=d.transaksi_id WHERE t.status='lunas' GROUP BY d.nama_menu ORDER BY qty DESC LIMIT 5")->fetchAll();

$saw = saw_hitung($pdo);
$topSaw = array_slice($saw['alternatif'], 0, 3);

$terbaru = $pdo->query("SELECT t.*, p.nama pelanggan FROM transaksi t LEFT JOIN pelanggan p ON p.id=t.pelanggan_id
    WHERE t.status='lunas' ORDER BY t.paid_at DESC LIMIT 6")->fetchAll();

$pageTitle = 'Dashboard';
$activeMenu = 'dashboard';
include __DIR__ . '/includes/layout_top.php';
?>
<div class="page-head">
    <div>
        <h1>Halo, <?= e(current_user()['nama']) ?> 👋</h1>
        <p><?= e(hari_indo($today)) ?> · Ringkasan aktivitas <?= e(setting()['nama_outlet']) ?></p>
    </div>
    <a href="kasir.php" class="btn btn-primary"><i class="bi bi-calculator me-1"></i>Buka Kasir</a>
</div>



<div class="row g-3 mb-3">
    <div class="col-sm-6 col-xl-3">
        <div class="card-pj stat">
            <div class="stat-icon green"><i class="bi bi-cash-stack"></i></div>
            <div><small>Penjualan Hari Ini</small>
                <div class="val"><?= rupiah($hariIni['omzet']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card-pj stat">
            <div class="stat-icon blue"><i class="bi bi-receipt"></i></div>
            <div><small>Transaksi Hari Ini</small>
                <div class="val"><?= (int)$hariIni['jml'] ?></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card-pj stat">
            <div class="stat-icon amber"><i class="bi bi-graph-up-arrow"></i></div>
            <div><small>Rata-rata / Transaksi</small>
                <div class="val"><?= rupiah($rata) ?></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3"><a href="pesanan.php" class="text-decoration-none text-reset">
            <div class="card-pj stat">
                <div class="stat-icon red"><i class="bi bi-bell"></i></div>
                <div><small>Pesanan E-Menu / Open Bill</small>
                    <div class="val"><?= $menunggu ?> <span class="text-muted fs-6">/ <?= $openBill ?></span></div>
                </div>
            </div>
        </a></div>
</div>

<div class="row g-3">
    <div class="col-xl-8">
        <div class="card-pj h-100">
            <div class="card-head">
                <h2>Penjualan 7 Hari Terakhir</h2>
            </div>
            <div class="card-body-pj"><canvas id="chartSales" height="110"></canvas></div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card-pj h-100">
            <div class="card-head">
                <h2>Rekomendasi SAW Teratas</h2><a href="spk_saw.php" class="small">Detail</a>
            </div>
            <div class="card-body-pj">
                <?php if (!$topSaw): ?>
                    <div class="empty-state py-3"><i class="bi bi-bar-chart-steps"></i>Belum ada data menu.</div>
                <?php endif; ?>
                <?php foreach ($topSaw as $a): ?>
                    <div class="d-flex align-items-center gap-2 mb-3">
                        <span class="rank-badge r<?= (int)$a['rank'] ?>"><?= (int)$a['rank'] ?></span>
                        <div class="flex-grow-1">
                            <div class="fw-semibold"><?= e($a['nama']) ?></div>
                            <div class="score-bar mt-1"><span style="width:<?= round($a['v'] * 100, 1) ?>%"></span></div>
                        </div>
                        <b class="small"><?= number_format($a['v'], 4) ?></b>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="card-pj h-100">
            <div class="card-head">
                <h2>Menu Terlaris</h2>
            </div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Menu</th>
                            <th class="text-center">Terjual</th>
                            <th class="text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$terlaris): ?><tr>
                                <td colspan="3" class="text-center text-muted py-4">Belum ada penjualan.</td>
                            </tr><?php endif; ?>
                        <?php foreach ($terlaris as $t): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($t['nama_menu']) ?></td>
                                <td class="text-center"><?= (int)$t['qty'] ?></td>
                                <td class="text-end"><?= rupiah($t['total']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-7">
        <div class="card-pj h-100">
            <div class="card-head">
                <h2>Transaksi Terakhir</h2><a href="riwayat.php" class="small">Lihat semua</a>
            </div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>No. Nota</th>
                            <th>Pelanggan</th>
                            <th>Metode</th>
                            <th class="text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$terbaru): ?><tr>
                                <td colspan="4" class="text-center text-muted py-4">Belum ada transaksi.</td>
                            </tr><?php endif; ?>
                        <?php foreach ($terbaru as $t): ?>
                            <tr>
                                <td><b><?= e($t['no_nota']) ?></b><br><small
                                        class="text-muted"><?= e(tgl_indo($t['paid_at'])) ?></small></td>
                                <td><?= e($t['pelanggan'] ?: ($t['nama_pemesan'] ?: 'Umum')) ?></td>
                                <td><span class="badge badge-soft-info"><?= e(metode_label($t['metode_bayar'])) ?></span>
                                </td>
                                <td class="text-end fw-bold"><?= rupiah($t['total']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php
$extraScripts = ['assets/vendor/chartjs/chart.umd.min.js'];
$inlineScript = '<script>
document.addEventListener("DOMContentLoaded", function () {
  if (typeof Chart === "undefined") return;
  new Chart(document.getElementById("chartSales"), {
    type: "bar",
    data: { labels: ' . json_encode($labels) . ', datasets: [{ label: "Penjualan", data: ' . json_encode($values) . ', backgroundColor: "#1a86bf", borderRadius: 8, maxBarThickness: 42 }] },
    options: { plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => PJ.rupiah(c.parsed.y) } } },
      scales: { y: { beginAtZero: true, ticks: { callback: v => "Rp " + Number(v).toLocaleString("id-ID") }, grid: { color: "#e8f2f9" } }, x: { grid: { display: false } } } }
  });
});
</script>';
include __DIR__ . '/includes/layout_bottom.php';
