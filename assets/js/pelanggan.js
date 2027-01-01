/* =========================================================
   KEDAI PUDJANGGA — Halaman Pelanggan
   Mode 'meja'   : E-Menu QR (kirim pesanan ke kasir, status, ulasan Rasa & Tampilan)
   Mode 'online' : Toko Online (tunai / QRIS + unggah bukti)
   Data menu & peringkat SAW dikirim server lewat window.PJ
========================================================= */
(function () {
  "use strict";
  const D = window.PJ;
  const $ = (id) => document.getElementById(id);
  const rp = (n) => "Rp " + Math.round(Number(n) || 0).toLocaleString("id-ID");
  const esc = (s) =>
    String(s ?? "").replace(
      /[&<>"']/g,
      (c) =>
        ({
          "&": "&amp;",
          "<": "&lt;",
          ">": "&gt;",
          '"': "&quot;",
          "'": "&#39;",
        })[c],
    );
  const byId = {};
  D.products.forEach((p) => {
    byId[p.id] = p;
  });
  const CART_KEY = "pj_cart_" + D.mode + "_" + (D.meja ? D.meja.kode : "umum");
  const HERO_KEY = "pj_masuk_" + D.mode;

  /* ---------------- Toast ---------------- */
  function toast(msg, err) {
    const el = document.createElement("div");
    el.className = "toast" + (err ? " err" : "");
    el.textContent = (err ? "⚠ " : "✓ ") + msg;
    $("toastArea").appendChild(el);
    setTimeout(() => {
      el.style.transition = "opacity .3s";
      el.style.opacity = "0";
    }, 2300);
    setTimeout(() => el.remove(), 2700);
  }

  /* ---------------- Hero -> halaman menu ---------------- */
  function masuk() {
    document.body.classList.add("masuk");
    document.body.style.overflow = "";
    try {
      sessionStorage.setItem(HERO_KEY, "1");
    } catch (e) {}
  }
  let sudah = false;
  try {
    sudah = sessionStorage.getItem(HERO_KEY) === "1";
  } catch (e) {}
  if (sudah || location.hash) masuk();
  else document.body.style.overflow = "hidden";
  $("btnOrderHere").addEventListener("click", () => {
    masuk();
    window.scrollTo(0, 0);
  });

  /* ---------------- Keranjang ---------------- */
  let cart = {}; // menu_id -> {qty, catatan}
  try {
    const saved = JSON.parse(localStorage.getItem(CART_KEY) || "{}");
    Object.keys(saved).forEach((id) => {
      if (byId[id] && saved[id].qty > 0)
        cart[id] = {
          qty: Math.min(50, saved[id].qty | 0),
          catatan: String(saved[id].catatan || ""),
        };
    });
  } catch (e) {}
  const save = () => {
    try {
      localStorage.setItem(CART_KEY, JSON.stringify(cart));
    } catch (e) {}
  };
  const qtyOf = (id) => (cart[id] ? cart[id].qty : 0);
  function setQty(id, qty) {
    qty = Math.max(0, Math.min(50, qty));
    if (qty === 0) delete cart[id];
    else cart[id] = { qty, catatan: cart[id] ? cart[id].catatan : "" };
    save();
    render();
  }
  function totals() {
    let sub = 0,
      qty = 0;
    Object.keys(cart).forEach((id) => {
      sub += byId[id].harga * cart[id].qty;
      qty += cart[id].qty;
    });
    const tax = Math.round((sub * D.pajak) / 100);
    return { sub, tax, total: sub + tax, qty };
  }

  /* ---------------- Kartu menu ---------------- */
  function control(p) {
    const n = qtyOf(p.id);
    if (!n)
      return `<button class="add-btn" data-add="${p.id}" aria-label="Tambah ${esc(p.nama)}"><i class="bi bi-plus-lg"></i></button>`;
    return `<span class="stepper"><button data-dec="${p.id}" aria-label="Kurangi">−</button><span>${n}</span><button data-inc="${p.id}" aria-label="Tambah">+</button></span>`;
  }
  function rating(p) {
    return p.jml_nilai > 0
      ? `<span><i class="bi bi-star-fill"></i> ${p.rating.toFixed(1)} (${p.jml_nilai})</span>`
      : '<span><i class="bi bi-star"></i> Baru</span>';
  }
  function card(p, best) {
    const rk =
      best && p.rank
        ? `<span class="rank-badge ${p.rank <= 3 ? "r" + p.rank : ""}">#${p.rank}</span>`
        : "";
    const vb =
      best && p.v !== null
        ? `<span class="v-badge">V = ${p.v.toFixed(4)}</span>`
        : "";
    const tag =
      !best && p.rank && D.rekom.includes(p.id)
        ? `<span class="rec-tag">Terbaik #${p.rank}</span>`
        : "";
    return `<article class="menu-card">
            ${rk}${vb}
            <div class="menu-img">${p.img ? `<img src="${esc(p.img)}" alt="${esc(p.nama)}" loading="lazy">` : '<i class="bi bi-cup-hot"></i>'}</div>
            <div class="menu-body">
                <div class="menu-cat">${esc(p.kategori)}</div>
                <h3 class="menu-name">${esc(p.nama)} ${tag}</h3>
                <p class="menu-desc">${esc(p.deskripsi || "Disajikan segar untukmu.")}</p>
                <div class="menu-meta">${rating(p)}<span><i class="bi bi-clock"></i> ±${p.waktu} mnt</span></div>
                <div class="menu-foot"><span class="menu-price">${rp(p.harga)}</span>${control(p)}</div>
            </div>
        </article>`;
  }

  let cat = 0,
    q = "";
  function renderBest() {
    const list = D.rekom.map((id) => byId[id]).filter(Boolean);
    $("bestGrid").innerHTML = list.length
      ? list.map((p) => card(p, true)).join("")
      : '<div class="empty-state"><i class="bi bi-stars"></i><b>Rekomendasi belum tersedia</b><br>Data penilaian menu belum lengkap.</div>';
  }
  function renderMenu() {
    const s = q.toLowerCase();
    const list = D.products.filter(
      (p) =>
        (cat === 0 || p.kategori_id === cat) &&
        (!s ||
          p.nama.toLowerCase().includes(s) ||
          p.deskripsi.toLowerCase().includes(s)),
    );
    $("menuGrid").innerHTML = list.length
      ? list.map((p) => card(p, false)).join("")
      : '<div class="empty-state"><i class="bi bi-search"></i><b>Menu tidak ditemukan</b><br>Coba kata kunci atau kategori lain.</div>';
  }
  function renderCart() {
    const t = totals();
    $("cartCount").textContent = t.qty;
    $("sumLabel").textContent = `Subtotal (${t.qty} item)`;
    $("sSub").textContent = rp(t.sub);
    $("sTax").textContent = rp(t.tax);
    $("sTaxRow").hidden = !(D.pajak > 0);
    ["sTotal", "sTotal2", "sTotal3", "qrisTotal"].forEach((id) => {
      if ($(id)) $(id).textContent = rp(t.total);
    });
    $("toStep2").disabled = t.qty === 0;
    const ids = Object.keys(cart);
    $("cartList").innerHTML = ids.length
      ? ids
          .map((id) => {
            const p = byId[id];
            return `<div class="cart-item">
                <div class="cart-thumb">${p.img ? `<img src="${esc(p.img)}" alt="">` : '<i class="bi bi-cup-hot"></i>'}</div>
                <div class="cart-info"><b>${esc(p.nama)}</b><span class="p">${rp(p.harga)}</span>
                    <input data-note="${id}" maxlength="255" placeholder="Catatan item (opsional)" value="${esc(cart[id].catatan)}"></div>
                <span class="stepper"><button data-dec="${id}">−</button><span>${cart[id].qty}</span><button data-inc="${id}">+</button></span>
            </div>`;
          })
          .join("")
      : '<div class="cart-empty"><i class="bi bi-bag"></i>Keranjang masih kosong.<br>Yuk pilih menu favoritmu!</div>';
    if (!ids.length && curStep > 1) goStep(1);
  }
  function render() {
    renderBest();
    renderMenu();
    renderCart();
  }

  /* ---------------- Tab & navigasi ---------------- */
  function setTab(tab) {
    document
      .querySelectorAll(".tab-btn")
      .forEach((b) => b.classList.toggle("active", b.dataset.tab === tab));
    $("bestPane").hidden = tab !== "best";
    $("menuPane").hidden = tab !== "menu";
  }
  function setNav(el) {
    document
      .querySelectorAll(".navbar-menu .nav-link")
      .forEach((a) => a.classList.toggle("active", a === el));
  }
  document.addEventListener("click", (e) => {
    const go = e.target.closest("[data-tab-go]");
    if (go) {
      e.preventDefault();
      masuk();
      setTab(go.dataset.tabGo);
      if (go.classList.contains("nav-link")) setNav(go);
      $("menuSection").scrollIntoView({ behavior: "smooth" });
      return;
    }
    const sc = e.target.closest("[data-scroll]");
    if (sc) {
      e.preventDefault();
      const target =
        sc.dataset.scroll === "beranda" ? document.body : $(sc.dataset.scroll);
      if (sc.classList.contains("nav-link")) setNav(sc);
      if (sc.dataset.scroll === "beranda")
        window.scrollTo({ top: 0, behavior: "smooth" });
      else if (target) target.scrollIntoView({ behavior: "smooth" });
      return;
    }
    const tb = e.target.closest(".tab-btn");
    if (tb) {
      setTab(tb.dataset.tab);
      return;
    }
    const sb = e.target.closest(".sub-btn");
    if (sb) {
      document
        .querySelectorAll(".sub-btn")
        .forEach((x) => x.classList.toggle("active", x === sb));
      cat = Number(sb.dataset.cat);
      renderMenu();
      return;
    }
    const a = e.target.closest("[data-add],[data-inc],[data-dec]");
    if (a) {
      if (a.dataset.add) {
        setQty(a.dataset.add, 1);
        toast(byId[a.dataset.add].nama + " ditambahkan!");
        $("btnCart").classList.remove("bump");
        void $("btnCart").offsetWidth;
        $("btnCart").classList.add("bump");
      } else if (a.dataset.inc) setQty(a.dataset.inc, qtyOf(a.dataset.inc) + 1);
      else setQty(a.dataset.dec, qtyOf(a.dataset.dec) - 1);
    }
  });
  $("cari").addEventListener("input", (e) => {
    q = e.target.value.trim();
    renderMenu();
  });
  document.addEventListener("change", (e) => {
    const n = e.target.closest("[data-note]");
    if (n && cart[n.dataset.note]) {
      cart[n.dataset.note].catatan = n.value.slice(0, 255);
      save();
    }
  });

  /* ---------------- Carousel ---------------- */
  (function () {
    const track = $("carouselTrack");
    const dots = Array.from(document.querySelectorAll(".carousel-dot"));
    const n = dots.length;
    let i = 0,
      timer;
    function go(k) {
      i = (k + n) % n;
      track.style.transform = `translateX(-${i * 100}%)`;
      dots.forEach((d, j) => d.classList.toggle("active", j === i));
    }
    function auto() {
      clearInterval(timer);
      timer = setInterval(() => go(i + 1), 5000);
    }
    document.querySelectorAll("[data-slide]").forEach((b) =>
      b.addEventListener("click", () => {
        go(i + (b.dataset.slide === "next" ? 1 : -1));
        auto();
      }),
    );
    dots.forEach((d) =>
      d.addEventListener("click", () => {
        go(Number(d.dataset.dot));
        auto();
      }),
    );
    let x0 = null;
    track.addEventListener(
      "touchstart",
      (e) => {
        x0 = e.touches[0].clientX;
      },
      { passive: true },
    );
    track.addEventListener("touchend", (e) => {
      if (x0 === null) return;
      const dx = e.changedTouches[0].clientX - x0;
      if (Math.abs(dx) > 40) {
        go(i + (dx < 0 ? 1 : -1));
        auto();
      }
      x0 = null;
    });
    auto();
  })();

  /* About: slideshow foto kedai (bila ada) */
  (function () {
    const s = Array.from(document.querySelectorAll(".about-slide"));
    if (s.length < 2) return;
    let i = 0;
    setInterval(() => {
      s[i].classList.remove("active");
      i = (i + 1) % s.length;
      s[i].classList.add("active");
    }, 4000);
  })();

  /* ---------------- Drawer & langkah checkout ---------------- */
  let curStep = 1;
  const titles = {
    1: "Keranjang",
    2: "Detail Pesanan",
    3: "Metode Pembayaran",
  };
  function goStep(n) {
    curStep = n;
    document.querySelectorAll(".drawer-step").forEach((p) => {
      p.hidden = Number(p.dataset.pane) !== n;
    });
    document.querySelectorAll(".step").forEach((s) => {
      const k = Number(s.dataset.step);
      s.classList.toggle("active", k === n);
      s.classList.toggle("done", k < n);
    });
    $("drawerTitle").textContent = titles[n];
    $("cartDrawer").scrollTop = 0;
  }
  function openDrawer() {
    $("cartDrawer").classList.add("show");
    $("cartDrawer").setAttribute("aria-hidden", "false");
    $("drawerBackdrop").classList.add("show");
    document.body.style.overflow = "hidden";
  }
  function closeDrawer() {
    $("cartDrawer").classList.remove("show");
    $("cartDrawer").setAttribute("aria-hidden", "true");
    $("drawerBackdrop").classList.remove("show");
    document.body.style.overflow = "";
  }
  $("btnCart").addEventListener("click", () => {
    goStep(1);
    openDrawer();
  });
  $("drawerBackdrop").addEventListener("click", closeDrawer);
  document
    .querySelectorAll("[data-close-drawer]")
    .forEach((b) => b.addEventListener("click", closeDrawer));
  document
    .querySelectorAll("[data-back]")
    .forEach((b) =>
      b.addEventListener("click", () => goStep(Number(b.dataset.back))),
    );
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape") {
      closeDrawer();
      closeModals();
    }
  });

  try {
    $("custName").value = localStorage.getItem("pj_nama") || "";
  } catch (e) {}
  $("toStep2").addEventListener("click", () => {
    if (totals().qty) goStep(2);
  });
  function cekNama() {
    const nama = $("custName").value.trim();
    if (!nama) {
      $("custName").focus();
      toast("Isi nama pemesan terlebih dahulu", true);
      return null;
    }
    return nama;
  }
  function isDineIn() {
    return (
      ((document.querySelector("input[name=tipe]:checked") || {}).value ||
        "dine_in") === "dine_in"
    );
  }
  function syncMeja() {
    if ($("fldMeja")) $("fldMeja").hidden = !isDineIn();
  }
  document
    .querySelectorAll("input[name=tipe]")
    .forEach((r) => r.addEventListener("change", syncMeja));
  syncMeja();
  function cekMeja() {
    if (!$("mejaPilih") || !isDineIn()) return true;
    if ($("mejaPilih").value.trim()) return true;
    $("mejaPilih").focus();
    toast("Isi nomor meja terlebih dahulu", true);
    return false;
  }
  if ($("toStep3"))
    $("toStep3").addEventListener("click", () => {
      if (cekNama() && cekMeja()) goStep(3);
    });

  /* QRIS: tampilkan kotak QR + unggah bukti */
  document.querySelectorAll("input[name=metode]").forEach((r) =>
    r.addEventListener("change", () => {
      if ($("qrisBox"))
        $("qrisBox").hidden = !document.querySelector(
          "input[name=metode][value=qris]",
        ).checked;
    }),
  );
  if ($("bukti"))
    $("bukti").addEventListener("change", (e) => {
      const f = e.target.files[0];
      const img = $("buktiPreview");
      if (!f) {
        img.hidden = true;
        return;
      }
      if (f.size > 2 * 1024 * 1024) {
        toast("Ukuran bukti maksimal 2 MB", true);
        e.target.value = "";
        img.hidden = true;
        return;
      }
      img.src = URL.createObjectURL(f);
      img.hidden = false;
    });

  function itemsPayload() {
    return Object.keys(cart).map((id) => ({
      menu_id: Number(id),
      qty: cart[id].qty,
      catatan: cart[id].catatan,
    }));
  }
  async function kirim() {
    const nama = cekNama();
    if (!nama) {
      goStep(2);
      return;
    }
    const items = itemsPayload();
    if (!items.length) {
      toast("Keranjang masih kosong", true);
      goStep(1);
      return;
    }
    const btn = $("btnKirim");
    const label = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Mengirim…';
    try {
      let res;
      if (D.mode === "meja") {
        res = await fetch(D.api.order, {
          method: "POST",
          credentials: "same-origin",
          headers: {
            "Content-Type": "application/json",
            "X-CSRF-Token": D.csrf,
          },
          body: JSON.stringify({
            meja: D.meja ? D.meja.kode : "",
            nama,
            catatan: $("orderNote").value,
            items,
          }),
        });
      } else {
        const metode =
          (document.querySelector("input[name=metode]:checked") || {}).value ||
          "tunai";
        const fd = new FormData();
        fd.append("csrf", D.csrf);
        fd.append("nama", nama);
        fd.append(
          "tipe",
          (document.querySelector("input[name=tipe]:checked") || {}).value ||
            "dine_in",
        );
        fd.append("metode", metode);
        fd.append("catatan", $("orderNote").value);
        if ($("mejaPilih") && isDineIn())
          fd.append("meja", $("mejaPilih").value.trim());
        fd.append("cart", JSON.stringify(items));
        fd.append("meja", $("mejaPilih").value.trim());
        fd.append("cart", JSON.stringify(items));
        if (metode === "qris") {
          const f = $("bukti") && $("bukti").files[0];
          if (!f)
            throw new Error("Unggah bukti pembayaran QRIS terlebih dahulu.");
          fd.append("bukti", f);
        }
        res = await fetch(D.api.order, {
          method: "POST",
          credentials: "same-origin",
          body: fd,
        });
      }
      const d = await res
        .json()
        .catch(() => ({ ok: false, message: "Respon server tidak valid" }));
      if (!res.ok || !d.ok)
        throw new Error(d.message || "Gagal mengirim pesanan");
      try {
        localStorage.setItem("pj_nama", nama);
      } catch (e) {}
      cart = {};
      save();
      $("orderNote").value = "";
      if (D.mode === "online") {
        location.href = D.api.sukses + "?no=" + encodeURIComponent(d.no_nota);
        return;
      }
      render();
      closeDrawer();
      goStep(1);
      $("doneNo").textContent = d.no_nota;
      openModal("doneModal");
      if (!D.pesananSaya.includes(d.no_nota)) D.pesananSaya.push(d.no_nota);
      pollStatus();
    } catch (err) {
      toast(err.message, true);
    }
    btn.disabled = false;
    btn.innerHTML = label;
  }
  if ($("btnKirim"))
    $("btnKirim").addEventListener("click", () => {
      if (D.bisaPesan) kirim();
    });

  /* ---------------- Modal ---------------- */
  function openModal(id) {
    $(id).hidden = false;
  }
  function closeModals() {
    document.querySelectorAll(".modal").forEach((m) => {
      m.hidden = true;
    });
  }
  document
    .querySelectorAll("[data-close-modal]")
    .forEach((b) => b.addEventListener("click", closeModals));
  document.querySelectorAll(".modal").forEach((m) =>
    m.addEventListener("click", (e) => {
      if (e.target === m) closeModals();
    }),
  );
  $("btnSawInfo").addEventListener("click", () => openModal("sawModal"));

  /* ---------------- Pesanan Saya (status) ---------------- */
  const STEPS = {
    menunggu: {
      label: "Menunggu konfirmasi kasir",
      icon: "bi-hourglass-split",
      cls: "warning",
    },
    disimpan: {
      label: "Diterima · sedang disiapkan",
      icon: "bi-fire",
      cls: "info",
    },
    lunas: {
      label: "Selesai · sudah dibayar",
      icon: "bi-check-circle-fill",
      cls: "success",
    },
    batal: {
      label: "Pesanan ditolak / dibatalkan",
      icon: "bi-x-circle-fill",
      cls: "danger",
    },
  };
  let orderMap = {};
  async function pollStatus() {
    if (!D.pesananSaya.length) return;
    try {
      const res = await fetch(D.api.status, { credentials: "same-origin" });
      const d = await res.json();
      const orders = (d.ok && d.orders) || [];
      $("myOrdersSection").classList.toggle("d-none", !orders.length);
      $("btnMyOrders").classList.toggle("d-none", !orders.length);
      $("ordersCount").textContent =
        orders.filter((o) => o.status === "menunggu" || o.status === "disimpan")
          .length || orders.length;
      orderMap = {};
      orders.forEach((o) => {
        orderMap[o.no_nota] = o;
      });
      $("myOrders").innerHTML = orders
        .map((o) => {
          const s = STEPS[o.status] || STEPS.menunggu;
          let ulas = "";
          if (o.status === "lunas" && o.items && o.items.length) {
            ulas = o.items.every((i) => i.rasa && i.tampilan)
              ? `<button class="rate-btn done" data-rate="${esc(o.no_nota)}"><i class="bi bi-star-fill" style="color:#e0a526"></i> Sudah diulas · ubah</button>`
              : `<button class="rate-btn" data-rate="${esc(o.no_nota)}"><i class="bi bi-chat-heart"></i> Beri Ulasan</button>`;
            ('<div class="rate-wait"><i class="bi bi-star"></i> Beri bintang Rasa &amp; Tampilan setelah pesanan dibayar di kasir</div>');
          }
          return `<div class="order-card">
                    <span class="oi ${s.cls}"><i class="bi ${s.icon}"></i></span>
                    <div class="ob"><b>${esc(o.no_nota)}</b><span class="src">${o.sumber === "online" ? "Toko Online" : "E-Menu Meja"}</span>
                        <div class="st">${s.label}</div>${o.alasan ? `<div class="src">${esc(o.alasan)}</div>` : ""}${ulas}</div>
                    <div class="oprice">${rp(o.total)}</div>
                </div>`;
        })
        .join("");
    } catch (e) {}
  }
  $("btnMyOrders").addEventListener("click", () => {
    masuk();
    $("myOrdersSection").scrollIntoView({ behavior: "smooth" });
  });

  /* ---------------- Ulasan: Rasa & Tampilan (1-5) + komentar ---------------- */
  const RATE_LABELS = [
    "Sangat Kurang",
    "Kurang",
    "Cukup",
    "Baik",
    "Sangat Baik",
  ];
  let rate = null;
  function starLine(idx, field, label, val) {
    const stars = [1, 2, 3, 4, 5]
      .map(
        (n) =>
          `<button type="button" data-star="${n}" class="${n <= val ? "on" : ""}" aria-label="${n} bintang"><i class="bi ${n <= val ? "bi-star-fill" : "bi-star"}"></i></button>`,
      )
      .join("");
    return `<div class="rt-line"><span class="rt-label">${label}</span><div class="rt-stars" data-idx="${idx}" data-field="${field}">${stars}</div><span class="rt-word">${val ? RATE_LABELS[val - 1] : "Belum dipilih"}</span></div>`;
  }
  function renderRate() {
    $("rateNo").textContent = rate.no_nota;
    $("rateList").innerHTML = rate.items
      .map(
        (it, idx) => `
            <div class="rt-item"><b>${esc(it.nama)}</b>
                ${starLine(idx, "rasa", "Rasa", it.rasa)}
                ${starLine(idx, "tampilan", "Tampilan", it.tampilan)}
                <textarea rows="2" maxlength="255" data-komentar="${idx}" placeholder="Tulis ulasan singkat (opsional)">${esc(it.komentar)}</textarea>
            </div>`,
      )
      .join("");
  }
  document.addEventListener("click", (e) => {
    const open = e.target.closest("[data-rate]");
    if (open) {
      const o = orderMap[open.dataset.rate];
      if (!o) return;
      rate = {
        no_nota: o.no_nota,
        items: o.items.map((i) => ({
          menu_id: i.menu_id,
          nama: i.nama,
          rasa: i.rasa || 0,
          tampilan: i.tampilan || 0,
          komentar: i.komentar || "",
        })),
      };
      renderRate();
      openModal("rateModal");
      return;
    }
    const st = e.target.closest("#rateList [data-star]");
    if (st && rate) {
      const grp = st.closest(".rt-stars");
      rate.items[Number(grp.dataset.idx)][grp.dataset.field] = Number(
        st.dataset.star,
      );
      renderRate();
    }
  });
  document.addEventListener("input", (e) => {
    const t = e.target.closest("#rateList [data-komentar]");
    if (t && rate) rate.items[Number(t.dataset.komentar)].komentar = t.value;
  });
  $("btnRateSave").addEventListener("click", async () => {
    if (!rate) return;
    const sebagian = rate.items.find((i) => i.rasa >= 1 !== i.tampilan >= 1);
    if (sebagian) {
      toast(
        `Lengkapi bintang Rasa dan Tampilan untuk "${sebagian.nama}"`,
        true,
      );
      return;
    }
    const nilai = rate.items
      .filter((i) => i.rasa >= 1 && i.tampilan >= 1)
      .map((i) => ({
        menu_id: i.menu_id,
        rasa: i.rasa,
        tampilan: i.tampilan,
        komentar: i.komentar.trim(),
      }));
    if (!nilai.length) {
      toast("Pilih bintang Rasa dan Tampilan minimal untuk satu menu", true);
      return;
    }
    const btn = $("btnRateSave");
    btn.disabled = true;
    try {
      const res = await fetch(D.api.nilai, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/json", "X-CSRF-Token": D.csrf },
        body: JSON.stringify({ no_nota: rate.no_nota, nilai }),
      });
      const d = await res
        .json()
        .catch(() => ({ ok: false, message: "Respon server tidak valid" }));
      if (!res.ok || !d.ok)
        throw new Error(d.message || "Gagal mengirim ulasan");
      closeModals();
      toast("Terima kasih atas ulasannya!");
      pollStatus();
    } catch (err) {
      toast(err.message, true);
    }
    btn.disabled = false;
  });

  render();
  pollStatus();
  setInterval(pollStatus, 10000);
})();
