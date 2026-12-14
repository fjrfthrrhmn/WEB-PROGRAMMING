<?php

declare(strict_types=1);

require_once __DIR__ . '/../../hooks/auth.php';
require_once __DIR__ . '/../../hooks/admin.php';

$session_user = require_role(['admin']);
$admin_name = $session_user['nama_lengkap'];
$admin_email = $session_user['email'];

// FR-22, FR-27, FR-30: data tabel dashboard admin dari database.
$user_rows = admin_users($pdo);
$book_rows = admin_books($pdo);
$loan_rows = admin_loan_requests($pdo);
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
          <button type="button" class="d-ibtn" aria-label="Logout">
            <a href="../auth/logout.php" class="text-rose-600">
              <re-icon icon="logout4" class="size-5 stroke-2"></re-icon>
            </a>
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
          <label class="d-select">
            <span class="sr-only">Periode</span>
            <select>
              <option>Bulan Ini</option>
              <option>Minggu Ini</option>
              <option>Tahun Ini</option>
            </select>
            <re-icon icon="chevron-down" class="size-4 stroke-2"></re-icon>
          </label>
          <button type="button" class="d-btn">
            <span class="d-btn__ic"><re-icon icon="export" class="size-5 stroke-2"></re-icon></span>
            Ekspor
          </button>
          <button type="button" class="d-btn d-btn--primary">
            <span class="d-btn__ic"><re-icon icon="filter" class="size-5 stroke-2"></re-icon></span>
            Filter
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

    // FR-22, FR-27, FR-30: ganti baris tabel statis dengan data dari database.
    const setRows = (id, rows) => {
      const table = window.DASHBOARD_DATA.tables.find((t) => t.id === id);
      if (table) table.rows = rows;
    };
    setRows("pengguna", <?= json_encode($user_rows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
    setRows("buku", <?= json_encode($book_rows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
    setRows("peminjaman", <?= json_encode($loan_rows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);

    window.DASHBOARD_DATA.tables.forEach((t) => { delete t.viewAll; });
  </script>
  <script src="../../js/dashboard.js?v=2"></script>
  <script src="https://unpkg.com/reicon/cdn/reicon.js"></script>
</body>

</html>