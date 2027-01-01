<?php

/**
 * Fungsi inti aplikasi: koneksi DB, sesi, keamanan, helper format.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/../config/database.php';

/** Koneksi PDO tunggal */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->exec("SET time_zone = '+07:00'");
        } catch (PDOException $e) {
            http_response_code(500);
            echo '<div style="font-family:sans-serif;max-width:560px;margin:60px auto;padding:24px;border:1px solid #f1c0c0;border-radius:12px;background:#fff5f5">'
                . '<h3 style="margin-top:0;color:#b42318">Koneksi database gagal</h3>'
                . '<p>Pastikan MySQL di XAMPP sudah berjalan dan database <b>' . DB_NAME . '</b> sudah diimpor dari <code>database/db_pudjangga.sql</code>.</p>'
                . '<small style="color:#666">' . htmlspecialchars($e->getMessage()) . '</small></div>';
            exit;
        }
    }
    return $pdo;
}

/** Escape output HTML */
function e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function rupiah($n): string
{
    return 'Rp ' . number_format((float)$n, 0, ',', '.');
}

function tgl_indo(?string $datetime, bool $jam = true): string
{
    if (!$datetime) return '-';
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $t = strtotime($datetime);
    $s = date('j', $t) . ' ' . $bulan[(int)date('n', $t)] . ' ' . date('Y', $t);
    return $jam ? $s . ' ' . date('H:i', $t) : $s;
}

function hari_indo(string $date): string
{
    $hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $t = strtotime($date);
    return $hari[(int)date('w', $t)] . ', ' . date('j', $t) . ' ' . $bulan[(int)date('n', $t)] . ' ' . date('Y', $t);
}

function tipe_label(?string $tipe): string
{
    return ['dine_in' => 'Makan di Tempat', 'take_away' => 'Bungkus', 'delivery' => 'Pesan Antar'][$tipe] ?? '-';
}

function metode_label(?string $m): string
{
    return ['tunai' => 'Tunai', 'qris' => 'QRIS', 'transfer' => 'Transfer Bank', 'debit' => 'Kartu Debit (EDC)'][$m] ?? '-';
}

/* ---------------- CSRF ---------------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $token = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($token) && $token !== '' && hash_equals(csrf_token(), $token);
}

function require_csrf(): void
{
    if (!verify_csrf()) {
        flash('danger', 'Sesi formulir kedaluwarsa. Silakan ulangi.');
        redirect($_SERVER['HTTP_REFERER'] ?? 'dashboard.php');
    }
}

/* ---------------- Flash & redirect ---------------- */
function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function take_flash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/* ---------------- Auth ---------------- */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'admin';
}

function require_login(): void
{
    if (!current_user()) {
        redirect('login.php');
    }
    // pastikan user masih ada & aktif
    $st = db()->prepare('SELECT id, nama, username, role, aktif FROM users WHERE id = ?');
    $st->execute([current_user()['id']]);
    $u = $st->fetch();
    if (!$u || !(int)$u['aktif']) {
        session_destroy();
        redirect('login.php');
    }
    $_SESSION['user'] = ['id' => (int)$u['id'], 'nama' => $u['nama'], 'username' => $u['username'], 'role' => $u['role']];
}

function require_admin(): void
{
    require_login();
    if (!is_admin()) {
        flash('warning', 'Halaman tersebut hanya dapat diakses oleh admin.');
        redirect('dashboard.php');
    }
}

/* ---------------- Data helper ---------------- */
function setting(bool $refresh = false): array
{
    static $s = null;
    if ($s === null || $refresh) {
        $s = db()->query('SELECT * FROM outlet_setting WHERE id = 1')->fetch() ?: [];
    }
    return $s;
}

function active_shift(): ?array
{
    $r = db()->query("SELECT * FROM shift WHERE status = 'buka' ORDER BY id DESC LIMIT 1")->fetch();
    if ($r) return $r;
    // Menu Tutup Outlet sudah dihapus: shift dibuka otomatis saat staf memakai sistem
    $u = current_user();
    if (!$u) return null;
    db()->prepare("INSERT INTO shift (user_buka, waktu_buka, modal_awal, status) VALUES (?, NOW(), 0, 'buka')")->execute([$u['id']]);
    $r = db()->query("SELECT * FROM shift WHERE status = 'buka' ORDER BY id DESC LIMIT 1")->fetch();
    return $r ?: null;
}

function generate_no_nota(): string
{
    $prefix = 'PJ' . date('ymd') . '-';
    $st = db()->prepare('SELECT no_nota FROM transaksi WHERE no_nota LIKE ? ORDER BY no_nota DESC LIMIT 1');
    $st->execute([$prefix . '%']);
    $last = $st->fetchColumn();
    $seq = $last ? ((int)substr($last, strlen($prefix)) + 1) : 1;
    return $prefix . str_pad((string)$seq, 4, '0', STR_PAD_LEFT);
}

function menu_image(?string $gambar, string $prefix = ''): ?string
{
    if ($gambar && is_file(__DIR__ . '/../assets/uploads/' . $gambar)) {
        return $prefix . 'assets/uploads/' . rawurlencode($gambar);
    }
    return null;
}

/** URL dasar aplikasi (untuk QR Code meja) */
function base_url(): string
{
    $set = setting();
    if (!empty($set['base_url'])) {
        return rtrim($set['base_url'], '/') . '/';
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $dir = rtrim($dir, '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir . '/';
}

/**
 * Potongan SQL untuk rating menu dari ULASAN PELANGGAN.
 *  - rating        : rata-rata gabungan (rasa + tampilan) / 2, skala 1-5 (untuk tampilan ringkas)
 *  - rating_rasa   : rata-rata skor rasa     (nilai kriteria C4 pada SAW)
 *  - rating_tampil : rata-rata skor tampilan (nilai kriteria C3 pada SAW)
 *  - jml_nilai     : jumlah ulasan
 * Menu tanpa ulasan bernilai 0. Gunakan pada SELECT dengan alias tabel menu `m`.
 */
function sql_rating(string $alias = 'm'): string
{
    return "COALESCE((SELECT AVG((p.skor_rasa + p.skor_tampilan) / 2) FROM penilaian p WHERE p.menu_id = $alias.id), 0) AS rating, "
        . "COALESCE((SELECT AVG(p3.skor_rasa) FROM penilaian p3 WHERE p3.menu_id = $alias.id), 0) AS rating_rasa, "
        . "COALESCE((SELECT AVG(p4.skor_tampilan) FROM penilaian p4 WHERE p4.menu_id = $alias.id), 0) AS rating_tampil, "
        . "(SELECT COUNT(*) FROM penilaian p2 WHERE p2.menu_id = $alias.id) AS jml_nilai";
}

function pending_order_count(): int
{
    return (int)db()->query("SELECT COUNT(*) FROM transaksi WHERE status = 'menunggu'")->fetchColumn();
}

/** Ambil angka bulat dari input (hilangkan titik ribuan) */
function to_number($v): float
{
    if (is_int($v) || is_float($v)) return (float)$v;
    $v = preg_replace('/[^0-9,.\-]/', '', (string)$v);
    $v = str_replace('.', '', $v);
    $v = str_replace(',', '.', $v);
    return (float)$v;
}

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

/**
 * Upload gambar menu. Mengembalikan nama file atau null jika tidak ada upload.
 * Melempar RuntimeException jika file tidak valid.
 */
function upload_gambar(string $field, string $prefix = 'menu'): ?string
{
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Upload gambar gagal (kode ' . $f['error'] . ').');
    if ($f['size'] > 2 * 1024 * 1024) throw new RuntimeException('Ukuran gambar maksimal 2 MB.');
    $info = @getimagesize($f['tmp_name']);
    $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($allowed[$info[2]])) throw new RuntimeException('Format gambar harus JPG, PNG, atau WEBP.');
    $name = $prefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/../assets/uploads/' . $name)) {
        throw new RuntimeException('Gagal menyimpan gambar. Periksa izin folder assets/uploads.');
    }
    return $name;
}
