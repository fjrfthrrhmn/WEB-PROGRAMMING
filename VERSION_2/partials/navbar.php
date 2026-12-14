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

$nav_kelas_aktif = 'bg-[var(--card)] border border-border font-medium text-foreground hover:text-[var(--muted-foreground)]';
$nav_kelas_biasa = 'text-[var(--muted-foreground)] hover:text-foreground';
?>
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
    class="hidden md:flex items-center bg-[var(--muted)] border border-border rounded-full px-1 py-1 gap-2"
  >
    <a
      href="beranda.php"
      class="hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors <?= $nav_active === 'beranda' ? $nav_kelas_aktif : $nav_kelas_biasa ?>"
      >Beranda</a
    >
    <a
      href="katalog.php"
      class="hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors <?= $nav_active === 'katalog' ? $nav_kelas_aktif : $nav_kelas_biasa ?>"
      >Katalog</a
    >
    <a
      href="#layanan"
      class="hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors <?= $nav_kelas_biasa ?>"
      >Layanan</a
    >
    <a
      href="#tentang"
      class="hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors <?= $nav_kelas_biasa ?>"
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
