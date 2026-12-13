<?php
declare(strict_types=1);

/**
 * Logika data Dashboard Admin — kumpulan function pengambilan data.
 *
 * Daftar function:
 *   admin_users($pdo)            FR-22 - daftar pengguna
 *   admin_books($pdo)            FR-27 - daftar buku
 *   admin_loan_requests($pdo)    FR-30 - daftar pengajuan peminjaman buku fisik
 *   admin_tanggal($datetime)     ubah datetime database jadi teks tampilan
 *
 * Setiap function mengembalikan baris tabel yang siap dipakai dashboard.js:
 * ['name' => ..., 'sub' => ..., 'cells' => [...], 'status' => ...].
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
