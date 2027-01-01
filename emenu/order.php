<?php
/**
 * Endpoint pemesanan dari E-Menu pelanggan.
 * Pesanan disimpan dengan status 'menunggu' dan muncul di halaman Pesanan kasir.
 */
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'message' => 'Metode tidak diizinkan.'], 405);
if (!verify_csrf()) json_out(['ok' => false, 'message' => 'Sesi kedaluwarsa. Muat ulang halaman menu.'], 419);

// Batasi pengiriman beruntun (anti-spam sederhana)
if (!empty($_SESSION['emenu_last']) && time() - $_SESSION['emenu_last'] < 20) {
    json_out(['ok' => false, 'message' => 'Tunggu sebentar sebelum mengirim pesanan lagi.'], 429);
}

$pdo = db();
$in = json_decode(file_get_contents('php://input') ?: '[]', true);
if (!is_array($in)) $in = [];

try {
    $st = $pdo->prepare('SELECT id, nomor FROM meja WHERE kode=? AND aktif=1');
    $st->execute([(string)($in['meja'] ?? '')]);
    $meja = $st->fetch();
    if (!$meja) throw new InvalidArgumentException('QR Code meja tidak valid. Silakan pindai ulang QR Code di meja.');

    $nama = trim((string)($in['nama'] ?? ''));
    if ($nama === '' || mb_strlen($nama) > 100) throw new InvalidArgumentException('Nama pemesan wajib diisi (maks. 100 karakter).');

    $items = $in['items'] ?? [];
    if (!is_array($items) || !$items || count($items) > 50) throw new InvalidArgumentException('Pesanan kosong atau terlalu banyak item.');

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
        $lines[] = [$mid, $menus[$mid]['nama'], $harga, $qty, $harga * $qty, mb_substr(trim((string)($it['catatan'] ?? '')), 0, 255)];
        $subtotal += $harga * $qty;
    }

    $set = setting();
    $pajakPersen = (int)$set['pajak_default'] ? (float)$set['pajak_persen'] : 0;
    $pajak = round($subtotal * $pajakPersen / 100);
    $total = $subtotal + $pajak;

    $pdo->beginTransaction();
    $noNota = generate_no_nota();
    $pdo->prepare("INSERT INTO transaksi (no_nota, sumber, status, tipe, meja_id, nama_pemesan, subtotal, diskon, pajak_persen, pajak, total, catatan)
        VALUES (?, 'emenu', 'menunggu', 'dine_in', ?, ?, ?, 0, ?, ?, ?, ?)")
        ->execute([$noNota, $meja['id'], $nama, $subtotal, $pajakPersen, $pajak, $total, mb_substr(trim((string)($in['catatan'] ?? '')), 0, 255) ?: null]);
    $tid = (int)$pdo->lastInsertId();
    $ins = $pdo->prepare('INSERT INTO transaksi_detail (transaksi_id, menu_id, nama_menu, harga, qty, diskon, subtotal, catatan) VALUES (?,?,?,?,?,0,?,?)');
    foreach ($lines as $l) $ins->execute([$tid, $l[0], $l[1], $l[2], $l[3], $l[4], $l[5]]);
    $pdo->commit();

    $_SESSION['emenu_last'] = time();
    $_SESSION['emenu_orders'][] = $noNota;
    $_SESSION['emenu_orders'] = array_slice(array_unique($_SESSION['emenu_orders']), -10);

    json_out(['ok' => true, 'no_nota' => $noNota, 'total' => $total, 'meja' => $meja['nomor']]);
} catch (InvalidArgumentException $e) {
    json_out(['ok' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[emenu] ' . $e->getMessage());
    json_out(['ok' => false, 'message' => 'Terjadi kesalahan server. Silakan coba lagi.'], 500);
}
