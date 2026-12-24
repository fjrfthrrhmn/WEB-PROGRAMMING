<?php
declare(strict_types=1);

/**
 * Partial navbar DesaBaca.
 *
 * Variabel opsional yang bisa di-set sebelum include:
 *   $nav_active  'beranda' | 'katalog' | ''          -> menandai menu aktif
 *   $nav_cta     teks tombol CTA tamu (default 'Mulai Membaca')
 *   $nav_cta_url tujuan tombol CTA tamu (default login)
 *
 * Tautan halaman disesuaikan otomatis: partial ini bisa dipakai dari
 * pages/public/ maupun pages/app/, karena keduanya sama-sama dua level
 * di bawah root VERSION_2.
 *
 * Bila user sudah login, tombol CTA diganti avatar (foto profil bila ada,
 * selain itu inisial); klik avatar membuka dropdown berisi Profil,
 * Riwayat (warga), dan Keluar. Pemanggil wajib sudah
 * memulai sesi sebelum output (hooks/auth.php di awal file sudah cukup).
 */

$nav_active   = $nav_active ?? '';
$nav_cta      = $nav_cta ?? 'Mulai Membaca';

// Prefix relatif ke folder pages/public/ untuk halaman di pages/app/.
$di_app      = str_contains(str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME'] ?? ''), '/pages/app/');
$dir_public  = $di_app ? '../public/' : '';
$dir_admin  = $di_app ? '../admin/' : '';
$href_dashboard_admin = $dir_admin . 'dashboard.php';
$href_beranda = $dir_public . 'beranda.php';
$href_lokasi  = $href_beranda . '#lokasi';
$href_katalog = $dir_public . 'katalog.php';
$href_riwayat = $di_app ? 'riwayat.php' : '../app/riwayat.php';
$href_profil  = $di_app ? 'profil.php' : '../app/profil.php';
$href_foto    = $di_app ? 'foto-profil.php' : '../app/foto-profil.php';
$href_logout  = '../auth/logout.php';

$nav_cta_url = $nav_cta_url ?? '../auth/login.php';

// User login (jika sesi sudah dimulai pemanggil).
$nav_user = null;
if (function_exists('current_user')) {
    $nav_user = current_user();
} elseif (session_status() === PHP_SESSION_ACTIVE) {
    $nav_user = $_SESSION['user'] ?? null;
}

$nav_nama_parts = preg_split('/\s+/', trim((string) ($nav_user['nama_lengkap'] ?? ''))) ?: [];
$nav_nama_depan = $nav_nama_parts[0] ?? '';
$nav_inisial    = strtoupper(substr($nav_nama_parts[0] ?? 'W', 0, 1) . substr($nav_nama_parts[1] ?? '', 0, 1));
$nav_warga      = ($nav_user['role'] ?? '') === 'warga';
$nav_admin      = ($nav_user['role'] ?? '') === 'admin';
// Foto profil hanya bila terisi di session; sesi lama tanpa kunci ini jatuh ke inisial.
$nav_punya_foto = is_string($nav_user['foto_profil'] ?? null) && trim((string) $nav_user['foto_profil']) !== '';

// Pill aktif digambar oleh .nav-pill, jadi kelas di sini hanya warna teks.
$nav_kelas_aktif = 'font-medium text-foreground';
$nav_kelas_biasa = 'text-[var(--muted-foreground)] hover:text-foreground';
?>
<link rel="stylesheet" href="../../styles/navbar.css?v=2" />
<nav
  class="bg-[var(--background)] px-6 py-4 flex items-center justify-between relative z-50 border-b border-border mx-auto w-full max-w-6xl"
>
  <a href="<?= htmlspecialchars($href_beranda, ENT_QUOTES) ?>" class="flex gap-2 items-center">
    <img
      src="../../assets/logo.png"
      alt="Logo DesaBaca"
      class="h-12 w-auto"
    />

    <h1 class="text-xl">DesaBaca.</h1>
  </a>

  <!-- Desktop Nav Items -->
  <div
    id="nav-menu"
    class="relative hidden md:flex items-center bg-[var(--muted)] border border-border rounded-full px-1 py-1 gap-2"
  >
    <span class="nav-pill" aria-hidden="true"></span>

    <a
      href="<?= htmlspecialchars($href_beranda, ENT_QUOTES) ?>"
      data-nav-item
      <?= $nav_active === 'beranda' ? 'data-nav-active' : '' ?>
      class="relative z-10 hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors <?= $nav_active === 'beranda' ? $nav_kelas_aktif : $nav_kelas_biasa ?>"
      >Beranda</a
    >
    <a
      href="<?= htmlspecialchars($href_katalog, ENT_QUOTES) ?>"
      data-nav-item
      <?= $nav_active === 'katalog' ? 'data-nav-active' : '' ?>
      class="relative z-10 hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors <?= $nav_active === 'katalog' ? $nav_kelas_aktif : $nav_kelas_biasa ?>"
      >Katalog</a
    >
    <a
      href="<?= htmlspecialchars($href_lokasi, ENT_QUOTES) ?>"
      data-nav-item
      class="relative z-10 hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors <?= $nav_kelas_biasa ?>"
      >Layanan</a
    >
    <a
      href="<?= htmlspecialchars($href_lokasi, ENT_QUOTES) ?>"
      data-nav-item
      class="relative z-10 hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors <?= $nav_kelas_biasa ?>"
      >Tentang</a
    >
  </div>

  <?php if ($nav_user !== null): ?>
    <!-- Avatar user: klik membuka dropdown akun -->
    <div class="relative hidden md:block">
      <button
        type="button"
        id="nav-avatar"
        aria-haspopup="menu"
        aria-expanded="false"
        aria-controls="nav-user-menu"
        aria-label="Menu akun <?= htmlspecialchars((string) $nav_user['nama_lengkap'], ENT_QUOTES) ?>"
        class="flex items-center gap-2 rounded-full border border-border bg-[var(--card)] py-1.5 pl-1.5 pr-3 transition-colors hover:border-[var(--primary)]/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ring)]"
      >
        <?php if ($nav_punya_foto): ?>
          <img src="<?= htmlspecialchars($href_foto, ENT_QUOTES) ?>" alt="" class="size-8 shrink-0 rounded-full object-cover" />
        <?php else: ?>
          <span class="grid size-8 shrink-0 place-items-center rounded-full bg-[var(--secondary)] text-xs font-semibold text-[var(--secondary-foreground)]" aria-hidden="true">
            <?= htmlspecialchars($nav_inisial, ENT_QUOTES) ?>
          </span>
        <?php endif; ?>
        <span class="max-w-32 truncate text-sm font-medium text-[var(--foreground)]"><?= htmlspecialchars($nav_nama_depan, ENT_QUOTES) ?></span>
        <re-icon icon="chevron-down" class="size-4 stroke-2 text-[var(--muted-foreground)]"></re-icon>
      </button>

      <div
        id="nav-user-menu"
        role="menu"
        hidden
        class="nav-dropdown absolute right-0 top-full z-50 mt-2 w-60 overflow-hidden rounded-[var(--radius)] border border-border bg-[var(--card)] shadow-lg"
      >
        <div class="border-b border-border px-4 py-3">
          <p class="truncate text-sm font-medium text-[var(--foreground)]"><?= htmlspecialchars((string) $nav_user['nama_lengkap'], ENT_QUOTES) ?></p>
          <p class="truncate text-xs text-[var(--muted-foreground)]"><?= htmlspecialchars((string) ($nav_user['email'] ?? ''), ENT_QUOTES) ?></p>
        </div>

        <div class="p-1.5">
          <a
            href="<?= htmlspecialchars($href_profil, ENT_QUOTES) ?>"
            role="menuitem"
            class="flex items-center gap-2 rounded-full px-3 py-2 text-sm text-[var(--foreground)] transition-colors hover:bg-[var(--muted)] focus-visible:outline-2 focus-visible:outline-[var(--ring)]"
          >
            <re-icon icon="user" class="size-4 shrink-0 stroke-2 text-[var(--muted-foreground)]"></re-icon>
            Profil
          </a>

          <?php if ($nav_warga): ?>
            <a
              href="<?= htmlspecialchars($href_riwayat, ENT_QUOTES) ?>"
              role="menuitem"
              class="flex items-center gap-2 rounded-full px-3 py-2 text-sm text-[var(--foreground)] transition-colors hover:bg-[var(--muted)] focus-visible:outline-2 focus-visible:outline-[var(--ring)]"
            >
              <re-icon icon="book-open" class="size-4 shrink-0 stroke-2 text-[var(--muted-foreground)]"></re-icon>
              Riwayat Peminjaman
            </a>
          <?php endif; ?>
          
          <?php if ($nav_admin): ?>
            <a
              href="<?= htmlspecialchars($href_dashboard_admin, ENT_QUOTES) ?>"
              role="menuitem"
              class="flex items-center gap-2 rounded-full px-3 py-2 text-sm text-[var(--foreground)] transition-colors hover:bg-[var(--muted)] focus-visible:outline-2 focus-visible:outline-[var(--ring)]"
            >
              <re-icon icon="category2" class="size-4 shrink-0 stroke-2 text-[var(--muted-foreground)]"></re-icon>
              Dashboard
            </a>
          <?php endif; ?>

          <a
            href="<?= htmlspecialchars($href_logout, ENT_QUOTES) ?>"
            role="menuitem"
            class="flex items-center gap-2 rounded-full px-3 py-2 text-sm text-[var(--foreground)] transition-colors hover:bg-[var(--muted)] focus-visible:outline-2 focus-visible:outline-[var(--ring)]"
          >
            <re-icon icon="logout" class="size-4 shrink-0 stroke-2 text-[var(--muted-foreground)]"></re-icon>
            Keluar
          </a>
        </div>
      </div>
    </div>
  <?php else: ?>
    <!-- Desktop CTA Button tamu (dibungkus: .btn menang atas utility Tailwind) -->
    <div class="hidden md:flex">
      <a
        href="<?= htmlspecialchars((string) $nav_cta_url, ENT_QUOTES) ?>"
        class="items-center gap-2.5 bg-[var(--primary)] text-[var(--primary-foreground)] hover:opacity-90 text-sm font-medium pl-5 pr-2 py-2 rounded-full cursor-pointer btn btn-primary"
      >
        <?= htmlspecialchars((string) $nav_cta, ENT_QUOTES) ?>
        <span
          class="w-7 h-7 rounded-full text-[var(--foreground)] bg-[var(--primary-foreground)] flex items-center justify-center"
        >
          <re-icon icon="angle-right" class="stroke-2 size-6"></re-icon>
        </span>
      </a>
    </div>
  <?php endif; ?>

  <!-- Tombol menu seluler -->
  <button
    id="nav-toggle"
    type="button"
    class="md:hidden inline-flex h-11 w-11 items-center justify-center rounded-full border border-border bg-[var(--card)] text-[var(--foreground)] transition-colors hover:bg-[var(--muted)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ring)]"
    aria-label="Buka menu navigasi"
    aria-expanded="false"
    aria-controls="nav-mobile"
  >
    <span class="nav-burger" aria-hidden="true" data-open="false">
      <span></span>
      <span></span>
      <span></span>
    </span>
  </button>

  <!-- Menu seluler -->
  <div
    id="nav-mobile"
    class="nav-mobile absolute inset-x-0 top-full z-50 px-6"
    data-open="false"
  >
    <div class="nav-mobile__clip">
      <div
        class="mt-2 mb-3 flex flex-col gap-1 rounded-[var(--radius)] border border-border bg-[var(--card)] p-3 shadow-lg"
      >
        <a
          href="<?= htmlspecialchars($href_beranda, ENT_QUOTES) ?>"
          class="flex items-center rounded-full border px-4 py-2.5 text-sm transition-colors <?= $nav_active === 'beranda' ? 'border-border bg-[var(--muted)] font-medium text-foreground' : 'border-transparent text-[var(--muted-foreground)] hover:bg-[var(--muted)] hover:text-foreground' ?>"
          >Beranda</a
        >
        <a
          href="<?= htmlspecialchars($href_katalog, ENT_QUOTES) ?>"
          class="flex items-center rounded-full border px-4 py-2.5 text-sm transition-colors <?= $nav_active === 'katalog' ? 'border-border bg-[var(--muted)] font-medium text-foreground' : 'border-transparent text-[var(--muted-foreground)] hover:bg-[var(--muted)] hover:text-foreground' ?>"
          >Katalog</a
        >
        <a
          href="<?= htmlspecialchars($href_lokasi, ENT_QUOTES) ?>"
          class="flex items-center rounded-full border border-transparent px-4 py-2.5 text-sm text-[var(--muted-foreground)] transition-colors hover:bg-[var(--muted)] hover:text-foreground"
          >Layanan</a
        >
        <a
          href="<?= htmlspecialchars($href_lokasi, ENT_QUOTES) ?>"
          class="flex items-center rounded-full border border-transparent px-4 py-2.5 text-sm text-[var(--muted-foreground)] transition-colors hover:bg-[var(--muted)] hover:text-foreground"
          >Tentang</a
        >

        <?php if ($nav_user !== null): ?>
          <a
            href="<?= htmlspecialchars($href_profil, ENT_QUOTES) ?>"
            class="flex items-center rounded-full border px-4 py-2.5 text-sm transition-colors <?= $nav_active === 'profil' ? 'border-border bg-[var(--muted)] font-medium text-foreground' : 'border-transparent text-[var(--muted-foreground)] hover:bg-[var(--muted)] hover:text-foreground' ?>"
            >Profil</a
          >

          <?php if ($nav_warga): ?>
            <a
              href="<?= htmlspecialchars($href_riwayat, ENT_QUOTES) ?>"
              class="flex items-center rounded-full border px-4 py-2.5 text-sm transition-colors <?= $nav_active === 'riwayat' ? 'border-border bg-[var(--muted)] font-medium text-foreground' : 'border-transparent text-[var(--muted-foreground)] hover:bg-[var(--muted)] hover:text-foreground' ?>"
              >Riwayat Peminjaman</a
            >
          <?php endif; ?>

          <a
            href="<?= htmlspecialchars($href_logout, ENT_QUOTES) ?>"
            class="flex items-center rounded-full border border-transparent px-4 py-2.5 text-sm text-[var(--muted-foreground)] transition-colors hover:bg-[var(--muted)] hover:text-foreground"
            >Keluar</a
          >
        <?php else: ?>
          <a
            href="<?= htmlspecialchars((string) $nav_cta_url, ENT_QUOTES) ?>"
            class="btn btn-primary mt-2 w-full justify-center gap-2.5" style="width: 100%;"
          >
            <?= htmlspecialchars((string) $nav_cta, ENT_QUOTES) ?>
            <span
              class="flex h-7 w-7 items-center justify-center rounded-full bg-[var(--primary-foreground)] text-[var(--foreground)]"
            >
              <re-icon icon="angle-right" class="size-6 stroke-2"></re-icon>
            </span>
          </a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>
<script src="../../js/navbar.js?v=2" defer></script>
