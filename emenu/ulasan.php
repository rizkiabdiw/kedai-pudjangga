<?php

/**
 * Data ulasan satu menu untuk halaman DETAIL PRODUK pelanggan (hanya baca).
 * GET emenu/ulasan.php?menu_id=ID
 */
require_once __DIR__ . '/../includes/functions.php';

$mid = (int)($_GET['menu_id'] ?? 0);
if ($mid <= 0) json_out(['ok' => false, 'message' => 'Menu tidak valid.'], 422);

$pdo = db();
$st = $pdo->prepare('SELECT id FROM menu WHERE id=? AND tersedia=1');
$st->execute([$mid]);
if (!$st->fetchColumn()) json_out(['ok' => false, 'message' => 'Menu tidak ditemukan.'], 404);

$st = $pdo->prepare('SELECT COUNT(*) AS jml, AVG(skor_rasa) AS rasa, AVG(skor_tampilan) AS tampilan FROM penilaian WHERE menu_id=?');
$st->execute([$mid]);
$sum = $st->fetch();

$dist = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
$st = $pdo->prepare('SELECT skor_rasa, skor_tampilan FROM penilaian WHERE menu_id=?');
$st->execute([$mid]);
foreach ($st->fetchAll() as $r) {
    $b = (int)round(((int)$r['skor_rasa'] + (int)$r['skor_tampilan']) / 2);
    $b = max(1, min(5, $b));
    $dist[$b]++;
}

function samarkan_nama(?string $nama): string
{
    $nama = trim((string)$nama);
    if ($nama === '') return 'Pelanggan';
    $bagian = preg_split('/\s+/', $nama);
    $depan = mb_substr($bagian[0], 0, 12);
    if (count($bagian) > 1) return $depan . ' ' . mb_strtoupper(mb_substr($bagian[1], 0, 1)) . '.';
    return mb_strlen($depan) > 2 ? mb_substr($depan, 0, 2) . str_repeat('*', min(3, mb_strlen($depan) - 2)) : $depan;
}

$st = $pdo->prepare('SELECT p.skor_rasa, p.skor_tampilan, p.komentar, p.created_at, t.nama_pemesan, t.sumber
    FROM penilaian p LEFT JOIN transaksi t ON t.id = p.transaksi_id
    WHERE p.menu_id=? ORDER BY p.created_at DESC, p.id DESC LIMIT 20');
$st->execute([$mid]);
$list = array_map(fn($r) => [
    'nama' => $r['nama_pemesan'] !== null ? samarkan_nama($r['nama_pemesan']) : 'Pelanggan',
    'rasa' => (int)$r['skor_rasa'],
    'tampilan' => (int)$r['skor_tampilan'],
    'komentar' => (string)($r['komentar'] ?? ''),
    'tanggal' => date('d/m/Y', strtotime($r['created_at'])),
    'sumber' => $r['sumber'] === 'online' ? 'Toko Online' : ($r['sumber'] === 'emenu' ? 'E-Menu' : ''),
], $st->fetchAll());

json_out([
    'ok' => true,
    'jml' => (int)$sum['jml'],
    'rasa' => round((float)$sum['rasa'], 2),
    'tampilan' => round((float)$sum['tampilan'], 2),
    'dist' => $dist,
    'ulasan' => $list,
]);
