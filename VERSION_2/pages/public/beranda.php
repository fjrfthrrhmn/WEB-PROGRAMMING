<?php
declare(strict_types=1);

/**
 * Beranda publik.
 * Kategori dan daftar buku diambil dari database (hooks/beranda.php);
 * section informasi perpustakaan tetap statis.
 */

require_once __DIR__ . '/../../hooks/auth.php';
require_once __DIR__ . '/../../hooks/beranda.php';

$buku_terbaru = beranda_buku_terbaru($pdo, 8);
$daftar_kategori = beranda_kategori_dengan_buku($pdo, 3);

$label_akses = ['fisik' => 'Fisik', 'digital' => 'Digital', 'keduanya' => 'Fisik & Digital'];

// Warna badge kategori stabil per nama, sama seperti katalog.
$warna_kategori = static function (string $nama): string {
    return 'hsl(' . (crc32($nama) % 360) . ' 32% 30%)';
};

// Palet gradasi/ikon kartu kategori existing, di-cycle berdasarkan indeks.
$gradasi_kategori = [
    'linear-gradient(to top, #171326 0%, #30204d 55%, #49316b 100%)',
    'linear-gradient(to top, #142522 0%, #20483c 55%, #326653 100%)',
    'linear-gradient(to top, #291b17 0%, #523025 55%, #754837 100%)',
];
$ikon_kategori = ['✦', '✧', '✺'];
$posisi_buku = ['book--left', 'book--center', 'book--right'];

// CTA hero mengikuti status login: tamu ke login, yang sudah login tetap di beranda.
$cta_href = current_user() !== null ? 'beranda.php' : '../auth/login.php';
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>DesaBaca - Beranda</title>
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
    <link rel="stylesheet" href="../../styles/categories.css" />
    <link rel="stylesheet" href="../../styles/library.css" />

    <style>
      @keyframes float {
        0%,
        100% {
          transform: translateY(0);
        }
        50% {
          transform: translateY(-12px);
        }
      }
    </style>
  </head>
  <body class="bg-background text-foreground">
    <!-- Navigation -->
    <?php $nav_active = 'beranda'; include __DIR__ . '/../../partials/navbar.php'; ?>

    <!-- Main Content -->
    <main class="space-y-20 my-30">
      <section
        class="mx-auto max-w-6xl px-6 flex flex-col md:flex-row md:items-center md:justify-between gap-8 md:gap-12"
      >
        <div class="w-full md:flex-2">
          <h1
            class="text-3xl md:text-4xl lg:text-5xl font-serif font-normal tracking-tight leading-tight"
          >
            Lanjutkan lembaran
            <span
              class="inline-block font-semibold bg-[var(--primary)]/15 text-[var(--primary)] px-4 rounded-tr-2xl rounded-bl-2xl"
            >
              Ceritamu...
            </span>
          </h1>

          <p
            class="mt-4 md:mt-6 text-base md:text-lg text-[var(--muted-foreground)] max-w-2xl"
          >
            Jangan biarkan alur petualangan terputus. Temukan kembali bab
            terakhir yang kamu baca, perpanjang waktu pinjam secara mandiri,
            atau selami ribuan koleksi manuskrip fisik dan digital.
          </p>

          <a
            href="<?= e($cta_href) ?>"
            class="btn btn-primary mt-8 inline-flex items-center gap-2"
          >
            Mulai Membaca
            <re-icon icon="angle-right" class="size-6 stroke-2"></re-icon>
          </a>
        </div>

        <div
          class="relative isolate w-full md:flex-1 flex items-center justify-center min-w-0"
        >
          <div
            aria-hidden="true"
            class="absolute w-64 h-64 sm:w-80 sm:h-80 lg:w-96 lg:h-96 rounded-full bg-[var(--primary)]/10 blur-2xl animate-pulse"
          ></div>

          <div
            aria-hidden="true"
            class="absolute w-56 h-56 sm:w-72 sm:h-72 lg:w-88 lg:h-88 rounded-full border border-[var(--primary)]/20"
          ></div>

          <img
            src="../../assets/hero.png"
            alt="Ilustrasi buku untuk DesaBaca"
            class="relative z-10 w-full max-w-md h-72 sm:h-80 md:h-96 object-contain animate-[float_5s_ease-in-out_infinite]"
          />
        </div>
      </section>

      <!-- List Categories -->
      <section id="kategori" class="mx-auto max-w-7xl px-6">
        <div class="max-w-7xl mx-auto">
          <div
            class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 mb-10"
          >
            <div class="max-w-xl">
              <h2
                class="text-3xl md:text-4xl font-normal font-serif tracking-tight text-[var(--foreground)]"
              >
                Temukan bacaan favoritmu.
              </h2>
            </div>

            <p
              class="max-w-lg mt-3 text-[var(--muted-foreground)] leading-relaxed"
            >
              Dari cerita yang menginspirasi hingga ilmu pengetahuan, temukan
              buku yang sesuai dengan minatmu.
            </p>
          </div>

          <?php if ($daftar_kategori === []): ?>
            <div
              class="rounded-2xl border border-dashed border-border bg-[var(--card)] px-6 py-16 text-center"
            >
              <p class="font-medium text-[var(--foreground)]">Belum ada kategori buku.</p>
              <p class="mt-1 text-sm text-[var(--muted-foreground)]">
                Kategori akan tampil di sini setelah pengelola menambahkannya.
              </p>
            </div>
          <?php else: ?>
          <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
            <?php foreach ($daftar_kategori as $i => $kat): ?>
              <?php
              $nama_kat = (string) $kat['nama'];
              $desk_kat = trim((string) ($kat['deskripsi'] ?? ''));
              ?>
              <article
                class="category-card group"
                style="background: <?= e($gradasi_kategori[$i % count($gradasi_kategori)]) ?>;"
              >
                <div class="book-display" aria-label="Pilihan buku <?= e($nama_kat) ?>">
                  <?php if ($kat['buku'] === []): ?>
                    <span class="text-sm" style="color: var(--primary-foreground)">Belum ada buku di kategori ini.</span>
                  <?php else: ?>
                    <?php foreach ($kat['buku'] as $j => $b): ?>
                      <?php $cover_b = trim((string) ($b['cover'] ?? '')); ?>
                      <a
                        href="detail.php?id=<?= (int) $b['id'] ?>"
                        class="book <?= e($posisi_buku[$j % count($posisi_buku)]) ?>"
                        aria-label="Lihat buku <?= e($b['judul']) ?>"
                      >
                        <?php if ($cover_b !== ''): ?>
                          <img
                            src="<?= e('../../' . ltrim($cover_b, '/')) ?>"
                            alt="Sampul buku <?= e($b['judul']) ?>"
                            loading="lazy"
                          />
                        <?php else: ?>
                          <span
                            class="flex h-full flex-col items-center justify-center gap-2 bg-[var(--secondary)] px-2 text-center text-[var(--secondary-foreground)]"
                            aria-hidden="true"
                          >
                            <re-icon icon="book-open" class="size-6 shrink-0 stroke-1"></re-icon>
                            <span class="text-xs font-medium"><?= e(mb_strtoupper(mb_substr((string) $b['judul'], 0, 18))) ?></span>
                          </span>
                        <?php endif; ?>
                      </a>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </div>

                <div class="mt-10 category-card__header">
                  <div>
                    <h3 class="category-card__title">
                      <a href="katalog.php?kategori=<?= urlencode($nama_kat) ?>"><?= e($nama_kat) ?></a>
                    </h3>
                    <p class="category-card__description">
                      <?= e($desk_kat !== '' ? $desk_kat : 'Kumpulan buku dari kategori ini.') ?>
                    </p>
                  </div>

                  <span class="category-card__icon" aria-hidden="true"><?= e($ikon_kategori[$i % count($ikon_kategori)]) ?></span>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </section>

      <!-- Daftar Buku -->
      <section id="koleksi" class="mx-auto max-w-7xl px-6">
        <div class="mb-8 flex flex-col gap-4 sm:flex-row sm:justify-between sm:items-center">
          <div class="max-w-2xl">
            <h2
              class="text-3xl md:text-4xl font-normal font-serif tracking-tight text-[var(--foreground)]"
            >
              Daftar Buku
            </h2>
            <p class="mt-3 leading-relaxed text-[var(--muted-foreground)]">
              Buku-buku terbaru dari koleksi Perpustakaan Desa, baik fisik
              maupun digital. Temukan bacaan untuk menemani waktu luangmu.
            </p>
          </div>
          <div>
            <a href="katalog.php" class="underline underline-offset-2">
              Lihat Semua Buku
              <re-icon icon="arrow-right-up"></re-icon>
            </a>
          </div>
        </div>

        <?php if ($buku_terbaru === []): ?>
          <div
            class="rounded-2xl border border-dashed border-border bg-[var(--card)] px-6 py-16 text-center"
          >
            <re-icon icon="book-open" class="mx-auto size-10 stroke-1 text-[var(--muted-foreground)]"></re-icon>
            <p class="mt-4 font-medium text-[var(--foreground)]">Belum ada buku.</p>
            <p class="mt-1 text-sm text-[var(--muted-foreground)]">
              Koleksi buku akan tampil di sini setelah pengelola menambahkannya.
            </p>
          </div>
        <?php else: ?>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
          <?php foreach ($buku_terbaru as $buku): ?>
            <?php
            $id        = (int) $buku['id'];
            $judul     = (string) $buku['judul'];
            $cover     = trim((string) ($buku['cover'] ?? ''));
            $cover_src = $cover !== '' ? '../../' . ltrim($cover, '/') : '';
            $tipe      = (string) $buku['tipe_akses'];
            $tersedia  = (int) $buku['total_tersedia'];
            $total     = (int) $buku['total_koleksi'];
            $digital   = (bool) $buku['tersedia_digital'];
            $deskripsi = trim((string) ($buku['deskripsi'] ?? ''));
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
                  <?= $deskripsi !== '' ? e(mb_strimwidth($deskripsi, 0, 140, '…')) : 'Belum ada deskripsi untuk buku ini.' ?>
                </p>
                <p class="mt-2 text-xs text-[var(--muted-foreground)]">
                  — <?= e($buku['penulis']) ?>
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
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </section>

      <!-- information -->
      <section class="mx-auto max-w-7xl px-6" id="lokasi">
        <div class="library-container">
          <div class="flex flex-col gap-4 mb-10">
            <div class="max-w-xl">
              <h2
                class="text-3xl md:text-4xl font-normal font-serif tracking-tight text-[var(--foreground)]"
              >
                Temukan Perpustakaan Kami
              </h2>
            </div>

            <p
              class="max-w-lg mt-3 text-[var(--muted-foreground)] leading-relaxed"
            >
              Kunjungi perpustakaan untuk membaca, belajar, dan menemukan
              berbagai sumber pengetahuan.
            </p>
          </div>

          <div class="library-grid">
            <!-- Lokasi -->
            <article class="library-card library-location">
              <div class="library-card-icon" aria-hidden="true">
                <re-icon icon="map-point" class="size-6 stroke-2"></re-icon>
              </div>

              <div class="library-card-content">
                <h3>Lokasi Perpustakaan</h3>
                <p>
                  Gedung Perpustakaan, Kampus Utama. Silakan sesuaikan dengan
                  alamat perpustakaan.
                </p>

                <a
                  class="library-link"
                  href="https://www.google.com/maps"
                  target="_blank"
                  rel="noopener noreferrer"
                >
                  Lihat Google Maps
                  <re-icon
                    icon="arrow-right-up"
                    class="size-4 stroke-2"
                  ></re-icon>
                </a>
              </div>
            </article>

            <!-- Jam Operasional -->
            <article class="library-card">
              <div class="library-card-icon" aria-hidden="true">
                <re-icon icon="clock-square" class="size-6 stroke-2"></re-icon>
              </div>

              <div class="library-card-content">
                <h3>Jam Operasional</h3>
                <ul class="library-info-list">
                  <li><span>Senin–Jumat</span><strong>08.00–16.00</strong></li>
                  <li><span>Sabtu</span><strong>08.00–12.00</strong></li>
                  <li><span>Minggu</span><strong>Tutup</strong></li>
                </ul>
              </div>
            </article>

            <article class="library-card">
              <div class="library-card-icon" aria-hidden="true">
                <re-icon icon="information" class="size-6 stroke-2"></re-icon>
              </div>

              <div class="library-card-content">
                <h3>Informasi Lanjutan</h3>
                <p>
                  Ketahui prosedur keanggotaan, peminjaman buku, pengembalian,
                  dan tata tertib perpustakaan.
                </p>

                <a class="library-link" href="/informasi-perpustakaan" data-coming-soon="Akan datang">
                  Pelajari selengkapnya
                  <re-icon
                    icon="arrow-right-up"
                    class="size-4 stroke-2"
                  ></re-icon>
                </a>
              </div>
            </article>
          </div>
        </div>
      </section>
    </main>

    <!-- Footer -->
    <?php include __DIR__ . '/../../partials/footer.php'; ?>

    <script src="https://unpkg.com/reicon/cdn/reicon.js"></script>
  </body>
</html>
