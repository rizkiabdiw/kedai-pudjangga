/* Modul Kasir (Point of Sale) */
document.addEventListener('DOMContentLoaded', () => {
    const D = window.POS_DATA;
    if (!D) return;

    const $ = id => document.getElementById(id);
    const modal = id => bootstrap.Modal.getOrCreateInstance($(id));

    const state = {
        orderId: null,
        noNota: null,
        namaPemesan: '',
        items: [],          // {menu_id, nama, harga, qty, diskon, catatan}
        pelanggan: null,    // {id, nama}
        tipe: 'dine_in',
        mejaId: 0,
        pajakAktif: !!D.pajak_default,
        catatan: '',
        cat: 0,
        search: ''
    };
    const TIPE = { dine_in: 'Makan di Tempat', take_away: 'Bungkus', delivery: 'Pesan Antar' };
    const LS_KEY = 'pj_pos_draft';

    /* ---------- Perhitungan ---------- */
    function totals() {
        let sub = 0, disc = 0;
        state.items.forEach(i => { sub += i.harga * i.qty; disc += i.diskon; });
        const dpp = sub - disc;
        const pajak = state.pajakAktif ? Math.round(dpp * D.pajak_persen / 100) : 0;
        return { sub, disc, pajak, total: dpp + pajak };
    }

    function saveDraft() {
        if (state.orderId) return; // pesanan tersimpan tidak perlu draft
        try {
            localStorage.setItem(LS_KEY, JSON.stringify({ items: state.items, pelanggan: state.pelanggan, tipe: state.tipe, mejaId: state.mejaId, pajakAktif: state.pajakAktif, catatan: state.catatan }));
        } catch (e) { /* abaikan */ }
    }
    function clearDraft() { try { localStorage.removeItem(LS_KEY); } catch (e) { } }

    /* ---------- Render ---------- */
    function renderProducts() {
        const q = state.search.toLowerCase();
        const list = D.products.filter(p => (state.cat === 0 || p.kategori_id === state.cat) && (!q || p.nama.toLowerCase().includes(q)));
        const grid = $('productGrid');
        if (!list.length) {
            grid.innerHTML = '<div class="empty-state" style="grid-column:1/-1"><i class="bi bi-search"></i><h3>Produk tidak ditemukan</h3>Coba kata kunci atau kategori lain.</div>';
            return;
        }
        grid.innerHTML = list.map(p => {
            const inCart = state.items.filter(i => i.menu_id === p.id).reduce((a, b) => a + b.qty, 0);
            const img = p.img ? `<img class="p-img" src="${PJ.esc(p.img)}" alt="" loading="lazy">` : `<div class="p-img"><i class="bi bi-cup-hot"></i></div>`;
            return `<div class="product ${p.tersedia ? '' : 'disabled'}" data-id="${p.id}" title="${PJ.esc(p.nama)}">
                ${inCart ? `<span class="p-qty">${inCart}</span>` : ''}
                ${img}
                <div class="p-name">${PJ.esc(p.nama)}</div>
                <div class="p-price">${p.tersedia ? PJ.rupiah(p.harga) : 'Habis'}</div>
            </div>`;
        }).join('');
    }

    function renderCart() {
        const box = $('cartItems');
        if (!state.items.length) {
            box.innerHTML = '<div class="cart-empty"><i class="bi bi-basket"></i><div class="mt-2">Belum ada item.<br><small>Klik produk untuk menambahkan.</small></div></div>';
        } else {
            box.innerHTML = state.items.map((i, idx) => `
                <div class="cart-item" data-idx="${idx}">
                    <div class="ci-top"><span>${i.qty}× ${PJ.esc(i.nama)}</span><span>${PJ.rupiah(i.harga * i.qty)}</span></div>
                    ${i.diskon > 0 ? `<div class="ci-sub disc"><span>Diskon</span><span>- ${PJ.rupiah(i.diskon)}</span></div>` : ''}
                    ${i.catatan ? `<div class="ci-sub"><span><i class="bi bi-chat-left-text me-1"></i>${PJ.esc(i.catatan)}</span></div>` : ''}
                </div>`).join('');
        }
        const t = totals();
        $('grandTotalTop').textContent = PJ.rupiah(t.total);
        $('sumSubtotal').textContent = PJ.rupiah(t.sub);
        $('sumDiskon').textContent = '- ' + PJ.rupiah(t.disc);
        $('sumPajak').textContent = PJ.rupiah(t.pajak);
        $('sumTotal').textContent = PJ.rupiah(t.total);
        $('taxPct').textContent = state.pajakAktif ? D.pajak_persen : 0;
        $('customerLabel').textContent = state.pelanggan ? state.pelanggan.nama : (state.namaPemesan || 'Umum');
        let tl = TIPE[state.tipe];
        if (state.tipe === 'dine_in' && state.mejaId) {
            const m = D.meja.find(x => Number(x.id) === Number(state.mejaId));
            if (m) tl += ' · Meja ' + m.nomor;
        }
        $('typeLabel').textContent = tl;
        $('orderLabel').textContent = state.orderId ? 'Melanjutkan ' + state.noNota : 'Pesanan Baru';
        $('btnPay').disabled = !state.items.length;
        $('btnSave').disabled = !state.items.length;
        renderProducts();
        saveDraft();
    }

    /* ---------- Produk ---------- */
    $('productGrid').addEventListener('click', e => {
        const el = e.target.closest('.product');
        if (!el) return;
        const p = D.products.find(x => x.id === Number(el.dataset.id));
        if (!p || !p.tersedia) return;
        const exist = state.items.find(i => i.menu_id === p.id && !i.catatan && !i.diskon);
        if (exist) exist.qty = Math.min(999, exist.qty + 1);
        else state.items.push({ menu_id: p.id, nama: p.nama, harga: p.harga, qty: 1, diskon: 0, catatan: '' });
        renderCart();
    });
    $('catChips').addEventListener('click', e => {
        const c = e.target.closest('.chip');
        if (!c) return;
        document.querySelectorAll('#catChips .chip').forEach(x => { x.classList.remove('active'); x.querySelector('i')?.remove(); });
        c.classList.add('active');
        c.insertAdjacentHTML('afterbegin', '<i class="bi bi-check2 me-1"></i>');
        state.cat = Number(c.dataset.cat);
        renderProducts();
    });
    $('searchProduct').addEventListener('input', e => { state.search = e.target.value.trim(); renderProducts(); });

    /* ---------- Edit item ---------- */
    let editIdx = -1, discType = 'pct';
    function itemPreview() {
        const it = state.items[editIdx];
        if (!it) return;
        const qty = Math.max(1, Math.min(999, parseInt($('itemQty').value) || 1));
        const gross = it.harga * qty;
        let d = Number($('itemDisc').value) || 0;
        d = discType === 'pct' ? Math.round(gross * Math.min(100, Math.max(0, d)) / 100) : Math.min(gross, Math.max(0, Math.round(d)));
        $('itemSubtotal').textContent = PJ.rupiah(gross - d);
        return { qty, d };
    }
    $('cartItems').addEventListener('click', e => {
        const el = e.target.closest('.cart-item');
        if (!el) return;
        editIdx = Number(el.dataset.idx);
        const it = state.items[editIdx];
        $('itemTitle').textContent = it.nama + ' - ' + PJ.rupiah(it.harga);
        $('itemQty').value = it.qty;
        discType = 'rp';
        document.querySelectorAll('#discType button').forEach(b => b.classList.toggle('active', b.dataset.type === 'rp'));
        $('itemDisc').value = it.diskon;
        $('itemNote').value = it.catatan;
        itemPreview();
        modal('itemModal').show();
    });
    $('qtyMinus').onclick = () => { $('itemQty').value = Math.max(1, (parseInt($('itemQty').value) || 1) - 1); itemPreview(); };
    $('qtyPlus').onclick = () => { $('itemQty').value = Math.min(999, (parseInt($('itemQty').value) || 1) + 1); itemPreview(); };
    $('itemQty').oninput = itemPreview;
    $('itemDisc').oninput = itemPreview;
    $('discType').addEventListener('click', e => {
        const b = e.target.closest('button');
        if (!b) return;
        discType = b.dataset.type;
        document.querySelectorAll('#discType button').forEach(x => x.classList.toggle('active', x === b));
        $('itemDisc').value = 0;
        itemPreview();
    });
    $('itemSave').onclick = () => {
        const r = itemPreview();
        const it = state.items[editIdx];
        if (!it || !r) return;
        it.qty = r.qty; it.diskon = r.d; it.catatan = $('itemNote').value.trim().slice(0, 255);
        modal('itemModal').hide();
        renderCart();
    };
    $('itemDelete').onclick = () => {
        state.items.splice(editIdx, 1);
        modal('itemModal').hide();
        renderCart();
    };

    /* ---------- Pelanggan ---------- */
    function renderCustomers() {
        const q = $('custSearch').value.trim().toLowerCase();
        const list = D.pelanggan.filter(c => !q || c.nama.toLowerCase().includes(q) || (c.telepon || '').includes(q));
        $('custList').innerHTML = list.length ? list.map(c => `
            <div class="cust-item ${state.pelanggan && Number(state.pelanggan.id) === Number(c.id) ? 'active' : ''}" data-id="${c.id}">
                <span class="avatar">${PJ.esc(c.nama.charAt(0).toUpperCase())}</span>
                <div class="flex-grow-1"><b>${PJ.esc(c.nama)}</b> ${Number(c.member) ? '<span class="badge badge-soft-info ms-1">Member</span>' : ''}
                    <div class="small text-muted">${c.telepon ? '<i class="bi bi-telephone me-1"></i>' + PJ.esc(c.telepon) : ''} ${c.email ? '<i class="bi bi-envelope ms-2 me-1"></i>' + PJ.esc(c.email) : ''}</div></div>
                ${state.pelanggan && Number(state.pelanggan.id) === Number(c.id) ? '<i class="bi bi-check-lg text-primary fs-5"></i>' : ''}
            </div>`).join('') : '<div class="text-center text-muted py-4">Pelanggan tidak ditemukan.</div>';
    }
    function custView(form) {
        $('custListView').classList.toggle('d-none', form);
        $('custFootList').classList.toggle('d-none', form);
        $('custFormView').classList.toggle('d-none', !form);
        $('custFootForm').classList.toggle('d-none', !form);
        $('custBack').classList.toggle('d-none', !form);
        $('custTitle').textContent = form ? 'Tambah Pelanggan Baru' : 'Pilih Pelanggan';
    }
    $('customerModal').addEventListener('show.bs.modal', () => { custView(false); $('custSearch').value = ''; renderCustomers(); });
    $('custSearch').oninput = renderCustomers;
    $('custList').addEventListener('click', e => {
        const el = e.target.closest('.cust-item');
        if (!el) return;
        const c = D.pelanggan.find(x => Number(x.id) === Number(el.dataset.id));
        state.pelanggan = { id: Number(c.id), nama: c.nama };
        modal('customerModal').hide();
        renderCart();
    });
    $('custClear').onclick = () => { state.pelanggan = null; modal('customerModal').hide(); renderCart(); };
    $('custNew').onclick = () => { ['cNama', 'cTelp', 'cEmail'].forEach(i => $(i).value = ''); $('cMember').checked = false; custView(true); $('cNama').focus(); };
    $('custBack').onclick = () => custView(false);
    $('custSave').onclick = async () => {
        const btn = $('custSave');
        btn.disabled = true;
        try {
            const r = await PJ.api('add_pelanggan', { nama: $('cNama').value, telepon: $('cTelp').value, email: $('cEmail').value, member: $('cMember').checked });
            D.pelanggan.push(r.pelanggan);
            D.pelanggan.sort((a, b) => a.nama.localeCompare(b.nama));
            state.pelanggan = { id: r.pelanggan.id, nama: r.pelanggan.nama };
            modal('customerModal').hide();
            PJ.toast('Pelanggan ditambahkan');
            renderCart();
        } catch (e) { PJ.toast(e.message, 'danger'); }
        btn.disabled = false;
    };

    /* ---------- Tipe penjualan, pajak, catatan ---------- */
    function renderType() {
        document.querySelectorAll('#typeModal .option-card').forEach(c => c.classList.toggle('active', c.dataset.tipe === state.tipe));
        $('mejaWrap').classList.toggle('d-none', state.tipe !== 'dine_in');
        $('mejaSelect').value = String(state.mejaId || 0);
    }
    $('typeModal').addEventListener('show.bs.modal', renderType);
    document.querySelectorAll('#typeModal .option-card').forEach(c => c.addEventListener('click', () => { state.tipe = c.dataset.tipe; if (state.tipe !== 'dine_in') state.mejaId = 0; renderType(); renderCart(); }));
    $('mejaSelect').onchange = e => { state.mejaId = Number(e.target.value); renderCart(); };
    $('taxModal').addEventListener('show.bs.modal', () => { $('taxSwitch').checked = state.pajakAktif; });
    $('taxSwitch').onchange = e => { state.pajakAktif = e.target.checked; renderCart(); };
    $('noteModal').addEventListener('show.bs.modal', () => { $('orderNote').value = state.catatan; });
    $('orderNote').oninput = e => { state.catatan = e.target.value.slice(0, 255); saveDraft(); };

    $('btnClearCart').onclick = e => {
        e.preventDefault();
        if (!state.items.length || confirm('Kosongkan semua item di keranjang?')) resetState();
    };

    function payload(extra = {}) {
        return Object.assign({
            order_id: state.orderId,
            items: state.items.map(i => ({ menu_id: i.menu_id, qty: i.qty, diskon: i.diskon, catatan: i.catatan })),
            pelanggan_id: state.pelanggan ? state.pelanggan.id : null,
            tipe: state.tipe,
            meja_id: state.mejaId || null,
            pajak_aktif: state.pajakAktif,
            catatan: state.catatan
        }, extra);
    }

    function resetState() {
        Object.assign(state, { orderId: null, noNota: null, namaPemesan: '', items: [], pelanggan: null, tipe: 'dine_in', mejaId: 0, pajakAktif: !!D.pajak_default, catatan: '' });
        clearDraft();
        if (location.search) history.replaceState(null, '', 'kasir.php');
        renderCart();
    }

    /* ---------- Simpan pesanan (open bill) ---------- */
    $('btnSave').onclick = async () => {
        if (!state.items.length) return;
        const btn = $('btnSave');
        btn.disabled = true;
        try {
            const r = await PJ.api('save_order', payload());
            PJ.toast(r.message);
            resetState();
        } catch (e) { PJ.toast(e.message, 'danger'); btn.disabled = false; }
    };

    /* ---------- Pembayaran ---------- */
    let metode = 'tunai', cash = 0;
    function quickAmounts(total) {
        const set = new Set([total]);
        [5000, 10000, 20000, 50000, 100000].forEach(s => { const v = Math.ceil(total / s) * s; if (v > total) set.add(v); });
        return [...set].sort((a, b) => a - b).slice(0, 4);
    }
    function renderPay() {
        const t = totals().total;
        $('payTotal').textContent = PJ.rupiah(t);
        document.querySelectorAll('#payMethods .pay-opt').forEach(b => b.classList.toggle('active', b.dataset.m === metode));
        const isCash = metode === 'tunai';
        $('cashWrap').classList.toggle('d-none', !isCash);
        $('cashLabel').classList.toggle('d-none', !isCash);
        $('nonCashInfo').classList.toggle('d-none', isCash);
        $('quickCash').innerHTML = quickAmounts(t).map((v, i) =>
            `<button type="button" class="pay-opt px-3 ${cash === v ? 'active' : ''}" data-v="${v}">${i === 0 ? 'Uang Pas' : PJ.rupiah(v)}</button>`).join('');
        const change = cash - t;
        $('changeAmount').textContent = change >= 0 ? PJ.rupiah(change) : 'Kurang ' + PJ.rupiah(-change);
        $('changeAmount').className = 'fs-5 ' + (change >= 0 ? 'text-success' : 'text-danger');
        $('btnProcessPay').disabled = isCash && cash < t;
    }
    $('btnPay').onclick = () => {
        if (!state.items.length) return;
        metode = 'tunai';
        cash = totals().total;
        $('cashInput').value = '';
        renderPay();
        modal('payModal').show();
    };
    $('payMethods').addEventListener('click', e => { const b = e.target.closest('.pay-opt'); if (!b) return; metode = b.dataset.m; renderPay(); });
    $('quickCash').addEventListener('click', e => { const b = e.target.closest('.pay-opt'); if (!b) return; cash = Number(b.dataset.v); $('cashInput').value = ''; renderPay(); });
    $('cashInput').addEventListener('input', e => {
        const n = PJ.num(e.target.value);
        e.target.value = n ? n.toLocaleString('id-ID') : '';
        cash = n;
        renderPay();
    });
    $('btnProcessPay').onclick = async () => {
        const btn = $('btnProcessPay');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Memproses…';
        try {
            const r = await PJ.api('pay_order', payload({ metode, bayar: metode === 'tunai' ? cash : 0 }));
            modal('payModal').hide();
            $('successNota').textContent = r.no_nota + ' · ' + r.metode;
            $('successTotal').textContent = PJ.rupiah(r.total);
            $('successChange').innerHTML = r.kembali > 0 ? `Kembalian <b class="text-success">${PJ.rupiah(r.kembali)}</b>` : '';
            $('btnPrint').href = 'nota.php?id=' + r.order_id + '&print=1';
            resetState();
            modal('successModal').show();
        } catch (e) {
            PJ.toast(e.message, 'danger');
        }
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i>Proses Pembayaran';
    };
    $('btnNewTrx').onclick = () => modal('successModal').hide();

    /* ---------- Inisialisasi ---------- */
    if (D.order) {
        const o = D.order;
        Object.assign(state, {
            orderId: o.id, noNota: o.no_nota, items: o.items, pelanggan: o.pelanggan,
            tipe: o.tipe, mejaId: o.meja_id || 0, pajakAktif: o.pajak_aktif, catatan: o.catatan || ''
        });
        state.namaPemesan = o.nama_pemesan || '';
        PJ.toast('Melanjutkan pesanan ' + o.no_nota + (o.nama_pemesan ? ' (' + o.nama_pemesan + ')' : ''), 'info');
    } else {
        try {
            const d = JSON.parse(localStorage.getItem(LS_KEY) || 'null');
            if (d && Array.isArray(d.items)) {
                // hanya pulihkan item yang masih ada & tersedia
                d.items = d.items.filter(i => D.products.some(p => p.id === i.menu_id && p.tersedia));
                d.items.forEach(i => { const p = D.products.find(x => x.id === i.menu_id); i.harga = p.harga; i.nama = p.nama; });
                Object.assign(state, d);
            }
        } catch (e) { /* abaikan */ }
    }
    renderCart();
});
