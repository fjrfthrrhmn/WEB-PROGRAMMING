<?php
declare(strict_types=1);

/**
 * E2E DesaBaca — menjalankan seluruh FR-01..FR-29 lewat HTTP nyata (cURL)
 * dengan cookie jar per peran + verifikasi efek samping di database.
 *
 * Jalankan: php tests/e2e.php [--base=http://localhost/1_WEB/VERSION_2]
 * Output : satu baris "FR-XX PASS" / "FR-XX FAIL (alasan)", lalu "PASS" / "FAIL".
 */

$base = 'http://localhost/1_WEB/VERSION_2';
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--base=')) {
        $base = rtrim(substr($arg, 7), '/');
    }
}

$pdo = require __DIR__ . '/../hooks/connect.php';

$tag = 'E2E' . date('His') . substr(bin2hex(random_bytes(2)), 0, 4);
$jars = [];
$failures = [];
$fx = [
    'loan_ids'   => [],
    'user_ids'   => [],
    'log_from'   => (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM log_aktivitas')->fetchColumn(),
    'book_from'  => (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM buku')->fetchColumn(),
    'unduh_from' => (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM unduhan_buku')->fetchColumn(),
    'unduh_no'   => (int) $pdo->query('SELECT jumlah_unduhan FROM buku_digital WHERE buku_id = 1')->fetchColumn(),
];

function jar(string $name): string
{
    global $tag, $jars;
    if (!isset($jars[$name])) {
        $jars[$name] = sys_get_temp_dir() . '/desabaca_e2e_' . $tag . '_' . $name . '.txt';
    }
    return $jars[$name];
}

function req(string $method, string $path, array $fields = [], string $name = 'guest'): array
{
    global $base;
    $ch = curl_init($base . '/' . ltrim($path, '/'));
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HEADER         => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_COOKIEJAR      => jar($name),
        CURLOPT_COOKIEFILE     => jar($name),
    ];
    if ($method === 'POST') {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = http_build_query($fields);
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headLen = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $head = $raw === false ? '' : substr($raw, 0, $headLen);
    $body = $raw === false ? '' : substr($raw, $headLen);
    $header = static fn (string $key): string => preg_match('/^' . $key . ':\s*(.+)$/mi', $head, $m) ? trim($m[1]) : '';

    return [
        'status' => $status,
        'error'  => $err,
        'loc'    => $header('Location'),
        'ct'     => $header('Content-Type'),
        'cd'     => $header('Content-Disposition'),
        'body'   => $body,
    ];
}

function check(string $fr, bool $ok, string $why = ''): void
{
    global $failures;
    if (!$ok) {
        $failures[$fr][] = $why;
    }
}

function csrf(string $html): string
{
    return preg_match('/name="csrf_token"\s+value="([a-f0-9]+)"/', $html, $m) ? $m[1] : '';
}

function admin_rows(string $html, string $id): array
{
    if (!preg_match('/setRows\("' . preg_quote($id, '/') . '",\s*(.*?)\);/s', $html, $m)) {
        return [];
    }
    $rows = json_decode($m[1], true);
    return is_array($rows) ? $rows : [];
}

function col(PDO $pdo, string $sql, array $params = []): string
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (string) $stmt->fetchColumn();
}

function exists(PDO $pdo, string $table, string $column, string $value): bool
{
    return col($pdo, "SELECT COUNT(*) FROM `$table` WHERE `$column` = :v", ['v' => $value]) > '0';
}

function delete_in(PDO $pdo, string $table, string $column, array $ids): void
{
    if ($ids === []) {
        return;
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $pdo->prepare("DELETE FROM `$table` WHERE `$column` IN ($ph)")->execute(array_map('intval', $ids));
}

function cleanup(PDO $pdo, array $fx): void
{
    delete_in($pdo, 'pengembalian', 'peminjaman_id', $fx['loan_ids']);
    delete_in($pdo, 'detail_peminjaman', 'peminjaman_id', $fx['loan_ids']);
    delete_in($pdo, 'peminjaman', 'id', $fx['loan_ids']);
    $pdo->prepare('DELETE FROM log_aktivitas WHERE id > :id')->execute(['id' => $fx['log_from']]);
    $pdo->prepare('DELETE FROM unduhan_buku WHERE id > :id')->execute(['id' => $fx['unduh_from']]);
    $pdo->prepare('UPDATE buku_digital SET jumlah_unduhan = :n WHERE buku_id = 1')->execute(['n' => $fx['unduh_no']]);
    $pdo->prepare('DELETE FROM buku_digital WHERE buku_id > :id')->execute(['id' => $fx['book_from']]);
    $pdo->prepare('DELETE FROM stok_buku WHERE buku_id > :id')->execute(['id' => $fx['book_from']]);
    $pdo->prepare('DELETE FROM buku WHERE id > :id')->execute(['id' => $fx['book_from']]);
    delete_in($pdo, 'users', 'id', $fx['user_ids']);
}

function login(string $name, string $email, string $password = 'password'): array
{
    return req('POST', 'pages/auth/login.php', ['email' => $email, 'password' => $password], $name);
}

function csrf_form(array $fields, string $token): array
{
    return ['csrf_token' => $token] + $fields;
}

try {
    $wargaEmail = 'warga21@desabaca.id';
    $warga2Email = 'warga17@desabaca.id';
    $wargaId = (int) col($pdo, 'SELECT id FROM users WHERE email = :e', ['e' => $wargaEmail]);
    $adminId = (int) col($pdo, 'SELECT id FROM users WHERE email = "admin@desabaca.id"');
    $kategoriId = (int) col($pdo, 'SELECT id FROM kategori ORDER BY id LIMIT 1');
    $perpusId = (int) col($pdo, 'SELECT id FROM perpustakaan ORDER BY id LIMIT 1');
    $dendaPerHari = (int) col($pdo, 'SELECT nilai FROM pengaturan_sistem WHERE kunci = "denda_per_hari"');

    /* FR-01: Login warga */
    $r = login('warga', $wargaEmail);
    check('FR-01', $r['status'] === 302 && $r['loc'] === '../public/beranda.php', 'login warga gagal: ' . $r['status'] . ' ' . $r['loc']);
    $r = login('bad', $wargaEmail, 'salah');
    check('FR-01', $r['status'] === 200 && str_contains($r['body'], 'Tidak dapat masuk'), 'password salah diterima');
    $r = login('inactive', 'warga40@desabaca.id');
    check('FR-01', $r['status'] === 200 && str_contains($r['body'], 'Tidak dapat masuk'), 'akun nonaktif diterima');
    $r = req('GET', 'pages/auth/login.php', [], 'warga');
    check('FR-01', $r['status'] === 302 && $r['loc'] === '../public/beranda.php', 'require_guest tidak redirect');

    /* FR-02: Logout warga */
    $r = req('GET', 'pages/auth/logout.php', [], 'warga');
    check('FR-02', $r['status'] === 302 && $r['loc'] === 'login.php', 'logout warga gagal');
    $r = req('GET', 'pages/app/riwayat.php', [], 'warga');
    check('FR-02', $r['status'] === 302 && str_contains($r['loc'], 'login.php'), 'session warga masih aktif');
    login('warga', $wargaEmail);

    /* FR-03: Melihat daftar buku */
    $terbaru = col($pdo, 'SELECT v.judul FROM v_katalog_buku v JOIN buku b ON b.id = v.id ORDER BY b.created_at DESC, b.id DESC LIMIT 1');
    $r = req('GET', 'pages/public/beranda.php');
    check('FR-03', $r['status'] === 200 && str_contains($r['body'], $terbaru), 'beranda kosong');
    $r = req('GET', 'pages/public/katalog.php');
    check('FR-03', $r['status'] === 200 && str_contains($r['body'], 'Daftar Buku') && str_contains($r['body'], 'Laskar Pelangi'), 'katalog kosong');

    /* FR-04: Mencari buku */
    $r = req('GET', 'pages/public/katalog.php?q=Laskar%20Pelangi');
    check('FR-04', str_contains($r['body'], 'Laskar Pelangi') && !str_contains($r['body'], 'Atomic Habits'), 'pencarian judul gagal');
    $r = req('GET', 'pages/public/katalog.php?kategori=Fiksi');
    check('FR-04', $r['status'] === 200 && str_contains($r['body'], 'Laskar Pelangi'), 'filter kategori gagal');
    $r = req('GET', 'pages/public/katalog.php?jenis=digital');
    check('FR-04', $r['status'] === 200 && str_contains($r['body'], 'Atomic Habits'), 'filter jenis gagal');
    $asc = req('GET', 'pages/public/katalog.php?urut=judul_asc')['body'];
    $desc = req('GET', 'pages/public/katalog.php?urut=judul_desc')['body'];
    check('FR-04', $asc !== $desc && strpos($desc, 'Laskar Pelangi') < strpos($desc, 'Bumi Manusia'), 'urutan judul gagal');
    $r = req('GET', 'pages/public/katalog.php?urut=tidak_valid');
    check('FR-04', $r['body'] === $asc, 'whitelist urutan gagal');

    /* FR-05: Melihat detail buku */
    $r = req('GET', 'pages/public/detail.php?id=1');
    check('FR-05', $r['status'] === 200 && str_contains($r['body'], 'Laskar Pelangi') && str_contains($r['body'], 'Andrea Hirata'), 'detail buku gagal');
    $r = req('GET', 'pages/public/detail.php?id=999999');
    check('FR-05', $r['status'] === 404, 'id tidak ada bukan 404');

    /* FR-06: Membaca buku digital online */
    $r = req('GET', 'pages/public/ebook.php?id=1&mode=baca');
    check('FR-06', $r['status'] === 302 && str_contains($r['loc'], 'login.php'), 'tamu tidak diarahkan login');
    $r = req('GET', 'pages/public/ebook.php?id=1&mode=baca', [], 'warga');
    check('FR-06', $r['status'] === 200 && str_contains($r['body'], 'Baca Online') && str_contains($r['body'], 'mode=file'), 'reader gagal');
    $before = (int) col($pdo, 'SELECT COUNT(*) FROM unduhan_buku');
    $r = req('GET', 'pages/public/ebook.php?id=1&mode=file', [], 'warga');
    check('FR-06', $r['status'] === 200 && str_contains($r['ct'], 'application/pdf') && str_starts_with($r['body'], '%PDF'), 'stream inline gagal');
    check('FR-06', (int) col($pdo, 'SELECT COUNT(*) FROM unduhan_buku') === $before, 'mode=file mencatat unduhan');

    /* FR-07: Mengunduh buku digital */
    $r = req('GET', 'pages/public/ebook.php?id=1&mode=unduh');
    check('FR-07', $r['status'] === 302 && str_contains($r['loc'], 'login.php'), 'tamu bisa unduh');
    $before = (int) col($pdo, 'SELECT COUNT(*) FROM unduhan_buku');
    $r = req('GET', 'pages/public/ebook.php?id=1&mode=unduh', [], 'warga');
    check('FR-07', $r['status'] === 200 && str_contains($r['cd'], 'attachment') && str_starts_with($r['body'], '%PDF'), 'unduhan gagal');
    check('FR-07', (int) col($pdo, 'SELECT COUNT(*) FROM unduhan_buku') === $before + 1, 'audit unduhan tidak bertambah');
    check('FR-07', (int) col($pdo, 'SELECT jumlah_unduhan FROM buku_digital WHERE buku_id = 1') === $fx['unduh_no'] + 1, 'counter unduhan tidak bertambah');

    /* FR-08: Mengajukan peminjaman fisik */
    $rencana = date('Y-m-d', strtotime('+7 days'));
    $catatan = $tag . ' ajukan';
    $r = req('POST', 'pages/public/detail.php?id=1', [
        'aksi' => 'ajukan_peminjaman', 'buku_id' => 1, 'rencana_kembali' => $rencana, 'catatan' => $catatan,
    ], 'warga');
    check('FR-08', $r['status'] === 302 && $r['loc'] === 'detail.php?id=1', 'pengajuan gagal: ' . $r['status'] . ' ' . $r['loc']);
    $loan1Id = (int) col($pdo, 'SELECT id FROM peminjaman WHERE catatan LIKE :c ORDER BY id DESC LIMIT 1', ['c' => '%' . $tag . '%']);
    $fx['loan_ids'][] = $loan1Id;
    $kode1 = col($pdo, 'SELECT kode_peminjaman FROM peminjaman WHERE id = :id', ['id' => $loan1Id]);
    check('FR-08', $kode1 !== '' && col($pdo, 'SELECT status FROM peminjaman WHERE id = :id', ['id' => $loan1Id]) === 'diajukan', 'status pengajuan salah');
    check('FR-08', exists($pdo, 'detail_peminjaman', 'peminjaman_id', (string) $loan1Id), 'detail_peminjaman missing');
    check('FR-08', (int) col($pdo, 'SELECT COUNT(*) FROM log_aktivitas WHERE aktivitas = "ajukan_peminjaman" AND id > :f', ['f' => $fx['log_from']]) >= 1, 'log pengajuan missing');
    $countBefore = (int) col($pdo, 'SELECT COUNT(*) FROM peminjaman');
    req('POST', 'pages/public/detail.php?id=1', ['aksi' => 'ajukan_peminjaman', 'buku_id' => 1, 'rencana_kembali' => $rencana], 'warga');
    check('FR-08', (int) col($pdo, 'SELECT COUNT(*) FROM peminjaman') === $countBefore, 'duplikat aktif tidak ditolak');
    req('POST', 'pages/public/detail.php?id=6', ['aksi' => 'ajukan_peminjaman', 'buku_id' => 6, 'rencana_kembali' => $rencana], 'warga');
    check('FR-08', (int) col($pdo, 'SELECT COUNT(*) FROM peminjaman') === $countBefore, 'buku digital-only bisa dipinjam fisik');
    req('POST', 'pages/public/detail.php?id=6', ['aksi' => 'ajukan_peminjaman', 'buku_id' => 6, 'rencana_kembali' => date('Y-m-d', strtotime('-1 day'))], 'warga');
    check('FR-08', (int) col($pdo, 'SELECT COUNT(*) FROM peminjaman') === $countBefore, 'tanggal lalu diterima');
    $r = req('POST', 'pages/public/detail.php?id=1', ['aksi' => 'ajukan_peminjaman', 'buku_id' => 1, 'rencana_kembali' => $rencana], 'guest');
    check('FR-08', $r['status'] === 302 && str_contains($r['loc'], 'login.php'), 'tamu bisa mengajukan');

    /* FR-09: Riwayat & pembatalan */
    $r = req('GET', 'pages/app/riwayat.php', [], 'warga');
    check('FR-09', $r['status'] === 200 && str_contains($r['body'], $kode1), 'riwayat tidak memuat pengajuan');
    $r = req('GET', 'pages/app/riwayat.php?status=diajukan', [], 'warga');
    check('FR-09', str_contains($r['body'], $kode1), 'tab diajukan gagal');
    $r = req('GET', 'pages/app/riwayat.php?status=selesai', [], 'warga');
    check('FR-09', !str_contains($r['body'], $kode1), 'tab selesai bocor');
    $r = req('GET', 'pages/app/riwayat-detail.php?id=' . $loan1Id, [], 'warga');
    check('FR-09', $r['status'] === 200 && str_contains($r['body'], $kode1), 'detail transaksi gagal');
    $r = req('GET', 'pages/app/riwayat-detail.php?id=' . $loan1Id, [], 'guest');
    check('FR-09', $r['status'] === 302 && str_contains($r['loc'], 'login.php'), 'tamu bisa lihat detail');
    $r = req('POST', 'pages/app/riwayat.php', [
        'aksi' => 'batalkan', 'peminjaman_id' => $loan1Id, 'kembali' => 'riwayat', 'status' => 'diajukan', 'halaman' => 1,
    ], 'warga');
    check('FR-09', $r['status'] === 302 && str_contains($r['loc'], 'riwayat.php'), 'pembatalan gagal');
    check('FR-09', col($pdo, 'SELECT status FROM peminjaman WHERE id = :id', ['id' => $loan1Id]) === 'dibatalkan', 'status batal salah');

    /* FR-10: Login pengelola */
    $r = login('pengelola', 'pengelola@desabaca.id');
    check('FR-10', $r['status'] === 302 && $r['loc'] === '../pengelola/dashboard.php', 'login pengelola gagal');
    $r = login('bad', 'pengelola@desabaca.id', 'salah');
    check('FR-10', $r['status'] === 200 && str_contains($r['body'], 'Tidak dapat masuk'), 'password pengelola salah diterima');
    $r = req('GET', 'pages/pengelola/dashboard.php', [], 'warga');
    check('FR-10', $r['status'] === 302 && $r['loc'] === '../public/beranda.php', 'warga bisa buka dashboard pengelola');

    /* FR-11: Logout pengelola */
    $r = req('GET', 'pages/auth/logout.php', [], 'pengelola');
    check('FR-11', $r['status'] === 302 && $r['loc'] === 'login.php', 'logout pengelola gagal');
    $r = req('GET', 'pages/pengelola/dashboard.php', [], 'pengelola');
    check('FR-11', $r['status'] === 302 && str_contains($r['loc'], 'login.php'), 'session pengelola masih aktif');
    login('pengelola', 'pengelola@desabaca.id');

    $dash = req('GET', 'pages/pengelola/dashboard.php', [], 'pengelola')['body'];
    $tok = csrf($dash);
    $pPost = static fn (array $fields): array => req('POST', 'pages/pengelola/dashboard.php', csrf_form($fields, $tok), 'pengelola');

    $bookFields = static fn (string $judul, int $stok = 2): array => [
        'action' => 'create_book', 'judul' => $judul, 'penulis' => 'Penulis E2E',
        'kategori_id' => $kategoriId, 'tipe_akses' => 'keduanya', 'bahasa' => 'Indonesia',
        'jumlah_total' => $stok, 'jumlah_tersedia' => $stok, 'kondisi' => 'baik',
        'file_path' => 'storages/ebooks/panduan_bernapas_untuk_pemula.pdf',
        'format_file' => 'pdf', 'status_digital' => 'tersedia',
    ];

    /* FR-12: Melihat daftar buku pengelola */
    $r = req('GET', 'pages/pengelola/dashboard.php?tab=buku&q_buku=Laskar', [], 'pengelola');
    check('FR-12', $r['status'] === 200 && str_contains($r['body'], 'Laskar Pelangi'), 'daftar buku pengelola gagal');
    $r = req('GET', 'pages/pengelola/dashboard.php?tab=buku&akses=digital', [], 'pengelola');
    check('FR-12', $r['status'] === 200 && str_contains($r['body'], 'Atomic Habits'), 'filter akses gagal');

    /* FR-13: Menambahkan buku */
    $countBefore = (int) col($pdo, 'SELECT COUNT(*) FROM buku');
    $r = req('POST', 'pages/pengelola/dashboard.php', $bookFields($tag . '-E'), 'pengelola');
    check('FR-13', $r['status'] === 302, 'CSRF hilang tidak ditolak');
    check('FR-13', (int) col($pdo, 'SELECT COUNT(*) FROM buku') === $countBefore, 'create tanpa CSRF berhasil');
    $bad = $bookFields($tag . '-Bad');
    $bad['jumlah_tersedia'] = 9;
    $pPost($bad);
    check('FR-13', !exists($pdo, 'buku', 'judul', $tag . '-Bad'), 'stok tersedia > total diterima');

    $createdIds = [];
    foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G'] as $kode) {
        $pPost($bookFields($tag . '-' . $kode));
        $id = (int) col($pdo, 'SELECT id FROM buku WHERE judul = :j ORDER BY id DESC LIMIT 1', ['j' => $tag . '-' . $kode]);
        $createdIds[$kode] = $id;
    }
    $bookE = $createdIds['E'];
    check('FR-13', $bookE > 0 && exists($pdo, 'stok_buku', 'buku_id', (string) $bookE) && exists($pdo, 'buku_digital', 'buku_id', (string) $bookE), 'create_book tidak menyimpan stok/digital');
    $isbn = $tag . 'ISBN';
    $dup = $bookFields($tag . '-Dup');
    $dup['isbn'] = $isbn;
    $pPost($dup);
    $dup2 = $bookFields($tag . '-Dup2');
    $dup2['isbn'] = $isbn;
    $pPost($dup2);
    check('FR-13', !exists($pdo, 'buku', 'judul', $tag . '-Dup2'), 'ISBN duplikat diterima');

    /* FR-14: Mengubah buku */
    $upd = $bookFields($tag . '-E-UPDATE', 3);
    $upd['action'] = 'update_book';
    $upd['buku_id'] = $bookE;
    $r = $pPost($upd);
    check('FR-14', $r['status'] === 302 && col($pdo, 'SELECT judul FROM buku WHERE id = :id', ['id' => $bookE]) === $tag . '-E-UPDATE', 'update_book gagal');
    check('FR-14', col($pdo, 'SELECT jumlah_total FROM stok_buku WHERE buku_id = :id', ['id' => $bookE]) === '3', 'update stok gagal');

    /* FR-15: Menghapus buku */
    $r = $pPost(['action' => 'delete_book', 'buku_id' => $bookE]);
    check('FR-15', $r['status'] === 302 && !exists($pdo, 'buku', 'id', (string) $bookE), 'delete_book gagal');
    $pPost(['action' => 'delete_book', 'buku_id' => 1]);
    check('FR-15', exists($pdo, 'buku', 'id', '1'), 'buku dengan riwayat peminjaman bisa dihapus');

    /* FR-16: Melihat daftar peminjaman pengelola */
    $r = req('GET', 'pages/pengelola/dashboard.php?tab=peminjaman&status_pinjam=diajukan', [], 'pengelola');
    check('FR-16', $r['status'] === 200 && str_contains($r['body'], 'Menunggu'), 'daftar peminjaman pengelola gagal');

    /* Siapkan pengajuan warga untuk buku fixture (diproses di FR-17/18) */
    login('warga', $wargaEmail);
    $apply = static function (int $bookId) use ($tag): int {
        global $pdo, $fx;
        req('POST', 'pages/public/detail.php?id=' . $bookId, [
            'aksi' => 'ajukan_peminjaman', 'buku_id' => $bookId,
            'rencana_kembali' => date('Y-m-d', strtotime('+7 days')),
            'catatan' => $tag . ' proses',
        ], 'warga');
        $id = (int) col($pdo, 'SELECT id FROM peminjaman WHERE user_id = (SELECT id FROM users WHERE email = :e) ORDER BY id DESC LIMIT 1', ['e' => 'warga21@desabaca.id']);
        $fx['loan_ids'][] = $id;
        return $id;
    };
    $loanA = $apply($createdIds['A']);
    $pPost(['action' => 'setujui_peminjaman', 'peminjaman_id' => $loanA]);
    check('FR-17', col($pdo, 'SELECT status FROM peminjaman WHERE id = :id', ['id' => $loanA]) === 'disetujui', 'setujui gagal');
    check('FR-17', col($pdo, 'SELECT batas_ambil FROM peminjaman WHERE id = :id', ['id' => $loanA]) !== '', 'batas_ambil kosong');

    $loanB = $apply($createdIds['B']);
    $pPost(['action' => 'tolak_peminjaman', 'peminjaman_id' => $loanB, 'alasan_penolakan' => $tag . ' penuh']);
    check('FR-17', col($pdo, 'SELECT status FROM peminjaman WHERE id = :id', ['id' => $loanB]) === 'ditolak', 'tolak gagal');
    check('FR-17', str_contains(col($pdo, 'SELECT alasan_penolakan FROM peminjaman WHERE id = :id', ['id' => $loanB]), $tag), 'alasan penolakan tidak tersimpan');

    $loanC = $apply($createdIds['C']);
    req('POST', 'pages/pengelola/dashboard.php', ['action' => 'setujui_peminjaman', 'peminjaman_id' => $loanC], 'pengelola');
    check('FR-17', col($pdo, 'SELECT status FROM peminjaman WHERE id = :id', ['id' => $loanC]) === 'diajukan', 'CSRF hilang tidak ditolak');
    $pPost(['action' => 'setujui_peminjaman', 'peminjaman_id' => $loanC]);
    $stokSebelum = (int) col($pdo, 'SELECT jumlah_tersedia FROM stok_buku WHERE buku_id = :id', ['id' => $createdIds['C']]);
    $pPost(['action' => 'serahkan_buku', 'peminjaman_id' => $loanC]);
    check('FR-17', col($pdo, 'SELECT status FROM peminjaman WHERE id = :id', ['id' => $loanC]) === 'dipinjam', 'serahkan_buku gagal');
    check('FR-17', (int) col($pdo, 'SELECT jumlah_tersedia FROM stok_buku WHERE buku_id = :id', ['id' => $createdIds['C']]) === $stokSebelum - 1, 'stok tidak berkurang saat serah');
    $jatuhTempo = col($pdo, 'SELECT tanggal_jatuh_tempo FROM peminjaman WHERE id = :id', ['id' => $loanC]);

    $loanD = $apply($createdIds['D']);
    $pPost(['action' => 'setujui_peminjaman', 'peminjaman_id' => $loanD]);
    $pPost(['action' => 'batalkan_peminjaman', 'peminjaman_id' => $loanD]);
    check('FR-17', col($pdo, 'SELECT status FROM peminjaman WHERE id = :id', ['id' => $loanD]) === 'dibatalkan', 'batalkan pengajuan gagal');

    /* FR-18: Konfirmasi pengembalian + denda */
    $kembali = date('Y-m-d', strtotime($jatuhTempo . ' +2 days'));
    $r = $pPost([
        'action' => 'konfirmasi_pengembalian', 'peminjaman_id' => $loanC,
        'tanggal_kembali' => $kembali, 'kondisi_buku' => 'baik',
    ]);
    $ret = $pdo->query('SELECT * FROM pengembalian WHERE peminjaman_id = ' . (int) $loanC)->fetch();
    check('FR-18', $r['status'] === 302 && $ret !== false && (int) $ret['hari_terlambat'] === 2, 'hari terlambat salah');
    check('FR-18', $ret !== false && (int) $ret['denda'] === 2 * $dendaPerHari && $ret['status_denda'] === 'belum_dibayar', 'denda salah');
    check('FR-18', col($pdo, 'SELECT status FROM peminjaman WHERE id = :id', ['id' => $loanC]) === 'dikembalikan', 'status tidak dikembalikan');
    check('FR-18', (int) col($pdo, 'SELECT jumlah_tersedia FROM stok_buku WHERE buku_id = :id', ['id' => $createdIds['C']]) === $stokSebelum, 'stok tidak dikembalikan');

    /* FR-19: Login admin */
    $r = login('admin', 'admin@desabaca.id');
    check('FR-19', $r['status'] === 302 && $r['loc'] === '../admin/dashboard.php', 'login admin gagal');
    $r = login('bad', 'admin@desabaca.id', 'salah');
    check('FR-19', $r['status'] === 200 && str_contains($r['body'], 'Tidak dapat masuk'), 'password admin salah diterima');
    $r = req('GET', 'pages/admin/dashboard.php', [], 'pengelola');
    check('FR-19', $r['status'] === 302 && $r['loc'] === '../pengelola/dashboard.php', 'pengelola bisa buka dashboard admin');

    /* FR-20: Logout admin */
    $r = req('GET', 'pages/auth/logout.php', [], 'admin');
    check('FR-20', $r['status'] === 302 && $r['loc'] === 'login.php', 'logout admin gagal');
    $r = req('GET', 'pages/admin/dashboard.php', [], 'admin');
    check('FR-20', $r['status'] === 302 && str_contains($r['loc'], 'login.php'), 'session admin masih aktif');
    login('admin', 'admin@desabaca.id');

    $aDash = req('GET', 'pages/admin/dashboard.php', [], 'admin')['body'];
    $atok = csrf($aDash);
    $aPost = static fn (array $fields): array => req('POST', 'pages/admin/dashboard.php', csrf_form($fields, $atok), 'admin');

    /* FR-21: Melihat daftar pengguna */
    $users = admin_rows($aDash, 'pengguna');
    check('FR-21', count($users) >= 50 && in_array('warga@desabaca.id', array_column($users, 'sub'), true), 'daftar pengguna kosong');

    /* FR-22: Menambah pengguna */
    $email = strtolower($tag) . '@e2e.local';
    $countBefore = (int) col($pdo, 'SELECT COUNT(*) FROM users');
    $r = $aPost(['action' => 'tambah_pengguna', 'nama_lengkap' => $tag . ' User', 'email' => $email, 'role' => 'warga', 'status' => 'aktif', 'password' => 'password']);
    $newUserId = (int) col($pdo, 'SELECT id FROM users WHERE email = :e', ['e' => $email]);
    $fx['user_ids'][] = $newUserId;
    $hash = col($pdo, 'SELECT password FROM users WHERE id = :id', ['id' => $newUserId]);
    check('FR-22', $r['status'] === 302 && $newUserId > 0 && password_verify('password', $hash), 'tambah pengguna gagal');
    $aPost(['action' => 'tambah_pengguna', 'nama_lengkap' => 'Dup', 'email' => $email, 'role' => 'warga', 'status' => 'aktif', 'password' => 'password']);
    $aPost(['action' => 'tambah_pengguna', 'nama_lengkap' => 'Short', 'email' => strtolower($tag) . '-short@e2e.local', 'role' => 'warga', 'status' => 'aktif', 'password' => '123']);
    check('FR-22', (int) col($pdo, 'SELECT COUNT(*) FROM users') === $countBefore + 1, 'email duplikat / password pendek diterima');

    /* FR-23: Mengubah data pengguna */
    $r = $aPost(['action' => 'ubah_pengguna', 'id' => $newUserId, 'nama_lengkap' => $tag . ' Diubah', 'email' => $email, 'role' => 'warga', 'status' => 'aktif']);
    check('FR-23', $r['status'] === 302 && col($pdo, 'SELECT nama_lengkap FROM users WHERE id = :id', ['id' => $newUserId]) === $tag . ' Diubah', 'ubah pengguna gagal');
    $aPost(['action' => 'ubah_pengguna', 'id' => $adminId, 'nama_lengkap' => 'Administrator DesaBaca', 'email' => 'admin@desabaca.id', 'role' => 'warga', 'status' => 'aktif']);
    check('FR-23', col($pdo, 'SELECT role FROM users WHERE id = :id', ['id' => $adminId]) === 'admin', 'admin bisa menurunkan peran sendiri');

    /* FR-24: Menonaktifkan pengguna */
    $r = $aPost(['action' => 'nonaktifkan_pengguna', 'id' => $newUserId]);
    check('FR-24', $r['status'] === 302 && col($pdo, 'SELECT status FROM users WHERE id = :id', ['id' => $newUserId]) === 'nonaktif', 'nonaktifkan gagal');
    $r = login('new', $email);
    check('FR-24', $r['status'] === 200 && str_contains($r['body'], 'Tidak dapat masuk'), 'pengguna nonaktif masih bisa login');
    $aPost(['action' => 'nonaktifkan_pengguna', 'id' => $adminId]);
    check('FR-24', col($pdo, 'SELECT status FROM users WHERE id = :id', ['id' => $adminId]) === 'aktif', 'admin bisa menonaktifkan diri');

    /* FR-25: Cari pengguna */
    $r = req('GET', 'pages/admin/dashboard.php?q_pengguna=' . urlencode($email), [], 'admin');
    $rows = admin_rows($r['body'], 'pengguna');
    check('FR-25', count($rows) === 1 && $rows[0]['sub'] === $email, 'cari pengguna gagal');

    /* FR-26: Melihat daftar buku admin */
    $books = admin_rows($aDash, 'buku');
    check('FR-26', count($books) > 100 && in_array('Laskar Pelangi', array_column($books, 'name'), true), 'daftar buku admin kosong');

    /* FR-27: Menghapus buku admin */
    $r = $aPost(['action' => 'hapus_buku', 'id' => $createdIds['F']]);
    check('FR-27', $r['status'] === 302 && !exists($pdo, 'buku', 'id', (string) $createdIds['F']), 'hapus buku admin gagal');
    $aPost(['action' => 'hapus_buku', 'id' => 1]);
    check('FR-27', exists($pdo, 'buku', 'id', '1'), 'buku dengan riwayat bisa dihapus admin');

    /* FR-28: Cari buku admin */
    $r = req('GET', 'pages/admin/dashboard.php?q_buku=' . urlencode($tag . '-G'), [], 'admin');
    $rows = admin_rows($r['body'], 'buku');
    check('FR-28', count($rows) === 1 && $rows[0]['name'] === $tag . '-G', 'cari buku gagal');

    /* FR-29: Melihat daftar pengajuan admin */
    $loans = admin_rows($aDash, 'peminjaman');
    check('FR-29', count($loans) >= 100 && isset($loans[0]['cells'][0]) && str_starts_with((string) $loans[0]['cells'][0], 'PJM-'), 'daftar pengajuan admin kosong');
} finally {
    cleanup($pdo, $fx);
    foreach ($jars as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
}

$allOk = true;
for ($i = 1; $i <= 29; $i++) {
    $fr = sprintf('FR-%02d', $i);
    $errs = $failures[$fr] ?? [];
    if ($errs === []) {
        echo $fr . " PASS\n";
    } else {
        $allOk = false;
        echo $fr . ' FAIL (' . implode('; ', array_slice($errs, 0, 2)) . ")\n";
    }
}
echo $allOk ? "PASS\n" : "FAIL\n";
exit($allOk ? 0 : 1);
