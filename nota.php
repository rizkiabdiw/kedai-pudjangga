<?php
/**
 * Cetak struk / nota transaksi sesuai pengaturan Layout Cetak Nota.
 */
require_once __DIR__ . '/includes/functions.php';
require_login();
$pdo = db();
$set = setting();

$st = $pdo->prepare('SELECT t.*, p.nama pelanggan, m.nomor meja, u.nama kasir FROM transaksi t
    LEFT JOIN pelanggan p ON p.id=t.pelanggan_id LEFT JOIN meja m ON m.id=t.meja_id LEFT JOIN users u ON u.id=t.user_id WHERE t.id=?');
$st->execute([(int)($_GET['id'] ?? 0)]);
$t = $st->fetch();
if (!$t) {
    http_response_code(404);
    exit('Transaksi tidak ditemukan.');
}
$d = $pdo->prepare('SELECT * FROM transaksi_detail WHERE transaksi_id=? ORDER BY id');
$d->execute([$t['id']]);
$items = $d->fetchAll();
$w = $set['ukuran_kertas'] === '80' ? 80 : 58;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Nota <?= e($t['no_nota']) ?></title>
    <style>
        @page { size: <?= $w ?>mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e8f2f9; font-family: 'Courier New', monospace; color: #111; }
        .paper { width: <?= $w ?>mm; margin: 16px auto; background: #fff; padding: 4mm 3mm; font-size: <?= $w === 80 ? '12px' : '11px' ?>; box-shadow: 0 2px 12px rgba(0,0,0,.1); }
        .c { text-align: center; }
        .b { font-weight: bold; }
        .r { display: flex; justify-content: space-between; gap: 6px; }
        .muted { color: #444; font-size: .92em; }
        hr { border: 0; border-top: 1px dashed #555; margin: 5px 0; }
        .stamp { border: 2px solid #b42318; color: #b42318; font-weight: bold; text-align: center; padding: 2px; margin: 4px 0; letter-spacing: 2px; }
        .tools { text-align: center; margin: 10px; font-family: sans-serif; }
        .tools button { padding: 8px 18px; border: 0; border-radius: 8px; background: #1a86bf; color: #fff; font-weight: bold; cursor: pointer; }
        @media print { body { background: #fff; } .paper { margin: 0; box-shadow: none; } .tools { display: none; } }
    </style>
</head>
<body>
<div class="tools"><button onclick="window.print()">Cetak</button> <button style="background:#5f7a8c" onclick="window.close()">Tutup</button></div>
<div class="paper">
    <div class="c b" style="font-size:1.25em"><?= e($set['nama_outlet']) ?></div>
    <?php if ((int)$set['tampil_alamat'] && $set['alamat']): ?><div class="c muted"><?= e($set['alamat']) ?></div><?php endif; ?>
    <?php if ((int)$set['tampil_telepon'] && $set['telepon']): ?><div class="c muted">Telp. <?= e($set['telepon']) ?></div><?php endif; ?>
    <?php if ($set['nota_header']): ?><div class="c" style="margin-top:3px"><?= e($set['nota_header']) ?></div><?php endif; ?>
    <hr>
    <div class="r"><span>No</span><span><?= e($t['no_nota']) ?></span></div>
    <div class="r"><span>Tanggal</span><span><?= e(date('d/m/Y H:i', strtotime($t['paid_at'] ?: $t['created_at']))) ?></span></div>
    <div class="r"><span>Tipe</span><span><?= e(tipe_label($t['tipe'])) ?></span></div>
    <?php if ((int)$set['tampil_meja'] && $t['meja']): ?><div class="r"><span>Meja</span><span><?= e($t['meja']) ?></span></div><?php endif; ?>
    <?php if ((int)$set['tampil_pelanggan'] && ($t['pelanggan'] || $t['nama_pemesan'])): ?><div class="r"><span>Pelanggan</span><span><?= e($t['pelanggan'] ?: $t['nama_pemesan']) ?></span></div><?php endif; ?>
    <?php if ((int)$set['tampil_kasir'] && $t['kasir']): ?><div class="r"><span>Kasir</span><span><?= e($t['kasir']) ?></span></div><?php endif; ?>
    <hr>
    <?php foreach ($items as $it): ?>
        <div><?= e($it['nama_menu']) ?></div>
        <div class="r"><span>&nbsp;<?= (int)$it['qty'] ?> x <?= number_format((float)$it['harga'], 0, ',', '.') ?></span><span><?= number_format((float)$it['harga'] * (int)$it['qty'], 0, ',', '.') ?></span></div>
        <?php if ((float)$it['diskon'] > 0): ?><div class="r muted"><span>&nbsp;Diskon</span><span>-<?= number_format((float)$it['diskon'], 0, ',', '.') ?></span></div><?php endif; ?>
        <?php if ($it['catatan']): ?><div class="muted">&nbsp;* <?= e($it['catatan']) ?></div><?php endif; ?>
    <?php endforeach; ?>
    <hr>
    <div class="r"><span>Subtotal</span><span><?= number_format((float)$t['subtotal'], 0, ',', '.') ?></span></div>
    <?php if ((float)$t['diskon'] > 0): ?><div class="r"><span>Diskon</span><span>-<?= number_format((float)$t['diskon'], 0, ',', '.') ?></span></div><?php endif; ?>
    <?php if ((float)$t['pajak'] > 0): ?><div class="r"><span>PB1 <?= (float)$t['pajak_persen'] + 0 ?>%</span><span><?= number_format((float)$t['pajak'], 0, ',', '.') ?></span></div><?php endif; ?>
    <div class="r b" style="font-size:1.15em"><span>TOTAL</span><span><?= number_format((float)$t['total'], 0, ',', '.') ?></span></div>
    <?php if ($t['status'] === 'lunas'): ?>
        <div class="r"><span><?= e(metode_label($t['metode_bayar'])) ?></span><span><?= number_format((float)$t['bayar'], 0, ',', '.') ?></span></div>
        <div class="r"><span>Kembali</span><span><?= number_format((float)$t['kembali'], 0, ',', '.') ?></span></div>
    <?php elseif ($t['status'] === 'batal'): ?>
        <div class="stamp">DIBATALKAN</div>
    <?php else: ?>
        <div class="stamp" style="border-color:#0f5f8e;color:#0f5f8e">BELUM DIBAYAR</div>
    <?php endif; ?>
    <?php if ($t['catatan']): ?><hr><div class="muted">Catatan: <?= e($t['catatan']) ?></div><?php endif; ?>
    <hr>
    <?php if ($set['nota_footer']): ?><div class="c"><?= e($set['nota_footer']) ?></div><?php endif; ?>
    <div class="c muted" style="margin-top:4px"><?= e(date('d/m/Y H:i')) ?></div>
</div>
<?php if (!empty($_GET['print'])): ?>
<script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
<?php endif; ?>
</body>
</html>
