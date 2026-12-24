<?php

declare(strict_types=1);

require_once __DIR__ . '/../../hooks/auth.php';
require_once __DIR__ . '/../../hooks/admin.php';

$data = admin_dashboard($pdo, $_GET, $_POST);
$tab = (string) ($data['tab'] ?? 'ringkasan');
$periode = (int) ($data['periode'] ?? 8);
$notif = $data['notifications'];
$settings = $data['settings'];

$pageMeta = [
    'ringkasan'  => ['title' => 'Ringkasan Sistem', 'subtitle' => 'Pantau statistik perpustakaan, kelola data pengguna, koleksi buku, dan aktivitas peminjaman DesaBaca.'],
    'pengguna'   => ['title' => 'Kelola Pengguna', 'subtitle' => 'Lihat, tambah, ubah, aktifkan, atau nonaktifkan akun warga, pengelola, dan admin DesaBaca.'],
    'buku'       => ['title' => 'Data Koleksi Buku', 'subtitle' => 'Pantau seluruh koleksi buku fisik dan digital beserta ketersediaan stoknya.'],
    'peminjaman' => ['title' => 'Pengajuan Peminjaman', 'subtitle' => 'Pantau seluruh riwayat pengajuan, serah-terima, dan pengembalian buku fisik.'],
    'pengaturan' => ['title' => 'Pengaturan Sistem', 'subtitle' => 'Atur nama platform, durasi peminjaman standar, kuota pinjaman, batas ambil, dan tarif denda.'],
][$tab];

$exportQuery = http_build_query(array_filter([
    'tab'        => $tab !== 'ringkasan' ? $tab : null,
    'q_pengguna' => $data['q_pengguna'] !== '' ? $data['q_pengguna'] : null,
    'q_buku'     => $data['q_buku'] !== '' ? $data['q_buku'] : null,
    'export'     => 'csv',
], static fn($v): bool => $v !== null));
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
      width: min(100%, 28rem);
      max-height: 90vh;
      overflow-y: auto;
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
    .d-dl { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem 1rem; margin-top: 1rem; font-size: .86rem; }
    .d-dl dt { font-size: .75rem; color: var(--muted-foreground); }
    .d-dl dd { margin-top: .15rem; font-weight: 500; color: var(--foreground); word-break: break-word; }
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
          <button type="button" class="d-ibtn" id="notif-btn" aria-label="Notifikasi" title="Notifikasi sistem" aria-haspopup="dialog" aria-controls="notif-modal">
            <re-icon icon="bell" class="size-5 stroke-2"></re-icon>
            <?php if ((int) $notif['total_alert'] > 0): ?>
              <span class="d-dot"></span>
            <?php endif; ?>
          </button>
          <a href="dashboard.php?tab=pengaturan" class="d-ibtn" aria-label="Pengaturan sistem" title="Pengaturan sistem">
            <re-icon icon="settings" class="size-5 stroke-2"></re-icon>
          </a>
          <a href="../app/profil.php" class="d-ibtn" aria-label="Profil saya" title="Profil saya">
            <re-icon icon="user" class="size-5 stroke-2"></re-icon>
          </a>
          <button type="button" class="d-ibtn text-rose-600" id="logout-btn" aria-label="Logout" title="Keluar" aria-haspopup="dialog" aria-controls="logout-modal">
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
        <?php if ($tab !== 'pengaturan'): ?>
          <div class="flex flex-wrap items-center gap-2.5">
            <a href="dashboard.php?<?= e($exportQuery) ?>" class="d-btn">
              <span class="d-btn__ic"><re-icon icon="export" class="size-5 stroke-2"></re-icon></span>
              Ekspor CSV
            </a>
          </div>
        <?php endif; ?>
      </section>

      <?php if ($tab === 'ringkasan'): ?>
        <!-- KPI -->
        <section id="kpis" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Ringkasan"></section>

        <!-- Chart + gauge -->
        <section class="grid gap-4 lg:grid-cols-[1.9fr_1fr]">
          <article class="d-card min-w-0">
            <div class="flex items-center justify-between gap-3">
              <h2 id="ctitle" class="d-card__title"></h2>
              <form method="get" action="dashboard.php" class="inline-flex">
                <?php if ($data['q_pengguna'] !== ''): ?>
                  <input type="hidden" name="q_pengguna" value="<?= e($data['q_pengguna']) ?>" />
                <?php endif; ?>
                <?php if ($data['q_buku'] !== ''): ?>
                  <input type="hidden" name="q_buku" value="<?= e($data['q_buku']) ?>" />
                <?php endif; ?>
                <span class="d-select d-select--sm">
                  <select name="periode" aria-label="Periode grafik" onchange="this.form.submit()">
                    <option value="6" <?= $periode === 6 ? 'selected' : '' ?>>6 Bulan Terakhir</option>
                    <option value="8" <?= $periode === 8 ? 'selected' : '' ?>>8 Bulan Terakhir</option>
                    <option value="12" <?= $periode === 12 ? 'selected' : '' ?>>12 Bulan Terakhir</option>
                  </select>
                  <re-icon icon="chevron-down" class="size-4 stroke-2"></re-icon>
                </span>
              </form>
            </div>
            <div id="chart"></div>
          </article>

          <article class="d-card min-w-0">
            <h2 id="gtitle" class="d-card__title"></h2>
            <div id="gauge" class="d-gauge"></div>
            <div id="gstats" class="mt-5 grid grid-cols-2 gap-3"></div>
          </article>
        </section>
      <?php endif; ?>

      <?php if ($tab === 'pengaturan'): ?>
        <!-- Pengaturan Sistem -->
        <section class="d-card">
          <h2 class="d-card__title">Konfigurasi Operasional Perpustakaan</h2>
          <p class="muted mt-1 text-sm">Perubahan langsung diterapkan ke aturan peminjaman dan pengembalian DesaBaca.</p>

          <form method="post" action="dashboard.php" class="mt-6 grid gap-4 sm:grid-cols-2">
            <input type="hidden" name="csrf_token" value="<?= e($data['csrf_token']) ?>" />
            <input type="hidden" name="action" value="simpan_pengaturan" />
            <input type="hidden" name="redirect_query" value="tab=pengaturan" />

            <label class="grid gap-1.5 text-sm sm:col-span-2">
              <span class="font-medium">Nama Aplikasi</span>
              <input class="d-inp" type="text" name="nama_aplikasi" required maxlength="100"
                value="<?= e($settings['nama_aplikasi']['nilai'] ?? 'DesaBaca') ?>" />
              <span class="muted text-xs"><?= e($settings['nama_aplikasi']['keterangan'] ?? '') ?></span>
            </label>

            <label class="grid gap-1.5 text-sm">
              <span class="font-medium">Durasi Pinjam Standar (hari)</span>
              <input class="d-inp" type="number" name="durasi_pinjam_hari" required min="1" max="60"
                value="<?= e($settings['durasi_pinjam_hari']['nilai'] ?? '7') ?>" />
              <span class="muted text-xs"><?= e($settings['durasi_pinjam_hari']['keterangan'] ?? '') ?></span>
            </label>

            <label class="grid gap-1.5 text-sm">
              <span class="font-medium">Batas Ambil Buku (hari)</span>
              <input class="d-inp" type="number" name="batas_ambil_hari" required min="1" max="30"
                value="<?= e($settings['batas_ambil_hari']['nilai'] ?? '2') ?>" />
              <span class="muted text-xs"><?= e($settings['batas_ambil_hari']['keterangan'] ?? '') ?></span>
            </label>

            <label class="grid gap-1.5 text-sm">
              <span class="font-medium">Maksimal Buku per Transaksi</span>
              <input class="d-inp" type="number" name="maks_buku_per_pinjam" required min="1" max="20"
                value="<?= e($settings['maks_buku_per_pinjam']['nilai'] ?? '3') ?>" />
              <span class="muted text-xs"><?= e($settings['maks_buku_per_pinjam']['keterangan'] ?? '') ?></span>
            </label>

            <label class="grid gap-1.5 text-sm">
              <span class="font-medium">Maksimal Pinjaman Aktif per Warga</span>
              <input class="d-inp" type="number" name="maks_pinjaman_aktif" required min="1" max="20"
                value="<?= e($settings['maks_pinjaman_aktif']['nilai'] ?? '3') ?>" />
              <span class="muted text-xs"><?= e($settings['maks_pinjaman_aktif']['keterangan'] ?? '') ?></span>
            </label>

            <label class="grid gap-1.5 text-sm sm:col-span-2">
              <span class="font-medium">Tarif Denda Keterlambatan per Hari (Rp)</span>
              <input class="d-inp" type="number" name="denda_per_hari" required min="0" max="1000000"
                value="<?= e($settings['denda_per_hari']['nilai'] ?? '500') ?>" />
              <span class="muted text-xs"><?= e($settings['denda_per_hari']['keterangan'] ?? '') ?></span>
            </label>

            <div class="sm:col-span-2 flex justify-end pt-2">
              <button type="submit" class="d-btn d-btn--primary">
                <span class="d-btn__ic"><re-icon icon="check" class="size-5 stroke-2"></re-icon></span>
                Simpan Pengaturan
              </button>
            </div>
          </form>
        </section>
      <?php endif; ?>

      <!-- Tabel kelola data -->
      <div id="tables" class="space-y-5"></div>
    </main>
  </div>

  <script src="../../js/db-dashboard.js"></script>
  <script>
    window.DASHBOARD_DATA.activeTab = <?= json_encode($tab) ?>;
    window.DASHBOARD_DATA.page = <?= json_encode($pageMeta, JSON_UNESCAPED_UNICODE) ?>;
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
      t.pageSize = 10;
    });
  </script>

  <?php if (!empty($data['flash'])): $ok = ($data['flash']['type'] ?? '') === 'ok'; ?>
    <div id="admin-toast" class="d-toast <?= $ok ? 'd-toast--ok' : 'd-toast--error' ?>" role="status" aria-live="polite">
      <span><?= e((string) $data['flash']['message']) ?></span>
      <button type="button" id="toast-close" class="d-toast__close" aria-label="Tutup">&times;</button>
    </div>
  <?php endif; ?>

  <!-- Modal Notifikasi -->
  <div id="notif-modal" class="d-modal" hidden aria-hidden="true">
    <div class="d-modal__backdrop" data-close="1"></div>
    <div class="d-modal__card" role="dialog" aria-modal="true" aria-labelledby="notif-title" style="width:min(100%,32rem);">
      <h2 id="notif-title" class="d-modal__title">Notifikasi Sistem</h2>
      <div class="mt-3 grid grid-cols-3 gap-2 text-center text-xs">
        <div class="rounded-xl bg-[var(--muted)] p-2.5">
          <div class="text-lg font-semibold"><?= (int) $notif['menunggu'] ?></div>
          <div class="muted">Menunggu</div>
        </div>
        <div class="rounded-xl bg-[var(--muted)] p-2.5">
          <div class="text-lg font-semibold text-rose-600"><?= (int) $notif['terlambat'] ?></div>
          <div class="muted">Terlambat</div>
        </div>
        <div class="rounded-xl bg-[var(--muted)] p-2.5">
          <div class="text-lg font-semibold"><?= (int) $notif['stok_habis'] ?></div>
          <div class="muted">Stok Habis</div>
        </div>
      </div>
      <div class="mt-4 space-y-2 text-sm">
        <?php if (empty($notif['items'])): ?>
          <p class="muted text-center py-4">Tidak ada pengajuan menunggu atau keterlambatan saat ini.</p>
        <?php else: ?>
          <?php foreach ($notif['items'] as $item): ?>
            <div class="flex items-center justify-between gap-2 rounded-xl border border-[var(--border)] px-3 py-2">
              <div class="min-w-0">
                <p class="truncate font-medium"><?= e($item['pemohon']) ?></p>
                <p class="muted text-xs d-mono"><?= e($item['kode_peminjaman']) ?> · <?= e(admin_tanggal($item['tanggal_pengajuan'])) ?></p>
              </div>
              <span class="d-st <?= $item['status'] === 'terlambat' ? 'd-st--terlambat' : 'd-st--menunggu' ?>">
                <?= $item['status'] === 'terlambat' ? 'Terlambat' : 'Menunggu' ?>
              </span>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
      <div class="d-modal__actions">
        <a href="dashboard.php?tab=peminjaman" class="d-btn d-btn--sm d-btn--primary">
          <span class="d-btn__ic"><re-icon icon="eye" class="size-4 stroke-2"></re-icon></span>
          Lihat Peminjaman
        </a>
        <button type="button" class="d-btn d-btn--sm" data-close="1">Tutup</button>
      </div>
    </div>
  </div>

  <!-- Modal Detail Buku / Peminjaman -->
  <div id="detail-modal" class="d-modal" hidden aria-hidden="true">
    <div class="d-modal__backdrop" data-close="1"></div>
    <div class="d-modal__card" role="dialog" aria-modal="true" aria-labelledby="detail-title" style="width:min(100%,34rem);">
      <h2 id="detail-title" class="d-modal__title">Detail</h2>
      <p id="detail-sub" class="d-modal__text"></p>
      <dl id="detail-body" class="d-dl"></dl>
      <div id="detail-extra" class="mt-3 text-sm text-[var(--muted-foreground)]"></div>
      <div class="d-modal__actions">
        <a id="detail-public-link" href="#" target="_blank" rel="noopener" class="d-btn d-btn--sm" hidden>
          <span class="d-btn__ic"><re-icon icon="eye" class="size-4 stroke-2"></re-icon></span>
          Lihat di Katalog
        </a>
        <button type="button" class="d-btn d-btn--sm d-btn--primary" id="detail-close">Tutup</button>
      </div>
    </div>
  </div>

  <!-- Modal Logout -->
  <div id="logout-modal" class="d-modal" hidden aria-hidden="true">
    <div class="d-modal__backdrop" data-close="1"></div>
    <div class="d-modal__card" role="dialog" aria-modal="true" aria-labelledby="logout-title">
      <h2 id="logout-title" class="d-modal__title">Konfirmasi Logout</h2>
      <p class="d-modal__text">Anda yakin ingin keluar dari akun admin?</p>
      <div class="d-modal__actions">
        <button type="button" class="d-btn d-btn--sm" id="logout-cancel">Batal</button>
        <a href="../auth/logout.php" class="d-btn d-btn--sm d-btn--danger">
          <span class="d-btn__ic"><re-icon icon="logout4" class="size-4 stroke-2"></re-icon></span>
          Logout
        </a>
      </div>
    </div>
  </div>

  <!-- Modal Konfirmasi Aksi -->
  <div id="action-modal" class="d-modal" hidden aria-hidden="true">
    <div class="d-modal__backdrop" data-close="1"></div>
    <div class="d-modal__card" role="dialog" aria-modal="true" aria-labelledby="action-title">
      <h2 id="action-title" class="d-modal__title">Konfirmasi</h2>
      <p id="action-text" class="d-modal__text"></p>
      <form method="post" id="action-form" class="d-modal__actions">
        <input type="hidden" name="csrf_token" value="<?= e($data['csrf_token']) ?>" />
        <input type="hidden" name="action" id="action-name" />
        <input type="hidden" name="id" id="action-id" />
        <input type="hidden" name="redirect_query" value="<?= e((string) ($_SERVER['QUERY_STRING'] ?? '')) ?>" />
        <button type="button" class="d-btn d-btn--sm" id="action-cancel">Batal</button>
        <button type="submit" class="d-btn d-btn--sm d-btn--danger" id="action-submit">
          <span class="d-btn__ic"><re-icon icon="trash" class="size-4 stroke-2" id="action-icon"></re-icon></span>
          <span id="action-label">Ya</span>
        </button>
      </form>
    </div>
  </div>

  <!-- Modal Tambah / Ubah Pengguna -->
  <div id="user-modal" class="d-modal" hidden aria-hidden="true">
    <div class="d-modal__backdrop" data-close="1"></div>
    <div class="d-modal__card" role="dialog" aria-modal="true" aria-labelledby="user-modal-title" style="width:min(100%,34rem);">
      <h2 id="user-modal-title" class="d-modal__title">Tambah Pengguna</h2>
      <p class="d-modal__text">Isi data pengguna. Kata sandi dikosongkan saat ubah jika tidak ingin diganti.</p>
      <form method="post" id="user-form" style="margin-top:1rem;display:grid;gap:.75rem;">
        <input type="hidden" name="csrf_token" value="<?= e($data['csrf_token']) ?>" />
        <input type="hidden" name="action" id="user-action" value="tambah_pengguna" />
        <input type="hidden" name="id" id="user-id" value="" />
        <input type="hidden" name="redirect_query" value="<?= e((string) ($_SERVER['QUERY_STRING'] ?? '')) ?>" />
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

  <script src="../../js/dashboard.js?v=4"></script>
  <script src="https://unpkg.com/reicon/cdn/reicon.js"></script>

  <script>
    (() => {
      const bindModal = (modalId, triggerId, cancelId) => {
        const modal = document.getElementById(modalId);
        if (!modal) return null;
        const trigger = triggerId ? document.getElementById(triggerId) : null;
        const cancel = cancelId ? document.getElementById(cancelId) : null;
        const open = () => {
          modal.hidden = false;
          modal.setAttribute('aria-hidden', 'false');
          cancel && cancel.focus();
        };
        const close = () => {
          modal.hidden = true;
          modal.setAttribute('aria-hidden', 'true');
          trigger && trigger.focus();
        };
        trigger && trigger.addEventListener('click', open);
        cancel && cancel.addEventListener('click', close);
        modal.addEventListener('click', (e) => {
          if (e.target.closest('[data-close]')) close();
        });
        document.addEventListener('keydown', (e) => {
          if (e.key === 'Escape' && !modal.hidden) close();
        });
        return { modal, open, close };
      };

      bindModal('logout-modal', 'logout-btn', 'logout-cancel');
      bindModal('notif-modal', 'notif-btn', null);
      const actionCtrl = bindModal('action-modal', null, 'action-cancel');
      const detailCtrl = bindModal('detail-modal', null, 'detail-close');

      const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
      const renderDetail = (title, sub, items, extraHtml, publicHref) => {
        if (!detailCtrl) return;
        document.getElementById('detail-title').textContent = title;
        document.getElementById('detail-sub').textContent = sub;
        document.getElementById('detail-body').innerHTML = items
          .map(([k, v]) => `<div><dt>${esc(k)}</dt><dd>${esc(v)}</dd></div>`)
          .join('');
        document.getElementById('detail-extra').innerHTML = extraHtml || '';
        const pubLink = document.getElementById('detail-public-link');
        if (pubLink) {
          if (publicHref) {
            pubLink.href = publicHref;
            pubLink.hidden = false;
          } else {
            pubLink.hidden = true;
          }
        }
        detailCtrl.open();
      };

      document.addEventListener('click', (e) => {
        const b = e.target.closest('[data-action]');
        if (!b) return;
        const act = b.dataset.action;
        if (!act || act === 'ubah_pengguna') return;

        if (act === 'detail_buku') {
          const table = window.DASHBOARD_DATA.tables.find((t) => t.id === 'buku');
          const row = table && table.rows.find((r) => String(r.id) === String(b.dataset.id));
          if (!row) return;
          const d = row.detail || {};
          renderDetail(
            row.name,
            'Oleh ' + row.sub,
            [
              ['Kode Buku', row.cells[0] || '—'],
              ['Kategori', row.cells[1] || '—'],
              ['Format Akses', row.cells[2] || '—'],
              ['Stok Fisik', row.cells[3] || '—'],
              ['Penerbit', d.penerbit || '—'],
              ['Tahun Terbit', d.tahun_terbit || '—'],
              ['ISBN', d.isbn || '—'],
              ['Bahasa', d.bahasa || '—'],
              ['Jumlah Halaman', d.jumlah_halaman || '—'],
              ['File Digital', d.format_digital || '—'],
            ],
            `<p style="margin-top:.5rem;"><strong>Deskripsi:</strong> ${esc(d.deskripsi || '—')}</p>`,
            '../public/detail.php?id=' + encodeURIComponent(String(row.id))
          );
          return;
        }

        if (act === 'detail_peminjaman') {
          const table = window.DASHBOARD_DATA.tables.find((t) => t.id === 'peminjaman');
          const row = table && table.rows.find((r) => String(r.id) === String(b.dataset.id));
          if (!row) return;
          const d = row.detail || {};
          const dendaText = Number(d.denda || 0) > 0
            ? 'Rp ' + Number(d.denda).toLocaleString('id-ID') + ' (' + (d.status_denda || '').replace('_', ' ') + ')'
            : 'Tidak ada';
          let extra = '';
          if (d.catatan) extra += `<p><strong>Catatan:</strong> ${esc(d.catatan)}</p>`;
          if (d.alasan_penolakan) extra += `<p style="color:var(--destructive);margin-top:.25rem;"><strong>Alasan Penolakan:</strong> ${esc(d.alasan_penolakan)}</p>`;
          renderDetail(
            row.cells[0] || 'Detail Peminjaman',
            row.name + ' — ' + row.sub,
            [
              ['Pemohon', row.cells[2] || '—'],
              ['Email Pemohon', d.pemohon_email || '—'],
              ['Perpustakaan', d.perpustakaan || '—'],
              ['Diproses Oleh', row.cells[3] || '—'],
              ['Status', (window.DASHBOARD_DATA.statusLabel[row.status] || row.status)],
              ['Tanggal Pengajuan', row.cells[1] || '—'],
              ['Batas Ambil', d.batas_ambil || '—'],
              ['Tanggal Pinjam', d.tanggal_pinjam || '—'],
              ['Jatuh Tempo', d.jatuh_tempo || '—'],
              ['Tanggal Kembali', d.tanggal_kembali || '—'],
              ['Kondisi Kembali', d.kondisi_buku || '—'],
              ['Denda', dendaText],
            ],
            extra,
            null
          );
          return;
        }

        if (!actionCtrl) return;
        document.getElementById('action-title').textContent = b.dataset.label || 'Konfirmasi';
        document.getElementById('action-text').textContent = (b.dataset.confirm || 'Lanjutkan aksi ini?') + (b.dataset.name ? ' ("' + b.dataset.name + '")' : '');
        document.getElementById('action-name').value = act;
        document.getElementById('action-id').value = b.dataset.id || '';
        document.getElementById('action-label').textContent = b.dataset.label || 'Ya';
        const submitBtn = document.getElementById('action-submit');
        if (submitBtn) {
          submitBtn.classList.toggle('d-btn--danger', act !== 'aktifkan_pengguna');
          submitBtn.classList.toggle('d-btn--primary', act === 'aktifkan_pengguna');
        }
        const ic = document.getElementById('action-icon');
        if (ic) ic.setAttribute('icon', b.dataset.icon || 'trash');
        actionCtrl.open();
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
        f.hint.textContent = '(wajib, minimal 8 karakter)';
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
