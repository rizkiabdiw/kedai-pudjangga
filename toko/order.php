<?php

/**
 * Endpoint pemesanan Toko Online.
 * Pesanan disimpan status 'menunggu' (sumber 'online') dan tampil di halaman Pesanan kasir.
 * Metode QRIS wajib menyertakan bukti pembayaran (gambar) yang disimpan di assets/uploads.
 */
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'message' => 'Metode tidak diizinkan.'], 405);
if (!verify_csrf()) json_out(['ok' => false, 'message' => 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.'], 419);
if (!empty($_SESSION['toko_last']) && time() - $_SESSION['toko_last'] < 15) {
    json_out(['ok' => false, 'message' => 'Tunggu sebentar sebelum mengirim pesanan lagi.'], 429);
}

$pdo = db();
$set = setting();
$buktiFile = null;

try {
    $nama = trim((string)($_POST['nama'] ?? ''));
    if ($nama === '' || mb_strlen($nama) > 100) throw new InvalidArgumentException('Nama wajib diisi (maks. 100 karakter).');
    $telp = null; // nomor WhatsApp tidak lagi diminta saat pembayaran
    $tipe = ($_POST['tipe'] ?? '') === 'take_away' ? 'take_away' : 'dine_in';
    $metode = ($_POST['metode'] ?? '') === 'qris' ? 'qris' : 'tunai';
    $catatan = mb_substr(trim((string)($_POST['catatan'] ?? '')), 0, 200) ?: null;

    // Nomor meja diketik pelanggan (satu QR untuk semua meja). Wajib bila makan di tempat.
    $mejaId = null;
    if ($tipe === 'dine_in') {
        $mejaTeks = mb_substr(trim((string)($_POST['meja'] ?? '')), 0, 20);
        if ($mejaTeks === '') throw new InvalidArgumentException('Isi nomor meja terlebih dahulu.');
        $no = trim(preg_replace('/^meja\s*/i', '', $mejaTeks));
        $st = $pdo->prepare('SELECT id FROM meja WHERE aktif=1 AND (nomor=? OR nomor=? OR nomor=?) LIMIT 1');
        $st->execute([$no, ltrim($no, '0'), str_pad(ltrim($no, '0'), 2, '0', STR_PAD_LEFT)]);
        $mejaId = (int)$st->fetchColumn() ?: null;
        if (!$mejaId) $catatan = mb_substr(trim('[Meja ' . $no . '] ' . ($catatan ?? '')), 0, 200);
    }

    $items = json_decode((string)($_POST['cart'] ?? '[]'), true);
    if (!is_array($items) || !$items || count($items) > 50) throw new InvalidArgumentException('Keranjang kosong atau terlalu banyak item.');

    $ids = array_values(array_unique(array_map(fn($i) => (int)($i['menu_id'] ?? 0), $items)));
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT id, nama, harga FROM menu WHERE tersedia=1 AND id IN ($ph)");
    $st->execute($ids);
    $menus = [];
    foreach ($st->fetchAll() as $m) $menus[(int)$m['id']] = $m;

    $lines = [];
    $subtotal = 0.0;
    foreach ($items as $it) {
        $mid = (int)($it['menu_id'] ?? 0);
        if (!isset($menus[$mid])) throw new InvalidArgumentException('Ada menu yang sudah tidak tersedia. Muat ulang halaman.');
        $qty = (int)($it['qty'] ?? 0);
        if ($qty < 1 || $qty > 50) throw new InvalidArgumentException('Jumlah item tidak valid.');
        $harga = (float)$menus[$mid]['harga'];
        $lines[] = [$mid, $menus[$mid]['nama'], $harga, $qty, $harga * $qty, mb_substr(trim((string)($it['catatan'] ?? '')), 0, 255) ?: null];
        $subtotal += $harga * $qty;
    }
    $pajakPersen = (int)$set['pajak_default'] ? (float)$set['pajak_persen'] : 0;
    $pajak = round($subtotal * $pajakPersen / 100);
    $total = $subtotal + $pajak;

    if ($metode === 'qris') {
        if (empty($set['qris_gambar'])) throw new InvalidArgumentException('Pembayaran QRIS belum tersedia. Silakan pilih tunai.');
        $buktiFile = upload_gambar('bukti', 'bukti');
        if (!$buktiFile) throw new InvalidArgumentException('Unggah bukti pembayaran QRIS terlebih dahulu.');
    }

    $pdo->beginTransaction();
    $noNota = generate_no_nota();
    $pdo->prepare("INSERT INTO transaksi (no_nota, sumber, status, tipe, meja_id, nama_pemesan, telepon_pemesan, subtotal, diskon, pajak_persen, pajak, total, metode_bayar, bukti_bayar, catatan)
        VALUES (?, 'online', 'menunggu', ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?)")
        ->execute([$noNota, $tipe, $mejaId, $nama, $telp, $subtotal, $pajakPersen, $pajak, $total, $metode, $buktiFile, $catatan]);
    $tid = (int)$pdo->lastInsertId();
    $ins = $pdo->prepare('INSERT INTO transaksi_detail (transaksi_id, menu_id, nama_menu, harga, qty, diskon, subtotal, catatan) VALUES (?,?,?,?,?,0,?,?)');
    foreach ($lines as $l) $ins->execute([$tid, $l[0], $l[1], $l[2], $l[3], $l[4], $l[5]]);
    $pdo->commit();

    $_SESSION['toko_last'] = time();
    $_SESSION['toko_orders'][] = $noNota;
    $_SESSION['toko_orders'] = array_slice(array_unique($_SESSION['toko_orders']), -10);

    json_out(['ok' => true, 'no_nota' => $noNota, 'total' => $total, 'metode' => $metode]);
} catch (InvalidArgumentException | RuntimeException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($buktiFile && is_file(__DIR__ . '/../assets/uploads/' . $buktiFile)) @unlink(__DIR__ . '/../assets/uploads/' . $buktiFile);
    json_out(['ok' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($buktiFile && is_file(__DIR__ . '/../assets/uploads/' . $buktiFile)) @unlink(__DIR__ . '/../assets/uploads/' . $buktiFile);
    error_log('[toko] ' . $e->getMessage());
    json_out(['ok' => false, 'message' => 'Terjadi kesalahan server. Silakan coba lagi.'], 500);
}
