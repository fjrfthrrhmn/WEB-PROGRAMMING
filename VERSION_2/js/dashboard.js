/* DesaBaca — Dashboard Super Admin: render UI dari DASHBOARD_DATA (taruh di scripts/dashboard.js) */
(() => {
  const d = window.DASHBOARD_DATA;
  const $ = (s) => document.querySelector(s);
  const fmt = (n) => n.toLocaleString("id-ID");
  const dec = (n) => String(n).replace(".", ",");
  const esc = (s) => String(s).replace(/&/g, "&amp;").replace(/"/g, "&quot;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
  const icon = (name, cls = "size-5 stroke-2") =>
    `<re-icon icon="${name}" class="${cls}"></re-icon>`;

  /* Header & navigasi */
  $("#title").textContent = d.page.title;
  $("#sub").textContent = d.page.subtitle;
  $("#uname").textContent = d.admin.name;
  $("#umail").textContent = d.admin.email;
  $("#avatar").textContent = d.admin.name
    .split(" ")
    .map((w) => w[0])
    .slice(0, 2)
    .join("");
  $("#tabs").innerHTML = d.nav
    .map(
      (n) =>
        `<a href="${n.href}" class="d-tab" ${n.active ? 'aria-current="page"' : ""}${n.comingSoon ? ` data-coming-soon="${esc(n.comingSoon)}"` : ""}>${n.label}</a>`,
    )
    .join("");

  /* KPI */
  $("#kpis").innerHTML = d.kpis
    .map((k, i) => {
      const pct = (Math.abs(k.value - k.previous) / k.previous) * 100;
      const chip = `${k.value >= k.previous ? "↑" : "↓"} ${dec(pct.toFixed(1))}%`;
      return `<article class="d-kpi ${i === 0 ? "d-kpi--primary" : ""}">
        <div class="flex items-start justify-between gap-3">
          <div>
            <p class="d-kpi__label">${k.label}</p>
            <div class="mt-2 flex flex-wrap items-center gap-2">
              <span class="d-kpi__val">${fmt(k.value)}</span>
              <span class="d-chip d-chip--${k.tone}">${chip}</span>
            </div>
          </div>
          <span class="d-kpi__ic d-kpi__ic--${i}">${icon(k.icon)}</span>
        </div>
        <p class="d-kpi__last">Bulan lalu: <b>${fmt(k.previous)}</b></p>
      </article>`;
    })
    .join("");

  /* Grafik batang */
  const c = d.chart,
    n = c.labels.length,
    top = c.y.max,
    main = c.series[0].values;
  $("#ctitle").textContent = c.title;
  $("#cperiod").textContent = c.periodLabel;
  const ticks = Array.from(
    { length: top / c.y.step + 1 },
    (_, i) => i * c.y.step,
  );
  $("#chart").innerHTML = `<div style="--n:${n}">
    <div class="d-area">
      ${ticks.map((v) => `<div class="d-grid" style="bottom:${(v / top) * 100}%"><span>${v}</span></div>`).join("")}
      <div class="d-cols">
        ${c.labels.map((l, i) => `<button type="button" class="d-col" data-i="${i}" style="--h:${(main[i] / top) * 100}%" aria-label="${l}: ${main[i]} ${c.series[0].name}"><span class="d-track"></span><span class="d-fill"></span></button>`).join("")}
        <div class="d-tip" id="tip"></div>
      </div>
    </div>
    <div class="d-x">${c.labels.map((l) => `<span>${l}</span>`).join("")}</div>
  </div>`;

  function showTip(i) {
    document
      .querySelectorAll(".d-col")
      .forEach((el) => el.classList.toggle("is-active", +el.dataset.i === i));
    const tip = $("#tip");
    tip.style.left = `${((i + 0.5) / n) * 100}%`;
    tip.style.bottom = `calc(${(main[i] / top) * 100}% + 14px)`;
    tip.style.transform = `translateX(${i >= n - 1 ? "-85%" : i === 0 ? "-15%" : "-50%"})`;
    tip.innerHTML =
      `<b>${c.labels[i]} ${c.year}</b>` +
      c.series
        .map((s) => `<p><i></i>${s.name}<b>${fmt(s.values[i])}</b></p>`)
        .join("");
  }
  ["mouseover", "focusin"].forEach((ev) =>
    $("#chart").addEventListener(ev, (e) => {
      const col = e.target.closest(".d-col");
      if (col) showTip(+col.dataset.i);
    }),
  );
  showTip(c.activeIndex);

  /* Gauge segmen */
  const g = d.gauge,
    N = 14,
    on = Math.round((g.percent / 100) * N);
  let seg = "";
  for (let i = 0; i < N; i++) {
    const a = -84 + i * (168 / (N - 1)),
      t = i / Math.max(on - 1, 1);
    const fill =
      i < on
        ? `oklch(${(0.58 + 0.22 * t ** 2).toFixed(3)} ${(0.2188 - 0.12 * t ** 2).toFixed(3)} 258.9)`
        : "var(--muted)";
    seg += `<rect x="-11" y="-138" width="22" height="36" rx="7" fill="${fill}" transform="translate(150 156) rotate(${a.toFixed(1)})"/>`;
  }
  $("#gtitle").textContent = g.title;
  $("#gauge").innerHTML =
    `<svg viewBox="0 0 300 166" role="img" aria-label="${g.title}: ${dec(g.percent)}%">${seg}</svg>
    <div class="d-gauge__c"><b>${dec(g.percent)}%</b><span>${g.label}</span></div>`;
  $("#gstats").innerHTML = g.stats
    .map(
      (s) =>
        `<div class="d-stat"><p>${s.label}</p><div><b>${s.value}</b><span class="d-tag ${s.dark ? "d-tag--dark" : ""}">${s.tag}</span></div></div>`,
    )
    .join("");

  /* Tabel kelola data (pengguna, buku, peminjaman) */
  const hue = (s) =>
    230 + ([...s].reduce((a, ch) => a + ch.charCodeAt(0), 0) % 70);
  const rowHtml = (t, r) => {
    const hasActions = !!t.actions;
    const acts = hasActions
      ? (t.actions[r.status] || t.actions.default || [])
          .map((a) => {
            const cls = `d-act ${a.tone ? "d-act--" + a.tone : ""}`;
            if (!a.action) {
              return `<button type="button" class="${cls}" data-coming-soon="${esc(a.comingSoon || "Belum Tersedia")}">${icon(a.icon, "size-4 stroke-2")}${a.label}</button>`;
            }
            return `<button type="button" class="${cls}" data-action="${esc(a.action)}" data-id="${esc(String(r.id ?? ""))}" data-name="${esc(r.name)}" data-email="${esc(r.sub || "")}" data-role="${esc(r.role || "")}" data-status="${esc(r.status_raw || r.status || "")}" data-confirm="${esc(a.confirm || "")}" data-label="${esc(a.label)}" data-icon="${esc(a.icon || "trash")}">${icon(a.icon, "size-4 stroke-2")}${a.label}</button>`;
          })
          .join("")
      : "";
    return `<tr>
      <td><div class="flex items-center gap-3">
        <span class="d-tile" style="--h:${hue(r.name)}">${r.name[0]}</span>
        <div class="min-w-0"><p class="truncate font-medium">${r.name}</p><p class="muted truncate text-xs">${r.sub}</p></div>
      </div></td>
      <td class="d-mono">${r.cells[0]}</td>
      ${r.cells
        .slice(1)
        .map((x) => `<td>${x}</td>`)
        .join("")}
      <td><span class="d-st d-st--${r.status}">${d.statusLabel[r.status]}</span></td>
      ${hasActions ? `<td><div class="flex gap-1.5">${acts}</div></td>` : ""}
    </tr>`;
  };

  /* Pagination + pencarian + ukuran halaman */
  const SIZES = [10, 30, 50, 100];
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
  const per = (t) => t.pageSize || 30;
  const pages = (t) => Math.max(1, Math.ceil(filtered(t).length / per(t)));
  const rowsHtml = (t, page) => {
    const list = filtered(t),
      start = (page - 1) * per(t);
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
    const list = filtered(t),
      total = Math.max(1, Math.ceil(list.length / per(t)));
    const btn = (p, label, opts = {}) =>
      `<button type="button" class="d-pager__btn" data-page="${p}"${opts.cur ? ' aria-current="page"' : ""}${opts.disabled ? " disabled" : ""}${opts.label ? ` aria-label="${opts.label}"` : ""}>${label}</button>`;
    const from = list.length ? (page - 1) * per(t) + 1 : 0,
      to = Math.min(page * per(t), list.length);
    const nums = Array.from({ length: total }, (_, i) =>
      btn(i + 1, i + 1, { cur: i + 1 === page }),
    );
    return `<div class="d-tfooter">
      <p class="d-pager__info">Menampilkan <b>${from}–${to}</b> dari <b>${list.length}</b> data</p>
      <div class="flex flex-wrap items-center gap-3">${sizeSelect(t)}<nav class="d-pager" aria-label="Navigasi halaman ${t.title}">
        ${btn(page - 1, "&lsaquo;", { disabled: page <= 1, label: "Halaman sebelumnya" })}
        ${nums.join("")}
        ${btn(page + 1, "&rsaquo;", { disabled: page >= total, label: "Halaman berikutnya" })}
      </nav></div>
    </div>`;
  };

  $("#tables").innerHTML = d.tables
    .map((t) => {
      t.pageSize = SIZES.includes(+t.pageSize) ? +t.pageSize : 30;
      t._q = t._q || "";
      t._page = 1;
      const params = new URLSearchParams(location.search);
      const searchParam = { pengguna: "q_pengguna", buku: "q_buku" }[t.id] || "";
      const keep = ["q_pengguna", "q_buku"].filter((k) => k !== searchParam && params.get(k));
      const keepInputs = keep.map((k) => `<input type="hidden" name="${k}" value="${esc(String(params.get(k)))}" />`).join("");
      const searchField = searchParam
        ? `<form method="get" action="dashboard.php#t-${t.id}" class="flex items-center gap-2">
            ${keepInputs}
            <label class="d-search sm:w-56">
              <span class="sr-only">${t.searchPlaceholder}</span>
              ${icon("search")}
              <input type="search" name="${searchParam}" value="${esc(t._q)}" placeholder="${t.searchPlaceholder}" autocomplete="off" />
            </label>
          </form>`
        : `<label class="d-search sm:w-56">
            <span class="sr-only">${t.searchPlaceholder}</span>
            ${icon("search")}
            <input type="search" placeholder="${t.searchPlaceholder}" autocomplete="off" />
          </label>`;
      return `<section class="d-card" data-t="${t.id}" aria-labelledby="t-${t.id}">
      <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div>
          <h2 id="t-${t.id}" class="d-card__title">${t.title}</h2>
          <p class="muted mt-0.5 text-sm">${t.subtitle}</p>
        </div>
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
          ${searchField}
          ${t.add ? `<button type="button" class="d-btn d-btn--primary d-btn--sm" ${t.add.action ? `data-open="${esc(t.add.action)}"` : ""}><span class="d-btn__ic">${icon(t.add.icon, "size-4 stroke-2")}</span>${t.add.label}</button>` : ""}
          ${t.viewAll ? `<a href="${t.viewAll.href}" class="d-btn d-btn--sm"><span class="d-btn__ic">${icon("arrow-right-up", "size-4 stroke-2")}</span>${t.viewAll.label}</a>` : ""}
        </div>
      </div>
      <div class="d-twrap">
        <table class="d-table">
          <thead><tr>${t.columns.map((col) => `<th scope="col">${col}</th>`).join("")}</tr></thead>
          <tbody id="tb-${t.id}">${rowsHtml(t, 1)}</tbody>
        </table>
      </div>
      <div id="tf-${t.id}">${pagerHtml(t, 1)}</div>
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

  $("#tables").addEventListener("click", (e) => {
    const b = e.target.closest("[data-page]");
    if (!b || b.disabled) return;
    const sec = b.closest("section"),
      t = d.tables.find((x) => x.id === sec.dataset.t);
    t._page = +b.dataset.page;
    renderTable(t);
  });

  $("#tables").addEventListener("input", (e) => {
    const input = e.target.closest('input[type="search"]');
    if (!input) return;
    const sec = input.closest("section"),
      t = d.tables.find((x) => x.id === sec.dataset.t);
    t._q = input.value;
    t._page = 1;
    renderTable(t);
  });

  $("#tables").addEventListener("change", (e) => {
    const sel = e.target.closest("[data-size]");
    if (!sel) return;
    const sec = sel.closest("section"),
      t = d.tables.find((x) => x.id === sec.dataset.t);
    t.pageSize = +sel.value;
    t._page = 1;
    renderTable(t);
  });
})();
