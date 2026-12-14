<?php
declare(strict_types=1);

/**
 * FR-05: Detail buku dari database.
 * Menampilkan satu buku beserta ketersediaan fisik/digital. Tombol baca dan
 * unduh mengarah ke ebook.php yang menjaga login (FR-06/FR-07).
 */

require_once __DIR__ . '/../../hooks/auth.php';
require_once __DIR__ . '/../../hooks/katalog.php';

$id     = (int) ($_GET['id'] ?? 0);
$buku   = katalog_detail($pdo, $id);
$user   = current_user();

if ($buku === null) {
    http_response_code(404);
}

$label_akses = ['fisik' => 'Fisik', 'digital' => 'Digital', 'keduanya' => 'Fisik & Digital'];

// Warna badge kategori stabil per nama, sama dengan katalog.php.
$warna_kategori = static function (string $nama): string {
    return 'hsl(' . (crc32($nama) % 360) . ' 32% 30%)';
};

$judul_halaman = $buku !== null ? (string) $buku['judul'] : 'Buku tidak ditemukan';

// Ketersediaan: stok fisik dan/atau file digital sesuai tipe akses.
$tipe       = (string) ($buku['tipe_akses'] ?? 'fisik');
$stok       = (int) ($buku['total_tersedia'] ?? 0);
$koleksi    = (int) ($buku['total_koleksi'] ?? 0);
$ada_fisik  = $tipe !== 'digital' && $stok > 0;
$ada_digital = $tipe !== 'fisik' && !empty($buku['tersedia_digital']);
$tersedia   = $ada_fisik || $ada_digital;

// Tamu diarahkan ke login untuk aksi baca/unduh/pinjam.
$login_url  = '../auth/login.php';
$aksi_digital_url = static function (int $id, string $mode) use ($user, $login_url): string {
    return $user === null ? $login_url : 'ebook.php?id=' . $id . '&mode=' . $mode;
};

// Buku terkait hanya bila buku ditemukan.
$buku_lain = $buku !== null
    ? katalog_buku_lain($pdo, $id, (string) $buku['kategori'])
    : [];

$cover = $buku !== null ? trim((string) ($buku['cover'] ?? '')) : '';
$cover_src = $cover !== '' ? '../../' . ltrim($cover, '/') : '';
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>DesaBaca - <?= e($judul_halaman) ?></title>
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
    <link rel="stylesheet" href="../../styles/library.css" />
    <link rel="stylesheet" href="../../styles/detail.css" />
  </head>
  <body class="bg-background text-foreground">

    <?php $nav_active = 'katalog'; include __DIR__ . '/../../partials/navbar.php'; ?>

    <!-- Navigation: Back to Catalog -->
    <nav class="detail-nav mx-auto max-w-6xl px-6 pt-6">
      <a
        href="katalog.php"
        class="btn btn-ghost"
      >
        <re-icon icon="angle-left" class="size-5 stroke-2"></re-icon>
        Kembali ke Katalog
      </a>
    </nav>

    <!-- Main Content -->
    <main class="mt-10 sm:mt-16">
      <?php if ($buku === null): ?>
        <!-- Buku tidak ditemukan -->
        <section class="mx-auto max-w-6xl px-6">
          <div
            class="rounded-2xl border border-dashed border-border bg-[var(--card)] px-6 py-16 text-center"
          >
            <re-icon icon="book-open" class="mx-auto size-10 stroke-1 text-[var(--muted-foreground)]"></re-icon>
            <h1 class="mt-4 text-2xl font-normal font-serif tracking-tight">
              Buku tidak ditemukan
            </h1>
            <p class="mt-2 text-sm text-[var(--muted-foreground)]">
              Buku yang kamu cari mungkin sudah dihapus atau tautannya salah.
            </p>
            <a href="katalog.php" class="btn btn-primary mt-6">
              <re-icon icon="angle-left" class="size-5 stroke-2"></re-icon>
              Lihat Katalog
            </a>
          </div>
        </section>
      <?php else: ?>
        <!-- Book Detail -->
        <section class="mx-auto max-w-6xl px-6">
          <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)] items-start gap-8 md:gap-12 lg:gap-[clamp(2rem,5vw,5rem)]">
            <!-- Book Cover -->
            <div class="book-detail-cover">
              <?php if ($cover_src !== ''): ?>
                <img
                  src="<?= e($cover_src) ?>"
                  alt="Sampul buku <?= e($buku['judul']) ?>"
                />
              <?php else: ?>
                <div
                  class="flex h-full w-full flex-col items-center justify-center gap-3 bg-[var(--secondary)] px-6 text-center text-[var(--secondary-foreground)]"
                  aria-hidden="true"
                >
                  <re-icon icon="book-open" class="size-12 stroke-1"></re-icon>
                  <span class="font-serif text-lg leading-snug">
                    <?= e($buku['judul']) ?>
                  </span>
                </div>
              <?php endif; ?>
            </div>

            <!-- Book Information -->
            <div class="book-detail-content">
              <div class="flex flex-wrap items-center gap-2">
                <span
                  class="book-category"
                  style="background: <?= e($warna_kategori((string) $buku['kategori'])) ?>"
                  ><?= e($buku['kategori']) ?></span
                >
                <span class="book-category" style="background: var(--secondary); color: var(--secondary-foreground)">
                  <?= e($label_akses[$tipe] ?? $tipe) ?>
                </span>
                <span class="book-availability">
                  <span
                    class="book-availability-dot"
                    style="<?= $tersedia ? '' : 'background: var(--muted-foreground)' ?>"
                  ></span>
                  <?= $tersedia ? 'Tersedia' : 'Tidak tersedia' ?>
                </span>
              </div>

              <h1
                id="book-title"
                class="mt-5 text-3xl font-normal font-serif tracking-tight leading-tight sm:text-4xl lg:text-5xl"
              >
                <?= e($buku['judul']) ?>
              </h1>

              <p class="book-detail-author">Oleh <span><?= e($buku['penulis']) ?></span></p>

              <div class="book-detail-description">
                <h2>Deskripsi Buku</h2>
                <p>
                  <?php
                  $deskripsi = trim((string) ($buku['deskripsi'] ?? ''));
                  echo $deskripsi !== ''
                      ? nl2br(e($deskripsi))
                      : 'Belum ada deskripsi untuk buku ini.';
                  ?>
                </p>
              </div>

              <!-- Book Metadata -->
              <div class="book-metadata">
                <div class="book-metadata-item">
                  <span>Penulis</span>
                  <strong><?= e($buku['penulis']) ?></strong>
                </div>

                <div class="book-metadata-item">
                  <span>Bahasa</span>
                  <strong><?= e($buku['bahasa']) ?></strong>
                </div>

                <div class="book-metadata-item">
                  <span>Kategori</span>
                  <strong><?= e($buku['kategori']) ?></strong>
                </div>

                <div class="book-metadata-item">
                  <span>Tahun Terbit</span>
                  <strong><?= e($buku['tahun_terbit'] ?: '—') ?></strong>
                </div>

                <div class="book-metadata-item">
                  <span>Jumlah Halaman</span>
                  <strong>
                    <?= $buku['jumlah_halaman'] !== null && $buku['jumlah_halaman'] !== '' ? e($buku['jumlah_halaman']) . ' halaman' : '—' ?>
                  </strong>
                </div>

                <div class="book-metadata-item">
                  <span>Penerbit</span>
                  <strong><?= e($buku['penerbit'] ?: '—') ?></strong>
                </div>

                <div class="book-metadata-item">
                  <span>ISBN</span>
                  <strong class="font-mono"><?= e($buku['isbn'] ?: '—') ?></strong>
                </div>

                <div class="book-metadata-item">
                  <span>Tipe Akses</span>
                  <strong><?= e($label_akses[$tipe] ?? $tipe) ?></strong>
                </div>

                <?php if ($tipe !== 'digital'): ?>
                  <div class="book-metadata-item">
                    <span>Stok Fisik</span>
                    <strong><?= $stok ?> / <?= $koleksi ?> tersedia</strong>
                  </div>
                <?php endif; ?>

                <?php if ($tipe !== 'fisik'): ?>
                  <div class="book-metadata-item">
                    <span>Format Digital</span>
                    <strong>
                      <?= $ada_digital ? e(mb_strtoupper((string) $buku['format_file'])) : 'Belum tersedia' ?>
                    </strong>
                  </div>
                <?php endif; ?>
              </div>

              <!-- Actions -->
              <div class="book-detail-actions">
                <?php if ($ada_digital): ?>
                  <a href="<?= e($aksi_digital_url($id, 'baca')) ?>" class="btn btn-primary">
                    <re-icon icon="book-open" class="size-5 stroke-2"></re-icon>
                    Baca Online
                  </a>
                  <a href="<?= e($aksi_digital_url($id, 'unduh')) ?>" class="btn btn-outline">
                    <re-icon icon="download" class="size-5 stroke-2"></re-icon>
                    Unduh
                  </a>
                <?php endif; ?>

                <?php if ($tipe !== 'digital'): ?>
                  <a href="<?= $login_url ?>" class="btn <?= $ada_digital ? 'btn-outline' : 'btn-primary' ?>">
                    <re-icon icon="book-open" class="size-5 stroke-2"></re-icon>
                    Ajukan Peminjaman
                    <re-icon icon="angle-right" class="size-5 stroke-2"></re-icon>
                  </a>
                <?php endif; ?>

                <button
                  type="button"
                  class="book-share-button"
                  aria-label="Bagikan informasi buku"
                  title="Bagikan buku"
                >
                  <re-icon icon="share" class="size-5 stroke-2"></re-icon>
                </button>
              </div>

              <p class="book-detail-note">
                <?php if ($ada_digital): ?>
                  Baca dan unduh buku digital memerlukan akun anggota perpustakaan.
                <?php elseif ($tipe !== 'digital'): ?>
                  Peminjaman buku fisik memerlukan akun anggota dan pengambilan di Balai Desa.
                <?php else: ?>
                  File digital buku ini belum tersedia.
                <?php endif; ?>
              </p>
            </div>
          </div>
        </section>

        <?php if ($buku_lain !== []): ?>
          <!-- Other Books -->
          <section id="buku-lainnya" class="mx-auto max-w-6xl my-20 px-6">
            <div class="mb-8 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
              <div>
                <p class="mb-2 text-sm font-medium text-[var(--primary)]">
                  Pilihan untukmu
                </p>
                <h2
                  id="other-books-title"
                  class="text-3xl font-normal font-serif tracking-tight sm:text-4xl"
                >
                  Buku Lainnya
                </h2>
                <p class="mt-3 max-w-xl leading-relaxed text-[var(--muted-foreground)]">
                  Buku lain di kategori <?= e($buku['kategori']) ?> yang mungkin menarik perhatianmu.
                </p>
              </div>

              <a
                href="katalog.php?kategori=<?= e(urlencode((string) $buku['kategori'])) ?>"
                class="inline-flex items-center gap-2 text-sm font-medium text-[var(--primary)] transition-opacity hover:opacity-75"
              >
                Lihat semua
                <re-icon icon="angle-right" class="size-5 stroke-2"></re-icon>
              </a>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
              <?php foreach ($buku_lain as $lain): ?>
                <?php
                $lain_id       = (int) $lain['id'];
                $lain_judul    = (string) $lain['judul'];
                $lain_cover    = trim((string) ($lain['cover'] ?? ''));
                $lain_src      = $lain_cover !== '' ? '../../' . ltrim($lain_cover, '/') : '';
                $lain_tipe     = (string) $lain['tipe_akses'];
                $lain_tersedia = (int) $lain['total_tersedia'];
                $lain_digital  = (bool) $lain['tersedia_digital'];
                ?>
                <article
                  class="flex flex-col sm:flex-row items-stretch gap-4 rounded-2xl border border-border bg-[var(--card)] p-3 sm:p-4"
                >
                  <div
                    class="w-full shrink-0 overflow-hidden rounded-xl bg-[var(--muted)] sm:w-36"
                  >
                    <?php if ($lain_src !== ''): ?>
                      <img
                        src="<?= e($lain_src) ?>"
                        alt="Sampul buku <?= e($lain_judul) ?>"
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
                          <?= e(mb_strtoupper(mb_substr($lain_judul, 0, 24))) ?>
                        </span>
                      </div>
                    <?php endif; ?>
                  </div>
                  <div class="flex min-w-0 flex-1 flex-col">
                    <div class="flex flex-wrap items-center gap-2">
                      <span
                        class="rounded-full px-2.5 py-1 text-xs font-medium text-white"
                        style="background: <?= e($warna_kategori((string) $lain['kategori'])) ?>"
                        ><?= e($lain['kategori']) ?></span
                      >
                      <span
                        class="rounded-full border border-border px-2.5 py-1 text-xs font-medium text-[var(--muted-foreground)]"
                        ><?= e($label_akses[$lain_tipe] ?? $lain_tipe) ?></span
                      >
                    </div>
                    <h3
                      class="mt-3 text-base font-semibold tracking-tight text-[var(--foreground)] sm:text-lg"
                    >
                      <?= e($lain_judul) ?>
                    </h3>
                    <p class="mt-1 text-sm leading-relaxed text-[var(--muted-foreground)]">
                      <?php
                      $lain_deskripsi = trim((string) ($lain['deskripsi'] ?? ''));
                      echo $lain_deskripsi !== ''
                          ? e(mb_strimwidth($lain_deskripsi, 0, 120, '…'))
                          : 'Belum ada deskripsi untuk buku ini.';
                      ?>
                    </p>
                    <p class="mt-2 text-xs text-[var(--muted-foreground)]">
                      — <?= e($lain['penulis']) ?>
                    </p>
                    <div class="mt-auto flex items-center justify-between gap-2 pt-4">
                      <a
                        href="detail.php?id=<?= $lain_id ?>"
                        class="btn btn-primary inline-flex items-center gap-1.5 text-sm"
                        >Lihat Sekarang
                        <re-icon icon="angle-right" class="size-5 stroke-2"></re-icon
                      ></a>
                      <span class="text-xs text-[var(--muted-foreground)]">
                        <?php if ($lain_tipe !== 'digital' && $lain_tersedia > 0): ?>
                          Stok <?= $lain_tersedia ?>
                        <?php elseif ($lain_digital): ?>
                          Digital
                        <?php else: ?>
                          Tidak tersedia
                        <?php endif; ?>
                      </span>
                    </div>
                  </div>
                </article>
              <?php endforeach; ?>
            </div>
          </section>
        <?php endif; ?>
      <?php endif; ?>
    </main>

    <!-- Footer -->
    <?php include __DIR__ . '/../../partials/footer.php'; ?>

    <script src="https://unpkg.com/reicon/cdn/reicon.js"></script>
  </body>
</html>
