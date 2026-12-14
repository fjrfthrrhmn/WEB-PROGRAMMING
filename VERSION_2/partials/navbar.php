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

  /* Hamburger: tiga garis yang berubah jadi silang saat menu terbuka. */
  .nav-burger {
    display: inline-flex;
    width: 1.125rem;
    height: 0.875rem;
    flex-direction: column;
    justify-content: space-between;
  }

  .nav-burger span {
    display: block;
    width: 100%;
    height: 2px;
    border-radius: 999px;
    background: currentColor;
    transition:
      transform 220ms cubic-bezier(0.4, 0, 0.2, 1),
      opacity 160ms ease;
  }

  .nav-burger[data-open="true"] span:nth-child(1) {
    transform: translateY(6px) rotate(45deg);
  }

  .nav-burger[data-open="true"] span:nth-child(2) {
    opacity: 0;
  }

  .nav-burger[data-open="true"] span:nth-child(3) {
    transform: translateY(-6px) rotate(-45deg);
  }

  /* Panel menu seluler: buka/tutup halus lewat grid row 0fr -> 1fr.
     display diatur media query supaya tidak menimpa utility md:hidden. */
  .nav-mobile {
    display: none;
  }

  @media (max-width: 767px) {
    .nav-mobile {
      display: grid;
    }
  }

  .nav-mobile {
    grid-template-rows: 0fr;
    opacity: 0;
    visibility: hidden;
    transition:
      grid-template-rows 280ms cubic-bezier(0.4, 0, 0.2, 1),
      opacity 200ms ease,
      visibility 0s linear 280ms;
  }

  .nav-mobile[data-open="true"] {
    grid-template-rows: 1fr;
    opacity: 1;
    visibility: visible;
    transition:
      grid-template-rows 280ms cubic-bezier(0.4, 0, 0.2, 1),
      opacity 220ms ease;
  }

  .nav-mobile__clip {
    overflow: hidden;
  }

  @media (prefers-reduced-motion: reduce) {
    .nav-burger span,
    .nav-mobile,
    .nav-mobile[data-open="true"] {
      transition: none;
    }
  }
</style>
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

<script>
  (() => {
    const toggle = document.getElementById('nav-toggle');
    const panel = document.getElementById('nav-mobile');
    if (!toggle || !panel) return;

    const burger = toggle.querySelector('.nav-burger');

    const setOpen = (open) => {
      toggle.setAttribute('aria-expanded', String(open));
      toggle.setAttribute(
        'aria-label',
        open ? 'Tutup menu navigasi' : 'Buka menu navigasi',
      );
      panel.dataset.open = String(open);
      if (burger) burger.dataset.open = String(open);
    };

    const isOpen = () => toggle.getAttribute('aria-expanded') === 'true';

    toggle.addEventListener('click', () => setOpen(!isOpen()));

    panel.querySelectorAll('a').forEach((link) => {
      link.addEventListener('click', () => setOpen(false));
    });

    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && isOpen()) {
        setOpen(false);
        toggle.focus();
      }
    });

    document.addEventListener('click', (event) => {
      if (!isOpen()) return;
      if (toggle.contains(event.target) || panel.contains(event.target)) return;
      setOpen(false);
    });

    addEventListener('resize', () => {
      if (innerWidth >= 768) setOpen(false);
    });
  })();
</script>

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
