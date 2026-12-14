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
<style>
  /* Pill yang bergeser mengikuti menu aktif / yang di-hover. */
  .nav-pill {
    position: absolute;
    top: 4px;
    bottom: 4px;
    left: 0;
    z-index: 0;

    border-radius: 999px;
    border: 1px solid var(--border);
    background: var(--card);

    opacity: 0;
    pointer-events: none;
    will-change: transform, width;
  }

  .nav-pill.is-ready {
    transition:
      transform 320ms cubic-bezier(0.4, 0, 0.2, 1),
      width 320ms cubic-bezier(0.4, 0, 0.2, 1),
      opacity 180ms ease;
  }

  @media (prefers-reduced-motion: reduce) {
    .nav-pill.is-ready {
      transition: none;
    }
  }
</style>
<nav
  class="bg-[var(--background)] px-6 py-4 flex items-center justify-between relative border-b border-border mx-auto w-6xl"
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

  <!-- Desktop CTA Button -->
  <a
    href="<?= htmlspecialchars($nav_cta_url, ENT_QUOTES) ?>"
    class="hidden md:flex items-center gap-2.5 bg-[var(--primary)] text-[var(--primary-foreground)] hover:opacity-90 text-sm font-medium pl-5 pr-2 py-2 rounded-full cursor-pointer btn btn-primary"
  >
    <?= htmlspecialchars($nav_cta, ENT_QUOTES) ?>
    <span
      class="w-7 h-7 rounded-full text-[var(--foreground)] bg-[var(--primary-foreground)] flex items-center justify-center"
    >
      <re-icon icon="angle-right" class="stroke-2 size-6"></re-icon>
    </span>
  </a>
</nav>

<script>
  (() => {
    const menu = document.getElementById('nav-menu');
    if (!menu) return;

    const pill = menu.querySelector('.nav-pill');
    const items = [...menu.querySelectorAll('[data-nav-item]')];
    if (!pill || !items.length) return;

    const active = menu.querySelector('[data-nav-active]') || items[0];

    const itemVisible = (item) => item.offsetParent !== null;

    /** Geser pill ke item; `instant` untuk penempatan awal. */
    const moveTo = (item, instant = false) => {
      if (!item || !itemVisible(item)) return;

      if (instant) pill.classList.remove('is-ready');

      pill.style.width = `${item.offsetWidth}px`;
      pill.style.transform = `translateX(${item.offsetLeft}px)`;
      pill.style.opacity = '1';

      if (instant) {
        void pill.offsetWidth; // paksa reflow sebelum transisi diaktifkan
        pill.classList.add('is-ready');
      }
    };

    moveTo(active, true);

    items.forEach((item) => {
      item.addEventListener('mouseenter', () => moveTo(item));
      item.addEventListener('focus', () => moveTo(item));
    });

    // Kembali ke menu aktif saat kursor/ fokus keluar dari grup menu.
    menu.addEventListener('mouseleave', () => moveTo(active));
    menu.addEventListener('focusout', (event) => {
      if (!menu.contains(event.relatedTarget)) moveTo(active);
    });

    // Ukuran menu berganti saat viewport berubah (item tersembunyi di mobile).
    addEventListener('resize', () => moveTo(active, true));
    addEventListener('load', () => moveTo(active, true));
  })();
</script>
