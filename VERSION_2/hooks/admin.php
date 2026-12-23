<?php
declare(strict_types=1);

/**
 * Logika data Dashboard Admin - kumpulan function pengambilan data.
 *
 * Daftar function:
 *   admin_dashboard($pdo,$get,$post) Data lengkap halaman dashboard admin
 *   admin_handle_action($pdo,$post)  Proses aksi POST admin
 *   admin_users($pdo)                FR-21 - daftar pengguna
 *   admin_tambah_pengguna($pdo,$in)  FR-22 - menambah pengguna baru
 *   admin_ubah_pengguna($pdo,$in,$adminId) FR-23 - mengubah data pengguna
 *   admin_nonaktifkan_pengguna(...)  FR-24 - menonaktifkan pengguna
 *   admin_cari_pengguna($pdo,$q)     FR-25 - cari pengguna
 *   admin_books($pdo)                FR-26 - daftar buku
 *   admin_hapus_buku(...)            FR-27 - menghapus buku
 *   admin_cari_buku($pdo,$q)         FR-28 - cari buku
 *   admin_loan_requests($pdo)        FR-29 - daftar pengajuan peminjaman buku fisik
 */

/** Data lengkap untuk halaman dashboard admin. */
function admin_dashboard(PDO $pdo, array $get = [], array $post = []): array
{
    $session_user = require_role(['admin']);

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        admin_handle_action($pdo, $post, (int) $session_user['id']);
    }

    $q_pengguna = trim((string) ($get['q_pengguna'] ?? ''));
    $q_buku     = trim((string) ($get['q_buku'] ?? ''));

    $overview = admin_overview($pdo);
    $overview['gauge'] = admin_gauge_akses_buku($pdo);

    return [
        'admin_name' => $session_user['nama_lengkap'],
        'admin_email' => $session_user['email'],
        'q_pengguna' => $q_pengguna,
        'q_buku'     => $q_buku,
        'user_rows'  => admin_cari_pengguna($pdo, $q_pengguna),
        'book_rows'  => admin_cari_buku($pdo, $q_buku),
        'loan_rows'  => admin_loan_requests($pdo),
        'overview'   => $overview,
        'csrf_token' => admin_csrf_token(),
        'flash'      => admin_take_flash(),
    ];
}

/** Buat/ambil token CSRF untuk form admin. */
function admin_csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/** Simpan pesan flash admin (Post-Redirect-Get). */
function admin_set_flash(string $type, string $message): void
{
    $_SESSION['admin_flash'] = ['type' => $type, 'message' => $message];
}

/** Ambil lalu hapus pesan flash admin. */
function admin_take_flash(): ?array
{
    $flash = $_SESSION['admin_flash'] ?? null;
    unset($_SESSION['admin_flash']);

    return is_array($flash) ? $flash : null;
}

/** Proses aksi POST dashboard admin lalu redirect (PRG). */
function admin_handle_action(PDO $pdo, array $post, int $adminId): void
{
    $redirect = 'dashboard.php';
    $qs = trim((string) ($post['redirect_query'] ?? ''));
    if ($qs !== '') {
        $redirect .= '?' . $qs;
    }

    $token = $post['csrf_token'] ?? '';
    $stored = $_SESSION['csrf_token'] ?? '';
    if (!is_string($token) || !is_string($stored) || $stored === '' || !hash_equals($stored, $token)) {
        admin_set_flash('error', 'Sesi formulir tidak valid. Silakan muat ulang halaman.');
        header('Location: ' . $redirect);
        exit;
    }

    $action = (string) ($post['action'] ?? '');
    $id = (int) ($post['id'] ?? 0);
    $result = ['ok' => false, 'message' => 'Aksi tidak dikenali.'];

    if ($action === 'tambah_pengguna') {
        $result = admin_tambah_pengguna($pdo, $post); // FR-22
    } elseif ($action === 'ubah_pengguna') {
        $result = admin_ubah_pengguna($pdo, $post, $adminId); // FR-23
    } elseif ($action === 'nonaktifkan_pengguna') {
        $result = admin_nonaktifkan_pengguna($pdo, $id, $adminId); // FR-24
    } elseif ($action === 'hapus_buku') {
        $result = admin_hapus_buku($pdo, $id); // FR-27
    }

    admin_set_flash($result['ok'] ? 'ok' : 'error', $result['message']);
    header('Location: ' . $redirect);
    exit;
}

/** Ketersediaan judul buku fisik vs digital. */
function admin_gauge_akses_buku(PDO $pdo): array
{
    $akses = $pdo->query(
        "SELECT
            SUM(tipe_akses IN ('fisik','keduanya'))   AS fisik,
            SUM(tipe_akses IN ('digital','keduanya')) AS digital
         FROM buku"
    )->fetch() ?: ['fisik' => 0, 'digital' => 0];

    $fisik = (int) $akses['fisik'];
    $digital = (int) $akses['digital'];
    $totalAkses = $fisik + $digital;
    $pctFisik = $totalAkses > 0 ? round(($fisik / $totalAkses) * 100, 1) : 0.0;
    $pctDigital = $totalAkses > 0 ? round(($digital / $totalAkses) * 100, 1) : 0.0;

    return [
        'title'   => 'Ketersediaan Buku Fisik dan Digital',
        'percent' => $pctFisik,
        'label'   => 'Fisik ' . str_replace('.', ',', (string) $pctFisik) . '%',
        'stats'   => [
            ['label' => 'Buku Fisik', 'value' => (string) $fisik, 'tag' => str_replace('.', ',', (string) $pctFisik) . '%', 'dark' => false],
            ['label' => 'Buku Digital', 'value' => (string) $digital, 'tag' => str_replace('.', ',', (string) $pctDigital) . '%', 'dark' => true],
        ],
    ];
}

/** FR-21: Melihat data daftar pengguna. */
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
            'id'         => (int) $user['id'],
            'name'       => $user['nama_lengkap'],
            'sub'        => $user['email'],
            'role'       => $user['role'],
            'status_raw' => $status,
            'cells'      => [
                'USR-' . str_pad((string) $user['id'], 4, '0', STR_PAD_LEFT),
                admin_tanggal($user['created_at']),
                $label_peran[$user['role']] ?? $user['role'],
                admin_tanggal($user['last_login_at'], true),
            ],
            'status'     => $status,
        ];
    }

    return $rows;
}

/** Normalisasi & validasi input form pengguna. */
function admin_normalize_user_input(array $input, bool $passwordRequired): array
{
    $nama = trim((string) ($input['nama_lengkap'] ?? ''));
    $email = strtolower(trim((string) ($input['email'] ?? '')));
    $role = (string) ($input['role'] ?? 'warga');
    $status = (string) ($input['status'] ?? 'aktif');
    $password = (string) ($input['password'] ?? '');

    if ($nama === '' || $email === '') {
        return ['ok' => false, 'message' => 'Nama lengkap dan email wajib diisi.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => 'Format email tidak valid.'];
    }
    if (!in_array($role, ['warga', 'pengelola', 'admin'], true)) {
        return ['ok' => false, 'message' => 'Peran pengguna tidak valid.'];
    }
    if (!in_array($status, ['aktif', 'nonaktif'], true)) {
        return ['ok' => false, 'message' => 'Status pengguna tidak valid.'];
    }
    if ($passwordRequired && $password === '') {
        return ['ok' => false, 'message' => 'Kata sandi wajib diisi untuk pengguna baru.'];
    }
    if ($password !== '' && strlen($password) < 8) {
        return ['ok' => false, 'message' => 'Kata sandi minimal 8 karakter.'];
    }

    return ['ok' => true, 'data' => [
        'nama_lengkap' => $nama,
        'email' => $email,
        'role' => $role,
        'status' => $status,
        'password' => $password,
    ]];
}

/** FR-22: Menambah pengguna baru. */
function admin_tambah_pengguna(PDO $pdo, array $input): array
{
    $v = admin_normalize_user_input($input, true);
    if (!$v['ok']) {
        return $v;
    }
    $d = $v['data'];

    $cek = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $cek->execute(['email' => $d['email']]);
    if ($cek->fetch() !== false) {
        return ['ok' => false, 'message' => 'Email sudah digunakan oleh pengguna lain.'];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO users (nama_lengkap, email, password, role, status)
         VALUES (:nama, :email, :password, :role, :status)'
    );
    $stmt->execute([
        'nama' => $d['nama_lengkap'],
        'email' => $d['email'],
        'password' => password_hash($d['password'], PASSWORD_DEFAULT),
        'role' => $d['role'],
        'status' => $d['status'],
    ]);

    return ['ok' => true, 'message' => 'Pengguna "' . $d['nama_lengkap'] . '" berhasil ditambahkan.'];
}

/** FR-23: Mengubah data pengguna. */
function admin_ubah_pengguna(PDO $pdo, array $input, int $adminId): array
{
    $id = (int) ($input['id'] ?? 0);
    if ($id <= 0) {
        return ['ok' => false, 'message' => 'ID pengguna tidak valid.'];
    }

    $stmt = $pdo->prepare('SELECT id, nama_lengkap FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $user = $stmt->fetch();
    if ($user === false) {
        return ['ok' => false, 'message' => 'Pengguna tidak ditemukan.'];
    }

    $v = admin_normalize_user_input($input, false);
    if (!$v['ok']) {
        return $v;
    }
    $d = $v['data'];

    if ($id === $adminId && ($d['status'] !== 'aktif' || $d['role'] !== 'admin')) {
        return ['ok' => false, 'message' => 'Anda tidak dapat mengubah status/peran akun sendiri.'];
    }

    $cek = $pdo->prepare('SELECT id FROM users WHERE email = :email AND id <> :id LIMIT 1');
    $cek->execute(['email' => $d['email'], 'id' => $id]);
    if ($cek->fetch() !== false) {
        return ['ok' => false, 'message' => 'Email sudah digunakan oleh pengguna lain.'];
    }

    $sql = 'UPDATE users SET nama_lengkap = :nama, email = :email, role = :role, status = :status';
    $params = [
        'nama' => $d['nama_lengkap'],
        'email' => $d['email'],
        'role' => $d['role'],
        'status' => $d['status'],
        'id' => $id,
    ];
    if ($d['password'] !== '') {
        $sql .= ', password = :password';
        $params['password'] = password_hash($d['password'], PASSWORD_DEFAULT);
    }
    $sql .= ' WHERE id = :id';

    $pdo->prepare($sql)->execute($params);
    return ['ok' => true, 'message' => 'Data pengguna "' . $d['nama_lengkap'] . '" berhasil diperbarui.'];
}

/** FR-24: Menonaktifkan pengguna agar tidak dapat mengakses sistem. */
function admin_nonaktifkan_pengguna(PDO $pdo, int $userId, int $adminId): array
{
    if ($userId <= 0) {
        return ['ok' => false, 'message' => 'ID pengguna tidak valid.'];
    }
    if ($userId === $adminId) {
        return ['ok' => false, 'message' => 'Anda tidak dapat menonaktifkan akun sendiri.'];
    }

    $stmt = $pdo->prepare('SELECT id, nama_lengkap, status FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $userId]);
    $user = $stmt->fetch();
    if ($user === false) {
        return ['ok' => false, 'message' => 'Pengguna tidak ditemukan.'];
    }
    if ($user['status'] !== 'aktif') {
        return ['ok' => false, 'message' => 'Pengguna "' . $user['nama_lengkap'] . '" sudah nonaktif.'];
    }

    $pdo->prepare("UPDATE users SET status = 'nonaktif' WHERE id = :id")->execute(['id' => $userId]);
    return ['ok' => true, 'message' => 'Pengguna "' . $user['nama_lengkap'] . '" berhasil dinonaktifkan.'];
}

/** FR-25: Cari pengguna berdasarkan nama, email, ID, peran, atau status. */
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

/** FR-26: Melihat daftar buku. */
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
            'id'     => (int) $buku['id'],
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

/** FR-27: Menghapus buku yang tidak diperlukan. */
function admin_hapus_buku(PDO $pdo, int $bukuId): array
{
    if ($bukuId <= 0) {
        return ['ok' => false, 'message' => 'ID buku tidak valid.'];
    }

    $stmt = $pdo->prepare('SELECT id, judul FROM buku WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $bukuId]);
    $buku = $stmt->fetch();
    if ($buku === false) {
        return ['ok' => false, 'message' => 'Buku tidak ditemukan atau sudah dihapus.'];
    }

    $ref = $pdo->prepare('SELECT COUNT(*) FROM detail_peminjaman WHERE buku_id = :id');
    $ref->execute(['id' => $bukuId]);
    if ((int) $ref->fetchColumn() > 0) {
        return ['ok' => false, 'message' => 'Buku "' . $buku['judul'] . '" tidak dapat dihapus karena tercatat dalam riwayat peminjaman.'];
    }

    try {
        $pdo->prepare('DELETE FROM buku WHERE id = :id')->execute(['id' => $bukuId]);
    } catch (PDOException $e) {
        return ['ok' => false, 'message' => 'Buku "' . $buku['judul'] . '" tidak dapat dihapus karena masih terkait data lain.'];
    }

    return ['ok' => true, 'message' => 'Buku "' . $buku['judul'] . '" berhasil dihapus.'];
}

/** FR-28: Cari buku berdasarkan judul, penulis, kategori, kode, atau status. */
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

/** FR-29: Melihat daftar pengajuan peminjaman buku fisik. */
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
            'Total Judul Buku',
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
