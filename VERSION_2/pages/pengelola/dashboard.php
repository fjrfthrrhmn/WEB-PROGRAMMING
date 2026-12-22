<?php
declare(strict_types=1);

/**
 * Dashboard Pengelola Perpustakaan DesaBaca.
 *
 * Fitur terimplementasi (terhubung database MySQL via PDO):
 *   - FR-10 / FR-11 : Session & otorisasi role `pengelola` + proteksi CSRF
 *   - FR-12         : Melihat daftar buku + pencarian, filter & paginasi
 *   - FR-13         : Menambahkan buku baru (termasuk upload cover & file digital)
 *   - FR-14         : Mengubah data buku, upload cover/file, & stok fisik
 *   - FR-15         : Menghapus data buku (aman terhadap relasi peminjaman)
 *   - FR-16         : Melihat daftar pengajuan peminjaman + pencarian, filter & paginasi
 *   - FR-17         : Memproses pengajuan peminjaman (Setujui, Tolak, Serahkan Buku, Batalkan)
 *   - FR-18         : Memproses pengembalian buku fisik + hitung keterlambatan & denda
 */

require_once __DIR__ . '/../../hooks/auth.php';
require_once __DIR__ . '/../../hooks/pengelola.php';

// 1. Proteksi session: hanya role 'pengelola' yang boleh mengakses halaman & aksi POST.
$session_user = require_role(['pengelola']);
$pengelola_id = (int) $session_user['id'];
$user_name    = (string) $session_user['nama_lengkap'];
$user_email   = (string) $session_user['email'];

$name_parts = preg_split('/\s+/', trim($user_name)) ?: [];
$initials   = strtoupper(substr($name_parts[0] ?? 'P', 0, 1) . substr($name_parts[1] ?? '', 0, 1));

// 2. Ambil perpustakaan yang dikelola oleh pengelola ini.
$perpustakaan    = pengelola_perpustakaan($pdo, $pengelola_id);
$perpustakaan_id = $perpustakaan !== null ? (int) $perpustakaan['id'] : 0;

// 3. Tangani seluruh aksi POST (Create / Update / Delete / Proses Peminjaman & Pengembalian).
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $redirect_query = trim((string) ($_POST['redirect_query'] ?? ''));
    $redirect_url   = 'dashboard.php' . ($redirect_query !== '' ? '?' . ltrim($redirect_query, '?') : '');

    if (!pengelola_verify_csrf($_POST['csrf_token'] ?? null)) {
        pengelola_set_flash('error', 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.');
        header('Location: ' . $redirect_url);
        exit;
    }

    if ($perpustakaan_id <= 0) {
        pengelola_set_flash('error', 'Data perpustakaan belum tersedia di database.');
        header('Location: ' . $redirect_url);
        exit;
    }

    $action = trim((string) ($_POST['action'] ?? ''));
    $result = ['ok' => false, 'message' => 'Aksi tidak dikenali.'];

    switch ($action) {
        case 'create_book':
            $result = pengelola_create_book($pdo, $pengelola_id, $perpustakaan_id, $_POST, $_FILES);
            break;

        case 'update_book':
            $buku_id = (int) ($_POST['buku_id'] ?? 0);
            $result  = pengelola_update_book($pdo, $pengelola_id, $perpustakaan_id, $buku_id, $_POST, $_FILES);
            break;

        case 'delete_book':
            $buku_id = (int) ($_POST['buku_id'] ?? 0);
            $result  = pengelola_delete_book($pdo, $pengelola_id, $buku_id);
            break;

        case 'setujui_peminjaman':
            $loan_id = (int) ($_POST['peminjaman_id'] ?? 0);
            $result  = pengelola_process_loan($pdo, $pengelola_id, $perpustakaan_id, $loan_id, 'setujui');
            break;

        case 'tolak_peminjaman':
            $loan_id = (int) ($_POST['peminjaman_id'] ?? 0);
            $alasan  = (string) ($_POST['alasan_penolakan'] ?? '');
            $result  = pengelola_process_loan($pdo, $pengelola_id, $perpustakaan_id, $loan_id, 'tolak', $alasan);
            break;

        case 'serahkan_buku':
            $loan_id = (int) ($_POST['peminjaman_id'] ?? 0);
            $result  = pengelola_process_loan($pdo, $pengelola_id, $perpustakaan_id, $loan_id, 'serahkan');
            break;

        case 'batalkan_peminjaman':
            $loan_id = (int) ($_POST['peminjaman_id'] ?? 0);
            $result  = pengelola_process_loan($pdo, $pengelola_id, $perpustakaan_id, $loan_id, 'batalkan');
            break;

        case 'konfirmasi_pengembalian':
            $loan_id = (int) ($_POST['peminjaman_id'] ?? 0);
            $result  = pengelola_process_return($pdo, $pengelola_id, $perpustakaan_id, $loan_id, $_POST);
            break;
    }

    pengelola_set_flash($result['ok'] ? 'success' : 'error', $result['message']);
    header('Location: ' . $redirect_url);
    exit;
}

// 4. Baca filter tab, pencarian, & paginasi GET.
$tab = trim((string) ($_GET['tab'] ?? 'ringkasan'));
if ($tab === 'semua' || !in_array($tab, ['ringkasan', 'buku', 'peminjaman'], true)) {
    $tab = 'ringkasan';
}

$q_buku        = trim((string) ($_GET['q_buku'] ?? ''));
$filter_kat    = (int) ($_GET['kategori'] ?? 0);
$filter_akses  = trim((string) ($_GET['akses'] ?? ''));
$q_pinjam      = trim((string) ($_GET['q_pinjam'] ?? ''));
$filter_status = trim((string) ($_GET['status_pinjam'] ?? ''));
$per_page      = (int) ($_GET['per_page'] ?? 10);
if (!in_array($per_page, [10, 25, 50], true)) {
    $per_page = 10;
}
$page_buku   = max(1, (int) ($_GET['page_buku'] ?? 1));
$page_pinjam = max(1, (int) ($_GET['page_pinjam'] ?? 1));

// Helper pembuat URL query yang mempertahankan filter aktif.
$build_url = static function (array $overrides = []) use (
    $tab,
    $q_buku,
    $filter_kat,
    $filter_akses,
    $q_pinjam,
    $filter_status,
    $per_page,
    $page_buku,
    $page_pinjam
): string {
    $base = [
        'tab'           => $tab !== 'ringkasan' ? $tab : null,
        'q_buku'        => $q_buku !== '' ? $q_buku : null,
        'kategori'      => $filter_kat > 0 ? $filter_kat : null,
        'akses'         => $filter_akses !== '' ? $filter_akses : null,
        'q_pinjam'      => $q_pinjam !== '' ? $q_pinjam : null,
        'status_pinjam' => $filter_status !== '' ? $filter_status : null,
        'per_page'      => $per_page !== 10 ? $per_page : null,
        'page_buku'     => $page_buku > 1 ? $page_buku : null,
        'page_pinjam'   => $page_pinjam > 1 ? $page_pinjam : null,
    ];
    foreach ($overrides as $k => $v) {
        $base[$k] = $v;
    }
    $filtered = array_filter($base, static fn($v): bool => $v !== null && $v !== '' && $v !== 0);
    $qs = http_build_query($filtered);
    return 'dashboard.php' . ($qs !== '' ? '?' . $qs : '');
};

// Query string saat ini untuk dikembalikan setelah POST.
$current_query = ltrim(str_replace('dashboard.php', '', $build_url()), '?');

// 5. Ambil data nyata dari database sesuai tab aktif.
$csrf_token = pengelola_csrf_token();
$flash      = pengelola_take_flash();
$settings   = pengelola_settings($pdo);
$categories = pengelola_categories($pdo);
$stats      = $perpustakaan_id > 0
    ? pengelola_stats($pdo, $perpustakaan_id)
    : ['total_buku' => 0, 'buku_digital' => 0, 'total_eksemplar' => 0, 'tersedia_eksemplar' => 0, 'menunggu' => 0, 'disetujui' => 0, 'dipinjam' => 0, 'terlambat' => 0, 'dikembalikan' => 0];

$ringkasan  = ($tab === 'ringkasan' && $perpustakaan_id > 0)
    ? pengelola_ringkasan($pdo, $perpustakaan_id)
    : ['perlu_tindakan' => [], 'buku_terbaru' => [], 'stok_menipis' => []];

$books_page = ($tab === 'buku' && $perpustakaan_id > 0)
    ? pengelola_books_paginated($pdo, $perpustakaan_id, $q_buku, $filter_kat, $filter_akses, $page_buku, $per_page)
    : ['rows' => [], 'total' => 0, 'page' => 1, 'per_page' => $per_page, 'total_pages' => 1];

$loans_page = ($tab === 'peminjaman' && $perpustakaan_id > 0)
    ? pengelola_loans_paginated($pdo, $perpustakaan_id, $q_pinjam, $filter_status, $page_pinjam, $per_page)
    : ['rows' => [], 'total' => 0, 'page' => 1, 'per_page' => $per_page, 'total_pages' => 1];

$label_akses = [
    'fisik'    => 'Fisik',
    'digital'  => 'Digital',
    'keduanya' => 'Fisik & Digital',
];

$label_status_pinjam = [
    'diajukan'     => ['label' => 'Menunggu',     'class' => 'd-st--menunggu'],
    'disetujui'    => ['label' => 'Siap Diambil', 'class' => 'd-st--disetujui'],
    'dipinjam'     => ['label' => 'Dipinjam',     'class' => 'd-st--dipinjam'],
    'terlambat'    => ['label' => 'Terlambat',    'class' => 'd-st--terlambat'],
    'dikembalikan' => ['label' => 'Dikembalikan', 'class' => 'd-st--dikembalikan'],
    'ditolak'      => ['label' => 'Ditolak',      'class' => 'd-st--ditolak'],
    'dibatalkan'   => ['label' => 'Dibatalkan',   'class' => 'd-st--nonaktif'],
];

$label_kondisi = [
    'baik'         => 'Baik',
    'rusak_ringan' => 'Rusak Ringan',
    'rusak_berat'  => 'Rusak Berat',
    'hilang'       => 'Hilang',
];

$tab_meta = [
    'ringkasan'  => [
        'title'    => 'Ringkasan Operasional',
        'subtitle' => 'Pantau statistik koleksi, pengajuan yang perlu segera diproses, dan stok buku yang menipis.',
    ],
    'buku'       => [
        'title'    => 'Kelola Katalog Buku',
        'subtitle' => 'Tambah, ubah, upload cover & file buku digital, serta atur stok fisik perpustakaan.',
    ],
    'peminjaman' => [
        'title'    => 'Peminjaman & Pengembalian',
        'subtitle' => 'Verifikasi pengajuan warga, catat serah-terima buku fisik, dan konfirmasi pengembalian.',
    ],
][$tab];

/** Helper pembuat payload JSON untuk tombol Ubah Buku. */
$book_json = static function (array $buku): string {
    return json_encode([
        'id'              => (int) $buku['id'],
        'kategori_id'     => (int) $buku['kategori_id'],
        'judul'           => $buku['judul'],
        'penulis'         => $buku['penulis'],
        'penerbit'        => $buku['penerbit'] ?? '',
        'tahun_terbit'    => $buku['tahun_terbit'] ?? '',
        'isbn'            => $buku['isbn'] ?? '',
        'bahasa'          => $buku['bahasa'] ?? 'Indonesia',
        'jumlah_halaman'  => $buku['jumlah_halaman'] ?? '',
        'deskripsi'       => $buku['deskripsi'] ?? '',
        'cover'           => $buku['cover'] ?? '',
        'tipe_akses'      => (string) $buku['tipe_akses'],
        'jumlah_total'    => (int) ($buku['jumlah_total'] ?? 0),
        'jumlah_tersedia' => (int) ($buku['jumlah_tersedia'] ?? 0),
        'lokasi_rak'      => $buku['lokasi_rak'] ?? '',
        'kondisi'         => $buku['kondisi'] ?? 'baik',
        'file_path'       => $buku['file_path'] ?? '',
        'format_file'     => $buku['format_file'] ?? 'pdf',
        'ukuran_file'     => $buku['ukuran_file'] ?? '',
        'status_digital'  => $buku['status_digital'] ?? 'tersedia',
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}';
};
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>DesaBaca - Dashboard Pengelola</title>
    <link rel="icon" type="image/png" href="../../assets/logo.png" />

    <!-- Tailwind CSS v4 browser CDN -->
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
      href="https://fonts.googleapis.com/css2?family=Geist:wght@100..900&family=JetBrains+Mono:wght@400..700&display=swap"
      rel="stylesheet"
    />

    <!-- Project styles -->
    <link rel="stylesheet" href="../../styles/global.css" />
    <link rel="stylesheet" href="../../styles/dashboard.css" />

    <style>
      @keyframes modal-in {
        from {
          opacity: 0;
          transform: translateY(8px) scale(0.98);
        }
        to {
          opacity: 1;
          transform: none;
        }
      }

      dialog.p-modal {
        margin: auto;
        width: calc(100% - 2rem);
        border: 0;
        padding: 0;
        background: transparent;
        color: var(--foreground);
      }

      dialog.p-modal::backdrop {
        background: color-mix(in oklch, var(--foreground) 45%, transparent);
        backdrop-filter: blur(4px);
      }

      dialog.p-modal[open] {
        animation: modal-in 180ms ease-out;
      }

      .p-modal__panel {
        background: var(--card);
        border: 1px solid var(--border);
        border-radius: var(--radius);
        box-shadow: var(--shadow-lg);
        max-height: 90vh;
        overflow-y: auto;
      }

      .p-field label {
        display: block;
        font-size: 0.78rem;
        font-weight: 500;
        color: var(--foreground);
        margin-bottom: 0.35rem;
      }

      .p-field input[type="file"] {
        height: auto;
        padding: 0.5rem 0.75rem;
        font-size: 0.82rem;
        cursor: pointer;
      }

      .p-field textarea {
        width: 100%;
        padding: 0.6rem 0.75rem;
        border-radius: 0.9rem;
        border: 1px solid var(--input);
        background: var(--card);
        color: var(--card-foreground);
        font: inherit;
        font-size: 0.85rem;
        outline: none;
        resize: vertical;
      }

      .p-field textarea:focus {
        border-color: var(--ring);
        box-shadow: 0 0 0 2px var(--ring);
      }

      .p-alert {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 1rem;
        padding: 0.9rem 1.25rem;
        border-radius: var(--radius);
        font-size: 0.875rem;
        border: 1px solid var(--border);
      }

      .p-alert--success {
        background: color-mix(in oklch, var(--chart-5) 14%, white);
        border-color: color-mix(in oklch, var(--chart-5) 35%, white);
        color: oklch(0.36 0.09 165);
      }

      .p-alert--error {
        background: color-mix(in oklch, var(--destructive) 10%, white);
        border-color: color-mix(in oklch, var(--destructive) 30%, white);
        color: oklch(0.45 0.18 25);
      }

      .p-thumb {
        width: 2.5rem;
        height: 3.1rem;
        border-radius: 0.55rem;
        object-fit: cover;
        flex: none;
        border: 1px solid var(--border);
        background: var(--muted);
      }
    </style>
  </head>

  <body class="dash bg-[var(--background)]" data-denda-per-hari="<?= e($settings['denda_per_hari']) ?>">
    <div class="mx-auto max-w-7xl space-y-5 p-3 sm:p-5">
      <!-- Navigation -->
      <header class="d-nav">
        <a href="dashboard.php" class="flex shrink-0 items-center gap-2">
          <img src="../../assets/logo.png" alt="Logo DesaBaca" class="h-10 w-auto" />
          <span class="text-xl font-semibold">DesaBaca.</span>
        </a>

        <nav class="d-tabs" aria-label="Navigasi dashboard pengelola">
          <a href="dashboard.php" class="d-tab" <?= $tab === 'ringkasan' ? 'aria-current="page"' : '' ?>>Ringkasan</a>
          <a href="dashboard.php?tab=buku" class="d-tab" <?= $tab === 'buku' ? 'aria-current="page"' : '' ?>>Kelola Katalog Buku</a>
          <a href="dashboard.php?tab=peminjaman" class="d-tab" <?= $tab === 'peminjaman' ? 'aria-current="page"' : '' ?>>Peminjaman &amp; Pengembalian</a>
        </nav>

        <div class="flex items-center gap-2.5">
          <div class="flex items-center gap-2.5">
            <span class="d-avatar" aria-hidden="true"><?= e($initials) ?></span>
            <div class="hidden leading-tight xl:block">
              <p class="text-sm font-medium"><?= e($user_name) ?></p>
              <p class="muted text-xs"><?= e($user_email) ?></p>
            </div>
          </div>
          <a href="../public/beranda.php" target="_blank" rel="noopener" class="d-ibtn" title="Buka situs publik di tab baru" aria-label="Buka situs publik">
            <re-icon icon="arrow-right-up" class="size-5 stroke-2"></re-icon>
          </a>
          <a href="../app/profil.php" class="d-btn d-btn--sm" title="Profil saya">
            <span class="d-btn__ic"><re-icon icon="user" class="size-4 stroke-2"></re-icon></span>
            Profil
          </a>
          <a href="../auth/logout.php" class="d-btn d-btn--sm" title="Keluar dari akun pengelola">
            <span class="d-btn__ic text-rose-600"><re-icon icon="logout4" class="size-4 stroke-2"></re-icon></span>
            Keluar
          </a>
        </div>
      </header>

      <main class="space-y-5">
        <!-- Flash Message -->
        <?php if ($flash !== null): ?>
          <div
            role="status"
            class="p-alert <?= ($flash['type'] ?? '') === 'error' ? 'p-alert--error' : 'p-alert--success' ?>"
          >
            <p>
              <strong><?= ($flash['type'] ?? '') === 'error' ? 'Perhatian:' : 'Berhasil:' ?></strong>
              <?= e($flash['message'] ?? '') ?>
            </p>
            <a href="<?= e($build_url()) ?>" class="shrink-0 text-xs font-semibold underline opacity-80 hover:opacity-100">
              Tutup
            </a>
          </div>
        <?php endif; ?>

        <!-- Page Header -->
        <section class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
          <div>
            <p class="text-xs font-medium uppercase tracking-wider text-[var(--primary)]">
              Panel Pengelola · <?= e($perpustakaan['nama'] ?? 'Perpustakaan Desa') ?>
            </p>
            <h1 class="mt-1 text-3xl font-normal tracking-tight"><?= e($tab_meta['title']) ?></h1>
            <p class="muted mt-1 text-sm"><?= e($tab_meta['subtitle']) ?></p>
          </div>
          <?php if ($tab === 'buku'): ?>
            <div class="flex flex-wrap items-center gap-2.5">
              <button type="button" id="btn-tambah-buku" class="d-btn d-btn--primary">
                <span class="d-btn__ic"><re-icon icon="add" class="size-5 stroke-2"></re-icon></span>
                Tambah Buku
              </button>
            </div>
          <?php endif; ?>
        </section>

        <!-- TAB 1: RINGKASAN (KPI + Perlu Tindakan + Buku Terbaru + Stok Menipis) -->
        <?php if ($tab === 'ringkasan'): ?>
          <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Statistik pengelola">
            <article class="d-kpi d-kpi--primary">
              <div class="flex items-start justify-between gap-3">
                <div>
                  <p class="d-kpi__label">Total Judul Buku</p>
                  <div class="mt-2 flex flex-wrap items-center gap-2">
                    <span class="d-kpi__val"><?= $stats['total_buku'] ?></span>
                    <span class="d-chip"><?= $stats['buku_digital'] ?> digital</span>
                  </div>
                </div>
                <span class="d-kpi__ic d-kpi__ic--0"><re-icon icon="book" class="size-5 stroke-2"></re-icon></span>
              </div>
              <p class="d-kpi__last">Tercatat di katalog <b>DesaBaca</b></p>
            </article>

            <article class="d-kpi">
              <div class="flex items-start justify-between gap-3">
                <div>
                  <p class="d-kpi__label">Stok Fisik Tersedia</p>
                  <div class="mt-2 flex flex-wrap items-center gap-2">
                    <span class="d-kpi__val"><?= $stats['tersedia_eksemplar'] ?></span>
                    <span class="d-chip">dari <?= $stats['total_eksemplar'] ?> eks</span>
                  </div>
                </div>
                <span class="d-kpi__ic d-kpi__ic--1"><re-icon icon="book-open" class="size-5 stroke-2"></re-icon></span>
              </div>
              <p class="d-kpi__last">Siap dipinjam di <b>Balai Desa</b></p>
            </article>

            <article class="d-kpi">
              <div class="flex items-start justify-between gap-3">
                <div>
                  <p class="d-kpi__label">Pengajuan Menunggu</p>
                  <div class="mt-2 flex flex-wrap items-center gap-2">
                    <span class="d-kpi__val"><?= $stats['menunggu'] ?></span>
                    <span class="d-chip"><?= $stats['disetujui'] ?> siap diambil</span>
                  </div>
                </div>
                <span class="d-kpi__ic d-kpi__ic--2"><re-icon icon="document" class="size-5 stroke-2"></re-icon></span>
              </div>
              <p class="d-kpi__last">Perlu verifikasi pengelola</p>
            </article>

            <article class="d-kpi">
              <div class="flex items-start justify-between gap-3">
                <div>
                  <p class="d-kpi__label">Sedang Dipinjam</p>
                  <div class="mt-2 flex flex-wrap items-center gap-2">
                    <span class="d-kpi__val"><?= $stats['dipinjam'] ?></span>
                    <span class="d-chip <?= $stats['terlambat'] > 0 ? 'd-chip--bad' : 'd-chip--good' ?>">
                      <?= $stats['terlambat'] > 0 ? $stats['terlambat'] . ' terlambat' : $stats['dikembalikan'] . ' selesai' ?>
                    </span>
                  </div>
                </div>
                <span class="d-kpi__ic d-kpi__ic--3"><re-icon icon="clock-square" class="size-5 stroke-2"></re-icon></span>
              </div>
              <p class="d-kpi__last">
                Durasi: <b><?= e($settings['durasi_pinjam_hari']) ?> hr</b> · Denda <b>Rp <?= number_format((int) $settings['denda_per_hari'], 0, ',', '.') ?>/hr</b>
              </p>
            </article>
          </section>

          <section class="grid gap-5 lg:grid-cols-[1.35fr_1fr]">
            <!-- Perlu Ditindaklanjuti -->
            <article class="d-card flex flex-col">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <h2 class="d-card__title">Perlu Ditindaklanjuti</h2>
                  <p class="muted mt-0.5 text-sm">Pengajuan menunggu, siap diambil, dan keterlambatan terbaru.</p>
                </div>
                <a href="dashboard.php?tab=peminjaman" class="d-btn d-btn--sm">
                  <span class="d-btn__ic"><re-icon icon="arrow-right-up" class="size-4 stroke-2"></re-icon></span>
                  Semua Peminjaman
                </a>
              </div>

              <div class="mt-4 space-y-3">
                <?php if ($ringkasan['perlu_tindakan'] === []): ?>
                  <p class="muted py-10 text-center text-sm">Tidak ada transaksi yang perlu ditindaklanjuti saat ini.</p>
                <?php else: ?>
                  <?php foreach ($ringkasan['perlu_tindakan'] as $loan): ?>
                    <?php
                    $lid     = (int) $loan['id'];
                    $st      = (string) $loan['status'];
                    $st_meta = $label_status_pinjam[$st] ?? ['label' => $st, 'class' => 'd-st--nonaktif'];
                    ?>
                    <div class="flex flex-col gap-3 rounded-2xl border border-[var(--border)] p-3.5 sm:flex-row sm:items-center sm:justify-between">
                      <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                          <span class="d-mono text-xs font-semibold"><?= e($loan['kode_peminjaman']) ?></span>
                          <span class="d-st <?= $st_meta['class'] ?>"><?= e($st_meta['label']) ?></span>
                        </div>
                        <p class="mt-1 truncate text-sm font-medium"><?= e($loan['daftar_buku']) ?></p>
                        <p class="muted text-xs">
                          Pemohon: <?= e($loan['pemohon_nama']) ?> · <?= e(pengelola_tanggal($loan['tanggal_pengajuan'])) ?>
                        </p>
                      </div>
                      <div class="flex shrink-0 flex-wrap gap-1.5">
                        <?php if ($st === 'diajukan'): ?>
                          <form method="post" action="dashboard.php" class="inline">
                            <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>" />
                            <input type="hidden" name="redirect_query" value="<?= e($current_query) ?>" />
                            <input type="hidden" name="action" value="setujui_peminjaman" />
                            <input type="hidden" name="peminjaman_id" value="<?= $lid ?>" />
                            <button type="submit" class="d-act d-act--ok">
                              <re-icon icon="check" class="size-4 stroke-2"></re-icon>
                              Setujui
                            </button>
                          </form>
                          <button
                            type="button"
                            class="d-act d-act--no"
                            data-reject-loan="<?= $lid ?>"
                            data-loan-code="<?= e($loan['kode_peminjaman']) ?>"
                            data-loan-user="<?= e($loan['pemohon_nama']) ?>"
                          >
                            <re-icon icon="close" class="size-4 stroke-2"></re-icon>
                            Tolak
                          </button>
                        <?php elseif ($st === 'disetujui'): ?>
                          <form method="post" action="dashboard.php" class="inline">
                            <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>" />
                            <input type="hidden" name="redirect_query" value="<?= e($current_query) ?>" />
                            <input type="hidden" name="action" value="serahkan_buku" />
                            <input type="hidden" name="peminjaman_id" value="<?= $lid ?>" />
                            <button type="submit" class="d-act d-act--ok">
                              <re-icon icon="book-open" class="size-4 stroke-2"></re-icon>
                              Serahkan
                            </button>
                          </form>
                        <?php elseif ($st === 'terlambat'): ?>
                          <button
                            type="button"
                            class="d-act d-act--ok"
                            data-return-loan="<?= $lid ?>"
                            data-loan-code="<?= e($loan['kode_peminjaman']) ?>"
                            data-loan-user="<?= e($loan['pemohon_nama']) ?>"
                            data-loan-books="<?= e($loan['daftar_buku']) ?>"
                            data-due-date="<?= e($loan['tanggal_jatuh_tempo'] ?? '') ?>"
                            data-due-label="<?= e(pengelola_tanggal($loan['tanggal_jatuh_tempo'])) ?>"
                          >
                            <re-icon icon="check" class="size-4 stroke-2"></re-icon>
                            Kembali
                          </button>
                        <?php endif; ?>
                      </div>
                    </div>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>
            </article>

            <!-- Kolom Kanan: Stok Menipis & Buku Terbaru -->
            <div class="space-y-5">
              <article class="d-card">
                <div class="flex items-center justify-between gap-2">
                  <div>
                    <h2 class="d-card__title">Stok Fisik Menipis</h2>
                    <p class="muted mt-0.5 text-sm">Buku dengan stok tersedia 0 atau 1 eksemplar.</p>
                  </div>
                  <a href="dashboard.php?tab=buku" class="text-xs font-medium text-[var(--primary)] hover:underline">Lihat katalog &rarr;</a>
                </div>
                <div class="mt-4 space-y-2.5">
                  <?php if ($ringkasan['stok_menipis'] === []): ?>
                    <p class="muted py-4 text-center text-sm">Semua stok buku fisik masih aman.</p>
                  <?php else: ?>
                    <?php foreach ($ringkasan['stok_menipis'] as $sb): ?>
                      <div class="flex items-center justify-between gap-3 rounded-xl border border-[var(--border)] px-3 py-2.5">
                        <div class="min-w-0">
                          <p class="truncate text-sm font-medium"><?= e($sb['judul']) ?></p>
                          <p class="muted text-xs"><?= e($sb['kategori_nama']) ?> · Tersisa <b><?= (int) $sb['jumlah_tersedia'] ?>/<?= (int) $sb['jumlah_total'] ?></b></p>
                        </div>
                        <button type="button" class="d-act shrink-0" data-edit-book="<?= e($book_json($sb)) ?>">
                          <re-icon icon="pen" class="size-4 stroke-2"></re-icon>
                          Atur Stok
                        </button>
                      </div>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </div>
              </article>

              <article class="d-card">
                <div class="flex items-center justify-between gap-2">
                  <div>
                    <h2 class="d-card__title">Koleksi Terbaru</h2>
                    <p class="muted mt-0.5 text-sm">5 buku terakhir yang masuk ke katalog.</p>
                  </div>
                  <a href="dashboard.php?tab=buku" class="text-xs font-medium text-[var(--primary)] hover:underline">Kelola buku &rarr;</a>
                </div>
                <div class="mt-4 space-y-2.5">
                  <?php if ($ringkasan['buku_terbaru'] === []): ?>
                    <p class="muted py-4 text-center text-sm">Belum ada koleksi buku.</p>
                  <?php else: ?>
                    <?php foreach ($ringkasan['buku_terbaru'] as $bt): ?>
                      <?php
                      $coverSrc = !empty($bt['cover']) ? '../../' . ltrim((string) $bt['cover'], '/') : '';
                      $hue = 230 + (crc32((string) $bt['judul']) % 70);
                      ?>
                      <div class="flex items-center gap-3 rounded-xl border border-[var(--border)] px-3 py-2">
                        <?php if ($coverSrc !== ''): ?>
                          <img src="<?= e($coverSrc) ?>" alt="" class="p-thumb" loading="lazy" />
                        <?php else: ?>
                          <span class="d-tile" style="--h:<?= $hue ?>">
                            <?= e(mb_strtoupper(mb_substr((string) $bt['judul'], 0, 1))) ?>
                          </span>
                        <?php endif; ?>
                        <div class="min-w-0 flex-1">
                          <p class="truncate text-sm font-medium"><?= e($bt['judul']) ?></p>
                          <p class="muted truncate text-xs"><?= e($bt['penulis']) ?> · <?= e($bt['kategori_nama']) ?></p>
                        </div>
                        <span class="d-st <?= $bt['tipe_akses'] === 'digital' ? 'd-st--digital' : 'd-st--tersedia' ?>">
                          <?= e($label_akses[$bt['tipe_akses']] ?? $bt['tipe_akses']) ?>
                        </span>
                      </div>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </div>
              </article>
            </div>
          </section>
        <?php endif; ?>

        <!-- TAB 2: KELOLA KATALOG BUKU (FR-12..FR-15 + Paginasi) -->
        <?php if ($tab === 'buku'): ?>
          <?php
          $books       = $books_page['rows'];
          $total_books = $books_page['total'];
          $cur_pb      = $books_page['page'];
          $tot_pb      = $books_page['total_pages'];
          $from_b      = $total_books > 0 ? (($cur_pb - 1) * $books_page['per_page']) + 1 : 0;
          $to_b        = min($cur_pb * $books_page['per_page'], $total_books);
          ?>
          <section id="kelola-buku" class="d-card" aria-labelledby="heading-buku">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
              <div>
                <h2 id="heading-buku" class="d-card__title">Data Koleksi Buku</h2>
                <p class="muted mt-0.5 text-sm">
                  Total <b><?= $total_books ?></b> judul buku sesuai filter.
                </p>
              </div>

              <form method="get" action="dashboard.php#kelola-buku" class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                <input type="hidden" name="tab" value="buku" />
                <?php if ($per_page !== 10): ?>
                  <input type="hidden" name="per_page" value="<?= $per_page ?>" />
                <?php endif; ?>

                <label class="d-search sm:w-56">
                  <span class="sr-only">Cari buku</span>
                  <re-icon icon="search" class="size-4 stroke-2"></re-icon>
                  <input
                    type="search"
                    name="q_buku"
                    value="<?= e($q_buku) ?>"
                    placeholder="Cari judul, penulis, ISBN..."
                    autocomplete="off"
                  />
                </label>

                <span class="d-select d-select--sm">
                  <select name="kategori" aria-label="Filter kategori">
                    <option value="0">Semua Kategori</option>
                    <?php foreach ($categories as $kat): ?>
                      <option value="<?= (int) $kat['id'] ?>" <?= $filter_kat === (int) $kat['id'] ? 'selected' : '' ?>>
                        <?= e($kat['nama']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <re-icon icon="chevron-down" class="size-4 stroke-2"></re-icon>
                </span>

                <span class="d-select d-select--sm">
                  <select name="akses" aria-label="Filter tipe akses">
                    <option value="">Semua Format</option>
                    <option value="fisik" <?= $filter_akses === 'fisik' ? 'selected' : '' ?>>Fisik</option>
                    <option value="digital" <?= $filter_akses === 'digital' ? 'selected' : '' ?>>Digital</option>
                    <option value="keduanya" <?= $filter_akses === 'keduanya' ? 'selected' : '' ?>>Fisik &amp; Digital</option>
                  </select>
                  <re-icon icon="chevron-down" class="size-4 stroke-2"></re-icon>
                </span>

                <button type="submit" class="d-btn d-btn--sm d-btn--primary">
                  <span class="d-btn__ic"><re-icon icon="search" class="size-4 stroke-2"></re-icon></span>
                  Cari
                </button>

                <?php if ($q_buku !== '' || $filter_kat > 0 || $filter_akses !== ''): ?>
                  <a href="dashboard.php?tab=buku" class="d-btn d-btn--sm">Reset</a>
                <?php endif; ?>
              </form>
            </div>

            <div class="d-twrap">
              <table class="d-table">
                <thead>
                  <tr>
                    <th scope="col">Info Buku</th>
                    <th scope="col">Kode</th>
                    <th scope="col">Kategori</th>
                    <th scope="col">Format</th>
                    <th scope="col">Stok / File</th>
                    <th scope="col">Status</th>
                    <th scope="col">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if ($books === []): ?>
                    <tr>
                      <td class="d-empty" colspan="7">
                        Tidak ada buku yang cocok dengan pencarian Anda.
                      </td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($books as $buku): ?>
                      <?php
                      $bid      = (int) $buku['id'];
                      $total    = (int) $buku['jumlah_total'];
                      $tersedia = (int) $buku['jumlah_tersedia'];
                      $tipe     = (string) $buku['tipe_akses'];
                      $kode     = 'BK-' . str_pad((string) $bid, 4, '0', STR_PAD_LEFT);
                      $hue      = 230 + (crc32((string) $buku['judul']) % 70);
                      $coverSrc = !empty($buku['cover']) ? '../../' . ltrim((string) $buku['cover'], '/') : '';

                      if ($tipe === 'digital') {
                          $st_class = $buku['status_digital'] === 'tersedia' ? 'd-st--digital' : 'd-st--nonaktif';
                          $st_label = $buku['status_digital'] === 'tersedia' ? 'Digital' : 'Nonaktif';
                      } elseif ($tersedia === 0) {
                          $st_class = 'd-st--habis';
                          $st_label = 'Habis';
                      } elseif ($tersedia < $total) {
                          $st_class = 'd-st--terbatas';
                          $st_label = 'Stok Menipis';
                      } else {
                          $st_class = 'd-st--tersedia';
                          $st_label = 'Tersedia';
                      }
                      ?>
                      <tr>
                        <td>
                          <div class="flex items-center gap-3">
                            <?php if ($coverSrc !== ''): ?>
                              <img src="<?= e($coverSrc) ?>" alt="" class="p-thumb" loading="lazy" />
                            <?php else: ?>
                              <span class="d-tile" style="--h:<?= $hue ?>">
                                <?= e(mb_strtoupper(mb_substr((string) $buku['judul'], 0, 1))) ?>
                              </span>
                            <?php endif; ?>
                            <div class="min-w-0">
                              <p class="truncate font-medium max-w-xs"><?= e($buku['judul']) ?></p>
                              <p class="muted truncate text-xs max-w-xs">
                                <?= e($buku['penulis']) ?>
                                <?php if (!empty($buku['tahun_terbit'])): ?>
                                  · <?= e($buku['tahun_terbit']) ?>
                                <?php endif; ?>
                                <?php if (!empty($buku['penerbit'])): ?>
                                  · <?= e($buku['penerbit']) ?>
                                <?php endif; ?>
                              </p>
                            </div>
                          </div>
                        </td>
                        <td class="d-mono"><?= e($kode) ?></td>
                        <td><?= e($buku['kategori_nama']) ?></td>
                        <td><?= e($label_akses[$tipe] ?? $tipe) ?></td>
                        <td>
                          <?php if ($tipe !== 'digital'): ?>
                            <div class="font-medium"><?= $tersedia ?> / <?= $total ?> eks</div>
                            <?php if (!empty($buku['lokasi_rak'])): ?>
                              <div class="muted text-xs">Rak <?= e($buku['lokasi_rak']) ?></div>
                            <?php endif; ?>
                          <?php endif; ?>
                          <?php if ($tipe === 'digital' || $tipe === 'keduanya'): ?>
                            <div class="muted text-xs uppercase">
                              <?= e($buku['format_file']) ?>
                              <?php if (!empty($buku['ukuran_file'])): ?>
                                · <?= number_format((int) $buku['ukuran_file'], 0, ',', '.') ?> KB
                              <?php endif; ?>
                            </div>
                          <?php endif; ?>
                        </td>
                        <td>
                          <span class="d-st <?= $st_class ?>"><?= e($st_label) ?></span>
                        </td>
                        <td>
                          <div class="flex flex-wrap gap-1.5">
                            <button type="button" class="d-act" data-edit-book="<?= e($book_json($buku)) ?>">
                              <re-icon icon="pen" class="size-4 stroke-2"></re-icon>
                              Ubah
                            </button>
                            <button
                              type="button"
                              class="d-act d-act--no"
                              data-delete-book="<?= $bid ?>"
                              data-book-title="<?= e($buku['judul']) ?>"
                            >
                              <re-icon icon="trash" class="size-4 stroke-2"></re-icon>
                              Hapus
                            </button>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>

            <!-- Paginasi Buku -->
            <div class="d-tfooter">
              <p class="d-pager__info">
                Menampilkan <b><?= $from_b ?>–<?= $to_b ?></b> dari <b><?= $total_books ?></b> buku
              </p>
              <div class="d-tfooter__right">
                <form method="get" action="dashboard.php#kelola-buku" class="d-pager__size">
                  <input type="hidden" name="tab" value="buku" />
                  <?php if ($q_buku !== ''): ?><input type="hidden" name="q_buku" value="<?= e($q_buku) ?>" /><?php endif; ?>
                  <?php if ($filter_kat > 0): ?><input type="hidden" name="kategori" value="<?= $filter_kat ?>" /><?php endif; ?>
                  <?php if ($filter_akses !== ''): ?><input type="hidden" name="akses" value="<?= e($filter_akses) ?>" /><?php endif; ?>
                  <span>Tampilkan</span>
                  <select name="per_page" class="d-size" onchange="this.form.submit()" aria-label="Jumlah data per halaman">
                    <?php foreach ([10, 25, 50] as $sz): ?>
                      <option value="<?= $sz ?>" <?= $per_page === $sz ? 'selected' : '' ?>><?= $sz ?></option>
                    <?php endforeach; ?>
                  </select>
                </form>

                <nav class="d-pager" aria-label="Navigasi halaman katalog buku">
                  <a
                    href="<?= e($build_url(['page_buku' => max(1, $cur_pb - 1)])) ?>#kelola-buku"
                    class="d-pager__btn"
                    <?= $cur_pb <= 1 ? 'aria-disabled="true" tabindex="-1"' : '' ?>
                    aria-label="Halaman sebelumnya"
                  >&lsaquo;</a>
                  <?php foreach (pengelola_page_window($cur_pb, $tot_pb) as $item): ?>
                    <?php if ($item === '...'): ?>
                      <span class="d-pager__dots" aria-hidden="true">&hellip;</span>
                    <?php else: ?>
                      <a
                        href="<?= e($build_url(['page_buku' => $item > 1 ? $item : null])) ?>#kelola-buku"
                        class="d-pager__btn"
                        <?= $item === $cur_pb ? 'aria-current="page"' : '' ?>
                      ><?= $item ?></a>
                    <?php endif; ?>
                  <?php endforeach; ?>
                  <a
                    href="<?= e($build_url(['page_buku' => min($tot_pb, $cur_pb + 1)])) ?>#kelola-buku"
                    class="d-pager__btn"
                    <?= $cur_pb >= $tot_pb ? 'aria-disabled="true" tabindex="-1"' : '' ?>
                    aria-label="Halaman berikutnya"
                  >&rsaquo;</a>
                </nav>
              </div>
            </div>
          </section>
        <?php endif; ?>

        <!-- TAB 3: PENGAJUAN PEMINJAMAN & PENGEMBALIAN (FR-16..FR-18 + Paginasi) -->
        <?php if ($tab === 'peminjaman'): ?>
          <?php
          $loans       = $loans_page['rows'];
          $total_loans = $loans_page['total'];
          $cur_pp      = $loans_page['page'];
          $tot_pp      = $loans_page['total_pages'];
          $from_p      = $total_loans > 0 ? (($cur_pp - 1) * $loans_page['per_page']) + 1 : 0;
          $to_p        = min($cur_pp * $loans_page['per_page'], $total_loans);
          ?>
          <section id="kelola-peminjaman" class="d-card" aria-labelledby="heading-peminjaman">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
              <div>
                <h2 id="heading-peminjaman" class="d-card__title">Pengajuan Peminjaman &amp; Pengembalian Buku Fisik</h2>
                <p class="muted mt-0.5 text-sm">
                  Total <b><?= $total_loans ?></b> transaksi peminjaman sesuai filter.
                </p>
              </div>

              <form method="get" action="dashboard.php#kelola-peminjaman" class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                <input type="hidden" name="tab" value="peminjaman" />
                <?php if ($per_page !== 10): ?>
                  <input type="hidden" name="per_page" value="<?= $per_page ?>" />
                <?php endif; ?>

                <label class="d-search sm:w-56">
                  <span class="sr-only">Cari peminjaman</span>
                  <re-icon icon="search" class="size-4 stroke-2"></re-icon>
                  <input
                    type="search"
                    name="q_pinjam"
                    value="<?= e($q_pinjam) ?>"
                    placeholder="Cari kode, pemohon, buku..."
                    autocomplete="off"
                  />
                </label>

                <span class="d-select d-select--sm">
                  <select name="status_pinjam" aria-label="Filter status peminjaman">
                    <option value="">Semua Status</option>
                    <?php foreach ($label_status_pinjam as $st_key => $st_meta): ?>
                      <option value="<?= e($st_key) ?>" <?= $filter_status === $st_key ? 'selected' : '' ?>>
                        <?= e($st_meta['label']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <re-icon icon="chevron-down" class="size-4 stroke-2"></re-icon>
                </span>

                <button type="submit" class="d-btn d-btn--sm d-btn--primary">
                  <span class="d-btn__ic"><re-icon icon="search" class="size-4 stroke-2"></re-icon></span>
                  Cari
                </button>

                <?php if ($q_pinjam !== '' || $filter_status !== ''): ?>
                  <a href="dashboard.php?tab=peminjaman" class="d-btn d-btn--sm">Reset</a>
                <?php endif; ?>
              </form>
            </div>

            <div class="d-twrap">
              <table class="d-table">
                <thead>
                  <tr>
                    <th scope="col">Buku Dipinjam</th>
                    <th scope="col">Kode</th>
                    <th scope="col">Pemohon</th>
                    <th scope="col">Jadwal</th>
                    <th scope="col">Status</th>
                    <th scope="col">Aksi Pengelola</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if ($loans === []): ?>
                    <tr>
                      <td class="d-empty" colspan="6">
                        Belum ada data pengajuan peminjaman yang sesuai.
                      </td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($loans as $loan): ?>
                      <?php
                      $lid     = (int) $loan['id'];
                      $st      = (string) $loan['status'];
                      $st_meta = $label_status_pinjam[$st] ?? ['label' => $st, 'class' => 'd-st--nonaktif'];
                      $hue     = 230 + (crc32((string) $loan['daftar_buku']) % 70);
                      ?>
                      <tr>
                        <td>
                          <div class="flex items-center gap-3">
                            <span class="d-tile" style="--h:<?= $hue ?>">
                              <?= (int) $loan['total_eksemplar'] ?>
                            </span>
                            <div class="min-w-0">
                              <p class="font-medium max-w-xs"><?= e($loan['daftar_buku']) ?></p>
                              <?php if (!empty($loan['alasan_penolakan'])): ?>
                                <p class="text-xs text-rose-600">Alasan tolak: <?= e($loan['alasan_penolakan']) ?></p>
                              <?php elseif (!empty($loan['catatan'])): ?>
                                <p class="muted text-xs max-w-xs truncate"><?= e($loan['catatan']) ?></p>
                              <?php endif; ?>
                            </div>
                          </div>
                        </td>
                        <td class="d-mono"><?= e($loan['kode_peminjaman']) ?></td>
                        <td>
                          <p class="font-medium"><?= e($loan['pemohon_nama']) ?></p>
                          <p class="muted text-xs"><?= e($loan['pemohon_email']) ?></p>
                        </td>
                        <td class="text-xs leading-relaxed">
                          <div>Diajukan: <b><?= e(pengelola_tanggal($loan['tanggal_pengajuan'])) ?></b></div>
                          <?php if ($st === 'disetujui' && !empty($loan['batas_ambil'])): ?>
                            <div class="text-[var(--primary)]">Batas ambil: <?= e(pengelola_tanggal($loan['batas_ambil'])) ?></div>
                          <?php endif; ?>
                          <?php if (!empty($loan['tanggal_pinjam'])): ?>
                            <div>Pinjam: <?= e(pengelola_tanggal($loan['tanggal_pinjam'])) ?></div>
                          <?php endif; ?>
                          <?php if (!empty($loan['tanggal_jatuh_tempo'])): ?>
                            <div>Jatuh tempo: <b><?= e(pengelola_tanggal($loan['tanggal_jatuh_tempo'])) ?></b></div>
                          <?php endif; ?>
                          <?php if (!empty($loan['tanggal_kembali'])): ?>
                            <div class="text-emerald-700">
                              Kembali: <?= e(pengelola_tanggal($loan['tanggal_kembali'])) ?>
                              (<?= e($label_kondisi[$loan['kondisi_buku'] ?? 'baik'] ?? $loan['kondisi_buku']) ?>)
                              <?php if ((float) ($loan['denda'] ?? 0) > 0): ?>
                                · Denda Rp <?= number_format((float) $loan['denda'], 0, ',', '.') ?>
                              <?php endif; ?>
                            </div>
                          <?php endif; ?>
                        </td>
                        <td>
                          <span class="d-st <?= $st_meta['class'] ?>"><?= e($st_meta['label']) ?></span>
                        </td>
                        <td>
                          <div class="flex flex-wrap gap-1.5">
                            <?php if ($st === 'diajukan'): ?>
                              <form method="post" action="dashboard.php" class="inline">
                                <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>" />
                                <input type="hidden" name="redirect_query" value="<?= e($current_query) ?>" />
                                <input type="hidden" name="action" value="setujui_peminjaman" />
                                <input type="hidden" name="peminjaman_id" value="<?= $lid ?>" />
                                <button type="submit" class="d-act d-act--ok">
                                  <re-icon icon="check" class="size-4 stroke-2"></re-icon>
                                  Setujui
                                </button>
                              </form>
                              <button
                                type="button"
                                class="d-act d-act--no"
                                data-reject-loan="<?= $lid ?>"
                                data-loan-code="<?= e($loan['kode_peminjaman']) ?>"
                                data-loan-user="<?= e($loan['pemohon_nama']) ?>"
                              >
                                <re-icon icon="close" class="size-4 stroke-2"></re-icon>
                                Tolak
                              </button>

                            <?php elseif ($st === 'disetujui'): ?>
                              <form method="post" action="dashboard.php" class="inline">
                                <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>" />
                                <input type="hidden" name="redirect_query" value="<?= e($current_query) ?>" />
                                <input type="hidden" name="action" value="serahkan_buku" />
                                <input type="hidden" name="peminjaman_id" value="<?= $lid ?>" />
                                <button type="submit" class="d-act d-act--ok">
                                  <re-icon icon="book-open" class="size-4 stroke-2"></re-icon>
                                  Serahkan Buku
                                </button>
                              </form>
                              <form method="post" action="dashboard.php" class="inline" onsubmit="return confirm('Batalkan pengajuan ini?');">
                                <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>" />
                                <input type="hidden" name="redirect_query" value="<?= e($current_query) ?>" />
                                <input type="hidden" name="action" value="batalkan_peminjaman" />
                                <input type="hidden" name="peminjaman_id" value="<?= $lid ?>" />
                                <button type="submit" class="d-act d-act--no">
                                  Batalkan
                                </button>
                              </form>

                            <?php elseif ($st === 'dipinjam' || $st === 'terlambat'): ?>
                              <button
                                type="button"
                                class="d-act d-act--ok"
                                data-return-loan="<?= $lid ?>"
                                data-loan-code="<?= e($loan['kode_peminjaman']) ?>"
                                data-loan-user="<?= e($loan['pemohon_nama']) ?>"
                                data-loan-books="<?= e($loan['daftar_buku']) ?>"
                                data-due-date="<?= e($loan['tanggal_jatuh_tempo'] ?? '') ?>"
                                data-due-label="<?= e(pengelola_tanggal($loan['tanggal_jatuh_tempo'])) ?>"
                              >
                                <re-icon icon="check" class="size-4 stroke-2"></re-icon>
                                Konfirmasi Kembali
                              </button>

                            <?php else: ?>
                              <span class="muted text-xs">
                                <?= !empty($loan['diproses_oleh_nama']) ? 'Oleh ' . e($loan['diproses_oleh_nama']) : 'Selesai' ?>
                              </span>
                            <?php endif; ?>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>

            <!-- Paginasi Peminjaman -->
            <div class="d-tfooter">
              <p class="d-pager__info">
                Menampilkan <b><?= $from_p ?>–<?= $to_p ?></b> dari <b><?= $total_loans ?></b> transaksi
              </p>
              <div class="d-tfooter__right">
                <form method="get" action="dashboard.php#kelola-peminjaman" class="d-pager__size">
                  <input type="hidden" name="tab" value="peminjaman" />
                  <?php if ($q_pinjam !== ''): ?><input type="hidden" name="q_pinjam" value="<?= e($q_pinjam) ?>" /><?php endif; ?>
                  <?php if ($filter_status !== ''): ?><input type="hidden" name="status_pinjam" value="<?= e($filter_status) ?>" /><?php endif; ?>
                  <span>Tampilkan</span>
                  <select name="per_page" class="d-size" onchange="this.form.submit()" aria-label="Jumlah data per halaman">
                    <?php foreach ([10, 25, 50] as $sz): ?>
                      <option value="<?= $sz ?>" <?= $per_page === $sz ? 'selected' : '' ?>><?= $sz ?></option>
                    <?php endforeach; ?>
                  </select>
                </form>

                <nav class="d-pager" aria-label="Navigasi halaman peminjaman">
                  <a
                    href="<?= e($build_url(['page_pinjam' => max(1, $cur_pp - 1)])) ?>#kelola-peminjaman"
                    class="d-pager__btn"
                    <?= $cur_pp <= 1 ? 'aria-disabled="true" tabindex="-1"' : '' ?>
                    aria-label="Halaman sebelumnya"
                  >&lsaquo;</a>
                  <?php foreach (pengelola_page_window($cur_pp, $tot_pp) as $item): ?>
                    <?php if ($item === '...'): ?>
                      <span class="d-pager__dots" aria-hidden="true">&hellip;</span>
                    <?php else: ?>
                      <a
                        href="<?= e($build_url(['page_pinjam' => $item > 1 ? $item : null])) ?>#kelola-peminjaman"
                        class="d-pager__btn"
                        <?= $item === $cur_pp ? 'aria-current="page"' : '' ?>
                      ><?= $item ?></a>
                    <?php endif; ?>
                  <?php endforeach; ?>
                  <a
                    href="<?= e($build_url(['page_pinjam' => min($tot_pp, $cur_pp + 1)])) ?>#kelola-peminjaman"
                    class="d-pager__btn"
                    <?= $cur_pp >= $tot_pp ? 'aria-disabled="true" tabindex="-1"' : '' ?>
                    aria-label="Halaman berikutnya"
                  >&rsaquo;</a>
                </nav>
              </div>
            </div>
          </section>
        <?php endif; ?>
      </main>
    </div>

    <!-- MODAL 1: TAMBAH / UBAH BUKU + UPLOAD COVER & FILE DIGITAL (FR-13 & FR-14) -->
    <dialog id="modal-buku" class="p-modal max-w-2xl" aria-labelledby="modal-buku-title">
      <form id="form-buku" method="post" action="dashboard.php" enctype="multipart/form-data" class="p-modal__panel p-6 space-y-5">
        <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>" />
        <input type="hidden" name="redirect_query" value="<?= e($current_query) ?>" />
        <input type="hidden" id="buku-action" name="action" value="create_book" />
        <input type="hidden" id="buku-id" name="buku_id" value="" />
        <input type="hidden" id="buku-cover" name="cover" value="" />

        <div class="flex items-center justify-between border-b border-[var(--border)] pb-3">
          <h2 id="modal-buku-title" class="text-lg font-semibold">Tambah Buku Baru</h2>
          <button type="button" data-close class="d-ibtn" aria-label="Tutup modal">
            <re-icon icon="close" class="size-5 stroke-2"></re-icon>
          </button>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
          <div class="p-field sm:col-span-2">
            <label for="buku-judul">Judul Buku *</label>
            <input id="buku-judul" name="judul" type="text" required placeholder="Contoh: Laskar Pelangi" />
          </div>

          <div class="p-field">
            <label for="buku-penulis">Penulis *</label>
            <input id="buku-penulis" name="penulis" type="text" required placeholder="Nama penulis" />
          </div>

          <div class="p-field">
            <label for="buku-kategori">Kategori *</label>
            <select id="buku-kategori" name="kategori_id" required>
              <option value="">Pilih kategori</option>
              <?php foreach ($categories as $kat): ?>
                <option value="<?= (int) $kat['id'] ?>"><?= e($kat['nama']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="p-field">
            <label for="buku-penerbit">Penerbit</label>
            <input id="buku-penerbit" name="penerbit" type="text" placeholder="Opsional" />
          </div>

          <div class="p-field">
            <label for="buku-tahun">Tahun Terbit</label>
            <input id="buku-tahun" name="tahun_terbit" type="number" min="1901" max="2155" placeholder="Contoh: 2024" />
          </div>

          <div class="p-field">
            <label for="buku-isbn">ISBN</label>
            <input id="buku-isbn" name="isbn" type="text" placeholder="Opsional (unik)" />
          </div>

          <div class="p-field">
            <label for="buku-bahasa">Bahasa</label>
            <input id="buku-bahasa" name="bahasa" type="text" value="Indonesia" />
          </div>

          <div class="p-field">
            <label for="buku-halaman">Jumlah Halaman</label>
            <input id="buku-halaman" name="jumlah_halaman" type="number" min="1" max="65535" placeholder="Opsional" />
          </div>

          <div class="p-field">
            <label for="buku-tipe-akses">Tipe Akses *</label>
            <select id="buku-tipe-akses" name="tipe_akses" required>
              <option value="fisik">Fisik Saja</option>
              <option value="digital">Digital Saja</option>
              <option value="keduanya">Fisik &amp; Digital</option>
            </select>
          </div>

          <!-- Upload Cover Buku -->
          <div class="p-field sm:col-span-2">
            <label for="buku-cover-file">Upload Sampul / Cover Buku (JPG, PNG, WebP · maks 2 MB)</label>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
              <div id="cover-preview-wrap" class="hidden shrink-0">
                <img id="cover-preview-img" src="" alt="Preview cover" class="h-20 w-16 rounded-xl border border-[var(--border)] object-cover" />
              </div>
              <div class="flex-1 space-y-1.5">
                <input id="buku-cover-file" name="cover_file" type="file" accept="image/jpeg,image/png,image/webp" />
                <p id="cover-current-info" class="muted text-xs">Belum ada cover dipilih (opsional).</p>
                <label id="cover-hapus-wrap" class="hidden inline-flex items-center gap-2 text-xs text-rose-600 cursor-pointer" style="margin-bottom:0;">
                  <input id="buku-hapus-cover" name="hapus_cover" type="checkbox" value="1" class="size-3.5" style="height:auto;width:auto;" />
                  Hapus cover saat ini
                </label>
              </div>
            </div>
          </div>

          <div class="p-field sm:col-span-2">
            <label for="buku-deskripsi">Deskripsi Singkat</label>
            <textarea id="buku-deskripsi" name="deskripsi" rows="3" placeholder="Ringkasan isi buku..."></textarea>
          </div>
        </div>

        <!-- Bagian Stok Fisik -->
        <div id="section-fisik" class="rounded-2xl border border-[var(--border)] bg-[var(--muted)]/50 p-4 space-y-3">
          <p class="text-xs font-semibold uppercase tracking-wide text-[var(--primary)]">Stok Buku Fisik (Balai Desa)</p>
          <div class="grid gap-3 sm:grid-cols-2">
            <div class="p-field">
              <label for="buku-jumlah-total">Total Eksemplar *</label>
              <input id="buku-jumlah-total" name="jumlah_total" type="number" min="0" value="1" />
            </div>
            <div class="p-field">
              <label for="buku-jumlah-tersedia">Tersedia Saat Ini *</label>
              <input id="buku-jumlah-tersedia" name="jumlah_tersedia" type="number" min="0" value="1" />
            </div>
            <div class="p-field">
              <label for="buku-lokasi-rak">Lokasi Rak</label>
              <input id="buku-lokasi-rak" name="lokasi_rak" type="text" placeholder="Contoh: A-01" />
            </div>
            <div class="p-field">
              <label for="buku-kondisi">Kondisi Fisik</label>
              <select id="buku-kondisi" name="kondisi">
                <option value="baik">Baik</option>
                <option value="rusak_ringan">Rusak Ringan</option>
                <option value="rusak_berat">Rusak Berat</option>
              </select>
            </div>
          </div>
        </div>

        <!-- Bagian File Digital -->
        <div id="section-digital" class="hidden rounded-2xl border border-[var(--border)] bg-[var(--muted)]/50 p-4 space-y-3">
          <p class="text-xs font-semibold uppercase tracking-wide text-[var(--primary)]">File Buku Digital</p>
          <div class="grid gap-3 sm:grid-cols-2">
            <div class="p-field sm:col-span-2">
              <label for="buku-digital-file">Upload File Buku Digital (PDF, EPUB, MOBI · maks 20 MB)</label>
              <input id="buku-digital-file" name="digital_file" type="file" accept=".pdf,.epub,.mobi,application/pdf,application/epub+zip" />
              <p id="digital-file-info" class="muted mt-1 text-xs">
                Upload file langsung, atau isi path file yang sudah ada di bawah.
              </p>
            </div>
            <div class="p-field sm:col-span-2">
              <label for="buku-file-path">Path File Digital (otomatis terisi saat upload)</label>
              <input id="buku-file-path" name="file_path" type="text" placeholder="Contoh: storages/ebooks/panduan_bernapas_untuk_pemula.pdf" />
            </div>
            <div class="p-field">
              <label for="buku-format-file">Format File</label>
              <select id="buku-format-file" name="format_file">
                <option value="pdf">PDF</option>
                <option value="epub">EPUB</option>
                <option value="mobi">MOBI</option>
              </select>
            </div>
            <div class="p-field">
              <label for="buku-ukuran-file">Ukuran File (KB)</label>
              <input id="buku-ukuran-file" name="ukuran_file" type="number" min="1" placeholder="Otomatis saat upload" />
            </div>
            <div class="p-field sm:col-span-2">
              <label for="buku-status-digital">Status Akses Digital</label>
              <select id="buku-status-digital" name="status_digital">
                <option value="tersedia">Tersedia (dapat dibaca/diunduh)</option>
                <option value="tidak_tersedia">Tidak Tersedia</option>
              </select>
            </div>
          </div>
        </div>

        <div class="flex justify-end gap-2 border-t border-[var(--border)] pt-4">
          <button type="button" data-close class="btn btn-outline">Batal</button>
          <button type="submit" id="modal-buku-submit" class="btn btn-primary">Simpan Buku</button>
        </div>
      </form>
    </dialog>

    <!-- MODAL 2: HAPUS BUKU (FR-15) -->
    <dialog id="modal-hapus" class="p-modal max-w-md" aria-labelledby="modal-hapus-title">
      <form method="post" action="dashboard.php" class="p-modal__panel p-6 text-center space-y-4">
        <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>" />
        <input type="hidden" name="redirect_query" value="<?= e($current_query) ?>" />
        <input type="hidden" name="action" value="delete_book" />
        <input type="hidden" id="hapus-buku-id" name="buku_id" value="" />

        <div class="mx-auto grid size-12 place-items-center rounded-full bg-rose-100 text-rose-600">
          <re-icon icon="trash" class="size-6 stroke-2"></re-icon>
        </div>
        <h2 id="modal-hapus-title" class="text-lg font-semibold">Hapus Buku?</h2>
        <p class="muted text-sm leading-relaxed">
          Anda yakin ingin menghapus buku <strong id="hapus-buku-judul" class="text-[var(--foreground)]"></strong>?
          Data stok fisik dan file digital terkait akan ikut terhapus.
        </p>
        <div class="flex justify-center gap-2 pt-2">
          <button type="button" data-close class="btn btn-outline">Batal</button>
          <button type="submit" class="btn btn-destructive">Ya, Hapus</button>
        </div>
      </form>
    </dialog>

    <!-- MODAL 3: TOLAK PENGAJUAN PEMINJAMAN (FR-17) -->
    <dialog id="modal-tolak" class="p-modal max-w-md" aria-labelledby="modal-tolak-title">
      <form method="post" action="dashboard.php" class="p-modal__panel p-6 space-y-4">
        <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>" />
        <input type="hidden" name="redirect_query" value="<?= e($current_query) ?>" />
        <input type="hidden" name="action" value="tolak_peminjaman" />
        <input type="hidden" id="tolak-loan-id" name="peminjaman_id" value="" />

        <div class="flex items-center justify-between border-b border-[var(--border)] pb-3">
          <h2 id="modal-tolak-title" class="text-lg font-semibold">Tolak Pengajuan Peminjaman</h2>
          <button type="button" data-close class="d-ibtn" aria-label="Tutup modal">
            <re-icon icon="close" class="size-5 stroke-2"></re-icon>
          </button>
        </div>

        <p id="tolak-loan-info" class="text-sm font-medium"></p>

        <div class="p-field">
          <label for="tolak-alasan">Alasan Penolakan *</label>
          <textarea
            id="tolak-alasan"
            name="alasan_penolakan"
            rows="3"
            required
            placeholder="Contoh: Stok buku fisik sedang rusak atau sedang dipinjam warga lain."
          ></textarea>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" data-close class="btn btn-outline">Batal</button>
          <button type="submit" class="btn btn-destructive">Tolak Pengajuan</button>
        </div>
      </form>
    </dialog>

    <!-- MODAL 4: KONFIRMASI PENGEMBALIAN BUKU FISIK (FR-18) -->
    <dialog id="modal-kembali" class="p-modal max-w-md" aria-labelledby="modal-kembali-title">
      <form method="post" action="dashboard.php" class="p-modal__panel p-6 space-y-4">
        <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>" />
        <input type="hidden" name="redirect_query" value="<?= e($current_query) ?>" />
        <input type="hidden" name="action" value="konfirmasi_pengembalian" />
        <input type="hidden" id="kembali-loan-id" name="peminjaman_id" value="" />

        <div class="flex items-center justify-between border-b border-[var(--border)] pb-3">
          <h2 id="modal-kembali-title" class="text-lg font-semibold">Konfirmasi Pengembalian Buku</h2>
          <button type="button" data-close class="d-ibtn" aria-label="Tutup modal">
            <re-icon icon="close" class="size-5 stroke-2"></re-icon>
          </button>
        </div>

        <div class="rounded-xl bg-[var(--muted)] p-3 text-xs space-y-1">
          <p id="kembali-loan-info" class="font-semibold text-[var(--foreground)]"></p>
          <p id="kembali-loan-books" class="muted"></p>
          <p class="muted">Jatuh tempo: <strong id="kembali-due-label" class="text-[var(--foreground)]"></strong></p>
        </div>

        <div id="kembali-denda-box" class="hidden rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5 text-xs font-medium text-amber-800">
          <span id="kembali-denda-text"></span>
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
          <div class="p-field">
            <label for="kembali-tanggal">Tanggal Kembali *</label>
            <input id="kembali-tanggal" name="tanggal_kembali" type="date" required value="<?= date('Y-m-d') ?>" />
          </div>
          <div class="p-field">
            <label for="kembali-kondisi">Kondisi Buku *</label>
            <select id="kembali-kondisi" name="kondisi_buku" required>
              <option value="baik">Baik</option>
              <option value="rusak_ringan">Rusak Ringan</option>
              <option value="rusak_berat">Rusak Berat</option>
              <option value="hilang">Hilang (stok tidak kembali)</option>
            </select>
          </div>
        </div>

        <div id="wrap-status-denda" class="hidden p-field">
          <label for="kembali-status-denda">Status Pembayaran Denda</label>
          <select id="kembali-status-denda" name="status_denda">
            <option value="lunas">Lunas (dibayar saat pengembalian)</option>
            <option value="belum_dibayar">Belum Dibayar</option>
          </select>
        </div>

        <div class="p-field">
          <label for="kembali-catatan">Catatan Pengembalian</label>
          <textarea id="kembali-catatan" name="catatan" rows="2" placeholder="Opsional, mis. buku dikembalikan lengkap & rapi."></textarea>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" data-close class="btn btn-outline">Batal</button>
          <button type="submit" class="btn btn-primary">Konfirmasi Pengembalian</button>
        </div>
      </form>
    </dialog>

    <script src="../../js/pengelola.js?v=2"></script>
    <script src="https://unpkg.com/reicon/cdn/reicon.js"></script>
  </body>
</html>
