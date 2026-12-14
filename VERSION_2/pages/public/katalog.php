<?php
declare(strict_types=1);

/**
 * FR-03 / FR-04: Katalog buku publik.
 * Menampilkan daftar buku dari database, dengan pencarian, filter kategori,
 * dan urutan judul. Semua input user lewat prepared statement (hooks/katalog.php).
 */

require_once __DIR__ . '/../../hooks/auth.php';
require_once __DIR__ . '/../../hooks/katalog.php';

// 1. Baca filter dari query string dengan default aman.
$q        = trim((string) ($_GET['q'] ?? ''));
$kategori = trim((string) ($_GET['kategori'] ?? ''));
$urut     = katalog_urut_valid(trim((string) ($_GET['urut'] ?? '')));

// 2. Ambil data.
$buku_rows    = katalog_buku($pdo, $q, $kategori, $urut);
$daftar_kategori = katalog_kategori($pdo);

$label_akses = ['fisik' => 'Fisik', 'digital' => 'Digital', 'keduanya' => 'Fisik & Digital'];

// Warna badge kategori stabil per nama, agar tidak perlu tabel warna manual.
$warna_kategori = static function (string $nama): string {
    return 'hsl(' . (crc32($nama) % 360) . ' 32% 30%)';
};
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>DesaBaca - Katalog</title>
    <link rel="icon" type="image/png" href="../../assets/logo.png" />

    <!-- Tailwind CSS v4 browser CDN -->
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
      href="https://fonts.googleapis.com/css2?family=Geist:wght@100..900&family=JetBrains+Mono:ital,wght@0,100..800;1,100..800&family=Lora:ital,wght@0,400..700;1,400..700&display=swap"
      rel="stylesheet"
    />

    <!-- Project styles -->
    <link rel="stylesheet" href="../../styles/global.css" />
    <link rel="stylesheet" href="../../styles/layouts.css" />
  </head>
  <body>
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
          class="hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors text-[var(--muted-foreground)] hover:text-foreground"
          >Beranda</a
        >
        <a
          href="katalog.php"
          class="hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors bg-[var(--card)] border border-border font-medium text-foreground hover:text-[var(--muted-foreground)]"
          >Katalog</a
        >
        <a
          href="#layanan"
          class="hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors text-[var(--muted-foreground)] hover:text-foreground"
          >Layanan</a
        >
        <a
          href="#tentang"
          class="hidden sm:block px-4 py-1.5 rounded-full text-sm transition-colors text-[var(--muted-foreground)] hover:text-foreground"
          >Tentang</a
        >
      </div>

      <!-- Desktop CTA Button -->
      <a
        href="../auth/login.php"
        class="hidden md:flex items-center gap-2.5 bg-[var(--primary)] text-[var(--primary-foreground)] hover:opacity-90 text-sm font-medium pl-5 pr-2 py-2 rounded-full cursor-pointer btn btn-primary"
      >
        Mulai Membaca
        <span
          class="w-7 h-7 rounded-full text-[var(--foreground)] bg-[var(--primary-foreground)] flex items-center justify-center"
        >
          <re-icon icon="angle-right" class="stroke-2 size-6"></re-icon>
        </span>
      </a>
    </nav>

    <section id="koleksi" class="mx-auto max-w-6xl px-6 mt-20 mb-30">
      <div class="mb-8 max-w-2xl">
        <h2
          class="text-3xl md:text-4xl font-normal font-serif tracking-tight text-[var(--foreground)]"
        >
          Daftar Buku
        </h2>
        <p class="mt-3 leading-relaxed text-[var(--muted-foreground)]">
          Temukan bacaan menarik untuk menemani waktu luangmu. Cari berdasarkan
          judul, penulis, penerbit, kategori, atau ISBN.
        </p>
      </div>

      <form
        method="get"
        action="katalog.php"
        class="mb-8 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
      >
        <div class="relative max-w-sm w-full sm:flex-1">
          <label for="cari-buku" class="sr-only">Cari buku</label>
          <input
            id="cari-buku"
            type="search"
            name="q"
            value="<?= e($q) ?>"
            placeholder="Cari buku berdasarkan judul, penulis atau kategori"
            class="w-full rounded-xl border border-border bg-[var(--card)] py-2.5 pl-4 pr-4 text-sm text-foreground outline-none transition placeholder:text-muted-foreground focus:border-primary focus:ring-2 focus:ring-primary/20"
          />
        </div>

        <div class="flex w-full gap-2 sm:w-auto">
          <div class="relative min-w-0 flex-1 sm:flex-none">
            <label for="filter-kategori" class="sr-only">Filter kategori buku</label>
            <select id="filter-kategori" name="kategori" class="px-4">
              <option value="">Semua Kategori</option>
              <?php foreach ($daftar_kategori as $nama_kategori): ?>
                <option
                  value="<?= e($nama_kategori) ?>"
                  <?= $kategori === $nama_kategori ? 'selected' : '' ?>
                >
                  <?= e($nama_kategori) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- Sort -->
          <div class="relative min-w-0 flex-1 sm:flex-none">
            <label for="urut-buku" class="sr-only">Urutkan buku</label>
            <select id="urut-buku" name="urut" class="px-4">
              <option value="judul_asc" <?= $urut === 'judul_asc' ? 'selected' : '' ?>>
                Judul A&ndash;Z
              </option>
              <option value="judul_desc" <?= $urut === 'judul_desc' ? 'selected' : '' ?>>
                Judul Z&ndash;A
              </option>
            </select>
          </div>

          <button type="submit" class="btn btn-primary shrink-0">Cari</button>
        </div>
      </form>

      <?php if ($buku_rows === []): ?>
        <div
          class="rounded-2xl border border-dashed border-border bg-[var(--card)] px-6 py-16 text-center"
        >
          <re-icon icon="book-open" class="mx-auto size-10 stroke-1 text-[var(--muted-foreground)]"></re-icon>
          <p class="mt-4 font-medium text-[var(--foreground)]">Buku tidak ditemukan.</p>
          <p class="mt-1 text-sm text-[var(--muted-foreground)]">
            Coba kata kunci lain, atau
            <a href="katalog.php" class="text-[var(--primary)] hover:underline">tampilkan semua buku</a>.
          </p>
        </div>
      <?php else: ?>
        <p class="mb-4 text-sm text-[var(--muted-foreground)]">
          <?= count($buku_rows) ?> buku ditemukan
        </p>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
          <?php foreach ($buku_rows as $buku): ?>
            <?php
            $id        = (int) $buku['id'];
            $judul     = (string) $buku['judul'];
            $cover     = trim((string) ($buku['cover'] ?? ''));
            $tersedia  = (int) $buku['total_tersedia'];
            $total     = (int) $buku['total_koleksi'];
            $digital   = (bool) $buku['tersedia_digital'];
            $tipe      = (string) $buku['tipe_akses'];
            // cover disimpan relatif terhadap root VERSION_2 (mis. assets/books/x.jpg).
            $cover_src = $cover !== '' ? '../../' . ltrim($cover, '/') : '';
            ?>
            <article
              class="flex flex-col sm:flex-row items-stretch gap-4 rounded-2xl border border-border bg-[var(--card)] p-3 sm:p-4"
            >
              <div
                class="w-full shrink-0 overflow-hidden rounded-xl bg-[var(--muted)] sm:w-36"
              >
                <?php if ($cover_src !== ''): ?>
                  <img
                    src="<?= e($cover_src) ?>"
                    alt="Sampul buku <?= e($judul) ?>"
                    loading="lazy"
                    class="h-48 w-full object-cover sm:h-full sm:min-h-48"
                  />
                <?php else: ?>
                  <div
                    class="flex h-48 w-full flex-col items-center justify-center gap-2 bg-[var(--secondary)] text-[var(--secondary-foreground)] sm:h-full sm:min-h-48"
                    aria-hidden="true"
                  >
                    <re-icon icon="book-open" class="size-8 stroke-1"></re-icon>
                    <span class="px-2 text-center text-xs font-medium">
                      <?= e(mb_strtoupper(mb_substr($judul, 0, 24))) ?>
                    </span>
                  </div>
                <?php endif; ?>
              </div>

              <div class="flex min-w-0 flex-1 flex-col">
                <div class="flex flex-wrap items-center gap-2">
                  <span
                    class="rounded-full px-2.5 py-1 text-xs font-medium text-white"
                    style="background: <?= e($warna_kategori((string) $buku['kategori'])) ?>"
                    ><?= e($buku['kategori']) ?></span
                  >
                  <span
                    class="rounded-full border border-border px-2.5 py-1 text-xs font-medium text-[var(--muted-foreground)]"
                    ><?= e($label_akses[$tipe] ?? $tipe) ?></span
                  >
                </div>

                <h3
                  class="mt-3 text-base font-semibold tracking-tight text-[var(--foreground)] sm:text-lg"
                >
                  <?= e($judul) ?>
                </h3>
                <p
                  class="mt-1 text-sm leading-relaxed text-[var(--muted-foreground)]"
                >
                  <?php
                  $deskripsi = trim((string) ($buku['deskripsi'] ?? ''));
                  echo $deskripsi !== ''
                      ? e(mb_strimwidth($deskripsi, 0, 140, '…'))
                      : 'Belum ada deskripsi untuk buku ini.';
                  ?>
                </p>
                <p class="mt-2 text-xs text-[var(--muted-foreground)]">
                  <?= e($buku['penulis']) ?><?php if (!empty($buku['tahun_terbit'])): ?> &middot; <?= e($buku['tahun_terbit']) ?><?php endif; ?>
                </p>

                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 pt-3 text-xs text-[var(--muted-foreground)]">
                  <?php if ($tipe !== 'digital'): ?>
                    <span>Stok fisik: <strong class="font-semibold text-[var(--foreground)]"><?= $tersedia ?> / <?= $total ?></strong></span>
                  <?php endif; ?>
                  <?php if ($digital): ?>
                    <span class="text-[var(--primary)]">Buku digital tersedia</span>
                  <?php endif; ?>
                </div>

                <div class="mt-auto flex items-center justify-between gap-2 pt-4">
                  <a
                    href="detail.php?id=<?= $id ?>"
                    class="btn btn-primary inline-flex items-center gap-1.5 text-sm"
                    >Lihat Sekarang
                    <re-icon icon="angle-right" class="size-5 stroke-2"></re-icon
                  ></a>
                  <button
                    type="button"
                    aria-label="Bagikan buku <?= e($judul) ?>"
                    title="Bagikan buku"
                    class="flex size-9 shrink-0 items-center justify-center rounded-full border border-border bg-[var(--background)] text-[var(--foreground)] transition-colors hover:border-[var(--primary)] hover:text-[var(--primary)]"
                  >
                    <re-icon icon="share" class="size-4 stroke-2"></re-icon>
                  </button>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <footer
      class="px-6 mx-auto max-w-6xl pt-8 w-full border-t border-border bg-transparent text-[var(--muted-foreground)]"
    >
      <div
        class="flex flex-col md:flex-row justify-between w-full gap-10 border-b border-border pb-6"
      >
        <div class="md:max-w-96">
          <img
            src="../../assets/logo.png"
            alt="Logo DesaBaca"
            class="h-12 w-auto"
          />
          <p class="mt-6 text-sm">
            DesaBaca adalah platform perpustakaan desa berbasis web yang
            membantu warga mengakses informasi koleksi, buku digital, serta
            mengajukan peminjaman buku fisik dengan pengelolaan yang lebih
            terpusat.
          </p>
        </div>

        <div
          class="flex-1 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 items-start gap-x-8 gap-y-10 lg:gap-x-10"
        >
          <div class="min-w-0">
            <h2 class="font-semibold mb-5 text-[var(--foreground)]">
              Navigasi
            </h2>

            <ul class="text-sm space-y-3">
              <li>
                <a
                  href="beranda.php"
                  class="hover:text-[var(--foreground)] transition-colors"
                >
                  Beranda
                </a>
              </li>
              <li>
                <a
                  href="#koleksi"
                  class="hover:text-[var(--foreground)] transition-colors"
                >
                  Koleksi
                </a>
              </li>
              <li>
                <a
                  href="#layanan"
                  class="hover:text-[var(--foreground)] transition-colors"
                >
                  Layanan
                </a>
              </li>
              <li>
                <a
                  href="#tentang"
                  class="hover:text-[var(--foreground)] transition-colors"
                >
                  Tentang
                </a>
              </li>
            </ul>
          </div>

          <div class="min-w-0">
            <h2 class="font-semibold mb-5 text-[var(--foreground)]">
              Informasi
            </h2>

            <ul class="text-sm space-y-3">
              <li>
                <a
                  href="privacy-policy.html"
                  class="hover:text-[var(--foreground)] transition-colors"
                >
                  Kebijakan Privasi
                </a>
              </li>
              <li>
                <a
                  href="terms-of-service.html"
                  class="hover:text-[var(--foreground)] transition-colors"
                >
                  Syarat dan Ketentuan
                </a>
              </li>
              <li>
                <a
                  href="help.html"
                  class="hover:text-[var(--foreground)] transition-colors"
                >
                  Bantuan
                </a>
              </li>
              <li>
                <a
                  href="contact.html"
                  class="hover:text-[var(--foreground)] transition-colors"
                >
                  Hubungi Kami
                </a>
              </li>
            </ul>
          </div>

          <div class="min-w-0 col-span-2">
            <h2 class="font-semibold mb-5 text-[var(--foreground)]">
              Temukan Bacaan Baru
            </h2>

            <div class="text-sm space-y-2">
              <p>
                Jelajahi koleksi buku terbaru dan dapatkan informasi seputar
                layanan perpustakaan DesaBaca.
              </p>

              <form class="pt-4" action="#" method="get">
                <label for="newsletter-email" class="sr-only">
                  Alamat email
                </label>

                <div
                  class="flex flex-col sm:flex-row xl:flex-col 2xl:flex-row gap-2"
                >
                  <input
                    id="newsletter-email"
                    name="email"
                    type="email"
                    placeholder="Masukkan email"
                    autocomplete="email"
                    class="min-w-0 w-full h-10 px-3 rounded-[var(--radius)] border border-[var(--input)] bg-[var(--card)] text-[var(--card-foreground)] placeholder:text-[var(--muted-foreground)] outline-none focus:ring-2 focus:ring-[var(--ring)] focus:border-[var(--ring)]"
                  />

                  <button type="submit" class="btn btn-primary">
                    Daftar
                    <re-icon icon="send2" class="size-4 stroke-2"></re-icon>
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>
      </div>
      <p class="pt-4 text-start text-xs md:text-sm pb-5">
        &copy; DesaBaca. Semua hak dilindungi.
      </p>
    </footer>

    <script src="https://unpkg.com/reicon/cdn/reicon.js"></script>
  </body>
</html>
