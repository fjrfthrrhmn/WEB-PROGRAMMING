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
$jenis    = katalog_jenis_valid(trim((string) ($_GET['jenis'] ?? '')));

// 2. Ambil data.
$buku_rows    = katalog_buku($pdo, $q, $kategori, $urut, $jenis);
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
    <?php $nav_active = 'katalog'; $nav_cta = 'Mulai Membaca'; $nav_cta_url = '../auth/login.php'; include __DIR__ . '/../../partials/navbar.php'; ?>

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

        <div class="flex w-full flex-wrap gap-2 sm:w-auto">
          <div class="relative min-w-0 flex-1 sm:flex-none">
            <label for="filter-jenis" class="sr-only">Filter jenis buku</label>
            <select id="filter-jenis" name="jenis" class="px-4">
              <option value="" <?= $jenis === '' ? 'selected' : '' ?>>Semua Jenis</option>
              <option value="fisik" <?= $jenis === 'fisik' ? 'selected' : '' ?>>Fisik</option>
              <option value="digital" <?= $jenis === 'digital' ? 'selected' : '' ?>>Digital</option>
            </select>
          </div>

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

    <?php include __DIR__ . '/../../partials/footer.php'; ?>

    <script src="https://unpkg.com/reicon/cdn/reicon.js"></script>
  </body>
</html>
