<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$pdo = db();
$shift = active_shift();
$set = setting();

$kategori = $pdo->query('SELECT k.id, k.nama, COUNT(m.id) jml FROM kategori k LEFT JOIN menu m ON m.kategori_id=k.id AND m.tersedia=1 GROUP BY k.id, k.nama, k.urutan ORDER BY k.urutan, k.nama')->fetchAll();
$menus = $pdo->query('SELECT id, kategori_id, nama, harga, gambar, tersedia FROM menu ORDER BY nama')->fetchAll();
$products = [];
foreach ($menus as $m) {
    $products[] = [
        'id' => (int)$m['id'],
        'kategori_id' => (int)$m['kategori_id'],
        'nama' => $m['nama'],
        'harga' => (float)$m['harga'],
        'img' => menu_image($m['gambar']),
        'tersedia' => (int)$m['tersedia'],
    ];
}
$pelanggan = $pdo->query('SELECT id, nama, telepon, email, member FROM pelanggan ORDER BY nama')->fetchAll();
$meja = $pdo->query('SELECT id, nomor FROM meja WHERE aktif=1 ORDER BY nomor')->fetchAll();

// Melanjutkan pesanan tersimpan / pesanan E-Menu
$initOrder = null;
if (!empty($_GET['order'])) {
    $st = $pdo->prepare("SELECT t.*, p.nama pelanggan FROM transaksi t LEFT JOIN pelanggan p ON p.id=t.pelanggan_id WHERE t.id=? AND t.status IN ('menunggu','disimpan')");
    $st->execute([(int)$_GET['order']]);
    if ($o = $st->fetch()) {
        $d = $pdo->prepare('SELECT menu_id, nama_menu, harga, qty, diskon, catatan FROM transaksi_detail WHERE transaksi_id=? AND menu_id IS NOT NULL ORDER BY id');
        $d->execute([$o['id']]);
        $items = [];
        foreach ($d->fetchAll() as $r) {
            $items[] = ['menu_id' => (int)$r['menu_id'], 'nama' => $r['nama_menu'], 'harga' => (float)$r['harga'], 'qty' => (int)$r['qty'], 'diskon' => (float)$r['diskon'], 'catatan' => (string)$r['catatan']];
        }
        $initOrder = [
            'id' => (int)$o['id'],
            'no_nota' => $o['no_nota'],
            'sumber' => $o['sumber'],
            'nama_pemesan' => $o['nama_pemesan'],
            'pelanggan' => $o['pelanggan_id'] ? ['id' => (int)$o['pelanggan_id'], 'nama' => $o['pelanggan']] : null,
            'tipe' => $o['tipe'],
            'meja_id' => (int)$o['meja_id'],
            'pajak_aktif' => (float)$o['pajak_persen'] > 0,
            'catatan' => (string)$o['catatan'],
            'items' => $items,
        ];
    } else {
        flash('warning', 'Pesanan tidak ditemukan atau sudah diproses.');
        redirect('kasir.php');
    }
}

$posData = [
    'products' => $products,
    'pelanggan' => $pelanggan,
    'meja' => $meja,
    'pajak_persen' => (float)$set['pajak_persen'],
    'pajak_default' => (int)$set['pajak_default'] === 1,
    'order' => $initOrder,
];

$pageTitle = 'Kasir';
$activeMenu = 'kasir';
$bodyClass = 'pos-page';
include __DIR__ . '/includes/layout_top.php';
?>
<?php if (!$shift): ?>
    <div class="closed-overlay p-3">
        <div class="card-pj card-body-pj text-center">
            <div class="success-check" style="background:#e3f1fa;color:#1a86bf"><i class="bi bi-shop-window"></i></div>
            <h2 class="h4 fw-bold">Kasir Belum Siap</h2>
            <p class="text-muted">Shift kasir gagal dibuka otomatis. Muat ulang halaman ini.</p>
            <a href="kasir.php" class="btn btn-primary btn-lg w-100"><i class="bi bi-arrow-clockwise me-1"></i>Muat
                Ulang</a>
        </div>
    </div>
<?php else: ?>
    <div class="pos">
        <!-- ================= KERANJANG ================= -->
        <section class="pos-cart">
            <div class="pos-total">
                <small id="orderLabel">Pesanan Baru</small>
                <div class="amount" id="grandTotalTop">Rp 0</div>
            </div>
            <div class="d-flex align-items-center border-bottom border-top">
                <button class="pos-row-btn border-0 flex-grow-1" data-bs-toggle="modal" data-bs-target="#customerModal">
                    <span class="label"><i class="bi bi-person me-1"></i>Pelanggan</span>
                    <span id="customerLabel">Umum</span>
                </button>
                <div class="dropdown">
                    <button class="btn btn-link text-muted px-3" data-bs-toggle="dropdown" aria-label="Opsi lainnya"><i
                            class="bi bi-three-dots"></i></button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#noteModal"><i
                                    class="bi bi-sticky me-2"></i>Catatan Pesanan</a></li>
                        <li><a class="dropdown-item" href="pesanan.php"><i class="bi bi-receipt-cutoff me-2"></i>Daftar
                                Pesanan</a></li>
                        <li>
                            <hr class="dropdown-divider">
                        </li>
                        <li><a class="dropdown-item text-danger" href="#" id="btnClearCart"><i
                                    class="bi bi-trash me-2"></i>Kosongkan Keranjang</a></li>
                    </ul>
                </div>
            </div>
            <div class="cart-items" id="cartItems"></div>
            <button class="pos-row-btn border-top" data-bs-toggle="modal" data-bs-target="#typeModal">
                <span class="label"><i class="bi bi-bag me-1"></i>Tipe Penjualan</span>
                <span><span id="typeLabel">Makan di Tempat</span> <i class="bi bi-chevron-right small"></i></span>
            </button>
            <div class="pos-summary">
                <div class="line"><span>Subtotal</span><span id="sumSubtotal">Rp 0</span></div>
                <div class="line text-danger"><span>Diskon</span><span id="sumDiskon">- Rp 0</span></div>
                <div class="line"><a href="#" class="text-decoration-none" data-bs-toggle="modal"
                        data-bs-target="#taxModal">PB1 (<span id="taxPct">0</span>%) <i
                            class="bi bi-pencil-square small"></i></a><span id="sumPajak">Rp 0</span></div>
                <div class="line total"><span>Total</span><span id="sumTotal">Rp 0</span></div>
            </div>
            <div class="pos-actions">
                <button class="btn btn-soft" id="btnSave"><i class="bi bi-save me-1"></i>Simpan</button>
                <button class="btn btn-primary" id="btnPay"><i class="bi bi-wallet2 me-1"></i>Bayar</button>
            </div>
        </section>

        <!-- ================= PRODUK ================= -->
        <section class="pos-products">
            <div class="search-box">
                <i class="bi bi-search"></i>
                <input type="search" class="form-control" id="searchProduct" placeholder="Cari produk di sini…"
                    autocomplete="off">
            </div>
            <div class="cat-chips" id="catChips">
                <button class="chip active" data-cat="0"><i class="bi bi-check2 me-1"></i>Semua
                    (<?= count(array_filter($products, fn($p) => $p['tersedia'])) ?>)</button>
                <?php foreach ($kategori as $k): ?>
                    <button class="chip" data-cat="<?= (int)$k['id'] ?>"><?= e($k['nama']) ?> (<?= (int)$k['jml'] ?>)</button>
                <?php endforeach; ?>
            </div>
            <div class="product-grid" id="productGrid"></div>
        </section>
    </div>

    <!-- Modal: edit item -->
    <div class="modal fade" id="itemModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="itemTitle">Item</h5><button type="button" class="btn-close"
                        data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <span class="fw-semibold">Jumlah</span>
                        <div class="qty-ctrl"><button type="button" id="qtyMinus">−</button><input type="number"
                                id="itemQty" min="1" max="999" value="1"><button type="button" id="qtyPlus">+</button></div>
                    </div>
                    <label class="form-label">Diskon</label>
                    <div class="d-flex gap-2 mb-3">
                        <input type="number" class="form-control" id="itemDisc" min="0" value="0">
                        <div class="seg" id="discType"><button type="button" class="active"
                                data-type="pct">%</button><button type="button" data-type="rp">Rp</button></div>
                    </div>
                    <label class="form-label">Catatan</label>
                    <input type="text" class="form-control" id="itemNote" maxlength="255"
                        placeholder="mis. tidak pakai gula">
                    <div class="mt-3 small text-muted">Subtotal item: <b id="itemSubtotal">Rp 0</b></div>
                </div>
                <div class="modal-footer justify-content-between">
                    <button class="btn btn-outline-danger" id="itemDelete"><i class="bi bi-trash me-1"></i>Hapus</button>
                    <button class="btn btn-primary px-4" id="itemSave">Simpan</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal: pilih pelanggan -->
    <div class="modal fade" id="customerModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <button class="btn btn-sm btn-link text-reset d-none" id="custBack"><i
                            class="bi bi-arrow-left"></i></button>
                    <h5 class="modal-title fw-bold" id="custTitle">Pilih Pelanggan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="custListView">
                    <div class="search-box mb-2"><i class="bi bi-search"></i><input type="search" class="form-control"
                            id="custSearch" placeholder="Cari pelanggan…"></div>
                    <div id="custList"></div>
                </div>
                <div class="modal-body d-none" id="custFormView">
                    <div class="mb-3"><label class="form-label">Nama Pelanggan *</label><input class="form-control"
                            id="cNama" maxlength="100"></div>
                    <div class="mb-3"><label class="form-label">No. HP / WhatsApp</label><input class="form-control"
                            id="cTelp" maxlength="20" inputmode="tel"></div>
                    <div class="mb-3"><label class="form-label">Email</label><input type="email" class="form-control"
                            id="cEmail" maxlength="100"></div>
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="cMember"><label
                            class="form-check-label" for="cMember">Jadikan member</label></div>
                </div>
                <div class="modal-footer justify-content-between" id="custFootList">
                    <button class="btn btn-link text-danger text-decoration-none" id="custClear">Tanpa pelanggan</button>
                    <button class="btn btn-soft" id="custNew"><i class="bi bi-person-plus me-1"></i>Buat Baru</button>
                </div>
                <div class="modal-footer d-none" id="custFootForm"><button class="btn btn-primary w-100"
                        id="custSave">Simpan Pelanggan</button></div>
            </div>
        </div>
    </div>

    <!-- Modal: tipe penjualan -->
    <div class="modal fade" id="typeModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Tipe Penjualan</h5><button type="button" class="btn-close"
                        data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="option-card" data-tipe="dine_in"><i class="bi bi-cup-hot fs-4 text-primary"></i>
                        <div><b>Makan di Tempat</b><br><small class="text-muted">Pesanan disajikan di meja</small></div>
                    </div>
                    <div class="ps-2 mb-3" id="mejaWrap">
                        <label class="form-label small">Nomor Meja</label>
                        <select class="form-select" id="mejaSelect">
                            <option value="0">— Tanpa meja —</option>
                            <?php foreach ($meja as $m): ?><option value="<?= (int)$m['id'] ?>">Meja <?= e($m['nomor']) ?>
                                </option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="option-card" data-tipe="take_away"><i class="bi bi-bag fs-4 text-primary"></i>
                        <div><b>Bungkus</b><br><small class="text-muted">Dibawa pulang</small></div>
                    </div>
                    <div class="option-card" data-tipe="delivery"><i class="bi bi-scooter fs-4 text-primary"></i>
                        <div><b>Pesan Antar</b><br><small class="text-muted">Diantar ke alamat pelanggan</small></div>
                    </div>
                </div>
                <div class="modal-footer"><button class="btn btn-primary w-100" data-bs-dismiss="modal">Pilih</button></div>
            </div>
        </div>
    </div>

    <!-- Modal: pajak -->
    <div class="modal fade" id="taxModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Pajak Transaksi</h5><button type="button" class="btn-close"
                        data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div><b>PB1 -
                                <?= e(rtrim(rtrim(number_format((float)$set['pajak_persen'], 2, ',', ''), '0'), ',')) ?>%</b><br><small
                                class="text-muted">Pajak restoran (exclude)</small></div>
                        <div class="form-check form-switch m-0"><input class="form-check-input" type="checkbox"
                                role="switch" id="taxSwitch" style="width:2.6em;height:1.4em"></div>
                    </div>
                </div>
                <div class="modal-footer"><button class="btn btn-primary w-100" data-bs-dismiss="modal">Simpan</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal: catatan -->
    <div class="modal fade" id="noteModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Catatan Pesanan</h5><button type="button" class="btn-close"
                        data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body"><textarea class="form-control" id="orderNote" rows="3" maxlength="255"
                        placeholder="Catatan untuk seluruh pesanan"></textarea></div>
                <div class="modal-footer"><button class="btn btn-primary w-100" data-bs-dismiss="modal">Simpan</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal: pembayaran -->
    <div class="modal fade" id="payModal" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-body p-4">
                    <div class="text-center mb-3"><small class="text-muted">Total Tagihan</small>
                        <div class="display-6 fw-bold" id="payTotal">Rp 0</div>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-3"><b>Metode</b></div>
                        <div class="col-md-9">
                            <div class="pay-grid" id="payMethods">
                                <button type="button" class="pay-opt active" data-m="tunai"><i
                                        class="bi bi-cash-coin"></i>Tunai</button>
                                <button type="button" class="pay-opt" data-m="qris"><i
                                        class="bi bi-qr-code"></i>QRIS</button>
                                <button type="button" class="pay-opt" data-m="transfer"><i
                                        class="bi bi-bank"></i>Transfer</button>
                                <button type="button" class="pay-opt" data-m="debit"><i
                                        class="bi bi-credit-card"></i>Debit/EDC</button>
                            </div>
                        </div>
                        <div class="col-md-3" id="cashLabel"><b>Uang Diterima</b></div>
                        <div class="col-md-9" id="cashWrap">
                            <div class="d-flex flex-wrap gap-2 mb-2" id="quickCash"></div>
                            <input type="text" class="form-control form-control-lg" id="cashInput"
                                placeholder="Nominal lain" inputmode="numeric">
                            <div class="d-flex justify-content-between mt-2"><span class="text-muted">Kembalian</span><b
                                    id="changeAmount" class="fs-5">Rp 0</b></div>
                        </div>
                        <div class="col-12 d-none" id="nonCashInfo">
                            <div class="alert alert-info mb-0 small"><i class="bi bi-info-circle me-1"></i>Pastikan
                                pembayaran non-tunai sudah diterima/terverifikasi sebelum menekan <b>Proses Pembayaran</b>.
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-link text-decoration-none" data-bs-dismiss="modal">Kembali</button>
                    <button class="btn btn-primary px-4" id="btnProcessPay"><i class="bi bi-check2-circle me-1"></i>Proses
                        Pembayaran</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal: sukses -->
    <div class="modal fade" id="successModal" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content text-center p-4">
                <div class="success-check"><i class="bi bi-check-lg"></i></div>
                <h5 class="fw-bold mb-1">Pembayaran Berhasil</h5>
                <div class="text-muted small mb-2" id="successNota"></div>
                <div class="fs-4 fw-bold" id="successTotal"></div>
                <div class="mb-3" id="successChange"></div>
                <a href="#" target="_blank" class="btn btn-soft w-100 mb-2" id="btnPrint"><i
                        class="bi bi-printer me-1"></i>Cetak Struk</a>
                <button class="btn btn-primary w-100" id="btnNewTrx">Transaksi Baru</button>
            </div>
        </div>
    </div>
<?php endif; ?>
<?php
if ($shift) {
    $inlineScript = '<script>window.POS_DATA = ' . json_encode($posData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';
    $extraScripts = ['assets/js/kasir.js?v=1'];
}
include __DIR__ . '/includes/layout_bottom.php';
