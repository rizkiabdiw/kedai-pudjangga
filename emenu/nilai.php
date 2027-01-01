<?php

/**
 * Endpoint ULASAN menu dari E-Menu pelanggan.
 * Setiap menu diulas dengan dua skor 1-5 (Rasa dan Tampilan) + komentar opsional.
 * Rata-rata skor_rasa -> kriteria C4 Rasa, skor_tampilan -> kriteria C3 Tampilan pada SAW.
 * Syarat: pesanan milik sesi pelanggan, sumber E-Menu, dan sudah lunas.
 * Satu ulasan per menu per pesanan; mengirim ulang akan memperbarui ulasan.
 */
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'message' => 'Metode tidak diizinkan.'], 405);
if (!verify_csrf()) json_out(['ok' => false, 'message' => 'Sesi kedaluwarsa. Muat ulang halaman menu.'], 419);

$pdo = db();
$in = json_decode(file_get_contents('php://input') ?: '[]', true);
if (!is_array($in)) $in = [];

try {
    $noNota = (string)($in['no_nota'] ?? '');
    if ($noNota === '' || !in_array($noNota, array_merge($_SESSION['emenu_orders'] ?? [], $_SESSION['toko_orders'] ?? []), true)) {
        throw new InvalidArgumentException('Pesanan tidak ditemukan.');
    }
    $st = $pdo->prepare("SELECT id FROM transaksi WHERE no_nota=? AND sumber IN ('emenu','online') AND status='lunas'");
    $st->execute([$noNota]);
    $tid = (int)$st->fetchColumn();
    if (!$tid) throw new InvalidArgumentException('Penilaian hanya dapat diberikan setelah pesanan selesai dibayar.');

    $nilai = $in['nilai'] ?? [];
    if (!is_array($nilai) || !$nilai || count($nilai) > 50) throw new InvalidArgumentException('Ulasan kosong.');

    $dt = $pdo->prepare('SELECT DISTINCT menu_id FROM transaksi_detail WHERE transaksi_id=? AND menu_id IS NOT NULL');
    $dt->execute([$tid]);
    $valid = array_map('intval', $dt->fetchAll(PDO::FETCH_COLUMN));

    $rows = [];
    foreach ($nilai as $n) {
        if (!is_array($n)) continue;
        $mid = (int)($n['menu_id'] ?? 0);
        $rasa = (int)($n['rasa'] ?? 0);
        $tampilan = (int)($n['tampilan'] ?? 0);
        $komentar = mb_substr(trim((string)($n['komentar'] ?? '')), 0, 255);
        if (!in_array($mid, $valid, true)) throw new InvalidArgumentException('Menu tidak ada pada pesanan ini.');
        if ($rasa < 1 || $rasa > 5 || $tampilan < 1 || $tampilan > 5) {
            throw new InvalidArgumentException('Skor Rasa dan Tampilan harus 1 sampai 5.');
        }
        $rows[$mid] = [$rasa, $tampilan, $komentar !== '' ? $komentar : null];
    }

    $pdo->beginTransaction();
    $ins = $pdo->prepare('INSERT INTO penilaian (menu_id, transaksi_id, skor_rasa, skor_tampilan, komentar) VALUES (?,?,?,?,?)
        ON DUPLICATE KEY UPDATE skor_rasa = VALUES(skor_rasa), skor_tampilan = VALUES(skor_tampilan),
            komentar = VALUES(komentar), updated_at = NOW()');
    foreach ($rows as $mid => $r) $ins->execute([$mid, $tid, $r[0], $r[1], $r[2]]);
    $pdo->commit();

    json_out(['ok' => true]);
} catch (InvalidArgumentException $e) {
    json_out(['ok' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[emenu-ulasan] ' . $e->getMessage());
    json_out(['ok' => false, 'message' => 'Terjadi kesalahan server. Silakan coba lagi.'], 500);
}
