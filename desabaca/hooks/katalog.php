<?php
declare(strict_types=1);

/**
 * Logika data Katalog publik — kumpulan function pengambilan data.
 *
 * Daftar function:
 *   katalog_buku($pdo, $q, $kategori, $urut, $jenis) FR-03/04 - daftar & pencarian buku
 *   katalog_kategori($pdo)                     daftar kategori untuk filter
 *   katalog_urut_valid($urut)                  whitelist urutan
 *   katalog_jenis_valid($jenis)                whitelist jenis akses
 *   katalog_detail($pdo, $id)                  FR-05 - detail satu buku
 *   katalog_buku_lain($pdo, $id, $kategori)    FR-05 - buku kategori sama
 *
 * Setiap function mengembalikan array siap-render; semua input user
 * dikirim lewat prepared statement.
 */

/** Urutan yang diizinkan: whitelist agar ORDER BY tidak bisa disusupi input. */
function katalog_urut_valid(string $urut): string
{
    return in_array($urut, ['judul_asc', 'judul_desc'], true) ? $urut : 'judul_asc';
}

/** Jenis akses yang diizinkan untuk filter; kosong = semua jenis. */
function katalog_jenis_valid(string $jenis): string
{
    return in_array($jenis, ['fisik', 'digital'], true) ? $jenis : '';
}

/**
 * FR-03/04: Daftar buku dari database, dengan pencarian dan filter kategori.
 *
 * @param string $q        Kata kunci (judul/penulis/penerbit/kategori/ISBN).
 * @param string $kategori Nama kategori; kosong = semua.
 * @param string $urut     'judul_asc' (default) atau 'judul_desc'.
 * @param string $jenis    '' (semua), 'fisik', atau 'digital'. 'fisik' ikut
 *                         menyertakan 'keduanya', begitu pula 'digital'.
 */
function katalog_buku(PDO $pdo, string $q = '', string $kategori = '', string $urut = 'judul_asc', string $jenis = ''): array
{
    $sql = 'SELECT v.id, v.judul, v.penulis, v.penerbit, v.tahun_terbit, v.isbn,
                   v.tipe_akses, v.kategori, v.total_tersedia, v.total_koleksi,
                   v.tersedia_digital, b.deskripsi, b.cover
              FROM v_katalog_buku v
              JOIN buku b ON b.id = v.id';

    $where  = [];
    $params = [];

    // Pencarian memakai lima placeholder terpisah karena native prepared
    // statement tidak boleh memakai satu named placeholder berulang.
    if ($q !== '') {
        $where[] = '(v.judul LIKE :q1 OR v.penulis LIKE :q2 OR v.penerbit LIKE :q3
                     OR v.kategori LIKE :q4 OR v.isbn LIKE :q5)';
        $like = '%' . $q . '%';
        $params += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like, 'q5' => $like];
    }

    if ($kategori !== '') {
        $where[] = 'v.kategori = :kategori';
        $params['kategori'] = $kategori;
    }

    $jenis = katalog_jenis_valid($jenis);
    if ($jenis === 'fisik') {
        $where[] = "v.tipe_akses IN ('fisik', 'keduanya')";
    } elseif ($jenis === 'digital') {
        $where[] = "v.tipe_akses IN ('digital', 'keduanya')";
    }

    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= katalog_urut_valid($urut) === 'judul_desc'
        ? ' ORDER BY v.judul DESC'
        : ' ORDER BY v.judul ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/** Daftar nama kategori untuk dropdown filter. */
function katalog_kategori(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT nama FROM kategori ORDER BY nama ASC');

    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * FR-05: Detail satu buku lengkap dengan ketersediaan dan info file digital.
 *
 * @return array|null Baris buku, atau null bila id tidak ada.
 */
function katalog_detail(PDO $pdo, int $id): ?array
{
    if ($id < 1) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT v.id, v.judul, v.penulis, v.penerbit, v.tahun_terbit, v.isbn,
                v.tipe_akses, v.kategori, v.total_tersedia, v.total_koleksi,
                v.tersedia_digital, b.bahasa, b.jumlah_halaman, b.deskripsi, b.cover,
                bd.id AS digital_id, bd.format_file, bd.ukuran_file, bd.jumlah_unduhan
           FROM v_katalog_buku v
           JOIN buku b ON b.id = v.id
           LEFT JOIN buku_digital bd ON bd.buku_id = b.id AND bd.status = \'tersedia\'
          WHERE v.id = :id
          LIMIT 1'
    );
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();

    return $row === false ? null : $row;
}

/**
 * FR-05: Buku lain di kategori yang sama untuk bagian "Buku Lainnya".
 *
 * @return array Maksimal $limit baris, tanpa buku $id.
 */
function katalog_buku_lain(PDO $pdo, int $id, string $kategori, int $limit = 4): array
{
    $limit = max(1, min($limit, 12));

    $stmt = $pdo->prepare(
        'SELECT v.id, v.judul, v.penulis, v.tahun_terbit, v.tipe_akses, v.kategori,
                v.total_tersedia, v.tersedia_digital, b.deskripsi, b.cover
           FROM v_katalog_buku v
           JOIN buku b ON b.id = v.id
          WHERE v.kategori = :kategori AND v.id <> :id
          ORDER BY v.judul ASC
          LIMIT ' . $limit
    );
    $stmt->execute(['kategori' => $kategori, 'id' => $id]);

    return $stmt->fetchAll();
}
