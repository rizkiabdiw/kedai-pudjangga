<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$pdo = db();

$orders = $pdo->query("SELECT t.*, p.nama pelanggan, m.nomor meja FROM transaksi t
    LEFT JOIN pelanggan p ON p.id=t.pelanggan_id LEFT JOIN meja m ON m.id=t.meja_id
        WHERE t.status IN ('menunggu','disimpan')
       OR (t.status = 'lunas' AND t.sumber IN ('emenu','online') AND t.selesai_at IS NULL AND t.created_at >= NOW() - INTERVAL 3 DAY)
    ORDER BY t.created_at ASC")->fetchAll();
$details = [];
if ($orders) {
    $ids = array_column($orders, 'id');
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT * FROM transaksi_detail WHERE transaksi_id IN ($ph) ORDER BY id");
    $st->execute($ids);
    foreach ($st->fetchAll() as $d) $details[$d['transaksi_id']][] = $d;
}
$masuk = array_values(array_filter($orders, fn($o) => $o['status'] === 'menunggu'));
$simpan = array_values(array_filter($orders, fn($o) => $o['status'] === 'disimpan'));
$siap = array_values(array_filter($orders, fn($o) => $o['status'] === 'lunas'));
function order_card(array $o, array $items): string
{
    ob_start(); ?>
    <div class="col-md-6 col-xxl-4">
        <div class="card-pj h-100 d-flex flex-column">
            <div class="card-head">
                <div>
                    <h3><?= e($o['no_nota']) ?></h3>
                    <small class="text-muted"><i class="bi bi-clock me-1"></i><?= e(tgl_indo($o['created_at'])) ?></small>
                </div>
                <div class="text-end">
                    <?php if ($o['sumber'] === 'online'): ?><span class="badge badge-soft-info"><i
                                class="bi bi-bag-heart me-1"></i>Toko
                            Online</span><?php elseif ($o['sumber'] === 'emenu'): ?><span class="badge badge-soft-info"><i
                                class="bi bi-qr-code me-1"></i>E-Menu</span><?php else: ?><span
                            class="badge badge-soft-secondary">Kasir</span><?php endif; ?>
                    <div class="small mt-1 fw-semibold">
                        <?= e(tipe_label($o['tipe'])) ?><?= $o['meja'] ? ' · Meja ' . e($o['meja']) : '' ?></div>
                </div>
            </div>
            <div class="card-body-pj flex-grow-1">
                <div class="mb-2"><i
                        class="bi bi-person me-1 text-muted"></i><b><?= e($o['pelanggan'] ?: ($o['nama_pemesan'] ?: 'Umum')) ?></b>
                    <?php if (!empty($o['telepon_pemesan'])): ?><span class="small text-muted ms-1"><i
                                class="bi bi-telephone"></i> <?= e($o['telepon_pemesan']) ?></span><?php endif; ?></div>
                <?php if ($o['sumber'] === 'online' && $o['metode_bayar']): ?>
                    <div class="mb-2 p-2 rounded border d-flex align-items-center gap-2 flex-wrap">
                        <span
                            class="badge <?= $o['metode_bayar'] === 'qris' ? 'badge-soft-success' : 'badge-soft-secondary' ?>"><?= e(metode_label($o['metode_bayar'])) ?></span>
                        <?php if (!empty($o['bukti_bayar'])): ?>
                            <a href="assets/uploads/<?= e($o['bukti_bayar']) ?>" target="_blank"
                                class="d-flex align-items-center gap-2 text-decoration-none small">
                                <img src="assets/uploads/<?= e($o['bukti_bayar']) ?>" alt="Bukti QRIS"
                                    style="width:44px;height:44px;object-fit:cover;border-radius:8px;border:1px solid var(--pj-border)">Lihat
                                bukti QRIS
                            </a>
                        <?php elseif ($o['metode_bayar'] === 'tunai'): ?><span class="small text-muted">Bayar tunai di
                                kasir</span><?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php foreach ($items as $it): ?>
                    <div class="d-flex justify-content-between small py-1 border-bottom border-light-subtle">
                        <span><?= (int)$it['qty'] ?>× <?= e($it['nama_menu']) ?><?php if ($it['catatan']): ?><br><em
                                class="text-muted">“<?= e($it['catatan']) ?>”</em><?php endif; ?></span>
                        <span><?= rupiah($it['subtotal']) ?></span>
                    </div>
                <?php endforeach; ?>
                <?php if ($o['catatan']): ?><div class="small mt-2 p-2 rounded bg-light"><i
                            class="bi bi-sticky me-1"></i><?= e($o['catatan']) ?></div><?php endif; ?>
                <div class="d-flex justify-content-between mt-2 fw-bold"><span>Total</span><span
                        class="text-primary"><?= rupiah($o['total']) ?></span></div>
            </div>
            <div class="p-3 pt-0 d-flex gap-2 flex-wrap">
                <?php if ($o['status'] === 'menunggu'): ?>
                    <button class="btn btn-outline-danger btn-sm" data-act="reject_order" data-id="<?= (int)$o['id'] ?>"><i
                            class="bi bi-x-lg me-1"></i>Tolak</button>
                    <button class="btn btn-soft btn-sm" data-act="accept_order" data-id="<?= (int)$o['id'] ?>"><i
                            class="bi bi-check-lg me-1"></i>Terima</button>
                    <a class="btn btn-primary btn-sm ms-auto" href="kasir.php?order=<?= (int)$o['id'] ?>"><i
                            class="bi bi-wallet2 me-1"></i>Proses &amp; Bayar</a>
                <?php elseif ($o['status'] === 'lunas'): ?>
                    <span class="badge badge-soft-success align-self-center"><i class="bi bi-check2-circle me-1"></i>Lunas ·
                        <?= e(metode_label($o['metode_bayar'])) ?></span>
                    <a class="btn btn-soft btn-sm" target="_blank" href="nota.php?id=<?= (int)$o['id'] ?>&print=1"><i
                            class="bi bi-printer me-1"></i>Cetak</a>
                    <button class="btn btn-primary btn-sm ms-auto" data-act="finish_order" data-id="<?= (int)$o['id'] ?>"><i
                            class="bi bi-bag-check me-1"></i>Tandai Selesai</button>
                <?php elseif ($o['status'] === 'lunas'): ?>
                    <span class="badge badge-soft-success align-self-center"><i class="bi bi-check2-circle me-1"></i>Lunas ·
                        <?= e(metode_label($o['metode_bayar'])) ?></span>
                    <a class="btn btn-soft btn-sm" target="_blank" href="nota.php?id=<?= (int)$o['id'] ?>&print=1"><i
                            class="bi bi-printer me-1"></i>Cetak</a>
                    <button class="btn btn-primary btn-sm ms-auto" data-act="finish_order" data-id="<?= (int)$o['id'] ?>"><i
                            class="bi bi-bag-check me-1"></i>Tandai Selesai</button>
                <?php else: ?>
                    <button class="btn btn-outline-danger btn-sm" data-act="delete_order" data-id="<?= (int)$o['id'] ?>"><i
                            class="bi bi-trash"></i></button>
                    <a class="btn btn-soft btn-sm" target="_blank" href="nota.php?id=<?= (int)$o['id'] ?>&print=1"><i
                            class="bi bi-printer me-1"></i>Cetak</a>
                    <a class="btn btn-primary btn-sm ms-auto" href="kasir.php?order=<?= (int)$o['id'] ?>"><i
                            class="bi bi-pencil-square me-1"></i>Ubah / Bayar</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php return ob_get_clean();
}

$pageTitle = 'Pesanan';
$activeMenu = 'pesanan';
include __DIR__ . '/includes/layout_top.php';
?>
<div class="page-head">
    <div>
        <h1>Pesanan</h1>
        <p>Pesanan masuk dari E-Menu QR Code dan pesanan tersimpan (open bill).</p>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabSiap">Siap Diserahkan
                <span class="badge bg-success ms-1"><?= count($siap) ?></span></button></li>
    </div>
    <a href="kasir.php" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Pesanan Baru</a>
</div>

<ul class="nav nav-pills mb-3 gap-2" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tabMasuk">Pesanan Masuk
            <span class="badge bg-danger ms-1"><?= count($masuk) ?></span></button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabSimpan">Pesanan Tersimpan
            <span class="badge bg-secondary ms-1"><?= count($simpan) ?></span></button></li>
</ul>
<div class="tab-content">
    <div class="tab-pane fade show active" id="tabMasuk">
        <?php if (!$masuk): ?>
            <div class="card-pj empty-state"><i class="bi bi-inbox"></i>
                <h3>Belum ada pesanan masuk</h3>Pesanan dari pelanggan yang memindai QR Code meja akan muncul di sini secara
                otomatis.
            </div>
        <?php else: ?>
            <div class="row g-3"><?php foreach ($masuk as $o) echo order_card($o, $details[$o['id']] ?? []); ?></div>
        <?php endif; ?>
    </div>
    <div class="tab-pane fade" id="tabSimpan">
        <?php if (!$simpan): ?>
            <div class="card-pj empty-state"><i class="bi bi-receipt"></i>
                <h3>Tidak ada pesanan tersimpan</h3>Gunakan tombol <b>Simpan</b> di halaman kasir untuk menyimpan pesanan
                yang belum dibayar.
            </div>
        <?php else: ?>
            <div class="row g-3"><?php foreach ($simpan as $o) echo order_card($o, $details[$o['id']] ?? []); ?></div>
        <?php endif; ?>
    </div>
    <div class="tab-pane fade" id="tabSiap">
        <div class="alert alert-light border small mb-3">Pesanan yang <b>sudah dibayar</b>. Klik <b>Tandai Selesai</b>
            setelah pesanan diterima pelanggan.</div>
        <?php if (!$siap): ?>
            <div class="card-pj empty-state"><i class="bi bi-bag-check"></i>
                <h3>Tidak ada pesanan yang menunggu diserahkan</h3>
            </div>
        <?php else: ?>
            <div class="row g-3"><?php foreach ($siap as $o) echo order_card($o, $details[$o['id']] ?? []); ?></div>
        <?php endif; ?>
    </div>
</div>
</div>
<?php
$inlineScript = <<<'JS'
<script>
document.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-act]');
    if (!b) return;
    const act = b.dataset.act, id = Number(b.dataset.id);
    const payload = { id };
       if (act === 'reject_order') {
        const r = prompt('Alasan menolak pesanan:', 'Menu sedang habis');
        if (r === null) return;
        payload.alasan = r;
    } else if (act === 'finish_order') {
        if (!confirm('Tandai pesanan ini sudah selesai dan diterima pelanggan?')) return;
    } else if (act === 'delete_order') {
        if (!confirm('Pesanan yang dihapus tidak dapat dikembalikan lagi. Hapus pesanan ini?')) return;
    }
    b.disabled = true;
    try {
        const res = await PJ.api(act, payload);
        PJ.toast(res.message);
        setTimeout(() => location.reload(), 600);
    } catch (err) { PJ.toast(err.message, 'danger'); b.disabled = false; }
});
document.addEventListener('pj:neworder', () => setTimeout(() => location.reload(), 1500));
</script>
JS;
include __DIR__ . '/includes/layout_bottom.php';
