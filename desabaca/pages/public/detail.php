<?php
declare(strict_types=1);

/**
 * FR-05: Detail buku dari database.
 * Menampilkan satu buku beserta ketersediaan fisik/digital. Tombol baca dan
 * unduh mengarah ke ebook.php yang menjaga login (FR-06/FR-07).
 * FR-08: Warga mengajukan peminjaman fisik lewat modal di halaman ini.
 */

require_once __DIR__ . '/../../hooks/auth.php';
require_once __DIR__ . '/../../hooks/katalog.php';
require_once __DIR__ . '/../../hooks/warga.php';

$id     = (int) ($_GET['id'] ?? 0);
$buku   = katalog_detail($pdo, $id);
$user   = current_user();

// FR-08: proses pengajuan peminjaman (Post/Redirect/Get).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['aksi'] ?? '') === 'ajukan_peminjaman') {
    $akun = require_role(['warga']);
    $buku_id = (int) ($_POST['buku_id'] ?? 0);
    // Pakai id dari URL agar redirect tetap ke halaman yang sama.
    if ($buku_id !== $id) {
        $buku_id = $id;
    }
    $catatan = (string) ($_POST['catatan'] ?? '');
    $rencana_kembali = (string) ($_POST['rencana_kembali'] ?? '');
    $_SESSION['flash_peminjaman'] = warga_peminjaman_ajukan($pdo, (int) $akun['id'], $buku_id, $catatan, $rencana_kembali);
    header('Location: detail.php?id=' . $id);
    exit;
}

$flash_peminjaman = $_SESSION['flash_peminjaman'] ?? null;
unset($_SESSION['flash_peminjaman']);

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
$tipe        = (string) ($buku['tipe_akses'] ?? 'fisik');
$stok        = (int) ($buku['total_tersedia'] ?? 0);
$koleksi     = (int) ($buku['total_koleksi'] ?? 0);
$ada_fisik   = $tipe !== 'digital' && $stok > 0;
$ada_digital = $tipe !== 'fisik' && !empty($buku['tersedia_digital']);
$tersedia    = $ada_fisik || $ada_digital;

// Tamu diarahkan ke login untuk aksi baca/unduh/pinjam.
$login_url  = '../auth/login.php';
$aksi_digital_url = static function (int $id, string $mode) use ($user, $login_url): string {
    return $user === null ? $login_url : 'ebook.php?id=' . $id . '&mode=' . $mode;
};

// FR-08: data perpustakaan untuk modal pengajuan (hanya buku fisik/keduanya).
$perpus_stok = $buku !== null && $tipe !== 'digital'
    ? warga_perpustakaan_stok($pdo, $id)
    : null;
$bisa_ajukan = $buku !== null && $tipe !== 'digital' && $perpus_stok !== null;
$role_user = $user['role'] ?? null;
$status_peminjaman_blokir = $bisa_ajukan && $role_user === 'warga'
    ? warga_peminjaman_status_blokir($pdo, (int) $user['id'], $id)
    : null;
$pengaturan_peminjaman = $bisa_ajukan && $role_user === 'warga' && $status_peminjaman_blokir === null
    ? warga_pengaturan_peminjaman($pdo)
    : ['durasi_pinjam_hari' => 7, 'maks_buku_per_pinjam' => 3, 'maks_peminjaman_aktif' => 3, 'batas_ambil_hari' => 2];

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
              <div class="book-detail-actions<?= $tipe === 'keduanya' ? ' book-detail-actions--split' : '' ?>">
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

                <?php if ($bisa_ajukan && $role_user === 'warga' && $status_peminjaman_blokir !== null): ?>
                  <button
                    type="button"
                    class="btn <?= $ada_digital ? 'btn-outline' : 'btn-primary' ?>"
                    disabled
                    aria-disabled="true"
                  >
                    <re-icon icon="book-open" class="size-5 stroke-2"></re-icon>
                    <?php
                    $label_blokir = 'Pengajuan Sedang Diproses';
                    if ($status_peminjaman_blokir === 'disetujui') {
                        $label_blokir = 'Peminjaman Disetujui';
                    } elseif ($status_peminjaman_blokir === 'dipinjam') {
                        $label_blokir = 'Buku Dipinjam';
                    }
                    echo e($label_blokir);
                    ?>
                  </button>
                <?php elseif ($bisa_ajukan && $role_user === 'warga'): ?>
                  <button
                    type="button"
                    id="btn-ajukan-peminjaman"
                    class="btn <?= $ada_digital ? 'btn-outline' : 'btn-primary' ?>"
                    data-open-peminjaman
                  >
                    <re-icon icon="book-open" class="size-5 stroke-2"></re-icon>
                    Ajukan Peminjaman
                    <re-icon icon="angle-right" class="size-5 stroke-2"></re-icon>
                  </button>
                <?php elseif ($bisa_ajukan && $user === null): ?>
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
                  data-coming-soon="Belum Tersedia"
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

        <?php if ($bisa_ajukan && $role_user === 'warga' && $status_peminjaman_blokir === null): ?>
          <!-- FR-08: Modal pengajuan peminjaman -->
          <dialog
            id="modal-peminjaman"
            class="m-auto w-[calc(100%-2rem)] max-w-lg border-0 bg-transparent p-0 text-[var(--foreground)] backdrop:bg-[var(--foreground)]/45 backdrop:backdrop-blur-sm motion-safe:animate-[modal-in_200ms_ease-out]"
            aria-labelledby="modal-peminjaman-title"
            aria-describedby="modal-peminjaman-desc"
          >
            <div class="rounded-[calc(var(--radius)+4px)] border border-[var(--border)] bg-[var(--card)] p-6 shadow-lg">
              <div class="flex items-start justify-between gap-4">
                <div>
                  <p class="text-sm font-medium text-[var(--primary)]">Peminjaman fisik</p>
                  <h2 id="modal-peminjaman-title" class="mt-1 text-xl font-semibold tracking-tight">
                    Ajukan peminjaman
                  </h2>
                  <p id="modal-peminjaman-desc" class="mt-1 text-sm leading-6 text-[var(--muted-foreground)]">
                    Pengajuan diverifikasi pengelola sebelum buku diambil di balai.
                  </p>
                </div>
                <button
                  type="button"
                  class="inline-flex size-9 shrink-0 items-center justify-center rounded-full text-[var(--muted-foreground)] transition-colors hover:bg-[var(--muted)] hover:text-[var(--foreground)]"
                  data-close
                  aria-label="Tutup"
                >
                  <re-icon icon="x" class="size-5 stroke-2"></re-icon>
                </button>
              </div>

              <div class="mt-5 rounded-xl border border-[var(--border)] bg-[var(--muted)]/40 p-4">
                <p class="text-xs font-medium uppercase tracking-[0.08em] text-[var(--muted-foreground)]">Buku</p>
                <p class="mt-1 font-medium text-[var(--foreground)]"><?= e($buku['judul']) ?></p>
                <p class="mt-0.5 text-sm text-[var(--muted-foreground)]"><?= e($buku['penulis']) ?></p>
              </div>

              <div class="mt-4 rounded-xl border border-[var(--border)] p-4">
                <p class="text-xs font-medium uppercase tracking-[0.08em] text-[var(--muted-foreground)]">Ambil di</p>
                <p class="mt-1 font-medium text-[var(--foreground)]"><?= e((string) $perpus_stok['nama']) ?></p>
                <p class="mt-1 text-sm leading-6 text-[var(--muted-foreground)]"><?= e((string) $perpus_stok['alamat']) ?></p>
                <?php if (trim((string) ($perpus_stok['jam_operasional'] ?? '')) !== ''): ?>
                  <p class="mt-2 text-sm text-[var(--muted-foreground)]">
                    Jam operasional: <span class="text-[var(--foreground)]"><?= e((string) $perpus_stok['jam_operasional']) ?></span>
                  </p>
                <?php endif; ?>
              </div>

              <?php if (is_array($flash_peminjaman) && empty($flash_peminjaman['ok'])): ?>
                <div
                  id="peminjaman-error"
                  class="mt-4 rounded-xl border border-[var(--destructive)]/30 bg-[var(--destructive)]/8 px-4 py-3 text-sm text-[var(--destructive)]"
                  role="alert"
                >
                  <?= e((string) ($flash_peminjaman['pesan'] ?? 'Pengajuan gagal.')) ?>
                </div>
              <?php endif; ?>

              <form method="post" action="detail.php?id=<?= $id ?>" class="mt-5" id="form-peminjaman">
                <input type="hidden" name="aksi" value="ajukan_peminjaman" />
                <input type="hidden" name="buku_id" value="<?= $id ?>" />

                <?php
                $hari_ini = new DateTimeImmutable('today');
                $tgl_default = $hari_ini->modify('+' . (int) $pengaturan_peminjaman['durasi_pinjam_hari'] . ' days');
                $tgl_maks = $hari_ini->modify('+30 days');
                $nilai_rencana = is_array($flash_peminjaman) && empty($flash_peminjaman['ok']) ? (string) ($_POST['rencana_kembali'] ?? '') : '';
                if ($nilai_rencana === '') {
                    $nilai_rencana = $tgl_default->format('Y-m-d');
                }
                ?>

                <label for="rencana-kembali" class="text-sm font-medium text-[var(--foreground)]">
                  Rencana tanggal kembali
                </label>
                <input
                  id="rencana-kembali"
                  name="rencana_kembali"
                  type="date"
                  required
                  min="<?= e($hari_ini->format('Y-m-d')) ?>"
                  max="<?= e($tgl_maks->format('Y-m-d')) ?>"
                  value="<?= e($nilai_rencana) ?>"
                  class="mt-2 w-full rounded-xl border border-[var(--border)] bg-[var(--background)] px-3 py-2.5 text-sm text-[var(--foreground)] outline-none transition-[border-color,box-shadow] focus:border-[var(--ring)] focus:ring-2 focus:ring-[var(--ring)]/20"
                />
                <p id="rencana-durasi" class="mt-1.5 text-xs text-[var(--muted-foreground)]">
                  Durasi pinjam: <?= (int) $pengaturan_peminjaman['durasi_pinjam_hari'] ?> hari (acuan).
                </p>

                <label for="catatan-peminjaman" class="mt-4 block text-sm font-medium text-[var(--foreground)]">
                  Catatan <span class="font-normal text-[var(--muted-foreground)]">(opsional)</span>
                </label>
                <textarea
                  id="catatan-peminjaman"
                  name="catatan"
                  rows="3"
                  maxlength="500"
                  class="mt-2 w-full resize-y rounded-xl border border-[var(--border)] bg-[var(--background)] px-3 py-2.5 text-sm leading-6 text-[var(--foreground)] outline-none transition-[border-color,box-shadow] placeholder:text-[var(--muted-foreground)] focus:border-[var(--ring)] focus:ring-2 focus:ring-[var(--ring)]/20"
                  placeholder="Contoh: saya ambil besok pagi."
                ><?= e(is_array($flash_peminjaman) && empty($flash_peminjaman['ok']) ? (string) ($_POST['catatan'] ?? '') : '') ?></textarea>
                <p class="mt-1.5 text-xs text-[var(--muted-foreground)]">Maksimal 500 karakter.</p>

                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                  <button type="button" class="btn btn-outline" data-close>Batal</button>
                  <button type="submit" class="btn btn-primary" id="btn-kirim-peminjaman">
                    Kirim pengajuan
                  </button>
                </div>
              </form>
            </div>
          </dialog>

        <?php endif; ?>

        <?php if (is_array($flash_peminjaman) && !empty($flash_peminjaman['ok']) && $role_user === 'warga'): ?>
          <!-- FR-08: Modal sukses pengajuan -->
          <dialog
            id="modal-peminjaman-sukses"
            class="m-auto w-[calc(100%-2rem)] max-w-sm border-0 bg-transparent p-0 text-[var(--foreground)] backdrop:bg-[var(--foreground)]/45 backdrop:backdrop-blur-sm motion-safe:animate-[modal-in_200ms_ease-out]"
            aria-labelledby="modal-sukses-title"
            aria-describedby="modal-sukses-text"
          >
            <div class="flex flex-col items-center gap-3 rounded-[calc(var(--radius)+4px)] border border-[var(--border)] bg-[var(--card)] p-6 text-center shadow-lg">
              <span class="mb-1 grid size-14 place-items-center rounded-full bg-[var(--primary)]/12 text-[var(--primary)]" aria-hidden="true">
                <re-icon icon="check-circle" class="size-7 stroke-2"></re-icon>
              </span>
              <h2 id="modal-sukses-title" class="text-lg font-semibold tracking-tight">Pengajuan dikirim</h2>
              <p id="modal-sukses-text" class="text-sm leading-6 text-[var(--muted-foreground)]">
                Menunggu verifikasi pengelola. Tunjukkan kode ini saat mengambil buku.
              </p>
              <div class="w-full rounded-xl border border-[var(--border)] bg-[var(--muted)]/40 px-4 py-3">
                <p class="text-xs font-medium uppercase tracking-[0.08em] text-[var(--muted-foreground)]">Kode pengajuan</p>
                <p class="mt-1 font-mono text-base font-semibold tracking-wide text-[var(--foreground)]">
                  <?= e((string) ($flash_peminjaman['kode'] ?? '')) ?>
                </p>
              </div>
              <button type="button" class="btn btn-primary mt-2 w-full" data-close>Tutup</button>
            </div>
          </dialog>
        <?php endif; ?>
      <?php endif; ?>
    </main>

    <!-- Footer -->
    <?php include __DIR__ . '/../../partials/footer.php'; ?>

    <script src="https://unpkg.com/reicon/cdn/reicon.js"></script>
    <script>
      (() => {
        const form = document.getElementById('form-peminjaman');
        const modal = document.getElementById('modal-peminjaman');
        const modalSukses = document.getElementById('modal-peminjaman-sukses');
        const openBtn = document.querySelector('[data-open-peminjaman]');
        let trigger = openBtn;

        function bindDialog(dialog) {
          if (!dialog) return;
          dialog.querySelectorAll('[data-close]').forEach((btn) => {
            btn.addEventListener('click', () => dialog.close());
          });
          dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
          });
          dialog.addEventListener('close', () => {
            if (trigger && typeof trigger.focus === 'function') {
              trigger.focus({ preventScroll: true });
            }
          });
        }

        bindDialog(modal);
        bindDialog(modalSukses);

        if (openBtn && modal) {
          openBtn.addEventListener('click', () => {
            trigger = openBtn;
            modal.showModal();
          });
        }

        const inputRencana = document.getElementById('rencana-kembali');
        const infoDurasi = document.getElementById('rencana-durasi');
        function updateDurasi() {
          if (!inputRencana || !infoDurasi || !inputRencana.value) return;
          const today = new Date();
          const start = new Date(today.getFullYear(), today.getMonth(), today.getDate());
          const picked = new Date(inputRencana.value + 'T00:00:00');
          const days = Math.round((picked - start) / 86400000);
          infoDurasi.textContent = days >= 0
            ? 'Durasi pinjam: ' + days + ' hari (dari hari ini).'
            : 'Tanggal rencana kembali tidak valid.';
        }
        if (inputRencana) {
          inputRencana.addEventListener('change', updateDurasi);
          updateDurasi();
        }

        if (form) {
          form.addEventListener('submit', () => {
            const btn = document.getElementById('btn-kirim-peminjaman');
            if (btn) {
              btn.disabled = true;
              btn.textContent = 'Mengirim...';
            }
          });
        }

        <?php if (is_array($flash_peminjaman) && !empty($flash_peminjaman['ok'])): ?>
        if (modalSukses) { trigger = openBtn; modalSukses.showModal(); }
        <?php elseif (is_array($flash_peminjaman) && isset($flash_peminjaman['ok'])): ?>
        if (modal) { trigger = openBtn; modal.showModal(); }
        <?php endif; ?>
      })();
    </script>
  </body>
</html>
