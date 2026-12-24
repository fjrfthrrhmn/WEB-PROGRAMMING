<?php
declare(strict_types=1);

/**
 * Logika data Beranda publik — kumpulan function pengambilan data.
 *
 * Daftar function:
 *   beranda_buku_terbaru($pdo, $limit)          daftar buku terbaru
 *   beranda_kategori_dengan_buku($pdo, $per)    kategori + buku pertama per kategori
 *
 * Setiap function mengembalikan array siap-render; limit adalah integer
 * yang di-clamp, bukan input bebas.
 */

/**
 * Buku terbaru dari database.
 *
 * @return array Maksimal $limit baris (di-clamp 1..12), urut terbaru.
 */
function beranda_buku_terbaru(PDO $pdo, int $limit = 8): array
{
    $limit = max(1, min($limit, 12));

    $stmt = $pdo->prepare(
        'SELECT v.id, v.judul, v.penulis, v.penerbit, v.tahun_terbit, v.isbn,
                v.tipe_akses, v.kategori, v.total_tersedia, v.total_koleksi,
                v.tersedia_digital, b.deskripsi, b.cover, b.created_at
           FROM v_katalog_buku v
           JOIN buku b ON b.id = v.id
          ORDER BY b.created_at DESC, b.id DESC
          LIMIT ' . $limit
    );
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * 3 kategori dengan buku terbanyak beserta buku pertamanya
 * (tanpa N+1: 2 query, grouping di PHP).
 *
 * @return array Setiap item: id, nama, slug, deskripsi, jumlah_buku, buku => [[id, judul, cover], ...]
 */
function beranda_kategori_dengan_buku(PDO $pdo, int $per_kategori = 3): array
{
    $per_kategori = max(0, $per_kategori);

    $stmt = $pdo->query(
        'SELECT k.id, k.nama, k.slug, k.deskripsi, COUNT(b.id) AS jumlah_buku
           FROM kategori k
           LEFT JOIN buku b ON b.kategori_id = k.id
          GROUP BY k.id, k.nama, k.slug, k.deskripsi
          ORDER BY jumlah_buku DESC, k.nama ASC
          LIMIT 3'
    );
    $kategori = $stmt->fetchAll();

    $stmt = $pdo->query(
        'SELECT id, judul, cover, kategori_id FROM buku
          ORDER BY kategori_id ASC, judul ASC, id ASC'
    );
    $buku = $stmt->fetchAll();

    $hasil = [];
    $indeks = [];
    foreach ($kategori as $row) {
        $indeks[(int) $row['id']] = count($hasil);
        $row['buku'] = [];
        $hasil[] = $row;
    }

    foreach ($buku as $row) {
        $kategori_id = (int) $row['kategori_id'];
        if (!isset($indeks[$kategori_id])) {
            continue;
        }
        $i = $indeks[$kategori_id];
        if (count($hasil[$i]['buku']) >= $per_kategori) {
            continue;
        }
        $hasil[$i]['buku'][] = [
            'id'     => (int) $row['id'],
            'judul'  => (string) $row['judul'],
            'cover'  => $row['cover'],
        ];
    }

    return $hasil;
}
