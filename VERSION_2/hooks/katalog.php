<?php
declare(strict_types=1);

/**
 * Logika data Katalog publik — kumpulan function pengambilan data.
 *
 * Daftar function:
 *   katalog_buku($pdo, $q, $kategori, $urut)   FR-03/04 - daftar & pencarian buku
 *   katalog_kategori($pdo)                     daftar kategori untuk filter
 *   katalog_urut_valid($urut)                  whitelist urutan
 *
 * Setiap function mengembalikan array siap-render; semua input user
 * dikirim lewat prepared statement.
 */

/** Urutan yang diizinkan: whitelist agar ORDER BY tidak bisa disusupi input. */
function katalog_urut_valid(string $urut): string
{
    return in_array($urut, ['judul_asc', 'judul_desc'], true) ? $urut : 'judul_asc';
}

/**
 * FR-03/04: Daftar buku dari database, dengan pencarian dan filter kategori.
 *
 * @param string $q        Kata kunci (judul/penulis/penerbit/kategori/ISBN).
 * @param string $kategori Nama kategori; kosong = semua.
 * @param string $urut     'judul_asc' (default) atau 'judul_desc'.
 */
function katalog_buku(PDO $pdo, string $q = '', string $kategori = '', string $urut = 'judul_asc'): array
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
