<?php

declare(strict_types=1);

require_once __DIR__ . '/../../hooks/auth.php';
require_once __DIR__ . '/../../hooks/admin.php';

$data = admin_dashboard($pdo, $_GET, $_POST);
?>
<!doctype html>
<html lang="id">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>DesaBaca - Dashboard Super Admin</title>
  <link rel="icon" type="image/png" href="../../assets/logo.png" />

  <!-- Tailwind CSS v4 browser CDN -->
  <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>

  <!-- Google Fonts -->
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link
    href="https://fonts.googleapis.com/css2?family=Geist:wght@100..900&family=JetBrains+Mono:wght@100..800&display=swap"
    rel="stylesheet" />

  <!-- Project styles -->
  <link rel="stylesheet" href="../../styles/global.css" />
  <link rel="stylesheet" href="../../styles/dashboard.css" />
  <style>
    .d-kpi .d-chip {
      display: none !important;
    }

    /* badge overview disembunyikan */
    .d-modal[hidden] {
      display: none !important;
    }

    .d-modal {
      position: fixed;
      inset: 0;
      z-index: 60;
      display: grid;
      place-items: center;
      padding: 1rem;
    }

    .d-modal__backdrop {
      position: absolute;
      inset: 0;
      background: oklch(0.2 0.02 260 / .45);
    }

    .d-modal__card {
      position: relative;
      width: min(100%, 26rem);
      background: var(--card);
      border-radius: var(--radius);
      box-shadow: var(--shadow-lg);
      padding: 1.5rem;
    }

    .d-modal__title {
      font-size: 1.15rem;
      font-weight: 600;
      color: var(--foreground);
    }

    .d-modal__text {
      margin-top: .5rem;
      font-size: .9rem;
      color: var(--muted-foreground);
    }

    .d-modal__actions {
      margin-top: 1.25rem;
      display: flex;
      justify-content: flex-end;
      gap: .6rem;
    }

    .d-btn--danger {
      background: var(--destructive);
      color: #fff;
      border-color: transparent;
    }

    .d-btn--danger .d-btn__ic {
      background: oklch(1 0 0 / .18);
      color: #fff;
    }

    .d-toast { position: fixed; top: 1rem; right: 1rem; z-index: 80; display: flex; align-items: center; gap: .75rem; padding: .85rem 1rem; border-radius: var(--radius); box-shadow: var(--shadow-lg); color: #fff; max-width: min(92vw, 28rem); }
    .d-toast--ok { background: oklch(0.55 0.16 150); }
    .d-toast--error { background: oklch(0.56 0.2 27); }
    .d-toast__close { background: transparent; border: 0; color: inherit; font-size: 1.2rem; cursor: pointer; line-height: 1; }
    .d-inp { width: 100%; border: 1px solid var(--border); background: var(--card); color: var(--foreground); border-radius: .7rem; padding: .6rem .75rem; font: inherit; }
  </style>
</head>

<body class="dash">
  <div class="mx-auto max-w-7xl space-y-5 p-3 sm:p-5">
    <!-- Navigation -->
    <header class="d-nav">
      <a href="../public/beranda.php" class="flex shrink-0 items-center gap-2">
        <img src="../../assets/logo.png" alt="Logo DesaBaca" class="h-10 w-auto" />
        <span class="text-xl font-semibold">DesaBaca.</span>
      </a>

      <nav id="tabs" class="d-tabs" aria-label="Navigasi dashboard"></nav>

      <div class="flex items-center gap-3">
        <div class="d-iconpill">
          <button type="button" class="d-ibtn" aria-label="Notifikasi" data-coming-soon="Belum Tersedia">
            <re-icon icon="bell" class="size-5 stroke-2"></re-icon>
            <span class="d-dot"></span>
          </button>
          <button type="button" class="d-ibtn" aria-label="Pengaturan" data-coming-soon="Belum Tersedia">
            <re-icon icon="settings" class="size-5 stroke-2"></re-icon>
          </button>
          <a href="../app/profil.php" class="d-ibtn" aria-label="Profil saya" title="Profil saya">
            <re-icon icon="user" class="size-5 stroke-2"></re-icon>
          </a>
          <button type="button" class="d-ibtn text-rose-600" id="logout-btn" aria-label="Logout" aria-haspopup="dialog" aria-controls="logout-modal">
            <re-icon icon="logout4" class="size-5 stroke-2"></re-icon>
          </button>
        </div>
        <div class="flex items-center gap-2.5">
          <span id="avatar" class="d-avatar" aria-hidden="true"></span>
          <div class="hidden leading-tight lg:block">
            <p id="uname" class="text-sm font-medium"></p>
            <p id="umail" class="muted text-xs"></p>
          </div>
        </div>
      </div>
    </header>

    <main class="space-y-5">
      <!-- Page header -->
      <section class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
          <h1 id="title" class="text-3xl font-normal tracking-tight"></h1>
          <p id="sub" class="muted mt-1 text-sm"></p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
          <button data-coming-soon="Belum Tersedia" type="button" class="d-btn">
            <span class="d-btn__ic"><re-icon icon="export" class="size-5 stroke-2"></re-icon></span>
            Ekspor
          </button>
        </div>
      </section>

      <!-- KPI -->
      <section id="kpis" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Ringkasan"></section>

      <!-- Chart + gauge -->
      <section class="grid gap-4 lg:grid-cols-[1.9fr_1fr]">
        <article class="d-card min-w-0">
          <div class="flex items-center justify-between gap-3">
            <h2 id="ctitle" class="d-card__title"></h2>
            <span class="d-select d-select--sm">
              <select aria-label="Periode grafik" data-coming-soon="Belum Tersedia">
                <option id="cperiod"></option>
              </select>
              <re-icon icon="chevron-down" class="size-4 stroke-2"></re-icon>
            </span>
          </div>
          <div id="chart"></div>
        </article>

        <article class="d-card min-w-0">
          <h2 id="gtitle" class="d-card__title"></h2>
          <div id="gauge" class="d-gauge"></div>
          <div id="gstats" class="mt-5 grid grid-cols-2 gap-3"></div>
        </article>
      </section>

      <!-- Tabel kelola data -->
      <div id="tables" class="space-y-5"></div>
    </main>
  </div>

  <script src="../../js/db-dashboard.js"></script>
  <script>
    window.DASHBOARD_DATA.admin = {
      name: <?= json_encode($data['admin_name']) ?>,
      email: <?= json_encode($data['admin_email']) ?>
    };

    // Overview dinamis (KPI, grafik, gauge) dari database.
    const overview = <?= json_encode($data['overview'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    window.DASHBOARD_DATA.kpis = overview.kpis;
    window.DASHBOARD_DATA.chart = overview.chart;
    window.DASHBOARD_DATA.gauge = overview.gauge;

    // FR-21, FR-26, FR-29: ganti baris tabel statis dengan data dari database.
    const setRows = (id, rows) => {
      const table = window.DASHBOARD_DATA.tables.find((t) => t.id === id);
      if (table) table.rows = rows;
    };
    setRows("pengguna", <?= json_encode($data['user_rows'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
    setRows("buku", <?= json_encode($data['book_rows'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
    setRows("peminjaman", <?= json_encode($data['loan_rows'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
    // FR-25 / FR-28: isi nilai awal input pencarian dari URL.
    const setQuery = (id, q) => { const t = window.DASHBOARD_DATA.tables.find((x) => x.id === id); if (t) t._q = q; };
    setQuery("pengguna", <?= json_encode($data['q_pengguna'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
    setQuery("buku", <?= json_encode($data['q_buku'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);

    window.DASHBOARD_DATA.tables.forEach((t) => {
      delete t.viewAll;
      t.pageSize = 30;
    });
  </script>

  <?php if (!empty($data['flash'])): $ok = ($data['flash']['type'] ?? '') === 'ok'; ?>
    <div id="admin-toast" class="d-toast <?= $ok ? 'd-toast--ok' : 'd-toast--error' ?>" role="status" aria-live="polite">
      <span><?= htmlspecialchars((string) $data['flash']['message'], ENT_QUOTES, 'UTF-8') ?></span>
      <button type="button" id="toast-close" class="d-toast__close" aria-label="Tutup">&times;</button>
    </div>
  <?php endif; ?>

  <div id="logout-modal" class="d-modal" hidden aria-hidden="true">
    <div class="d-modal__backdrop" data-close="1"></div>
    <div class="d-modal__card" role="dialog" aria-modal="true" aria-labelledby="logout-title">
      <h2 id="logout-title" class="d-modal__title">Konfirmasi Logout</h2>
      <p class="d-modal__text">Anda yakin ingin keluar dari akun admin?</p>
      <div class="d-modal__actions">
        <button type="button" class="" id="logout-cancel">Batal</button>
        <a href="../auth/logout.php" class="px-4 rounded-2xl bg-rose-500 py-1.5 text-[var(--primary-foreground)]">
          Logout
        </a>
      </div>
    </div>
  </div>

  <div id="action-modal" class="d-modal" hidden aria-hidden="true">
    <div class="d-modal__backdrop" data-close="1"></div>
    <div class="d-modal__card" role="dialog" aria-modal="true" aria-labelledby="action-title">
      <h2 id="action-title" class="d-modal__title">Konfirmasi</h2>
      <p id="action-text" class="d-modal__text"></p>
      <form method="post" id="action-form" class="d-modal__actions">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($data['csrf_token'], ENT_QUOTES, 'UTF-8') ?>" />
        <input type="hidden" name="action" id="action-name" />
        <input type="hidden" name="id" id="action-id" />
        <input type="hidden" name="redirect_query" value="<?= htmlspecialchars((string) ($_SERVER['QUERY_STRING'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" />
        <button type="button" class="" id="action-cancel">Batal</button>
        <button type="submit" class="d-btn d-btn--sm d-btn--danger" id="action-submit">
          <span class="d-btn__ic"><re-icon icon="trash" class="size-4 stroke-2" id="action-icon"></re-icon></span>
          <span id="action-label">Ya</span>
        </button>
      </form>
    </div>
  </div>

  <div id="user-modal" class="d-modal" hidden aria-hidden="true">
    <div class="d-modal__backdrop" data-close="1"></div>
    <div class="d-modal__card" role="dialog" aria-modal="true" aria-labelledby="user-modal-title" style="width:min(100%,34rem);">
      <h2 id="user-modal-title" class="d-modal__title">Tambah Pengguna</h2>
      <p class="d-modal__text">Isi data pengguna. Kata sandi dikosongkan saat ubah jika tidak ingin diganti.</p>
      <form method="post" id="user-form" style="margin-top:1rem;display:grid;gap:.75rem;">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($data['csrf_token'], ENT_QUOTES, 'UTF-8') ?>" />
        <input type="hidden" name="action" id="user-action" value="tambah_pengguna" />
        <input type="hidden" name="id" id="user-id" value="" />
        <input type="hidden" name="redirect_query" value="<?= htmlspecialchars((string) ($_SERVER['QUERY_STRING'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" />
        <label style="display:grid;gap:.3rem;font-size:.9rem;">Nama Lengkap
          <input class="d-inp" type="text" name="nama_lengkap" id="user-name" required />
        </label>
        <label style="display:grid;gap:.3rem;font-size:.9rem;">Email
          <input class="d-inp" type="email" name="email" id="user-email" required />
        </label>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem;">
          <label style="display:grid;gap:.3rem;font-size:.9rem;">Peran
            <select class="d-inp" name="role" id="user-role">
              <option value="warga">Warga</option>
              <option value="pengelola">Pengelola</option>
              <option value="admin">Admin</option>
            </select>
          </label>
          <label style="display:grid;gap:.3rem;font-size:.9rem;">Status
            <select class="d-inp" name="status" id="user-status">
              <option value="aktif">Aktif</option>
              <option value="nonaktif">Nonaktif</option>
            </select>
          </label>
        </div>
        <label style="display:grid;gap:.3rem;font-size:.9rem;">Kata Sandi <span id="user-pass-hint" class="muted" style="font-size:.8rem;"></span>
          <input class="d-inp" type="password" name="password" id="user-password" autocomplete="new-password" />
        </label>
        <div class="d-modal__actions" style="margin-top:.25rem;">
          <button type="button" class="d-btn d-btn--sm" id="user-cancel">Batal</button>
          <button type="submit" class="d-btn d-btn--sm d-btn--primary">
            <span class="d-btn__ic"><re-icon icon="user-add" class="size-4 stroke-2" id="user-submit-icon"></re-icon></span>
            <span id="user-submit-label">Simpan</span>
          </button>
        </div>
      </form>
    </div>
  </div>

  <script src="../../js/dashboard.js?v=3"></script>
  <script src="../../js/coming-soon.js"></script>
  <script src="https://unpkg.com/reicon/cdn/reicon.js"></script>

  <script>
    (() => {
      const modal = document.getElementById('logout-modal');
      const btn = document.getElementById('logout-btn');
      const cancel = document.getElementById('logout-cancel');
      if (!modal || !btn) return;
      const open = () => {
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        cancel && cancel.focus();
      };
      const close = () => {
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
        btn.focus();
      };
      btn.addEventListener('click', open);
      cancel && cancel.addEventListener('click', close);
      modal.addEventListener('click', (e) => {
        if (e.target.dataset.close) close();
      });
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !modal.hidden) close();
      });
    })();

    (() => {
      const modal = document.getElementById('action-modal');
      const cancel = document.getElementById('action-cancel');
      if (!modal) return;
      const close = () => { modal.hidden = true; modal.setAttribute('aria-hidden', 'true'); };
      cancel && cancel.addEventListener('click', close);
      modal.addEventListener('click', (e) => { if (e.target.dataset.close) close(); });
      document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !modal.hidden) close(); });

      document.addEventListener('click', (e) => {
        const b = e.target.closest('[data-action]');
        if (!b) return;
        if (b.dataset.action === 'ubah_pengguna') return; // ditangani modal form pengguna
        document.getElementById('action-title').textContent = b.dataset.label || 'Konfirmasi';
        document.getElementById('action-text').textContent = (b.dataset.confirm || 'Lanjutkan aksi ini?') + (b.dataset.name ? ' ("' + b.dataset.name + '")' : '');
        document.getElementById('action-name').value = b.dataset.action || '';
        document.getElementById('action-id').value = b.dataset.id || '';
        document.getElementById('action-label').textContent = b.dataset.label || 'Ya';
        const ic = document.getElementById('action-icon');
        if (ic) ic.setAttribute('icon', b.dataset.icon || 'trash');
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        cancel && cancel.focus();
      });

      const toast = document.getElementById('admin-toast');
      const toastClose = document.getElementById('toast-close');
      if (toastClose) toastClose.addEventListener('click', () => toast && toast.remove());
      if (toast) setTimeout(() => { if (toast.isConnected) toast.remove(); }, 3500);
    })();

    (() => {
      const modal = document.getElementById('user-modal');
      const cancel = document.getElementById('user-cancel');
      if (!modal) return;
      const f = {
        title: document.getElementById('user-modal-title'),
        action: document.getElementById('user-action'),
        id: document.getElementById('user-id'),
        name: document.getElementById('user-name'),
        email: document.getElementById('user-email'),
        role: document.getElementById('user-role'),
        status: document.getElementById('user-status'),
        pass: document.getElementById('user-password'),
        hint: document.getElementById('user-pass-hint'),
        submit: document.getElementById('user-submit-label'),
        icon: document.getElementById('user-submit-icon'),
      };
      const open = () => { modal.hidden = false; modal.setAttribute('aria-hidden', 'false'); f.name && f.name.focus(); };
      const close = () => { modal.hidden = true; modal.setAttribute('aria-hidden', 'true'); };

      const openTambah = () => {
        f.title.textContent = 'Tambah Pengguna';
        f.action.value = 'tambah_pengguna';
        f.id.value = '';
        f.name.value = '';
        f.email.value = '';
        f.role.value = 'warga';
        f.status.value = 'aktif';
        f.pass.value = '';
        f.pass.required = true;
        f.hint.textContent = '(wajib)';
        f.submit.textContent = 'Tambah';
        if (f.icon) f.icon.setAttribute('icon', 'user-add');
        open();
      };

      const openUbah = (b) => {
        f.title.textContent = 'Ubah Pengguna';
        f.action.value = 'ubah_pengguna';
        f.id.value = b.dataset.id || '';
        f.name.value = b.dataset.name || '';
        f.email.value = b.dataset.email || '';
        f.role.value = b.dataset.role || 'warga';
        f.status.value = b.dataset.status || 'aktif';
        f.pass.value = '';
        f.pass.required = false;
        f.hint.textContent = '(kosongkan jika tidak diganti)';
        f.submit.textContent = 'Simpan Perubahan';
        if (f.icon) f.icon.setAttribute('icon', 'pen');
        open();
      };

      document.addEventListener('click', (e) => {
        const add = e.target.closest('[data-open="tambah_pengguna"]');
        if (add) { e.preventDefault(); openTambah(); return; }
        const edit = e.target.closest('[data-action="ubah_pengguna"]');
        if (edit) { e.preventDefault(); openUbah(edit); }
      });
      cancel && cancel.addEventListener('click', close);
      modal.addEventListener('click', (e) => { if (e.target.dataset.close) close(); });
      document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !modal.hidden) close(); });
    })();
  </script>
</body>

</html>