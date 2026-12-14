<?php
declare(strict_types=1);

/**
 * Partial navbar publik DesaBaca.
 *
 * Variabel opsional yang bisa di-set sebelum include:
 *   $nav_active  'beranda' | 'katalog' | ''          -> menandai menu aktif
 *   $nav_cta     teks tombol CTA (default 'Jelajahi Koleksi')
 *   $nav_cta_url tujuan tombol CTA (default 'katalog.php')
 *
 * Ditulis relatif terhadap halaman pemanggil, jadi partial ini untuk
 * halaman yang berada di pages/public/.
 */

$nav_active  = $nav_active ?? '';
$nav_cta     = $nav_cta ?? 'Jelajahi Koleksi';
$nav_cta_url = $nav_cta_url ?? 'katalog.php';

// Pill aktif digambar oleh .nav-pill, jadi kelas di sini hanya warna teks.
$nav_kelas_aktif = 'font-medium text-foreground';
$nav_kelas_biasa = 'text-[var(--muted-foreground)] hover:text-foreground';
?>
<link rel="stylesheet" href="../../partials/navbar.css" />
<nav
  class="bg-[var(--background)] px-6 py-4 flex items-center justify-between relative z-50 border-b border-border mx-auto w-full max-w-6xl"
>
  <a href="beranda.php" class="flex gap-2 items-center">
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
      href="beranda.php"
      data-nav-item
      <?= $nav_active === 'beranda' ? 'data-nav-active' : '' ?>
      class="relative z-10 hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors <?= $nav_active === 'beranda' ? $nav_kelas_aktif : $nav_kelas_biasa ?>"
      >Beranda</a
    >
    <a
      href="katalog.php"
      data-nav-item
      <?= $nav_active === 'katalog' ? 'data-nav-active' : '' ?>
      class="relative z-10 hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors <?= $nav_active === 'katalog' ? $nav_kelas_aktif : $nav_kelas_biasa ?>"
      >Katalog</a
    >
    <a
      href="#layanan"
      data-nav-item
      class="relative z-10 hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors <?= $nav_kelas_biasa ?>"
      >Layanan</a
    >
    <a
      href="#tentang"
      data-nav-item
      class="relative z-10 hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors <?= $nav_kelas_biasa ?>"
      >Tentang</a
    >
  </div>

  <!-- Desktop CTA Button (dibungkus: .btn menang atas utility Tailwind) -->
  <div class="hidden md:flex">
    <a
      href="<?= htmlspecialchars($nav_cta_url, ENT_QUOTES) ?>"
      class="items-center gap-2.5 bg-[var(--primary)] text-[var(--primary-foreground)] hover:opacity-90 text-sm font-medium pl-5 pr-2 py-2 rounded-full cursor-pointer btn btn-primary"
    >
      <?= htmlspecialchars($nav_cta, ENT_QUOTES) ?>
      <span
        class="w-7 h-7 rounded-full text-[var(--foreground)] bg-[var(--primary-foreground)] flex items-center justify-center"
      >
        <re-icon icon="angle-right" class="stroke-2 size-6"></re-icon>
      </span>
    </a>
  </div>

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
          href="beranda.php"
          class="flex items-center rounded-full border px-4 py-2.5 text-sm transition-colors <?= $nav_active === 'beranda' ? 'border-border bg-[var(--muted)] font-medium text-foreground' : 'border-transparent text-[var(--muted-foreground)] hover:bg-[var(--muted)] hover:text-foreground' ?>"
          >Beranda</a
        >
        <a
          href="katalog.php"
          class="flex items-center rounded-full border px-4 py-2.5 text-sm transition-colors <?= $nav_active === 'katalog' ? 'border-border bg-[var(--muted)] font-medium text-foreground' : 'border-transparent text-[var(--muted-foreground)] hover:bg-[var(--muted)] hover:text-foreground' ?>"
          >Katalog</a
        >
        <a
          href="#layanan"
          class="flex items-center rounded-full border border-transparent px-4 py-2.5 text-sm text-[var(--muted-foreground)] transition-colors hover:bg-[var(--muted)] hover:text-foreground"
          >Layanan</a
        >
        <a
          href="#tentang"
          class="flex items-center rounded-full border border-transparent px-4 py-2.5 text-sm text-[var(--muted-foreground)] transition-colors hover:bg-[var(--muted)] hover:text-foreground"
          >Tentang</a
        >

        <a
          href="<?= htmlspecialchars($nav_cta_url, ENT_QUOTES) ?>"
          class="btn btn-primary mt-2 w-full justify-center gap-2.5" style="width: 100%;"
        >
          <?= htmlspecialchars($nav_cta, ENT_QUOTES) ?>
          <span
            class="flex h-7 w-7 items-center justify-center rounded-full bg-[var(--primary-foreground)] text-[var(--foreground)]"
          >
            <re-icon icon="angle-right" class="size-6 stroke-2"></re-icon>
          </span>
        </a>
      </div>
    </div>
  </div>
</nav>
<script src="../../partials/navbar.js" defer></script>
