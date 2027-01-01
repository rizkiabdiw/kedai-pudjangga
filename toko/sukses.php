<?php
require_once __DIR__ . '/../includes/functions.php';
$pdo = db();
$set = setting();
$nama = $set['nama_outlet'] ?? 'Kedai Pudjangga';

$no = (string)($_GET['no'] ?? '');
$trx = null;
$items = [];
$mejaLabel = '-';
if ($no !== '' && in_array($no, $_SESSION['toko_orders'] ?? [], true)) {
    $st = $pdo->prepare("SELECT t.id, t.no_nota, t.nama_pemesan, t.tipe, t.metode_bayar, t.subtotal, t.pajak_persen, t.pajak, t.total, t.status, t.catatan, m.nomor AS meja
        FROM transaksi t LEFT JOIN meja m ON m.id = t.meja_id WHERE t.no_nota=? AND t.sumber='online'");
    $st->execute([$no]);
    $trx = $st->fetch() ?: null;
    if ($trx) {
        $d = $pdo->prepare('SELECT nama_menu, qty, subtotal FROM transaksi_detail WHERE transaksi_id=? ORDER BY id');
        $d->execute([$trx['id']]);
        $items = $d->fetchAll();
        if ($trx['tipe'] === 'take_away') $mejaLabel = 'Bungkus';
        elseif ($trx['meja']) $mejaLabel = $trx['meja'];
        elseif (preg_match('/^\[Meja ([^\]]+)\]/', (string)$trx['catatan'], $mm)) $mejaLabel = $mm[1];
    }
}
$pajakTxt = $trx ? rtrim(rtrim(number_format((float)$trx['pajak_persen'], 2, '.', ''), '0'), '.') : '0';
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pesanan Berhasil · <?= e($nama) ?></title>
    <link rel="icon" type="image/svg+xml" href="../assets/img/logo.svg">
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Source+Serif+4:wght@600;700&display=swap"
        rel="stylesheet">
    <link href="../assets/vendor/fonts/plus-jakarta-sans.css" rel="stylesheet">
    <link href="../assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../assets/css/pelanggan.css?v=3" rel="stylesheet">
    <style>
        body.pj-pelanggan {
            min-height: 100vh;
            padding: 34px 16px 40px;
            background: var(--cream);
        }

        .sukses {
            width: 100%;
            max-width: 560px;
            margin: 0 auto;
            background: #fff;
            border-radius: 26px;
            padding: 34px 28px 28px;
            box-shadow: 0 20px 50px rgba(38, 51, 28, .1);
            text-align: center;
            animation: naik .5s ease both;
        }

        .sk-check {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            margin: 0 auto 16px;
            display: grid;
            place-items: center;
            background: var(--olive);
            color: #fff;
            font-size: 2.2rem;
            box-shadow: 0 10px 24px rgba(73, 103, 39, .35);
            animation: pop .4s ease;
        }

        .sk-check.gagal {
            background: #b3412e;
        }

        .sk-eyebrow {
            font-size: .7rem;
            letter-spacing: .22em;
            font-weight: 800;
            color: var(--leaf);
            text-transform: uppercase;
            margin-bottom: 8px;
        }

        .sukses h1 {
            font-family: var(--serif);
            font-size: 2rem;
            margin: 0 0 10px;
            color: var(--forest-2);
        }

        .sk-sub {
            color: var(--muted);
            font-size: .92rem;
            margin: 0 0 22px;
            line-height: 1.6;
        }

        .sk-kode {
            background: var(--cream-2);
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 18px 16px;
            margin-bottom: 14px;
        }

        .sk-kode small {
            display: block;
            font-size: .68rem;
            letter-spacing: .18em;
            font-weight: 800;
            color: var(--muted);
            text-transform: uppercase;
        }

        .sk-kode b {
            display: block;
            font-size: 1.7rem;
            letter-spacing: .06em;
            color: var(--olive);
            margin: 6px 0 4px;
        }

        .sk-kode span {
            font-size: .78rem;
            color: var(--muted);
        }

        .sk-info {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin-bottom: 14px;
            text-align: left;
        }

        .sk-info>div {
            display: flex;
            align-items: center;
            gap: 10px;
            border: 1px solid var(--line);
            border-radius: 14px;
            padding: 10px 12px;
            background: var(--paper);
            min-width: 0;
        }

        .sk-info i {
            width: 32px;
            height: 32px;
            flex-shrink: 0;
            border-radius: 50%;
            display: grid;
            place-items: center;
            background: var(--sage-soft);
            color: var(--olive);
        }

        .sk-info small {
            display: block;
            font-size: .7rem;
            color: var(--muted);
        }

        .sk-info b {
            display: block;
            font-size: .88rem;
            color: var(--forest-2);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .sk-ring {
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 16px 18px;
            text-align: left;
            margin-bottom: 18px;
        }

        .sk-ring-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 6px;
        }

        .sk-ring-head b {
            color: var(--forest-2);
        }

        .sk-badge {
            font-size: .66rem;
            font-weight: 800;
            letter-spacing: .08em;
            text-transform: uppercase;
            padding: 4px 10px;
            border-radius: 999px;
            background: var(--sage-soft);
            color: var(--olive);
        }

        .sk-row {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            padding: 9px 0;
            border-bottom: 1px solid #efeee8;
            font-size: .88rem;
            color: #4b5a3a;
        }

        .sk-total {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 12px;
        }

        .sk-total span {
            color: var(--muted);
            font-size: .9rem;
        }

        .sk-total b {
            font-size: 1.45rem;
            color: var(--olive);
        }

        .sk-note {
            font-size: .8rem;
            color: var(--muted);
            margin: -6px 0 16px;
        }

        @media (max-width: 480px) {
            .sk-info {
                grid-template-columns: 1fr;
            }

            .sukses {
                padding: 28px 18px 22px;
            }
        }
    </style>
</head>

<body class="pj-pelanggan">
    <div class="sukses">
        <?php if (!$trx): ?>
            <div class="sk-check gagal"><i class="bi bi-question-lg"></i></div>
            <h1>Pesanan tidak ditemukan</h1>
            <p class="sk-sub">Halaman ini hanya dapat dibuka dari perangkat yang membuat pesanan.</p>
        <?php else: ?>
            <div class="sk-check"><i class="bi bi-check-lg"></i></div>
            <div class="sk-eyebrow">Order Confirmed</div>
            <h1>Pesanan Berhasil!</h1>
            <p class="sk-sub">Terima kasih sudah memilih <b><?= e($nama) ?></b>.<br>
                <?= $trx['metode_bayar'] === 'qris'
                    ? 'Bukti pembayaran QRIS sudah kami terima, pesanan kamu sedang kami proses.'
                    : 'Pesanan kamu sedang kami proses. Silakan bayar tunai di kasir.' ?></p>
            <div class="sk-kode">
                <small>Kode Pesanan</small>
                <b><?= e($trx['no_nota']) ?></b>
                <span>Tunjukkan kode ini kepada kasir.</span>
            </div>
            <div class="sk-info">
                <div><i class="bi bi-person"></i>
                    <div><small>Nama</small><b><?= e($trx['nama_pemesan']) ?></b></div>
                </div>
                <div><i class="bi bi-shop"></i>
                    <div><small>Meja</small><b><?= e($mejaLabel) ?></b></div>
                </div>
                <div><i class="bi bi-wallet2"></i>
                    <div><small>Pembayaran</small><b><?= e(metode_label($trx['metode_bayar'])) ?></b></div>
                </div>
            </div>
            <div class="sk-ring">
                <div class="sk-ring-head"><b>Ringkasan Pesanan</b><span class="sk-badge">Berhasil</span></div>
                <?php foreach ($items as $it): ?>
                    <div class="sk-row"><span><?= e($it['nama_menu']) ?>
                            x<?= (int)$it['qty'] ?></span><span><?= rupiah($it['subtotal']) ?></span></div>
                <?php endforeach; ?>
                <?php if ((float)$trx['pajak'] > 0): ?>
                    <div class="sk-row"><span>Pajak <?= e($pajakTxt) ?>%</span><span><?= rupiah($trx['pajak']) ?></span></div>
                <?php endif; ?>
                <div class="sk-total"><span>Total Pembayaran</span><b><?= rupiah($trx['total']) ?></b></div>
            </div>
            <p class="sk-note"><i class="bi bi-star"></i> Setelah pesanan selesai, beri rating Rasa &amp; Tampilan lewat
                <b>Pesanan Saya</b>.
            </p>
        <?php endif; ?>
        <a class="btn-main" href="./#menuSection" style="text-decoration:none">Pesan Lagi <i
                class="bi bi-arrow-right"></i></a>
    </div>
</body>

</html>