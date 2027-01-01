<?php

/**
 * Penilaian Menu - SISI ADMIN.
 * Admin menilai 1-5 untuk kriteria C1 Keuntungan dan C2 Kerugian (tabel penilaian_kriteria).
 * Kriteria C3 Tampilan dan C4 Rasa TIDAK diisi di sini: nilainya diambil dari rata-rata
 * ulasan pelanggan di E-Menu (tabel penilaian) dan hanya ditampilkan sebagai informasi.
 * Keempat nilai menjadi matriks keputusan X pada SPK SAW.
 */
require_once __DIR__ . '/includes/functions.php';
require_admin();
$pdo = db();

// Kriteria yang dinilai admin
$kriteria = $pdo->query("SELECT * FROM kriteria WHERE sumber IN ('keuntungan','kerugian') ORDER BY kode")->fetchAll();
// Kriteria yang berasal dari ulasan pelanggan (hanya informasi)
$kriteriaPelanggan = $pdo->query("SELECT * FROM kriteria WHERE sumber IN ('tampilan','rasa') ORDER BY kode")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    try {
        $input = $_POST['nilai'] ?? [];
        if (!is_array($input)) $input = [];
        $menuValid = array_map('intval', $pdo->query('SELECT id FROM menu')->fetchAll(PDO::FETCH_COLUMN));
        $kritValid = array_map('intval', array_column($kriteria, 'id'));
        $rows = [];
        foreach ($input as $mid => $perKriteria) {
            $mid = (int)$mid;
            if (!in_array($mid, $menuValid, true) || !is_array($perKriteria)) continue;
            foreach ($perKriteria as $kid => $skor) {
                $kid = (int)$kid;
                $skor = (int)$skor;
                if (!in_array($kid, $kritValid, true)) continue;
                if ($skor < 1 || $skor > 5) throw new RuntimeException('Nilai harus di antara 1 sampai 5.');
                $rows[] = [$mid, $kid, $skor];
            }
        }
        if (!$rows) throw new RuntimeException('Pilih nilai minimal untuk satu kriteria (Keuntungan atau Kerugian).');

        $pdo->beginTransaction();
        $st = $pdo->prepare('INSERT INTO penilaian_kriteria (menu_id, kriteria_id, nilai) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)');
        foreach ($rows as $r) $st->execute($r);
        $pdo->commit();
        flash('success', 'Penilaian menu berhasil disimpan.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('danger', $e instanceof RuntimeException ? $e->getMessage() : 'Gagal menyimpan penilaian.');
    }
    redirect('penilaian_menu.php');
}

$menus = $pdo->query('SELECT m.id, m.nama, m.tersedia, k.nama AS kategori
    FROM menu m LEFT JOIN kategori k ON k.id = m.kategori_id ORDER BY k.urutan, m.nama')->fetchAll();
$kritIds = array_map('intval', array_column($kriteria, 'id'));
$nilai = [];
foreach ($pdo->query('SELECT menu_id, kriteria_id, nilai FROM penilaian_kriteria')->fetchAll() as $p) {
    if (!in_array((int)$p['kriteria_id'], $kritIds, true)) continue;
    $nilai[(int)$p['menu_id']][(int)$p['kriteria_id']] = (int)$p['nilai'];
}

// Ringkasan ulasan pelanggan per menu (hanya-baca)
$ulasan = [];
foreach ($pdo->query('SELECT menu_id, AVG(skor_rasa) AS rasa, AVG(skor_tampilan) AS tampilan, COUNT(*) AS jml
                      FROM penilaian GROUP BY menu_id')->fetchAll() as $u) {
    $ulasan[(int)$u['menu_id']] = ['rasa' => (float)$u['rasa'], 'tampilan' => (float)$u['tampilan'], 'jml' => (int)$u['jml']];
}
$komentar = [];
foreach ($pdo->query("SELECT menu_id, skor_rasa, skor_tampilan, komentar, COALESCE(updated_at, created_at) AS waktu
                      FROM penilaian WHERE komentar IS NOT NULL AND komentar <> ''
                      ORDER BY id DESC LIMIT 300")->fetchAll() as $c) {
    if (count($komentar[(int)$c['menu_id']] ?? []) < 3) $komentar[(int)$c['menu_id']][] = $c;
}

$labelBenefit = [1 => 'Sangat Kurang', 2 => 'Kurang', 3 => 'Cukup', 4 => 'Baik', 5 => 'Sangat Baik'];
$labelCost = [1 => 'Sangat Rendah', 2 => 'Rendah', 3 => 'Sedang', 4 => 'Tinggi', 5 => 'Sangat Tinggi'];

$pageTitle = 'Penilaian Menu';
$activeMenu = 'penilaian';
include __DIR__ . '/includes/layout_top.php';
?>
<style>
    .nilai-item {
        background: #fff;
        border: 1px solid var(--pj-border);
        border-radius: var(--pj-radius);
        padding: 1.1rem 1.25rem;
        margin-bottom: 1rem;
    }

    .krit-row {
        padding: .7rem 0;
        border-top: 1px dashed var(--pj-border);
    }

    .krit-row:first-of-type,
    .ulasan-box+.krit-row {
        border-top: 0;
    }

    .nilai-grid {
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        gap: .5rem;
    }

    .nilai-grid input {
        position: absolute;
        opacity: 0;
        pointer-events: none;
    }

    .nilai-opt {
        display: block;
        border: 1px solid var(--pj-border);
        border-radius: 10px;
        padding: .5rem .25rem;
        text-align: center;
        cursor: pointer;
        background: #fff;
        transition: .15s;
    }

    .nilai-opt b {
        display: block;
        font-size: 1.1rem;
    }

    .nilai-opt span {
        display: block;
        font-size: .7rem;
        color: var(--pj-muted);
    }

    .nilai-opt:hover {
        border-color: var(--pj-primary);
    }

    .nilai-grid input:checked+.nilai-opt {
        background: var(--pj-primary);
        border-color: var(--pj-primary);
        color: #fff;
        box-shadow: 0 4px 12px rgba(26, 134, 191, .3);
    }

    .nilai-grid input:checked+.nilai-opt span {
        color: #fff;
    }

    .nilai-grid input:focus-visible+.nilai-opt {
        outline: 2px solid var(--pj-primary);
        outline-offset: 2px;
    }

    .ulasan-box {
        background: var(--pj-bg);
        border-radius: 10px;
        padding: .6rem .8rem;
        margin-bottom: .5rem;
        font-size: .82rem;
    }

    .ulasan-box summary {
        cursor: pointer;
        color: var(--pj-muted);
    }

    .ulasan-box .kom {
        border-top: 1px dashed var(--pj-border);
        padding: .35rem 0 0;
        margin-top: .35rem;
    }

    .save-bar {
        position: sticky;
        bottom: 0;
        background: var(--pj-bg);
        padding: .8rem 0;
        text-align: right;
        z-index: 5;
    }

    @media (max-width: 575px) {
        .nilai-opt span {
            display: none;
        }
    }
</style>

<div class="page-head">
    <div>
        <h1>Penilaian Menu</h1>
        <p>Sisi admin: beri nilai 1–5 untuk <b>Keuntungan</b> dan <b>Kerugian</b> setiap menu. Nilai <b>Rasa</b> dan
            <b>Tampilan</b> berasal dari ulasan pelanggan di E-Menu. Keempatnya menjadi matriks keputusan (X) pada SPK
            Metode SAW.</p>
    </div>
    <a href="spk_saw.php" class="btn btn-soft"><i class="bi bi-bar-chart-steps me-1"></i>Lihat Hasil SAW</a>
</div>

<div class="card-pj mb-3">
    <div class="card-body-pj small">
        <div class="fw-semibold mb-2"><i class="bi bi-person-gear me-1"></i>Dinilai oleh admin (diisi di halaman ini)</div>
        <div class="row g-2">
            <?php foreach ($kriteria as $k): ?>
                <div class="col-md-6">
                    <b><?= e($k['kode']) ?> – <?= e($k['nama']) ?></b>
                    <span
                        class="badge <?= $k['atribut'] === 'benefit' ? 'badge-soft-success' : 'badge-soft-danger' ?> text-capitalize ms-1"><?= e($k['atribut']) ?></span>
                    <div class="text-muted">
                        <?= $k['atribut'] === 'benefit' ? 'Semakin besar nilainya semakin baik.' : 'Semakin kecil nilainya semakin baik.' ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <hr class="my-3">
        <div class="fw-semibold mb-2"><i class="bi bi-chat-heart me-1"></i>Dinilai oleh pelanggan (otomatis dari ulasan E-Menu)</div>
        <div class="row g-2">
            <?php foreach ($kriteriaPelanggan as $k): ?>
                <div class="col-md-6">
                    <b><?= e($k['kode']) ?> – <?= e($k['nama']) ?></b>
                    <span
                        class="badge <?= $k['atribut'] === 'benefit' ? 'badge-soft-success' : 'badge-soft-danger' ?> text-capitalize ms-1"><?= e($k['atribut']) ?></span>
                    <div class="text-muted">Rata-rata bintang dari ulasan pelanggan setelah pesanan lunas.</div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php if (!$menus || !$kriteria): ?>
    <div class="card-pj empty-state"><i class="bi bi-star"></i>
        <h3>Belum ada menu atau kriteria</h3>Tambahkan menu di halaman Perbarui Data atau jalankan migrasi database.
    </div>
<?php else: ?>
    <form method="post">
        <?= csrf_field() ?>
        <?php foreach ($menus as $i => $m):
            $jmlDinilai = count($nilai[(int)$m['id']] ?? []); ?>
            <div class="nilai-item">
                <div class="d-flex justify-content-between flex-wrap gap-2 mb-1">
                    <div class="fw-bold">A<?= $i + 1 ?> — <?= e($m['nama']) ?> <small class="text-muted fw-normal">·
                            <?= e($m['kategori'] ?? 'Lainnya') ?><?= (int)$m['tersedia'] ? '' : ' · tidak tersedia' ?></small>
                    </div>
                    <div class="small">
                        <?php if ($jmlDinilai >= count($kriteria)): ?><span class="badge badge-soft-success"><i
                                    class="bi bi-check-lg"></i> Lengkap</span>
                        <?php else: ?><span class="badge badge-soft-warning"><?= $jmlDinilai ?>/<?= count($kriteria) ?> kriteria
                                dinilai</span><?php endif; ?>
                    </div>
                </div>
                <?php $u = $ulasan[(int)$m['id']] ?? null; ?>
                <div class="ulasan-box">
                    <?php if ($u): ?>
                        <i class="bi bi-star-fill text-warning"></i>
                        Rasa <b><?= e(number_format($u['rasa'], 2, ',', '.')) ?></b> ·
                        Tampilan <b><?= e(number_format($u['tampilan'], 2, ',', '.')) ?></b>
                        <span class="text-muted">(dari <?= (int)$u['jml'] ?> ulasan pelanggan)</span>
                    <?php else: ?>
                        <span class="text-muted"><i class="bi bi-star"></i> Belum ada ulasan pelanggan — nilai Rasa &amp; Tampilan masih 0 pada SAW.</span>
                    <?php endif; ?>
                    <?php if (!empty($komentar[(int)$m['id']])): ?>
                        <details class="mt-1">
                            <summary>Lihat komentar terbaru</summary>
                            <?php foreach ($komentar[(int)$m['id']] as $c): ?>
                                <div class="kom">“<?= e($c['komentar']) ?>”
                                    <span class="text-muted">· Rasa <?= (int)$c['skor_rasa'] ?>, Tampilan <?= (int)$c['skor_tampilan'] ?> · <?= e(tgl_indo($c['waktu'])) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </details>
                    <?php endif; ?>
                </div>
                <?php foreach ($kriteria as $k):
                    $labels = $k['atribut'] === 'cost' ? $labelCost : $labelBenefit;
                    $terpilih = $nilai[(int)$m['id']][(int)$k['id']] ?? 0; ?>
                    <div class="krit-row">
                        <div class="small fw-semibold mb-1"><?= e($k['kode']) ?> · <?= e($k['nama']) ?></div>
                        <div class="nilai-grid">
                            <?php foreach ($labels as $n => $lb): ?>
                                <label class="m-0">
                                    <input type="radio" name="nilai[<?= (int)$m['id'] ?>][<?= (int)$k['id'] ?>]" value="<?= $n ?>"
                                        <?= $terpilih === $n ? 'checked' : '' ?>>
                                    <span class="nilai-opt"><b><?= $n ?></b><span><?= e($lb) ?></span></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
        <div class="save-bar"><button class="btn btn-primary px-4"><i class="bi bi-check-lg me-1"></i>Simpan
                Penilaian</button></div>
    </form>
<?php endif; ?>
<?php include __DIR__ . '/includes/layout_bottom.php'; ?>