<?php
require_once __DIR__ . '/includes/functions.php';

if (current_user()) redirect('dashboard.php');

$error = '';
$username = '';
$_SESSION['login_fail'] = $_SESSION['login_fail'] ?? 0;
$_SESSION['login_lock'] = $_SESSION['login_lock'] ?? 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    if (!verify_csrf()) {
        $error = 'Sesi login kedaluwarsa, silakan coba lagi.';
    } elseif ($_SESSION['login_lock'] > time()) {
        $error = 'Terlalu banyak percobaan gagal. Coba lagi dalam ' . ($_SESSION['login_lock'] - time()) . ' detik.';
    } elseif ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $st = db()->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
        $st->execute([$username]);
        $user = $st->fetch();
        if ($user && (int)$user['aktif'] === 1 && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = ['id' => (int)$user['id'], 'nama' => $user['nama'], 'username' => $user['username'], 'role' => $user['role']];
            $_SESSION['login_fail'] = 0;
            db()->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);
            flash('success', 'Selamat datang, ' . $user['nama'] . '!');
            redirect('dashboard.php');
        }
        $_SESSION['login_fail']++;
        if ($_SESSION['login_fail'] >= 5) {
            $_SESSION['login_lock'] = time() + 60;
            $_SESSION['login_fail'] = 0;
        }
        $error = ($user && (int)$user['aktif'] === 0) ? 'Akun dinonaktifkan. Hubungi admin.' : 'Username atau password salah.';
    }
}
$set = setting();
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · <?= e($set['nama_outlet'] ?? APP_NAME) ?></title>
    <link rel="icon" type="image/svg+xml" href="assets/img/logo.svg">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Source+Serif+4:wght@600;700&display=swap" rel="stylesheet">
    <link href="assets/vendor/fonts/plus-jakarta-sans.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=2" rel="stylesheet">
</head>

<body class="login-page">
    <div class="login-simple">
        <div class="login-card">
            <div class="text-center mb-4">
                <img src="assets/img/logo.svg" alt="Logo" class="login-logo">
                <h1 class="login-title"><?= e($set['nama_outlet'] ?? 'Kedai Pudjangga') ?></h1>
                <p class="login-sub mb-0">Administrator Panel · masuk dengan akun admin atau kasir</p>
            </div>
            <?php if ($error): ?>
            <div class="alert alert-danger py-2 small"><i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?>
            </div>
            <?php endif; ?>
            <form method="post" autocomplete="off" novalidate>
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label" for="username">Username</label>
                    <div class="search-box"><i class="bi bi-person"></i>
                        <input type="text" class="form-control form-control-lg" id="username" name="username"
                            value="<?= e($username) ?>" required autofocus>
                    </div>
                </div>
                <div class="mb-4">
                    <label class="form-label" for="password">Password</label>
                    <div class="search-box"><i class="bi bi-lock"></i>
                        <input type="password" class="form-control form-control-lg" id="password" name="password"
                            required>
                        <button type="button" class="btn btn-sm position-absolute top-50 end-0 translate-middle-y me-1"
                            id="togglePass" tabindex="-1"><i class="bi bi-eye"
                                style="position:static;transform:none"></i></button>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-lg w-100">Masuk</button>
            </form>
        </div>
    </div>
    <script>
    document.getElementById('togglePass').addEventListener('click', function() {
        const p = document.getElementById('password');
        p.type = p.type === 'password' ? 'text' : 'password';
        this.querySelector('i').className = p.type === 'password' ? 'bi bi-eye' : 'bi bi-eye-slash';
    });
    </script>
</body>

</html>