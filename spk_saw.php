<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/saw.php';
require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (!is_admin()) {
        flash('warning', 'Hanya admin yang dapat mengubah kriteria.');
        redirect('spk_saw.php');
    }
    $rows = $_POST['kriteria'] ?? [];
    $total = 0.0;
    $clean = [];
    if (is_array($rows)) {
        foreach ($rows as $id => $r) {
            $nama = trim((string)($r['nama'] ?? ''));
            $atribut = ($r['atribut'] ?? '') === 'cost' ? 'cost' : 'benefit';
            $bobot = (float)str_replace(',', '.', (string)($r['bobot'] ?? 0));
            if ($nama === '' || $bobot < 0 || $bobot > 100) {
                flash('danger', 'Nama kriteria wajib diisi dan bobot harus bernilai 0 sampai 100%.');
                redirect('spk_saw.php');
            }
            $total += $bobot;
            $clean[(int)$id] = [mb_substr($nama, 0, 60), $atribut, $bobot, mb_substr(trim((string)($r['keterangan'] ?? '')), 0, 255)];
        }
    }
    if (abs($total - 100) > 0.001) {
        flash('danger', 'Total bobot harus tepat 100% (saat ini ' . rtrim(rtrim(number_format($total, 2, '.', ''), '0'), '.') . '%).');
        redirect('spk_saw.php');
    }
    $st = $pdo->prepare('UPDATE kriteria SET nama=?, atribut=?, bobot=?, keterangan=? WHERE id=?');
    foreach ($clean as $id => $c) $st->execute([$c[0], $c[1], $c[2], $c[3] ?: null, $id]);
    flash('success', 'Kriteria dan bobot SAW berhasil diperbarui.');
    redirect('spk_saw.php');
}

$saw = saw_hitung($pdo);
$K = $saw['kriteria'];
$A = $saw['alternatif'];
$byName = $A;
usort($byName, fn($p, $q) => strcmp($p['nama'], $q['nama']));
$fmt = fn($v, $d = 4) => rtrim(rtrim(number_format((float)$v, $d, ',', '.'), '0'), ',');
$sumberLabel = fn(array $k) => in_array($k['sumber'] ?? '', ['tampilan', 'rasa'], true)
    ? 'Ulasan pelanggan (rata-rata 1–5)'
    : 'Penilaian admin (1–5)';

$pageTitle = 'SPK Metode SAW';
$activeMenu = 'saw';
include __DIR__ . '/includes/layout_top.php';
?>
<div class="page-head">
    <div>
        <h1>Sistem Pendukung Keputusan – Metode SAW</h1>
        <p>Perangkingan rekomendasi menu menggunakan <i>Simple Additive Weighting</i>.</p>
    </div>
    <button class="btn btn-soft no-print" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak
        Perhitungan</button>
</div>


<?php if ($saw['belum_lengkap'] > 0): ?>
    <div class="alert alert-info small d-flex align-items-center gap-2 flex-wrap"><i class="bi bi-info-circle"></i>
        <span class="flex-grow-1"><b><?= (int)$saw['belum_lengkap'] ?> menu</b> belum memiliki nilai lengkap untuk semua
            kriteria
            (nilai kosong dihitung 0). Keuntungan &amp; Kerugian diisi admin; Tampilan &amp; Rasa berasal dari ulasan
            pelanggan di E-Menu.</span>
        <?php if (is_admin()): ?><a href="penilaian_menu.php" class="btn btn-sm btn-primary">Isi Penilaian
                Admin</a><?php endif; ?>
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-lg-7">
        <form class="card-pj h-100" method="post">
            <?= csrf_field() ?>
            <div class="card-head">
                <h2>1. Kriteria &amp; Bobot (W)</h2>
                <?php if (is_admin()): ?><button class="btn btn-primary btn-sm no-print" id="btnSimpanBobot">Simpan
                        Kriteria</button><?php endif; ?>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Nama Kriteria</th>
                            <th>Sumber Data</th>
                            <th>Atribut</th>
                            <th style="width:130px">Bobot (%)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($K as $k): ?>
                            <tr>
                                <td class="fw-bold"><?= e($k['kode']) ?></td>
                                <td><?php if (is_admin()): ?><input class="form-control form-control-sm"
                                            name="kriteria[<?= (int)$k['id'] ?>][nama]" value="<?= e($k['nama']) ?>"
                                            maxlength="60" required><?php else: ?><?= e($k['nama']) ?><?php endif; ?></td>
                                <td class="small text-muted"><?= e($sumberLabel($k)) ?></td>
                                <td><?php if (is_admin()): ?>
                                        <select class="form-select form-select-sm"
                                            name="kriteria[<?= (int)$k['id'] ?>][atribut]">
                                            <option value="benefit" <?= $k['atribut'] === 'benefit' ? 'selected' : '' ?>>Benefit
                                            </option>
                                            <option value="cost" <?= $k['atribut'] === 'cost' ? 'selected' : '' ?>>Cost</option>
                                        </select><?php else: ?><span
                                            class="badge <?= $k['atribut'] === 'benefit' ? 'badge-soft-success' : 'badge-soft-danger' ?> text-capitalize"><?= e($k['atribut']) ?></span><?php endif; ?>
                                </td>
                                <td><?php if (is_admin()): ?><div class="input-group input-group-sm"><input type="number"
                                                class="form-control bobot" name="kriteria[<?= (int)$k['id'] ?>][bobot]"
                                                value="<?= e((float)$k['bobot']) ?>" min="0" max="100" step="0.01"
                                                required><span class="input-group-text">%</span></div>
                                        <?php else: ?><?= e($fmt($k['bobot'], 2)) ?>%<?php endif; ?>
                                        <input type="hidden" name="kriteria[<?= (int)$k['id'] ?>][keterangan]"
                                            value="<?= e($k['keterangan']) ?>">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="table-light">
                            <td colspan="4" class="text-end fw-bold">Total Bobot (ΣW)</td>
                            <td
                                class="fw-bold <?= abs($saw['total_bobot'] - 100) < 0.001 ? 'text-success' : 'text-danger' ?>">
                                <span id="totalBobot"><?= e($fmt($saw['total_bobot'], 2)) ?></span>%
                            </td>
                        </tr>
                        <tr>
                            <td colspan="5" class="small text-muted" id="infoBobot">Total bobot semua kriteria harus
                                tepat <b>100%</b> agar dapat disimpan.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </form>
    </div>
    <div class="col-lg-5">
        <div class="card-pj h-100">
            <div class="card-head">
                <h2>Rumus SAW</h2>
            </div>
            <div class="card-body-pj small">
                <p class="mb-2"><b>Normalisasi matriks (R)</b></p>
                <div class="formula mb-2">Benefit: R<sub>ij</sub> = X<sub>ij</sub> / Max X<sub>j</sub></div>
                <div class="formula mb-3">Cost: R<sub>ij</sub> = Min X<sub>j</sub> / X<sub>ij</sub></div>
                <p class="mb-2"><b>Nilai preferensi (V)</b></p>
                <div class="formula mb-3">V<sub>i</sub> = Σ<sub>j=1</sub><sup>n</sup> W<sub>j</sub> × R<sub>ij</sub>
                </div>
                <p class="text-muted mb-0"><b>Alternatif</b> = menu yang tersedia (<?= count($A) ?> menu).
                    <b>Benefit</b>: semakin besar semakin baik; <b>Cost</b>: semakin kecil semakin baik. Alternatif
                    dengan nilai V<sub>i</sub> terbesar menjadi rekomendasi utama.
                </p>
            </div>
        </div>
    </div>
</div>

<?php if (!$A): ?>
    <div class="card-pj empty-state"><i class="bi bi-bar-chart-steps"></i>
        <h3>Belum ada alternatif</h3>Tambahkan menu yang tersedia di halaman Perbarui Data.
    </div>
<?php else: ?>
    <div class="card-pj mb-3">
        <div class="card-head">
            <h2>2. Matriks Keputusan (X)</h2>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Alternatif (Menu)</th><?php foreach ($K as $k): ?><th class="text-end">
                                <?= e($k['kode']) ?><br><small
                                    class="text-muted text-capitalize fw-normal"><?= e($k['atribut']) ?></small></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($byName as $i => $a): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><?= e($a['nama']) ?></td><?php foreach ($K as $k): ?><td class="text-end">
                                    <?= e($fmt($a['x'][$k['kode']], 2)) ?></td><?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="table-light fw-semibold">
                        <td colspan="2" class="text-end">Max</td><?php foreach ($K as $k): ?><td class="text-end">
                                <?= e($fmt($saw['max'][$k['kode']], 2)) ?></td><?php endforeach; ?>
                    </tr>
                    <tr class="table-light fw-semibold">
                        <td colspan="2" class="text-end">Min</td><?php foreach ($K as $k): ?><td class="text-end">
                                <?= e($fmt($saw['min'][$k['kode']], 2)) ?></td><?php endforeach; ?>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card-pj mb-3">
        <div class="card-head">
            <h2>3. Matriks Ternormalisasi (R)</h2>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Alternatif</th><?php foreach ($K as $k): ?><th class="text-end"><?= e($k['kode']) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($byName as $i => $a): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><?= e($a['nama']) ?></td><?php foreach ($K as $k): ?><td class="text-end">
                                    <?= e(number_format($a['r'][$k['kode']], 4, ',', '.')) ?></td><?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card-pj">
        <div class="card-head">
            <h2>4. Nilai Preferensi (V) &amp; Perangkingan</h2>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Peringkat</th>
                        <th>Menu</th>
                        <th>Kategori</th>
                        <th>Perhitungan V<sub>i</sub></th>
                        <th class="text-end">Nilai V<sub>i</sub></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($A as $a):
                        $parts = [];
                        foreach ($K as $k) $parts[] = '(' . number_format($saw['bobot_normal'][$k['kode']], 2, ',', '') . '×' . number_format($a['r'][$k['kode']], 4, ',', '') . ')'; ?>
                        <tr>
                            <td><span class="rank-badge r<?= (int)$a['rank'] ?>"><?= (int)$a['rank'] ?></span></td>
                            <td class="fw-semibold"><?= e($a['nama']) ?></td>
                            <td><?= e($a['kategori']) ?></td>
                            <td class="small text-muted"><?= e(implode(' + ', $parts)) ?></td>
                            <td class="text-end"><b><?= e(number_format($a['v'], 4, ',', '.')) ?></b>
                                <div class="score-bar mt-1 ms-auto" style="max-width:120px"><span
                                        style="width:<?= round($a['v'] * 100, 1) ?>%"></span></div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-body-pj border-top small">
            <b>Interpretasi:</b> berdasarkan kriteria dan bobot yang ditetapkan, menu <b><?= e($A[0]['nama']) ?></b>
            memperoleh nilai preferensi tertinggi
            (V = <?= e(number_format($A[0]['v'], 4, ',', '.')) ?>) sehingga menjadi rekomendasi utama. Sebanyak
            <?= (int)setting()['saw_top_n'] ?> menu teratas ditampilkan sebagai rekomendasi pada E-Menu pelanggan.
        </div>
    </div>
<?php endif; ?>
<?php
$inlineScript = <<<'JS'
<script>
(function () {
    const inputs = document.querySelectorAll('.bobot');
    if (!inputs.length) return;
    const el = document.getElementById('totalBobot');
    const btn = document.getElementById('btnSimpanBobot');
    const info = document.getElementById('infoBobot');
    function hitung() {
        let t = 0; inputs.forEach(x => t += Number(x.value) || 0);
        t = Math.round(t * 100) / 100;
        const ok = Math.abs(t - 100) < 0.001;
        el.textContent = String(t).replace('.', ',');
        el.parentElement.className = 'fw-bold ' + (ok ? 'text-success' : 'text-danger');
        if (btn) btn.disabled = !ok;
        if (info) info.innerHTML = ok ? 'Total bobot sudah <b>100%</b>.' : 'Total bobot harus tepat <b>100%</b> (kurang/lebih ' + String(Math.round(Math.abs(100 - t) * 100) / 100).replace('.', ',') + '%).';
    }
    inputs.forEach(i => i.addEventListener('input', hitung));
    hitung();
})();
</script>
JS;
include __DIR__ . '/includes/layout_bottom.php';
