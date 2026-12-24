<?php
declare(strict_types=1);

/**
 * FR-06 / FR-07: Endpoint baca dan unduh buku digital.
 *
 * Mode (query `mode`):
 *   baca  -> halaman reader (default)
 *   file  -> stream file inline ke iframe
 *   unduh -> stream attachment + catat audit unduhan
 *
 * Semua mode mensyaratkan login (require_role). File diambil dari
 * STORAGES/ebooks lewat path jail realpath(), bukan dari URL langsung.
 */

require_once __DIR__ . '/../../hooks/auth.php';

// 1. Guard login sebelum ada output apa pun.
$user = require_role();

$id   = (int) ($_GET['id'] ?? 0);
$mode = (string) ($_GET['mode'] ?? 'baca');
if (!in_array($mode, ['baca', 'file', 'unduh'], true)) {
    $mode = 'baca';
}

// 2. Cari buku digital yang tersedia.
$stmt = $pdo->prepare(
    "SELECT bd.id AS digital_id, bd.file_path, bd.format_file, bd.ukuran_file,
            b.id AS buku_id, b.judul, b.penulis
       FROM buku_digital bd
       JOIN buku b ON b.id = bd.buku_id
      WHERE bd.buku_id = :id AND bd.status = 'tersedia'
      LIMIT 1"
);
$stmt->execute(['id' => $id]);
$digital = $stmt->fetch();

/** MIME yang diizinkan berdasarkan ekstensi file. */
$mime_map = [
    'pdf'  => 'application/pdf',
    'epub' => 'application/epub+zip',
    'mobi' => 'application/x-mobipocket-ebook',
];

// 3. Validasi keberadaan baris dan file di dalam folder storages/ebooks.
$root   = realpath(__DIR__ . '/../../storages/ebooks');
$file   = false;
$ext    = '';
$mime   = '';

if ($digital !== false && $root !== false) {
    $kandidat = realpath(__DIR__ . '/../../' . ltrim((string) $digital['file_path'], '/'));

    if ($kandidat !== false && is_file($kandidat) && str_starts_with($kandidat, $root . DIRECTORY_SEPARATOR)) {
        $ext  = strtolower(pathinfo($kandidat, PATHINFO_EXTENSION));
        if (isset($mime_map[$ext])) {
            $file = $kandidat;
            $mime = $mime_map[$ext];
        }
    }
}

/** Respons 404 sederhana; mode stream cukup teks polos. */
$tidak_ditemukan = static function (string $mode): never {
    http_response_code(404);
    if ($mode === 'baca') {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="id"><head><meta charset="UTF-8"><title>DesaBaca - Tidak ditemukan</title></head>'
            . '<body><h1>Buku digital tidak ditemukan</h1><p><a href="katalog.php">Kembali ke katalog</a></p></body></html>';
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Buku digital tidak ditemukan.';
    }
    exit;
};

if ($digital === false || $file === false) {
    $tidak_ditemukan($mode);
}

$digital_id = (int) $digital['digital_id'];
$buku_id    = (int) $digital['buku_id'];
$judul      = (string) $digital['judul'];
$ascii      = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $judul) ?: $judul), '-'));
$nama_file  = ($ascii !== '' ? $ascii : 'buku-' . $buku_id) . '.' . $ext;

// 4. Mode stream: file inline atau unduhan (dengan audit).
if ($mode === 'file' || $mode === 'unduh') {
    if ($mode === 'unduh') {
        // FR-07: catat unduhan dan tambah counter dalam satu transaksi.
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO unduhan_buku (user_id, buku_digital_id, ip_address)
                 VALUES (:user_id, :buku_digital_id, :ip_address)'
            )->execute([
                'user_id'         => (int) $user['id'],
                'buku_digital_id' => $digital_id,
                'ip_address'      => $_SERVER['REMOTE_ADDR'] ?? null,
            ]);
            $pdo->prepare(
                'UPDATE buku_digital SET jumlah_unduhan = jumlah_unduhan + 1 WHERE id = :id'
            )->execute(['id' => $digital_id]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Unduhan gagal diproses.';
            exit;
        }
    }

    $disposition = $mode === 'unduh'
        ? 'attachment; filename="' . $nama_file . '"'
        : 'inline; filename="' . $nama_file . '"';

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string) filesize($file));
    header('Content-Disposition: ' . $disposition);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=0, must-revalidate');

    // Lepas session lock sebelum streaming file.
    session_write_close();
    readfile($file);
    exit;
}

// 5. Mode baca: halaman reader.
$bisa_iframe = $ext === 'pdf';
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>DesaBaca - Baca <?= e($judul) ?></title>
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
    <link rel="stylesheet" href="../../styles/detail.css" />
  </head>
  <body class="bg-background text-foreground">

    <?php $nav_active = 'katalog'; include __DIR__ . '/../../partials/navbar.php'; ?>

    <main class="mx-auto max-w-6xl px-6 pt-6 pb-16">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="detail.php?id=<?= $buku_id ?>" class="btn btn-ghost">
          <re-icon icon="angle-left" class="size-5 stroke-2"></re-icon>
          Kembali ke Detail
        </a>
        <a href="ebook.php?id=<?= $buku_id ?>&amp;mode=unduh" class="btn btn-outline">
          <re-icon icon="download" class="size-5 stroke-2"></re-icon>
          Unduh
        </a>
      </div>

      <div class="mt-6">
        <p class="text-sm font-medium text-[var(--primary)]">Baca Online</p>
        <h1 class="mt-1 text-2xl font-normal font-serif tracking-tight sm:text-3xl">
          <?= e($judul) ?>
        </h1>
        <p class="mt-1 text-sm text-[var(--muted-foreground)]">
          Oleh <?= e($digital['penulis']) ?> &middot; <?= e(strtoupper($ext)) ?>
        </p>
      </div>

      <?php if ($bisa_iframe): ?>
        <!-- FR-06: PDF dirender inline lewat mode file. -->
        <div class="mt-6 overflow-hidden rounded-2xl border border-border bg-[var(--card)]">
          <iframe
            src="ebook.php?id=<?= $buku_id ?>&amp;mode=file"
            title="Pembaca <?= e($judul) ?>"
            class="block h-[80vh] w-full"
          ></iframe>
        </div>
      <?php else: ?>
        <!-- Format EPUB/MOBI belum dapat dirender langsung di browser. -->
        <div class="mt-6 rounded-2xl border border-dashed border-border bg-[var(--card)] px-6 py-16 text-center">
          <re-icon icon="book-open" class="mx-auto size-10 stroke-1 text-[var(--muted-foreground)]"></re-icon>
          <h2 class="mt-4 text-xl font-normal font-serif tracking-tight">
            Format ini belum bisa dibaca langsung di browser
          </h2>
          <p class="mx-auto mt-2 max-w-md text-sm text-[var(--muted-foreground)]">
            Buku ini berformat <?= e(strtoupper($ext)) ?>. Unduh file terlebih dahulu
            lalu buka dengan aplikasi pembaca di perangkatmu.
          </p>
          <a href="ebook.php?id=<?= $buku_id ?>&amp;mode=unduh" class="btn btn-primary mt-6">
            <re-icon icon="download" class="size-5 stroke-2"></re-icon>
            Unduh Buku
          </a>
        </div>
      <?php endif; ?>
    </main>

    <!-- Footer -->
    <?php include __DIR__ . '/../../partials/footer.php'; ?>

    <script src="https://unpkg.com/reicon/cdn/reicon.js"></script>
  </body>
</html>
