<?php
declare(strict_types=1);

/**
 * Logika data Dashboard Admin - kumpulan function pengambilan data.
 *
 * Daftar function:
 *   admin_users($pdo)            FR-22 - daftar pengguna
 *   admin_books($pdo)            FR-27 - daftar buku
 *   admin_cari_pengguna($pdo,$q) FR-26 - cari pengguna
 *   admin_cari_buku($pdo,$q)     FR-29 - cari buku
 *   admin_loan_requests($pdo)    FR-30 - daftar pengajuan peminjaman buku fisik
 *   admin_overview($pdo)         Ringkasan KPI, grafik, dan gauge dashboard
 *   admin_tanggal($datetime)     ubah datetime database jadi teks tampilan
 */

/** FR-22: Melihat data daftar pengguna. */
function admin_users(PDO $pdo): array
{
    $label_peran = ['warga' => 'Warga', 'pengelola' => 'Pengelola', 'admin' => 'Admin'];

    $stmt = $pdo->query(
        'SELECT id, nama_lengkap, email, role, status, created_at, last_login_at
           FROM users
          ORDER BY created_at DESC, id DESC'
    );

    $rows = [];
    foreach ($stmt as $user) {
        // 'diblokir' ditampilkan sebagai 'nonaktif' agar memakai warna status yang ada.
        $status = $user['status'] === 'diblokir' ? 'nonaktif' : $user['status'];

        $rows[] = [
            'name'   => $user['nama_lengkap'],
            'sub'    => $user['email'],
            'cells'  => [
                'USR-' . str_pad((string) $user['id'], 4, '0', STR_PAD_LEFT),
                admin_tanggal($user['created_at']),
                $label_peran[$user['role']] ?? $user['role'],
                admin_tanggal($user['last_login_at'], true),
            ],
            'status' => $status,
        ];
    }

    return $rows;
}

/** FR-27: Melihat daftar buku. */
function admin_books(PDO $pdo): array
{
    $label_format = ['fisik' => 'Fisik', 'digital' => 'Digital', 'keduanya' => 'Fisik & Digital'];

    $stmt = $pdo->query(
        'SELECT b.id, b.judul, b.penulis, b.tipe_akses, k.nama AS kategori,
                COALESCE(SUM(s.jumlah_total), 0)    AS total,
                COALESCE(SUM(s.jumlah_tersedia), 0) AS tersedia
           FROM buku b
           JOIN kategori k ON k.id = b.kategori_id
           LEFT JOIN stok_buku s ON s.buku_id = b.id
          GROUP BY b.id, b.judul, b.penulis, b.tipe_akses, k.nama
          ORDER BY b.judul ASC'
    );

    $rows = [];
    foreach ($stmt as $buku) {
        $total    = (int) $buku['total'];
        $tersedia = (int) $buku['tersedia'];

        // Status tampilan dihitung dari ketersediaan stok fisik.
        if ($buku['tipe_akses'] === 'digital') {
            $status = 'digital';
        } elseif ($tersedia === 0) {
            $status = 'habis';
        } elseif ($tersedia < $total) {
            $status = 'terbatas';
        } else {
            $status = 'tersedia';
        }

        $rows[] = [
            'name'   => $buku['judul'],
            'sub'    => $buku['penulis'],
            'cells'  => [
                'BK-' . str_pad((string) $buku['id'], 4, '0', STR_PAD_LEFT),
                $buku['kategori'],
                $label_format[$buku['tipe_akses']] ?? $buku['tipe_akses'],
                $buku['tipe_akses'] === 'digital' ? '—' : $tersedia . ' / ' . $total,
            ],
            'status' => $status,
        ];
    }

    return $rows;
}

/** FR-26: Cari pengguna berdasarkan nama, email, ID, peran, atau status. */
function admin_cari_pengguna(PDO $pdo, string $q = ''): array
{
    $rows = admin_users($pdo);
    $q = strtolower(trim($q));
    if ($q === '') {
        return $rows;
    }

    $hasil = [];
    foreach ($rows as $row) {
        $id    = strtolower((string) ($row['cells'][0] ?? ''));
        $peran = strtolower((string) ($row['cells'][2] ?? ''));
        $teks  = strtolower($row['name'] . ' ' . $row['sub'] . ' ' . $id . ' ' . $peran . ' ' . $row['status']);
        if (str_contains($teks, $q)) {
            $hasil[] = $row;
        }
    }

    return $hasil;
}

/** FR-29: Cari buku berdasarkan judul, penulis, kategori, kode, atau status. */
function admin_cari_buku(PDO $pdo, string $q = ''): array
{
    $rows = admin_books($pdo);
    $q = strtolower(trim($q));
    if ($q === '') {
        return $rows;
    }

    $hasil = [];
    foreach ($rows as $row) {
        $kode     = strtolower((string) ($row['cells'][0] ?? ''));
        $kategori = strtolower((string) ($row['cells'][1] ?? ''));
        $teks     = strtolower($row['name'] . ' ' . $row['sub'] . ' ' . $kode . ' ' . $kategori . ' ' . $row['status']);
        if (str_contains($teks, $q)) {
            $hasil[] = $row;
        }
    }

    return $hasil;
}

/** FR-30: Melihat daftar pengajuan peminjaman buku fisik. */
function admin_loan_requests(PDO $pdo): array
{
    // 'diajukan' & 'dibatalkan' dipetakan ke label status yang sudah ada di dashboard.
    $status_tampilan = ['diajukan' => 'menunggu', 'dibatalkan' => 'ditolak'];

    $stmt = $pdo->query(
        'SELECT p.id, p.kode_peminjaman, p.status, p.tanggal_pengajuan,
                u.nama_lengkap  AS pemohon,
                pg.nama_lengkap AS diproses_oleh,
                b.judul, b.penulis
           FROM peminjaman p
           JOIN users u ON u.id = p.user_id
           LEFT JOIN users pg ON pg.id = p.diproses_oleh
           LEFT JOIN detail_peminjaman dp ON dp.id = (
                SELECT MIN(dp2.id) FROM detail_peminjaman dp2 WHERE dp2.peminjaman_id = p.id
           )
           LEFT JOIN buku b ON b.id = dp.buku_id
          ORDER BY p.tanggal_pengajuan DESC, p.id DESC'
    );

    $rows = [];
    foreach ($stmt as $peminjaman) {
        $rows[] = [
            'name'   => $peminjaman['judul'] ?? '(Buku tidak ditemukan)',
            'sub'    => $peminjaman['penulis'] ?? '—',
            'cells'  => [
                $peminjaman['kode_peminjaman'],
                admin_tanggal($peminjaman['tanggal_pengajuan']),
                $peminjaman['pemohon'],
                $peminjaman['diproses_oleh'] ?? '—',
            ],
            'status' => $status_tampilan[$peminjaman['status']] ?? $peminjaman['status'],
        ];
    }

    return $rows;
}

/** Ringkasan overview dashboard admin: KPI, grafik aktivitas, dan gauge ketersediaan. */
function admin_overview(PDO $pdo): array
{
    $bulanNama = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $now = new DateTimeImmutable('first day of this month');
    $thisMonth = $now->format('Y-m');
    $prevMonth = $now->modify('-1 month')->format('Y-m');

    $count = static function (PDO $pdo, string $sql, array $params = []): int {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    };

    $kpi = static function (string $label, int $value, int $previous, string $icon) {
        return ['label' => $label, 'value' => $value, 'previous' => $previous, 'icon' => $icon, 'tone' => 'neutral'];
    };

    $kpis = [
        $kpi(
            'Total Pengguna',
            $count($pdo, 'SELECT COUNT(*) FROM users'),
            $count($pdo, "SELECT COUNT(*) FROM users WHERE DATE_FORMAT(created_at, '%Y-%m') < :m", ['m' => $thisMonth]),
            'users'
        ),
        $kpi(
            'Total Buku',
            $count($pdo, 'SELECT COUNT(*) FROM buku'),
            $count($pdo, "SELECT COUNT(*) FROM buku WHERE DATE_FORMAT(created_at, '%Y-%m') < :m", ['m' => $thisMonth]),
            'book'
        ),
        $kpi(
            'Pengajuan Menunggu',
            $count($pdo, "SELECT COUNT(*) FROM peminjaman WHERE status = 'diajukan'"),
            $count($pdo, "SELECT COUNT(*) FROM peminjaman WHERE status = 'diajukan' AND DATE_FORMAT(tanggal_pengajuan, '%Y-%m') = :m", ['m' => $prevMonth]),
            'document'
        ),
        $kpi(
            'Sedang Dipinjam',
            $count($pdo, "SELECT COUNT(*) FROM peminjaman WHERE status IN ('dipinjam','terlambat')"),
            $count($pdo, "SELECT COUNT(*) FROM peminjaman WHERE status IN ('dipinjam','terlambat') AND DATE_FORMAT(tanggal_pengajuan, '%Y-%m') = :m", ['m' => $prevMonth]),
            'clock-square'
        ),
    ];

    // Grafik 8 bulan terakhir (bulan berjalan termasuk).
    $months = [];
    for ($i = 7; $i >= 0; $i--) {
        $dt = $now->modify("-{$i} months");
        $months[] = ['key' => $dt->format('Y-m'), 'label' => $bulanNama[(int) $dt->format('n') - 1], 'year' => (int) $dt->format('Y')];
    }
    $monthKeys = array_column($months, 'key');
    $start = $monthKeys[0] . '-01';

    $monthly = static function (PDO $pdo, string $sql, array $params, array $keys): array {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $map = [];
        foreach ($stmt as $row) {
            $map[$row['ym']] = (int) $row['n'];
        }
        $out = [];
        foreach ($keys as $k) {
            $out[] = $map[$k] ?? 0;
        }
        return $out;
    };

    $seriesPinjam = $monthly(
        $pdo,
        "SELECT DATE_FORMAT(tanggal_pengajuan, '%Y-%m') AS ym, COUNT(*) AS n
           FROM peminjaman WHERE tanggal_pengajuan >= :start GROUP BY ym",
        ['start' => $start],
        $monthKeys
    );
    $seriesAkses = $monthly(
        $pdo,
        "SELECT DATE_FORMAT(downloaded_at, '%Y-%m') AS ym, COUNT(*) AS n
           FROM unduhan_buku WHERE downloaded_at >= :start GROUP BY ym",
        ['start' => $start],
        $monthKeys
    );
    $seriesUser = $monthly(
        $pdo,
        "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS n
           FROM users WHERE created_at >= :start GROUP BY ym",
        ['start' => $start],
        $monthKeys
    );

    $maxVal = max(1, max($seriesPinjam ?: [0]), max($seriesAkses ?: [0]), max($seriesUser ?: [0]));
    $step = (int) max(1, ceil($maxVal / 4));
    $yMax = $step * 4;

    $chart = [
        'title'       => 'Aktivitas Perpustakaan',
        'periodLabel' => '8 Bulan Terakhir',
        'year'        => $months[count($months) - 1]['year'],
        'labels'      => array_column($months, 'label'),
        'series'      => [
            ['name' => 'Peminjaman Fisik', 'values' => $seriesPinjam],
            ['name' => 'Akses Digital', 'values' => $seriesAkses],
            ['name' => 'Pengguna Baru', 'values' => $seriesUser],
        ],
        'y'           => ['max' => $yMax, 'step' => $step],
        'activeIndex' => count($months) - 1,
    ];

    // Gauge ketersediaan buku fisik (semua perpustakaan).
    $stok = $pdo->query(
        'SELECT COALESCE(SUM(jumlah_total), 0) AS total, COALESCE(SUM(jumlah_tersedia), 0) AS tersedia FROM stok_buku'
    )->fetch() ?: ['total' => 0, 'tersedia' => 0];
    $totalStok = (int) $stok['total'];
    $tersediaStok = (int) $stok['tersedia'];
    $percent = $totalStok > 0 ? round(($tersediaStok / $totalStok) * 100, 1) : 0.0;
    $judulDigital = $count($pdo, "SELECT COUNT(*) FROM buku_digital WHERE status = 'tersedia'");

    $gauge = [
        'title'   => 'Ketersediaan Buku Fisik',
        'percent' => $percent,
        'label'   => 'Tersedia',
        'stats'   => [
            ['label' => 'Fisik Tersedia', 'value' => (string) $tersediaStok, 'tag' => 'dari ' . $totalStok, 'dark' => false],
            ['label' => 'Judul Digital', 'value' => (string) $judulDigital, 'tag' => 'baca/unduh', 'dark' => true],
        ],
    ];

    return ['kpis' => $kpis, 'chart' => $chart, 'gauge' => $gauge];
}

/** Ubah datetime database menjadi teks, mis. "08 Des 2026" (+jam bila diminta). */
function admin_tanggal(?string $datetime, bool $dengan_jam = false): string
{
    if ($datetime === null || $datetime === '') {
        return '—';
    }

    $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $waktu = strtotime($datetime);
    $teks  = date('d', $waktu) . ' ' . $bulan[(int) date('n', $waktu) - 1] . ' ' . date('Y', $waktu);

    if ($dengan_jam) {
        $teks .= ' ' . date('H:i', $waktu);
    }

    return $teks;
}
