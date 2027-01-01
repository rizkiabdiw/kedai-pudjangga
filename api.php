<?php

/**
 * Endpoint AJAX untuk modul Kasir, Pesanan, dan Riwayat.
 * Semua request: POST JSON + header X-CSRF-Token.
 */
require_once __DIR__ . '/includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

if (!current_user()) json_out(['ok' => false, 'message' => 'Sesi berakhir, silakan login ulang.'], 401);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'message' => 'Metode tidak diizinkan.'], 405);
if (!verify_csrf()) json_out(['ok' => false, 'message' => 'Token keamanan tidak valid. Muat ulang halaman.'], 419);

$pdo = db();
$in = json_decode(file_get_contents('php://input') ?: '[]', true);
if (!is_array($in)) $in = [];
$action = $_GET['action'] ?? '';
$user = current_user();

/**
 * Validasi & hitung ulang item dari database (harga tidak diambil dari browser).
 */
function build_items(PDO $pdo, $items): array
{
    if (!is_array($items) || !$items) throw new InvalidArgumentException('Keranjang masih kosong.');
    if (count($items) > 100) throw new InvalidArgumentException('Item terlalu banyak.');
    $ids = array_values(array_unique(array_filter(array_map(fn($i) => (int)($i['menu_id'] ?? 0), $items))));
    if (!$ids) throw new InvalidArgumentException('Item tidak valid.');
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT id, nama, harga FROM menu WHERE id IN ($ph)");
    $st->execute($ids);
    $menus = [];
    foreach ($st->fetchAll() as $m) $menus[(int)$m['id']] = $m;

    $lines = [];
    $bruto = 0.0;
    $diskonTotal = 0.0;
    foreach ($items as $it) {
        $mid = (int)($it['menu_id'] ?? 0);
        if (!isset($menus[$mid])) throw new InvalidArgumentException('Menu tidak ditemukan atau sudah dihapus.');
        $qty = (int)($it['qty'] ?? 0);
        if ($qty < 1 || $qty > 999) throw new InvalidArgumentException('Jumlah item tidak valid.');
        $harga = (float)$menus[$mid]['harga'];
        $gross = $harga * $qty;
        $disk = max(0, min($gross, round((float)($it['diskon'] ?? 0))));
        $lines[] = [
            'menu_id' => $mid,
            'nama' => $menus[$mid]['nama'],
            'harga' => $harga,
            'qty' => $qty,
            'diskon' => $disk,
            'subtotal' => $gross - $disk,
            'catatan' => mb_substr(trim((string)($it['catatan'] ?? '')), 0, 255),
        ];
        $bruto += $gross;
        $diskonTotal += $disk;
    }
    return [$lines, $bruto, $diskonTotal];
}

/**
 * Simpan / perbarui transaksi beserta detailnya.
 */
function upsert_order(PDO $pdo, array $in, string $status, array $user, array $extra = []): array
{
    [$lines, $bruto, $diskon] = build_items($pdo, $in['items'] ?? []);
    $set = setting();
    $pajakAktif = !empty($in['pajak_aktif']);
    $pajakPersen = $pajakAktif ? (float)$set['pajak_persen'] : 0;
    $dpp = $bruto - $diskon;
    $pajak = round($dpp * $pajakPersen / 100);
    $total = $dpp + $pajak;

    $tipe = in_array($in['tipe'] ?? '', ['dine_in', 'take_away', 'delivery'], true) ? $in['tipe'] : 'dine_in';
    $pelangganId = (int)($in['pelanggan_id'] ?? 0) ?: null;
    if ($pelangganId) {
        $c = $pdo->prepare('SELECT id FROM pelanggan WHERE id = ?');
        $c->execute([$pelangganId]);
        if (!$c->fetch()) $pelangganId = null;
    }
    $mejaId = (int)($in['meja_id'] ?? 0) ?: null;
    if ($mejaId) {
        $c = $pdo->prepare('SELECT id FROM meja WHERE id = ?');
        $c->execute([$mejaId]);
        if (!$c->fetch()) $mejaId = null;
    }
    if ($tipe !== 'dine_in') $mejaId = null;
    $catatan = mb_substr(trim((string)($in['catatan'] ?? '')), 0, 255);
    $orderId = (int)($in['order_id'] ?? 0);

    $pdo->beginTransaction();
    try {
        if ($orderId) {
            $st = $pdo->prepare('SELECT * FROM transaksi WHERE id = ? FOR UPDATE');
            $st->execute([$orderId]);
            $old = $st->fetch();
            if (!$old) throw new InvalidArgumentException('Pesanan tidak ditemukan.');
            if (!in_array($old['status'], ['menunggu', 'disimpan'], true)) {
                throw new InvalidArgumentException('Pesanan ini sudah ' . $old['status'] . ' dan tidak dapat diubah.');
            }
            $pdo->prepare('UPDATE transaksi SET status=?, tipe=?, pelanggan_id=?, meja_id=?, subtotal=?, diskon=?, pajak_persen=?, pajak=?, total=?, catatan=?, user_id=?, updated_at=NOW() WHERE id=?')
                ->execute([$status, $tipe, $pelangganId, $mejaId, $bruto, $diskon, $pajakPersen, $pajak, $total, $catatan, $user['id'], $orderId]);
            $pdo->prepare('DELETE FROM transaksi_detail WHERE transaksi_id = ?')->execute([$orderId]);
            $noNota = $old['no_nota'];
        } else {
            $noNota = generate_no_nota();
            $pdo->prepare('INSERT INTO transaksi (no_nota, sumber, status, tipe, user_id, pelanggan_id, meja_id, subtotal, diskon, pajak_persen, pajak, total, catatan) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$noNota, 'kasir', $status, $tipe, $user['id'], $pelangganId, $mejaId, $bruto, $diskon, $pajakPersen, $pajak, $total, $catatan]);
            $orderId = (int)$pdo->lastInsertId();
        }
        $ins = $pdo->prepare('INSERT INTO transaksi_detail (transaksi_id, menu_id, nama_menu, harga, qty, diskon, subtotal, catatan) VALUES (?,?,?,?,?,?,?,?)');
        foreach ($lines as $l) {
            $ins->execute([$orderId, $l['menu_id'], $l['nama'], $l['harga'], $l['qty'], $l['diskon'], $l['subtotal'], $l['catatan']]);
        }
        if ($extra) {
            $cols = implode(', ', array_map(fn($k) => "$k = ?", array_keys($extra)));
            $vals = array_values($extra);
            $vals[] = $orderId;
            $pdo->prepare("UPDATE transaksi SET $cols WHERE id = ?")->execute($vals);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return ['order_id' => $orderId, 'no_nota' => $noNota, 'total' => $total];
}

function get_order_full(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT t.*, p.nama AS pelanggan, p.telepon AS pelanggan_telp, m.nomor AS meja, u.nama AS kasir
        FROM transaksi t LEFT JOIN pelanggan p ON p.id=t.pelanggan_id LEFT JOIN meja m ON m.id=t.meja_id LEFT JOIN users u ON u.id=t.user_id WHERE t.id = ?');
    $st->execute([$id]);
    $t = $st->fetch();
    if (!$t) return null;
    $d = $pdo->prepare('SELECT * FROM transaksi_detail WHERE transaksi_id = ? ORDER BY id');
    $d->execute([$id]);
    $t['items'] = $d->fetchAll();
    $t['tipe_label'] = tipe_label($t['tipe']);
    $t['metode_label'] = metode_label($t['metode_bayar']);
    $t['tanggal_label'] = tgl_indo($t['paid_at'] ?: $t['created_at']);
    return $t;
}

try {
    switch ($action) {
        case 'pending_count':
            json_out(['ok' => true, 'count' => pending_order_count()]);
        case 'finish_order':
            $st = $pdo->prepare("UPDATE transaksi SET selesai_at=NOW(), updated_at=NOW() WHERE id=? AND status='lunas' AND selesai_at IS NULL");
            $st->execute([(int)($in['id'] ?? 0)]);
            if (!$st->rowCount()) throw new InvalidArgumentException('Pesanan belum lunas, sudah selesai, atau tidak ditemukan.');
            json_out(['ok' => true, 'message' => 'Pesanan ditandai selesai. Pelanggan sekarang dapat memberi ulasan.']);
        case 'save_order':
            $r = upsert_order($pdo, $in, 'disimpan', $user);
            json_out(['ok' => true, 'message' => 'Pesanan ' . $r['no_nota'] . ' disimpan.'] + $r);

        case 'pay_order':
            $shift = active_shift();
            if (!$shift) throw new InvalidArgumentException('Shift kasir belum aktif. Muat ulang halaman lalu coba lagi.');
            $metode = $in['metode'] ?? '';
            if (!in_array($metode, ['tunai', 'qris', 'transfer', 'debit'], true)) throw new InvalidArgumentException('Pilih metode pembayaran.');
            // Hitung total terlebih dahulu tanpa menyimpan
            [, $bruto, $diskon] = build_items($pdo, $in['items'] ?? []);
            $pp = !empty($in['pajak_aktif']) ? (float)setting()['pajak_persen'] : 0;
            $total = ($bruto - $diskon) + round(($bruto - $diskon) * $pp / 100);
            $bayar = $metode === 'tunai' ? round((float)($in['bayar'] ?? 0)) : $total;
            if ($bayar < $total) throw new InvalidArgumentException('Uang yang dibayarkan kurang dari total tagihan.');
            if ($bayar > $total + 100000000) throw new InvalidArgumentException('Nominal bayar tidak wajar.');
            $kembali = $bayar - $total;
            $r = upsert_order($pdo, $in, 'lunas', $user, [
                'metode_bayar' => $metode,
                'bayar' => $bayar,
                'kembali' => $kembali,
                'shift_id' => (int)$shift['id'],
                'paid_at' => date('Y-m-d H:i:s'),
            ]);
            json_out(['ok' => true, 'message' => 'Pembayaran berhasil.', 'bayar' => $bayar, 'kembali' => $kembali, 'metode' => metode_label($metode)] + $r);

        case 'add_pelanggan':
            $nama = trim((string)($in['nama'] ?? ''));
            $telp = trim((string)($in['telepon'] ?? ''));
            $email = trim((string)($in['email'] ?? ''));
            if ($nama === '' || mb_strlen($nama) > 100) throw new InvalidArgumentException('Nama pelanggan wajib diisi (maks. 100 karakter).');
            if ($telp !== '' && !preg_match('/^[0-9+\-\s]{6,20}$/', $telp)) throw new InvalidArgumentException('Nomor telepon tidak valid.');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Format email tidak valid.');
            $pdo->prepare('INSERT INTO pelanggan (nama, telepon, email, member) VALUES (?,?,?,?)')
                ->execute([$nama, $telp ?: null, $email ?: null, !empty($in['member']) ? 1 : 0]);
            $id = (int)$pdo->lastInsertId();
            json_out(['ok' => true, 'pelanggan' => ['id' => $id, 'nama' => $nama, 'telepon' => $telp, 'email' => $email, 'member' => !empty($in['member']) ? 1 : 0]]);

        case 'get_order':
            $t = get_order_full($pdo, (int)($in['id'] ?? 0));
            if (!$t) throw new InvalidArgumentException('Transaksi tidak ditemukan.');
            json_out(['ok' => true, 'order' => $t]);

        case 'accept_order':
            $st = $pdo->prepare("UPDATE transaksi SET status='disimpan', user_id=?, updated_at=NOW() WHERE id=? AND status='menunggu'");
            $st->execute([$user['id'], (int)($in['id'] ?? 0)]);
            if (!$st->rowCount()) throw new InvalidArgumentException('Pesanan sudah diproses atau tidak ditemukan.');
            json_out(['ok' => true, 'message' => 'Pesanan diterima dan masuk ke Open Bill.']);

        case 'reject_order':
            $alasan = mb_substr(trim((string)($in['alasan'] ?? 'Ditolak kasir')), 0, 255) ?: 'Ditolak kasir';
            $st = $pdo->prepare("UPDATE transaksi SET status='batal', alasan_batal=?, user_id=?, updated_at=NOW() WHERE id=? AND status='menunggu'");
            $st->execute([$alasan, $user['id'], (int)($in['id'] ?? 0)]);
            if (!$st->rowCount()) throw new InvalidArgumentException('Pesanan sudah diproses atau tidak ditemukan.');
            json_out(['ok' => true, 'message' => 'Pesanan ditolak.']);

        case 'delete_order':
            $st = $pdo->prepare("DELETE FROM transaksi WHERE id=? AND status='disimpan'");
            $st->execute([(int)($in['id'] ?? 0)]);
            if (!$st->rowCount()) throw new InvalidArgumentException('Hanya pesanan tersimpan yang dapat dihapus.');
            json_out(['ok' => true, 'message' => 'Pesanan tersimpan dihapus.']);

        case 'void_order':
            if (!is_admin()) throw new InvalidArgumentException('Hanya admin yang dapat membatalkan transaksi lunas.');
            $alasan = mb_substr(trim((string)($in['alasan'] ?? '')), 0, 255);
            if ($alasan === '') throw new InvalidArgumentException('Alasan pembatalan wajib diisi.');
            $id = (int)($in['id'] ?? 0);
            $st = $pdo->prepare("SELECT t.status, s.status AS shift_status FROM transaksi t LEFT JOIN shift s ON s.id=t.shift_id WHERE t.id=?");
            $st->execute([$id]);
            $row = $st->fetch();
            if (!$row || $row['status'] !== 'lunas') throw new InvalidArgumentException('Transaksi tidak ditemukan atau bukan transaksi lunas.');
            if ($row['shift_status'] === 'tutup') throw new InvalidArgumentException('Transaksi dari shift yang sudah ditutup tidak dapat dibatalkan.');
            $pdo->prepare("UPDATE transaksi SET status='batal', alasan_batal=?, updated_at=NOW() WHERE id=?")->execute([$alasan, $id]);
            json_out(['ok' => true, 'message' => 'Transaksi dibatalkan.']);

        default:
            json_out(['ok' => false, 'message' => 'Aksi tidak dikenal.'], 400);
    }
} catch (InvalidArgumentException $e) {
    json_out(['ok' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('[api] ' . $e->getMessage());
    json_out(['ok' => false, 'message' => 'Terjadi kesalahan server: ' . $e->getMessage()], 500);
}
