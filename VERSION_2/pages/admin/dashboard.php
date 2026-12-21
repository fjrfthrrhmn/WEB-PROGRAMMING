<?php

declare(strict_types=1);

require_once __DIR__ . '/../../hooks/auth.php';
require_once __DIR__ . '/../../hooks/admin.php';

$session_user = require_role(['admin']);
$admin_name = $session_user['nama_lengkap'];
$admin_email = $session_user['email'];

// FR-26 / FR-29: baca kata kunci pencarian dari URL.
$q_pengguna = trim((string) ($_GET['q_pengguna'] ?? ''));
$q_buku     = trim((string) ($_GET['q_buku'] ?? ''));

// FR-22, FR-27, FR-30: data tabel dashboard admin dari database.
$user_rows = admin_cari_pengguna($pdo, $q_pengguna); // FR-22 + FR-26
$book_rows = admin_cari_buku($pdo, $q_buku);         // FR-27 + FR-29
$loan_rows = admin_loan_requests($pdo);
$overview  = admin_overview($pdo);

// Ketersediaan berdasarkan jumlah judul per tipe akses (judul "keduanya" dihitung di fisik & digital).
$akses = $pdo->query(
  "SELECT
        SUM(tipe_akses IN ('fisik','keduanya'))   AS fisik,
        SUM(tipe_akses IN ('digital','keduanya')) AS digital
     FROM buku"
)->fetch() ?: ['fisik' => 0, 'digital' => 0];
$fisik = (int) $akses['fisik'];
$digital = (int) $akses['digital'];
$totalAkses = $fisik + $digital;
$pctFisik = $totalAkses > 0 ? round(($fisik / $totalAkses) * 100, 1) : 0.0;
$pctDigital = $totalAkses > 0 ? round(($digital / $totalAkses) * 100, 1) : 0.0;
$overview['gauge'] = [
  'title'   => 'Ketersediaan Buku Fisik dan Digital',
  'percent' => $pctFisik,
  'label'   => 'Fisik ' . str_replace('.', ',', (string) $pctFisik) . '%',
  'stats'   => [
    ['label' => 'Buku Fisik', 'value' => (string) $fisik, 'tag' => str_replace('.', ',', (string) $pctFisik) . '%', 'dark' => false],
    ['label' => 'Buku Digital', 'value' => (string) $digital, 'tag' => str_replace('.', ',', (string) $pctDigital) . '%', 'dark' => true],
  ],
];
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
  </style>
</head>

<body class="dash">
  <div class="mx-auto max-w-7xl space-y-5 p-3 sm:p-5">
    <!-- Navigation -->
    <header class="d-nav">
      <a href="beranda.html" class="flex shrink-0 items-center gap-2">
        <img src="../../assets/logo.png" alt="Logo DesaBaca" class="h-10 w-auto" />
        <span class="text-xl font-semibold">DesaBaca.</span>
      </a>

      <nav id="tabs" class="d-tabs" aria-label="Navigasi dashboard"></nav>

      <div class="flex items-center gap-3">
        <div class="d-iconpill">
          <button type="button" class="d-ibtn" aria-label="Notifikasi">
            <re-icon icon="bell" class="size-5 stroke-2"></re-icon>
            <span class="d-dot"></span>
          </button>
          <button type="button" class="d-ibtn" aria-label="Pengaturan">
            <re-icon icon="settings" class="size-5 stroke-2"></re-icon>
          </button>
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
          <button onclick="alert('Belum Tersedia');" type="button" class="d-btn">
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
              <select aria-label="Periode grafik">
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
      name: <?= json_encode($admin_name) ?>,
      email: <?= json_encode($admin_email) ?>
    };

    // Overview dinamis (KPI, grafik, gauge) dari database.
    const overview = <?= json_encode($overview, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    window.DASHBOARD_DATA.kpis = overview.kpis;
    window.DASHBOARD_DATA.chart = overview.chart;
    window.DASHBOARD_DATA.gauge = overview.gauge;

    // FR-22, FR-27, FR-30: ganti baris tabel statis dengan data dari database.
    const setRows = (id, rows) => {
      const table = window.DASHBOARD_DATA.tables.find((t) => t.id === id);
      if (table) table.rows = rows;
    };
    setRows("pengguna", <?= json_encode($user_rows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
    setRows("buku", <?= json_encode($book_rows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
    setRows("peminjaman", <?= json_encode($loan_rows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
    // FR-26 / FR-29: isi nilai awal input pencarian dari URL.
    const setQuery = (id, q) => { const t = window.DASHBOARD_DATA.tables.find((x) => x.id === id); if (t) t._q = q; };
    setQuery("pengguna", <?= json_encode($q_pengguna, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
    setQuery("buku", <?= json_encode($q_buku, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);

    window.DASHBOARD_DATA.tables.forEach((t) => {
      delete t.viewAll;
      t.pageSize = 30;
    });
  </script>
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

  <script src="../../js/dashboard.js?v=3"></script>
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
  </script>
</body>

</html>