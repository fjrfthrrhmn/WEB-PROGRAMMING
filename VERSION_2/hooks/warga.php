<?php
declare(strict_types=1);

/**
 * Logika data peminjaman warga — kumpulan function pengambilan/aksi data.
 *
 * Daftar function (FR-08):
 *   warga_pengaturan_peminjaman($pdo)                batas & durasi peminjaman
 *   warga_perpustakaan_stok($pdo, $buku_id)          perpustakaan dengan stok tersedia
 *   warga_peminjaman_aktif($pdo, $user_id)           jumlah peminjaman aktif warga
 *   warga_peminjaman_duplikat($pdo, $user_id, $buku_id) cek buku sama masih aktif
 *   warga_peminjaman_kode($pdo)                      generator kode PJM-YYYYMMDD-NNNN
 *   warga_peminjaman_ajukan($pdo, $user_id, $buku_id, $catatan) ajukan peminjaman
 *
 * Semua input user dikirim lewat prepared statement. Insert pengajuan
 * berjalan dalam transaksi (peminjaman + detail_peminjaman + log_aktivitas).
 */

/**
 * Pengaturan peminjaman dari tabel pengaturan_sistem.
 * Fallback ke default bila baris tidak ada.
 *
 * @return array{durasi_pinjam_hari:int,maks_buku_per_pinjam:int,maks_pinjaman_aktif:int,batas_ambil_hari:int}
 */
function warga_pengaturan_peminjaman(PDO $pdo): array
{
    $default = [
        'durasi_pinjam_hari'   => 7,
        'maks_buku_per_pinjam' => 3,
        'maks_peminjaman_aktif' => 3,
        'batas_ambil_hari'     => 2,
    ];

    $keys = array_keys($default);
    $placeholders = implode(',', array_fill(0, count($keys), '?'));
    $stmt = $pdo->prepare(
        "SELECT kunci, nilai FROM pengaturan_sistem WHERE kunci IN ($placeholders)"
    );
    $stmt->execute($keys);

    foreach ($stmt->fetchAll() as $row) {
        $kunci = (string) $row['kunci'];
        if (array_key_exists($kunci, $default)) {
            $default[$kunci] = max(1, (int) $row['nilai']);
        }
    }

    return $default;
}

/**
 * Perpustakaan aktif pertama yang punya stok fisik tersedia untuk buku.
 *
 * @return array{id:int,nama:string,alamat:string,jam_operasional:?string,jumlah_tersedia:int}|null
 */
function warga_perpustakaan_stok(PDO $pdo, int $buku_id): ?array
{
    if ($buku_id < 1) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT pp.id, pp.nama, pp.alamat, pp.jam_operasional, sb.jumlah_tersedia
           FROM stok_buku sb
           JOIN perpustakaan pp ON pp.id = sb.perpustakaan_id
          WHERE sb.buku_id = :buku_id
            AND sb.jumlah_tersedia > 0
            AND pp.status = \'aktif\'
          ORDER BY sb.jumlah_tersedia DESC, pp.id ASC
          LIMIT 1'
    );
    $stmt->execute(['buku_id' => $buku_id]);
    $row = $stmt->fetch();

    return $row === false ? null : $row;
}

/** Jumlah peminjaman aktif warga (diajukan/disetujui/dipinjam). */
function warga_peminjaman_aktif(PDO $pdo, int $user_id): int
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
           FROM peminjaman
          WHERE user_id = :user_id
            AND status IN ('diajukan', 'disetujui', 'dipinjam')"
    );
    $stmt->execute(['user_id' => $user_id]);

    return (int) $stmt->fetchColumn();
}

/** Cek apakah warga sudah punya peminjaman aktif untuk buku yang sama. */
function warga_peminjaman_duplikat(PDO $pdo, int $user_id, int $buku_id): bool
{
    return warga_peminjaman_status_blokir($pdo, $user_id, $buku_id) !== null;
}

/**
 * Status peminjaman yang memblokir pengajuan ulang untuk buku yang sama.
 * diajukan/disetujui/dipinjam memblokir; status lain boleh ajukan lagi.
 */
function warga_peminjaman_status_blokir(PDO $pdo, int $user_id, int $buku_id): ?string
{
    $stmt = $pdo->prepare(
        "SELECT p.status
           FROM peminjaman p
           JOIN detail_peminjaman dp ON dp.peminjaman_id = p.id
          WHERE p.user_id = :user_id
            AND dp.buku_id = :buku_id
            AND p.status IN ('diajukan', 'disetujui', 'dipinjam')
          ORDER BY p.id DESC
          LIMIT 1"
    );
    $stmt->execute(['user_id' => $user_id, 'buku_id' => $buku_id]);
    $status = $stmt->fetchColumn();

    return is_string($status) && $status !== '' ? $status : null;
}

/**
 * Kode peminjaman format PJM-YYYYMMDD-NNNN.
 * Nomor urut dihitung dari kode terbesar hari ini.
 */
function warga_peminjaman_kode(PDO $pdo): string
{
    $tanggal = date('Ymd');
    $prefix = 'PJM-' . $tanggal . '-';

    $stmt = $pdo->prepare(
        'SELECT MAX(kode_peminjaman)
           FROM peminjaman
          WHERE kode_peminjaman LIKE :prefix'
    );
    $stmt->execute(['prefix' => $prefix . '%']);
    $max = $stmt->fetchColumn();

    $nomor = 1;
    if (is_string($max) && str_starts_with($max, $prefix)) {
        $nomor = ((int) substr($max, -4)) + 1;
    }

    return $prefix . str_pad((string) $nomor, 4, '0', STR_PAD_LEFT);
}

/**
 * FR-08: Ajukan peminjaman satu buku fisik.
 *
 * Validasi server-side ulang sebelum insert. Tidak mengubah stok_buku;
 * pengurangan stok dilakukan saat pengelola memproses (FR-18/19).
 *
 * @return array{ok:bool,kode:?string,pesan:string}
 */
function warga_peminjaman_ajukan(PDO $pdo, int $user_id, int $buku_id, string $catatan = '', string $rencana_kembali = ''): array
{
    if ($user_id < 1 || $buku_id < 1) {
        return ['ok' => false, 'kode' => null, 'pesan' => 'Data pengajuan tidak valid.'];
    }

    $rencana_kembali = trim($rencana_kembali);
    $tgl = DateTimeImmutable::createFromFormat('Y-m-d', $rencana_kembali);
    $errors = DateTimeImmutable::getLastErrors();
    $valid_format = $tgl !== false && ($errors === false || (($errors['warning_count'] ?? 0) === 0 && ($errors['error_count'] ?? 0) === 0));
    if (!$valid_format || $tgl === false || $tgl->format('Y-m-d') !== $rencana_kembali) {
        return ['ok' => false, 'kode' => null, 'pesan' => 'Tanggal rencana kembali wajib diisi dengan benar.'];
    }
    $hari_ini = new DateTimeImmutable('today');
    $maks = $hari_ini->modify('+30 days');
    if ($tgl < $hari_ini) {
        return ['ok' => false, 'kode' => null, 'pesan' => 'Tanggal rencana kembali tidak boleh sebelum hari ini.'];
    }
    if ($tgl > $maks) {
        return ['ok' => false, 'kode' => null, 'pesan' => 'Rencana peminjaman maksimal 30 hari.'];
    }
    $durasi_hari = (int) $hari_ini->diff($tgl)->days;

    $catatan = trim($catatan);
    if ($durasi_hari !== null) {
        $prefix = 'Rencana kembali: ' . $rencana_kembali . ' (' . $durasi_hari . ' hari).';
        $catatan = $catatan !== '' ? $prefix . ' ' . $catatan : $prefix;
    }
    if (mb_strlen($catatan) > 500) {
        $catatan = mb_substr($catatan, 0, 500);
    }
    $catatan = $catatan !== '' ? $catatan : null;

    // 1. Pastikan buku ada dan bisa dipinjam fisik.
    $stmt = $pdo->prepare(
        "SELECT id, judul, tipe_akses
           FROM buku
          WHERE id = :id
          LIMIT 1"
    );
    $stmt->execute(['id' => $buku_id]);
    $buku = $stmt->fetch();
    if ($buku === false) {
        return ['ok' => false, 'kode' => null, 'pesan' => 'Buku tidak ditemukan.'];
    }
    if (!in_array((string) $buku['tipe_akses'], ['fisik', 'keduanya'], true)) {
        return ['ok' => false, 'kode' => null, 'pesan' => 'Buku ini tidak tersedia untuk peminjaman fisik.'];
    }

    // 2. Pastikan ada perpustakaan aktif dengan stok tersedia.
    $perpus = warga_perpustakaan_stok($pdo, $buku_id);
    if ($perpus === null) {
        return ['ok' => false, 'kode' => null, 'pesan' => 'Stok fisik buku ini sedang tidak tersedia.'];
    }

    // 3. Cegah duplikat peminjaman aktif untuk buku yang sama.
    if (warga_peminjaman_duplikat($pdo, $user_id, $buku_id)) {
        return ['ok' => false, 'kode' => null, 'pesan' => 'Kamu sudah memiliki pengajuan aktif untuk buku ini.'];
    }

    // 4. Cek batas peminjaman aktif.
    $pengaturan = warga_pengaturan_peminjaman($pdo);
    $aktif = warga_peminjaman_aktif($pdo, $user_id);
    if ($aktif >= $pengaturan['maks_peminjaman_aktif']) {
        return [
            'ok' => false,
            'kode' => null,
            'pesan' => 'Batas peminjaman aktif sudah tercapai (' . $pengaturan['maks_peminjaman_aktif'] . ' buku). Selesaikan peminjaman sebelumnya dulu.',
        ];
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    if (is_string($ip) && mb_strlen($ip) > 45) {
        $ip = null;
    }

    // 5. Simpan pengajuan atomik; retry bila kode bentrok.
    for ($percobaan = 0; $percobaan < 3; $percobaan++) {
        $kode = warga_peminjaman_kode($pdo);
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO peminjaman
                    (kode_peminjaman, user_id, perpustakaan_id, status, tanggal_pengajuan, batas_ambil, catatan)
                 VALUES
                    (:kode, :user_id, :perpustakaan_id, 'diajukan', NOW(), NULL, :catatan)"
            );
            $stmt->execute([
                'kode' => $kode,
                'user_id' => $user_id,
                'perpustakaan_id' => (int) $perpus['id'],
                'catatan' => $catatan,
            ]);
            $peminjaman_id = (int) $pdo->lastInsertId();

            $stmt = $pdo->prepare(
                'INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
                 VALUES (:peminjaman_id, :buku_id, 1)'
            );
            $stmt->execute([
                'peminjaman_id' => $peminjaman_id,
                'buku_id' => $buku_id,
            ]);

            $stmt = $pdo->prepare(
                "INSERT INTO log_aktivitas (user_id, aktivitas, deskripsi, ip_address)
                 VALUES (:user_id, 'ajukan_peminjaman', :deskripsi, :ip_address)"
            );
            $stmt->execute([
                'user_id' => $user_id,
                'deskripsi' => 'Mengajukan peminjaman ' . $kode . ' untuk buku "' . (string) $buku['judul'] . '".',
                'ip_address' => $ip,
            ]);

            $pdo->commit();

            return [
                'ok' => true,
                'kode' => $kode,
                'pesan' => 'Pengajuan peminjaman berhasil dikirim.',
            ];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // Duplikat kode peminjaman (unique key) — coba kode berikutnya.
            if (($e->getCode() === '23000') && $percobaan < 2) {
                continue;
            }

            return ['ok' => false, 'kode' => null, 'pesan' => 'Pengajuan gagal disimpan. Coba lagi.'];
        }
    }

    return ['ok' => false, 'kode' => null, 'pesan' => 'Pengajuan gagal disimpan. Coba lagi.'];
}
