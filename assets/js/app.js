/* Helper umum aplikasi Pudjangga Cafe */
const PJ = {
    csrf: document.querySelector('meta[name="csrf-token"]')?.content || '',

    rupiah(n) {
        n = Math.round(Number(n) || 0);
        return 'Rp ' + n.toLocaleString('id-ID');
    },

    num(v) {
        if (typeof v === 'number') return v;
        return Number(String(v || '').replace(/[^0-9]/g, '')) || 0;
    },

    esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    },

    async api(action, payload = {}, url = 'api.php') {
        const res = await fetch(url + '?action=' + encodeURIComponent(action), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': PJ.csrf },
            body: JSON.stringify(payload),
            credentials: 'same-origin'
        });
        let data;
        try { data = await res.json(); } catch (e) { throw new Error('Respon server tidak valid (' + res.status + ')'); }
        if (!res.ok || data.ok === false) throw new Error(data.message || 'Terjadi kesalahan');
        return data;
    },

    toast(msg, type = 'success') {
        const area = document.getElementById('toastArea');
        if (!area) { alert(msg); return; }
        const icon = { success: 'bi-check-circle-fill', danger: 'bi-x-circle-fill', warning: 'bi-exclamation-triangle-fill', info: 'bi-info-circle-fill' }[type] || 'bi-info-circle-fill';
        const el = document.createElement('div');
        el.className = 'toast align-items-center border-0 shadow';
        el.innerHTML = `<div class="d-flex"><div class="toast-body d-flex gap-2 align-items-center"><i class="bi ${icon} text-${type}"></i>${PJ.esc(msg)}</div><button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast"></button></div>`;
        area.appendChild(el);
        const t = new bootstrap.Toast(el, { delay: 3000 });
        t.show();
        el.addEventListener('hidden.bs.toast', () => el.remove());
    },

    /** Format input angka ribuan saat diketik */
    bindMoney(input) {
        input.addEventListener('input', () => {
            const n = PJ.num(input.value);
            input.value = n ? n.toLocaleString('id-ID') : '';
        });
    }
};

document.addEventListener('DOMContentLoaded', () => {
    // Sidebar mobile
    const sb = document.getElementById('sidebar');
    const bd = document.getElementById('sidebarBackdrop');
    document.getElementById('sidebarToggle')?.addEventListener('click', () => { sb.classList.add('show'); bd.classList.add('show'); });
    bd?.addEventListener('click', () => { sb.classList.remove('show'); bd.classList.remove('show'); });

    // Input uang otomatis berformat
    document.querySelectorAll('input[data-money]').forEach(PJ.bindMoney);

    // Konfirmasi aksi
    document.querySelectorAll('form[data-confirm]').forEach(f => {
        f.addEventListener('submit', e => { if (!confirm(f.dataset.confirm)) e.preventDefault(); });
    });

    // Polling pesanan masuk dari E-Menu (setiap 15 detik)
    const badge = document.getElementById('topPendingBadge');
    if (badge) {
        let last = Number(badge.textContent) || 0;
        setInterval(async () => {
            try {
                const d = await PJ.api('pending_count');
                if (d.count > last) {
                    PJ.toast('Ada ' + (d.count - last) + ' pesanan baru dari E-Menu', 'info');
                    document.dispatchEvent(new CustomEvent('pj:neworder'));
                }
                last = d.count;
                badge.textContent = d.count;
                badge.classList.toggle('d-none', d.count === 0);
                const side = document.getElementById('sidePendingBadge');
                if (side) side.textContent = d.count;
            } catch (e) { /* abaikan */ }
        }, 15000);
    }
});
