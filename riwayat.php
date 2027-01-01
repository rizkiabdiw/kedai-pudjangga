<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$pdo = db();

$valid = fn($d) => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d) && strtotime($d) !== false;
$dari = $valid($_GET['dari'] ?? '') ? $_GET['dari'] : date('Y-m-d', strtotime('-6 days'));
$sampai = $valid($_GET['sampai'] ?? '') ? $_GET['sampai'] : date('Y-m-d');
if ($dari > $sampai) [$dari, $sampai] = [$sampai, $dari];
$q = trim((string)($_GET['q'] ?? ''));
$status = in_array($_GET['status'] ?? '', ['lunas', 'batal', 'semua'], true) ? $_GET['status'] : 'lunas';

$where = ['COALESCE(t.paid_at, t.updated_at, t.created_at) BETWEEN ? AND ?'];
$params = [$dari . ' 00:00:00', $sampai . ' 23:59:59'];
if ($status === 'semua') $where[] = "t.status IN ('lunas','batal')";
else { $where[] = 't.status = ?'; $params[] = $status; }
if ($q !== '') {
    $where[] = '(t.no_nota LIKE ? OR p.nama LIKE ? OR t.nama_pemesan LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
$sql = 'SELECT t.*, p.nama pelanggan, u.nama kasir, m.nomor meja, COALESCE(t.paid_at, t.updated_at, t.created_at) waktu
    FROM transaksi t LEFT JOIN pelanggan p ON p.id=t.pelanggan_id LEFT JOIN users u ON u.id=t.user_id LEFT JOIN meja m ON m.id=t.meja_id
    WHERE ' . implode(' AND ', $where) . ' ORDER BY waktu DESC';
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

// Export CSV
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="riwayat-penjualan_' . $dari . '_' . $sampai . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['No Nota', 'Waktu', 'Pelanggan', 'Tipe', 'Metode', 'Subtotal', 'Diskon', 'Pajak', 'Total', 'Status', 'Kasir'], ';');
    foreach ($rows as $r) {
        fputcsv($out, [$r['no_nota'], $r['waktu'], $r['pelanggan'] ?: ($r['nama_pemesan'] ?: 'Umum'), tipe_label($r['tipe']), metode_label($r['metode_bayar']),
            (float)$r['subtotal'], (float)$r['diskon'], (float)$r['pajak'], (float)$r['total'], $r['status'], $r['kasir']], ';');
    }
    fclose($out);
    exit;
}

$grouped = [];
$totalLunas = 0;
$jmlLunas = 0;
foreach ($rows as $r) {
    $grouped[substr($r['waktu'], 0, 10)][] = $r;
    if ($r['status'] === 'lunas') { $totalLunas += (float)$r['total']; $jmlLunas++; }
}

$pageTitle = 'Riwayat Penjualan';
$activeMenu = 'riwayat';
include __DIR__ . '/includes/layout_top.php';
?>
<div class="page-head">
    <div><h1>Riwayat Penjualan</h1><p>Daftar transaksi berdasarkan periode yang dipilih.</p></div>
    <a class="btn btn-soft" href="?<?= e(http_build_query(['dari' => $dari, 'sampai' => $sampai, 'q' => $q, 'status' => $status, 'export' => 'csv'])) ?>"><i class="bi bi-filetype-csv me-1"></i>Ekspor CSV</a>
</div>

<div class="card-pj mb-3">
    <form class="card-body-pj row g-2 align-items-end" method="get">
        <div class="col-6 col-md-2"><label class="form-label">Dari</label><input type="date" class="form-control" name="dari" value="<?= e($dari) ?>"></div>
        <div class="col-6 col-md-2"><label class="form-label">Sampai</label><input type="date" class="form-control" name="sampai" value="<?= e($sampai) ?>"></div>
        <div class="col-6 col-md-2"><label class="form-label">Status</label>
            <select class="form-select" name="status">
                <option value="lunas" <?= $status === 'lunas' ? 'selected' : '' ?>>Lunas</option>
                <option value="batal" <?= $status === 'batal' ? 'selected' : '' ?>>Batal</option>
                <option value="semua" <?= $status === 'semua' ? 'selected' : '' ?>>Semua</option>
            </select></div>
        <div class="col-6 col-md-4"><label class="form-label">Cari</label>
            <div class="search-box"><i class="bi bi-search"></i><input type="search" class="form-control" name="q" value="<?= e($q) ?>" placeholder="No. nota / nama pelanggan"></div></div>
        <div class="col-md-2"><button class="btn btn-primary w-100">Terapkan</button></div>
    </form>
</div>

<div class="row g-3 mb-3">
    <div class="col-sm-6"><div class="card-pj stat"><div class="stat-icon green"><i class="bi bi-cash-stack"></i></div><div><small>Total Penjualan Lunas</small><div class="val"><?= rupiah($totalLunas) ?></div></div></div></div>
    <div class="col-sm-6"><div class="card-pj stat"><div class="stat-icon blue"><i class="bi bi-receipt"></i></div><div><small>Jumlah Transaksi Lunas</small><div class="val"><?= $jmlLunas ?></div></div></div></div>
</div>

<div class="card-pj">
    <div class="card-head"><h2><?= e(tgl_indo($dari, false)) ?> – <?= e(tgl_indo($sampai, false)) ?></h2></div>
    <?php if (!$rows): ?>
        <div class="empty-state"><i class="bi bi-bar-chart-line"></i><h3>Riwayat Penjualan Belum Tersedia</h3>Silakan atur periode atau kata kunci lain untuk menampilkan riwayat penjualan.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Nomor Pesanan</th><th>Pelanggan</th><th>Tipe</th><th>Metode</th><th class="text-end">Total</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($grouped as $tgl => $list):
                    $sub = array_sum(array_map(fn($r) => $r['status'] === 'lunas' ? (float)$r['total'] : 0, $list)); ?>
                    <tr class="table-light"><td colspan="4" class="fw-bold"><?= e(hari_indo($tgl)) ?></td><td class="text-end fw-bold"><?= rupiah($sub) ?></td><td></td></tr>
                    <?php foreach ($list as $r): ?>
                        <tr>
                            <td><b><?= e($r['no_nota']) ?></b><br><small class="text-muted"><?= e(date('H:i:s', strtotime($r['waktu']))) ?></small></td>
                            <td><?= e($r['pelanggan'] ?: ($r['nama_pemesan'] ?: 'Umum')) ?><?= $r['sumber'] === 'emenu' ? ' <span class="badge badge-soft-info">E-Menu</span>' : ($r['sumber'] === 'online' ? ' <span class="badge badge-soft-info">Online</span>' : '') ?></td>
                            <td><?= e(tipe_label($r['tipe'])) ?><?= $r['meja'] ? '<br><small class="text-muted">Meja ' . e($r['meja']) . '</small>' : '' ?></td>
                            <td><?= $r['status'] === 'batal' ? '<span class="badge badge-soft-danger">Batal</span>' : '<span class="badge badge-soft-success">' . e(metode_label($r['metode_bayar'])) . '</span>' ?></td>
                            <td class="text-end fw-semibold <?= $r['status'] === 'batal' ? 'text-decoration-line-through text-muted' : '' ?>"><?= rupiah($r['total']) ?></td>
                            <td class="text-end"><button class="btn btn-link btn-sm text-decoration-none fw-bold" data-detail="<?= (int)$r['id'] ?>">Detail</button></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="modal fade" id="detailModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title fw-bold">Detail Transaksi</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="detailBody"></div>
            <div class="modal-footer flex-column align-items-stretch gap-2">
                <a href="#" target="_blank" class="btn btn-primary" id="detailPrint"><i class="bi bi-printer me-1"></i>Cetak Struk</a>
                <?php if (is_admin()): ?><button class="btn btn-outline-danger" id="detailVoid"><i class="bi bi-x-octagon me-1"></i>Batalkan Transaksi</button><?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php
$inlineScript = <<<'JS'
<script>
document.addEventListener('DOMContentLoaded', () => {
    const m = new bootstrap.Modal(document.getElementById('detailModal'));
    let currentId = 0;
    document.querySelectorAll('[data-detail]').forEach(b => b.addEventListener('click', async () => {
        currentId = Number(b.dataset.detail);
        document.getElementById('detailBody').innerHTML = '<div class="text-center py-5"><div class="spinner-border text-success"></div></div>';
        m.show();
        try {
            const { order: o } = await PJ.api('get_order', { id: currentId });
            const rows = o.items.map(i => `<div class="d-flex justify-content-between"><span>${i.qty}× ${PJ.esc(i.nama_menu)}</span><span>${PJ.rupiah(Number(i.harga) * i.qty)}</span></div>`
                + (Number(i.diskon) > 0 ? `<div class="d-flex justify-content-between small text-danger ps-3"><span>Diskon</span><span>- ${PJ.rupiah(i.diskon)}</span></div>` : '')
                + (i.catatan ? `<div class="small text-muted ps-3">Catatan: ${PJ.esc(i.catatan)}</div>` : '')).join('');
            document.getElementById('detailBody').innerHTML = `
                <div class="small">
                <div class="d-flex justify-content-between"><span class="text-muted">Nomor Nota</span><b>${PJ.esc(o.no_nota)}</b></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Tanggal</span><span>${PJ.esc(o.tanggal_label)}</span></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Tipe</span><span>${PJ.esc(o.tipe_label)}${o.meja ? ' · Meja ' + PJ.esc(o.meja) : ''}</span></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Pelanggan</span><span>${PJ.esc(o.pelanggan || o.nama_pemesan || 'Umum')}</span></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Kasir</span><span>${PJ.esc(o.kasir || '-')}</span></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Status</span><span class="badge ${o.status === 'lunas' ? 'badge-soft-success' : 'badge-soft-danger'} text-uppercase">${PJ.esc(o.status)}</span></div>
                ${o.alasan_batal ? `<div class="alert alert-danger py-1 px-2 mt-2 mb-0">Alasan batal: ${PJ.esc(o.alasan_batal)}</div>` : ''}
                <hr>${rows}<hr>
                <div class="d-flex justify-content-between"><span>Subtotal</span><span>${PJ.rupiah(o.subtotal)}</span></div>
                <div class="d-flex justify-content-between text-danger"><span>Diskon</span><span>- ${PJ.rupiah(o.diskon)}</span></div>
                <div class="d-flex justify-content-between"><span>Pajak (${Number(o.pajak_persen)}%)</span><span>${PJ.rupiah(o.pajak)}</span></div>
                <div class="d-flex justify-content-between fw-bold fs-6"><span>Total</span><span>${PJ.rupiah(o.total)}</span></div>
                ${o.metode_bayar ? `<div class="d-flex justify-content-between"><span>${PJ.esc(o.metode_label)}</span><span>${PJ.rupiah(o.bayar)}</span></div>
                <div class="d-flex justify-content-between"><span>Kembali</span><span>${PJ.rupiah(o.kembali)}</span></div>` : ''}
                </div>`;
            document.getElementById('detailPrint').href = 'nota.php?id=' + o.id + '&print=1';
            const v = document.getElementById('detailVoid');
            if (v) v.classList.toggle('d-none', o.status !== 'lunas');
        } catch (e) { document.getElementById('detailBody').innerHTML = `<div class="alert alert-danger">${PJ.esc(e.message)}</div>`; }
    }));
    document.getElementById('detailVoid')?.addEventListener('click', async () => {
        const alasan = prompt('Alasan pembatalan transaksi:');
        if (!alasan) return;
        try { const r = await PJ.api('void_order', { id: currentId, alasan }); PJ.toast(r.message); setTimeout(() => location.reload(), 700); }
        catch (e) { PJ.toast(e.message, 'danger'); }
    });
});
</script>
JS;
include __DIR__ . '/includes/layout_bottom.php';
