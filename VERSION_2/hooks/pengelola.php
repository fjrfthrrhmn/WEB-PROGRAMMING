<?php
declare(strict_types=1);

/**
 * Logika data & aksi Dashboard Pengelola — kumpulan function PHP + PDO.
 *
 * Mencakup:
 *   FR-12 : Melihat daftar buku          -> pengelola_books()
 *   FR-13 : Menambahkan buku             -> pengelola_create_book()
 *   FR-14 : Mengubah buku                -> pengelola_update_book()
 *   FR-15 : Menghapus buku               -> pengelola_delete_book()
 *   FR-16 : Melihat daftar peminjaman    -> pengelola_loans()
 *   FR-17 : Proses pengajuan (setujui/tolak/serahkan/batalkan) -> pengelola_process_loan()
 *   FR-18 : Proses pengembalian buku     -> pengelola_process_return()
 *   + Pencarian, ringkasan KPI, pengaturan sistem, CSRF, dan flash message.
 */

/** Batas ukuran upload cover (2 MB) dan file buku digital (20 MB). */
const PENGELOLA_COVER_MAKS = 2 * 1024 * 1024;
const PENGELOLA_EBOOK_MAKS = 20 * 1024 * 1024;

/** Buat atau ambil token CSRF di session (proteksi form POST). */
function pengelola_csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/** Verifikasi token CSRF dari form POST. */
function pengelola_verify_csrf(?string $token): bool
{
    $stored = $_SESSION['csrf_token'] ?? '';

    return is_string($stored) && $stored !== '' && is_string($token) && hash_equals($stored, $token);
}

/** Simpan pesan flash di session (pola Post-Redirect-Get). */
function pengelola_set_flash(string $type, string $message): void
{
    $_SESSION['pengelola_flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/** Ambil lalu hapus pesan flash dari session. */
function pengelola_take_flash(): ?array
{
    if (!isset($_SESSION['pengelola_flash']) || !is_array($_SESSION['pengelola_flash'])) {
        return null;
    }

    $flash = $_SESSION['pengelola_flash'];
    unset($_SESSION['pengelola_flash']);

    return $flash;
}

/**
 * Ambil data perpustakaan yang dinaungi pengelola.
 * Jika users.perpustakaan_id NULL, fallback ke perpustakaan aktif pertama.
 */
function pengelola_perpustakaan(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT p.id, p.nama, p.alamat, p.desa, p.jam_operasional
           FROM users u
           JOIN perpustakaan p ON p.id = u.perpustakaan_id
          WHERE u.id = :uid
          LIMIT 1'
    );
    $stmt->execute(['uid' => $userId]);
    $row = $stmt->fetch();

    if ($row !== false) {
        return $row;
    }

    $fallback = $pdo->query(
        "SELECT id, nama, alamat, desa, jam_operasional
           FROM perpustakaan
          WHERE status = 'aktif'
          ORDER BY id ASC
          LIMIT 1"
    )->fetch();

    return $fallback !== false ? $fallback : null;
}

/** Ambil pengaturan sistem dalam bentuk array asosiatif kunci => nilai. */
function pengelola_settings(PDO $pdo): array
{
    $defaults = [
        'durasi_pinjam_hari'   => '7',
        'maks_buku_per_pinjam' => '3',
        'maks_pinjaman_aktif'  => '3',
        'batas_ambil_hari'     => '2',
        'denda_per_hari'       => '500',
    ];

    $stmt = $pdo->query('SELECT kunci, nilai FROM pengaturan_sistem');
    foreach ($stmt as $row) {
        if ($row['nilai'] !== null) {
            $defaults[$row['kunci']] = (string) $row['nilai'];
        }
    }

    return $defaults;
}

/** Daftar semua kategori buku untuk dropdown form & filter. */
function pengelola_categories(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT id, nama, slug FROM kategori ORDER BY nama ASC');

    return $stmt->fetchAll();
}

/** Ringkasan KPI untuk kartu statistik dashboard pengelola. */
function pengelola_stats(PDO $pdo, int $perpustakaanId): array
{
    $totalBuku = (int) $pdo->query('SELECT COUNT(*) FROM buku')->fetchColumn();
    $bukuDigital = (int) $pdo->query(
        "SELECT COUNT(*) FROM buku_digital WHERE status = 'tersedia'"
    )->fetchColumn();

    $stmtStok = $pdo->prepare(
        'SELECT COALESCE(SUM(jumlah_total), 0) AS total_eksemplar,
                COALESCE(SUM(jumlah_tersedia), 0) AS tersedia_eksemplar
           FROM stok_buku
          WHERE perpustakaan_id = :pid'
    );
    $stmtStok->execute(['pid' => $perpustakaanId]);
    $stok = $stmtStok->fetch() ?: ['total_eksemplar' => 0, 'tersedia_eksemplar' => 0];

    $stmtPinjam = $pdo->prepare(
        'SELECT status, COUNT(*) AS jumlah
           FROM peminjaman
          WHERE perpustakaan_id = :pid
          GROUP BY status'
    );
    $stmtPinjam->execute(['pid' => $perpustakaanId]);
    $perStatus = [];
    foreach ($stmtPinjam as $row) {
        $perStatus[$row['status']] = (int) $row['jumlah'];
    }

    return [
        'total_buku'         => $totalBuku,
        'buku_digital'       => $bukuDigital,
        'total_eksemplar'    => (int) $stok['total_eksemplar'],
        'tersedia_eksemplar' => (int) $stok['tersedia_eksemplar'],
        'menunggu'           => $perStatus['diajukan'] ?? 0,
        'disetujui'          => $perStatus['disetujui'] ?? 0,
        'dipinjam'           => ($perStatus['dipinjam'] ?? 0) + ($perStatus['terlambat'] ?? 0),
        'terlambat'          => $perStatus['terlambat'] ?? 0,
        'dikembalikan'       => $perStatus['dikembalikan'] ?? 0,
    ];
}

/**
 * FR-12 + Search: Daftar seluruh buku beserta stok fisik di perpustakaan ini
 * dan informasi file digitalnya.
 */
function pengelola_books(
    PDO $pdo,
    int $perpustakaanId,
    string $q = '',
    int $kategoriId = 0,
    string $tipeAkses = ''
): array {
    $sql = 'SELECT b.id, b.kategori_id, k.nama AS kategori_nama,
                   b.judul, b.penulis, b.penerbit, b.tahun_terbit,
                   b.isbn, b.bahasa, b.jumlah_halaman, b.deskripsi,
                   b.cover, b.tipe_akses, b.created_at,
                   COALESCE(s.jumlah_total, 0)    AS jumlah_total,
                   COALESCE(s.jumlah_tersedia, 0) AS jumlah_tersedia,
                   s.lokasi_rak,
                   COALESCE(s.kondisi, \'baik\')  AS kondisi,
                   bd.file_path,
                   COALESCE(bd.format_file, \'pdf\') AS format_file,
                   bd.ukuran_file,
                   COALESCE(bd.status, \'tersedia\') AS status_digital,
                   (SELECT COUNT(*) FROM detail_peminjaman dp WHERE dp.buku_id = b.id) AS total_dipinjam_riwayat
              FROM buku b
              JOIN kategori k ON k.id = b.kategori_id
              LEFT JOIN stok_buku s ON s.buku_id = b.id AND s.perpustakaan_id = :pid
              LEFT JOIN buku_digital bd ON bd.buku_id = b.id';

    $where  = [];
    $params = ['pid' => $perpustakaanId];

    if ($q !== '') {
        $where[] = '(b.judul LIKE :q1 OR b.penulis LIKE :q2 OR b.penerbit LIKE :q3
                     OR b.isbn LIKE :q4 OR k.nama LIKE :q5)';
        $like = '%' . $q . '%';
        $params += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like, 'q5' => $like];
    }

    if ($kategoriId > 0) {
        $where[] = 'b.kategori_id = :kategori_id';
        $params['kategori_id'] = $kategoriId;
    }

    if (in_array($tipeAkses, ['fisik', 'digital', 'keduanya'], true)) {
        $where[] = 'b.tipe_akses = :tipe_akses';
        $params['tipe_akses'] = $tipeAkses;
    }

    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= ' ORDER BY b.judul ASC, b.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/**
 * FR-12 + Paginasi server-side untuk tabel Kelola Buku pengelola.
 *
 * @return array{rows: array, total: int, page: int, per_page: int, total_pages: int}
 */
function pengelola_books_paginated(
    PDO $pdo,
    int $perpustakaanId,
    string $q = '',
    int $kategoriId = 0,
    string $tipeAkses = '',
    int $page = 1,
    int $perPage = 10
): array {
    $perPage = in_array($perPage, [10, 25, 50], true) ? $perPage : 10;
    $page    = max(1, $page);

    $where  = [];
    $params = [];

    if ($q !== '') {
        $where[] = '(b.judul LIKE :q1 OR b.penulis LIKE :q2 OR b.penerbit LIKE :q3
                     OR b.isbn LIKE :q4 OR k.nama LIKE :q5)';
        $like = '%' . $q . '%';
        $params += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like, 'q5' => $like];
    }

    if ($kategoriId > 0) {
        $where[] = 'b.kategori_id = :kategori_id';
        $params['kategori_id'] = $kategoriId;
    }

    if (in_array($tipeAkses, ['fisik', 'digital', 'keduanya'], true)) {
        $where[] = 'b.tipe_akses = :tipe_akses';
        $params['tipe_akses'] = $tipeAkses;
    }

    $whereSql = $where !== [] ? ' WHERE ' . implode(' AND ', $where) : '';

    $stmtCount = $pdo->prepare(
        'SELECT COUNT(*)
           FROM buku b
           JOIN kategori k ON k.id = b.kategori_id' . $whereSql
    );
    $stmtCount->execute($params);
    $total      = (int) $stmtCount->fetchColumn();
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page       = min($page, $totalPages);
    $offset     = ($page - 1) * $perPage;

    $sql = 'SELECT b.id, b.kategori_id, k.nama AS kategori_nama,
                   b.judul, b.penulis, b.penerbit, b.tahun_terbit,
                   b.isbn, b.bahasa, b.jumlah_halaman, b.deskripsi,
                   b.cover, b.tipe_akses, b.created_at,
                   COALESCE(s.jumlah_total, 0)    AS jumlah_total,
                   COALESCE(s.jumlah_tersedia, 0) AS jumlah_tersedia,
                   s.lokasi_rak,
                   COALESCE(s.kondisi, \'baik\')  AS kondisi,
                   bd.file_path,
                   COALESCE(bd.format_file, \'pdf\') AS format_file,
                   bd.ukuran_file,
                   COALESCE(bd.status, \'tersedia\') AS status_digital,
                   (SELECT COUNT(*) FROM detail_peminjaman dp WHERE dp.buku_id = b.id) AS total_dipinjam_riwayat
              FROM buku b
              JOIN kategori k ON k.id = b.kategori_id
              LEFT JOIN stok_buku s ON s.buku_id = b.id AND s.perpustakaan_id = :pid
              LEFT JOIN buku_digital bd ON bd.buku_id = b.id'
        . $whereSql
        . ' ORDER BY b.judul ASC, b.id DESC
            LIMIT :limit OFFSET :offset';

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':pid', $perpustakaanId, PDO::PARAM_INT);
    foreach ($params as $key => $val) {
        $stmt->bindValue(':' . $key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'rows'        => $stmt->fetchAll(),
        'total'       => $total,
        'page'        => $page,
        'per_page'    => $perPage,
        'total_pages' => $totalPages,
    ];
}

/**
 * Data ringkasan khusus tab Ringkasan (berbeda dari tabel penuh Kelola Buku).
 */
function pengelola_ringkasan(PDO $pdo, int $perpustakaanId): array
{
    $stmtUrgent = $pdo->prepare(
        "SELECT p.id, p.kode_peminjaman, p.status,
                p.tanggal_pengajuan, p.tanggal_pinjam, p.tanggal_jatuh_tempo, p.batas_ambil,
                p.catatan,
                u.nama_lengkap AS pemohon_nama,
                u.email        AS pemohon_email,
                COALESCE(GROUP_CONCAT(CONCAT(b.judul, ' (', dp.jumlah, ' eks)') ORDER BY dp.id SEPARATOR ', '), '(Buku tidak ditemukan)') AS daftar_buku,
                COALESCE(SUM(dp.jumlah), 0) AS total_eksemplar
           FROM peminjaman p
           JOIN users u ON u.id = p.user_id
           LEFT JOIN detail_peminjaman dp ON dp.peminjaman_id = p.id
           LEFT JOIN buku b ON b.id = dp.buku_id
          WHERE p.perpustakaan_id = :pid
            AND p.status IN ('terlambat', 'diajukan', 'disetujui')
          GROUP BY p.id, p.kode_peminjaman, p.status,
                   p.tanggal_pengajuan, p.tanggal_pinjam, p.tanggal_jatuh_tempo, p.batas_ambil,
                   p.catatan, u.nama_lengkap, u.email
          ORDER BY FIELD(p.status, 'terlambat', 'diajukan', 'disetujui'), p.tanggal_pengajuan DESC, p.id DESC
          LIMIT 6"
    );
    $stmtUrgent->execute(['pid' => $perpustakaanId]);
    $perluTindakan = $stmtUrgent->fetchAll();

    $stmtTerbaru = $pdo->prepare(
        'SELECT b.id, b.judul, b.penulis, b.cover, b.tipe_akses, k.nama AS kategori_nama,
                COALESCE(s.jumlah_tersedia, 0) AS jumlah_tersedia,
                COALESCE(s.jumlah_total, 0) AS jumlah_total
           FROM buku b
           JOIN kategori k ON k.id = b.kategori_id
           LEFT JOIN stok_buku s ON s.buku_id = b.id AND s.perpustakaan_id = :pid
          ORDER BY b.id DESC
          LIMIT 5'
    );
    $stmtTerbaru->execute(['pid' => $perpustakaanId]);
    $bukuTerbaru = $stmtTerbaru->fetchAll();

    $stmtMenipis = $pdo->prepare(
        'SELECT b.id, b.kategori_id, b.judul, b.penulis, b.penerbit, b.tahun_terbit,
                b.isbn, b.bahasa, b.jumlah_halaman, b.deskripsi, b.cover, b.tipe_akses,
                k.nama AS kategori_nama,
                s.jumlah_total, s.jumlah_tersedia, s.lokasi_rak, s.kondisi,
                bd.file_path, COALESCE(bd.format_file, \'pdf\') AS format_file,
                bd.ukuran_file, COALESCE(bd.status, \'tersedia\') AS status_digital
           FROM stok_buku s
           JOIN buku b ON b.id = s.buku_id
           JOIN kategori k ON k.id = b.kategori_id
           LEFT JOIN buku_digital bd ON bd.buku_id = b.id
          WHERE s.perpustakaan_id = :pid
            AND s.jumlah_tersedia <= 1
          ORDER BY s.jumlah_tersedia ASC, b.judul ASC
          LIMIT 5'
    );
    $stmtMenipis->execute(['pid' => $perpustakaanId]);
    $stokMenipis = $stmtMenipis->fetchAll();

    return [
        'perlu_tindakan' => $perluTindakan,
        'buku_terbaru'   => $bukuTerbaru,
        'stok_menipis'   => $stokMenipis,
    ];
}

/** Daftar nomor halaman berjendela (dengan '...') agar tombol paginasi tidak pernah melebar keluar card. */
function pengelola_page_window(int $page, int $totalPages): array
{
    if ($totalPages <= 7) {
        return range(1, max(1, $totalPages));
    }

    $items = [1];
    $start = max(2, $page - 1);
    $end   = min($totalPages - 1, $page + 1);

    if ($page <= 3) {
        $start = 2;
        $end   = 4;
    } elseif ($page >= $totalPages - 2) {
        $start = $totalPages - 3;
        $end   = $totalPages - 1;
    }

    if ($start > 2) {
        $items[] = '...';
    }
    for ($p = $start; $p <= $end; $p++) {
        $items[] = $p;
    }
    if ($end < $totalPages - 1) {
        $items[] = '...';
    }
    $items[] = $totalPages;

    return $items;
}

/** Upload gambar cover buku ke VERSION_2/assets/books/ (JPG/PNG/WebP, maks 2 MB). */
function pengelola_upload_cover(?array $file): array
{
    if ($file === null || !isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'error' => null];
    }

    $err = (int) $file['error'];
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'error' => 'Ukuran file cover maksimal 2 MB.'];
    }
    if ($err !== UPLOAD_ERR_OK) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'error' => 'Upload cover gagal. Silakan coba lagi.'];
    }

    $tmp  = (string) ($file['tmp_name'] ?? '');
    $size = (int) ($file['size'] ?? 0);
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'error' => 'File cover tidak valid.'];
    }
    if ($size <= 0 || $size > PENGELOLA_COVER_MAKS) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'error' => 'Ukuran file cover harus antara 1 byte hingga 2 MB.'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = $finfo !== false ? (string) finfo_file($finfo, $tmp) : '';
    if ($finfo !== false) {
        finfo_close($finfo);
    }

    $mimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($mimeToExt[$mime])) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'error' => 'Format cover harus JPG, PNG, atau WebP.'];
    }

    $dir = __DIR__ . '/../assets/books';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'error' => 'Folder penyimpanan cover tidak tersedia.'];
    }

    $filename = 'cover_' . date('YmdHis') . '_' . bin2hex(random_bytes(8)) . '.' . $mimeToExt[$mime];
    $dest     = $dir . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($tmp, $dest)) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'error' => 'Gagal menyimpan file cover di server.'];
    }

    return [
        'uploaded' => true,
        'path'     => 'assets/books/' . $filename,
        'abs_path' => $dest,
        'error'    => null,
    ];
}

/** Upload file buku digital ke VERSION_2/storages/ebooks/ (PDF/EPUB/MOBI, maks 20 MB). */
function pengelola_upload_ebook(?array $file, string $judul = ''): array
{
    if ($file === null || !isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'format' => null, 'size_kb' => null, 'error' => null];
    }

    $err = (int) $file['error'];
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'format' => null, 'size_kb' => null, 'error' => 'Ukuran file buku digital maksimal 20 MB.'];
    }
    if ($err !== UPLOAD_ERR_OK) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'format' => null, 'size_kb' => null, 'error' => 'Upload file buku digital gagal. Silakan coba lagi.'];
    }

    $tmp      = (string) ($file['tmp_name'] ?? '');
    $size     = (int) ($file['size'] ?? 0);
    $origName = (string) ($file['name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'format' => null, 'size_kb' => null, 'error' => 'File buku digital tidak valid.'];
    }
    if ($size <= 0 || $size > PENGELOLA_EBOOK_MAKS) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'format' => null, 'size_kb' => null, 'error' => 'Ukuran file buku digital maksimal 20 MB.'];
    }

    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, ['pdf', 'epub', 'mobi'], true)) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'format' => null, 'size_kb' => null, 'error' => 'Format file buku digital harus PDF, EPUB, atau MOBI.'];
    }

    $head = (string) file_get_contents($tmp, false, null, 0, 16);
    if ($ext === 'pdf' && !str_starts_with($head, '%PDF-')) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'format' => null, 'size_kb' => null, 'error' => 'Isi file bukan dokumen PDF yang valid.'];
    }
    if ($ext === 'epub' && !str_starts_with($head, 'PK')) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'format' => null, 'size_kb' => null, 'error' => 'Isi file bukan dokumen EPUB yang valid.'];
    }
    if ($ext === 'mobi' && preg_match('/^\s*(<\?php|<html|<script|<!doctype)/i', $head)) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'format' => null, 'size_kb' => null, 'error' => 'Isi file MOBI tidak valid.'];
    }

    $dir = __DIR__ . '/../storages/ebooks';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'format' => null, 'size_kb' => null, 'error' => 'Folder penyimpanan ebook tidak tersedia.'];
    }

    $slug = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', $judul !== '' ? $judul : pathinfo($origName, PATHINFO_FILENAME)), '_'));
    $slug = substr($slug !== '' ? $slug : 'buku', 0, 40);
    $filename = 'ebook_' . $slug . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $dest     = $dir . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($tmp, $dest)) {
        return ['uploaded' => false, 'path' => null, 'abs_path' => null, 'format' => null, 'size_kb' => null, 'error' => 'Gagal menyimpan file buku digital di server.'];
    }

    return [
        'uploaded' => true,
        'path'     => 'storages/ebooks/' . $filename,
        'abs_path' => $dest,
        'format'   => $ext,
        'size_kb'  => max(1, (int) ceil($size / 1024)),
        'error'    => null,
    ];
}

/** Hapus file hasil upload sebelumnya secara aman di dalam direktori yang diizinkan. */
function pengelola_hapus_file_aman(?string $relPath, string $allowedDirRel, string $prefix): void
{
    if ($relPath === null || trim($relPath) === '') {
        return;
    }

    $baseName = basename($relPath);
    if (!str_starts_with($baseName, $prefix)) {
        return;
    }

    $root = realpath(__DIR__ . '/../' . trim($allowedDirRel, '/'));
    $full = realpath(__DIR__ . '/../' . ltrim($relPath, '/'));
    if ($root !== false && $full !== false && is_file($full) && str_starts_with($full, $root . DIRECTORY_SEPARATOR)) {
        @unlink($full);
    }
}

/** Validasi & normalisasi input form buku (dipakai untuk Create & Update). */
function pengelola_validate_book_input(array $input): array
{
    $judul       = trim((string) ($input['judul'] ?? ''));
    $penulis     = trim((string) ($input['penulis'] ?? ''));
    $kategoriId  = (int) ($input['kategori_id'] ?? 0);
    $penerbit    = trim((string) ($input['penerbit'] ?? ''));
    $tahunRaw    = trim((string) ($input['tahun_terbit'] ?? ''));
    $isbn        = trim((string) ($input['isbn'] ?? ''));
    $bahasa      = trim((string) ($input['bahasa'] ?? ''));
    $halamanRaw  = trim((string) ($input['jumlah_halaman'] ?? ''));
    $deskripsi   = trim((string) ($input['deskripsi'] ?? ''));
    $cover       = trim((string) ($input['cover'] ?? ''));
    $tipeAkses   = trim((string) ($input['tipe_akses'] ?? 'fisik'));

    $jumlahTotal    = max(0, (int) ($input['jumlah_total'] ?? 0));
    $tersediaRaw    = trim((string) ($input['jumlah_tersedia'] ?? ''));
    $jumlahTersedia = $tersediaRaw === '' ? $jumlahTotal : max(0, (int) $tersediaRaw);
    $lokasiRak      = trim((string) ($input['lokasi_rak'] ?? ''));
    $kondisi        = trim((string) ($input['kondisi'] ?? 'baik'));

    $filePath       = trim((string) ($input['file_path'] ?? ''));
    $formatFile     = trim((string) ($input['format_file'] ?? 'pdf'));
    $ukuranRaw      = trim((string) ($input['ukuran_file'] ?? ''));
    $statusDigital  = trim((string) ($input['status_digital'] ?? 'tersedia'));

    if ($judul === '') {
        return ['error' => 'Judul buku wajib diisi.'];
    }
    if (mb_strlen($judul) > 255) {
        return ['error' => 'Judul buku maksimal 255 karakter.'];
    }
    if ($penulis === '') {
        return ['error' => 'Nama penulis wajib diisi.'];
    }
    if ($kategoriId <= 0) {
        return ['error' => 'Kategori buku wajib dipilih.'];
    }
    if (!in_array($tipeAkses, ['fisik', 'digital', 'keduanya'], true)) {
        return ['error' => 'Tipe akses buku tidak valid.'];
    }

    $tahunTerbit = null;
    if ($tahunRaw !== '') {
        $t = (int) $tahunRaw;
        if ($t < 1901 || $t > 2155) {
            return ['error' => 'Tahun terbit harus antara 1901 hingga 2155.'];
        }
        $tahunTerbit = $t;
    }

    $jumlahHalaman = null;
    if ($halamanRaw !== '') {
        $h = (int) $halamanRaw;
        if ($h <= 0 || $h > 65535) {
            return ['error' => 'Jumlah halaman harus lebih dari 0.'];
        }
        $jumlahHalaman = $h;
    }

    if (!in_array($kondisi, ['baik', 'rusak_ringan', 'rusak_berat'], true)) {
        $kondisi = 'baik';
    }
    if (!in_array($formatFile, ['pdf', 'epub', 'mobi'], true)) {
        $formatFile = 'pdf';
    }
    if (!in_array($statusDigital, ['tersedia', 'tidak_tersedia'], true)) {
        $statusDigital = 'tersedia';
    }

    $ukuranFile = null;
    if ($ukuranRaw !== '') {
        $u = (int) $ukuranRaw;
        if ($u > 0) {
            $ukuranFile = $u;
        }
    }

    if ($tipeAkses === 'fisik' || $tipeAkses === 'keduanya') {
        if ($jumlahTersedia > $jumlahTotal) {
            return ['error' => 'Stok tersedia tidak boleh melebihi total stok fisik.'];
        }
    }

    if ($tipeAkses === 'digital' || $tipeAkses === 'keduanya') {
        if ($filePath === '') {
            return ['error' => 'Upload file buku digital (PDF/EPUB/MOBI) atau isi path file terlebih dahulu.'];
        }
    }

    return [
        'error' => null,
        'data'  => [
            'kategori_id'     => $kategoriId,
            'judul'           => $judul,
            'penulis'         => $penulis,
            'penerbit'        => $penerbit !== '' ? $penerbit : null,
            'tahun_terbit'    => $tahunTerbit,
            'isbn'            => $isbn !== '' ? $isbn : null,
            'bahasa'          => $bahasa !== '' ? $bahasa : 'Indonesia',
            'jumlah_halaman'  => $jumlahHalaman,
            'deskripsi'       => $deskripsi !== '' ? $deskripsi : null,
            'cover'           => $cover !== '' ? $cover : null,
            'tipe_akses'      => $tipeAkses,
            'jumlah_total'    => $jumlahTotal,
            'jumlah_tersedia' => $jumlahTersedia,
            'lokasi_rak'      => $lokasiRak !== '' ? $lokasiRak : null,
            'kondisi'         => $kondisi,
            'file_path'       => $filePath,
            'format_file'     => $formatFile,
            'ukuran_file'     => $ukuranFile,
            'status_digital'  => $statusDigital,
        ],
    ];
}

/** Catat aktivitas pengelola ke tabel log_aktivitas. */
function pengelola_log(PDO $pdo, int $userId, string $aktivitas, string $deskripsi): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO log_aktivitas (user_id, aktivitas, deskripsi, ip_address)
         VALUES (:uid, :akt, :desk, :ip)'
    );
    $stmt->execute([
        'uid'  => $userId,
        'akt'  => $aktivitas,
        'desk' => $deskripsi,
        'ip'   => $_SERVER['REMOTE_ADDR'] ?? null,
    ]);
}

/**
 * FR-13: Menambahkan buku baru (termasuk upload cover, stok fisik, dan/atau file digital).
 *
 * @return array{ok: bool, message: string, id?: int}
 */
function pengelola_create_book(
    PDO $pdo,
    int $pengelolaId,
    int $perpustakaanId,
    array $input,
    array $files = []
): array {
    $coverUpload = pengelola_upload_cover($files['cover_file'] ?? null);
    if ($coverUpload['error'] !== null) {
        return ['ok' => false, 'message' => $coverUpload['error']];
    }

    $tipeRaw     = trim((string) ($input['tipe_akses'] ?? 'fisik'));
    $ebookUpload = ['uploaded' => false, 'path' => null, 'abs_path' => null, 'format' => null, 'size_kb' => null, 'error' => null];
    if ($tipeRaw === 'digital' || $tipeRaw === 'keduanya') {
        $ebookUpload = pengelola_upload_ebook($files['digital_file'] ?? null, trim((string) ($input['judul'] ?? '')));
        if ($ebookUpload['error'] !== null) {
            if ($coverUpload['abs_path'] !== null && is_file($coverUpload['abs_path'])) {
                @unlink($coverUpload['abs_path']);
            }
            return ['ok' => false, 'message' => $ebookUpload['error']];
        }
    }

    $cleanupNewFiles = static function () use ($coverUpload, $ebookUpload): void {
        if ($coverUpload['abs_path'] !== null && is_file($coverUpload['abs_path'])) {
            @unlink($coverUpload['abs_path']);
        }
        if ($ebookUpload['abs_path'] !== null && is_file($ebookUpload['abs_path'])) {
            @unlink($ebookUpload['abs_path']);
        }
    };

    if ($coverUpload['uploaded']) {
        $input['cover'] = $coverUpload['path'];
    }
    if ($ebookUpload['uploaded']) {
        $input['file_path']   = $ebookUpload['path'];
        $input['format_file'] = $ebookUpload['format'];
        $input['ukuran_file'] = (string) $ebookUpload['size_kb'];
    }

    $validated = pengelola_validate_book_input($input);
    if ($validated['error'] !== null) {
        $cleanupNewFiles();
        return ['ok' => false, 'message' => $validated['error']];
    }

    $d = $validated['data'];

    // Pastikan kategori ada.
    $chkKat = $pdo->prepare('SELECT id FROM kategori WHERE id = :id LIMIT 1');
    $chkKat->execute(['id' => $d['kategori_id']]);
    if ($chkKat->fetch() === false) {
        $cleanupNewFiles();
        return ['ok' => false, 'message' => 'Kategori yang dipilih tidak ditemukan.'];
    }

    // Cek duplikat ISBN bila diisi.
    if ($d['isbn'] !== null) {
        $chkIsbn = $pdo->prepare('SELECT id FROM buku WHERE isbn = :isbn LIMIT 1');
        $chkIsbn->execute(['isbn' => $d['isbn']]);
        if ($chkIsbn->fetch() !== false) {
            $cleanupNewFiles();
            return ['ok' => false, 'message' => 'ISBN sudah terdaftar pada buku lain.'];
        }
    }

    $pdo->beginTransaction();
    try {
        $stmtBuku = $pdo->prepare(
            'INSERT INTO buku
                (kategori_id, judul, penulis, penerbit, tahun_terbit, isbn,
                 bahasa, jumlah_halaman, deskripsi, cover, tipe_akses, created_by)
             VALUES
                (:kategori_id, :judul, :penulis, :penerbit, :tahun_terbit, :isbn,
                 :bahasa, :jumlah_halaman, :deskripsi, :cover, :tipe_akses, :created_by)'
        );
        $stmtBuku->execute([
            'kategori_id'    => $d['kategori_id'],
            'judul'          => $d['judul'],
            'penulis'        => $d['penulis'],
            'penerbit'       => $d['penerbit'],
            'tahun_terbit'   => $d['tahun_terbit'],
            'isbn'           => $d['isbn'],
            'bahasa'         => $d['bahasa'],
            'jumlah_halaman' => $d['jumlah_halaman'],
            'deskripsi'      => $d['deskripsi'],
            'cover'          => $d['cover'],
            'tipe_akses'     => $d['tipe_akses'],
            'created_by'     => $pengelolaId,
        ]);

        $bukuId = (int) $pdo->lastInsertId();

        if ($d['tipe_akses'] === 'fisik' || $d['tipe_akses'] === 'keduanya') {
            $stmtStok = $pdo->prepare(
                'INSERT INTO stok_buku
                    (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak, kondisi)
                 VALUES
                    (:pid, :bid, :total, :tersedia, :rak, :kondisi)'
            );
            $stmtStok->execute([
                'pid'      => $perpustakaanId,
                'bid'      => $bukuId,
                'total'    => $d['jumlah_total'],
                'tersedia' => $d['jumlah_tersedia'],
                'rak'      => $d['lokasi_rak'],
                'kondisi'  => $d['kondisi'],
            ]);
        }

        if ($d['tipe_akses'] === 'digital' || $d['tipe_akses'] === 'keduanya') {
            $stmtDig = $pdo->prepare(
                'INSERT INTO buku_digital
                    (buku_id, file_path, format_file, ukuran_file, status)
                 VALUES
                    (:bid, :path, :fmt, :size, :status)'
            );
            $stmtDig->execute([
                'bid'    => $bukuId,
                'path'   => $d['file_path'],
                'fmt'    => $d['format_file'],
                'size'   => $d['ukuran_file'],
                'status' => $d['status_digital'],
            ]);
        }

        pengelola_log($pdo, $pengelolaId, 'tambah_buku', 'Menambahkan buku "' . $d['judul'] . '" (ID #' . $bukuId . ')');
        $pdo->commit();

        return ['ok' => true, 'message' => 'Buku "' . $d['judul'] . '" berhasil ditambahkan.', 'id' => $bukuId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $cleanupNewFiles();
        return ['ok' => false, 'message' => 'Gagal menambahkan buku: ' . $e->getMessage()];
    }
}

/**
 * FR-14: Mengubah informasi buku (termasuk upload cover, stok fisik, dan/atau file digital).
 *
 * @return array{ok: bool, message: string}
 */
function pengelola_update_book(
    PDO $pdo,
    int $pengelolaId,
    int $perpustakaanId,
    int $bukuId,
    array $input,
    array $files = []
): array {
    if ($bukuId <= 0) {
        return ['ok' => false, 'message' => 'ID buku tidak valid.'];
    }

    $chkBuku = $pdo->prepare(
        'SELECT b.id, b.judul, b.cover, bd.file_path
           FROM buku b
           LEFT JOIN buku_digital bd ON bd.buku_id = b.id
          WHERE b.id = :id
          LIMIT 1'
    );
    $chkBuku->execute(['id' => $bukuId]);
    $existing = $chkBuku->fetch();
    if ($existing === false) {
        return ['ok' => false, 'message' => 'Buku tidak ditemukan.'];
    }

    $coverUpload = pengelola_upload_cover($files['cover_file'] ?? null);
    if ($coverUpload['error'] !== null) {
        return ['ok' => false, 'message' => $coverUpload['error']];
    }

    $tipeRaw     = trim((string) ($input['tipe_akses'] ?? 'fisik'));
    $ebookUpload = ['uploaded' => false, 'path' => null, 'abs_path' => null, 'format' => null, 'size_kb' => null, 'error' => null];
    if ($tipeRaw === 'digital' || $tipeRaw === 'keduanya') {
        $ebookUpload = pengelola_upload_ebook($files['digital_file'] ?? null, trim((string) ($input['judul'] ?? $existing['judul'])));
        if ($ebookUpload['error'] !== null) {
            if ($coverUpload['abs_path'] !== null && is_file($coverUpload['abs_path'])) {
                @unlink($coverUpload['abs_path']);
            }
            return ['ok' => false, 'message' => $ebookUpload['error']];
        }
    }

    $cleanupNewFiles = static function () use ($coverUpload, $ebookUpload): void {
        if ($coverUpload['abs_path'] !== null && is_file($coverUpload['abs_path'])) {
            @unlink($coverUpload['abs_path']);
        }
        if ($ebookUpload['abs_path'] !== null && is_file($ebookUpload['abs_path'])) {
            @unlink($ebookUpload['abs_path']);
        }
    };

    $hapusCover = !empty($input['hapus_cover']);
    if ($coverUpload['uploaded']) {
        $input['cover'] = $coverUpload['path'];
    } elseif ($hapusCover) {
        $input['cover'] = '';
    } elseif (!array_key_exists('cover', $input)) {
        $input['cover'] = (string) ($existing['cover'] ?? '');
    }

    if ($ebookUpload['uploaded']) {
        $input['file_path']   = $ebookUpload['path'];
        $input['format_file'] = $ebookUpload['format'];
        $input['ukuran_file'] = (string) $ebookUpload['size_kb'];
    } elseif (trim((string) ($input['file_path'] ?? '')) === '' && !empty($existing['file_path'])) {
        $input['file_path'] = (string) $existing['file_path'];
    }

    $validated = pengelola_validate_book_input($input);
    if ($validated['error'] !== null) {
        $cleanupNewFiles();
        return ['ok' => false, 'message' => $validated['error']];
    }

    $d = $validated['data'];

    $chkKat = $pdo->prepare('SELECT id FROM kategori WHERE id = :id LIMIT 1');
    $chkKat->execute(['id' => $d['kategori_id']]);
    if ($chkKat->fetch() === false) {
        $cleanupNewFiles();
        return ['ok' => false, 'message' => 'Kategori yang dipilih tidak ditemukan.'];
    }

    if ($d['isbn'] !== null) {
        $chkIsbn = $pdo->prepare('SELECT id FROM buku WHERE isbn = :isbn AND id <> :id LIMIT 1');
        $chkIsbn->execute(['isbn' => $d['isbn'], 'id' => $bukuId]);
        if ($chkIsbn->fetch() !== false) {
            $cleanupNewFiles();
            return ['ok' => false, 'message' => 'ISBN sudah digunakan oleh buku lain.'];
        }
    }

    $pdo->beginTransaction();
    try {
        $stmtUpdate = $pdo->prepare(
            'UPDATE buku
                SET kategori_id    = :kategori_id,
                    judul          = :judul,
                    penulis        = :penulis,
                    penerbit       = :penerbit,
                    tahun_terbit   = :tahun_terbit,
                    isbn           = :isbn,
                    bahasa         = :bahasa,
                    jumlah_halaman = :jumlah_halaman,
                    deskripsi      = :deskripsi,
                    cover          = :cover,
                    tipe_akses     = :tipe_akses
              WHERE id = :id'
        );
        $stmtUpdate->execute([
            'kategori_id'    => $d['kategori_id'],
            'judul'          => $d['judul'],
            'penulis'        => $d['penulis'],
            'penerbit'       => $d['penerbit'],
            'tahun_terbit'   => $d['tahun_terbit'],
            'isbn'           => $d['isbn'],
            'bahasa'         => $d['bahasa'],
            'jumlah_halaman' => $d['jumlah_halaman'],
            'deskripsi'      => $d['deskripsi'],
            'cover'          => $d['cover'],
            'tipe_akses'     => $d['tipe_akses'],
            'id'             => $bukuId,
        ]);

        // Sinkronisasi stok fisik di perpustakaan pengelola.
        if ($d['tipe_akses'] === 'fisik' || $d['tipe_akses'] === 'keduanya') {
            $stmtStok = $pdo->prepare(
                'INSERT INTO stok_buku
                    (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak, kondisi)
                 VALUES
                    (:pid, :bid, :total, :tersedia, :rak, :kondisi)
                 ON DUPLICATE KEY UPDATE
                    jumlah_total    = VALUES(jumlah_total),
                    jumlah_tersedia = VALUES(jumlah_tersedia),
                    lokasi_rak      = VALUES(lokasi_rak),
                    kondisi         = VALUES(kondisi)'
            );
            $stmtStok->execute([
                'pid'      => $perpustakaanId,
                'bid'      => $bukuId,
                'total'    => $d['jumlah_total'],
                'tersedia' => $d['jumlah_tersedia'],
                'rak'      => $d['lokasi_rak'],
                'kondisi'  => $d['kondisi'],
            ]);
        } else {
            $pdo->prepare('DELETE FROM stok_buku WHERE perpustakaan_id = :pid AND buku_id = :bid')
                ->execute(['pid' => $perpustakaanId, 'bid' => $bukuId]);
        }

        // Sinkronisasi buku digital.
        if ($d['tipe_akses'] === 'digital' || $d['tipe_akses'] === 'keduanya') {
            $stmtDig = $pdo->prepare(
                'INSERT INTO buku_digital
                    (buku_id, file_path, format_file, ukuran_file, status)
                 VALUES
                    (:bid, :path, :fmt, :size, :status)
                 ON DUPLICATE KEY UPDATE
                    file_path   = VALUES(file_path),
                    format_file = VALUES(format_file),
                    ukuran_file = VALUES(ukuran_file),
                    status      = VALUES(status)'
            );
            $stmtDig->execute([
                'bid'    => $bukuId,
                'path'   => $d['file_path'],
                'fmt'    => $d['format_file'],
                'size'   => $d['ukuran_file'],
                'status' => $d['status_digital'],
            ]);
        } else {
            $pdo->prepare("UPDATE buku_digital SET status = 'tidak_tersedia' WHERE buku_id = :bid")
                ->execute(['bid' => $bukuId]);
        }

        pengelola_log($pdo, $pengelolaId, 'ubah_buku', 'Mengubah buku "' . $d['judul'] . '" (ID #' . $bukuId . ')');
        $pdo->commit();

        if (($coverUpload['uploaded'] || $hapusCover) && !empty($existing['cover'])) {
            pengelola_hapus_file_aman((string) $existing['cover'], 'assets/books', 'cover_');
        }
        if ($ebookUpload['uploaded'] && !empty($existing['file_path'])) {
            pengelola_hapus_file_aman((string) $existing['file_path'], 'storages/ebooks', 'ebook_');
        }

        return ['ok' => true, 'message' => 'Perubahan pada buku "' . $d['judul'] . '" berhasil disimpan.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $cleanupNewFiles();
        return ['ok' => false, 'message' => 'Gagal menyimpan perubahan buku: ' . $e->getMessage()];
    }
}

/**
 * FR-15: Menghapus data buku yang tidak diperlukan.
 * Menolak secara aman jika buku masih tercatat pada riwayat peminjaman (ON DELETE RESTRICT).
 *
 * @return array{ok: bool, message: string}
 */
function pengelola_delete_book(PDO $pdo, int $pengelolaId, int $bukuId): array
{
    if ($bukuId <= 0) {
        return ['ok' => false, 'message' => 'ID buku tidak valid.'];
    }

    $stmtBuku = $pdo->prepare('SELECT id, judul FROM buku WHERE id = :id LIMIT 1');
    $stmtBuku->execute(['id' => $bukuId]);
    $buku = $stmtBuku->fetch();

    if ($buku === false) {
        return ['ok' => false, 'message' => 'Buku tidak ditemukan atau sudah dihapus.'];
    }

    $stmtRef = $pdo->prepare('SELECT COUNT(*) FROM detail_peminjaman WHERE buku_id = :id');
    $stmtRef->execute(['id' => $bukuId]);
    if ((int) $stmtRef->fetchColumn() > 0) {
        return [
            'ok'      => false,
            'message' => 'Buku "' . $buku['judul'] . '" tidak dapat dihapus karena masih tercatat dalam riwayat peminjaman.',
        ];
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM buku WHERE id = :id')->execute(['id' => $bukuId]);
        pengelola_log($pdo, $pengelolaId, 'hapus_buku', 'Menghapus buku "' . $buku['judul'] . '" (ID #' . $bukuId . ')');
        $pdo->commit();

        return ['ok' => true, 'message' => 'Buku "' . $buku['judul'] . '" berhasil dihapus.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'message' => 'Gagal menghapus buku: ' . $e->getMessage()];
    }
}

/**
 * FR-16 + Search: Daftar pengajuan & transaksi peminjaman buku fisik di perpustakaan pengelola.
 */
function pengelola_loans(
    PDO $pdo,
    int $perpustakaanId,
    string $q = '',
    string $status = ''
): array {
    $sql = "SELECT p.id, p.kode_peminjaman, p.status,
                   p.tanggal_pengajuan, p.tanggal_pinjam,
                   p.tanggal_jatuh_tempo, p.batas_ambil,
                   p.catatan, p.alasan_penolakan,
                   u.nama_lengkap  AS pemohon_nama,
                   u.email         AS pemohon_email,
                   u.no_telepon    AS pemohon_telepon,
                   pg.nama_lengkap AS diproses_oleh_nama,
                   COALESCE(GROUP_CONCAT(CONCAT(b.judul, ' (', dp.jumlah, ' eks)') ORDER BY dp.id SEPARATOR ', '), '(Buku tidak ditemukan)') AS daftar_buku,
                   COALESCE(SUM(dp.jumlah), 0) AS total_eksemplar,
                   ret.tanggal_kembali,
                   ret.kondisi_buku,
                   ret.hari_terlambat,
                   ret.denda,
                   ret.status_denda,
                   ret.catatan AS catatan_kembali
              FROM peminjaman p
              JOIN users u ON u.id = p.user_id
              LEFT JOIN users pg ON pg.id = p.diproses_oleh
              LEFT JOIN detail_peminjaman dp ON dp.peminjaman_id = p.id
              LEFT JOIN buku b ON b.id = dp.buku_id
              LEFT JOIN pengembalian ret ON ret.peminjaman_id = p.id
             WHERE p.perpustakaan_id = :pid";

    $params = ['pid' => $perpustakaanId];

    $allowedStatus = ['diajukan', 'disetujui', 'dipinjam', 'terlambat', 'dikembalikan', 'ditolak', 'dibatalkan'];
    if (in_array($status, $allowedStatus, true)) {
        $sql .= ' AND p.status = :status';
        $params['status'] = $status;
    }

    if ($q !== '') {
        $sql .= ' AND (p.kode_peminjaman LIKE :q1
                       OR u.nama_lengkap LIKE :q2
                       OR u.email LIKE :q3
                       OR EXISTS (
                           SELECT 1
                             FROM detail_peminjaman dp2
                             JOIN buku b2 ON b2.id = dp2.buku_id
                            WHERE dp2.peminjaman_id = p.id
                              AND b2.judul LIKE :q4
                       ))';
        $like = '%' . $q . '%';
        $params += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
    }

    $sql .= ' GROUP BY p.id, p.kode_peminjaman, p.status,
                       p.tanggal_pengajuan, p.tanggal_pinjam,
                       p.tanggal_jatuh_tempo, p.batas_ambil,
                       p.catatan, p.alasan_penolakan,
                       u.nama_lengkap, u.email, u.no_telepon,
                       pg.nama_lengkap,
                       ret.tanggal_kembali, ret.kondisi_buku,
                       ret.hari_terlambat, ret.denda, ret.status_denda, ret.catatan
              ORDER BY FIELD(p.status, \'diajukan\', \'terlambat\', \'disetujui\', \'dipinjam\', \'dikembalikan\', \'ditolak\', \'dibatalkan\'),
                       p.tanggal_pengajuan DESC, p.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/**
 * FR-16 + Paginasi server-side untuk tabel Peminjaman & Pengembalian pengelola.
 *
 * @return array{rows: array, total: int, page: int, per_page: int, total_pages: int}
 */
function pengelola_loans_paginated(
    PDO $pdo,
    int $perpustakaanId,
    string $q = '',
    string $status = '',
    int $page = 1,
    int $perPage = 10
): array {
    $perPage = in_array($perPage, [10, 25, 50], true) ? $perPage : 10;
    $page    = max(1, $page);

    $where  = ['p.perpustakaan_id = :pid'];
    $params = ['pid' => $perpustakaanId];

    $allowedStatus = ['diajukan', 'disetujui', 'dipinjam', 'terlambat', 'dikembalikan', 'ditolak', 'dibatalkan'];
    if (in_array($status, $allowedStatus, true)) {
        $where[]          = 'p.status = :status';
        $params['status'] = $status;
    }

    if ($q !== '') {
        $where[] = '(p.kode_peminjaman LIKE :q1
                       OR u.nama_lengkap LIKE :q2
                       OR u.email LIKE :q3
                       OR EXISTS (
                           SELECT 1
                             FROM detail_peminjaman dp2
                             JOIN buku b2 ON b2.id = dp2.buku_id
                            WHERE dp2.peminjaman_id = p.id
                              AND b2.judul LIKE :q4
                       ))';
        $like = '%' . $q . '%';
        $params += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
    }

    $whereSql = ' WHERE ' . implode(' AND ', $where);

    $stmtCount = $pdo->prepare(
        'SELECT COUNT(*)
           FROM peminjaman p
           JOIN users u ON u.id = p.user_id' . $whereSql
    );
    $stmtCount->execute($params);
    $total      = (int) $stmtCount->fetchColumn();
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page       = min($page, $totalPages);
    $offset     = ($page - 1) * $perPage;

    $sql = "SELECT p.id, p.kode_peminjaman, p.status,
                   p.tanggal_pengajuan, p.tanggal_pinjam,
                   p.tanggal_jatuh_tempo, p.batas_ambil,
                   p.catatan, p.alasan_penolakan,
                   u.nama_lengkap  AS pemohon_nama,
                   u.email         AS pemohon_email,
                   u.no_telepon    AS pemohon_telepon,
                   pg.nama_lengkap AS diproses_oleh_nama,
                   COALESCE(GROUP_CONCAT(CONCAT(b.judul, ' (', dp.jumlah, ' eks)') ORDER BY dp.id SEPARATOR ', '), '(Buku tidak ditemukan)') AS daftar_buku,
                   COALESCE(SUM(dp.jumlah), 0) AS total_eksemplar,
                   ret.tanggal_kembali,
                   ret.kondisi_buku,
                   ret.hari_terlambat,
                   ret.denda,
                   ret.status_denda,
                   ret.catatan AS catatan_kembali
              FROM peminjaman p
              JOIN users u ON u.id = p.user_id
              LEFT JOIN users pg ON pg.id = p.diproses_oleh
              LEFT JOIN detail_peminjaman dp ON dp.peminjaman_id = p.id
              LEFT JOIN buku b ON b.id = dp.buku_id
              LEFT JOIN pengembalian ret ON ret.peminjaman_id = p.id"
        . $whereSql
        . " GROUP BY p.id, p.kode_peminjaman, p.status,
                     p.tanggal_pengajuan, p.tanggal_pinjam,
                     p.tanggal_jatuh_tempo, p.batas_ambil,
                     p.catatan, p.alasan_penolakan,
                     u.nama_lengkap, u.email, u.no_telepon,
                     pg.nama_lengkap,
                     ret.tanggal_kembali, ret.kondisi_buku,
                     ret.hari_terlambat, ret.denda, ret.status_denda, ret.catatan
            ORDER BY FIELD(p.status, 'diajukan', 'terlambat', 'disetujui', 'dipinjam', 'dikembalikan', 'ditolak', 'dibatalkan'),
                     p.tanggal_pengajuan DESC, p.id DESC
            LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt->bindValue(':' . $key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'rows'        => $stmt->fetchAll(),
        'total'       => $total,
        'page'        => $page,
        'per_page'    => $perPage,
        'total_pages' => $totalPages,
    ];
}

/**
 * FR-17: Memproses pengajuan peminjaman buku fisik:
 *   - 'setujui'  : diajukan -> disetujui (cek stok, atur batas_ambil)
 *   - 'tolak'    : diajukan -> ditolak (wajib alasan penolakan)
 *   - 'serahkan' : disetujui -> dipinjam (kurangi stok fisik, atur tanggal_pinjam & jatuh_tempo)
 *   - 'batalkan' : disetujui -> dibatalkan
 *
 * @return array{ok: bool, message: string}
 */
function pengelola_process_loan(
    PDO $pdo,
    int $pengelolaId,
    int $perpustakaanId,
    int $peminjamanId,
    string $aksi,
    string $alasan = ''
): array {
    if ($peminjamanId <= 0) {
        return ['ok' => false, 'message' => 'ID peminjaman tidak valid.'];
    }

    $stmt = $pdo->prepare(
        'SELECT id, kode_peminjaman, status
           FROM peminjaman
          WHERE id = :id AND perpustakaan_id = :pid
          LIMIT 1'
    );
    $stmt->execute(['id' => $peminjamanId, 'pid' => $perpustakaanId]);
    $loan = $stmt->fetch();

    if ($loan === false) {
        return ['ok' => false, 'message' => 'Data peminjaman tidak ditemukan di perpustakaan Anda.'];
    }

    $settings   = pengelola_settings($pdo);
    $batasAmbil = max(1, (int) $settings['batas_ambil_hari']);
    $durasiHari = max(1, (int) $settings['durasi_pinjam_hari']);

    // Ambil detail buku dalam peminjaman ini.
    $stmtDetail = $pdo->prepare(
        'SELECT dp.buku_id, dp.jumlah, b.judul
           FROM detail_peminjaman dp
           JOIN buku b ON b.id = dp.buku_id
          WHERE dp.peminjaman_id = :id'
    );
    $stmtDetail->execute(['id' => $peminjamanId]);
    $items = $stmtDetail->fetchAll();

    $pdo->beginTransaction();
    try {
        if ($aksi === 'setujui') {
            if ($loan['status'] !== 'diajukan') {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Hanya pengajuan berstatus "Diajukan" yang dapat disetujui.'];
            }

            // Pastikan stok fisik mencukupi di perpustakaan ini.
            $stmtStok = $pdo->prepare(
                'SELECT jumlah_tersedia FROM stok_buku WHERE perpustakaan_id = :pid AND buku_id = :bid LIMIT 1'
            );
            foreach ($items as $item) {
                $stmtStok->execute(['pid' => $perpustakaanId, 'bid' => $item['buku_id']]);
                $tersedia = $stmtStok->fetchColumn();
                if ($tersedia === false || (int) $tersedia < (int) $item['jumlah']) {
                    $pdo->rollBack();
                    return [
                        'ok'      => false,
                        'message' => 'Stok buku "' . $item['judul'] . '" tidak mencukupi untuk disetujui.',
                    ];
                }
            }

            $batasTanggal = date('Y-m-d', strtotime('+' . $batasAmbil . ' days'));
            $pdo->prepare(
                "UPDATE peminjaman
                    SET status           = 'disetujui',
                        diproses_oleh    = :uid,
                        batas_ambil      = :batas,
                        alasan_penolakan = NULL
                  WHERE id = :id"
            )->execute([
                'uid'   => $pengelolaId,
                'batas' => $batasTanggal,
                'id'    => $peminjamanId,
            ]);

            pengelola_log($pdo, $pengelolaId, 'setujui_peminjaman', 'Menyetujui pengajuan ' . $loan['kode_peminjaman']);
            $pdo->commit();

            return [
                'ok'      => true,
                'message' => 'Pengajuan ' . $loan['kode_peminjaman'] . ' disetujui. Warga dapat mengambil buku s.d. ' . pengelola_tanggal($batasTanggal) . '.',
            ];
        }

        if ($aksi === 'tolak') {
            if ($loan['status'] !== 'diajukan') {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Hanya pengajuan berstatus "Diajukan" yang dapat ditolak.'];
            }

            $alasan = trim($alasan);
            if ($alasan === '') {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Alasan penolakan wajib diisi.'];
            }

            $pdo->prepare(
                "UPDATE peminjaman
                    SET status           = 'ditolak',
                        diproses_oleh    = :uid,
                        alasan_penolakan = :alasan
                  WHERE id = :id"
            )->execute([
                'uid'    => $pengelolaId,
                'alasan' => mb_substr($alasan, 0, 255),
                'id'     => $peminjamanId,
            ]);

            pengelola_log($pdo, $pengelolaId, 'tolak_peminjaman', 'Menolak pengajuan ' . $loan['kode_peminjaman'] . ': ' . $alasan);
            $pdo->commit();

            return ['ok' => true, 'message' => 'Pengajuan ' . $loan['kode_peminjaman'] . ' telah ditolak.'];
        }

        if ($aksi === 'serahkan') {
            if ($loan['status'] !== 'disetujui') {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Hanya pengajuan berstatus "Disetujui" yang dapat diserahkan.'];
            }

            // Cek & kurangi stok fisik saat serah-terima di Balai Desa.
            $stmtStok = $pdo->prepare(
                'SELECT jumlah_tersedia FROM stok_buku WHERE perpustakaan_id = :pid AND buku_id = :bid FOR UPDATE'
            );
            $stmtKurang = $pdo->prepare(
                'UPDATE stok_buku
                    SET jumlah_tersedia = jumlah_tersedia - :qty
                  WHERE perpustakaan_id = :pid AND buku_id = :bid'
            );

            foreach ($items as $item) {
                $stmtStok->execute(['pid' => $perpustakaanId, 'bid' => $item['buku_id']]);
                $tersedia = $stmtStok->fetchColumn();
                if ($tersedia === false || (int) $tersedia < (int) $item['jumlah']) {
                    $pdo->rollBack();
                    return [
                        'ok'      => false,
                        'message' => 'Stok buku "' . $item['judul'] . '" tidak mencukupi saat serah-terima.',
                    ];
                }
                $stmtKurang->execute([
                    'qty' => (int) $item['jumlah'],
                    'pid' => $perpustakaanId,
                    'bid' => $item['buku_id'],
                ]);
            }

            $tglPinjam     = date('Y-m-d');
            $tglJatuhTempo = date('Y-m-d', strtotime('+' . $durasiHari . ' days'));

            $pdo->prepare(
                "UPDATE peminjaman
                    SET status              = 'dipinjam',
                        diproses_oleh       = :uid,
                        tanggal_pinjam      = :tgl_pinjam,
                        tanggal_jatuh_tempo = :jatuh_tempo
                  WHERE id = :id"
            )->execute([
                'uid'         => $pengelolaId,
                'tgl_pinjam'  => $tglPinjam,
                'jatuh_tempo' => $tglJatuhTempo,
                'id'          => $peminjamanId,
            ]);

            pengelola_log($pdo, $pengelolaId, 'serahkan_buku', 'Menyerahkan buku fisik ' . $loan['kode_peminjaman']);
            $pdo->commit();

            return [
                'ok'      => true,
                'message' => 'Buku untuk ' . $loan['kode_peminjaman'] . ' tercatat dipinjam (jatuh tempo: ' . pengelola_tanggal($tglJatuhTempo) . ').',
            ];
        }

        if ($aksi === 'batalkan') {
            if ($loan['status'] !== 'disetujui') {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Hanya pengajuan berstatus "Disetujui" yang dapat dibatalkan.'];
            }

            $pdo->prepare(
                "UPDATE peminjaman
                    SET status        = 'dibatalkan',
                        diproses_oleh = :uid
                  WHERE id = :id"
            )->execute([
                'uid' => $pengelolaId,
                'id'  => $peminjamanId,
            ]);

            pengelola_log($pdo, $pengelolaId, 'batalkan_peminjaman', 'Membatalkan pengajuan ' . $loan['kode_peminjaman']);
            $pdo->commit();

            return ['ok' => true, 'message' => 'Pengajuan ' . $loan['kode_peminjaman'] . ' dibatalkan.'];
        }

        $pdo->rollBack();
        return ['ok' => false, 'message' => 'Aksi peminjaman tidak dikenali.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'message' => 'Gagal memproses peminjaman: ' . $e->getMessage()];
    }
}

/**
 * FR-18: Memproses pengembalian buku fisik di Balai/Perpustakaan Desa.
 * Mencatat baris di tabel `pengembalian`, menghitung keterlambatan & denda,
 * mengubah status peminjaman menjadi `dikembalikan`, dan mengembalikan stok fisik.
 *
 * @return array{ok: bool, message: string}
 */
function pengelola_process_return(
    PDO $pdo,
    int $pengelolaId,
    int $perpustakaanId,
    int $peminjamanId,
    array $input
): array {
    if ($peminjamanId <= 0) {
        return ['ok' => false, 'message' => 'ID peminjaman tidak valid.'];
    }

    $stmt = $pdo->prepare(
        'SELECT id, kode_peminjaman, status, tanggal_jatuh_tempo
           FROM peminjaman
          WHERE id = :id AND perpustakaan_id = :pid
          LIMIT 1'
    );
    $stmt->execute(['id' => $peminjamanId, 'pid' => $perpustakaanId]);
    $loan = $stmt->fetch();

    if ($loan === false) {
        return ['ok' => false, 'message' => 'Data peminjaman tidak ditemukan.'];
    }

    if (!in_array($loan['status'], ['dipinjam', 'terlambat'], true)) {
        return ['ok' => false, 'message' => 'Hanya peminjaman aktif ("Dipinjam" / "Terlambat") yang bisa dikonfirmasi pengembaliannya.'];
    }

    // Pastikan belum pernah dicatat pengembaliannya.
    $chkRet = $pdo->prepare('SELECT id FROM pengembalian WHERE peminjaman_id = :id LIMIT 1');
    $chkRet->execute(['id' => $peminjamanId]);
    if ($chkRet->fetch() !== false) {
        return ['ok' => false, 'message' => 'Pengembalian untuk transaksi ini sudah pernah dicatat.'];
    }

    $tglKembali = trim((string) ($input['tanggal_kembali'] ?? date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglKembali)) {
        $tglKembali = date('Y-m-d');
    }

    $kondisi = trim((string) ($input['kondisi_buku'] ?? 'baik'));
    if (!in_array($kondisi, ['baik', 'rusak_ringan', 'rusak_berat', 'hilang'], true)) {
        $kondisi = 'baik';
    }

    $catatan = trim((string) ($input['catatan'] ?? ''));

    // Hitung keterlambatan & denda berdasarkan pengaturan_sistem.
    $settings     = pengelola_settings($pdo);
    $dendaPerHari = max(0, (int) $settings['denda_per_hari']);

    $hariTerlambat = 0;
    if (!empty($loan['tanggal_jatuh_tempo'])) {
        $tsJatuh   = strtotime($loan['tanggal_jatuh_tempo']);
        $tsKembali = strtotime($tglKembali);
        if ($tsJatuh !== false && $tsKembali !== false && $tsKembali > $tsJatuh) {
            $hariTerlambat = (int) floor(($tsKembali - $tsJatuh) / 86400);
        }
    }

    $denda = $hariTerlambat * $dendaPerHari;
    $statusDendaInput = trim((string) ($input['status_denda'] ?? ''));
    if ($denda <= 0) {
        $statusDenda = 'tidak_ada';
    } elseif (in_array($statusDendaInput, ['belum_dibayar', 'lunas'], true)) {
        $statusDenda = $statusDendaInput;
    } else {
        $statusDenda = 'belum_dibayar';
    }

    $stmtDetail = $pdo->prepare('SELECT buku_id, jumlah FROM detail_peminjaman WHERE peminjaman_id = :id');
    $stmtDetail->execute(['id' => $peminjamanId]);
    $items = $stmtDetail->fetchAll();

    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'INSERT INTO pengembalian
                (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku,
                 hari_terlambat, denda, status_denda, catatan)
             VALUES
                (:pid, :uid, :tgl, :kondisi, :telat, :denda, :status_denda, :catatan)'
        )->execute([
            'pid'          => $peminjamanId,
            'uid'          => $pengelolaId,
            'tgl'          => $tglKembali,
            'kondisi'      => $kondisi,
            'telat'        => $hariTerlambat,
            'denda'        => $denda,
            'status_denda' => $statusDenda,
            'catatan'      => $catatan !== '' ? $catatan : null,
        ]);

        $pdo->prepare("UPDATE peminjaman SET status = 'dikembalikan' WHERE id = :id")
            ->execute(['id' => $peminjamanId]);

        // Kembalikan stok fisik bila buku tidak hilang (LEAST menjaga constraint chk_stok_valid).
        if ($kondisi !== 'hilang') {
            $stmtRestore = $pdo->prepare(
                'UPDATE stok_buku
                    SET jumlah_tersedia = LEAST(jumlah_total, jumlah_tersedia + :qty)
                  WHERE perpustakaan_id = :pid AND buku_id = :bid'
            );
            foreach ($items as $item) {
                $stmtRestore->execute([
                    'qty' => (int) $item['jumlah'],
                    'pid' => $perpustakaanId,
                    'bid' => $item['buku_id'],
                ]);
            }
        }

        pengelola_log(
            $pdo,
            $pengelolaId,
            'terima_pengembalian',
            'Konfirmasi pengembalian ' . $loan['kode_peminjaman'] . ' (kondisi: ' . $kondisi . ', denda: Rp' . number_format($denda, 0, ',', '.') . ')'
        );
        $pdo->commit();

        $infoDenda = $denda > 0
            ? ' Denda keterlambatan (' . $hariTerlambat . ' hari): Rp ' . number_format($denda, 0, ',', '.') . '.'
            : '';

        return [
            'ok'      => true,
            'message' => 'Pengembalian ' . $loan['kode_peminjaman'] . ' berhasil dikonfirmasi.' . $infoDenda,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'message' => 'Gagal mencatat pengembalian: ' . $e->getMessage()];
    }
}

/** Ubah tanggal/datetime database jadi format Indonesia, mis. "15 Des 2026". */
function pengelola_tanggal(?string $datetime, bool $denganJam = false): string
{
    if ($datetime === null || $datetime === '') {
        return '—';
    }

    $waktu = strtotime($datetime);
    if ($waktu === false) {
        return $datetime;
    }

    $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $teks  = date('d', $waktu) . ' ' . $bulan[(int) date('n', $waktu) - 1] . ' ' . date('Y', $waktu);

    if ($denganJam) {
        $teks .= ' ' . date('H:i', $waktu);
    }

    return $teks;
}
