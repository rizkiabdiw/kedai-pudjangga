<?php
require_once __DIR__ . '/includes/functions.php';
require_admin();
$pdo = db();
$tabs = ['menu' => 'Menu', 'kategori' => 'Kategori', 'pelanggan' => 'Pelanggan', 'meja' => 'Meja & QR Code'];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'menu';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $aksi = $_POST['aksi'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $back = $_POST['tab'] ?? 'menu';
    if (!isset($tabs[$back])) $back = 'menu';
    try {
        switch ($aksi) {
            /* ---------- MENU ---------- */
            case 'menu_simpan':
                $nama = trim((string)($_POST['nama'] ?? ''));
                $harga = to_number($_POST['harga'] ?? 0);
                $waktu = (int)($_POST['waktu_saji'] ?? 0);
                $kat = (int)($_POST['kategori_id'] ?? 0) ?: null;
                if ($nama === '' || mb_strlen($nama) > 100) throw new RuntimeException('Nama menu wajib diisi (maks. 100 karakter).');
                if ($harga <= 0) throw new RuntimeException('Harga harus lebih dari 0.');
                if ($waktu < 1 || $waktu > 240) throw new RuntimeException('Waktu penyajian harus 1–240 menit.');
                $gambar = upload_gambar('gambar');
                $params = [$kat, $nama, mb_substr(trim((string)($_POST['deskripsi'] ?? '')), 0, 255) ?: null, $harga, $waktu, !empty($_POST['tersedia']) ? 1 : 0];
                if ($id) {
                    $old = $pdo->prepare('SELECT gambar FROM menu WHERE id=?');
                    $old->execute([$id]);
                    $oldImg = $old->fetchColumn();
                    if ($oldImg === false) throw new RuntimeException('Menu tidak ditemukan.');
                    $hapusGambar = !empty($_POST['hapus_gambar']);
                    $newImg = $gambar ?: ($hapusGambar ? null : $oldImg);
                    $params[] = $newImg;
                    $params[] = $id;
                    $pdo->prepare('UPDATE menu SET kategori_id=?, nama=?, deskripsi=?, harga=?, waktu_saji=?, tersedia=?, gambar=?, updated_at=NOW() WHERE id=?')->execute($params);
                    if ($oldImg && $oldImg !== $newImg && is_file(__DIR__ . '/assets/uploads/' . $oldImg)) @unlink(__DIR__ . '/assets/uploads/' . $oldImg);
                    flash('success', 'Menu "' . $nama . '" diperbarui.');
                } else {
                    $params[] = $gambar;
                    $pdo->prepare('INSERT INTO menu (kategori_id, nama, deskripsi, harga, waktu_saji, tersedia, gambar) VALUES (?,?,?,?,?,?,?)')->execute($params);
                    flash('success', 'Menu "' . $nama . '" ditambahkan.');
                }
                break;
            case 'menu_toggle':
                $pdo->prepare('UPDATE menu SET tersedia = 1 - tersedia, updated_at=NOW() WHERE id=?')->execute([$id]);
                flash('success', 'Status ketersediaan menu diperbarui.');
                break;
            case 'menu_hapus':
                $st = $pdo->prepare('SELECT gambar FROM menu WHERE id=?');
                $st->execute([$id]);
                $img = $st->fetchColumn();
                $pdo->prepare('DELETE FROM menu WHERE id=?')->execute([$id]);
                if ($img && is_file(__DIR__ . '/assets/uploads/' . $img)) @unlink(__DIR__ . '/assets/uploads/' . $img);
                flash('success', 'Menu dihapus. Riwayat transaksi tetap tersimpan.');
                break;

            /* ---------- KATEGORI ---------- */
            case 'kategori_simpan':
                $nama = trim((string)($_POST['nama'] ?? ''));
                if ($nama === '' || mb_strlen($nama) > 60) throw new RuntimeException('Nama kategori wajib diisi (maks. 60 karakter).');
                $urut = (int)($_POST['urutan'] ?? 0);
                $dup = $pdo->prepare('SELECT id FROM kategori WHERE nama=? AND id<>?');
                $dup->execute([$nama, $id]);
                if ($dup->fetch()) throw new RuntimeException('Nama kategori sudah digunakan.');
                if ($id) $pdo->prepare('UPDATE kategori SET nama=?, urutan=? WHERE id=?')->execute([$nama, $urut, $id]);
                else $pdo->prepare('INSERT INTO kategori (nama, urutan) VALUES (?,?)')->execute([$nama, $urut]);
                flash('success', 'Kategori disimpan.');
                break;
            case 'kategori_hapus':
                $pdo->prepare('DELETE FROM kategori WHERE id=?')->execute([$id]);
                flash('success', 'Kategori dihapus. Menu di dalamnya menjadi tanpa kategori.');
                break;

            /* ---------- PELANGGAN ---------- */
            case 'pelanggan_simpan':
                $nama = trim((string)($_POST['nama'] ?? ''));
                $telp = trim((string)($_POST['telepon'] ?? ''));
                $email = trim((string)($_POST['email'] ?? ''));
                if ($nama === '' || mb_strlen($nama) > 100) throw new RuntimeException('Nama pelanggan wajib diisi.');
                if ($telp !== '' && !preg_match('/^[0-9+\-\s]{6,20}$/', $telp)) throw new RuntimeException('Nomor telepon tidak valid.');
                if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Format email tidak valid.');
                $p = [$nama, $telp ?: null, $email ?: null, !empty($_POST['member']) ? 1 : 0];
                if ($id) { $p[] = $id; $pdo->prepare('UPDATE pelanggan SET nama=?, telepon=?, email=?, member=? WHERE id=?')->execute($p); }
                else $pdo->prepare('INSERT INTO pelanggan (nama, telepon, email, member) VALUES (?,?,?,?)')->execute($p);
                flash('success', 'Data pelanggan disimpan.');
                break;
            case 'pelanggan_hapus':
                $pdo->prepare('DELETE FROM pelanggan WHERE id=?')->execute([$id]);
                flash('success', 'Pelanggan dihapus.');
                break;

            /* ---------- MEJA ---------- */
            case 'meja_simpan':
                $nomor = trim((string)($_POST['nomor'] ?? ''));
                if ($nomor === '' || mb_strlen($nomor) > 20) throw new RuntimeException('Nomor meja wajib diisi (maks. 20 karakter).');
                $dup = $pdo->prepare('SELECT id FROM meja WHERE nomor=? AND id<>?');
                $dup->execute([$nomor, $id]);
                if ($dup->fetch()) throw new RuntimeException('Nomor meja sudah ada.');
                $aktif = !empty($_POST['aktif']) ? 1 : 0;
                if ($id) $pdo->prepare('UPDATE meja SET nomor=?, aktif=? WHERE id=?')->execute([$nomor, $aktif, $id]);
                else $pdo->prepare('INSERT INTO meja (nomor, kode, aktif) VALUES (?,?,?)')->execute([$nomor, 'MJ' . strtoupper(bin2hex(random_bytes(4))), $aktif]);
                flash('success', 'Data meja disimpan.');
                break;
            case 'meja_kode':
                $pdo->prepare('UPDATE meja SET kode=? WHERE id=?')->execute(['MJ' . strtoupper(bin2hex(random_bytes(4))), $id]);
                flash('success', 'Kode QR meja diperbarui. Cetak ulang QR Code meja tersebut.');
                break;
            case 'meja_hapus':
                $pdo->prepare('DELETE FROM meja WHERE id=?')->execute([$id]);
                flash('success', 'Meja dihapus.');
                break;
            default:
                throw new RuntimeException('Aksi tidak dikenal.');
        }
    } catch (RuntimeException $e) {
        flash('danger', $e->getMessage());
    }
    redirect('perbarui_data.php?tab=' . $back);
}

$kategori = $pdo->query('SELECT k.*, (SELECT COUNT(*) FROM menu m WHERE m.kategori_id=k.id) jml FROM kategori k ORDER BY k.urutan, k.nama')->fetchAll();
$menus = $pdo->query('SELECT m.*, ' . sql_rating('m') . ', k.nama kategori FROM menu m LEFT JOIN kategori k ON k.id=m.kategori_id ORDER BY k.urutan, m.nama')->fetchAll();
$pelanggan = $pdo->query('SELECT * FROM pelanggan ORDER BY nama')->fetchAll();
$meja = $pdo->query('SELECT * FROM meja ORDER BY nomor')->fetchAll();
$emenuBase = base_url() . 'emenu/?meja=';

$pageTitle = 'Perbarui Data';
$activeMenu = 'data';
include __DIR__ . '/includes/layout_top.php';
?>
<div class="page-head">
    <div>
        <h1>Perbarui Data</h1>
        <p>Kelola data master menu, kategori, pelanggan, dan meja (QR Code).</p>
    </div>
</div>

<ul class="nav nav-pills gap-2 mb-3 no-print">
    <?php foreach ($tabs as $k => $lbl): ?>
    <li class="nav-item"><a class="nav-link <?= $tab === $k ? 'active' : '' ?>" href="?tab=<?= $k ?>"><?= e($lbl) ?></a>
    </li>
    <?php endforeach; ?>
</ul>

<?php if ($tab === 'menu'): ?>
<div class="card-pj">
    <div class="card-head">
        <h2>Daftar Menu (<?= count($menus) ?>)</h2>
        <div class="d-flex gap-2">
            <div class="search-box"><i class="bi bi-search"></i><input type="search"
                    class="form-control form-control-sm" id="filterTable" placeholder="Cari menu…"></div>
            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#menuModal" data-menu='{}'><i
                    class="bi bi-plus-lg me-1"></i>Tambah Menu</button>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0" id="dataTable">
            <thead>
                <tr>
                    <th>Menu</th>
                    <th>Kategori</th>
                    <th class="text-end">Harga</th>
                    <th class="text-center">Penilaian</th>
                    <th class="text-center">Waktu Saji</th>
                    <th class="text-center">Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$menus): ?><tr>
                    <td colspan="7" class="text-center text-muted py-4">Belum ada menu.</td>
                </tr><?php endif; ?>
                <?php foreach ($menus as $m): $img = menu_image($m['gambar']); ?>
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <?php if ($img): ?><img src="<?= e($img) ?>" class="thumb" alt=""><?php else: ?><span
                                class="thumb"><?= e(mb_strtoupper(mb_substr($m['nama'], 0, 1))) ?></span><?php endif; ?>
                            <div><b><?= e($m['nama']) ?></b><br><small
                                    class="text-muted"><?= e($m['deskripsi'] ?? '') ?></small></div>
                        </div>
                    </td>
                    <td><?= e($m['kategori'] ?? '-') ?></td>
                    <td class="text-end fw-semibold"><?= rupiah($m['harga']) ?></td>
                    <td class="text-center"><?php if ((int)$m['jml_nilai'] > 0): ?><i
                            class="bi bi-star-fill text-warning"></i> <?= e(number_format((float)$m['rating'], 2)) ?>
                        <small class="text-muted">(<?= (int)$m['jml_nilai'] ?>)</small><?php else: ?><small
                            class="text-muted">Belum dinilai</small><?php endif; ?>
                    </td>
                    <td class="text-center"><?= (int)$m['waktu_saji'] ?> mnt</td>
                    <td class="text-center">
                        <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="aksi"
                                value="menu_toggle"><input type="hidden" name="tab" value="menu"><input type="hidden"
                                name="id" value="<?= (int)$m['id'] ?>">
                            <button
                                class="badge border-0 <?= (int)$m['tersedia'] ? 'badge-soft-success' : 'badge-soft-danger' ?>"
                                title="Klik untuk mengubah"><?= (int)$m['tersedia'] ? 'Tersedia' : 'Habis' ?></button>
                        </form>
                    </td>
                    <td class="text-end text-nowrap">
                        <button class="btn btn-sm btn-soft" data-bs-toggle="modal" data-bs-target="#menuModal"
                            data-menu='<?= e(json_encode(['id' => (int)$m['id'], 'nama' => $m['nama'], 'deskripsi' => $m['deskripsi'], 'kategori_id' => (int)$m['kategori_id'], 'harga' => (float)$m['harga'], 'waktu_saji' => (int)$m['waktu_saji'], 'tersedia' => (int)$m['tersedia'], 'img' => $img])) ?>'><i
                                class="bi bi-pencil"></i></button>
                        <form method="post" class="d-inline"
                            data-confirm="Hapus menu &quot;<?= e($m['nama']) ?>&quot;?"><?= csrf_field() ?><input
                                type="hidden" name="aksi" value="menu_hapus"><input type="hidden" name="tab"
                                value="menu"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button
                                class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="menuModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content" method="post" enctype="multipart/form-data">
            <?= csrf_field() ?><input type="hidden" name="aksi" value="menu_simpan"><input type="hidden" name="tab"
                value="menu"><input type="hidden" name="id" id="mId">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="mTitle">Tambah Menu</h5><button type="button" class="btn-close"
                    data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-7"><label class="form-label">Nama Menu *</label><input class="form-control"
                            name="nama" id="mNama" maxlength="100" required></div>
                    <div class="col-md-5"><label class="form-label">Kategori</label>
                        <select class="form-select" name="kategori_id" id="mKat">
                            <option value="0">— Tanpa kategori —</option>
                            <?php foreach ($kategori as $k): ?><option value="<?= (int)$k['id'] ?>"><?= e($k['nama']) ?>
                            </option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12"><label class="form-label">Deskripsi</label><input class="form-control"
                            name="deskripsi" id="mDesk" maxlength="255"></div>
                    <div class="col-md-6"><label class="form-label">Harga (Rp) *</label><input class="form-control"
                            name="harga" id="mHarga" data-money inputmode="numeric" required></div>
                    <div class="col-md-6"><label class="form-label">Waktu Saji (menit) *</label><input type="number"
                            class="form-control" name="waktu_saji" id="mWaktu" min="1" max="240" required></div>
                    <div class="col-md-8"><label class="form-label">Foto Menu (JPG/PNG/WEBP, maks. 2 MB)</label><input
                            type="file" class="form-control" name="gambar" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="col-md-4 d-flex align-items-end gap-2"><img id="mImg" class="thumb d-none" alt="">
                        <div class="form-check d-none" id="mHapusWrap"><input class="form-check-input" type="checkbox"
                                name="hapus_gambar" value="1" id="mHapus"><label class="form-check-label small"
                                for="mHapus">Hapus foto</label></div>
                    </div>
                    <div class="col-12">
                        <div class="form-check form-switch"><input class="form-check-input" type="checkbox"
                                name="tersedia" value="1" id="mTersedia"><label class="form-check-label"
                                for="mTersedia">Menu tersedia</label></div>
                    </div>
                    <div class="col-12">
                        <div class="alert alert-info small mb-0"><i class="bi bi-info-circle me-1"></i>Nilai kriteria
                            SPK metode SAW: <b>Keuntungan</b> &amp; <b>Kerugian</b> diisi admin di menu <b>Penilaian Menu</b>;
                            <b>Rasa</b> &amp; <b>Tampilan</b> berasal dari ulasan pelanggan di E-Menu.
                        </div>
                        <div class="modal-footer"><button type="button" class="btn btn-light"
                                data-bs-dismiss="modal">Batal</button><button
                                class="btn btn-primary px-4">Simpan</button></div>
        </form>
    </div>
</div>

<?php elseif ($tab === 'kategori'): ?>
<div class="row g-3">
    <div class="col-lg-4">
        <form class="card-pj" method="post" id="katForm">
            <?= csrf_field() ?><input type="hidden" name="aksi" value="kategori_simpan"><input type="hidden" name="tab"
                value="kategori"><input type="hidden" name="id" id="kId" value="0">
            <div class="card-head">
                <h2 id="kTitle">Tambah Kategori</h2>
            </div>
            <div class="card-body-pj">
                <div class="mb-3"><label class="form-label">Nama Kategori *</label><input class="form-control"
                        name="nama" id="kNama" maxlength="60" required></div>
                <div class="mb-3"><label class="form-label">Urutan Tampil</label><input type="number"
                        class="form-control" name="urutan" id="kUrut" value="0"></div>
                <div class="d-flex gap-2"><button class="btn btn-primary flex-grow-1">Simpan</button><button
                        type="button" class="btn btn-light d-none" id="kReset">Batal</button></div>
            </div>
        </form>
    </div>
    <div class="col-lg-8">
        <div class="card-pj">
            <div class="card-head">
                <h2>Daftar Kategori</h2>
            </div>
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Urutan</th>
                        <th>Nama</th>
                        <th class="text-center">Jumlah Menu</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$kategori): ?><tr>
                        <td colspan="4" class="text-center text-muted py-4">Belum ada kategori.</td>
                    </tr><?php endif; ?>
                    <?php foreach ($kategori as $k): ?>
                    <tr>
                        <td><?= (int)$k['urutan'] ?></td>
                        <td class="fw-semibold"><?= e($k['nama']) ?></td>
                        <td class="text-center"><?= (int)$k['jml'] ?></td>
                        <td class="text-end text-nowrap">
                            <button class="btn btn-sm btn-soft"
                                data-kat='<?= e(json_encode(['id' => (int)$k['id'], 'nama' => $k['nama'], 'urutan' => (int)$k['urutan']])) ?>'><i
                                    class="bi bi-pencil"></i></button>
                            <form method="post" class="d-inline"
                                data-confirm="Hapus kategori ini? Menu di dalamnya tidak ikut terhapus.">
                                <?= csrf_field() ?><input type="hidden" name="aksi" value="kategori_hapus"><input
                                    type="hidden" name="tab" value="kategori"><input type="hidden" name="id"
                                    value="<?= (int)$k['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i
                                        class="bi bi-trash"></i></button></form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php elseif ($tab === 'pelanggan'): ?>
<div class="card-pj">
    <div class="card-head">
        <h2>Daftar Pelanggan (<?= count($pelanggan) ?>)</h2>
        <div class="d-flex gap-2">
            <div class="search-box"><i class="bi bi-search"></i><input type="search"
                    class="form-control form-control-sm" id="filterTable" placeholder="Cari pelanggan…"></div>
            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#custModal" data-cust='{}'><i
                    class="bi bi-person-plus me-1"></i>Tambah</button>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0" id="dataTable">
            <thead>
                <tr>
                    <th>Nama</th>
                    <th>Telepon</th>
                    <th>Email</th>
                    <th>Status</th>
                    <th>Terdaftar</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$pelanggan): ?><tr>
                    <td colspan="6" class="text-center text-muted py-4">Belum ada pelanggan.</td>
                </tr><?php endif; ?>
                <?php foreach ($pelanggan as $c): ?>
                <tr>
                    <td class="fw-semibold"><?= e($c['nama']) ?></td>
                    <td><?= e($c['telepon'] ?? '-') ?></td>
                    <td><?= e($c['email'] ?? '-') ?></td>
                    <td><?= (int)$c['member'] ? '<span class="badge badge-soft-info">Member</span>' : '<span class="badge badge-soft-secondary">Umum</span>' ?>
                    </td>
                    <td class="small text-muted"><?= e(tgl_indo($c['created_at'], false)) ?></td>
                    <td class="text-end text-nowrap">
                        <button class="btn btn-sm btn-soft" data-bs-toggle="modal" data-bs-target="#custModal"
                            data-cust='<?= e(json_encode(['id' => (int)$c['id'], 'nama' => $c['nama'], 'telepon' => $c['telepon'], 'email' => $c['email'], 'member' => (int)$c['member']])) ?>'><i
                                class="bi bi-pencil"></i></button>
                        <form method="post" class="d-inline" data-confirm="Hapus pelanggan ini?">
                            <?= csrf_field() ?><input type="hidden" name="aksi" value="pelanggan_hapus"><input
                                type="hidden" name="tab" value="pelanggan"><input type="hidden" name="id"
                                value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i
                                    class="bi bi-trash"></i></button></form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<div class="modal fade" id="custModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post">
            <?= csrf_field() ?><input type="hidden" name="aksi" value="pelanggan_simpan"><input type="hidden" name="tab"
                value="pelanggan"><input type="hidden" name="id" id="cId">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="cTitle">Tambah Pelanggan</h5><button type="button" class="btn-close"
                    data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label">Nama *</label><input class="form-control" name="nama"
                        id="cNama" maxlength="100" required></div>
                <div class="mb-3"><label class="form-label">No. HP / WhatsApp</label><input class="form-control"
                        name="telepon" id="cTelp" maxlength="20"></div>
                <div class="mb-3"><label class="form-label">Email</label><input type="email" class="form-control"
                        name="email" id="cEmail" maxlength="100"></div>
                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="member"
                        value="1" id="cMember"><label class="form-check-label" for="cMember">Member</label></div>
            </div>
            <div class="modal-footer"><button class="btn btn-primary w-100">Simpan</button></div>
        </form>
    </div>
</div>

<?php else: ?>
<div class="alert alert-info small no-print">
    <i class="bi bi-wifi me-1"></i>QR Code mengarah ke <code><?= e($emenuBase) ?>…</code>.
    Agar dapat dipindai dari HP pelanggan, alamat tersebut harus menggunakan <b>IP komputer server di jaringan Wi-Fi
        yang sama</b> (bukan <code>localhost</code>). Atur <b>URL Aplikasi</b> di menu <a
        href="akun.php?tab=outlet">Akun → Pengaturan Outlet</a>.
</div>
<div class="row g-3">
    <div class="col-lg-4 no-print">
        <form class="card-pj" method="post">
            <?= csrf_field() ?><input type="hidden" name="aksi" value="meja_simpan"><input type="hidden" name="tab"
                value="meja"><input type="hidden" name="id" id="tId" value="0">
            <div class="card-head">
                <h2 id="tTitle">Tambah Meja</h2>
            </div>
            <div class="card-body-pj">
                <div class="mb-3"><label class="form-label">Nomor / Nama Meja *</label><input class="form-control"
                        name="nomor" id="tNomor" maxlength="20" required placeholder="mis. 06 atau VIP-1"></div>
                <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" name="aktif"
                        value="1" id="tAktif" checked><label class="form-check-label" for="tAktif">Meja aktif (QR dapat
                        digunakan)</label></div>
                <div class="d-flex gap-2"><button class="btn btn-primary flex-grow-1">Simpan</button><button
                        type="button" class="btn btn-light d-none" id="tReset">Batal</button></div>
            </div>
        </form>
        <button class="btn btn-soft w-100 mt-3" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak Semua
            QR Code</button>
    </div>
    <div class="col-lg-8">
        <div class="row g-3">
            <?php if (!$meja): ?><div class="col-12">
                <div class="card-pj empty-state"><i class="bi bi-qr-code"></i>
                    <h3>Belum ada meja</h3>Tambahkan meja untuk membuat QR Code.
                </div>
            </div><?php endif; ?>
            <?php foreach ($meja as $t): ?>
            <div class="col-sm-6 col-xl-4">
                <div class="card-pj qr-card h-100">
                    <div class="fw-bold fs-5 mb-1">Meja <?= e($t['nomor']) ?></div>
                    <div class="small text-muted mb-2">Scan untuk lihat menu &amp; pesan</div>
                    <div class="qr-box">
                        <div class="qr" data-url="<?= e($emenuBase . rawurlencode($t['kode'])) ?>"></div>
                    </div>
                    <div class="small mt-2"><code><?= e($t['kode']) ?></code>
                        <?= (int)$t['aktif'] ? '' : '<span class="badge badge-soft-danger">Nonaktif</span>' ?></div>
                    <div class="d-flex justify-content-center gap-1 mt-2 no-print">
                        <a class="btn btn-sm btn-light" href="<?= e($emenuBase . rawurlencode($t['kode'])) ?>"
                            target="_blank" title="Buka"><i class="bi bi-box-arrow-up-right"></i></a>
                        <button class="btn btn-sm btn-light" title="Unduh PNG" data-download="<?= e($t['nomor']) ?>"><i
                                class="bi bi-download"></i></button>
                        <button class="btn btn-sm btn-light" title="Ubah"
                            data-meja='<?= e(json_encode(['id' => (int)$t['id'], 'nomor' => $t['nomor'], 'aktif' => (int)$t['aktif']])) ?>'><i
                                class="bi bi-pencil"></i></button>
                        <form method="post" class="d-inline"
                            data-confirm="Buat kode QR baru? QR lama tidak akan berlaku lagi."><?= csrf_field() ?><input
                                type="hidden" name="aksi" value="meja_kode"><input type="hidden" name="tab"
                                value="meja"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button
                                class="btn btn-sm btn-light" title="Buat ulang kode"><i
                                    class="bi bi-arrow-repeat"></i></button></form>
                        <form method="post" class="d-inline" data-confirm="Hapus meja ini?"><?= csrf_field() ?><input
                                type="hidden" name="aksi" value="meja_hapus"><input type="hidden" name="tab"
                                value="meja"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button
                                class="btn btn-sm btn-light text-danger" title="Hapus"><i
                                    class="bi bi-trash"></i></button></form>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>
<?php
$extraScripts = $tab === 'meja' ? ['assets/vendor/qrcodejs/qrcode.min.js'] : [];
$inlineScript = <<<'JS'
<script>
document.addEventListener('DOMContentLoaded', () => {
    const $ = id => document.getElementById(id);
    // Filter tabel
    $('filterTable')?.addEventListener('input', e => {
        const q = e.target.value.toLowerCase();
        document.querySelectorAll('#dataTable tbody tr').forEach(tr => tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none');
    });
    // Modal menu
    $('menuModal')?.addEventListener('show.bs.modal', e => {
        const m = JSON.parse(e.relatedTarget?.dataset.menu || '{}');
        $('mTitle').textContent = m.id ? 'Ubah Menu' : 'Tambah Menu';
        $('mId').value = m.id || '';
        $('mNama').value = m.nama || '';
        $('mDesk').value = m.deskripsi || '';
        $('mKat').value = String(m.kategori_id || 0);
        $('mHarga').value = m.harga ? Number(m.harga).toLocaleString('id-ID') : '';
        $('mWaktu').value = m.waktu_saji ?? 5;
        $('mTersedia').checked = m.id ? !!m.tersedia : true;
        $('mImg').classList.toggle('d-none', !m.img);
        $('mHapusWrap').classList.toggle('d-none', !m.img);
        $('mHapus').checked = false;
        if (m.img) $('mImg').src = m.img;
        e.target.querySelector('input[type=file]').value = '';
    });
    // Modal pelanggan
    $('custModal')?.addEventListener('show.bs.modal', e => {
        const c = JSON.parse(e.relatedTarget?.dataset.cust || '{}');
        $('cTitle').textContent = c.id ? 'Ubah Pelanggan' : 'Tambah Pelanggan';
        $('cId').value = c.id || '';
        $('cNama').value = c.nama || '';
        $('cTelp').value = c.telepon || '';
        $('cEmail').value = c.email || '';
        $('cMember').checked = !!c.member;
    });
    // Edit kategori inline
    document.querySelectorAll('[data-kat]').forEach(b => b.addEventListener('click', () => {
        const k = JSON.parse(b.dataset.kat);
        $('kId').value = k.id; $('kNama').value = k.nama; $('kUrut').value = k.urutan;
        $('kTitle').textContent = 'Ubah Kategori'; $('kReset').classList.remove('d-none'); $('kNama').focus();
    }));
    $('kReset')?.addEventListener('click', () => { $('kId').value = 0; $('kNama').value = ''; $('kUrut').value = 0; $('kTitle').textContent = 'Tambah Kategori'; $('kReset').classList.add('d-none'); });
    // Edit meja
    document.querySelectorAll('[data-meja]').forEach(b => b.addEventListener('click', () => {
        const t = JSON.parse(b.dataset.meja);
        $('tId').value = t.id; $('tNomor').value = t.nomor; $('tAktif').checked = !!t.aktif;
        $('tTitle').textContent = 'Ubah Meja'; $('tReset').classList.remove('d-none'); $('tNomor').focus();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }));
    $('tReset')?.addEventListener('click', () => { $('tId').value = 0; $('tNomor').value = ''; $('tAktif').checked = true; $('tTitle').textContent = 'Tambah Meja'; $('tReset').classList.add('d-none'); });
    // Render QR Code
    if (typeof QRCode !== 'undefined') {
        document.querySelectorAll('.qr').forEach(el => new QRCode(el, { text: el.dataset.url, width: 160, height: 160, correctLevel: QRCode.CorrectLevel.M }));
    } else {
        document.querySelectorAll('.qr').forEach(el => el.innerHTML = '<div class="small text-danger p-3">Library QR gagal dimuat.<br>Pastikan folder assets/vendor lengkap.</div>');
    }
    document.querySelectorAll('[data-download]').forEach(b => b.addEventListener('click', () => {
        const box = b.closest('.qr-card').querySelector('.qr');
        const canvas = box.querySelector('canvas');
        const img = box.querySelector('img');
        const src = canvas ? canvas.toDataURL('image/png') : (img ? img.src : '');
        if (!src) return;
        const a = document.createElement('a');
        a.href = src; a.download = 'QR-Meja-' + b.dataset.download + '.png'; a.click();
    }));
});
</script>
JS;
include __DIR__ . '/includes/layout_bottom.php';