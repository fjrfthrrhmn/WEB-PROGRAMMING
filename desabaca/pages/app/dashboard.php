<?php
declare(strict_types=1);

require_once __DIR__ . '/../../hooks/auth.php';

$session_user = require_role(['warga']);

// TODO: Integrasikan dengan connect.php dan query database
// Data sementara (dummy) untuk tampilan Dashboard Anggota sebelum database tersedia.
$user = [
    'id' => 148,
    'name' => 'Aulia Rahma',
    'username' => 'aulia.rahma',
    'email' => 'aulia.rahma@desasukamaju.id',
    'address' => 'Dusun Mekar RT 02 / RW 04, Desa Sukamaju',
    'member_number' => 'PD-2026-0148',
    'membership' => 'Aktif',
    'role' => 'Warga / Anggota',
    'valid_until' => '31 Desember 2026',
    'initials' => 'AR',
    'favorites_count' => 8,
];

// Identitas nyata dari session login (menggantikan placeholder di atas).
$name_parts = preg_split('/\s+/', trim($session_user['nama_lengkap'])) ?: [];
$user['id'] = $session_user['id'];
$user['name'] = $session_user['nama_lengkap'];
$user['email'] = $session_user['email'];
$user['username'] = strstr($session_user['email'], '@', true) ?: 'warga';
$user['member_number'] = 'PD-' . date('Y') . '-' . str_pad((string) $session_user['id'], 4, '0', STR_PAD_LEFT);
$user['initials'] = strtoupper(
    substr($name_parts[0] ?? 'W', 0, 1) . substr($name_parts[1] ?? '', 0, 1)
);

// Aturan batas peminjaman sesuai web-php/cek-kelayakan-peminjaman.php (layak jika jumlah buku < 3)
$borrow_limit = 3;

$active_loans = [
    [
        'loan_code' => 'PJM-2026-081',
        'title' => 'Informatika untuk SMA Kelas XII',
        'author' => 'Pri Ario Damar, Naning Widayati',
        'category' => 'Pendidikan • Teknologi',
        'format' => 'Fisik & Digital',
        'rack' => 'Rak ED-012',
        'borrowed_at' => '01 Desember 2026',
        'due_date' => '12 Desember 2026',
        'due_label' => '3 hari lagi',
        'tone' => 'warning',
        'return_status' => 'dipinjam',
        'book_mark' => 'IT',
        'detail_url' => '#',
    ],
    [
        'loan_code' => 'PJM-2026-084',
        'title' => 'Kewirausahaan Agribisnis & UMKM Desa',
        'author' => 'Dr. Hendra Gunawan, M.Si',
        'category' => 'Bisnis • Pertanian',
        'format' => 'Buku Fisik',
        'rack' => 'Rak BP-004',
        'borrowed_at' => '05 Desember 2026',
        'due_date' => '19 Desember 2026',
        'due_label' => '10 hari lagi',
        'tone' => 'safe',
        'return_status' => 'dipinjam',
        'book_mark' => 'AG',
        'detail_url' => '#',
    ],
];

// Daftar pengajuan peminjaman buku fisik (FR-09 — konsep jembatan transaksi ke Balai Desa)
$loan_requests = [
    [
        'request_code' => 'REQ-2026-109',
        'title' => 'Informatika Lanjutan & Logika Komputasi',
        'author' => 'Pri Ario Damar',
        'submitted_at' => '08 Desember 2026',
        'pickup_note' => 'Siap diambil di Meja Layanan Balai Desa (maks. 11 Des 2026)',
        'status_key' => 'disetujui',
        'status_label' => 'Disetujui · Siap Diambil',
    ],
    [
        'request_code' => 'REQ-2026-112',
        'title' => 'Jejak Langkah & Babad Desa Sukamaju',
        'author' => 'Lembaga Adat Desa Sukamaju',
        'submitted_at' => '09 Desember 2026',
        'pickup_note' => 'Menunggu pengecekan ketersediaan rak oleh pengelola',
        'status_key' => 'menunggu',
        'status_label' => 'Menunggu Verifikasi',
    ],
    [
        'request_code' => 'REQ-2026-095',
        'title' => 'Konservasi Mata Air & Hutan Desa',
        'author' => 'Komunitas Sahabat Bumi',
        'submitted_at' => '18 November 2026',
        'pickup_note' => 'Dikembalikan dan diverifikasi pengelola pada 29 Nov 2026',
        'status_key' => 'selesai',
        'status_label' => 'Dikembalikan',
    ],
    [
        'request_code' => 'REQ-2026-088',
        'title' => 'Cerita Rakyat & Kearifan Pasundan',
        'author' => 'Tim Balai Pustaka Desa',
        'submitted_at' => '10 November 2026',
        'pickup_note' => 'Stok buku fisik sedang habis dipinjam anggota lain',
        'status_key' => 'ditolak',
        'status_label' => 'Ditolak',
    ],
];

// Koleksi buku digital warga (FR-06 Baca Online & FR-07 Unduh Digital)
$digital_books = [
    [
        'title' => 'Informatika untuk SMA Kelas XII',
        'author' => 'Pri Ario Damar, Naning Widayati',
        'category' => 'Pendidikan',
        'format' => 'PDF • 288 hlm',
        'progress' => 65,
        'read_url' => 'https://static-sc.cloudapp.web.id/content/pdf/bukuteks/kurikulum21/Informatika_BS_KLS_XII.pdf',
        'download_name' => 'Informatika_BS_KLS_XII.pdf',
    ],
    [
        'title' => 'Dasar Jaringan Komputer & Internet Warga',
        'author' => 'Pusat Kurikulum & Perbukuan',
        'category' => 'Teknologi',
        'format' => 'PDF • 184 hlm',
        'progress' => 40,
        'read_url' => '#',
        'download_name' => '',
    ],
    [
        'title' => 'Cerdas Finansial Rumah Tangga',
        'author' => 'Wening Sulistyowati',
        'category' => 'Pengembangan Diri',
        'format' => 'E-Book • 142 hlm',
        'progress' => 20,
        'read_url' => '#',
        'download_name' => '',
    ],
];

// Data target membaca (selaras dengan Kalkulator Target Membaca Week 10)
$reading_goal = [
    'book_title' => 'Informatika untuk SMA Kelas XII',
    'total_pages' => 300,
    'duration_days' => 15,
    'daily_minutes' => 30,
    'reading_speed' => 2.0,
    'read_today' => 12,
];

$recommendations = [
    [
        'title' => 'Konservasi Mata Air & Hutan Desa',
        'author' => 'Komunitas Sahabat Bumi',
        'meta' => 'Nonfiksi · Fisik & Digital',
        'stock' => '4 eksemplar',
        'tag' => 'ENV',
    ],
    [
        'title' => 'Informatika Lanjutan & Logika Komputasi',
        'author' => 'Pri Ario Damar',
        'meta' => 'Pendidikan · Buku Fisik',
        'stock' => '2 eksemplar',
        'tag' => 'EDU',
    ],
    [
        'title' => 'Cerdas Finansial Rumah Tangga',
        'author' => 'Wening Sulistyowati',
        'meta' => 'Pengembangan Diri · Digital',
        'stock' => 'Akses Bebas',
        'tag' => 'FIN',
    ],
];

$activities = [
    [
        'text' => 'Melanjutkan bacaan harian',
        'detail' => '12 dari 20 halaman pada Informatika untuk SMA Kelas XII',
        'time' => 'Hari ini, 08:40',
    ],
    [
        'text' => 'Pengajuan peminjaman disetujui',
        'detail' => 'Informatika Lanjutan & Logika Komputasi siap diambil di Balai Desa',
        'time' => '8 Des 2026',
    ],
    [
        'text' => 'Mengajukan peminjaman buku fisik',
        'detail' => 'Jejak Langkah & Babad Desa Sukamaju (REQ-2026-112)',
        'time' => '9 Des 2026',
    ],
    [
        'text' => 'Mengunduh buku digital',
        'detail' => 'Dasar Jaringan Komputer & Internet Warga (PDF)',
        'time' => '6 Des 2026',
    ],
];

// Penanganan aksi interaktif PHP native (simulasi sementara sebelum database)
$flash_message = null;
$flash_type = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));

    // Kalkulator Target Membaca ringkas (Week 10)
    if ($action === 'hitung_target') {
        $total_pages = (int) ($_POST['total_halaman'] ?? 0);
        $duration_days = (int) ($_POST['waktu_tersedia'] ?? 0);
        $daily_minutes = (int) ($_POST['menit_membaca'] ?? 0);
        $reading_speed = (float) ($_POST['kecepatan_membaca'] ?? 0);

        if ($total_pages <= 0 || $duration_days <= 0 || $daily_minutes <= 0 || $reading_speed <= 0) {
            $flash_type = 'error';
            $flash_message = 'Semua nilai kalkulator target membaca harus lebih dari 0.';
        } else {
            $reading_goal['total_pages'] = $total_pages;
            $reading_goal['duration_days'] = $duration_days;
            $reading_goal['daily_minutes'] = $daily_minutes;
            $reading_goal['reading_speed'] = $reading_speed;
            $flash_message = 'Target membaca berhasil dihitung ulang berdasarkan jadwal terbaru Anda.';
        }
    }
}

// Filter status pengajuan peminjaman (GET)
$allowed_filters = ['semua', 'menunggu', 'disetujui', 'selesai', 'ditolak'];
$selected_status = strtolower(trim((string) ($_GET['status'] ?? 'semua')));
if (!in_array($selected_status, $allowed_filters, true)) {
    $selected_status = 'semua';
}

$filtered_requests = array_values(array_filter(
    $loan_requests,
    static function (array $item) use ($selected_status): bool {
        return $selected_status === 'semua' || $item['status_key'] === $selected_status;
    }
));

// Perhitungan metrik ringkasan dashboard
$active_loan_count = count($active_loans);
$remaining_quota = max(0, $borrow_limit - $active_loan_count);
$is_eligible = ($user['membership'] === 'Aktif') && ($active_loan_count < $borrow_limit);
$quota_percent = min(100, (int) round(($active_loan_count / $borrow_limit) * 100));

$active_request_count = count(array_filter(
    $loan_requests,
    static fn(array $req): bool => in_array($req['status_key'], ['menunggu', 'disetujui'], true)
));
$ready_pickup_count = count(array_filter(
    $loan_requests,
    static fn(array $req): bool => $req['status_key'] === 'disetujui'
));

// Kalkulasi target membaca (rumus identik dengan kalkulator Week 10)
$daily_target_pages = (int) ceil($reading_goal['total_pages'] / $reading_goal['duration_days']);
$estimated_daily_minutes = (int) ceil($daily_target_pages / $reading_goal['reading_speed']);
$total_estimated_minutes = (int) ceil($reading_goal['total_pages'] / $reading_goal['reading_speed']);
$goal_achievable = $estimated_daily_minutes <= $reading_goal['daily_minutes'];
$goal_progress = min(100, (int) round(($reading_goal['read_today'] / max(1, $daily_target_pages)) * 100));

function requestStatusBadgeClass(string $status_key): string
{
    switch ($status_key) {
        case 'disetujui':
            return 'badge-available';
        case 'menunggu':
            return 'badge-limited';
        case 'ditolak':
            return 'badge-out';
        default:
            return 'badge-neutral';
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta
        name="description"
        content="Dashboard Anggota Perpustakaan Desa Sukamaju (DesaBaca) — pantau peminjaman buku fisik, status pengajuan, koleksi digital, dan target membaca harian."
    />
    <title>Dashboard Anggota | Perpustakaan Desa Sukamaju</title>

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
        href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&display=swap"
        rel="stylesheet"
    />
    <link rel="stylesheet" href="../../styles/global.css" />
    <script src="https://cdn.tailwindcss.com"></script>

    <style>
        :root {
            --blue: #315f8c;
            --blue-hover: #264e75;
            --navy: #20344d;
            --navy-dark: #152438;
            --ink: #1f2937;
            --ink-light: #4b5563;
            --muted: #6b7280;
            --paper: #f8fafc;
            --surface: #ffffff;
            --line: #e2e8f0;
            --line-subtle: #f1f5f9;
            --status-available-bg: #ecfdf5;
            --status-available-text: #065f46;
            --status-available-dot: #10b981;
            --status-limited-bg: #fffbeb;
            --status-limited-text: #92400e;
            --status-limited-dot: #f59e0b;
            --status-out-bg: #fef2f2;
            --status-out-text: #991b1b;
            --status-out-dot: #ef4444;
        }

        body {
            background-color: var(--paper);
            color: var(--ink);
            font-family: "Geist", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        .dash-shell {
            width: min(1180px, calc(100% - 32px));
            margin: 0 auto;
        }

        .dash-hero {
            position: relative;
            overflow: hidden;
            background: linear-gradient(118deg, #20344d 0%, #2b527a 58%, #315f8c 100%);
        }

        .dash-hero::after {
            content: "";
            position: absolute;
            top: -105px;
            right: -52px;
            width: 280px;
            height: 280px;
            border-radius: 9999px;
            border: 34px solid rgba(191, 219, 254, 0.14);
            pointer-events: none;
        }

        .dash-card {
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 12px;
            box-shadow: 0 4px 18px -4px rgba(32, 52, 77, 0.06);
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 9999px;
            font-size: 11px;
            font-weight: 600;
            line-height: 1.2;
            white-space: nowrap;
        }

        .status-dot {
            width: 6px;
            height: 6px;
            border-radius: 9999px;
            flex-shrink: 0;
        }

        .badge-available {
            background: var(--status-available-bg);
            color: var(--status-available-text);
        }

        .badge-available .status-dot {
            background: var(--status-available-dot);
        }

        .badge-limited {
            background: var(--status-limited-bg);
            color: var(--status-limited-text);
        }

        .badge-limited .status-dot {
            background: var(--status-limited-dot);
        }

        .badge-out {
            background: var(--status-out-bg);
            color: var(--status-out-text);
        }

        .badge-out .status-dot {
            background: var(--status-out-dot);
        }

        .badge-neutral {
            background: #f1f5f9;
            color: #334155;
        }

        .badge-neutral .status-dot {
            background: #64748b;
        }

        .badge-digital {
            background: #e0f2fe;
            color: #0369a1;
        }

        .badge-physical {
            background: #ede9fe;
            color: #6d28d9;
        }

        .badge-both {
            background: #e0f7fa;
            color: #00695c;
        }

        .book-monogram {
            width: 48px;
            height: 62px;
            border-radius: 8px;
            display: grid;
            place-items: center;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.04em;
            color: #ffffff;
            background: linear-gradient(145deg, #20344d, #315f8c);
            flex-shrink: 0;
        }

        .progress-track {
            width: 100%;
            height: 8px;
            border-radius: 9999px;
            background: #e2e8f0;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            border-radius: 9999px;
            background: linear-gradient(90deg, #315f8c, #2563eb);
        }

        @media (min-width: 640px) {
            .dash-shell {
                width: min(1180px, calc(100% - 48px));
            }
        }
    </style>
</head>
<body class="min-h-screen flex flex-col">
    <!-- Topbar (konsisten dengan halaman beranda, katalog, dan detail) -->
    <div class="bg-[#20344d] text-[#eff6ff] text-[11px]">
        <div class="dash-shell flex min-h-[38px] items-center justify-between gap-4 py-1.5">
            <p class="my-0 flex items-center gap-[6px]">
                🚚 Layanan peminjaman buku perpustakaan untuk seluruh warga desa
            </p>
            <div class="hidden gap-6 md:flex">
                <span>✦ Ruang baca, digital &amp; buku fisik</span>
                <span>☎ (022) 123-4567</span>
            </div>
        </div>
    </div>

    <!-- Header Navigation -->
    <header class="sticky top-0 z-40 border-b border-[#e2e8f0] bg-white">
        <div class="dash-shell relative flex min-h-20 items-center justify-between gap-5">
            <a class="flex min-w-max items-center gap-2.5 text-base font-bold tracking-wide text-[#1f2937] no-underline" data-coming-soon="Belum Tersedia" href="../pages/beranda.html">
                <span class="grid h-9 w-8 place-items-center bg-[#315f8c] text-base text-white [clip-path:polygon(50%_0,100%_19%,100%_81%,50%_100%,0_81%,0_19%)]">♧</span>
                <span>
                    PERPUSTAKAAN
                    <small class="-mt-1.5 block text-[8px] font-semibold tracking-widest text-[#6b7280]">DESA SUKAMAJU</small>
                </span>
            </a>

            <nav aria-label="Navigasi utama" class="hidden h-20 items-center gap-4 overflow-x-auto whitespace-nowrap text-xs font-semibold tracking-tight text-[#4b5563] lg:flex lg:gap-6">
                <a class="flex h-full shrink-0 items-center text-[#4b5563] transition-colors hover:text-[#315f8c]" data-coming-soon="Belum Tersedia" href="../pages/beranda.html">BERANDA</a>
                <a class="flex h-full shrink-0 items-center text-[#4b5563] transition-colors hover:text-[#315f8c]" data-coming-soon="Belum Tersedia" href="../pages/produk.html">KATALOG BUKU</a>
                <a class="flex h-full shrink-0 items-center text-[#4b5563] transition-colors hover:text-[#315f8c]" data-coming-soon="Belum Tersedia" href="../pages/form_peminjaman.html">PINJAM BUKU</a>
                <a class="relative flex h-full shrink-0 items-center text-[#315f8c] after:absolute after:bottom-0 after:left-0 after:right-0 after:h-[3px] after:rounded-t-[3px] after:bg-[#315f8c]" href="dashboard.php" aria-current="page">DASHBOARD</a>
            </nav>

            <!-- User Profile & Logout (Desktop) -->
            <div class="hidden items-center gap-3 lg:flex">
                <div class="flex items-center gap-2.5 rounded-full border border-[#e2e8f0] bg-[#f8fafc] py-1 pl-1.5 pr-3">
                    <span class="grid h-7 w-7 place-items-center rounded-full bg-[#dbeafe] text-[11px] font-bold text-[#20344d]">
                        <?= e($user['initials']) ?>
                    </span>
                    <div class="leading-tight">
                        <p class="text-xs font-semibold text-[#1f2937]"><?= e($user['name']) ?></p>
                        <p class="text-[10px] text-[#6b7280]"><?= e($user['member_number']) ?></p>
                    </div>
                </div>
                <a
                    href="../auth/logout.php"
                    class="rounded-md border border-[#e2e8f0] px-3 py-1.5 text-xs font-semibold text-[#4b5563] transition-colors hover:border-[#ef4444] hover:bg-[#fef2f2] hover:text-[#991b1b]"
                    title="Keluar dari akun"
                >
                    Keluar
                </a>
            </div>

            <!-- Mobile Navigation -->
            <details class="relative shrink-0 lg:hidden">
                <summary aria-label="Buka menu navigasi" class="cursor-pointer list-none rounded-md border border-[#dbe3f0] bg-white px-3 py-2 text-sm font-semibold text-[#315f8c] focus:outline-none focus:ring-2 focus:ring-[#315f8c]">
                    <span aria-hidden="true">☰</span><span class="ml-2">Menu</span>
                </summary>
                <nav aria-label="Navigasi utama seluler" class="absolute right-0 top-full z-50 mt-2 flex w-56 flex-col rounded-lg border border-[#e2e8f0] bg-white p-2 text-xs font-semibold tracking-tight text-[#4b5563] shadow-lg">
                    <div class="mb-2 border-b border-[#f1f5f9] px-3 py-2">
                        <p class="text-xs font-bold text-[#20344d]"><?= e($user['name']) ?></p>
                        <p class="text-[10px] font-normal text-[#6b7280]"><?= e($user['member_number']) ?> · <?= e($user['membership']) ?></p>
                    </div>
                    <a class="block rounded px-3 py-2.5 transition-colors hover:bg-[#f1f5f9] hover:text-[#315f8c]" data-coming-soon="Belum Tersedia" href="../pages/beranda.html">BERANDA</a>
                    <a class="block rounded px-3 py-2.5 transition-colors hover:bg-[#f1f5f9] hover:text-[#315f8c]" data-coming-soon="Belum Tersedia" href="../pages/produk.html">KATALOG BUKU</a>
                    <a class="block rounded px-3 py-2.5 transition-colors hover:bg-[#f1f5f9] hover:text-[#315f8c]" data-coming-soon="Belum Tersedia" href="../pages/form_peminjaman.html">PINJAM BUKU</a>
                    <a class="block rounded bg-[#eff6ff] px-3 py-2.5 text-[#315f8c]" href="dashboard.php" aria-current="page">DASHBOARD</a>
                    <a class="mt-1 block rounded border-t border-[#f1f5f9] px-3 py-2.5 text-[#991b1b] hover:bg-[#fef2f2]" href="../auth/logout.php">KELUAR</a>
                </nav>
            </details>
        </div>
    </header>

    <!-- Main Content -->
    <main class="dash-shell flex-1 py-7 pb-14">
        <!-- Breadcrumb -->
        <nav aria-label="Breadcrumb" class="mb-5 flex items-center gap-2 text-xs text-[#6b7280]">
            <a class="hover:text-[#315f8c] hover:underline" data-coming-soon="Belum Tersedia" href="../pages/beranda.html">Beranda</a>
            <span>/</span>
            <span class="font-semibold text-[#1f2937]">Dashboard Anggota</span>
        </nav>

        <!-- Flash Notification -->
        <?php if ($flash_message !== null): ?>
            <div
                role="status"
                class="mb-6 flex items-start justify-between gap-4 rounded-xl border px-4 py-3.5 text-sm <?= $flash_type === 'error' ? 'border-[#fecaca] bg-[#fef2f2] text-[#991b1b]' : 'border-[#a7f3d0] bg-[#ecfdf5] text-[#065f46]' ?>"
            >
                <p class="leading-relaxed">
                    <strong><?= $flash_type === 'error' ? 'Perhatian:' : 'Berhasil:' ?></strong>
                    <?= e($flash_message) ?>
                </p>
                <a href="dashboard.php" class="shrink-0 text-xs font-semibold underline opacity-80 hover:opacity-100">Tutup</a>
            </div>
        <?php endif; ?>

        <!-- Hero Welcome & Digital Member Card -->
        <section class="dash-hero mb-7 rounded-2xl p-6 text-white sm:p-8">
            <div class="relative z-10 flex flex-col justify-between gap-6 lg:flex-row lg:items-center">
                <div class="max-w-2xl">
                    <p class="mb-2 text-[11px] font-bold uppercase tracking-[0.14em] text-[#bfdbfe]">
                        DASHBOARD WARGA · DESABACA
                    </p>
                    <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">
                        Selamat datang kembali, <?= e($user['name']) ?>
                    </h1>
                    <p class="mt-2 text-sm leading-relaxed text-[#dbeafe]">
                        Pantau peminjaman buku fisik di Balai Desa Sukamaju, cek status pengajuan terbaru,
                        akses koleksi digital langsung, dan kelola target membaca harian Anda.
                    </p>
                    <div class="mt-5 flex flex-wrap gap-3">
                        <a
                            data-coming-soon="Belum Tersedia" href="../pages/produk.html"
                            class="inline-flex items-center gap-2 rounded-lg bg-white px-4 py-2.5 text-xs font-bold text-[#20344d] shadow-sm transition hover:bg-[#eff6ff]"
                        >
                            Jelajahi Katalog Buku <span>→</span>
                        </a>
                        <a
                            data-coming-soon="Belum Tersedia" href="../pages/form_peminjaman.html"
                            class="inline-flex items-center gap-2 rounded-lg border border-white/30 bg-white/10 px-4 py-2.5 text-xs font-semibold text-white transition hover:bg-white/20"
                        >
                            Cek Kelayakan &amp; Pinjam Buku
                        </a>
                    </div>
                </div>

                <!-- Member Card -->
                <aside class="w-full shrink-0 rounded-xl border border-white/20 bg-white/10 p-5 backdrop-blur-sm lg:w-72">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] font-bold uppercase tracking-[0.1em] text-[#bfdbfe]">Kartu Anggota Digital</span>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-400/20 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-100">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-300"></span>
                            <?= e($user['membership']) ?>
                        </span>
                    </div>
                    <p class="mt-3 text-lg font-bold tracking-wider text-white"><?= e($user['member_number']) ?></p>
                    <p class="mt-1 text-xs text-[#dbeafe]"><?= e($user['address']) ?></p>
                    <div class="mt-4 flex items-center justify-between border-t border-white/15 pt-3 text-[11px] text-[#bfdbfe]">
                        <span>Berlaku s.d. <?= e($user['valid_until']) ?></span>
                        <span class="font-semibold text-white">Kuota: <?= e($active_loan_count) ?>/<?= e($borrow_limit) ?></span>
                    </div>
                </aside>
            </div>
        </section>

        <!-- Summary KPI Cards -->
        <section aria-label="Ringkasan aktivitas anggota" class="mb-7 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <article class="dash-card p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wide text-[#6b7280]">Sedang Dipinjam</span>
                    <span class="grid h-8 w-8 place-items-center rounded-lg bg-[#eff6ff] text-sm text-[#315f8c]">📚</span>
                </div>
                <div class="mt-3 flex items-baseline gap-2">
                    <p class="text-2xl font-bold text-[#20344d]"><?= e($active_loan_count) ?></p>
                    <span class="text-xs text-[#6b7280]">dari maks. <?= e($borrow_limit) ?> buku</span>
                </div>
                <div class="mt-3">
                    <div class="progress-track">
                        <div class="progress-fill" style="width: <?= e($quota_percent) ?>%"></div>
                    </div>
                    <p class="mt-1.5 text-[11px] text-[#4b5563]">
                        <?= $remaining_quota > 0 ? 'Tersisa ' . e($remaining_quota) . ' kuota pinjaman aktif' : 'Kuota peminjaman penuh' ?>
                    </p>
                </div>
            </article>

            <article class="dash-card p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wide text-[#6b7280]">Pengajuan Aktif</span>
                    <span class="grid h-8 w-8 place-items-center rounded-lg bg-[#fffbeb] text-sm text-[#92400e]">📝</span>
                </div>
                <div class="mt-3 flex items-baseline gap-2">
                    <p class="text-2xl font-bold text-[#20344d]"><?= e($active_request_count) ?></p>
                    <span class="text-xs text-[#6b7280]">permohonan fisik</span>
                </div>
                <p class="mt-3 text-xs text-[#065f46]">
                    <strong><?= e($ready_pickup_count) ?> buku siap diambil</strong> di Balai Desa Sukamaju.
                </p>
            </article>

            <article class="dash-card p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wide text-[#6b7280]">Koleksi Digital</span>
                    <span class="grid h-8 w-8 place-items-center rounded-lg bg-[#e0f2fe] text-sm text-[#0369a1]">📱</span>
                </div>
                <div class="mt-3 flex items-baseline gap-2">
                    <p class="text-2xl font-bold text-[#20344d]"><?= e(count($digital_books)) ?></p>
                    <span class="text-xs text-[#6b7280]">e-book tersimpan</span>
                </div>
                <p class="mt-3 text-xs text-[#4b5563]">
                    Baca online atau unduh PDF gratis tanpa antrean.
                </p>
            </article>

            <article class="dash-card p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wide text-[#6b7280]">Target Hari Ini</span>
                    <span class="grid h-8 w-8 place-items-center rounded-lg bg-[#ecfdf5] text-sm text-[#065f46]">🎯</span>
                </div>
                <div class="mt-3 flex items-baseline gap-2">
                    <p class="text-2xl font-bold text-[#20344d]"><?= e($reading_goal['read_today']) ?>/<?= e($daily_target_pages) ?></p>
                    <span class="text-xs text-[#6b7280]">halaman</span>
                </div>
                <div class="mt-3">
                    <div class="progress-track">
                        <div class="progress-fill" style="width: <?= e($goal_progress) ?>%"></div>
                    </div>
                    <p class="mt-1.5 text-[11px] text-[#4b5563]">Tercapai <?= e($goal_progress) ?>% dari target harian</p>
                </div>
            </article>
        </section>

        <!-- Two-Column Workspace -->
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-[1.65fr_1fr] lg:items-start">
            <!-- Left Main Column -->
            <div class="space-y-6">
                <!-- Active Physical Loans (Demo statis: Mengajukan Pengembalian) -->
                <section aria-labelledby="heading-pinjaman-aktif" class="dash-card p-5 sm:p-6">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-[#f1f5f9] pb-4">
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-[0.1em] text-[#315f8c]">PEMINJAMAN BERJALAN</p>
                            <h2 id="heading-pinjaman-aktif" class="text-lg font-bold text-[#20344d]">Buku Fisik yang Sedang Dipinjam</h2>
                        </div>
                        <a data-coming-soon="Belum Tersedia" href="../pages/produk.html" class="text-xs font-semibold text-[#315f8c] hover:underline">
                            Tambah Pinjaman →
                        </a>
                    </div>

                    <?php if (empty($active_loans)): ?>
                        <div class="rounded-xl border border-dashed border-[#cbd5e1] bg-[#f8fafc] p-8 text-center">
                            <p class="text-sm font-semibold text-[#20344d]">Belum ada buku yang sedang dipinjam</p>
                            <p class="mt-1 text-xs text-[#6b7280]">Jelajahi katalog untuk meminjam buku fisik atau membaca buku digital.</p>
                        </div>
                    <?php else: ?>
                        <div class="space-y-4">
                            <?php foreach ($active_loans as $loan): ?>
                                <article class="flex flex-col justify-between gap-4 rounded-xl border border-[#e2e8f0] bg-[#fcfdff] p-4 transition hover:border-[#cbd5e1] sm:flex-row sm:items-center">
                                    <div class="flex items-start gap-3.5">
                                        <div class="book-monogram" aria-hidden="true"><?= e($loan['book_mark']) ?></div>
                                        <div class="min-w-0">
                                            <div class="mb-1 flex flex-wrap items-center gap-2">
                                                <span class="rounded px-2 py-0.5 text-[10px] font-bold uppercase <?= $loan['format'] === 'Fisik & Digital' ? 'badge-both' : 'badge-physical' ?>">
                                                    <?= e($loan['format']) ?>
                                                </span>
                                                <span class="text-[11px] text-[#6b7280]"><?= e($loan['loan_code']) ?> · <?= e($loan['rack']) ?></span>
                                            </div>
                                            <h3 class="text-sm font-bold text-[#20344d]">
                                                <a class="hover:text-[#315f8c] hover:underline" data-coming-soon="Belum Tersedia" href="<?= e($loan['detail_url']) ?>">
                                                    <?= e($loan['title']) ?>
                                                </a>
                                            </h3>
                                            <p class="text-xs text-[#6b7280]"><?= e($loan['author']) ?></p>
                                            <div class="mt-2 flex flex-wrap items-center gap-2 text-[11px]">
                                                <span class="text-[#4b5563]">Jatuh tempo: <strong><?= e($loan['due_date']) ?></strong></span>
                                                <span class="status-badge <?= $loan['tone'] === 'warning' ? 'badge-limited' : 'badge-available' ?>">
                                                    <span class="status-dot"></span>
                                                    <?= e($loan['due_label']) ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex shrink-0 flex-wrap items-center gap-2 sm:flex-col sm:items-end">
                                        <?php if ($loan['return_status'] === 'diajukan'): ?>
                                            <span class="status-badge badge-limited">
                                                <span class="status-dot"></span>
                                                Pengembalian Diajukan
                                            </span>
                                            <span class="text-[11px] text-[#6b7280]">Serahkan di Balai Desa</span>
                                        <?php else: ?>
                                            <form method="POST" action="dashboard.php" data-coming-soon="Belum Tersedia">
                                                <input type="hidden" name="action" value="ajukan_pengembalian" />
                                                <input type="hidden" name="loan_code" value="<?= e($loan['loan_code']) ?>" />
                                                <button
                                                    type="submit"
                                                    class="inline-flex items-center justify-center rounded-lg bg-[#315f8c] px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-[#264e75]"
                                                >
                                                    Ajukan Pengembalian
                                                </button>
                                            </form>
                                            <a data-coming-soon="Belum Tersedia" href="<?= e($loan['detail_url']) ?>" class="text-[11px] font-semibold text-[#315f8c] hover:underline">
                                                Lihat Detail Buku
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- Loan Requests History & Status (FR-09: Melihat Daftar Pengajuan Peminjaman Saya) -->
                <section aria-labelledby="heading-pengajuan-saya" class="dash-card p-5 sm:p-6">
                    <div class="mb-4 flex flex-col justify-between gap-3 border-b border-[#f1f5f9] pb-4 sm:flex-row sm:items-end">
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-[0.1em] text-[#315f8c]">JEMBATAN TRANSAKSI BALAI DESA</p>
                            <h2 id="heading-pengajuan-saya" class="text-lg font-bold text-[#20344d]">Daftar Pengajuan Peminjaman Saya</h2>
                        </div>
                        <div class="flex flex-wrap gap-1.5" role="tablist" aria-label="Filter status pengajuan">
                            <?php
                            $filter_labels = [
                                'semua' => 'Semua',
                                'disetujui' => 'Siap Diambil',
                                'menunggu' => 'Menunggu',
                                'selesai' => 'Selesai',
                                'ditolak' => 'Ditolak',
                            ];
                            foreach ($filter_labels as $key => $label):
                                $is_active = $selected_status === $key;
                            ?>
                                <a
                                    href="dashboard.php?status=<?= e($key) ?>#heading-pengajuan-saya"
                                    class="rounded-md px-2.5 py-1.5 text-[11px] font-semibold transition <?= $is_active ? 'bg-[#315f8c] text-white' : 'bg-[#f1f5f9] text-[#4b5563] hover:bg-[#e2e8f0]' ?>"
                                >
                                    <?= e($label) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <?php if (empty($filtered_requests)): ?>
                        <div class="rounded-xl border border-dashed border-[#cbd5e1] bg-[#f8fafc] p-6 text-center text-xs text-[#6b7280]">
                            Tidak ada pengajuan peminjaman pada kategori status ini.
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[560px] border-collapse text-left text-xs">
                                <thead>
                                    <tr class="border-b border-[#e2e8f0] text-[11px] uppercase tracking-wide text-[#6b7280]">
                                        <th class="pb-3 pr-3 font-semibold">Buku &amp; Kode</th>
                                        <th class="pb-3 pr-3 font-semibold">Tanggal</th>
                                        <th class="pb-3 pr-3 font-semibold">Status</th>
                                        <th class="pb-3 font-semibold">Catatan Balai Desa</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[#f1f5f9]">
                                    <?php foreach ($filtered_requests as $req): ?>
                                        <tr class="hover:bg-[#f8fafc]">
                                            <td class="py-3.5 pr-3 align-top">
                                                <p class="font-bold text-[#20344d]"><?= e($req['title']) ?></p>
                                                <p class="mt-0.5 text-[11px] text-[#6b7280]"><?= e($req['request_code']) ?> · <?= e($req['author']) ?></p>
                                            </td>
                                            <td class="py-3.5 pr-3 align-top whitespace-nowrap text-[#4b5563]">
                                                <?= e($req['submitted_at']) ?>
                                            </td>
                                            <td class="py-3.5 pr-3 align-top">
                                                <span class="status-badge <?= e(requestStatusBadgeClass($req['status_key'])) ?>">
                                                    <span class="status-dot"></span>
                                                    <?= e($req['status_label']) ?>
                                                </span>
                                            </td>
                                            <td class="py-3.5 align-top leading-relaxed text-[#4b5563]">
                                                <?= e($req['pickup_note']) ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- Digital Library Access (FR-06 Baca Online & FR-07 Unduh Digital) -->
                <section aria-labelledby="heading-koleksi-digital" class="dash-card p-5 sm:p-6">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-[#f1f5f9] pb-4">
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-[0.1em] text-[#315f8c]">AKSES DIGITAL LANGSUNG</p>
                            <h2 id="heading-koleksi-digital" class="text-lg font-bold text-[#20344d]">Rak Buku Digital Saya</h2>
                        </div>
                        <a data-coming-soon="Belum Tersedia" href="../pages/produk.html" class="text-xs font-semibold text-[#315f8c] hover:underline">
                            Cari E-Book Lain →
                        </a>
                    </div>

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                        <?php foreach ($digital_books as $book): ?>
                            <article class="flex flex-col justify-between rounded-xl border border-[#e2e8f0] bg-[#fcfdff] p-4">
                                <div>
                                    <span class="inline-block rounded px-2 py-0.5 text-[10px] font-bold uppercase badge-digital">
                                        <?= e($book['format']) ?>
                                    </span>
                                    <h3 class="mt-2.5 text-sm font-bold leading-snug text-[#20344d]">
                                        <?= e($book['title']) ?>
                                    </h3>
                                    <p class="mt-1 text-[11px] text-[#6b7280]"><?= e($book['author']) ?></p>

                                    <div class="mt-3">
                                        <div class="mb-1 flex items-center justify-between text-[11px] text-[#4b5563]">
                                            <span>Progres baca</span>
                                            <strong><?= e($book['progress']) ?>%</strong>
                                        </div>
                                        <div class="progress-track">
                                            <div class="progress-fill" style="width: <?= e($book['progress']) ?>%"></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-4 flex items-center gap-2 border-t border-[#f1f5f9] pt-3">
                                    <a
                                        data-coming-soon="Belum Tersedia" href="<?= e($book['read_url']) ?>"
                                        <?= strpos($book['read_url'], 'http') === 0 ? 'target="_blank" rel="noopener"' : '' ?>
                                        class="flex-1 rounded-md bg-[#315f8c] px-2.5 py-2 text-center text-[11px] font-semibold text-white transition hover:bg-[#264e75]"
                                    >
                                        Baca Online
                                    </a>
                                    <?php if ($book['download_name'] !== ''): ?>
                                        <a
                                            data-coming-soon="Belum Tersedia" href="<?= e($book['read_url']) ?>"
                                            download="<?= e($book['download_name']) ?>"
                                            class="rounded-md border border-[#cbd5e1] bg-white px-2.5 py-2 text-[11px] font-semibold text-[#20344d] transition hover:border-[#315f8c] hover:text-[#315f8c]"
                                            title="Unduh file PDF"
                                        >
                                            Unduh
                                        </a>
                                    <?php else: ?>
                                        <a
                                            data-coming-soon="Belum Tersedia" href="../pages/detail_produk.html"
                                            class="rounded-md border border-[#cbd5e1] bg-white px-2.5 py-2 text-[11px] font-semibold text-[#20344d] transition hover:border-[#315f8c] hover:text-[#315f8c]"
                                        >
                                            Detail
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            </div>

            <!-- Right Sidebar Column -->
            <aside class="space-y-6">
                <!-- Eligibility Check Card (terhubung dengan aturan web-php/cek-kelayakan-peminjaman.php) -->
                <section aria-labelledby="heading-kelayakan" class="dash-card p-5">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-[0.1em] text-[#315f8c]">STATUS PINJAM</p>
                            <h2 id="heading-kelayakan" class="text-base font-bold text-[#20344d]">Kelayakan Peminjaman</h2>
                        </div>
                        <span class="status-badge <?= $is_eligible ? 'badge-available' : 'badge-out' ?>">
                            <span class="status-dot"></span>
                            <?= $is_eligible ? 'Layak Meminjam' : 'Belum Layak' ?>
                        </span>
                    </div>

                    <p class="mt-2.5 text-xs leading-relaxed text-[#4b5563]">
                        Anggota dengan status <strong>Aktif</strong> dapat meminjam maksimal <strong><?= e($borrow_limit) ?> buku</strong> secara bersamaan.
                        Saat ini Anda meminjam <strong><?= e($active_loan_count) ?> buku</strong>.
                    </p>

                    <div id="eligibilityResult" class="mt-3 hidden rounded-lg border px-3 py-2.5 text-xs"></div>

                    <div class="mt-4 flex flex-col gap-2">
                        <button
                            type="button"
                            id="btnQuickEligibility"
                            data-endpoint="../../temp/web-php/cek-kelayakan-peminjaman.php"
                            data-nama="<?= e($user['name']) ?>"
                            data-status="<?= e($user['membership']) ?>"
                            data-jumlah="<?= e($active_loan_count) ?>"
                            class="w-full rounded-lg bg-[#20344d] px-4 py-2.5 text-xs font-semibold text-white transition hover:bg-[#315f8c]"
                        >
                            Verifikasi Kelayakan Sekarang
                        </button>
                        <a
                            data-coming-soon="Belum Tersedia" href="../pages/form_peminjaman.html"
                            class="w-full rounded-lg border border-[#cbd5e1] bg-white px-4 py-2 text-center text-xs font-semibold text-[#20344d] transition hover:border-[#315f8c] hover:text-[#315f8c]"
                        >
                            Buka Form Cek Kelayakan →
                        </a>
                    </div>
                </section>

                <!-- Reading Goal & Compact Calculator (Week 10 Integration) -->
                <section aria-labelledby="heading-target-baca" class="dash-card p-5">
                    <p class="text-[11px] font-bold uppercase tracking-[0.1em] text-[#315f8c]">TARGET MEMBACA</p>
                    <h2 id="heading-target-baca" class="text-base font-bold text-[#20344d]">Rencana Bacaan Harian</h2>
                    <p class="mt-1 text-xs text-[#6b7280]"><?= e($reading_goal['book_title']) ?></p>

                    <div class="mt-4 rounded-xl bg-[#f1f5f9] p-4">
                        <div class="flex items-baseline justify-between">
                            <span class="text-xs font-medium text-[#4b5563]">Target Harian</span>
                            <span class="text-xl font-bold text-[#20344d]"><?= e($daily_target_pages) ?> <small class="text-xs font-normal text-[#6b7280]">hlm/hari</small></span>
                        </div>
                        <dl class="mt-3 space-y-1.5 border-t border-[#e2e8f0] pt-3 text-xs">
                            <div class="flex justify-between">
                                <dt class="text-[#6b7280]">Total halaman</dt>
                                <dd class="font-semibold text-[#1f2937]"><?= e($reading_goal['total_pages']) ?> halaman</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-[#6b7280]">Waktu penyelesaian</dt>
                                <dd class="font-semibold text-[#1f2937]"><?= e($reading_goal['duration_days']) ?> hari</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-[#6b7280]">Estimasi waktu harian</dt>
                                <dd class="font-semibold text-[#1f2937]"><?= e($estimated_daily_minutes) ?> mnt / <?= e($reading_goal['daily_minutes']) ?> mnt</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-[#6b7280]">Total estimasi baca</dt>
                                <dd class="font-semibold text-[#1f2937]"><?= e($total_estimated_minutes) ?> menit</dd>
                            </div>
                        </dl>
                        <div class="mt-3 rounded-lg px-3 py-2 text-[11px] font-medium <?= $goal_achievable ? 'bg-[#ecfdf5] text-[#065f46]' : 'bg-[#fef2f2] text-[#991b1b]' ?>">
                            <?= $goal_achievable
                                ? 'Target dapat dicapai! Durasi harian Anda mencukupi.'
                                : 'Waktu membaca harian belum cukup. Tambah durasi atau perpanjang target hari.' ?>
                        </div>
                    </div>

                    <details class="mt-3">
                        <summary class="cursor-pointer text-xs font-semibold text-[#315f8c] hover:underline">
                            Ubah target membaca (Kalkulator)
                        </summary>
                        <form method="POST" action="dashboard.php#heading-target-baca" class="mt-3 space-y-2.5 border-t border-[#f1f5f9] pt-3">
                            <input type="hidden" name="action" value="hitung_target" />
                            <div class="grid grid-cols-2 gap-2.5">
                                <label class="block text-[11px] font-medium text-[#4b5563]">
                                    Total Halaman
                                    <input type="number" name="total_halaman" min="1" required value="<?= e($reading_goal['total_pages']) ?>" class="mt-1 w-full rounded-md border border-[#cbd5e1] px-2.5 py-1.5 text-xs text-[#1f2937]" />
                                </label>
                                <label class="block text-[11px] font-medium text-[#4b5563]">
                                    Target (Hari)
                                    <input type="number" name="waktu_tersedia" min="1" required value="<?= e($reading_goal['duration_days']) ?>" class="mt-1 w-full rounded-md border border-[#cbd5e1] px-2.5 py-1.5 text-xs text-[#1f2937]" />
                                </label>
                                <label class="block text-[11px] font-medium text-[#4b5563]">
                                    Menit / Hari
                                    <input type="number" name="menit_membaca" min="1" required value="<?= e($reading_goal['daily_minutes']) ?>" class="mt-1 w-full rounded-md border border-[#cbd5e1] px-2.5 py-1.5 text-xs text-[#1f2937]" />
                                </label>
                                <label class="block text-[11px] font-medium text-[#4b5563]">
                                    Hlm / Menit
                                    <input type="number" name="kecepatan_membaca" min="0.1" step="0.1" required value="<?= e($reading_goal['reading_speed']) ?>" class="mt-1 w-full rounded-md border border-[#cbd5e1] px-2.5 py-1.5 text-xs text-[#1f2937]" />
                                </label>
                            </div>
                            <button type="submit" class="w-full rounded-lg bg-[#315f8c] py-2 text-xs font-semibold text-white transition hover:bg-[#264e75]">
                                Hitung Target Membaca
                            </button>
                        </form>
                    </details>
                </section>

                <!-- Book Recommendations -->
                <section aria-labelledby="heading-rekomendasi" class="dash-card p-5">
                    <div class="mb-3 flex items-center justify-between">
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-[0.1em] text-[#315f8c]">PILIHAN UNTUK ANDA</p>
                            <h2 id="heading-rekomendasi" class="text-base font-bold text-[#20344d]">Rekomendasi Koleksi</h2>
                        </div>
                        <a data-coming-soon="Belum Tersedia" href="../pages/produk.html" class="text-[11px] font-semibold text-[#315f8c] hover:underline">Semua</a>
                    </div>
                    <ul class="divide-y divide-[#f1f5f9]">
                        <?php foreach ($recommendations as $rec): ?>
                            <li class="py-3 first:pt-1 last:pb-0">
                                <a data-coming-soon="Belum Tersedia" href="../pages/detail_produk.html" class="group flex items-start gap-3">
                                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-[#eff6ff] text-[10px] font-bold text-[#315f8c]">
                                        <?= e($rec['tag']) ?>
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-xs font-bold text-[#20344d] group-hover:text-[#315f8c]"><?= e($rec['title']) ?></p>
                                        <p class="mt-0.5 text-[11px] text-[#6b7280]"><?= e($rec['meta']) ?> · <?= e($rec['stock']) ?></p>
                                    </div>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>

                <!-- Recent Activity & Service Hours -->
                <section aria-labelledby="heading-aktivitas" class="dash-card p-5">
                    <p class="text-[11px] font-bold uppercase tracking-[0.1em] text-[#315f8c]">RIWAYAT SINGKAT</p>
                    <h2 id="heading-aktivitas" class="mb-3 text-base font-bold text-[#20344d]">Aktivitas Terbaru</h2>
                    <ul class="space-y-3">
                        <?php foreach ($activities as $activity): ?>
                            <li class="flex items-start gap-2.5 text-xs">
                                <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-[#315f8c]"></span>
                                <div class="min-w-0">
                                    <p class="font-semibold text-[#1f2937]"><?= e($activity['text']) ?></p>
                                    <p class="text-[11px] text-[#6b7280]"><?= e($activity['detail']) ?></p>
                                    <p class="mt-0.5 text-[10px] text-[#94a3b8]"><?= e($activity['time']) ?></p>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <div class="mt-4 rounded-lg bg-[#f8fafc] p-3 text-[11px] text-[#4b5563]">
                        <p class="font-semibold text-[#20344d]">Jam Layanan Balai Desa Sukamaju</p>
                        <p class="mt-0.5">Senin–Jumat: 08.00–16.00 · Sabtu: 09.00–13.00</p>
                    </div>
                </section>
            </aside>
        </div>
    </main>

    <!-- Footer (konsisten dengan halaman beranda, katalog, dan detail) -->
    <footer id="kontak" class="bg-[#20344d] text-[#dbeafe]">
        <div class="mx-auto grid w-full max-w-7xl grid-cols-[1.3fr_2fr_1.15fr] gap-9 px-6 py-12 pb-8 max-[768px]:grid-cols-1 max-[768px]:gap-7">
            <div>
                <a class="flex min-w-max items-center gap-2.5 text-base font-bold tracking-wide text-white" data-coming-soon="Belum Tersedia" href="../pages/beranda.html">
                    <span class="grid h-9 w-8 place-items-center bg-[#315f8c] text-base text-white [clip-path:polygon(50%_0,100%_19%,100%_81%,50%_100%,0_81%,0_19%)]">♧</span>
                    <span>
                        PERPUSTAKAAN
                        <small class="mt-[-2px] block text-[8px] font-semibold tracking-widest text-[#bfdbfe]">DESA SUKAMAJU</small>
                    </span>
                </a>
                <p class="my-3.5 max-w-64 text-xs leading-relaxed text-[#bfdbfe]">
                    Ruang belajar bersama milik warga. Menumbuhkan pengetahuan dan budaya membaca bagi generasi masa depan.
                </p>
                <div class="flex gap-2.5">
                    <a class="grid size-7 place-items-center rounded-full border border-[#5471b8] text-xs transition-colors hover:bg-white/15" aria-label="Facebook" href="#kontak">f</a>
                    <a class="grid size-7 place-items-center rounded-full border border-[#5471b8] text-xs transition-colors hover:bg-white/15" aria-label="Instagram" href="#kontak">ig</a>
                    <a class="grid size-7 place-items-center rounded-full border border-[#5471b8] text-xs transition-colors hover:bg-white/15" aria-label="YouTube" href="#kontak">▶</a>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-5 max-[768px]:grid-cols-2">
                <div>
                    <h3 class="mb-3 text-xs font-normal tracking-wide text-white">JELAJAHI</h3>
                    <a class="my-2 block text-xs text-[#bfdbfe] transition-colors hover:text-white" data-coming-soon="Belum Tersedia" href="../pages/beranda.html">Beranda</a>
                    <a class="my-2 block text-xs text-[#bfdbfe] transition-colors hover:text-white" data-coming-soon="Belum Tersedia" href="../pages/produk.html">Katalog Buku</a>
                    <a class="my-2 block text-xs text-[#bfdbfe] transition-colors hover:text-white" data-coming-soon="Belum Tersedia" href="../pages/form_peminjaman.html">Form Pinjam</a>
                    <a class="my-2 block text-xs text-[#bfdbfe] transition-colors hover:text-white" href="dashboard.php">Dashboard Saya</a>
                </div>

                <div>
                    <h3 class="mb-3 text-xs font-normal tracking-wide text-white">INFORMASI</h3>
                    <a class="my-2 block text-xs text-[#bfdbfe] transition-colors hover:text-white" data-coming-soon="Belum Tersedia" href="../pages/beranda.html#tentang">Tentang Kami</a>
                    <a class="my-2 block text-xs text-[#bfdbfe] transition-colors hover:text-white" data-coming-soon="Belum Tersedia" href="../pages/beranda.html#tentang">Jam Buka</a>
                    <a class="my-2 block text-xs text-[#bfdbfe] transition-colors hover:text-white" href="#kontak">Kontak</a>
                </div>

                <div>
                    <h3 class="mb-3 text-xs font-normal tracking-wide text-white">ALAMAT</h3>
                    <a class="my-2 block text-xs text-[#bfdbfe] transition-colors hover:text-white" data-coming-soon="Belum Tersedia" href="../pages/beranda.html#tentang">Balai Desa Sukamaju</a>
                    <a class="my-2 block text-xs text-[#bfdbfe] transition-colors hover:text-white" data-coming-soon="Belum Tersedia" href="../pages/beranda.html#tentang">Kab. Bandung</a>
                    <a class="my-2 block text-xs text-[#bfdbfe] transition-colors hover:text-white" href="tel:+62221234567">(022) 123-4567</a>
                </div>
            </div>

            <div>
                <h3 class="mb-3 text-xs font-normal tracking-wide text-white">BERITA LITERASI</h3>
                <p class="my-2 mb-3.5 text-xs leading-normal text-[#bfdbfe]">
                    Dapatkan informasi buku baru &amp; agenda bedah buku mingguan warga.
                </p>
                <form
                    class="flex overflow-hidden rounded-md border border-[#3d5da8] bg-white/5"
                    data-coming-soon="Belum Tersedia"
                >
                    <input
                        aria-label="Email buletin"
                        placeholder="Masukkan email Anda..."
                        required
                        type="email"
                        class="w-full bg-transparent px-3 py-2 text-xs text-white outline-none placeholder:text-[#93c5fd]"
                    />
                    <button class="border-0 bg-[#315f8c] px-3.5 text-sm text-white" aria-label="Kirim" type="submit">→</button>
                </form>
            </div>
        </div>

        <div class="border-t border-[#2d4563] px-6 py-4 text-center text-xs text-[#93c5fd]">
            © 2026 Perpustakaan Desa Sukamaju. Seluruh hak cipta dilindungi.
        </div>
    </footer>

    <!-- Quick Eligibility Verification via web-php/cek-kelayakan-peminjaman.php -->
    <script>
        document.addEventListener("DOMContentLoaded", function () {
            const btn = document.getElementById("btnQuickEligibility");
            const resultBox = document.getElementById("eligibilityResult");

            if (!btn || !resultBox) {
                return;
            }

            btn.addEventListener("click", async function () {
                const defaultLabel = btn.textContent;
                btn.disabled = true;
                btn.textContent = "Memeriksa kelayakan...";

                const formData = new FormData();
                formData.append("nama", btn.dataset.nama || "");
                formData.append("status_keanggotaan", btn.dataset.status || "");
                formData.append("jumlah_buku", btn.dataset.jumlah || "0");

                try {
                    const response = await fetch(btn.dataset.endpoint, {
                        method: "POST",
                        body: formData,
                        headers: { Accept: "application/json" }
                    });
                    const payload = await response.json();

                    if (!response.ok || !payload.success) {
                        throw new Error(payload.message || "Gagal memeriksa kelayakan peminjaman.");
                    }

                    const layak = Boolean(payload.data && payload.data.layak);
                    resultBox.className = layak
                        ? "mt-3 rounded-lg border border-[#a7f3d0] bg-[#ecfdf5] px-3 py-2.5 text-xs text-[#065f46]"
                        : "mt-3 rounded-lg border border-[#fecaca] bg-[#fef2f2] px-3 py-2.5 text-xs text-[#991b1b]";
                    resultBox.textContent = payload.data.keterangan;
                } catch (error) {
                    resultBox.className = "mt-3 rounded-lg border border-[#fde68a] bg-[#fffbeb] px-3 py-2.5 text-xs text-[#92400e]";
                    resultBox.textContent = "Pengecekan server belum aktif. Status lokal: " + (Number(btn.dataset.jumlah) < 3 ? "Layak meminjam buku." : "Tidak layak meminjam buku.");
                } finally {
                    btn.disabled = false;
                    btn.textContent = defaultLabel;
                }
            });
        });
    </script>
    <script src="../../js/coming-soon.js"></script>
</body>
</html>
