<?php
declare(strict_types=1);

/**
 * FR-09: Detail satu transaksi peminjaman milik warga.
 * Guard kepemilikan: id yang bukan milik user login diperlakukan 404.
 */

require_once __DIR__ . '/../../hooks/auth.php';
require_once __DIR__ . '/../../hooks/warga.php';

$akun = require_role(['warga']);
$user_id = (int) $akun['id'];
$peminjaman_id = (int) ($_GET['id'] ?? 0);

// 1. Aksi batal (POST/PRG) sebelum HTML.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['aksi'] ?? '') === 'batalkan') {
    $target = (int) ($_POST['peminjaman_id'] ?? 0);
    $_SESSION['flash_riwayat'] = warga_peminjaman_batalkan($pdo, $user_id, $target);
    header('Location: riwayat-detail.php?id=' . $target);
    exit;
}

$flash = $_SESSION['flash_riwayat'] ?? null;
unset($_SESSION['flash_riwayat']);

// 2. Ambil transaksi milik user; null → 404 seragam.
$trx = warga_peminjaman_detail($pdo, $user_id, $peminjaman_id);
if ($trx === null) {
    http_response_code(404);
}

$info = $trx !== null
    ? (is_array($trx['status_info'] ?? null) ? $trx['status_info'] : warga_status_info((string) $trx['status'], $trx['tanggal_jatuh_tempo'] ?? null))
    : null;

$tone_kelas = [
    'warning' => 'border-amber-200 bg-amber-50 text-amber-700',
    'success' => 'border-emerald-200 bg-emerald-50 text-emerald-700',
    'info'    => 'border-[var(--border)] bg-[var(--secondary)] text-[var(--secondary-foreground)]',
    'danger'  => 'border-[var(--destructive)]/25 bg-[var(--destructive)]/10 text-[var(--destructive)]',
    'neutral' => 'border-[var(--border)] bg-[var(--muted)] text-[var(--muted-foreground)]',
];

$cover_url = static function (?string $cover): string {
    $cover = trim((string) $cover);
    return $cover !== '' ? '../../' . ltrim($cover, '/') : '';
};

// 3. Timeline status: langkah yang sudah dilalui ditandai.
$status = $trx !== null ? (string) $trx['status'] : '';
$timeline = [
    ['kunci' => 'diajukan',     'label' => 'Diajukan',          'tanggal' => $trx['tanggal_pengajuan'] ?? null],
    ['kunci' => 'disetujui',    'label' => 'Disetujui',         'tanggal' => null],
    ['kunci' => 'dipinjam',     'label' => 'Dipinjam',          'tanggal' => $trx['tanggal_pinjam'] ?? null],
    ['kunci' => 'dikembalikan', 'label' => 'Dikembalikan',      'tanggal' => $trx['tanggal_kembali'] ?? null],
];
$urutan = ['diajukan' => 0, 'disetujui' => 1, 'dipinjam' => 2, 'terlambat' => 2, 'dikembalikan' => 3];
$posisi = $urutan[$status] ?? 0;
$status_gagal = in_array($status, ['ditolak', 'dibatalkan'], true);

$bisa_batal = $status === 'diajukan';
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>DesaBaca - Detail Transaksi</title>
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
  <body class="min-h-screen flex flex-col bg-[var(--background)] text-[var(--foreground)]">
    <!-- Navbar (avatar akun berisi menu Riwayat & Keluar) -->
    <?php $nav_active = 'riwayat'; include __DIR__ . '/../../partials/navbar.php'; ?>

    <main class="mx-auto w-full max-w-4xl flex-1 px-4 py-10 sm:px-6 sm:py-14">
      <!-- Breadcrumb -->
      <nav class="mb-6 flex items-center gap-1.5 text-sm text-[var(--muted-foreground)]" aria-label="Breadcrumb">
        <a href="riwayat.php" class="transition-colors hover:text-[var(--foreground)]">Riwayat</a>
        <re-icon icon="angle-right" class="size-4 stroke-2"></re-icon>
        <span class="text-[var(--foreground)]">Detail Transaksi</span>
      </nav>

      <?php if ($trx === null): ?>
        <!-- 404 -->
        <div class="rounded-2xl border border-dashed border-border bg-[var(--card)] px-6 py-16 text-center">
          <re-icon icon="alert-circle" class="mx-auto size-10 stroke-1 text-[var(--muted-foreground)]"></re-icon>
          <h1 class="mt-4 text-2xl font-normal font-serif tracking-tight">Transaksi tidak ditemukan</h1>
          <p class="mt-2 text-sm text-[var(--muted-foreground)]">
            Transaksi ini tidak ada atau bukan milik akunmu.
          </p>
          <a href="riwayat.php" class="btn btn-primary mt-6 inline-flex items-center gap-1.5">
            <re-icon icon="angle-left" class="size-5 stroke-2"></re-icon>
            Kembali ke Riwayat
          </a>
        </div>
      <?php else: ?>
        <?php if (is_array($flash)): ?>
          <div
            role="<?= !empty($flash['ok']) ? 'status' : 'alert' ?>"
            class="mb-6 rounded-xl border px-4 py-3 text-sm <?= !empty($flash['ok']) ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-[var(--destructive)]/30 bg-[var(--destructive)]/8 text-[var(--destructive)]' ?>"
          >
            <?= e((string) ($flash['pesan'] ?? '')) ?>
          </div>
        <?php endif; ?>

        <!-- Ringkasan -->
        <section class="rounded-2xl border border-border bg-[var(--card)] p-5 sm:p-6" aria-labelledby="detail-judul">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
              <p class="font-mono text-xs tracking-wide text-[var(--muted-foreground)]"><?= e((string) $trx['kode_peminjaman']) ?></p>
              <h1 id="detail-judul" class="mt-1 text-2xl font-normal font-serif tracking-tight sm:text-3xl">Detail Transaksi</h1>
            </div>
            <span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium <?= e($tone_kelas[$info['tone']] ?? $tone_kelas['neutral']) ?>">
              <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
              <?= e((string) $info['label']) ?>
            </span>
          </div>

          <dl class="mt-5 grid grid-cols-1 gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
            <div>
              <dt class="text-xs text-[var(--muted-foreground)]">Perpustakaan</dt>
              <dd class="mt-0.5 font-medium"><?= e((string) $trx['perpustakaan']) ?></dd>
              <dd class="text-xs leading-5 text-[var(--muted-foreground)]"><?= e((string) $trx['perpustakaan_alamat']) ?></dd>
            </div>
            <div>
              <dt class="text-xs text-[var(--muted-foreground)]">Diproses oleh</dt>
              <dd class="mt-0.5 font-medium"><?= e((string) ($trx['diproses_oleh'] ?? 'Belum diproses')) ?></dd>
            </div>
            <div>
              <dt class="text-xs text-[var(--muted-foreground)]">Tanggal pengajuan</dt>
              <dd class="mt-0.5 font-medium"><?= e(warga_tanggal($trx['tanggal_pengajuan'] ?? null, true)) ?></dd>
            </div>
            <div>
              <dt class="text-xs text-[var(--muted-foreground)]">Batas ambil</dt>
              <dd class="mt-0.5 font-medium"><?= e(warga_tanggal($trx['batas_ambil'] ?? null)) ?></dd>
            </div>
            <div>
              <dt class="text-xs text-[var(--muted-foreground)]">Tanggal pinjam</dt>
              <dd class="mt-0.5 font-medium"><?= e(warga_tanggal($trx['tanggal_pinjam'] ?? null)) ?></dd>
            </div>
            <div>
              <dt class="text-xs text-[var(--muted-foreground)]">Jatuh tempo</dt>
              <dd class="mt-0.5 font-medium"><?= e(warga_tanggal($trx['tanggal_jatuh_tempo'] ?? null)) ?></dd>
            </div>
          </dl>

          <?php if (trim((string) ($trx['catatan'] ?? '')) !== ''): ?>
            <div class="mt-5 rounded-xl border border-border bg-[var(--muted)]/40 p-4">
              <p class="text-xs text-[var(--muted-foreground)]">Catatan</p>
              <p class="mt-1 text-sm leading-6"><?= nl2br(e((string) $trx['catatan'])) ?></p>
            </div>
          <?php endif; ?>

          <?php if (trim((string) ($trx['alasan_penolakan'] ?? '')) !== ''): ?>
            <div class="mt-4 rounded-xl border border-[var(--destructive)]/30 bg-[var(--destructive)]/8 p-4 text-[var(--destructive)]">
              <p class="text-xs">Alasan penolakan</p>
              <p class="mt-1 text-sm leading-6"><?= e((string) $trx['alasan_penolakan']) ?></p>
            </div>
          <?php endif; ?>

          <?php if ($bisa_batal): ?>
            <form method="post" action="riwayat-detail.php?id=<?= (int) $trx['id'] ?>" class="mt-6" onsubmit="return confirm('Batalkan pengajuan ini? Tindakan tidak bisa diurungkan.')">
              <input type="hidden" name="aksi" value="batalkan" />
              <input type="hidden" name="peminjaman_id" value="<?= (int) $trx['id'] ?>" />
              <button type="submit" class="btn text-sm text-[var(--destructive)] hover:bg-[var(--destructive)]/8">
                <re-icon icon="x" class="size-4 stroke-2"></re-icon>
                Batalkan Pengajuan
              </button>
            </form>
          <?php endif; ?>
        </section>

        <!-- Timeline -->
        <section class="mt-4 rounded-2xl border border-border bg-[var(--card)] p-5 sm:p-6" aria-labelledby="timeline-judul">
          <h2 id="timeline-judul" class="text-sm font-semibold">Perjalanan Transaksi</h2>

          <?php if ($status_gagal): ?>
            <p class="mt-3 inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium <?= e($tone_kelas[$info['tone']] ?? $tone_kelas['neutral']) ?>">
              <?= e((string) $info['label']) ?>
            </p>
          <?php endif; ?>

          <ol class="mt-5 space-y-4">
            <?php foreach ($timeline as $i => $langkah): ?>
              <?php $selesai = !$status_gagal && $i <= $posisi; ?>
              <li class="flex gap-3">
                <span class="mt-0.5 grid size-6 shrink-0 place-items-center rounded-full text-xs font-semibold <?= $selesai ? 'bg-[var(--primary)] text-[var(--primary-foreground)]' : 'border border-border bg-[var(--muted)] text-[var(--muted-foreground)]' ?>" aria-hidden="true">
                  <?php if ($selesai): ?>
                    <re-icon icon="check" class="size-3.5 stroke-2"></re-icon>
                  <?php else: ?>
                    <?= $i + 1 ?>
                  <?php endif; ?>
                </span>
                <div class="min-w-0">
                  <p class="text-sm font-medium <?= $selesai ? 'text-[var(--foreground)]' : 'text-[var(--muted-foreground)]' ?>"><?= e($langkah['label']) ?></p>
                  <p class="text-xs text-[var(--muted-foreground)]"><?= e(warga_tanggal($langkah['tanggal'], $i === 0)) ?></p>
                </div>
              </li>
            <?php endforeach; ?>
          </ol>
        </section>

        <!-- Buku -->
        <section class="mt-4 rounded-2xl border border-border bg-[var(--card)] p-5 sm:p-6" aria-labelledby="buku-judul">
          <h2 id="buku-judul" class="text-sm font-semibold">Buku Dipinjam</h2>
          <ul class="mt-4 divide-y divide-[var(--border)]">
            <?php foreach ($trx['buku'] as $buku): ?>
              <?php $src = $cover_url($buku['cover'] ?? null); ?>
              <li class="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
                <div class="h-16 w-12 shrink-0 overflow-hidden rounded-md bg-[var(--muted)]">
                  <?php if ($src !== ''): ?>
                    <img src="<?= e($src) ?>" alt="Sampul <?= e((string) $buku['judul']) ?>" loading="lazy" class="h-full w-full object-cover" />
                  <?php else: ?>
                    <span class="flex h-full w-full items-center justify-center text-xs font-semibold text-[var(--muted-foreground)]" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string) $buku['judul'], 0, 2))) ?></span>
                  <?php endif; ?>
                </div>
                <div class="min-w-0 flex-1">
                  <p class="truncate text-sm font-medium"><?= e((string) $buku['judul']) ?></p>
                  <p class="truncate text-xs text-[var(--muted-foreground)]"><?= e((string) $buku['penulis']) ?> &middot; <?= (int) $buku['jumlah'] ?> buku</p>
                </div>
                <a href="../public/detail.php?id=<?= (int) $buku['buku_id'] ?>" class="btn btn-outline !min-h-9 !px-3 shrink-0 text-sm">Lihat Buku</a>
              </li>
            <?php endforeach; ?>
          </ul>
        </section>

        <!-- Pengembalian -->
        <?php if ($trx['tanggal_kembali'] !== null): ?>
          <?php
          $kondisi_label = ['baik' => 'Baik', 'rusak_ringan' => 'Rusak ringan', 'rusak_berat' => 'Rusak berat', 'hilang' => 'Hilang'];
          $denda_label = ['tidak_ada' => 'Tidak ada denda', 'belum_dibayar' => 'Belum dibayar', 'lunas' => 'Lunas'];
          ?>
          <section class="mt-4 rounded-2xl border border-border bg-[var(--card)] p-5 sm:p-6" aria-labelledby="kembali-judul">
            <h2 id="kembali-judul" class="text-sm font-semibold">Pengembalian</h2>
            <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
              <div>
                <dt class="text-xs text-[var(--muted-foreground)]">Tanggal kembali</dt>
                <dd class="mt-0.5 font-medium"><?= e(warga_tanggal((string) $trx['tanggal_kembali'])) ?></dd>
              </div>
              <div>
                <dt class="text-xs text-[var(--muted-foreground)]">Kondisi buku</dt>
                <dd class="mt-0.5 font-medium"><?= e($kondisi_label[(string) $trx['kondisi_buku']] ?? (string) $trx['kondisi_buku']) ?></dd>
              </div>
              <div>
                <dt class="text-xs text-[var(--muted-foreground)]">Hari terlambat</dt>
                <dd class="mt-0.5 font-medium"><?= (int) $trx['hari_terlambat'] ?> hari</dd>
              </div>
              <div>
                <dt class="text-xs text-[var(--muted-foreground)]">Denda</dt>
                <dd class="mt-0.5 font-medium">
                  Rp <?= e(number_format((float) $trx['denda'], 0, ',', '.')) ?>
                  <span class="text-xs font-normal text-[var(--muted-foreground)]">(<?= e($denda_label[(string) $trx['status_denda']] ?? (string) $trx['status_denda']) ?>)</span>
                </dd>
              </div>
            </dl>
          </section>
        <?php endif; ?>

        <div class="mt-6">
          <a href="riwayat.php" class="btn btn-outline inline-flex items-center gap-1.5 text-sm">
            <re-icon icon="angle-left" class="size-4 stroke-2"></re-icon>
            Kembali ke Riwayat
          </a>
        </div>
      <?php endif; ?>
    </main>

    <!-- Footer -->
    <?php include __DIR__ . '/../../partials/footer.php'; ?>

    <script src="https://unpkg.com/reicon/cdn/reicon.js"></script>
  </body>
</html>
