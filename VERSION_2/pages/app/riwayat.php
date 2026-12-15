<?php
declare(strict_types=1);

/**
 * FR-09: Riwayat pengajuan peminjaman buku fisik warga.
 * Daftar transaksi milik user yang login dengan tab status gaya marketplace,
 * paginasi, dan pembatalan pengajuan yang belum diverifikasi (POST/PRG).
 */

require_once __DIR__ . '/../../hooks/auth.php';
require_once __DIR__ . '/../../hooks/warga.php';

// Guard sebelum output apa pun.
$akun = require_role(['warga']);
$user_id = (int) $akun['id'];

// 1. Aksi batal (POST/PRG) sebelum HTML.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['aksi'] ?? '') === 'batalkan') {
    $peminjaman_id = (int) ($_POST['peminjaman_id'] ?? 0);
    $_SESSION['flash_riwayat'] = warga_peminjaman_batalkan($pdo, $user_id, $peminjaman_id);

    $kembali = (string) ($_POST['kembali'] ?? 'riwayat');
    if ($kembali === 'detail') {
        header('Location: riwayat-detail.php?id=' . $peminjaman_id);
    } else {
        $status  = warga_riwayat_filter_valid((string) ($_POST['status'] ?? 'semua'));
        $halaman = max(1, (int) ($_POST['halaman'] ?? 1));
        header('Location: riwayat.php?status=' . urlencode($status) . '&halaman=' . $halaman);
    }
    exit;
}

$flash = $_SESSION['flash_riwayat'] ?? null;
unset($_SESSION['flash_riwayat']);

// 2. Filter tab + paginasi.
$per_halaman = 10;
$filter  = warga_riwayat_filter_valid(trim((string) ($_GET['status'] ?? 'semua')));
$halaman = max(1, (int) ($_GET['halaman'] ?? 1));

$counts      = warga_riwayat_counts($pdo, $user_id);
$total       = $counts[$filter] ?? 0;
$total_hal   = max(1, (int) ceil($total / $per_halaman));
$halaman     = min($halaman, $total_hal);
$offset      = ($halaman - 1) * $per_halaman;

$transaksi = warga_riwayat_peminjaman($pdo, $user_id, $filter, $per_halaman, $offset);

// 3. Label tab & tampilan.
$tabs = [
    'semua'     => 'Semua',
    'diajukan'  => 'Menunggu Verifikasi',
    'disetujui' => 'Siap Diambil',
    'dipinjam'  => 'Dipinjam',
    'selesai'   => 'Selesai',
    'gagal'     => 'Gagal',
];

$tone_kelas = [
    'warning' => 'border-amber-200 bg-amber-50 text-amber-700',
    'success' => 'border-emerald-200 bg-emerald-50 text-emerald-700',
    'info'    => 'border-[var(--border)] bg-[var(--secondary)] text-[var(--secondary-foreground)]',
    'danger'  => 'border-[var(--destructive)]/25 bg-[var(--destructive)]/10 text-[var(--destructive)]',
    'neutral' => 'border-[var(--border)] bg-[var(--muted)] text-[var(--muted-foreground)]',
];

$inisial = static fn (string $teks): string => mb_strtoupper(mb_substr(trim($teks), 0, 2));
$cover_url = static function (?string $cover): string {
    $cover = trim((string) $cover);
    return $cover !== '' ? '../../' . ltrim($cover, '/') : '';
};
$riwayat_url = static fn (string $status, int $hal): string => 'riwayat.php?status=' . urlencode($status) . '&halaman=' . $hal;
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>DesaBaca - Riwayat Peminjaman</title>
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
      <div class="max-w-2xl">
        <h1 class="text-3xl font-normal font-serif tracking-tight sm:text-4xl">Riwayat Peminjaman</h1>
        <p class="mt-3 leading-relaxed text-[var(--muted-foreground)]">
          Pantau status pengajuan buku fisikmu, dari verifikasi pengelola sampai pengembalian.
        </p>
      </div>

      <!-- Tab status -->
      <div class="-mx-4 mt-8 overflow-x-auto px-4 sm:mx-0 sm:px-0" role="tablist" aria-label="Filter status peminjaman">
        <div class="flex w-max gap-2 pb-1">
          <?php foreach ($tabs as $kunci => $label): ?>
            <?php $aktif = $kunci === $filter; ?>
            <a
              href="<?= e($riwayat_url($kunci, 1)) ?>"
              role="tab"
              aria-selected="<?= $aktif ? 'true' : 'false' ?>"
              <?= $aktif ? 'aria-current="page"' : '' ?>
              class="inline-flex items-center gap-2 whitespace-nowrap rounded-full border px-4 py-2 text-sm transition-colors <?= $aktif ? 'border-[var(--primary)] bg-[var(--primary)] text-[var(--primary-foreground)]' : 'border-border bg-[var(--card)] text-[var(--muted-foreground)] hover:border-[var(--primary)]/40 hover:text-[var(--foreground)]' ?>"
            >
              <?= e($label) ?>
              <span class="rounded-full px-1.5 text-xs font-medium <?= $aktif ? 'bg-white/20 text-[var(--primary-foreground)]' : 'bg-[var(--muted)] text-[var(--muted-foreground)]' ?>">
                <?= (int) ($counts[$kunci] ?? 0) ?>
              </span>
            </a>
          <?php endforeach; ?>
        </div>
      </div>

      <?php if (is_array($flash)): ?>
        <div
          role="<?= !empty($flash['ok']) ? 'status' : 'alert' ?>"
          class="mt-6 rounded-xl border px-4 py-3 text-sm <?= !empty($flash['ok']) ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-[var(--destructive)]/30 bg-[var(--destructive)]/8 text-[var(--destructive)]' ?>"
        >
          <?= e((string) ($flash['pesan'] ?? '')) ?>
        </div>
      <?php endif; ?>

      <?php if ($transaksi === []): ?>
        <!-- Empty state -->
        <div class="mt-8 rounded-2xl border border-dashed border-border bg-[var(--card)] px-6 py-16 text-center">
          <re-icon icon="book-open" class="mx-auto size-10 stroke-1 text-[var(--muted-foreground)]"></re-icon>
          <p class="mt-4 font-medium text-[var(--foreground)]">
            <?= $filter === 'semua' ? 'Belum ada transaksi peminjaman.' : 'Tidak ada transaksi di tab ini.' ?>
          </p>
          <p class="mt-1 text-sm text-[var(--muted-foreground)]">
            Ajukan peminjaman buku fisik dari halaman detail buku, lalu pantau di sini.
          </p>
          <a href="../public/katalog.php" class="btn btn-primary mt-6 inline-flex items-center gap-1.5">
            Jelajahi Katalog
            <re-icon icon="angle-right" class="size-5 stroke-2"></re-icon>
          </a>
        </div>
      <?php else: ?>
        <!-- Daftar transaksi -->
        <ul class="mt-8 space-y-4">
          <?php foreach ($transaksi as $trx): ?>
            <?php
            $trx_id    = (int) $trx['id'];
            $info      = is_array($trx['status_info'] ?? null) ? $trx['status_info'] : warga_status_info((string) $trx['status'], $trx['tanggal_jatuh_tempo'] ?? null);
            $bisa_batal = (string) $trx['status'] === 'diajukan';

            // Keterangan singkat sesuai status.
            $keterangan = match ((string) $trx['status']) {
                'diajukan'     => 'Menunggu verifikasi pengelola.',
                'disetujui'    => 'Siap diambil' . ($trx['batas_ambil'] ? ' sebelum ' . warga_tanggal((string) $trx['batas_ambil']) : '') . ' di perpustakaan.',
                'dipinjam'     => $trx['tanggal_jatuh_tempo'] ? 'Jatuh tempo ' . warga_tanggal((string) $trx['tanggal_jatuh_tempo']) . '.' : 'Sedang dipinjam.',
                'terlambat'    => 'Melewati jatuh tempo, segera kembalikan.',
                'dikembalikan' => 'Dikembalikan ' . warga_tanggal($trx['tanggal_kembali'] ?? null) . '.',
                'ditolak'      => trim((string) ($trx['alasan_penolakan'] ?? '')) !== '' ? 'Alasan: ' . (string) $trx['alasan_penolakan'] : 'Pengajuan ditolak pengelola.',
                'dibatalkan'   => 'Pengajuan dibatalkan.',
                default        => '',
            };
            ?>
            <li class="overflow-hidden rounded-2xl border border-border bg-[var(--card)]">
              <!-- Kepala transaksi -->
              <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-border px-4 py-3 sm:px-5">
                <div class="min-w-0">
                  <p class="font-mono text-xs font-medium tracking-wide text-[var(--foreground)]"><?= e((string) $trx['kode_peminjaman']) ?></p>
                  <p class="mt-0.5 text-xs text-[var(--muted-foreground)]">
                    Diajukan <?= e(warga_tanggal($trx['tanggal_pengajuan'] ?? null, true)) ?>
                  </p>
                </div>
                <span class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium <?= e($tone_kelas[$info['tone']] ?? $tone_kelas['neutral']) ?>">
                  <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
                  <?= e((string) $info['label']) ?>
                </span>
              </div>

              <!-- Buku -->
              <div class="divide-y divide-[var(--border)]">
                <?php foreach ($trx['buku'] as $buku): ?>
                  <?php $src = $cover_url($buku['cover'] ?? null); ?>
                  <div class="flex items-center gap-3 px-4 py-3 sm:px-5">
                    <div class="h-16 w-12 shrink-0 overflow-hidden rounded-md bg-[var(--muted)]">
                      <?php if ($src !== ''): ?>
                        <img src="<?= e($src) ?>" alt="Sampul <?= e((string) $buku['judul']) ?>" loading="lazy" class="h-full w-full object-cover" />
                      <?php else: ?>
                        <span class="flex h-full w-full items-center justify-center text-xs font-semibold text-[var(--muted-foreground)]" aria-hidden="true"><?= e($inisial((string) $buku['judul'])) ?></span>
                      <?php endif; ?>
                    </div>
                    <div class="min-w-0 flex-1">
                      <p class="truncate text-sm font-medium text-[var(--foreground)]"><?= e((string) $buku['judul']) ?></p>
                      <p class="truncate text-xs text-[var(--muted-foreground)]"><?= e((string) $buku['penulis']) ?></p>
                    </div>
                    <span class="shrink-0 text-xs text-[var(--muted-foreground)]"><?= (int) $buku['jumlah'] ?> buku</span>
                  </div>
                <?php endforeach; ?>
              </div>

              <!-- Kaki transaksi -->
              <div class="flex flex-col gap-3 border-t border-border bg-[var(--muted)]/30 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div class="min-w-0 text-xs text-[var(--muted-foreground)]">
                  <p class="flex items-center gap-1.5">
                    <re-icon icon="map-point" class="size-4 shrink-0 stroke-2"></re-icon>
                    <span class="truncate"><?= e((string) $trx['perpustakaan']) ?></span>
                  </p>
                  <p class="mt-1"><?= e($keterangan) ?></p>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                  <a href="riwayat-detail.php?id=<?= $trx_id ?>" class="btn btn-outline !min-h-9 text-sm">Lihat Detail</a>

                  <?php if ($bisa_batal): ?>
                    <form method="post" action="riwayat.php" onsubmit="return confirm('Batalkan pengajuan ini? Tindakan tidak bisa diurungkan.')">
                      <input type="hidden" name="aksi" value="batalkan" />
                      <input type="hidden" name="peminjaman_id" value="<?= $trx_id ?>" />
                      <input type="hidden" name="kembali" value="riwayat" />
                      <input type="hidden" name="status" value="<?= e($filter) ?>" />
                      <input type="hidden" name="halaman" value="<?= $halaman ?>" />
                      <button type="submit" class="btn !min-h-9 text-sm text-[var(--destructive)] hover:bg-[var(--destructive)]/8">Batalkan</button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>

        <!-- Paginasi -->
        <?php if ($total_hal > 1): ?>
          <nav class="mt-8 flex items-center justify-between gap-3" aria-label="Paginasi riwayat">
            <?php if ($halaman > 1): ?>
              <a href="<?= e($riwayat_url($filter, $halaman - 1)) ?>" class="btn btn-outline inline-flex items-center gap-1.5 text-sm">
                <re-icon icon="angle-left" class="size-4 stroke-2"></re-icon>
                Sebelumnya
              </a>
            <?php else: ?>
              <span></span>
            <?php endif; ?>

            <span class="text-sm text-[var(--muted-foreground)]">Halaman <?= $halaman ?> dari <?= $total_hal ?></span>

            <?php if ($halaman < $total_hal): ?>
              <a href="<?= e($riwayat_url($filter, $halaman + 1)) ?>" class="btn btn-outline inline-flex items-center gap-1.5 text-sm">
                Berikutnya
                <re-icon icon="angle-right" class="size-4 stroke-2"></re-icon>
              </a>
            <?php else: ?>
              <span></span>
            <?php endif; ?>
          </nav>
        <?php endif; ?>
      <?php endif; ?>
    </main>

    <!-- Footer -->
    <?php include __DIR__ . '/../../partials/footer.php'; ?>

    <script src="https://unpkg.com/reicon/cdn/reicon.js"></script>
  </body>
</html>
