<?php
/**
 * Status pesanan milik pelanggan (berdasarkan sesi browser pelanggan).
 * Mencakup pesanan E-Menu (meja) dan Toko Online dari sesi yang sama.
 * Untuk pesanan lunas ikut dikirim daftar menu + ulasan yang sudah diberikan (rasa, tampilan 1-5, komentar);
 * ulasan hanya dapat diberikan untuk pesanan E-Menu (lihat nilai.php).
 */
require_once __DIR__ . '/../includes/functions.php';

$list = array_values(array_unique(array_merge($_SESSION['emenu_orders'] ?? [], $_SESSION['toko_orders'] ?? [])));
if (!$list) json_out(['ok' => true, 'orders' => []]);

$pdo = db();
$ph = implode(',', array_fill(0, count($list), '?'));
$st = $pdo->prepare("SELECT id, no_nota, sumber, status, total, alasan_batal FROM transaksi WHERE no_nota IN ($ph) AND created_at >= ? ORDER BY id DESC");
$st->execute(array_merge($list, [date('Y-m-d H:i:s', strtotime('-12 hours'))]));
$rows = $st->fetchAll();

$items = [];
$lunasIds = array_map(fn($r) => (int)$r['id'], array_filter($rows, fn($r) => $r['status'] === 'lunas'));
if ($lunasIds) {
    $ph2 = implode(',', array_fill(0, count($lunasIds), '?'));
    $q = $pdo->prepare("SELECT d.transaksi_id, d.menu_id, MAX(d.nama_menu) AS nama, MAX(p.skor_rasa) AS rasa,
               MAX(p.skor_tampilan) AS tampilan, MAX(p.komentar) AS komentar
        FROM transaksi_detail d
        LEFT JOIN penilaian p ON p.transaksi_id = d.transaksi_id AND p.menu_id = d.menu_id
        WHERE d.transaksi_id IN ($ph2) AND d.menu_id IS NOT NULL
        GROUP BY d.transaksi_id, d.menu_id ORDER BY MIN(d.id)");
    $q->execute($lunasIds);
    foreach ($q->fetchAll() as $r) {
        $items[(int)$r['transaksi_id']][] = ['menu_id' => (int)$r['menu_id'], 'nama' => $r['nama'],
            'rasa' => (int)($r['rasa'] ?? 0), 'tampilan' => (int)($r['tampilan'] ?? 0), 'komentar' => (string)($r['komentar'] ?? '')];
    }
}

$orders = array_map(fn($r) => [
    'no_nota' => $r['no_nota'],
    'sumber' => $r['sumber'],
    'status' => $r['status'],
    'total' => (float)$r['total'],
    'alasan' => $r['status'] === 'batal' ? (string)$r['alasan_batal'] : '',
    'items' => $items[(int)$r['id']] ?? [],
], $rows);
json_out(['ok' => true, 'orders' => $orders]);
