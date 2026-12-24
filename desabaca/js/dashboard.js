/* DesaBaca — Dashboard Super Admin: render UI dari DASHBOARD_DATA */
(() => {
  const d = window.DASHBOARD_DATA;
  const $ = (s) => document.querySelector(s);
  const fmt = (n) => Number(n || 0).toLocaleString("id-ID");
  const dec = (n) => String(n).replace(".", ",");
  const esc = (s) =>
    String(s ?? "")
      .replace(/&/g, "&amp;")
      .replace(/"/g, "&quot;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;");
  const icon = (name, cls = "size-5 stroke-2") =>
    `<re-icon icon="${name}" class="${cls}"></re-icon>`;

  const activeTab = d.activeTab || "ringkasan";

  /* Header & navigasi */
  const titleEl = $("#title");
  const subEl = $("#sub");
  if (titleEl) titleEl.textContent = d.page.title;
  if (subEl) subEl.textContent = d.page.subtitle;

  const unameEl = $("#uname");
  const umailEl = $("#umail");
  const avatarEl = $("#avatar");
  if (unameEl) unameEl.textContent = d.admin.name;
  if (umailEl) umailEl.textContent = d.admin.email;
  if (avatarEl) {
    avatarEl.textContent = d.admin.name
      .trim()
      .split(/\s+/)
      .map((w) => w[0] || "")
      .slice(0, 2)
      .join("")
      .toUpperCase();
  }

  const tabsEl = $("#tabs");
  if (tabsEl) {
    tabsEl.innerHTML = d.nav
      .map((n) => {
        const href = n.href || "dashboard.php";
        const isCurrent = n.id ? n.id === activeTab : Boolean(n.active);
        return `<a href="${esc(href)}" class="d-tab"${isCurrent ? ' aria-current="page"' : ""}>${esc(n.label)}</a>`;
      })
      .join("");
  }

  /* KPI */
  const kpisEl = $("#kpis");
  if (kpisEl && Array.isArray(d.kpis)) {
    kpisEl.innerHTML = d.kpis
      .map((k, i) => {
        const prev = Number(k.previous || 0);
        const val = Number(k.value || 0);
        const pct = prev > 0 ? (Math.abs(val - prev) / prev) * 100 : val > 0 ? 100 : 0;
        const chip = `${val >= prev ? "↑" : "↓"} ${dec(pct.toFixed(1))}%`;
        return `<article class="d-kpi ${i === 0 ? "d-kpi--primary" : ""}">
          <div class="flex items-start justify-between gap-3">
            <div>
              <p class="d-kpi__label">${esc(k.label)}</p>
              <div class="mt-2 flex flex-wrap items-center gap-2">
                <span class="d-kpi__val">${fmt(val)}</span>
                <span class="d-chip d-chip--${esc(k.tone || "neutral")}">${chip}</span>
              </div>
            </div>
            <span class="d-kpi__ic d-kpi__ic--${i}">${icon(k.icon)}</span>
          </div>
          <p class="d-kpi__last">Bulan lalu: <b>${fmt(prev)}</b></p>
        </article>`;
      })
      .join("");
  }

  /* Grafik batang */
  const chartEl = $("#chart");
  if (chartEl && d.chart && Array.isArray(d.chart.labels) && d.chart.labels.length > 0) {
    const c = d.chart;
    const n = c.labels.length;
    const top = Math.max(1, Number(c.y?.max || 1));
    const step = Math.max(1, Number(c.y?.step || 1));
    const main = c.series[0]?.values || [];
    const ctitleEl = $("#ctitle");
    if (ctitleEl) ctitleEl.textContent = c.title;

    const tickCount = Math.floor(top / step) + 1;
    const ticks = Array.from({ length: tickCount }, (_, i) => i * step);
    chartEl.innerHTML = `<div style="--n:${n}">
      <div class="d-area">
        ${ticks.map((v) => `<div class="d-grid" style="bottom:${(v / top) * 100}%"><span>${v}</span></div>`).join("")}
        <div class="d-cols">
          ${c.labels
            .map(
              (l, i) =>
                `<button type="button" class="d-col" data-i="${i}" style="--h:${Math.min(100, ((main[i] || 0) / top) * 100)}%" aria-label="${esc(l)}: ${main[i] || 0} ${esc(c.series[0]?.name || "")}"><span class="d-track"></span><span class="d-fill"></span></button>`,
            )
            .join("")}
          <div class="d-tip" id="tip"></div>
        </div>
      </div>
      <div class="d-x">${c.labels.map((l) => `<span>${esc(l)}</span>`).join("")}</div>
    </div>`;

    const showTip = (i) => {
      document
        .querySelectorAll(".d-col")
        .forEach((el) => el.classList.toggle("is-active", +el.dataset.i === i));
      const tip = $("#tip");
      if (!tip) return;
      const val = main[i] || 0;
      tip.style.left = `${((i + 0.5) / n) * 100}%`;
      tip.style.bottom = `calc(${Math.min(100, (val / top) * 100)}% + 14px)`;
      tip.style.transform = `translateX(${i >= n - 1 ? "-85%" : i === 0 ? "-15%" : "-50%"})`;
      const yearLabel = (c.years && c.years[i]) || c.year || "";
      tip.innerHTML =
        `<b>${esc(c.labels[i])} ${esc(yearLabel)}</b>` +
        c.series
          .map((s) => `<p><i></i>${esc(s.name)}<b>${fmt(s.values[i] || 0)}</b></p>`)
          .join("");
    };

    ["mouseover", "focusin", "click"].forEach((ev) =>
      chartEl.addEventListener(ev, (e) => {
        const col = e.target.closest(".d-col");
        if (col) showTip(+col.dataset.i);
      }),
    );
    showTip(Math.min(Math.max(0, c.activeIndex ?? n - 1), n - 1));
  }

  /* Gauge segmen */
  const gaugeEl = $("#gauge");
  if (gaugeEl && d.gauge) {
    const g = d.gauge;
    const N = 14;
    const on = Math.round((Number(g.percent || 0) / 100) * N);
    let seg = "";
    for (let i = 0; i < N; i++) {
      const a = -84 + i * (168 / (N - 1));
      const t = i / Math.max(on - 1, 1);
      const fill =
        i < on
          ? `oklch(${(0.58 + 0.22 * t ** 2).toFixed(3)} ${(0.2188 - 0.12 * t ** 2).toFixed(3)} 258.9)`
          : "var(--muted)";
      seg += `<rect x="-11" y="-138" width="22" height="36" rx="7" fill="${fill}" transform="translate(150 156) rotate(${a.toFixed(1)})"/>`;
    }
    const gtitleEl = $("#gtitle");
    if (gtitleEl) gtitleEl.textContent = g.title;
    gaugeEl.innerHTML =
      `<svg viewBox="0 0 300 166" role="img" aria-label="${esc(g.title)}: ${dec(g.percent)}%">${seg}</svg>
      <div class="d-gauge__c"><b>${dec(g.percent)}%</b><span>${esc(g.label)}</span></div>`;
    const gstatsEl = $("#gstats");
    if (gstatsEl) {
      gstatsEl.innerHTML = g.stats
        .map(
          (s) =>
            `<div class="d-stat"><p>${esc(s.label)}</p><div><b>${esc(s.value)}</b><span class="d-tag ${s.dark ? "d-tag--dark" : ""}">${esc(s.tag)}</span></div></div>`,
        )
        .join("");
    }
  }

  /* Tabel kelola data (pengguna, buku, peminjaman) */
  const tablesEl = $("#tables");
  if (!tablesEl || !Array.isArray(d.tables)) return;

  const visibleTables =
    activeTab === "ringkasan"
      ? d.tables
      : d.tables.filter((t) => t.id === activeTab);

  if (visibleTables.length === 0) {
    tablesEl.innerHTML = "";
    return;
  }

  const hue = (s) =>
    230 + ([...String(s || "A")].reduce((a, ch) => a + ch.charCodeAt(0), 0) % 70);

  const rowHtml = (t, r) => {
    const acts = (t.actions[r.status] || t.actions.default || [])
      .map((a) => {
        const cls = `d-act ${a.tone ? "d-act--" + a.tone : ""}`;
        return `<button type="button" class="${cls}" data-action="${esc(a.action || "")}" data-table="${esc(t.id)}" data-id="${esc(String(r.id ?? ""))}" data-name="${esc(r.name)}" data-email="${esc(r.sub || "")}" data-role="${esc(r.role || "")}" data-status="${esc(r.status_raw || r.status || "")}" data-confirm="${esc(a.confirm || "")}" data-label="${esc(a.label)}" data-icon="${esc(a.icon || "trash")}">${icon(a.icon, "size-4 stroke-2")}${esc(a.label)}</button>`;
      })
      .join("");
    const firstChar = String(r.name || "?").trim().charAt(0).toUpperCase() || "?";
    return `<tr>
      <td><div class="flex items-center gap-3">
        <span class="d-tile" style="--h:${hue(r.name)}">${esc(firstChar)}</span>
        <div class="min-w-0"><p class="truncate font-medium max-w-xs">${esc(r.name)}</p><p class="muted truncate text-xs max-w-xs">${esc(r.sub)}</p></div>
      </div></td>
      <td class="d-mono">${esc(r.cells[0])}</td>
      ${r.cells
        .slice(1)
        .map((x) => `<td>${esc(x)}</td>`)
        .join("")}
      <td><span class="d-st d-st--${esc(r.status)}">${esc(d.statusLabel[r.status] || r.status)}</span></td>
      <td><div class="flex flex-wrap gap-1.5">${acts}</div></td>
    </tr>`;
  };

  /* Windowed pagination (maksimal ~7 item tombol + elipsis agar tidak pernah keluar dari card) */
  const pageWindow = (page, total) => {
    if (total <= 7) {
      return Array.from({ length: total }, (_, i) => i + 1);
    }
    const items = [1];
    let start = Math.max(2, page - 1);
    let end = Math.min(total - 1, page + 1);
    if (page <= 3) {
      start = 2;
      end = 4;
    } else if (page >= total - 2) {
      start = total - 3;
      end = total - 1;
    }
    if (start > 2) items.push("...");
    for (let p = start; p <= end; p++) items.push(p);
    if (end < total - 1) items.push("...");
    items.push(total);
    return items;
  };

  /* Pagination + pencarian + ukuran halaman */
  const SIZES = [10, 25, 50, 100];
  const norm = (v) => String(v ?? "").toLowerCase();
  const filtered = (t) => {
    const q = norm(t._q).trim();
    if (!q) return t.rows;
    return t.rows.filter((r) =>
      [
        r.name,
        r.sub,
        r.status,
        d.statusLabel[r.status],
        ...(r.cells || []),
      ].some((v) => norm(v).includes(q)),
    );
  };
  const per = (t) => t.pageSize || 10;
  const pages = (t) => Math.max(1, Math.ceil(filtered(t).length / per(t)));
  const rowsHtml = (t, page) => {
    const list = filtered(t);
    const start = (page - 1) * per(t);
    return (
      list
        .slice(start, start + per(t))
        .map((r) => rowHtml(t, r))
        .join("") ||
      `<tr><td class="d-empty" colspan="${t.columns.length}">Tidak ada data.</td></tr>`
    );
  };
  const sizeSelect = (t) =>
    `<label class="d-pager__size">Tampilkan <select class="d-size" data-size>${SIZES.map((n) => `<option value="${n}"${n === per(t) ? " selected" : ""}>${n}</option>`).join("")}</select></label>`;

  const pagerHtml = (t, page) => {
    const list = filtered(t);
    const total = Math.max(1, Math.ceil(list.length / per(t)));
    const btn = (p, label, opts = {}) =>
      `<button type="button" class="d-pager__btn" data-page="${p}"${opts.cur ? ' aria-current="page"' : ""}${opts.disabled ? " disabled" : ""}${opts.label ? ` aria-label="${opts.label}"` : ""}>${label}</button>`;
    const from = list.length ? (page - 1) * per(t) + 1 : 0;
    const to = Math.min(page * per(t), list.length);
    const nums = pageWindow(page, total).map((item) =>
      item === "..."
        ? `<span class="d-pager__dots" aria-hidden="true">&hellip;</span>`
        : btn(item, item, { cur: item === page }),
    );
    return `<div class="d-tfooter">
      <p class="d-pager__info">Menampilkan <b>${from}–${to}</b> dari <b>${list.length}</b> data</p>
      <div class="d-tfooter__right">${sizeSelect(t)}<nav class="d-pager" aria-label="Navigasi halaman ${esc(t.title)}">
        ${btn(page - 1, "&lsaquo;", { disabled: page <= 1, label: "Halaman sebelumnya" })}
        ${nums.join("")}
        ${btn(page + 1, "&rsaquo;", { disabled: page >= total, label: "Halaman berikutnya" })}
      </nav></div>
    </div>`;
  };

  tablesEl.innerHTML = visibleTables
    .map((t) => {
      t.pageSize = SIZES.includes(+t.pageSize) ? +t.pageSize : 10;
      t._q = t._q || "";
      t._page = 1;
      const params = new URLSearchParams(location.search);
      const searchParam = { pengguna: "q_pengguna", buku: "q_buku" }[t.id] || "";
      const keep = ["tab", "periode", "q_pengguna", "q_buku"].filter(
        (k) => k !== searchParam && params.get(k),
      );
      const keepInputs = keep
        .map((k) => `<input type="hidden" name="${esc(k)}" value="${esc(String(params.get(k)))}" />`)
        .join("");
      const searchField = searchParam
        ? `<form method="get" action="dashboard.php#t-${esc(t.id)}" class="flex items-center gap-2">
            ${keepInputs}
            <label class="d-search sm:w-56">
              <span class="sr-only">${esc(t.searchPlaceholder)}</span>
              ${icon("search")}
              <input type="search" name="${esc(searchParam)}" value="${esc(t._q)}" placeholder="${esc(t.searchPlaceholder)}" autocomplete="off" />
            </label>
          </form>`
        : `<label class="d-search sm:w-56">
            <span class="sr-only">${esc(t.searchPlaceholder)}</span>
            ${icon("search")}
            <input type="search" placeholder="${esc(t.searchPlaceholder)}" autocomplete="off" />
          </label>`;
      return `<section class="d-card" data-t="${esc(t.id)}" aria-labelledby="t-${esc(t.id)}">
      <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div>
          <h2 id="t-${esc(t.id)}" class="d-card__title">${esc(t.title)}</h2>
          <p class="muted mt-0.5 text-sm">${esc(t.subtitle)}</p>
        </div>
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
          ${searchField}
          ${t.add && t.add.action ? `<button type="button" class="d-btn d-btn--primary d-btn--sm" data-open="${esc(t.add.action)}"><span class="d-btn__ic">${icon(t.add.icon, "size-4 stroke-2")}</span>${esc(t.add.label)}</button>` : ""}
        </div>
      </div>
      <div class="d-twrap">
        <table class="d-table">
          <thead><tr>${t.columns.map((col) => `<th scope="col">${esc(col)}</th>`).join("")}</tr></thead>
          <tbody id="tb-${esc(t.id)}">${rowsHtml(t, 1)}</tbody>
        </table>
      </div>
      <div id="tf-${esc(t.id)}">${pagerHtml(t, 1)}</div>
    </section>`;
    })
    .join("");

  const renderTable = (t) => {
    const sec = document.querySelector(`[data-t="${t.id}"]`);
    if (!sec) return;
    const page = Math.min(Math.max(1, t._page || 1), pages(t));
    t._page = page;
    sec.querySelector(`#tb-${t.id}`).innerHTML = rowsHtml(t, page);
    sec.querySelector(`#tf-${t.id}`).innerHTML = pagerHtml(t, page);
  };

  tablesEl.addEventListener("click", (e) => {
    const b = e.target.closest("[data-page]");
    if (!b || b.disabled) return;
    const sec = b.closest("section");
    const t = d.tables.find((x) => x.id === sec.dataset.t);
    if (!t) return;
    t._page = +b.dataset.page;
    renderTable(t);
  });

  tablesEl.addEventListener("input", (e) => {
    const input = e.target.closest('input[type="search"]');
    if (!input) return;
    const sec = input.closest("section");
    const t = d.tables.find((x) => x.id === sec.dataset.t);
    if (!t) return;
    t._q = input.value;
    t._page = 1;
    renderTable(t);
  });

  tablesEl.addEventListener("change", (e) => {
    const sel = e.target.closest("[data-size]");
    if (!sel) return;
    const sec = sel.closest("section");
    const t = d.tables.find((x) => x.id === sec.dataset.t);
    if (!t) return;
    t.pageSize = +sel.value;
    t._page = 1;
    renderTable(t);
  });
})();
