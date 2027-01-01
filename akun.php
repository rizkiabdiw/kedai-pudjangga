<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$pdo = db();
$me = current_user();
$tabs = ['profil' => 'Profil', 'password' => 'Ubah Password'];
if (is_admin()) $tabs += ['pengguna' => 'Kelola Pengguna', 'outlet' => 'Pengaturan Outlet'];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'profil';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $aksi = $_POST['aksi'] ?? '';
    $back = $_POST['tab'] ?? 'profil';
    try {
        if ($aksi === 'profil') {
            $nama = trim((string)($_POST['nama'] ?? ''));
            $user = trim((string)($_POST['username'] ?? ''));
            if ($nama === '' || mb_strlen($nama) > 100) throw new RuntimeException('Nama wajib diisi.');
            if (!preg_match('/^[a-zA-Z0-9_.]{3,50}$/', $user)) throw new RuntimeException('Username 3–50 karakter (huruf, angka, titik, garis bawah).');
            $c = $pdo->prepare('SELECT id FROM users WHERE username=? AND id<>?');
            $c->execute([$user, $me['id']]);
            if ($c->fetch()) throw new RuntimeException('Username sudah digunakan.');
            $pdo->prepare('UPDATE users SET nama=?, username=? WHERE id=?')->execute([$nama, $user, $me['id']]);
            flash('success', 'Profil diperbarui.');
        } elseif ($aksi === 'password') {
            $st = $pdo->prepare('SELECT password FROM users WHERE id=?');
            $st->execute([$me['id']]);
            if (!password_verify((string)($_POST['lama'] ?? ''), (string)$st->fetchColumn())) throw new RuntimeException('Password lama salah.');
            $baru = (string)($_POST['baru'] ?? '');
            if (strlen($baru) < 6) throw new RuntimeException('Password baru minimal 6 karakter.');
            if ($baru !== ($_POST['konfirmasi'] ?? '')) throw new RuntimeException('Konfirmasi password tidak sama.');
            $pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($baru, PASSWORD_DEFAULT), $me['id']]);
            flash('success', 'Password berhasil diubah.');
        } elseif ($aksi === 'user_simpan' && is_admin()) {
            $id = (int)($_POST['id'] ?? 0);
            $nama = trim((string)($_POST['nama'] ?? ''));
            $user = trim((string)($_POST['username'] ?? ''));
            $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'kasir';
            $aktif = !empty($_POST['aktif']) ? 1 : 0;
            $pass = (string)($_POST['password'] ?? '');
            if ($nama === '') throw new RuntimeException('Nama wajib diisi.');
            if (!preg_match('/^[a-zA-Z0-9_.]{3,50}$/', $user)) throw new RuntimeException('Username 3–50 karakter (huruf, angka, titik, garis bawah).');
            $c = $pdo->prepare('SELECT id FROM users WHERE username=? AND id<>?');
            $c->execute([$user, $id]);
            if ($c->fetch()) throw new RuntimeException('Username sudah digunakan.');
            if ($id === $me['id'] && ($role !== 'admin' || !$aktif)) throw new RuntimeException('Anda tidak dapat menurunkan peran atau menonaktifkan akun sendiri.');
            if (($id === 0 || $pass !== '') && strlen($pass) < 6) throw new RuntimeException('Password minimal 6 karakter.');
            if ($id) {
                $pdo->prepare('UPDATE users SET nama=?, username=?, role=?, aktif=? WHERE id=?')->execute([$nama, $user, $role, $aktif, $id]);
                if ($pass !== '') {
                    $pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
                }
            } else {
                if (strlen($pass) < 6) throw new RuntimeException('Password minimal 6 karakter.');
                $pdo->prepare('INSERT INTO users (nama, username, password, role, aktif) VALUES (?,?,?,?,?)')->execute([$nama, $user, password_hash($pass, PASSWORD_DEFAULT), $role, $aktif]);
            }
            flash('success', 'Data pengguna disimpan.');
        } elseif ($aksi === 'user_hapus' && is_admin()) {
            $id = (int)($_POST['id'] ?? 0);
            if ($id === $me['id']) throw new RuntimeException('Tidak dapat menghapus akun sendiri.');
            $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
            flash('success', 'Pengguna dihapus.');
        } elseif ($aksi === 'outlet' && is_admin()) {
            $namaOutlet = mb_substr(trim((string)($_POST['nama_outlet'] ?? '')), 0, 100);
            if ($namaOutlet === '') throw new RuntimeException('Nama outlet wajib diisi.');
            $alamat = mb_substr(trim((string)($_POST['alamat'] ?? '')), 0, 255);
            $telepon = mb_substr(trim((string)($_POST['telepon'] ?? '')), 0, 30);
            $qrisNama = mb_substr(trim((string)($_POST['qris_nama'] ?? '')), 0, 100);
            $setLama = setting();
            $qrisBaru = upload_gambar('qris_gambar', 'qris');
            if (!empty($_POST['hapus_qris']) && !$qrisBaru) $qrisBaru = '';
            if ($qrisBaru !== null) {
                if (!empty($setLama['qris_gambar']) && is_file(__DIR__ . '/assets/uploads/' . $setLama['qris_gambar'])) {
                    @unlink(__DIR__ . '/assets/uploads/' . $setLama['qris_gambar']);
                }
                $pdo->prepare('UPDATE outlet_setting SET qris_gambar=? WHERE id=1')->execute([$qrisBaru ?: null]);
            }
            $pdo->prepare('UPDATE outlet_setting SET nama_outlet=?, alamat=?, telepon=?, qris_nama=? WHERE id=1')
                ->execute([$namaOutlet, $alamat ?: null, $telepon ?: null, $qrisNama ?: null]);
            $pajak = (float)str_replace(',', '.', (string)($_POST['pajak_persen'] ?? 0));
            if ($pajak < 0 || $pajak > 100) throw new RuntimeException('Persentase pajak harus 0–100.');
            $top = max(1, min(20, (int)($_POST['saw_top_n'] ?? 5)));
            $url = trim((string)($_POST['base_url'] ?? ''));
            if ($url !== '' && !filter_var($url, FILTER_VALIDATE_URL)) throw new RuntimeException('URL aplikasi tidak valid. Contoh: http://192.168.1.10/pudjangga-cafe');
            $pdo->prepare('UPDATE outlet_setting SET pajak_persen=?, pajak_default=?, saw_top_n=?, base_url=?, updated_at=NOW() WHERE id=1')
                ->execute([$pajak, !empty($_POST['pajak_default']) ? 1 : 0, $top, $url ?: null]);
            flash('success', 'Pengaturan outlet disimpan.');
        }
    } catch (RuntimeException $e) {
        flash('danger', $e->getMessage());
    }
    redirect('akun.php?tab=' . (isset($tabs[$back]) ? $back : 'profil'));
}

$st = $pdo->prepare('SELECT * FROM users WHERE id=?');
$st->execute([$me['id']]);
$profil = $st->fetch();
$users = is_admin() ? $pdo->query('SELECT * FROM users ORDER BY role, nama')->fetchAll() : [];
$set = setting();

$pageTitle = 'Akun';
$activeMenu = 'akun';
include __DIR__ . '/includes/layout_top.php';
?>
<div class="page-head">
    <div>
        <h1>Akun</h1>
        <p>Kelola profil, keamanan akun, pengguna, dan pengaturan outlet.</p>
    </div>
</div>
<ul class="nav nav-pills gap-2 mb-3">
    <?php foreach ($tabs as $k => $lbl): ?><li class="nav-item"><a class="nav-link <?= $tab === $k ? 'active' : '' ?>"
                href="?tab=<?= $k ?>"><?= e($lbl) ?></a></li><?php endforeach; ?>
</ul>

<?php if ($tab === 'profil'): ?>
    <div class="row g-3">
        <div class="col-lg-4">
            <div class="card-pj card-body-pj text-center">
                <span class="avatar mx-auto mb-2"
                    style="width:76px;height:76px;font-size:2rem"><?= e(strtoupper(mb_substr($profil['nama'], 0, 1))) ?></span>
                <h2 class="h5 fw-bold mb-0"><?= e($profil['nama']) ?></h2>
                <div class="text-muted">@<?= e($profil['username']) ?> · <span
                        class="text-capitalize"><?= e($profil['role']) ?></span></div>
                <hr>
                <div class="small text-muted">Login terakhir: <?= e(tgl_indo($profil['last_login'])) ?><br>Terdaftar:
                    <?= e(tgl_indo($profil['created_at'], false)) ?></div>
            </div>
        </div>
        <div class="col-lg-8">
            <form class="card-pj" method="post">
                <?= csrf_field() ?><input type="hidden" name="aksi" value="profil"><input type="hidden" name="tab"
                    value="profil">
                <div class="card-head">
                    <h2>Ubah Profil</h2>
                </div>
                <div class="card-body-pj">
                    <div class="mb-3"><label class="form-label">Nama Lengkap</label><input class="form-control" name="nama"
                            value="<?= e($profil['nama']) ?>" maxlength="100" required></div>
                    <div class="mb-3"><label class="form-label">Username</label><input class="form-control" name="username"
                            value="<?= e($profil['username']) ?>" maxlength="50" required></div>
                    <button class="btn btn-primary">Simpan Profil</button>
                </div>
            </form>
        </div>
    </div>

<?php elseif ($tab === 'password'): ?>
    <form class="card-pj" method="post" style="max-width:520px">
        <?= csrf_field() ?><input type="hidden" name="aksi" value="password"><input type="hidden" name="tab"
            value="password">
        <div class="card-head">
            <h2>Ubah Password</h2>
        </div>
        <div class="card-body-pj">
            <div class="mb-3"><label class="form-label">Password Lama</label><input type="password" class="form-control"
                    name="lama" required></div>
            <div class="mb-3"><label class="form-label">Password Baru (min. 6 karakter)</label><input type="password"
                    class="form-control" name="baru" minlength="6" required></div>
            <div class="mb-3"><label class="form-label">Konfirmasi Password Baru</label><input type="password"
                    class="form-control" name="konfirmasi" minlength="6" required></div>
            <button class="btn btn-primary">Ubah Password</button>
        </div>
    </form>

<?php elseif ($tab === 'pengguna'): ?>
    <div class="card-pj">
        <div class="card-head">
            <h2>Daftar Pengguna</h2><button class="btn btn-primary btn-sm" data-bs-toggle="modal"
                data-bs-target="#userModal" data-user='{}'><i class="bi bi-person-plus me-1"></i>Tambah Pengguna</button>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Nama</th>
                        <th>Username</th>
                        <th>Peran</th>
                        <th>Status</th>
                        <th>Login Terakhir</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u2): ?>
                        <tr>
                            <td class="fw-semibold">
                                <?= e($u2['nama']) ?><?= (int)$u2['id'] === $me['id'] ? ' <span class="badge badge-soft-secondary">Anda</span>' : '' ?>
                            </td>
                            <td>@<?= e($u2['username']) ?></td>
                            <td><span
                                    class="badge <?= $u2['role'] === 'admin' ? 'badge-soft-warning' : 'badge-soft-info' ?> text-capitalize"><?= e($u2['role']) ?></span>
                            </td>
                            <td><?= (int)$u2['aktif'] ? '<span class="badge badge-soft-success">Aktif</span>' : '<span class="badge badge-soft-danger">Nonaktif</span>' ?>
                            </td>
                            <td class="small text-muted"><?= e(tgl_indo($u2['last_login'])) ?></td>
                            <td class="text-end text-nowrap">
                                <button class="btn btn-sm btn-soft" data-bs-toggle="modal" data-bs-target="#userModal"
                                    data-user='<?= e(json_encode(['id' => (int)$u2['id'], 'nama' => $u2['nama'], 'username' => $u2['username'], 'role' => $u2['role'], 'aktif' => (int)$u2['aktif']])) ?>'><i
                                        class="bi bi-pencil"></i></button>
                                <?php if ((int)$u2['id'] !== $me['id']): ?>
                                    <form method="post" class="d-inline" data-confirm="Hapus pengguna ini?">
                                        <?= csrf_field() ?><input type="hidden" name="aksi" value="user_hapus"><input type="hidden"
                                            name="tab" value="pengguna"><input type="hidden" name="id"
                                            value="<?= (int)$u2['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i
                                                class="bi bi-trash"></i></button></form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="modal fade" id="userModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="post">
                <?= csrf_field() ?><input type="hidden" name="aksi" value="user_simpan"><input type="hidden" name="tab"
                    value="pengguna"><input type="hidden" name="id" id="uId">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="uTitle">Tambah Pengguna</h5><button type="button" class="btn-close"
                        data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label">Nama *</label><input class="form-control" name="nama"
                            id="uNama" maxlength="100" required></div>
                    <div class="mb-3"><label class="form-label">Username *</label><input class="form-control"
                            name="username" id="uUser" maxlength="50" required></div>
                    <div class="mb-3"><label class="form-label">Peran</label><select class="form-select" name="role"
                            id="uRole">
                            <option value="kasir">Kasir</option>
                            <option value="admin">Admin</option>
                        </select></div>
                    <div class="mb-3"><label class="form-label" id="uPassLbl">Password *</label><input type="password"
                            class="form-control" name="password" id="uPass" minlength="6"></div>
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="aktif"
                            value="1" id="uAktif"><label class="form-check-label" for="uAktif">Akun aktif</label></div>
                </div>
                <div class="modal-footer"><button class="btn btn-primary w-100">Simpan</button></div>
            </form>
        </div>
    </div>

<?php else: ?>
    <form class="card-pj" method="post" enctype="multipart/form-data" style="max-width:720px">
        <?= csrf_field() ?><input type="hidden" name="aksi" value="outlet"><input type="hidden" name="tab" value="outlet">
        <div class="card-head">
            <h2>Pengaturan Outlet</h2>
        </div>
        <div class="card-body-pj">
            <div class="row g-3">
                <div class="col-12"><label class="form-label">Nama Outlet *</label><input class="form-control"
                        name="nama_outlet" maxlength="100" value="<?= e($set['nama_outlet'] ?? '') ?>" required></div>
                <div class="col-md-8"><label class="form-label">Alamat</label><input class="form-control" name="alamat"
                        maxlength="255" value="<?= e($set['alamat'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Telepon / WhatsApp</label><input class="form-control"
                        name="telepon" maxlength="30" value="<?= e($set['telepon'] ?? '') ?>"></div>
                <div class="col-12">
                    <hr class="my-1">
                    <div class="fw-bold">Pembayaran QRIS (halaman pelanggan)</div>
                </div>
                <div class="col-md-6"><label class="form-label">Nama Merchant QRIS</label><input class="form-control"
                        name="qris_nama" maxlength="100" value="<?= e($set['qris_nama'] ?? '') ?>"
                        placeholder="mis. KEDAI PUDJANGGA"></div>
                <div class="col-md-6"><label class="form-label">Gambar QRIS</label><input type="file" class="form-control"
                        name="qris_gambar" accept="image/jpeg,image/png,image/webp">
                    <small class="text-muted">JPG/PNG/WEBP, maks. 2 MB. Kosongkan jika tidak diganti.</small>
                </div>
                <?php if (!empty($set['qris_gambar'])): ?>
                    <div class="col-12 d-flex align-items-center gap-3">
                        <img src="assets/uploads/<?= e($set['qris_gambar']) ?>" alt="QRIS" class="rounded border"
                            style="width:96px;height:96px;object-fit:contain;background:#fff">
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="hapus_qris" value="1"
                                id="hapusQris"><label class="form-check-label" for="hapusQris">Hapus gambar QRIS (pembayaran
                                QRIS dinonaktifkan)</label></div>
                    </div>
                <?php endif; ?>
                <div class="col-12">
                    <hr class="my-1">
                    <div class="fw-bold">Pajak &amp; Lainnya</div>
                </div>
                <div class="col-md-6"><label class="form-label">Pajak PB1 (%)</label><input type="number"
                        class="form-control" name="pajak_persen" min="0" max="100" step="0.01"
                        value="<?= e((float)$set['pajak_persen']) ?>"></div>
                <div class="col-md-6 d-flex align-items-end">
                    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox"
                            name="pajak_default" value="1" id="pjd"
                            <?= (int)$set['pajak_default'] ? 'checked' : '' ?>><label class="form-check-label"
                            for="pjd">Pajak aktif secara default</label></div>
                </div>
                <div class="col-md-6"><label class="form-label">Jumlah Rekomendasi SAW di E-Menu</label><input type="number"
                        class="form-control" name="saw_top_n" min="1" max="20" value="<?= (int)$set['saw_top_n'] ?>"></div>
                <div class="col-12"><label class="form-label">URL Aplikasi (untuk QR Code)</label>
                    <input type="url" class="form-control" name="base_url" value="<?= e($set['base_url'] ?? '') ?>"
                        placeholder="http://192.168.1.10/pudjangga-cafe">
                    <small class="text-muted">Kosongkan untuk deteksi otomatis. Saat ini terdeteksi:
                        <code><?= e(base_url()) ?></code>. Isi dengan IP komputer server (lihat <code>ipconfig</code>) agar
                        QR Code dapat dibuka dari HP pada Wi-Fi yang sama.</small>
                </div>
            </div>
            <button class="btn btn-primary mt-3">Simpan Pengaturan</button>
        </div>
    </form>
<?php endif; ?>
<?php
$inlineScript = <<<'JS'
<script>
document.getElementById('userModal')?.addEventListener('show.bs.modal', e => {
    const u = JSON.parse(e.relatedTarget?.dataset.user || '{}');
    const $ = id => document.getElementById(id);
    $('uTitle').textContent = u.id ? 'Ubah Pengguna' : 'Tambah Pengguna';
    $('uId').value = u.id || '';
    $('uNama').value = u.nama || '';
    $('uUser').value = u.username || '';
    $('uRole').value = u.role || 'kasir';
    $('uAktif').checked = u.id ? !!u.aktif : true;
    $('uPass').value = '';
    $('uPass').required = !u.id;
    $('uPassLbl').textContent = u.id ? 'Password Baru (kosongkan jika tidak diubah)' : 'Password * (min. 6 karakter)';
});
</script>
JS;
include __DIR__ . '/includes/layout_bottom.php';
