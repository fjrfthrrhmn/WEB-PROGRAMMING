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
 * Daftar function (FR-09):
 *   warga_status_info($status, $jatuh_tempo)         label, grup tab & tone badge
 *   warga_riwayat_filter_valid($filter)              whitelist grup tab
 *   warga_riwayat_status_grup($grup)                 status DB untuk satu grup tab
 *   warga_riwayat_counts($pdo, $user_id)             hitungan transaksi per grup
 *   warga_riwayat_peminjaman($pdo, $user_id, ...)    daftar transaksi + buku
 *   warga_peminjaman_detail($pdo, $user_id, $id)     satu transaksi milik user
 *   warga_peminjaman_batalkan($pdo, $user_id, $id)   batalkan pengajuan diajukan
 *   warga_tanggal($datetime, $dengan_jam)            format tanggal tampilan
 *
 * Semua input user dikirim lewat prepared statement. Insert pengajuan dan
 * pembatalan berjalan dalam transaksi (peminjaman + log_aktivitas).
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
 * pengurangan stok dilakukan saat pengelola memproses (FR-17/18).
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

/* =====================================================================
 * FR-09: Riwayat peminjaman warga
 * ===================================================================== */

/**
 * Label, grup tab, dan tone badge untuk satu status peminjaman.
 * Status `dipinjam` yang sudah melewati jatuh tempo ditampilkan
 * "Terlambat" tanpa mengubah status di database.
 *
 * @return array{label:string,grup:string,tone:string}
 */
function warga_status_info(string $status, ?string $jatuh_tempo = null): array
{
    $peta = [
        'diajukan'     => ['label' => 'Menunggu Verifikasi', 'grup' => 'diajukan',  'tone' => 'warning'],
        'disetujui'    => ['label' => 'Siap Diambil',        'grup' => 'disetujui', 'tone' => 'success'],
        'dipinjam'     => ['label' => 'Sedang Dipinjam',     'grup' => 'dipinjam',  'tone' => 'info'],
        'terlambat'    => ['label' => 'Terlambat',           'grup' => 'dipinjam',  'tone' => 'danger'],
        'dikembalikan' => ['label' => 'Selesai',             'grup' => 'selesai',   'tone' => 'neutral'],
        'ditolak'      => ['label' => 'Ditolak',             'grup' => 'gagal',     'tone' => 'danger'],
        'dibatalkan'   => ['label' => 'Dibatalkan',          'grup' => 'gagal',     'tone' => 'neutral'],
    ];

    $info = $peta[$status] ?? [
        'label' => ucfirst(str_replace('_', ' ', $status)),
        'grup'  => 'lainnya',
        'tone'  => 'neutral',
    ];

    if ($status === 'dipinjam'
        && $jatuh_tempo !== null && $jatuh_tempo !== ''
        && substr($jatuh_tempo, 0, 10) < date('Y-m-d')) {
        $info['label'] = 'Terlambat';
        $info['tone']  = 'danger';
    }

    return $info;
}

/** Whitelist grup tab riwayat; nilai tidak dikenal jatuh ke `semua`. */
function warga_riwayat_filter_valid(string $filter): string
{
    $grup = ['semua', 'diajukan', 'disetujui', 'dipinjam', 'selesai', 'gagal'];

    return in_array($filter, $grup, true) ? $filter : 'semua';
}

/**
 * Status database yang masuk satu grup tab.
 * Sumber tunggal pemetaan tab (array kosong = semua status).
 *
 * @return string[]
 */
function warga_riwayat_status_grup(string $grup): array
{
    return match ($grup) {
        'diajukan'  => ['diajukan'],
        'disetujui' => ['disetujui'],
        'dipinjam'  => ['dipinjam', 'terlambat'],
        'selesai'   => ['dikembalikan'],
        'gagal'     => ['ditolak', 'dibatalkan'],
        default     => [],
    };
}

/**
 * Jumlah transaksi warga per grup tab (untuk badge tab & total paginasi).
 *
 * @return array{semua:int,diajukan:int,disetujui:int,dipinjam:int,selesai:int,gagal:int}
 */
function warga_riwayat_counts(PDO $pdo, int $user_id): array
{
    $counts = ['semua' => 0, 'diajukan' => 0, 'disetujui' => 0, 'dipinjam' => 0, 'selesai' => 0, 'gagal' => 0];

    if ($user_id < 1) {
        return $counts;
    }

    $stmt = $pdo->prepare(
        'SELECT status, COUNT(*) AS jumlah
           FROM peminjaman
          WHERE user_id = :user_id
          GROUP BY status'
    );
    $stmt->execute(['user_id' => $user_id]);

    foreach ($stmt->fetchAll() as $row) {
        $jumlah = (int) $row['jumlah'];
        $counts['semua'] += $jumlah;

        $grup = warga_status_info((string) $row['status'])['grup'];
        if (array_key_exists($grup, $counts)) {
            $counts[$grup] += $jumlah;
        }
    }

    return $counts;
}

/**
 * Daftar transaksi peminjaman milik warga, terbaru dulu, beserta buku tiap
 * transaksi. Buku diambil dengan satu query IN (...) agar tidak N+1.
 *
 * @return array<int,array<string,mixed>>
 */
function warga_riwayat_peminjaman(PDO $pdo, int $user_id, string $filter = 'semua', int $limit = 10, int $offset = 0): array
{
    if ($user_id < 1) {
        return [];
    }

    $filter  = warga_riwayat_filter_valid($filter);
    $limit   = max(1, min(50, $limit));
    $offset  = max(0, $offset);
    $status  = warga_riwayat_status_grup($filter);

    $sql = "SELECT p.id, p.kode_peminjaman, p.status, p.tanggal_pengajuan,
                   p.tanggal_pinjam, p.tanggal_jatuh_tempo, p.batas_ambil,
                   p.catatan, p.alasan_penolakan,
                   pp.nama AS perpustakaan,
                   pg.nama_lengkap AS diproses_oleh,
                   g.tanggal_kembali, g.denda, g.status_denda
              FROM peminjaman p
              JOIN perpustakaan pp ON pp.id = p.perpustakaan_id
              LEFT JOIN users pg ON pg.id = p.diproses_oleh
              LEFT JOIN pengembalian g ON g.peminjaman_id = p.id
             WHERE p.user_id = :user_id";

    $params = ['user_id' => $user_id];
    if ($status !== []) {
        $placeholders = [];
        foreach ($status as $i => $nilai) {
            $placeholders[] = ':s' . $i;
            $params['s' . $i] = $nilai;
        }
        $sql .= ' AND p.status IN (' . implode(',', $placeholders) . ')';
    }

    $sql .= ' ORDER BY p.tanggal_pengajuan DESC, p.id DESC LIMIT :limit OFFSET :offset';

    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll();
    if ($rows === []) {
        return [];
    }

    $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
    $in  = implode(',', array_fill(0, count($ids), '?'));

    $stmt_buku = $pdo->prepare(
        "SELECT dp.peminjaman_id, b.id AS buku_id, b.judul, b.penulis, b.cover, dp.jumlah
           FROM detail_peminjaman dp
           JOIN buku b ON b.id = dp.buku_id
          WHERE dp.peminjaman_id IN ($in)
          ORDER BY dp.id ASC"
    );
    $stmt_buku->execute($ids);

    $buku = [];
    foreach ($stmt_buku->fetchAll() as $row_buku) {
        $buku[(int) $row_buku['peminjaman_id']][] = [
            'buku_id' => (int) $row_buku['buku_id'],
            'judul'   => (string) $row_buku['judul'],
            'penulis' => (string) $row_buku['penulis'],
            'cover'   => $row_buku['cover'],
            'jumlah'  => (int) $row_buku['jumlah'],
        ];
    }

    foreach ($rows as &$row) {
        $row['buku']        = $buku[(int) $row['id']] ?? [];
        $row['status_info'] = warga_status_info((string) $row['status'], $row['tanggal_jatuh_tempo'] ?? null);
    }
    unset($row);

    return $rows;
}

/**
 * Satu transaksi milik warga beserta perpustakaan, pengelola pemroses,
 * data pengembalian, dan daftar buku. null bila tidak ada / bukan milik user.
 *
 * @return array<string,mixed>|null
 */
function warga_peminjaman_detail(PDO $pdo, int $user_id, int $peminjaman_id): ?array
{
    if ($user_id < 1 || $peminjaman_id < 1) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT p.id, p.kode_peminjaman, p.status, p.tanggal_pengajuan,
                p.tanggal_pinjam, p.tanggal_jatuh_tempo, p.batas_ambil,
                p.catatan, p.alasan_penolakan,
                pp.nama AS perpustakaan, pp.alamat AS perpustakaan_alamat,
                pp.jam_operasional,
                pg.nama_lengkap AS diproses_oleh,
                g.tanggal_kembali, g.kondisi_buku, g.hari_terlambat,
                g.denda, g.status_denda
           FROM peminjaman p
           JOIN perpustakaan pp ON pp.id = p.perpustakaan_id
           LEFT JOIN users pg ON pg.id = p.diproses_oleh
           LEFT JOIN pengembalian g ON g.peminjaman_id = p.id
          WHERE p.id = :id AND p.user_id = :user_id
          LIMIT 1'
    );
    $stmt->execute(['id' => $peminjaman_id, 'user_id' => $user_id]);
    $row = $stmt->fetch();

    if ($row === false) {
        return null;
    }

    $stmt_buku = $pdo->prepare(
        'SELECT b.id AS buku_id, b.judul, b.penulis, b.cover, dp.jumlah
           FROM detail_peminjaman dp
           JOIN buku b ON b.id = dp.buku_id
          WHERE dp.peminjaman_id = :id
          ORDER BY dp.id ASC'
    );
    $stmt_buku->execute(['id' => $peminjaman_id]);

    $row['buku'] = array_map(
        static fn (array $b): array => [
            'buku_id' => (int) $b['buku_id'],
            'judul'   => (string) $b['judul'],
            'penulis' => (string) $b['penulis'],
            'cover'   => $b['cover'],
            'jumlah'  => (int) $b['jumlah'],
        ],
        $stmt_buku->fetchAll()
    );
    $row['status_info'] = warga_status_info((string) $row['status'], $row['tanggal_jatuh_tempo'] ?? null);

    return $row;
}

/**
 * Batalkan pengajuan milik warga. Hanya status `diajukan` yang boleh
 * dibatalkan. Baris dikunci (FOR UPDATE) agar tidak balapan dengan pengelola,
 * lalu perubahan status dan log_aktivitas disimpan dalam satu transaksi.
 *
 * @return array{ok:bool,pesan:string}
 */
function warga_peminjaman_batalkan(PDO $pdo, int $user_id, int $peminjaman_id): array
{
    if ($user_id < 1 || $peminjaman_id < 1) {
        return ['ok' => false, 'pesan' => 'Data pembatalan tidak valid.'];
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    if (!is_string($ip) || $ip === '' || mb_strlen($ip) > 45) {
        $ip = null;
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'SELECT id, kode_peminjaman, status
               FROM peminjaman
              WHERE id = :id AND user_id = :user_id
              FOR UPDATE'
        );
        $stmt->execute(['id' => $peminjaman_id, 'user_id' => $user_id]);
        $row = $stmt->fetch();

        if ($row === false) {
            $pdo->rollBack();
            return ['ok' => false, 'pesan' => 'Pengajuan tidak ditemukan.'];
        }

        if ((string) $row['status'] !== 'diajukan') {
            $pdo->rollBack();
            return ['ok' => false, 'pesan' => 'Hanya pengajuan yang belum diverifikasi yang bisa dibatalkan.'];
        }

        $pdo->prepare("UPDATE peminjaman SET status = 'dibatalkan' WHERE id = :id")
            ->execute(['id' => $peminjaman_id]);

        $stmt_judul = $pdo->prepare(
            'SELECT b.judul
               FROM detail_peminjaman dp
               JOIN buku b ON b.id = dp.buku_id
              WHERE dp.peminjaman_id = :id
              ORDER BY dp.id ASC
              LIMIT 1'
        );
        $stmt_judul->execute(['id' => $peminjaman_id]);
        $judul = (string) ($stmt_judul->fetchColumn() ?: '');

        $deskripsi = 'Membatalkan pengajuan ' . (string) $row['kode_peminjaman']
            . ($judul !== '' ? ' untuk buku "' . $judul . '".' : '.');

        $pdo->prepare(
            "INSERT INTO log_aktivitas (user_id, aktivitas, deskripsi, ip_address)
             VALUES (:user_id, 'batalkan_peminjaman', :deskripsi, :ip_address)"
        )->execute([
            'user_id'    => $user_id,
            'deskripsi'  => $deskripsi,
            'ip_address' => $ip,
        ]);

        $pdo->commit();

        return ['ok' => true, 'pesan' => 'Pengajuan ' . (string) $row['kode_peminjaman'] . ' berhasil dibatalkan.'];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        return ['ok' => false, 'pesan' => 'Pembatalan gagal diproses. Coba lagi.'];
    }
}

/** Format tanggal database jadi teks Bahasa Indonesia, mis. "08 Des 2026". */
function warga_tanggal(?string $datetime, bool $dengan_jam = false): string
{
    if ($datetime === null || trim($datetime) === '') {
        return '—';
    }

    $waktu = strtotime($datetime);
    if ($waktu === false) {
        return '—';
    }

    $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $teks  = date('d', $waktu) . ' ' . $bulan[(int) date('n', $waktu) - 1] . ' ' . date('Y', $waktu);

    if ($dengan_jam) {
        $teks .= ' pukul ' . date('H:i', $waktu);
    }

    return $teks;
}
