-- =====================================================================
-- DesaBaca — Database Schema
-- Platform perpustakaan desa hybrid (online/digital + peminjaman fisik)
-- DBMS   : MySQL 8.x / MariaDB 10.5+
-- Engine : InnoDB, utf8mb4
-- =====================================================================
--
-- RINGKASAN HUBUNGAN ANTAR TABEL
-- ---------------------------------------------------------------------
-- perpustakaan (1) ──< (N) users            : pengelola bertugas di satu perpustakaan
--                                             (users.perpustakaan_id, NULL utk warga/admin)
-- kategori     (1) ──< (N) buku             : satu kategori punya banyak buku
-- kategori     (1) ──< (N) kategori         : sub-kategori (parent_id, opsional)
-- buku         (1) ──  (0..1) buku_digital  : satu buku punya paling banyak satu file digital
-- buku         (1) ──< (N) stok_buku        : stok fisik buku per perpustakaan
-- perpustakaan (1) ──< (N) stok_buku        : satu perpustakaan menyimpan banyak stok buku
--                                             (buku <──> perpustakaan = M:N lewat stok_buku)
-- users        (1) ──< (N) peminjaman       : warga mengajukan banyak peminjaman
-- perpustakaan (1) ──< (N) peminjaman       : peminjaman dilakukan di satu perpustakaan
-- users        (1) ──< (N) peminjaman       : pengelola yang memproses (diproses_oleh)
-- peminjaman   (1) ──< (N) detail_peminjaman: satu transaksi bisa memuat beberapa buku
-- buku         (1) ──< (N) detail_peminjaman: satu buku muncul di banyak transaksi
--                                             (buku <──> peminjaman = M:N lewat detail_peminjaman)
-- peminjaman   (1) ──  (0..1) pengembalian  : satu transaksi dikembalikan satu kali
-- users        (1) ──< (N) pengembalian     : pengelola yang menerima (diterima_oleh)
-- users        (1) ──< (N) unduhan_buku     : warga punya riwayat unduhan
-- buku_digital (1) ──< (N) unduhan_buku     : satu file digital diunduh banyak kali
-- users        (1) ──< (N) log_aktivitas    : jejak aktivitas pengguna
-- pengaturan_sistem                         : tabel mandiri (informasi/konfigurasi sistem)
-- ---------------------------------------------------------------------
-- Hak akses (kolom users.role):
--   warga     → katalog, cari, detail, unduh buku digital, pinjam, riwayat
--   pengelola → kelola buku, stok, peminjaman, pengembalian, lihat transaksi
--   admin     → kelola pengguna, perpustakaan, buku, kategori, pengaturan sistem
-- =====================================================================

CREATE DATABASE IF NOT EXISTS desabaca
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE desabaca;

-- Pastikan koneksi impor memakai utf8mb4 (cegah teks rusak seperti "é").
SET NAMES utf8mb4;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS log_aktivitas;
DROP TABLE IF EXISTS unduhan_buku;
DROP TABLE IF EXISTS pengembalian;
DROP TABLE IF EXISTS detail_peminjaman;
DROP TABLE IF EXISTS peminjaman;
DROP TABLE IF EXISTS stok_buku;
DROP TABLE IF EXISTS buku_digital;
DROP TABLE IF EXISTS buku;
DROP TABLE IF EXISTS kategori;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS perpustakaan;
DROP TABLE IF EXISTS pengaturan_sistem;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. perpustakaan : data perpustakaan desa
-- ---------------------------------------------------------------------
CREATE TABLE perpustakaan (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nama              VARCHAR(150) NOT NULL,
  alamat            TEXT NOT NULL,
  desa              VARCHAR(100) NOT NULL,
  kecamatan         VARCHAR(100) NULL,
  kabupaten         VARCHAR(100) NULL,
  no_telepon        VARCHAR(20)  NULL,
  email             VARCHAR(150) NULL,
  jam_operasional   VARCHAR(255) NULL COMMENT 'Contoh: Senin-Jumat 08.00-15.00',
  deskripsi         TEXT NULL,
  status            ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. users : warga, pengelola, admin
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  perpustakaan_id   INT UNSIGNED NULL COMMENT 'Diisi untuk pengelola; NULL untuk warga/admin',
  nama_lengkap      VARCHAR(150) NOT NULL,
  email             VARCHAR(150) NOT NULL,
  password          VARCHAR(255) NOT NULL COMMENT 'Hash (bcrypt/argon2), bukan plaintext',
  nik               CHAR(16)     NULL,
  no_telepon        VARCHAR(20)  NULL,
  alamat            TEXT NULL,
  foto_profil       VARCHAR(255) NULL,
  role              ENUM('warga','pengelola','admin') NOT NULL DEFAULT 'warga',
  status            ENUM('aktif','nonaktif','diblokir') NOT NULL DEFAULT 'aktif',
  last_login_at     DATETIME NULL,
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_nik (nik),
  KEY idx_users_role (role),
  KEY idx_users_perpustakaan (perpustakaan_id),
  CONSTRAINT fk_users_perpustakaan
    FOREIGN KEY (perpustakaan_id) REFERENCES perpustakaan (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. kategori : kategori buku (mendukung sub-kategori)
-- ---------------------------------------------------------------------
CREATE TABLE kategori (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  parent_id   INT UNSIGNED NULL,
  nama        VARCHAR(100) NOT NULL,
  slug        VARCHAR(120) NOT NULL,
  deskripsi   TEXT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_kategori_slug (slug),
  UNIQUE KEY uq_kategori_nama (nama),
  CONSTRAINT fk_kategori_parent
    FOREIGN KEY (parent_id) REFERENCES kategori (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. buku : data induk/katalog buku (informasi bibliografi)
--    tipe_akses menentukan apakah buku fisik, digital, atau keduanya
-- ---------------------------------------------------------------------
CREATE TABLE buku (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kategori_id     INT UNSIGNED NOT NULL,
  judul           VARCHAR(255) NOT NULL,
  penulis         VARCHAR(200) NOT NULL,
  penerbit        VARCHAR(150) NULL,
  tahun_terbit    YEAR NULL,
  isbn            VARCHAR(20) NULL,
  bahasa          VARCHAR(50) NOT NULL DEFAULT 'Indonesia',
  jumlah_halaman  SMALLINT UNSIGNED NULL,
  deskripsi       TEXT NULL,
  cover           VARCHAR(255) NULL,
  tipe_akses      ENUM('fisik','digital','keduanya') NOT NULL DEFAULT 'fisik',
  created_by      INT UNSIGNED NULL,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_buku_isbn (isbn),
  KEY idx_buku_kategori (kategori_id),
  KEY idx_buku_judul (judul),
  KEY idx_buku_penulis (penulis),
  FULLTEXT KEY ft_buku_pencarian (judul, penulis, penerbit),
  CONSTRAINT fk_buku_kategori
    FOREIGN KEY (kategori_id) REFERENCES kategori (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_buku_created_by
    FOREIGN KEY (created_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. buku_digital : file buku digital (1 buku : 0..1 file)
-- ---------------------------------------------------------------------
CREATE TABLE buku_digital (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  buku_id       INT UNSIGNED NOT NULL,
  file_path     VARCHAR(255) NOT NULL,
  format_file   ENUM('pdf','epub','mobi') NOT NULL DEFAULT 'pdf',
  ukuran_file   INT UNSIGNED NULL COMMENT 'Dalam KB',
  jumlah_unduhan INT UNSIGNED NOT NULL DEFAULT 0,
  status        ENUM('tersedia','tidak_tersedia') NOT NULL DEFAULT 'tersedia',
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_buku_digital_buku (buku_id),
  CONSTRAINT fk_buku_digital_buku
    FOREIGN KEY (buku_id) REFERENCES buku (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. stok_buku : ketersediaan buku fisik per perpustakaan (M:N buku–perpustakaan)
-- ---------------------------------------------------------------------
CREATE TABLE stok_buku (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  perpustakaan_id   INT UNSIGNED NOT NULL,
  buku_id           INT UNSIGNED NOT NULL,
  jumlah_total      INT UNSIGNED NOT NULL DEFAULT 0,
  jumlah_tersedia   INT UNSIGNED NOT NULL DEFAULT 0,
  lokasi_rak        VARCHAR(50) NULL,
  kondisi           ENUM('baik','rusak_ringan','rusak_berat') NOT NULL DEFAULT 'baik',
  updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_stok_perpus_buku (perpustakaan_id, buku_id),
  KEY idx_stok_buku (buku_id),
  CONSTRAINT chk_stok_valid CHECK (jumlah_tersedia <= jumlah_total),
  CONSTRAINT fk_stok_perpustakaan
    FOREIGN KEY (perpustakaan_id) REFERENCES perpustakaan (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_stok_buku
    FOREIGN KEY (buku_id) REFERENCES buku (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. peminjaman : header transaksi peminjaman buku fisik
--    Alur status: diajukan → disetujui → dipinjam → dikembalikan
--                 (alternatif: ditolak / dibatalkan / terlambat)
-- ---------------------------------------------------------------------
CREATE TABLE peminjaman (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kode_peminjaman     VARCHAR(30) NOT NULL COMMENT 'Contoh: PJM-20261208-0001',
  user_id             INT UNSIGNED NOT NULL COMMENT 'Warga peminjam',
  perpustakaan_id     INT UNSIGNED NOT NULL,
  diproses_oleh       INT UNSIGNED NULL COMMENT 'Pengelola yang menyetujui/menyerahkan buku',
  status              ENUM('diajukan','disetujui','dipinjam','dikembalikan','ditolak','dibatalkan','terlambat')
                      NOT NULL DEFAULT 'diajukan',
  tanggal_pengajuan   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  tanggal_pinjam      DATE NULL,
  tanggal_jatuh_tempo DATE NULL,
  batas_ambil         DATE NULL COMMENT 'Batas waktu warga mengambil buku di perpustakaan',
  catatan             TEXT NULL,
  alasan_penolakan    VARCHAR(255) NULL,
  created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_peminjaman_kode (kode_peminjaman),
  KEY idx_peminjaman_user (user_id),
  KEY idx_peminjaman_perpus (perpustakaan_id),
  KEY idx_peminjaman_status (status),
  KEY idx_peminjaman_jatuh_tempo (tanggal_jatuh_tempo),
  CONSTRAINT fk_peminjaman_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_peminjaman_perpustakaan
    FOREIGN KEY (perpustakaan_id) REFERENCES perpustakaan (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_peminjaman_diproses
    FOREIGN KEY (diproses_oleh) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 8. detail_peminjaman : buku-buku dalam satu transaksi (M:N peminjaman–buku)
-- ---------------------------------------------------------------------
CREATE TABLE detail_peminjaman (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  peminjaman_id   INT UNSIGNED NOT NULL,
  buku_id         INT UNSIGNED NOT NULL,
  jumlah          TINYINT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_detail_peminjaman_buku (peminjaman_id, buku_id),
  KEY idx_detail_buku (buku_id),
  CONSTRAINT fk_detail_peminjaman
    FOREIGN KEY (peminjaman_id) REFERENCES peminjaman (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_detail_buku
    FOREIGN KEY (buku_id) REFERENCES buku (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 9. pengembalian : pencatatan pengembalian buku (1 peminjaman : 0..1 pengembalian)
-- ---------------------------------------------------------------------
CREATE TABLE pengembalian (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  peminjaman_id       INT UNSIGNED NOT NULL,
  diterima_oleh       INT UNSIGNED NULL COMMENT 'Pengelola yang menerima buku',
  tanggal_kembali     DATE NOT NULL,
  kondisi_buku        ENUM('baik','rusak_ringan','rusak_berat','hilang') NOT NULL DEFAULT 'baik',
  hari_terlambat      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  denda               DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  status_denda        ENUM('tidak_ada','belum_dibayar','lunas') NOT NULL DEFAULT 'tidak_ada',
  catatan             TEXT NULL,
  created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pengembalian_peminjaman (peminjaman_id),
  KEY idx_pengembalian_tanggal (tanggal_kembali),
  CONSTRAINT fk_pengembalian_peminjaman
    FOREIGN KEY (peminjaman_id) REFERENCES peminjaman (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_pengembalian_diterima
    FOREIGN KEY (diterima_oleh) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 10. unduhan_buku : riwayat unduhan buku digital oleh warga
-- ---------------------------------------------------------------------
CREATE TABLE unduhan_buku (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         INT UNSIGNED NOT NULL,
  buku_digital_id INT UNSIGNED NOT NULL,
  ip_address      VARCHAR(45) NULL,
  downloaded_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_unduhan_user (user_id),
  KEY idx_unduhan_buku_digital (buku_digital_id),
  CONSTRAINT fk_unduhan_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_unduhan_buku_digital
    FOREIGN KEY (buku_digital_id) REFERENCES buku_digital (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 11. log_aktivitas : jejak aktivitas pengguna (audit)
-- ---------------------------------------------------------------------
CREATE TABLE log_aktivitas (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NULL,
  aktivitas   VARCHAR(100) NOT NULL COMMENT 'Contoh: tambah_buku, setujui_peminjaman',
  deskripsi   TEXT NULL,
  ip_address  VARCHAR(45) NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_log_user (user_id),
  KEY idx_log_created (created_at),
  CONSTRAINT fk_log_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 12. pengaturan_sistem : informasi & konfigurasi sistem (key–value)
-- ---------------------------------------------------------------------
CREATE TABLE pengaturan_sistem (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kunci       VARCHAR(100) NOT NULL,
  nilai       TEXT NULL,
  keterangan  VARCHAR(255) NULL,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pengaturan_kunci (kunci)
) ENGINE=InnoDB;

-- =====================================================================
-- DATA AWAL (SEED)
-- =====================================================================

INSERT INTO pengaturan_sistem (kunci, nilai, keterangan) VALUES
  ('nama_aplikasi',        'DesaBaca', 'Nama platform'),
  ('durasi_pinjam_hari',   '7',        'Lama peminjaman standar (hari)'),
  ('maks_buku_per_pinjam', '3',        'Maksimal buku dalam satu transaksi'),
  ('maks_pinjaman_aktif',  '3',        'Maksimal peminjaman aktif per warga'),
  ('batas_ambil_hari',     '2',        'Batas pengambilan buku setelah disetujui (hari)'),
  ('denda_per_hari',       '500',      'Denda keterlambatan per hari (Rupiah)');

INSERT INTO kategori (nama, slug, deskripsi) VALUES
  ('Pendidikan',        'pendidikan',        'Buku pelajaran dan referensi pendidikan'),
  ('Pertanian',         'pertanian',         'Pertanian, peternakan, dan perikanan'),
  ('Kesehatan',         'kesehatan',         'Kesehatan masyarakat dan keluarga'),
  ('Anak-anak',         'anak-anak',         'Buku bacaan dan cerita anak'),
  ('Fiksi',             'fiksi',             'Novel dan cerita fiksi'),
  ('Ekonomi & UMKM',    'ekonomi-umkm',      'Kewirausahaan dan usaha desa'),
  ('Agama & Budaya',    'agama-budaya',      'Agama, adat, dan budaya lokal'),
  ('Umum',              'umum',              'Pengetahuan umum');

-- ---------------------------------------------------------------------
-- Data contoh: perpustakaan
-- ---------------------------------------------------------------------
INSERT INTO perpustakaan (nama, alamat, desa, kecamatan, kabupaten, no_telepon, jam_operasional, deskripsi) VALUES
  ('Perpustakaan Desa Sukamaju', 'Jl. Balai Desa No. 1', 'Sukamaju', 'Cibiru', 'Bandung',
   '081200000001', 'Senin-Jumat 08.00-15.00, Sabtu 08.00-12.00',
   'Perpustakaan desa contoh untuk data awal DesaBaca.');




-- ---------------------------------------------------------------------
-- Data contoh: akun pengguna (SEED DEV) — total 50 pengguna
-- Password semua akun: "password" (bcrypt). GANTI untuk produksi.
-- Akun utama: warga@desabaca.id (warga), pengelola@desabaca.id (pengelola), admin@desabaca.id (admin)
-- ---------------------------------------------------------------------
INSERT INTO users (perpustakaan_id, nama_lengkap, email, password, no_telepon, role, status) VALUES
  (NULL, 'Warga Contoh', 'warga@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000001', 'warga', 'aktif'),
  ((SELECT id FROM perpustakaan LIMIT 1), 'Pengelola Perpustakaan', 'pengelola@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000002', 'pengelola', 'aktif'),
  (NULL, 'Administrator DesaBaca', 'admin@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000003', 'admin', 'aktif'),
  (NULL, 'Budi Santoso', 'warga02@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000004', 'warga', 'aktif'),
  (NULL, 'Siti Santoso', 'warga03@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000005', 'warga', 'aktif'),
  (NULL, 'Ahmad Santoso', 'warga04@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000006', 'warga', 'aktif'),
  (NULL, 'Dewi Santoso', 'warga05@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000007', 'warga', 'aktif'),
  (NULL, 'Agus Santoso', 'warga06@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000008', 'warga', 'aktif'),
  (NULL, 'Rina Santoso', 'warga07@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000009', 'warga', 'aktif'),
  (NULL, 'Joko Santoso', 'warga08@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000010', 'warga', 'aktif'),
  (NULL, 'Sri Santoso', 'warga09@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000011', 'warga', 'aktif'),
  (NULL, 'Bambang Santoso', 'warga10@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000012', 'warga', 'aktif'),
  (NULL, 'Ani Santoso', 'warga11@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000013', 'warga', 'aktif'),
  (NULL, 'Dedi Santoso', 'warga12@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000014', 'warga', 'aktif'),
  (NULL, 'Fitri Santoso', 'warga13@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000015', 'warga', 'aktif'),
  (NULL, 'Eko Santoso', 'warga14@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000016', 'warga', 'aktif'),
  (NULL, 'Nur Santoso', 'warga15@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000017', 'warga', 'aktif'),
  (NULL, 'Rudi Santoso', 'warga16@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000018', 'warga', 'aktif'),
  (NULL, 'Maya Santoso', 'warga17@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000019', 'warga', 'aktif'),
  (NULL, 'Andi Santoso', 'warga18@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000020', 'warga', 'aktif'),
  (NULL, 'Wulan Santoso', 'warga19@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000021', 'warga', 'aktif'),
  (NULL, 'Hadi Santoso', 'warga20@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000022', 'warga', 'aktif'),
  (NULL, 'Lestari Santoso', 'warga21@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000023', 'warga', 'aktif'),
  (NULL, 'Rizky Santoso', 'warga22@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000024', 'warga', 'aktif'),
  (NULL, 'Putri Santoso', 'warga23@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000025', 'warga', 'aktif'),
  (NULL, 'Fajar Santoso', 'warga24@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000026', 'warga', 'aktif'),
  (NULL, 'Ratna Santoso', 'warga25@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000027', 'warga', 'aktif'),
  (NULL, 'Dwi Santoso', 'warga26@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000028', 'warga', 'aktif'),
  (NULL, 'Wahyu Santoso', 'warga27@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000029', 'warga', 'aktif'),
  (NULL, 'Indah Santoso', 'warga28@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000030', 'warga', 'aktif'),
  (NULL, 'Bayu Santoso', 'warga29@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000031', 'warga', 'aktif'),
  (NULL, 'Sari Santoso', 'warga30@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000032', 'warga', 'aktif'),
  (NULL, 'Eka Santoso', 'warga31@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000033', 'warga', 'aktif'),
  (NULL, 'Budi Wijaya', 'warga32@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000034', 'warga', 'aktif'),
  (NULL, 'Siti Wijaya', 'warga33@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000035', 'warga', 'aktif'),
  (NULL, 'Ahmad Wijaya', 'warga34@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000036', 'warga', 'aktif'),
  (NULL, 'Dewi Wijaya', 'warga35@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000037', 'warga', 'aktif'),
  (NULL, 'Agus Wijaya', 'warga36@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000038', 'warga', 'aktif'),
  (NULL, 'Rina Wijaya', 'warga37@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000039', 'warga', 'aktif'),
  (NULL, 'Joko Wijaya', 'warga38@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000040', 'warga', 'aktif'),
  (NULL, 'Sri Wijaya', 'warga39@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000041', 'warga', 'aktif'),
  (NULL, 'Bambang Wijaya', 'warga40@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000042', 'warga', 'nonaktif'),
  (NULL, 'Ani Wijaya', 'warga41@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000043', 'warga', 'nonaktif'),
  (NULL, 'Dedi Wijaya', 'warga42@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000044', 'warga', 'nonaktif'),
  (NULL, 'Fitri Wijaya', 'warga43@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000045', 'warga', 'diblokir'),
  (NULL, 'Eko Wijaya', 'warga44@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000046', 'warga', 'diblokir'),
  (NULL, 'Nur Wijaya', 'warga45@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000047', 'warga', 'diblokir'),
  ((SELECT id FROM perpustakaan LIMIT 1), 'Rudi Wijaya', 'pengelola02@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000048', 'pengelola', 'aktif'),
  ((SELECT id FROM perpustakaan LIMIT 1), 'Maya Wijaya', 'pengelola03@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000049', 'pengelola', 'aktif'),
  (NULL, 'Andi Wijaya', 'admin02@desabaca.id', '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', '081201000050', 'admin', 'aktif');

-- ---------------------------------------------------------------------
-- Data contoh: buku (200 judul) — ISBN dikosongkan (NULL) agar tidak ada ISBN palsu bentrok
-- ---------------------------------------------------------------------
INSERT INTO buku (kategori_id, judul, penulis, penerbit, tahun_terbit, isbn, bahasa, jumlah_halaman, deskripsi, cover, tipe_akses, created_by) VALUES
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Laskar Pelangi', 'Andrea Hirata', 'Bentang Pustaka', 2005, NULL, 'Indonesia', 529, 'Novel tentang perjuangan sepuluh anak di Belitung untuk tetap bersekolah.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Bumi Manusia', 'Pramoedya Ananta Toer', 'Hasta Mitra', 1980, NULL, 'Indonesia', 535, 'Novel sejarah tentang Minke pada masa kolonial Hindia Belanda.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Negeri 5 Menara', 'Ahmad Fuadi', 'Gramedia Pustaka Utama', 2009, NULL, 'Indonesia', 423, 'Kisah enam santri di pondok pesantren yang mengejar mimpi dengan semangat "man jadda wajada".', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Filosofi Teras', 'Henry Manampiring', 'Penerbit Buku Kompas', 2018, NULL, 'Indonesia', 346, 'Pengantar filsafat Stoa untuk menghadapi masalah sehari-hari.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Rich Dad Poor Dad', 'Robert T. Kiyosaki', 'Gramedia Pustaka Utama', 2000, NULL, 'Indonesia', 280, 'Pengenalan literasi keuangan dan pola pikir tentang uang serta aset.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Atomic Habits', 'James Clear', 'Gramedia Pustaka Utama', 2019, NULL, 'Indonesia', 352, 'Cara membangun kebiasaan baik dan meninggalkan kebiasaan buruk lewat perubahan kecil.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Pangeran Kecil', 'Antoine de Saint-Exupéry', 'Gramedia Pustaka Utama', 2018, NULL, 'Indonesia', 120, 'Dongeng klasik tentang seorang pangeran kecil yang berkelana antarplanet.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Pendidikan Kaum Tertindas', 'Paulo Freire', 'LP3ES', 2008, NULL, 'Indonesia', 200, 'Gagasan pendidikan yang membebaskan dan berpihak pada masyarakat.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Dasar-Dasar Ekonomi Dasar', 'Rina Anggraini', 'Andi Offset', 2003, NULL, 'Indonesia', 93, 'Buku pendamping belajar yang membahas dasar-dasar ekonomi dasar secara bertahap untuk pelajar dan guru.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Kimia Praktis', 'Budi Hidayat', 'Pustaka Pelajar', 2016, NULL, 'Indonesia', 163, 'Buku pendamping belajar yang membahas kimia praktis secara bertahap untuk pelajar dan guru.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Matematika Diskrit Praktis', 'Andi Firmansyah', 'Deepublish', 1998, NULL, 'Indonesia', 115, 'Buku pendamping belajar yang membahas matematika diskrit praktis secara bertahap untuk pelajar dan guru.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Seni Budaya Praktis', 'Wulan Firmansyah', 'Mizan', 2001, NULL, 'Inggris', 208, 'Buku pendamping belajar yang membahas seni budaya praktis secara bertahap untuk pelajar dan guru.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'IPA Terpadu untuk Pelajar', 'Joko Firmansyah', 'Deepublish', 2025, NULL, 'Indonesia', 575, 'Buku pendamping belajar yang membahas ipa terpadu untuk pelajar secara bertahap untuk pelajar dan guru.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Komputer Dasar Praktis', 'Dedi Kusuma', 'Mizan', 2015, NULL, 'Indonesia', 557, 'Buku pendamping belajar yang membahas komputer dasar praktis secara bertahap untuk pelajar dan guru.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Mengenal IPS Terpadu', 'Sri Hidayat', 'Deepublish', 2007, NULL, 'Inggris', 501, 'Buku pendamping belajar yang membahas mengenal ips terpadu secara bertahap untuk pelajar dan guru.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Bahasa Inggris untuk Pemula', 'Siti Permata', 'Gramedia Pustaka Utama', 2008, NULL, 'Indonesia', 574, 'Buku pendamping belajar yang membahas bahasa inggris untuk pemula secara bertahap untuk pelajar dan guru.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Panduan Ekonomi Dasar', 'Fajar Hidayat', 'Deepublish', 2010, NULL, 'Indonesia', 381, 'Buku pendamping belajar yang membahas panduan ekonomi dasar secara bertahap untuk pelajar dan guru.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Panduan Kimia', 'Nur Hidayat', 'Deepublish', 2001, NULL, 'Indonesia', 470, 'Buku pendamping belajar yang membahas panduan kimia secara bertahap untuk pelajar dan guru.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Belajar Sejarah Indonesia', 'Hadi Pratama', 'Bentang Pustaka', 2023, NULL, 'Indonesia', 270, 'Buku pendamping belajar yang membahas belajar sejarah indonesia secara bertahap untuk pelajar dan guru.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Belajar Matematika Diskrit', 'Sri Firmansyah', 'Pustaka Pelajar', 2010, NULL, 'Indonesia', 131, 'Buku pendamping belajar yang membahas belajar matematika diskrit secara bertahap untuk pelajar dan guru.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Belajar Matematika', 'Sri Hartono', 'Kompas', 2009, NULL, 'Indonesia', 588, 'Buku pendamping belajar yang membahas belajar matematika secara bertahap untuk pelajar dan guru.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Kimia untuk Pemula', 'Nur Hidayat', 'Mizan', 1998, NULL, 'Indonesia', 556, 'Buku pendamping belajar yang membahas kimia untuk pemula secara bertahap untuk pelajar dan guru.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Dasar-Dasar Matematika', 'Ani Hidayat', 'Erlangga', 2017, NULL, 'Indonesia', 250, 'Buku pendamping belajar yang membahas dasar-dasar matematika secara bertahap untuk pelajar dan guru.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Panduan Matematika', 'Fitri Anggraini', 'Deepublish', 2015, NULL, 'Indonesia', 254, 'Buku pendamping belajar yang membahas panduan matematika secara bertahap untuk pelajar dan guru.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Matematika Diskrit untuk Pemula', 'Dwi Kusuma', 'Pustaka Pelajar', 2016, NULL, 'Indonesia', 340, 'Buku pendamping belajar yang membahas matematika diskrit untuk pemula secara bertahap untuk pelajar dan guru.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Dasar-Dasar Bahasa Indonesia', 'Bambang Setiawan', 'Gramedia Pustaka Utama', 2024, NULL, 'Indonesia', 362, 'Buku pendamping belajar yang membahas dasar-dasar bahasa indonesia secara bertahap untuk pelajar dan guru.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Biologi Praktis', 'Wulan Hidayat', 'Deepublish', 1999, NULL, 'Inggris', 524, 'Buku pendamping belajar yang membahas biologi praktis secara bertahap untuk pelajar dan guru.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Strategi Belajar Matematika Diskrit', 'Siti Kusuma', 'Gramedia Pustaka Utama', 2009, NULL, 'Indonesia', 323, 'Buku pendamping belajar yang membahas strategi belajar matematika diskrit secara bertahap untuk pelajar dan guru.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Strategi Belajar Astronomi', 'Wahyu Firmansyah', 'Kompas', 2005, NULL, 'Indonesia', 579, 'Buku pendamping belajar yang membahas strategi belajar astronomi secara bertahap untuk pelajar dan guru.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Dasar-Dasar Kewarganegaraan', 'Ani Pratama', 'Andi Offset', 2020, NULL, 'Indonesia', 333, 'Buku pendamping belajar yang membahas dasar-dasar kewarganegaraan secara bertahap untuk pelajar dan guru.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Biologi untuk Pelajar', 'Siti Setiawan', 'Gramedia Pustaka Utama', 2017, NULL, 'Indonesia', 268, 'Buku pendamping belajar yang membahas biologi untuk pelajar secara bertahap untuk pelajar dan guru.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pendidikan'), 'Bahasa Indonesia untuk Pemula', 'Lestari Firmansyah', 'Bentang Pustaka', 2021, NULL, 'Indonesia', 399, 'Buku pendamping belajar yang membahas bahasa indonesia untuk pemula secara bertahap untuk pelajar dan guru.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Usaha Kakao untuk Petani Desa', 'Bayu Pratama', 'Deepublish', 2007, NULL, 'Inggris', 397, 'Panduan praktis tentang usaha kakao untuk petani desa untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Ikan Nila untuk Pemula', 'Nur Wijaya', 'Pustaka Pelajar', 2014, NULL, 'Indonesia', 131, 'Panduan praktis tentang ikan nila untuk pemula untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Teknik Merawat Jagung', 'Rizky Rahmawati', 'Pustaka Pelajar', 1999, NULL, 'Indonesia', 217, 'Panduan praktis tentang teknik merawat jagung untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Teknik Merawat Ikan Nila', 'Fajar Permata', 'Andi Offset', 2006, NULL, 'Indonesia', 424, 'Panduan praktis tentang teknik merawat ikan nila untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Mengelola Ikan Nila secara Praktis', 'Lestari Santoso', 'Bentang Pustaka', 2005, NULL, 'Indonesia', 250, 'Panduan praktis tentang mengelola ikan nila secara praktis untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Padi untuk Pemula', 'Lestari Permata', 'Kompas', 2016, NULL, 'Indonesia', 325, 'Panduan praktis tentang padi untuk pemula untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Panduan Budidaya Kopi', 'Rizky Nugroho', 'Kompas', 2019, NULL, 'Indonesia', 172, 'Panduan praktis tentang panduan budidaya kopi untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Usaha Ubi Kayu untuk Petani Desa', 'Siti Setiawan', 'Gramedia Pustaka Utama', 2014, NULL, 'Indonesia', 210, 'Panduan praktis tentang usaha ubi kayu untuk petani desa untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Jagung untuk Pemula', 'Rina Permata', 'Deepublish', 2000, NULL, 'Indonesia', 212, 'Panduan praktis tentang jagung untuk pemula untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Teknik Merawat Cabai', 'Hadi Nugroho', 'Kompas', 2018, NULL, 'Indonesia', 219, 'Panduan praktis tentang teknik merawat cabai untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Cabai untuk Pemula', 'Ahmad Permata', 'Pustaka Pelajar', 2021, NULL, 'Indonesia', 527, 'Panduan praktis tentang cabai untuk pemula untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Mangga untuk Pemula', 'Rudi Pratama', 'Deepublish', 2016, NULL, 'Indonesia', 196, 'Panduan praktis tentang mangga untuk pemula untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Usaha Kopi untuk Petani Desa', 'Wahyu Anggraini', 'Mizan', 2016, NULL, 'Indonesia', 522, 'Panduan praktis tentang usaha kopi untuk petani desa untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Teknik Merawat Mangga', 'Joko Santoso', 'Mizan', 1999, NULL, 'Indonesia', 141, 'Panduan praktis tentang teknik merawat mangga untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Budidaya Ikan Nila', 'Rina Wijaya', 'Mizan', 2005, NULL, 'Inggris', 127, 'Panduan praktis tentang budidaya ikan nila untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Mengelola Cabai secara Praktis', 'Ani Anggraini', 'Pustaka Pelajar', 2006, NULL, 'Indonesia', 153, 'Panduan praktis tentang mengelola cabai secara praktis untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Panduan Budidaya Ayam Petelur', 'Rizky Saputra', 'Mizan', 2011, NULL, 'Indonesia', 587, 'Panduan praktis tentang panduan budidaya ayam petelur untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Budidaya Ayam Petelur', 'Budi Saputra', 'Mizan', 2021, NULL, 'Indonesia', 251, 'Panduan praktis tentang budidaya ayam petelur untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Tomat untuk Pemula', 'Ani Anggraini', 'Bentang Pustaka', 2013, NULL, 'Indonesia', 544, 'Panduan praktis tentang tomat untuk pemula untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Teknik Merawat Kambing', 'Putri Hidayat', 'Pustaka Pelajar', 2004, NULL, 'Inggris', 454, 'Panduan praktis tentang teknik merawat kambing untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Ubi Kayu untuk Pemula', 'Ratna Hidayat', 'Andi Offset', 2015, NULL, 'Indonesia', 95, 'Panduan praktis tentang ubi kayu untuk pemula untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Panduan Budidaya Sapi Perah', 'Wulan Setiawan', 'Erlangga', 2017, NULL, 'Indonesia', 171, 'Panduan praktis tentang panduan budidaya sapi perah untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Budidaya Jagung', 'Lestari Hidayat', 'Bentang Pustaka', 2011, NULL, 'Indonesia', 334, 'Panduan praktis tentang budidaya jagung untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Teknik Merawat Kelapa', 'Ratna Hidayat', 'Gramedia Pustaka Utama', 2020, NULL, 'Indonesia', 559, 'Panduan praktis tentang teknik merawat kelapa untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'pertanian'), 'Budidaya Kambing', 'Dedi Permata', 'Andi Offset', 2015, NULL, 'Inggris', 581, 'Panduan praktis tentang budidaya kambing untuk petani dan warga desa, dari persiapan sampai panen.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Hidup Sehat: Panduan Jamur dan Pengobatan Tradisional', 'Agus Rahmawati', 'Kompas', 2003, NULL, 'Indonesia', 339, 'Buku kesehatan masyarakat tentang hidup sehat: panduan jamur dan pengobatan tradisional, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Pertolongan Pertama untuk Masyarakat Desa', 'Sri Kusuma', 'Gramedia Pustaka Utama', 2013, NULL, 'Indonesia', 343, 'Buku kesehatan masyarakat tentang pertolongan pertama untuk masyarakat desa, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Pencegahan Stunting untuk Masyarakat Desa', 'Siti Saputra', 'Bentang Pustaka', 2020, NULL, 'Indonesia', 555, 'Buku kesehatan masyarakat tentang pencegahan stunting untuk masyarakat desa, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Mengenal Kesehatan Remaja', 'Ahmad Saputra', 'Andi Offset', 2000, NULL, 'Indonesia', 547, 'Buku kesehatan masyarakat tentang mengenal kesehatan remaja, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Hidup Sehat: Panduan Pencegahan Stunting', 'Indah Pratama', 'Deepublish', 2018, NULL, 'Indonesia', 438, 'Buku kesehatan masyarakat tentang hidup sehat: panduan pencegahan stunting, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Mengenal Pencegahan Stunting', 'Ahmad Kusuma', 'Kompas', 2023, NULL, 'Indonesia', 441, 'Buku kesehatan masyarakat tentang mengenal pencegahan stunting, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Mengenal Kesehatan Gigi', 'Dwi Setiawan', 'Mizan', 2022, NULL, 'Indonesia', 225, 'Buku kesehatan masyarakat tentang mengenal kesehatan gigi, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Jamur dan Pengobatan Tradisional untuk Masyarakat Desa', 'Lestari Nugroho', 'Mizan', 2016, NULL, 'Indonesia', 589, 'Buku kesehatan masyarakat tentang jamur dan pengobatan tradisional untuk masyarakat desa, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Hidup Sehat: Panduan Kebersihan Lingkungan', 'Fajar Santoso', 'Deepublish', 2004, NULL, 'Inggris', 298, 'Buku kesehatan masyarakat tentang hidup sehat: panduan kebersihan lingkungan, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Kebersihan Lingkungan untuk Masyarakat Desa', 'Dewi Setiawan', 'Mizan', 2019, NULL, 'Indonesia', 134, 'Buku kesehatan masyarakat tentang kebersihan lingkungan untuk masyarakat desa, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Mengenal Pencegahan Diabetes', 'Budi Nugroho', 'Pustaka Pelajar', 2000, NULL, 'Indonesia', 271, 'Buku kesehatan masyarakat tentang mengenal pencegahan diabetes, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Mengenal Pertolongan Pertama', 'Joko Wibowo', 'Mizan', 1999, NULL, 'Indonesia', 455, 'Buku kesehatan masyarakat tentang mengenal pertolongan pertama, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Hidup Sehat: Panduan Kesehatan Lansia', 'Rizky Rahmawati', 'Erlangga', 2018, NULL, 'Indonesia', 170, 'Buku kesehatan masyarakat tentang hidup sehat: panduan kesehatan lansia, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Kesehatan Remaja untuk Masyarakat Desa', 'Joko Pratama', 'Pustaka Pelajar', 2006, NULL, 'Indonesia', 440, 'Buku kesehatan masyarakat tentang kesehatan remaja untuk masyarakat desa, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Hidup Sehat: Panduan Pertolongan Pertama', 'Ahmad Permata', 'Mizan', 2024, NULL, 'Indonesia', 134, 'Buku kesehatan masyarakat tentang hidup sehat: panduan pertolongan pertama, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Hidup Sehat: Panduan Kesehatan Ibu dan Anak', 'Rina Anggraini', 'Andi Offset', 2004, NULL, 'Indonesia', 361, 'Buku kesehatan masyarakat tentang hidup sehat: panduan kesehatan ibu dan anak, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Kesehatan Gigi untuk Masyarakat Desa', 'Eko Wijaya', 'Deepublish', 1998, NULL, 'Indonesia', 578, 'Buku kesehatan masyarakat tentang kesehatan gigi untuk masyarakat desa, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Gizi Seimbang untuk Masyarakat Desa', 'Wulan Hidayat', 'Gramedia Pustaka Utama', 2015, NULL, 'Indonesia', 183, 'Buku kesehatan masyarakat tentang gizi seimbang untuk masyarakat desa, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Sanitasi Rumah Tangga untuk Masyarakat Desa', 'Maya Setiawan', 'Erlangga', 2001, NULL, 'Indonesia', 528, 'Buku kesehatan masyarakat tentang sanitasi rumah tangga untuk masyarakat desa, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Kesehatan Lansia untuk Masyarakat Desa', 'Putri Kusuma', 'Deepublish', 2010, NULL, 'Indonesia', 250, 'Buku kesehatan masyarakat tentang kesehatan lansia untuk masyarakat desa, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Mengenal Sanitasi Rumah Tangga', 'Sri Anggraini', 'Erlangga', 2011, NULL, 'Indonesia', 81, 'Buku kesehatan masyarakat tentang mengenal sanitasi rumah tangga, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Hidup Sehat: Panduan Sanitasi Rumah Tangga', 'Ahmad Pratama', 'Pustaka Pelajar', 2009, NULL, 'Indonesia', 163, 'Buku kesehatan masyarakat tentang hidup sehat: panduan sanitasi rumah tangga, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Panduan Jamur dan Pengobatan Tradisional untuk Keluarga', 'Bambang Kusuma', 'Kompas', 2015, NULL, 'Indonesia', 409, 'Buku kesehatan masyarakat tentang panduan jamur dan pengobatan tradisional untuk keluarga, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Hidup Sehat: Panduan Gizi Seimbang', 'Nur Saputra', 'Bentang Pustaka', 2016, NULL, 'Indonesia', 273, 'Buku kesehatan masyarakat tentang hidup sehat: panduan gizi seimbang, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'kesehatan'), 'Panduan Kesehatan Lansia untuk Keluarga', 'Ani Setiawan', 'Pustaka Pelajar', 2007, NULL, 'Inggris', 200, 'Buku kesehatan masyarakat tentang panduan kesehatan lansia untuk keluarga, ditulis dengan bahasa yang mudah dipahami keluarga.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Petualangan Kiko di Gunung Kecil', 'Fitri Wijaya', 'Deepublish', 2015, NULL, 'Indonesia', 267, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Cerita Raka dan Kancil', 'Joko Wijaya', 'Erlangga', 2013, NULL, 'Indonesia', 576, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Cerita Tita dan Kambing Kecil', 'Ani Santoso', 'Bentang Pustaka', 2018, NULL, 'Indonesia', 216, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Cerita Pipo dan Burung Pipit', 'Ani Nugroho', 'Bentang Pustaka', 2006, NULL, 'Indonesia', 379, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Petualangan Pipo di Sungai Jernih', 'Fitri Saputra', 'Kompas', 2003, NULL, 'Indonesia', 198, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Dongeng Sinta dan Pantai Selatan', 'Eka Anggraini', 'Bentang Pustaka', 2021, NULL, 'Indonesia', 196, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Petualangan Bella di Pulau Kura', 'Putri Anggraini', 'Andi Offset', 2019, NULL, 'Indonesia', 356, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Dongeng Pipo dan Kebun Nenek', 'Sari Permata', 'Andi Offset', 2014, NULL, 'Indonesia', 158, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Cerita Kiko dan Kucing', 'Fajar Wijaya', 'Kompas', 2021, NULL, 'Indonesia', 429, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Petualangan Dodo di Pantai Selatan', 'Bayu Kusuma', 'Kompas', 2025, NULL, 'Inggris', 424, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Mimi si Pemberani dari Hutan Bambu', 'Ratna Permata', 'Kompas', 2015, NULL, 'Indonesia', 304, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Dongeng Bella dan Desa Sukamaju', 'Dewi Hartono', 'Pustaka Pelajar', 2018, NULL, 'Indonesia', 277, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Dongeng Bimo dan Gunung Kecil', 'Budi Saputra', 'Mizan', 2025, NULL, 'Indonesia', 363, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Dongeng Bimo dan Kebun Nenek', 'Sri Permata', 'Mizan', 2023, NULL, 'Indonesia', 109, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Cerita Raka dan Kelinci', 'Dedi Wibowo', 'Bentang Pustaka', 2004, NULL, 'Indonesia', 493, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Lala si Pemberani dari Kebun Nenek', 'Maya Setiawan', 'Gramedia Pustaka Utama', 2011, NULL, 'Indonesia', 464, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Petualangan Pipo di Kota Pelangi', 'Sri Permata', 'Deepublish', 2006, NULL, 'Indonesia', 253, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Petualangan Lala di Pantai Selatan', 'Ahmad Firmansyah', 'Erlangga', 2010, NULL, 'Indonesia', 388, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Cerita Dodo dan Kelinci', 'Maya Rahmawati', 'Mizan', 1998, NULL, 'Indonesia', 176, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Petualangan Bella di Kebun Nenek', 'Dwi Santoso', 'Mizan', 2001, NULL, 'Indonesia', 507, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Dongeng Bella dan Pantai Selatan', 'Ahmad Pratama', 'Kompas', 1999, NULL, 'Indonesia', 436, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Cerita Tita dan Kucing', 'Indah Rahmawati', 'Deepublish', 2016, NULL, 'Indonesia', 96, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Cerita Mimi dan Kelinci', 'Wahyu Pratama', 'Kompas', 2025, NULL, 'Indonesia', 97, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'anak-anak'), 'Pipo si Pemberani dari Kebun Nenek', 'Bayu Saputra', 'Bentang Pustaka', 2010, NULL, 'Indonesia', 144, 'Cerita anak yang seru dan penuh pesan moral, cocok dibacakan sebelum tidur.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Senja di Rumah Kayu di Bukit', 'Hadi Santoso', 'Gramedia Pustaka Utama', 2018, NULL, 'Indonesia', 260, 'Karya fiksi yang menghadirkan kisah senja di rumah kayu di bukit dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Perjalanan Rangga', 'Agus Nugroho', 'Erlangga', 2017, NULL, 'Indonesia', 266, 'Karya fiksi yang menghadirkan kisah perjalanan rangga dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Jejak Dimas di Pasar Malam', 'Budi Firmansyah', 'Mizan', 2016, NULL, 'Indonesia', 432, 'Karya fiksi yang menghadirkan kisah jejak dimas di pasar malam dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Surat untuk Dimas', 'Eka Saputra', 'Kompas', 2022, NULL, 'Indonesia', 88, 'Karya fiksi yang menghadirkan kisah surat untuk dimas dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Senja di Lereng Gunung', 'Wahyu Permata', 'Andi Offset', 2016, NULL, 'Indonesia', 108, 'Karya fiksi yang menghadirkan kisah senja di lereng gunung dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Perjalanan Kirana', 'Indah Santoso', 'Pustaka Pelajar', 2000, NULL, 'Indonesia', 345, 'Karya fiksi yang menghadirkan kisah perjalanan kirana dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Surat untuk Nadia', 'Wahyu Permata', 'Pustaka Pelajar', 2009, NULL, 'Indonesia', 202, 'Karya fiksi yang menghadirkan kisah surat untuk nadia dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Surat untuk Sinta', 'Bambang Kusuma', 'Pustaka Pelajar', 2019, NULL, 'Indonesia', 244, 'Karya fiksi yang menghadirkan kisah surat untuk sinta dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Perjalanan Maya', 'Fajar Wijaya', 'Kompas', 2003, NULL, 'Indonesia', 599, 'Karya fiksi yang menghadirkan kisah perjalanan maya dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Surat untuk Galih', 'Sari Saputra', 'Deepublish', 2020, NULL, 'Indonesia', 186, 'Karya fiksi yang menghadirkan kisah surat untuk galih dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Senja di Kota Hujan', 'Eka Hidayat', 'Mizan', 2021, NULL, 'Indonesia', 175, 'Karya fiksi yang menghadirkan kisah senja di kota hujan dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Senja di Pasar Malam', 'Budi Wibowo', 'Mizan', 2019, NULL, 'Indonesia', 115, 'Karya fiksi yang menghadirkan kisah senja di pasar malam dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Surat untuk Rangga', 'Budi Rahmawati', 'Gramedia Pustaka Utama', 2019, NULL, 'Indonesia', 114, 'Karya fiksi yang menghadirkan kisah surat untuk rangga dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Perjalanan Galih', 'Bambang Wijaya', 'Mizan', 2022, NULL, 'Indonesia', 344, 'Karya fiksi yang menghadirkan kisah perjalanan galih dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Senja di Desa Sukamaju', 'Bayu Hidayat', 'Andi Offset', 2002, NULL, 'Indonesia', 554, 'Karya fiksi yang menghadirkan kisah senja di desa sukamaju dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Perjalanan Rani', 'Wahyu Wijaya', 'Deepublish', 2008, NULL, 'Indonesia', 312, 'Karya fiksi yang menghadirkan kisah perjalanan rani dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Perjalanan Laras', 'Fitri Santoso', 'Andi Offset', 2014, NULL, 'Inggris', 425, 'Karya fiksi yang menghadirkan kisah perjalanan laras dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Jejak Kirana di Pelabuhan Tua', 'Sri Nugroho', 'Mizan', 2020, NULL, 'Indonesia', 223, 'Karya fiksi yang menghadirkan kisah jejak kirana di pelabuhan tua dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Jejak Laras di Pelabuhan Tua', 'Fajar Anggraini', 'Mizan', 2010, NULL, 'Indonesia', 356, 'Karya fiksi yang menghadirkan kisah jejak laras di pelabuhan tua dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Jejak Rangga di Lereng Gunung', 'Wulan Hidayat', 'Gramedia Pustaka Utama', 1999, NULL, 'Indonesia', 461, 'Karya fiksi yang menghadirkan kisah jejak rangga di lereng gunung dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Surat untuk Maya', 'Agus Saputra', 'Kompas', 2020, NULL, 'Indonesia', 242, 'Karya fiksi yang menghadirkan kisah surat untuk maya dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'fiksi'), 'Perjalanan Sinta', 'Indah Saputra', 'Deepublish', 2011, NULL, 'Indonesia', 331, 'Karya fiksi yang menghadirkan kisah perjalanan sinta dengan latar kehidupan yang dekat dengan pembaca.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Kios Pulsa: Peluang Usaha Desa', 'Siti Santoso', 'Deepublish', 2017, NULL, 'Indonesia', 499, 'Buku inspirasi usaha tentang kios pulsa: peluang usaha desa, lengkap dengan langkah memulai dan mengelola.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Mengelola Keuangan Usaha Usaha Camilan', 'Dedi Nugroho', 'Gramedia Pustaka Utama', 2005, NULL, 'Indonesia', 459, 'Buku inspirasi usaha tentang mengelola keuangan usaha usaha camilan, lengkap dengan langkah memulai dan mengelola.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Jasa Jahit: Peluang Usaha Desa', 'Joko Anggraini', 'Mizan', 2003, NULL, 'Indonesia', 136, 'Buku inspirasi usaha tentang jasa jahit: peluang usaha desa, lengkap dengan langkah memulai dan mengelola.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Panduan Olahan Singkong untuk UMKM', 'Sari Wibowo', 'Pustaka Pelajar', 2017, NULL, 'Indonesia', 267, 'Buku inspirasi usaha tentang panduan olahan singkong untuk umkm, lengkap dengan langkah memulai dan mengelola.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Memulai Usaha Batik Desa', 'Andi Pratama', 'Deepublish', 2008, NULL, 'Indonesia', 521, 'Buku inspirasi usaha tentang memulai usaha batik desa, lengkap dengan langkah memulai dan mengelola.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Memulai Usaha Kios Pulsa', 'Dwi Firmansyah', 'Gramedia Pustaka Utama', 2015, NULL, 'Inggris', 456, 'Buku inspirasi usaha tentang memulai usaha kios pulsa, lengkap dengan langkah memulai dan mengelola.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Strategi Pemasaran Kios Pulsa', 'Nur Wibowo', 'Andi Offset', 2023, NULL, 'Indonesia', 459, 'Buku inspirasi usaha tentang strategi pemasaran kios pulsa, lengkap dengan langkah memulai dan mengelola.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Olahan Singkong: Peluang Usaha Desa', 'Bambang Rahmawati', 'Erlangga', 2021, NULL, 'Indonesia', 431, 'Buku inspirasi usaha tentang olahan singkong: peluang usaha desa, lengkap dengan langkah memulai dan mengelola.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Memulai Usaha Budidaya Jamur', 'Agus Permata', 'Pustaka Pelajar', 2002, NULL, 'Indonesia', 246, 'Buku inspirasi usaha tentang memulai usaha budidaya jamur, lengkap dengan langkah memulai dan mengelola.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Mengelola Keuangan Usaha Budidaya Jamur', 'Dedi Kusuma', 'Deepublish', 2016, NULL, 'Indonesia', 215, 'Buku inspirasi usaha tentang mengelola keuangan usaha budidaya jamur, lengkap dengan langkah memulai dan mengelola.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Strategi Pemasaran Peternakan Ayam', 'Lestari Wibowo', 'Gramedia Pustaka Utama', 2016, NULL, 'Indonesia', 556, 'Buku inspirasi usaha tentang strategi pemasaran peternakan ayam, lengkap dengan langkah memulai dan mengelola.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Panduan Peternakan Ayam untuk UMKM', 'Sri Wijaya', 'Pustaka Pelajar', 2017, NULL, 'Indonesia', 435, 'Buku inspirasi usaha tentang panduan peternakan ayam untuk umkm, lengkap dengan langkah memulai dan mengelola.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Strategi Pemasaran Budidaya Jamur', 'Ratna Kusuma', 'Bentang Pustaka', 2021, NULL, 'Inggris', 119, 'Buku inspirasi usaha tentang strategi pemasaran budidaya jamur, lengkap dengan langkah memulai dan mengelola.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Mengelola Keuangan Usaha Warung Kopi', 'Dewi Nugroho', 'Mizan', 1999, NULL, 'Indonesia', 374, 'Buku inspirasi usaha tentang mengelola keuangan usaha warung kopi, lengkap dengan langkah memulai dan mengelola.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Peternakan Ayam: Peluang Usaha Desa', 'Dewi Nugroho', 'Kompas', 2015, NULL, 'Indonesia', 217, 'Buku inspirasi usaha tentang peternakan ayam: peluang usaha desa, lengkap dengan langkah memulai dan mengelola.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Kerajinan Bambu: Peluang Usaha Desa', 'Dedi Saputra', 'Kompas', 2011, NULL, 'Indonesia', 166, 'Buku inspirasi usaha tentang kerajinan bambu: peluang usaha desa, lengkap dengan langkah memulai dan mengelola.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Mengelola Keuangan Usaha Olahan Singkong', 'Wahyu Hidayat', 'Gramedia Pustaka Utama', 2023, NULL, 'Indonesia', 549, 'Buku inspirasi usaha tentang mengelola keuangan usaha olahan singkong, lengkap dengan langkah memulai dan mengelola.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Memulai Usaha Toko Kelontong', 'Rina Kusuma', 'Pustaka Pelajar', 2015, NULL, 'Indonesia', 147, 'Buku inspirasi usaha tentang memulai usaha toko kelontong, lengkap dengan langkah memulai dan mengelola.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Memulai Usaha Usaha Camilan', 'Bambang Nugroho', 'Erlangga', 2017, NULL, 'Indonesia', 475, 'Buku inspirasi usaha tentang memulai usaha usaha camilan, lengkap dengan langkah memulai dan mengelola.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Strategi Pemasaran Jasa Jahit', 'Fajar Firmansyah', 'Kompas', 2004, NULL, 'Indonesia', 386, 'Buku inspirasi usaha tentang strategi pemasaran jasa jahit, lengkap dengan langkah memulai dan mengelola.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Panduan Kios Pulsa untuk UMKM', 'Eko Anggraini', 'Erlangga', 2009, NULL, 'Indonesia', 122, 'Buku inspirasi usaha tentang panduan kios pulsa untuk umkm, lengkap dengan langkah memulai dan mengelola.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Budidaya Jamur: Peluang Usaha Desa', 'Siti Nugroho', 'Erlangga', 2019, NULL, 'Indonesia', 225, 'Buku inspirasi usaha tentang budidaya jamur: peluang usaha desa, lengkap dengan langkah memulai dan mengelola.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Memulai Usaha Jasa Jahit', 'Nur Nugroho', 'Andi Offset', 2008, NULL, 'Indonesia', 464, 'Buku inspirasi usaha tentang memulai usaha jasa jahit, lengkap dengan langkah memulai dan mengelola.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'), 'Panduan Toko Kelontong untuk UMKM', 'Rudi Anggraini', 'Deepublish', 2020, NULL, 'Indonesia', 561, 'Buku inspirasi usaha tentang panduan toko kelontong untuk umkm, lengkap dengan langkah memulai dan mengelola.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Sejarah Tradisi Panen di Desa', 'Eko Wibowo', 'Mizan', 2025, NULL, 'Indonesia', 384, 'Buku tentang sejarah tradisi panen di desa sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Mengenal Bahasa Daerah di Nusantara', 'Rina Permata', 'Deepublish', 2007, NULL, 'Indonesia', 80, 'Buku tentang mengenal bahasa daerah di nusantara sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Mengenal Tradisi Panen di Nusantara', 'Dwi Kusuma', 'Kompas', 1998, NULL, 'Indonesia', 100, 'Buku tentang mengenal tradisi panen di nusantara sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Tradisi Panen dan Budaya Kita', 'Rina Hidayat', 'Erlangga', 2016, NULL, 'Indonesia', 478, 'Buku tentang tradisi panen dan budaya kita sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Nilai Kesenian Daerah dalam Kehidupan Sehari-hari', 'Wahyu Firmansyah', 'Pustaka Pelajar', 2021, NULL, 'Indonesia', 321, 'Buku tentang nilai kesenian daerah dalam kehidupan sehari-hari sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Gotong Royong dan Budaya Kita', 'Dedi Santoso', 'Mizan', 2023, NULL, 'Indonesia', 326, 'Buku tentang gotong royong dan budaya kita sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Sejarah Upacara Adat di Desa', 'Wulan Wijaya', 'Pustaka Pelajar', 2020, NULL, 'Indonesia', 336, 'Buku tentang sejarah upacara adat di desa sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Mengenal Toleransi di Nusantara', 'Dedi Setiawan', 'Mizan', 2007, NULL, 'Indonesia', 365, 'Buku tentang mengenal toleransi di nusantara sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Sejarah Cerita Rakyat di Desa', 'Indah Anggraini', 'Bentang Pustaka', 2023, NULL, 'Indonesia', 490, 'Buku tentang sejarah cerita rakyat di desa sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Toleransi dan Budaya Kita', 'Rizky Wibowo', 'Bentang Pustaka', 2016, NULL, 'Indonesia', 588, 'Buku tentang toleransi dan budaya kita sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Mengenal Kesenian Daerah di Nusantara', 'Fitri Kusuma', 'Andi Offset', 2011, NULL, 'Indonesia', 438, 'Buku tentang mengenal kesenian daerah di nusantara sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Sejarah Tari Tradisional di Desa', 'Bayu Setiawan', 'Andi Offset', 2003, NULL, 'Indonesia', 255, 'Buku tentang sejarah tari tradisional di desa sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Nilai Cerita Rakyat dalam Kehidupan Sehari-hari', 'Sri Hartono', 'Bentang Pustaka', 2023, NULL, 'Inggris', 400, 'Buku tentang nilai cerita rakyat dalam kehidupan sehari-hari sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Tari Tradisional dan Budaya Kita', 'Putri Setiawan', 'Erlangga', 2020, NULL, 'Indonesia', 239, 'Buku tentang tari tradisional dan budaya kita sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Mengenal Rumah Adat di Nusantara', 'Indah Anggraini', 'Deepublish', 2005, NULL, 'Indonesia', 136, 'Buku tentang mengenal rumah adat di nusantara sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Mengenal Cerita Rakyat di Nusantara', 'Fajar Santoso', 'Gramedia Pustaka Utama', 2019, NULL, 'Indonesia', 352, 'Buku tentang mengenal cerita rakyat di nusantara sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Nilai Toleransi dalam Kehidupan Sehari-hari', 'Sri Pratama', 'Bentang Pustaka', 2020, NULL, 'Indonesia', 487, 'Buku tentang nilai toleransi dalam kehidupan sehari-hari sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Nilai Tradisi Panen dalam Kehidupan Sehari-hari', 'Agus Setiawan', 'Erlangga', 2009, NULL, 'Indonesia', 144, 'Buku tentang nilai tradisi panen dalam kehidupan sehari-hari sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Sejarah Rumah Adat di Desa', 'Fajar Permata', 'Gramedia Pustaka Utama', 2020, NULL, 'Indonesia', 501, 'Buku tentang sejarah rumah adat di desa sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Mengenal Tari Tradisional di Nusantara', 'Dewi Wijaya', 'Andi Offset', 2005, NULL, 'Indonesia', 402, 'Buku tentang mengenal tari tradisional di nusantara sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Bahasa Daerah dan Budaya Kita', 'Budi Wibowo', 'Deepublish', 2009, NULL, 'Indonesia', 580, 'Buku tentang bahasa daerah dan budaya kita sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Nilai Bahasa Daerah dalam Kehidupan Sehari-hari', 'Indah Anggraini', 'Bentang Pustaka', 2018, NULL, 'Indonesia', 541, 'Buku tentang nilai bahasa daerah dalam kehidupan sehari-hari sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Lagu Tradisional dan Budaya Kita', 'Maya Kusuma', 'Pustaka Pelajar', 2005, NULL, 'Indonesia', 486, 'Buku tentang lagu tradisional dan budaya kita sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Sejarah Bahasa Daerah di Desa', 'Andi Hidayat', 'Bentang Pustaka', 2018, NULL, 'Inggris', 579, 'Buku tentang sejarah bahasa daerah di desa sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'agama-budaya'), 'Nilai Rumah Adat dalam Kehidupan Sehari-hari', 'Hadi Saputra', 'Mizan', 2015, NULL, 'Indonesia', 439, 'Buku tentang nilai rumah adat dalam kehidupan sehari-hari sebagai kekayaan budaya dan nilai kehidupan masyarakat.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Dunia Gunung Berapi', 'Sari Anggraini', 'Pustaka Pelajar', 2003, NULL, 'Indonesia', 594, 'Buku pengetahuan umum tentang dunia gunung berapi untuk menambah wawasan pembaca segala usia.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Ensiklopedia Hewan Langka', 'Dewi Firmansyah', 'Andi Offset', 2008, NULL, 'Inggris', 137, 'Buku pengetahuan umum tentang ensiklopedia hewan langka untuk menambah wawasan pembaca segala usia.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Dunia Samudra', 'Dedi Permata', 'Andi Offset', 2000, NULL, 'Indonesia', 247, 'Buku pengetahuan umum tentang dunia samudra untuk menambah wawasan pembaca segala usia.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Fakta Menarik tentang Sungai di Indonesia', 'Dwi Nugroho', 'Bentang Pustaka', 2023, NULL, 'Indonesia', 185, 'Buku pengetahuan umum tentang fakta menarik tentang sungai di indonesia untuk menambah wawasan pembaca segala usia.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Mengenal Sungai di Indonesia', 'Agus Hartono', 'Erlangga', 2009, NULL, 'Indonesia', 502, 'Buku pengetahuan umum tentang mengenal sungai di indonesia untuk menambah wawasan pembaca segala usia.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Ensiklopedia Bintang dan Planet', 'Fajar Permata', 'Kompas', 2015, NULL, 'Indonesia', 191, 'Buku pengetahuan umum tentang ensiklopedia bintang dan planet untuk menambah wawasan pembaca segala usia.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Panduan Bintang dan Planet Sehari-hari', 'Agus Saputra', 'Gramedia Pustaka Utama', 2018, NULL, 'Inggris', 439, 'Buku pengetahuan umum tentang panduan bintang dan planet sehari-hari untuk menambah wawasan pembaca segala usia.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Panduan Iklim dan Cuaca Sehari-hari', 'Rudi Anggraini', 'Deepublish', 2001, NULL, 'Indonesia', 328, 'Buku pengetahuan umum tentang panduan iklim dan cuaca sehari-hari untuk menambah wawasan pembaca segala usia.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Panduan Sungai di Indonesia Sehari-hari', 'Joko Anggraini', 'Erlangga', 2002, NULL, 'Indonesia', 175, 'Buku pengetahuan umum tentang panduan sungai di indonesia sehari-hari untuk menambah wawasan pembaca segala usia.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Mengenal Hutan Hujan', 'Eka Anggraini', 'Pustaka Pelajar', 2009, NULL, 'Indonesia', 100, 'Buku pengetahuan umum tentang mengenal hutan hujan untuk menambah wawasan pembaca segala usia.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Mengenal Geografi Indonesia', 'Wahyu Hidayat', 'Mizan', 2020, NULL, 'Indonesia', 555, 'Buku pengetahuan umum tentang mengenal geografi indonesia untuk menambah wawasan pembaca segala usia.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Mengenal Tumbuhan Obat', 'Budi Hidayat', 'Andi Offset', 2016, NULL, 'Indonesia', 443, 'Buku pengetahuan umum tentang mengenal tumbuhan obat untuk menambah wawasan pembaca segala usia.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Dunia Hutan Hujan', 'Joko Santoso', 'Deepublish', 1999, NULL, 'Indonesia', 331, 'Buku pengetahuan umum tentang dunia hutan hujan untuk menambah wawasan pembaca segala usia.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Panduan Sejarah Penemuan Sehari-hari', 'Fitri Wibowo', 'Deepublish', 2020, NULL, 'Indonesia', 84, 'Buku pengetahuan umum tentang panduan sejarah penemuan sehari-hari untuk menambah wawasan pembaca segala usia.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Mengenal Hewan Langka', 'Dewi Saputra', 'Gramedia Pustaka Utama', 2008, NULL, 'Indonesia', 188, 'Buku pengetahuan umum tentang mengenal hewan langka untuk menambah wawasan pembaca segala usia.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Fakta Menarik tentang Tumbuhan Obat', 'Rizky Pratama', 'Kompas', 2005, NULL, 'Indonesia', 112, 'Buku pengetahuan umum tentang fakta menarik tentang tumbuhan obat untuk menambah wawasan pembaca segala usia.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Ensiklopedia Samudra', 'Ahmad Anggraini', 'Andi Offset', 2023, NULL, 'Indonesia', 568, 'Buku pengetahuan umum tentang ensiklopedia samudra untuk menambah wawasan pembaca segala usia.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Panduan Gunung Berapi Sehari-hari', 'Eka Permata', 'Deepublish', 2016, NULL, 'Indonesia', 393, 'Buku pengetahuan umum tentang panduan gunung berapi sehari-hari untuk menambah wawasan pembaca segala usia.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Fakta Menarik tentang Sejarah Penemuan', 'Nur Setiawan', 'Bentang Pustaka', 2008, NULL, 'Indonesia', 289, 'Buku pengetahuan umum tentang fakta menarik tentang sejarah penemuan untuk menambah wawasan pembaca segala usia.', NULL, 'keduanya', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Fakta Menarik tentang Samudra', 'Wulan Permata', 'Deepublish', 2009, NULL, 'Indonesia', 160, 'Buku pengetahuan umum tentang fakta menarik tentang samudra untuk menambah wawasan pembaca segala usia.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Dunia Sejarah Penemuan', 'Bambang Saputra', 'Deepublish', 2012, NULL, 'Indonesia', 511, 'Buku pengetahuan umum tentang dunia sejarah penemuan untuk menambah wawasan pembaca segala usia.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Mengenal Sejarah Penemuan', 'Wahyu Nugroho', 'Gramedia Pustaka Utama', 2014, NULL, 'Indonesia', 119, 'Buku pengetahuan umum tentang mengenal sejarah penemuan untuk menambah wawasan pembaca segala usia.', NULL, 'fisik', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id')),
  ((SELECT id FROM kategori WHERE slug = 'umum'), 'Panduan Hutan Hujan Sehari-hari', 'Rizky Wijaya', 'Bentang Pustaka', 2000, NULL, 'Indonesia', 449, 'Buku pengetahuan umum tentang panduan hutan hujan sehari-hari untuk menambah wawasan pembaca segala usia.', NULL, 'digital', (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'));

-- ---------------------------------------------------------------------
-- Data contoh: buku digital (semua buku 'digital'/'keduanya', 110 baris) — satu file contoh yang sama
-- ---------------------------------------------------------------------
INSERT INTO buku_digital (buku_id, file_path, format_file, ukuran_file)
SELECT id, 'storages/ebooks/panduan_bernapas_untuk_pemula.pdf', 'pdf', 92 FROM buku WHERE tipe_akses IN ('digital', 'keduanya');

-- ---------------------------------------------------------------------
-- Data contoh: stok buku fisik (semua buku 'fisik'/'keduanya', 150 baris)
-- jumlah_tersedia dihitung ulang di akhir seed dari peminjaman aktif dipinjam/terlambat
-- ---------------------------------------------------------------------
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'E-07' FROM buku WHERE judul = 'Laskar Pelangi';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'E-10' FROM buku WHERE judul = 'Bumi Manusia';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 7, 7, 'E-02' FROM buku WHERE judul = 'Negeri 5 Menara';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'H-02' FROM buku WHERE judul = 'Filosofi Teras';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'F-05' FROM buku WHERE judul = 'Rich Dad Poor Dad';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'D-03' FROM buku WHERE judul = 'Pangeran Kecil';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'A-12' FROM buku WHERE judul = 'Kimia Praktis';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'A-03' FROM buku WHERE judul = 'IPA Terpadu untuk Pelajar';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'A-12' FROM buku WHERE judul = 'Komputer Dasar Praktis';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'A-11' FROM buku WHERE judul = 'Mengenal IPS Terpadu';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 4, 4, 'A-02' FROM buku WHERE judul = 'Bahasa Inggris untuk Pemula';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'A-04' FROM buku WHERE judul = 'Panduan Ekonomi Dasar';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'A-01' FROM buku WHERE judul = 'Panduan Kimia';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'A-07' FROM buku WHERE judul = 'Belajar Sejarah Indonesia';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'A-06' FROM buku WHERE judul = 'Belajar Matematika Diskrit';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'A-04' FROM buku WHERE judul = 'Belajar Matematika';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'A-05' FROM buku WHERE judul = 'Kimia untuk Pemula';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'A-07' FROM buku WHERE judul = 'Dasar-Dasar Matematika';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'A-08' FROM buku WHERE judul = 'Panduan Matematika';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'A-09' FROM buku WHERE judul = 'Matematika Diskrit untuk Pemula';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 4, 4, 'A-10' FROM buku WHERE judul = 'Dasar-Dasar Bahasa Indonesia';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'A-12' FROM buku WHERE judul = 'Biologi Praktis';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 7, 7, 'A-05' FROM buku WHERE judul = 'Strategi Belajar Matematika Diskrit';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'A-01' FROM buku WHERE judul = 'Strategi Belajar Astronomi';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 7, 7, 'A-05' FROM buku WHERE judul = 'Dasar-Dasar Kewarganegaraan';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'A-05' FROM buku WHERE judul = 'Biologi untuk Pelajar';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'A-07' FROM buku WHERE judul = 'Bahasa Indonesia untuk Pemula';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'B-03' FROM buku WHERE judul = 'Usaha Kakao untuk Petani Desa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'B-11' FROM buku WHERE judul = 'Ikan Nila untuk Pemula';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'B-08' FROM buku WHERE judul = 'Teknik Merawat Jagung';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'B-05' FROM buku WHERE judul = 'Teknik Merawat Ikan Nila';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'B-09' FROM buku WHERE judul = 'Mengelola Ikan Nila secara Praktis';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'B-02' FROM buku WHERE judul = 'Padi untuk Pemula';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'B-04' FROM buku WHERE judul = 'Usaha Ubi Kayu untuk Petani Desa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'B-10' FROM buku WHERE judul = 'Jagung untuk Pemula';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'B-02' FROM buku WHERE judul = 'Teknik Merawat Cabai';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'B-03' FROM buku WHERE judul = 'Cabai untuk Pemula';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'B-10' FROM buku WHERE judul = 'Mangga untuk Pemula';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'B-12' FROM buku WHERE judul = 'Usaha Kopi untuk Petani Desa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'B-10' FROM buku WHERE judul = 'Budidaya Ikan Nila';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'B-02' FROM buku WHERE judul = 'Mengelola Cabai secara Praktis';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'B-07' FROM buku WHERE judul = 'Panduan Budidaya Ayam Petelur';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 4, 4, 'B-05' FROM buku WHERE judul = 'Budidaya Ayam Petelur';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'B-05' FROM buku WHERE judul = 'Teknik Merawat Kambing';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 7, 7, 'B-07' FROM buku WHERE judul = 'Ubi Kayu untuk Pemula';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'B-08' FROM buku WHERE judul = 'Panduan Budidaya Sapi Perah';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'B-06' FROM buku WHERE judul = 'Budidaya Jagung';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'B-06' FROM buku WHERE judul = 'Teknik Merawat Kelapa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'B-04' FROM buku WHERE judul = 'Budidaya Kambing';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'C-11' FROM buku WHERE judul = 'Hidup Sehat: Panduan Jamur dan Pengobatan Tradisional';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 7, 7, 'C-08' FROM buku WHERE judul = 'Pertolongan Pertama untuk Masyarakat Desa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'C-06' FROM buku WHERE judul = 'Pencegahan Stunting untuk Masyarakat Desa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 7, 7, 'C-05' FROM buku WHERE judul = 'Hidup Sehat: Panduan Pencegahan Stunting';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'C-01' FROM buku WHERE judul = 'Mengenal Pencegahan Stunting';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'C-07' FROM buku WHERE judul = 'Mengenal Kesehatan Gigi';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'C-08' FROM buku WHERE judul = 'Jamur dan Pengobatan Tradisional untuk Masyarakat Desa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 7, 7, 'C-11' FROM buku WHERE judul = 'Hidup Sehat: Panduan Kebersihan Lingkungan';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 7, 7, 'C-01' FROM buku WHERE judul = 'Kebersihan Lingkungan untuk Masyarakat Desa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'C-10' FROM buku WHERE judul = 'Mengenal Pencegahan Diabetes';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'C-07' FROM buku WHERE judul = 'Hidup Sehat: Panduan Kesehatan Lansia';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'C-07' FROM buku WHERE judul = 'Kesehatan Remaja untuk Masyarakat Desa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'C-09' FROM buku WHERE judul = 'Hidup Sehat: Panduan Pertolongan Pertama';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 4, 4, 'C-03' FROM buku WHERE judul = 'Hidup Sehat: Panduan Kesehatan Ibu dan Anak';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'C-10' FROM buku WHERE judul = 'Kesehatan Lansia untuk Masyarakat Desa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'C-04' FROM buku WHERE judul = 'Panduan Jamur dan Pengobatan Tradisional untuk Keluarga';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'C-10' FROM buku WHERE judul = 'Hidup Sehat: Panduan Gizi Seimbang';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'D-04' FROM buku WHERE judul = 'Petualangan Kiko di Gunung Kecil';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'D-03' FROM buku WHERE judul = 'Dongeng Sinta dan Pantai Selatan';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'D-04' FROM buku WHERE judul = 'Petualangan Bella di Pulau Kura';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 4, 4, 'D-05' FROM buku WHERE judul = 'Dongeng Pipo dan Kebun Nenek';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'D-09' FROM buku WHERE judul = 'Cerita Kiko dan Kucing';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'D-03' FROM buku WHERE judul = 'Petualangan Dodo di Pantai Selatan';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 7, 7, 'D-08' FROM buku WHERE judul = 'Mimi si Pemberani dari Hutan Bambu';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'D-07' FROM buku WHERE judul = 'Dongeng Bella dan Desa Sukamaju';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'D-11' FROM buku WHERE judul = 'Dongeng Bimo dan Gunung Kecil';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'D-07' FROM buku WHERE judul = 'Dongeng Bimo dan Kebun Nenek';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'D-11' FROM buku WHERE judul = 'Cerita Raka dan Kelinci';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'D-09' FROM buku WHERE judul = 'Lala si Pemberani dari Kebun Nenek';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'D-08' FROM buku WHERE judul = 'Petualangan Lala di Pantai Selatan';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'D-04' FROM buku WHERE judul = 'Cerita Dodo dan Kelinci';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'D-02' FROM buku WHERE judul = 'Petualangan Bella di Kebun Nenek';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'D-07' FROM buku WHERE judul = 'Dongeng Bella dan Pantai Selatan';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'D-04' FROM buku WHERE judul = 'Cerita Tita dan Kucing';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'D-02' FROM buku WHERE judul = 'Cerita Mimi dan Kelinci';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 7, 7, 'E-06' FROM buku WHERE judul = 'Senja di Rumah Kayu di Bukit';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'E-03' FROM buku WHERE judul = 'Perjalanan Rangga';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 7, 7, 'E-12' FROM buku WHERE judul = 'Jejak Dimas di Pasar Malam';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 4, 4, 'E-01' FROM buku WHERE judul = 'Surat untuk Galih';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'E-06' FROM buku WHERE judul = 'Senja di Kota Hujan';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'E-10' FROM buku WHERE judul = 'Senja di Pasar Malam';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'E-10' FROM buku WHERE judul = 'Surat untuk Rangga';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'E-12' FROM buku WHERE judul = 'Perjalanan Galih';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'E-04' FROM buku WHERE judul = 'Perjalanan Rani';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'E-02' FROM buku WHERE judul = 'Jejak Kirana di Pelabuhan Tua';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 4, 4, 'E-08' FROM buku WHERE judul = 'Jejak Laras di Pelabuhan Tua';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'E-06' FROM buku WHERE judul = 'Jejak Rangga di Lereng Gunung';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'E-08' FROM buku WHERE judul = 'Surat untuk Maya';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'E-02' FROM buku WHERE judul = 'Perjalanan Sinta';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 7, 7, 'F-04' FROM buku WHERE judul = 'Kios Pulsa: Peluang Usaha Desa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'F-05' FROM buku WHERE judul = 'Jasa Jahit: Peluang Usaha Desa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'F-11' FROM buku WHERE judul = 'Panduan Olahan Singkong untuk UMKM';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'F-10' FROM buku WHERE judul = 'Memulai Usaha Batik Desa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'F-04' FROM buku WHERE judul = 'Memulai Usaha Kios Pulsa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'F-05' FROM buku WHERE judul = 'Strategi Pemasaran Kios Pulsa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'F-11' FROM buku WHERE judul = 'Olahan Singkong: Peluang Usaha Desa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'F-10' FROM buku WHERE judul = 'Memulai Usaha Budidaya Jamur';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'F-07' FROM buku WHERE judul = 'Mengelola Keuangan Usaha Budidaya Jamur';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'F-04' FROM buku WHERE judul = 'Panduan Peternakan Ayam untuk UMKM';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'F-10' FROM buku WHERE judul = 'Kerajinan Bambu: Peluang Usaha Desa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'F-01' FROM buku WHERE judul = 'Memulai Usaha Toko Kelontong';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'F-07' FROM buku WHERE judul = 'Memulai Usaha Usaha Camilan';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'F-03' FROM buku WHERE judul = 'Strategi Pemasaran Jasa Jahit';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'F-06' FROM buku WHERE judul = 'Memulai Usaha Jasa Jahit';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'F-09' FROM buku WHERE judul = 'Panduan Toko Kelontong untuk UMKM';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'G-12' FROM buku WHERE judul = 'Mengenal Bahasa Daerah di Nusantara';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'G-06' FROM buku WHERE judul = 'Mengenal Tradisi Panen di Nusantara';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'G-05' FROM buku WHERE judul = 'Tradisi Panen dan Budaya Kita';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'G-05' FROM buku WHERE judul = 'Nilai Kesenian Daerah dalam Kehidupan Sehari-hari';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'G-06' FROM buku WHERE judul = 'Gotong Royong dan Budaya Kita';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 4, 4, 'G-07' FROM buku WHERE judul = 'Sejarah Upacara Adat di Desa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'G-10' FROM buku WHERE judul = 'Toleransi dan Budaya Kita';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'G-05' FROM buku WHERE judul = 'Mengenal Kesenian Daerah di Nusantara';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'G-09' FROM buku WHERE judul = 'Sejarah Tari Tradisional di Desa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 7, 7, 'G-06' FROM buku WHERE judul = 'Nilai Cerita Rakyat dalam Kehidupan Sehari-hari';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'G-12' FROM buku WHERE judul = 'Tari Tradisional dan Budaya Kita';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'G-08' FROM buku WHERE judul = 'Mengenal Rumah Adat di Nusantara';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'G-01' FROM buku WHERE judul = 'Mengenal Cerita Rakyat di Nusantara';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'G-07' FROM buku WHERE judul = 'Nilai Toleransi dalam Kehidupan Sehari-hari';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'G-05' FROM buku WHERE judul = 'Nilai Tradisi Panen dalam Kehidupan Sehari-hari';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'G-02' FROM buku WHERE judul = 'Sejarah Rumah Adat di Desa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'G-12' FROM buku WHERE judul = 'Bahasa Daerah dan Budaya Kita';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'G-02' FROM buku WHERE judul = 'Nilai Bahasa Daerah dalam Kehidupan Sehari-hari';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'G-12' FROM buku WHERE judul = 'Lagu Tradisional dan Budaya Kita';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'G-08' FROM buku WHERE judul = 'Sejarah Bahasa Daerah di Desa';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'G-11' FROM buku WHERE judul = 'Nilai Rumah Adat dalam Kehidupan Sehari-hari';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 1, 1, 'H-11' FROM buku WHERE judul = 'Dunia Gunung Berapi';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'H-12' FROM buku WHERE judul = 'Dunia Samudra';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'H-10' FROM buku WHERE judul = 'Fakta Menarik tentang Sungai di Indonesia';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'H-01' FROM buku WHERE judul = 'Mengenal Sungai di Indonesia';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'H-08' FROM buku WHERE judul = 'Ensiklopedia Bintang dan Planet';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'H-12' FROM buku WHERE judul = 'Panduan Bintang dan Planet Sehari-hari';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 4, 4, 'H-05' FROM buku WHERE judul = 'Panduan Iklim dan Cuaca Sehari-hari';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'H-03' FROM buku WHERE judul = 'Panduan Sungai di Indonesia Sehari-hari';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'H-11' FROM buku WHERE judul = 'Mengenal Hutan Hujan';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'H-10' FROM buku WHERE judul = 'Mengenal Geografi Indonesia';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 7, 7, 'H-03' FROM buku WHERE judul = 'Dunia Hutan Hujan';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'H-10' FROM buku WHERE judul = 'Fakta Menarik tentang Tumbuhan Obat';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 6, 6, 'H-09' FROM buku WHERE judul = 'Ensiklopedia Samudra';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 8, 8, 'H-05' FROM buku WHERE judul = 'Fakta Menarik tentang Sejarah Penemuan';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'H-08' FROM buku WHERE judul = 'Mengenal Sejarah Penemuan';

-- ---------------------------------------------------------------------
-- Data contoh: peminjaman (120 transaksi, semua 7 status, 1 buku per pengajuan sesuai alur warga FR-08)
-- Tanggal relatif CURDATE() agar tidak busuk saat re-import. Kode PJM dari tanggal pengajuan + urutan.
-- ---------------------------------------------------------------------
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -3 DAY), '%Y%m%d'), '-', LPAD(1, 4, '0')), (SELECT id FROM users WHERE email = 'warga@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), NULL, 'diajukan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -3 DAY), INTERVAL 50324 SECOND), NULL, NULL, NULL, 'Dikembalikan tepat waktu.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Usaha Kakao untuk Petani Desa' WHERE p.kode_peminjaman LIKE '%-0001';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -2 DAY), '%Y%m%d'), '-', LPAD(2, 4, '0')), (SELECT id FROM users WHERE email = 'warga@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'disetujui', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -2 DAY), INTERVAL 52882 SECOND), NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'Menunggu verifikasi pengelola.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Memulai Usaha Kios Pulsa' WHERE p.kode_peminjaman LIKE '%-0002';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -4 DAY), '%Y%m%d'), '-', LPAD(3, 4, '0')), (SELECT id FROM users WHERE email = 'warga@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dipinjam', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -4 DAY), INTERVAL 57306 SECOND), DATE_ADD(CURDATE(), INTERVAL -3 DAY), DATE_ADD(CURDATE(), INTERVAL 4 DAY), DATE_ADD(CURDATE(), INTERVAL -2 DAY), 'Sudah diserahkan kepada peminjam.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Kerajinan Bambu: Peluang Usaha Desa' WHERE p.kode_peminjaman LIKE '%-0003';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -16 DAY), '%Y%m%d'), '-', LPAD(4, 4, '0')), (SELECT id FROM users WHERE email = 'warga@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -16 DAY), INTERVAL 34174 SECOND), DATE_ADD(CURDATE(), INTERVAL -15 DAY), DATE_ADD(CURDATE(), INTERVAL -8 DAY), DATE_ADD(CURDATE(), INTERVAL -14 DAY), 'Dikembalikan tepat waktu.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Teknik Merawat Jagung' WHERE p.kode_peminjaman LIKE '%-0004';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -10 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0004';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -5 DAY), '%Y%m%d'), '-', LPAD(5, 4, '0')), (SELECT id FROM users WHERE email = 'warga@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'ditolak', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -5 DAY), INTERVAL 44669 SECOND), NULL, NULL, NULL, NULL, 'Buku sedang dalam perawatan perpustakaan.';
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Padi untuk Pemula' WHERE p.kode_peminjaman LIKE '%-0005';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -9 DAY), '%Y%m%d'), '-', LPAD(6, 4, '0')), (SELECT id FROM users WHERE email = 'warga@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dibatalkan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -9 DAY), INTERVAL 47876 SECOND), NULL, NULL, DATE_ADD(CURDATE(), INTERVAL -6 DAY), 'Menunggu verifikasi pengelola.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Budidaya Ikan Nila' WHERE p.kode_peminjaman LIKE '%-0006';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -2 DAY), '%Y%m%d'), '-', LPAD(7, 4, '0')), (SELECT id FROM users WHERE email = 'warga27@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dipinjam', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -2 DAY), INTERVAL 53435 SECOND), DATE_ADD(CURDATE(), INTERVAL -1 DAY), DATE_ADD(CURDATE(), INTERVAL 6 DAY), DATE_ADD(CURDATE(), INTERVAL 0 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Lala si Pemberani dari Kebun Nenek' WHERE p.kode_peminjaman LIKE '%-0007';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -2 DAY), '%Y%m%d'), '-', LPAD(8, 4, '0')), (SELECT id FROM users WHERE email = 'warga08@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'disetujui', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -2 DAY), INTERVAL 31642 SECOND), NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Mengenal Cerita Rakyat di Nusantara' WHERE p.kode_peminjaman LIKE '%-0008';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -4 DAY), '%Y%m%d'), '-', LPAD(9, 4, '0')), (SELECT id FROM users WHERE email = 'warga32@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'ditolak', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -4 DAY), INTERVAL 31925 SECOND), NULL, NULL, NULL, 'Sudah diserahkan kepada peminjam.', 'Kondisi buku sedang diperbaiki petugas.';
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Surat untuk Galih' WHERE p.kode_peminjaman LIKE '%-0009';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -73 DAY), '%Y%m%d'), '-', LPAD(10, 4, '0')), (SELECT id FROM users WHERE email = 'warga33@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -73 DAY), INTERVAL 30218 SECOND), DATE_ADD(CURDATE(), INTERVAL -72 DAY), DATE_ADD(CURDATE(), INTERVAL -65 DAY), DATE_ADD(CURDATE(), INTERVAL -71 DAY), 'Dikembalikan tepat waktu.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Hidup Sehat: Panduan Kebersihan Lingkungan' WHERE p.kode_peminjaman LIKE '%-0010';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -71 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0010';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -1 DAY), '%Y%m%d'), '-', LPAD(11, 4, '0')), (SELECT id FROM users WHERE email = 'warga11@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), NULL, 'diajukan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -1 DAY), INTERVAL 41120 SECOND), NULL, NULL, NULL, '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Hidup Sehat: Panduan Kesehatan Ibu dan Anak' WHERE p.kode_peminjaman LIKE '%-0011';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -6 DAY), '%Y%m%d'), '-', LPAD(12, 4, '0')), (SELECT id FROM users WHERE email = 'warga16@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dipinjam', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -6 DAY), INTERVAL 28605 SECOND), DATE_ADD(CURDATE(), INTERVAL -5 DAY), DATE_ADD(CURDATE(), INTERVAL 2 DAY), DATE_ADD(CURDATE(), INTERVAL -4 DAY), 'Menunggu verifikasi pengelola.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Strategi Belajar Matematika Diskrit' WHERE p.kode_peminjaman LIKE '%-0012';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -1 DAY), '%Y%m%d'), '-', LPAD(13, 4, '0')), (SELECT id FROM users WHERE email = 'warga25@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), NULL, 'diajukan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -1 DAY), INTERVAL 36302 SECOND), NULL, NULL, NULL, NULL, NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Memulai Usaha Batik Desa' WHERE p.kode_peminjaman LIKE '%-0013';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -99 DAY), '%Y%m%d'), '-', LPAD(14, 4, '0')), (SELECT id FROM users WHERE email = 'warga41@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -99 DAY), INTERVAL 25604 SECOND), DATE_ADD(CURDATE(), INTERVAL -98 DAY), DATE_ADD(CURDATE(), INTERVAL -91 DAY), DATE_ADD(CURDATE(), INTERVAL -97 DAY), 'Sudah diserahkan kepada peminjam.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Cerita Mimi dan Kelinci' WHERE p.kode_peminjaman LIKE '%-0014';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -86 DAY), 'baik', 5, 2500, 'lunas', 'Dikembalikan terlambat 5 hari.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0014';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -15 DAY), '%Y%m%d'), '-', LPAD(15, 4, '0')), (SELECT id FROM users WHERE email = 'warga30@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'terlambat', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -15 DAY), INTERVAL 44941 SECOND), DATE_ADD(CURDATE(), INTERVAL -14 DAY), DATE_ADD(CURDATE(), INTERVAL -7 DAY), DATE_ADD(CURDATE(), INTERVAL -13 DAY), 'Dikembalikan tepat waktu.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Panduan Ekonomi Dasar' WHERE p.kode_peminjaman LIKE '%-0015';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -3 DAY), '%Y%m%d'), '-', LPAD(16, 4, '0')), (SELECT id FROM users WHERE email = 'warga28@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), NULL, 'diajukan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -3 DAY), INTERVAL 55427 SECOND), NULL, NULL, NULL, 'Menunggu verifikasi pengelola.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Pangeran Kecil' WHERE p.kode_peminjaman LIKE '%-0016';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -14 DAY), '%Y%m%d'), '-', LPAD(17, 4, '0')), (SELECT id FROM users WHERE email = 'warga30@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -14 DAY), INTERVAL 50979 SECOND), DATE_ADD(CURDATE(), INTERVAL -13 DAY), DATE_ADD(CURDATE(), INTERVAL -6 DAY), DATE_ADD(CURDATE(), INTERVAL -12 DAY), 'Sudah diserahkan kepada peminjam.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Teknik Merawat Cabai' WHERE p.kode_peminjaman LIKE '%-0017';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -5 DAY), 'baik', 1, 500, 'lunas', 'Dikembalikan terlambat 1 hari.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0017';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -3 DAY), '%Y%m%d'), '-', LPAD(18, 4, '0')), (SELECT id FROM users WHERE email = 'warga37@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'disetujui', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -3 DAY), INTERVAL 33961 SECOND), NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 0 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Cerita Raka dan Kelinci' WHERE p.kode_peminjaman LIKE '%-0018';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -18 DAY), '%Y%m%d'), '-', LPAD(19, 4, '0')), (SELECT id FROM users WHERE email = 'warga12@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'ditolak', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -18 DAY), INTERVAL 55006 SECOND), NULL, NULL, NULL, 'Siap diambil di perpustakaan desa.', 'Jumlah antrean peminjaman buku ini sudah penuh.';
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Memulai Usaha Usaha Camilan' WHERE p.kode_peminjaman LIKE '%-0019';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -65 DAY), '%Y%m%d'), '-', LPAD(20, 4, '0')), (SELECT id FROM users WHERE email = 'warga35@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -65 DAY), INTERVAL 30433 SECOND), DATE_ADD(CURDATE(), INTERVAL -64 DAY), DATE_ADD(CURDATE(), INTERVAL -57 DAY), DATE_ADD(CURDATE(), INTERVAL -63 DAY), 'Siap diambil di perpustakaan desa.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Mimi si Pemberani dari Hutan Bambu' WHERE p.kode_peminjaman LIKE '%-0020';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -52 DAY), 'baik', 5, 2500, 'lunas', 'Dikembalikan terlambat 5 hari.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0020';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -21 DAY), '%Y%m%d'), '-', LPAD(21, 4, '0')), (SELECT id FROM users WHERE email = 'warga05@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'ditolak', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -21 DAY), INTERVAL 34618 SECOND), NULL, NULL, NULL, 'Sudah diserahkan kepada peminjam.', 'Kondisi buku sedang diperbaiki petugas.';
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Senja di Pasar Malam' WHERE p.kode_peminjaman LIKE '%-0021';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -2 DAY), '%Y%m%d'), '-', LPAD(22, 4, '0')), (SELECT id FROM users WHERE email = 'warga24@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dipinjam', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -2 DAY), INTERVAL 53346 SECOND), DATE_ADD(CURDATE(), INTERVAL -1 DAY), DATE_ADD(CURDATE(), INTERVAL 6 DAY), DATE_ADD(CURDATE(), INTERVAL 0 DAY), 'Sudah diserahkan kepada peminjam.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Memulai Usaha Toko Kelontong' WHERE p.kode_peminjaman LIKE '%-0022';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -4 DAY), '%Y%m%d'), '-', LPAD(23, 4, '0')), (SELECT id FROM users WHERE email = 'warga15@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dipinjam', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -4 DAY), INTERVAL 43120 SECOND), DATE_ADD(CURDATE(), INTERVAL -3 DAY), DATE_ADD(CURDATE(), INTERVAL 4 DAY), DATE_ADD(CURDATE(), INTERVAL -2 DAY), 'Menunggu verifikasi pengelola.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Panduan Bintang dan Planet Sehari-hari' WHERE p.kode_peminjaman LIKE '%-0023';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -36 DAY), '%Y%m%d'), '-', LPAD(24, 4, '0')), (SELECT id FROM users WHERE email = 'warga14@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -36 DAY), INTERVAL 26281 SECOND), DATE_ADD(CURDATE(), INTERVAL -35 DAY), DATE_ADD(CURDATE(), INTERVAL -28 DAY), DATE_ADD(CURDATE(), INTERVAL -34 DAY), 'Siap diambil di perpustakaan desa.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Dunia Samudra' WHERE p.kode_peminjaman LIKE '%-0024';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -34 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0024';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -1 DAY), '%Y%m%d'), '-', LPAD(25, 4, '0')), (SELECT id FROM users WHERE email = 'warga14@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dipinjam', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -1 DAY), INTERVAL 46369 SECOND), DATE_ADD(CURDATE(), INTERVAL 0 DAY), DATE_ADD(CURDATE(), INTERVAL 7 DAY), DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'Menunggu verifikasi pengelola.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Perjalanan Rangga' WHERE p.kode_peminjaman LIKE '%-0025';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -6 DAY), '%Y%m%d'), '-', LPAD(26, 4, '0')), (SELECT id FROM users WHERE email = 'warga42@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'ditolak', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -6 DAY), INTERVAL 25486 SECOND), NULL, NULL, NULL, 'Menunggu verifikasi pengelola.', 'Jumlah antrean peminjaman buku ini sudah penuh.';
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Hidup Sehat: Panduan Pencegahan Stunting' WHERE p.kode_peminjaman LIKE '%-0026';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -67 DAY), '%Y%m%d'), '-', LPAD(27, 4, '0')), (SELECT id FROM users WHERE email = 'warga11@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -67 DAY), INTERVAL 25452 SECOND), DATE_ADD(CURDATE(), INTERVAL -66 DAY), DATE_ADD(CURDATE(), INTERVAL -59 DAY), DATE_ADD(CURDATE(), INTERVAL -65 DAY), 'Menunggu verifikasi pengelola.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Budidaya Kambing' WHERE p.kode_peminjaman LIKE '%-0027';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -65 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0027';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -63 DAY), '%Y%m%d'), '-', LPAD(28, 4, '0')), (SELECT id FROM users WHERE email = 'warga04@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -63 DAY), INTERVAL 37483 SECOND), DATE_ADD(CURDATE(), INTERVAL -62 DAY), DATE_ADD(CURDATE(), INTERVAL -55 DAY), DATE_ADD(CURDATE(), INTERVAL -61 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Mengenal Sejarah Penemuan' WHERE p.kode_peminjaman LIKE '%-0028';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -52 DAY), 'rusak_ringan', 3, 1500, 'lunas', 'Dikembalikan terlambat 3 hari.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0028';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '%Y%m%d'), '-', LPAD(29, 4, '0')), (SELECT id FROM users WHERE email = 'warga21@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'terlambat', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -11 DAY), INTERVAL 43724 SECOND), DATE_ADD(CURDATE(), INTERVAL -10 DAY), DATE_ADD(CURDATE(), INTERVAL -3 DAY), DATE_ADD(CURDATE(), INTERVAL -9 DAY), NULL, NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Dongeng Bella dan Desa Sukamaju' WHERE p.kode_peminjaman LIKE '%-0029';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -17 DAY), '%Y%m%d'), '-', LPAD(30, 4, '0')), (SELECT id FROM users WHERE email = 'warga08@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dibatalkan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -17 DAY), INTERVAL 30381 SECOND), NULL, NULL, DATE_ADD(CURDATE(), INTERVAL -14 DAY), NULL, NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Nilai Bahasa Daerah dalam Kehidupan Sehari-hari' WHERE p.kode_peminjaman LIKE '%-0030';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '%Y%m%d'), '-', LPAD(31, 4, '0')), (SELECT id FROM users WHERE email = 'warga34@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), NULL, 'diajukan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 0 DAY), INTERVAL 49577 SECOND), NULL, NULL, NULL, 'Sudah diserahkan kepada peminjam.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Cerita Kiko dan Kucing' WHERE p.kode_peminjaman LIKE '%-0031';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -5 DAY), '%Y%m%d'), '-', LPAD(32, 4, '0')), (SELECT id FROM users WHERE email = 'warga03@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dipinjam', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -5 DAY), INTERVAL 49053 SECOND), DATE_ADD(CURDATE(), INTERVAL -4 DAY), DATE_ADD(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL -3 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Panduan Kimia' WHERE p.kode_peminjaman LIKE '%-0032';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -53 DAY), '%Y%m%d'), '-', LPAD(33, 4, '0')), (SELECT id FROM users WHERE email = 'warga10@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -53 DAY), INTERVAL 27242 SECOND), DATE_ADD(CURDATE(), INTERVAL -52 DAY), DATE_ADD(CURDATE(), INTERVAL -45 DAY), DATE_ADD(CURDATE(), INTERVAL -51 DAY), 'Siap diambil di perpustakaan desa.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Dasar-Dasar Kewarganegaraan' WHERE p.kode_peminjaman LIKE '%-0033';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -51 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0033';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -68 DAY), '%Y%m%d'), '-', LPAD(34, 4, '0')), (SELECT id FROM users WHERE email = 'warga45@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -68 DAY), INTERVAL 53579 SECOND), DATE_ADD(CURDATE(), INTERVAL -67 DAY), DATE_ADD(CURDATE(), INTERVAL -60 DAY), DATE_ADD(CURDATE(), INTERVAL -66 DAY), 'Sudah diserahkan kepada peminjam.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Senja di Rumah Kayu di Bukit' WHERE p.kode_peminjaman LIKE '%-0034';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -63 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0034';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -31 DAY), '%Y%m%d'), '-', LPAD(35, 4, '0')), (SELECT id FROM users WHERE email = 'warga06@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -31 DAY), INTERVAL 41947 SECOND), DATE_ADD(CURDATE(), INTERVAL -30 DAY), DATE_ADD(CURDATE(), INTERVAL -23 DAY), DATE_ADD(CURDATE(), INTERVAL -29 DAY), 'Sudah diserahkan kepada peminjam.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Jasa Jahit: Peluang Usaha Desa' WHERE p.kode_peminjaman LIKE '%-0035';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -26 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0035';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '%Y%m%d'), '-', LPAD(36, 4, '0')), (SELECT id FROM users WHERE email = 'warga26@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), NULL, 'diajukan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 0 DAY), INTERVAL 26976 SECOND), NULL, NULL, NULL, 'Menunggu verifikasi pengelola.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Fakta Menarik tentang Sejarah Penemuan' WHERE p.kode_peminjaman LIKE '%-0036';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -2 DAY), '%Y%m%d'), '-', LPAD(37, 4, '0')), (SELECT id FROM users WHERE email = 'warga18@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'disetujui', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -2 DAY), INTERVAL 53100 SECOND), NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'Sudah diserahkan kepada peminjam.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Mangga untuk Pemula' WHERE p.kode_peminjaman LIKE '%-0037';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -16 DAY), '%Y%m%d'), '-', LPAD(38, 4, '0')), (SELECT id FROM users WHERE email = 'warga36@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'terlambat', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -16 DAY), INTERVAL 51458 SECOND), DATE_ADD(CURDATE(), INTERVAL -15 DAY), DATE_ADD(CURDATE(), INTERVAL -8 DAY), DATE_ADD(CURDATE(), INTERVAL -14 DAY), 'Sudah diserahkan kepada peminjam.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Kesehatan Lansia untuk Masyarakat Desa' WHERE p.kode_peminjaman LIKE '%-0038';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -1 DAY), '%Y%m%d'), '-', LPAD(39, 4, '0')), (SELECT id FROM users WHERE email = 'warga12@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dipinjam', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -1 DAY), INTERVAL 36262 SECOND), DATE_ADD(CURDATE(), INTERVAL 0 DAY), DATE_ADD(CURDATE(), INTERVAL 7 DAY), DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'Menunggu verifikasi pengelola.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Mengenal IPS Terpadu' WHERE p.kode_peminjaman LIKE '%-0039';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -3 DAY), '%Y%m%d'), '-', LPAD(40, 4, '0')), (SELECT id FROM users WHERE email = 'warga10@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dipinjam', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -3 DAY), INTERVAL 49381 SECOND), DATE_ADD(CURDATE(), INTERVAL -2 DAY), DATE_ADD(CURDATE(), INTERVAL 5 DAY), DATE_ADD(CURDATE(), INTERVAL -1 DAY), 'Siap diambil di perpustakaan desa.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Cerita Dodo dan Kelinci' WHERE p.kode_peminjaman LIKE '%-0040';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -4 DAY), '%Y%m%d'), '-', LPAD(41, 4, '0')), (SELECT id FROM users WHERE email = 'warga20@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dipinjam', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -4 DAY), INTERVAL 34223 SECOND), DATE_ADD(CURDATE(), INTERVAL -3 DAY), DATE_ADD(CURDATE(), INTERVAL 4 DAY), DATE_ADD(CURDATE(), INTERVAL -2 DAY), 'Menunggu verifikasi pengelola.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Dunia Hutan Hujan' WHERE p.kode_peminjaman LIKE '%-0041';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -1 DAY), '%Y%m%d'), '-', LPAD(42, 4, '0')), (SELECT id FROM users WHERE email = 'warga19@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), NULL, 'diajukan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -1 DAY), INTERVAL 28892 SECOND), NULL, NULL, NULL, '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Olahan Singkong: Peluang Usaha Desa' WHERE p.kode_peminjaman LIKE '%-0042';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -2 DAY), '%Y%m%d'), '-', LPAD(43, 4, '0')), (SELECT id FROM users WHERE email = 'warga06@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dipinjam', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -2 DAY), INTERVAL 45661 SECOND), DATE_ADD(CURDATE(), INTERVAL -1 DAY), DATE_ADD(CURDATE(), INTERVAL 6 DAY), DATE_ADD(CURDATE(), INTERVAL 0 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Perjalanan Sinta' WHERE p.kode_peminjaman LIKE '%-0043';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '%Y%m%d'), '-', LPAD(44, 4, '0')), (SELECT id FROM users WHERE email = 'warga21@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -13 DAY), INTERVAL 28545 SECOND), DATE_ADD(CURDATE(), INTERVAL -12 DAY), DATE_ADD(CURDATE(), INTERVAL -5 DAY), DATE_ADD(CURDATE(), INTERVAL -11 DAY), 'Siap diambil di perpustakaan desa.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Fakta Menarik tentang Tumbuhan Obat' WHERE p.kode_peminjaman LIKE '%-0044';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -10 DAY), 'rusak_ringan', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0044';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -14 DAY), '%Y%m%d'), '-', LPAD(45, 4, '0')), (SELECT id FROM users WHERE email = 'warga39@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'ditolak', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -14 DAY), INTERVAL 36080 SECOND), NULL, NULL, NULL, 'Siap diambil di perpustakaan desa.', 'Kondisi buku sedang diperbaiki petugas.';
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Gotong Royong dan Budaya Kita' WHERE p.kode_peminjaman LIKE '%-0045';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -73 DAY), '%Y%m%d'), '-', LPAD(46, 4, '0')), (SELECT id FROM users WHERE email = 'warga40@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -73 DAY), INTERVAL 25407 SECOND), DATE_ADD(CURDATE(), INTERVAL -72 DAY), DATE_ADD(CURDATE(), INTERVAL -65 DAY), DATE_ADD(CURDATE(), INTERVAL -71 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Mengelola Ikan Nila secara Praktis' WHERE p.kode_peminjaman LIKE '%-0046';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -69 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0046';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -85 DAY), '%Y%m%d'), '-', LPAD(47, 4, '0')), (SELECT id FROM users WHERE email = 'warga20@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -85 DAY), INTERVAL 39977 SECOND), DATE_ADD(CURDATE(), INTERVAL -84 DAY), DATE_ADD(CURDATE(), INTERVAL -77 DAY), DATE_ADD(CURDATE(), INTERVAL -83 DAY), 'Siap diambil di perpustakaan desa.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Hidup Sehat: Panduan Jamur dan Pengobatan Tradisional' WHERE p.kode_peminjaman LIKE '%-0047';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -76 DAY), 'baik', 1, 500, 'belum_dibayar', 'Dikembalikan terlambat 1 hari.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0047';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -63 DAY), '%Y%m%d'), '-', LPAD(48, 4, '0')), (SELECT id FROM users WHERE email = 'warga37@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -63 DAY), INTERVAL 38780 SECOND), DATE_ADD(CURDATE(), INTERVAL -62 DAY), DATE_ADD(CURDATE(), INTERVAL -55 DAY), DATE_ADD(CURDATE(), INTERVAL -61 DAY), 'Siap diambil di perpustakaan desa.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Belajar Matematika Diskrit' WHERE p.kode_peminjaman LIKE '%-0048';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -60 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0048';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '%Y%m%d'), '-', LPAD(49, 4, '0')), (SELECT id FROM users WHERE email = 'warga24@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dibatalkan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -13 DAY), INTERVAL 30782 SECOND), NULL, NULL, DATE_ADD(CURDATE(), INTERVAL -10 DAY), 'Siap diambil di perpustakaan desa.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Hidup Sehat: Panduan Kesehatan Lansia' WHERE p.kode_peminjaman LIKE '%-0049';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '%Y%m%d'), '-', LPAD(50, 4, '0')), (SELECT id FROM users WHERE email = 'warga23@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'terlambat', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -13 DAY), INTERVAL 36228 SECOND), DATE_ADD(CURDATE(), INTERVAL -12 DAY), DATE_ADD(CURDATE(), INTERVAL -5 DAY), DATE_ADD(CURDATE(), INTERVAL -11 DAY), 'Menunggu verifikasi pengelola.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Budidaya Jagung' WHERE p.kode_peminjaman LIKE '%-0050';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '%Y%m%d'), '-', LPAD(51, 4, '0')), (SELECT id FROM users WHERE email = 'warga17@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'terlambat', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -13 DAY), INTERVAL 52099 SECOND), DATE_ADD(CURDATE(), INTERVAL -12 DAY), DATE_ADD(CURDATE(), INTERVAL -5 DAY), DATE_ADD(CURDATE(), INTERVAL -11 DAY), 'Siap diambil di perpustakaan desa.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Strategi Pemasaran Jasa Jahit' WHERE p.kode_peminjaman LIKE '%-0051';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -13 DAY), '%Y%m%d'), '-', LPAD(52, 4, '0')), (SELECT id FROM users WHERE email = 'warga26@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -13 DAY), INTERVAL 35972 SECOND), DATE_ADD(CURDATE(), INTERVAL -12 DAY), DATE_ADD(CURDATE(), INTERVAL -5 DAY), DATE_ADD(CURDATE(), INTERVAL -11 DAY), NULL, NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Bahasa Inggris untuk Pemula' WHERE p.kode_peminjaman LIKE '%-0052';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -4 DAY), 'baik', 1, 500, 'lunas', 'Dikembalikan terlambat 1 hari.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0052';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -63 DAY), '%Y%m%d'), '-', LPAD(53, 4, '0')), (SELECT id FROM users WHERE email = 'warga27@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -63 DAY), INTERVAL 50322 SECOND), DATE_ADD(CURDATE(), INTERVAL -62 DAY), DATE_ADD(CURDATE(), INTERVAL -55 DAY), DATE_ADD(CURDATE(), INTERVAL -61 DAY), 'Sudah diserahkan kepada peminjam.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Dongeng Pipo dan Kebun Nenek' WHERE p.kode_peminjaman LIKE '%-0053';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -58 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0053';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -24 DAY), '%Y%m%d'), '-', LPAD(54, 4, '0')), (SELECT id FROM users WHERE email = 'warga17@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -24 DAY), INTERVAL 30725 SECOND), DATE_ADD(CURDATE(), INTERVAL -23 DAY), DATE_ADD(CURDATE(), INTERVAL -16 DAY), DATE_ADD(CURDATE(), INTERVAL -22 DAY), NULL, NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Petualangan Dodo di Pantai Selatan' WHERE p.kode_peminjaman LIKE '%-0054';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -21 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0054';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -32 DAY), '%Y%m%d'), '-', LPAD(55, 4, '0')), (SELECT id FROM users WHERE email = 'warga36@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -32 DAY), INTERVAL 33775 SECOND), DATE_ADD(CURDATE(), INTERVAL -31 DAY), DATE_ADD(CURDATE(), INTERVAL -24 DAY), DATE_ADD(CURDATE(), INTERVAL -30 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Ubi Kayu untuk Pemula' WHERE p.kode_peminjaman LIKE '%-0055';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -21 DAY), 'baik', 3, 1500, 'belum_dibayar', 'Dikembalikan terlambat 3 hari.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0055';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -23 DAY), '%Y%m%d'), '-', LPAD(56, 4, '0')), (SELECT id FROM users WHERE email = 'warga31@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'ditolak', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -23 DAY), INTERVAL 45796 SECOND), NULL, NULL, NULL, NULL, 'Stok buku sedang tidak tersedia.';
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Panduan Sungai di Indonesia Sehari-hari' WHERE p.kode_peminjaman LIKE '%-0056';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -71 DAY), '%Y%m%d'), '-', LPAD(57, 4, '0')), (SELECT id FROM users WHERE email = 'warga25@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -71 DAY), INTERVAL 56763 SECOND), DATE_ADD(CURDATE(), INTERVAL -70 DAY), DATE_ADD(CURDATE(), INTERVAL -63 DAY), DATE_ADD(CURDATE(), INTERVAL -69 DAY), 'Dikembalikan tepat waktu.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Panduan Olahan Singkong untuk UMKM' WHERE p.kode_peminjaman LIKE '%-0057';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -65 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0057';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -16 DAY), '%Y%m%d'), '-', LPAD(58, 4, '0')), (SELECT id FROM users WHERE email = 'warga35@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'terlambat', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -16 DAY), INTERVAL 36131 SECOND), DATE_ADD(CURDATE(), INTERVAL -15 DAY), DATE_ADD(CURDATE(), INTERVAL -8 DAY), DATE_ADD(CURDATE(), INTERVAL -14 DAY), NULL, NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Jejak Kirana di Pelabuhan Tua' WHERE p.kode_peminjaman LIKE '%-0058';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -59 DAY), '%Y%m%d'), '-', LPAD(59, 4, '0')), (SELECT id FROM users WHERE email = 'warga34@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -59 DAY), INTERVAL 41236 SECOND), DATE_ADD(CURDATE(), INTERVAL -58 DAY), DATE_ADD(CURDATE(), INTERVAL -51 DAY), DATE_ADD(CURDATE(), INTERVAL -57 DAY), NULL, NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Mengelola Cabai secara Praktis' WHERE p.kode_peminjaman LIKE '%-0059';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -55 DAY), 'rusak_ringan', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0059';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -6 DAY), '%Y%m%d'), '-', LPAD(60, 4, '0')), (SELECT id FROM users WHERE email = 'warga31@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dipinjam', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -6 DAY), INTERVAL 33199 SECOND), DATE_ADD(CURDATE(), INTERVAL -5 DAY), DATE_ADD(CURDATE(), INTERVAL 2 DAY), DATE_ADD(CURDATE(), INTERVAL -4 DAY), 'Menunggu verifikasi pengelola.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Nilai Tradisi Panen dalam Kehidupan Sehari-hari' WHERE p.kode_peminjaman LIKE '%-0060';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -29 DAY), '%Y%m%d'), '-', LPAD(61, 4, '0')), (SELECT id FROM users WHERE email = 'warga29@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -29 DAY), INTERVAL 48811 SECOND), DATE_ADD(CURDATE(), INTERVAL -28 DAY), DATE_ADD(CURDATE(), INTERVAL -21 DAY), DATE_ADD(CURDATE(), INTERVAL -27 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Panduan Budidaya Sapi Perah' WHERE p.kode_peminjaman LIKE '%-0061';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -20 DAY), 'rusak_ringan', 1, 500, 'belum_dibayar', 'Dikembalikan terlambat 1 hari.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0061';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -52 DAY), '%Y%m%d'), '-', LPAD(62, 4, '0')), (SELECT id FROM users WHERE email = 'warga19@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -52 DAY), INTERVAL 45064 SECOND), DATE_ADD(CURDATE(), INTERVAL -51 DAY), DATE_ADD(CURDATE(), INTERVAL -44 DAY), DATE_ADD(CURDATE(), INTERVAL -50 DAY), 'Dikembalikan tepat waktu.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Mengenal Pencegahan Diabetes' WHERE p.kode_peminjaman LIKE '%-0062';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -43 DAY), 'baik', 1, 500, 'lunas', 'Dikembalikan terlambat 1 hari.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0062';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -42 DAY), '%Y%m%d'), '-', LPAD(63, 4, '0')), (SELECT id FROM users WHERE email = 'warga15@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -42 DAY), INTERVAL 49504 SECOND), DATE_ADD(CURDATE(), INTERVAL -41 DAY), DATE_ADD(CURDATE(), INTERVAL -34 DAY), DATE_ADD(CURDATE(), INTERVAL -40 DAY), 'Dikembalikan tepat waktu.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Biologi untuk Pelajar' WHERE p.kode_peminjaman LIKE '%-0063';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -37 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0063';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -1 DAY), '%Y%m%d'), '-', LPAD(64, 4, '0')), (SELECT id FROM users WHERE email = 'warga05@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), NULL, 'diajukan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -1 DAY), INTERVAL 49690 SECOND), NULL, NULL, NULL, 'Siap diambil di perpustakaan desa.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Biologi Praktis' WHERE p.kode_peminjaman LIKE '%-0064';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -6 DAY), '%Y%m%d'), '-', LPAD(65, 4, '0')), (SELECT id FROM users WHERE email = 'warga03@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dibatalkan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -6 DAY), INTERVAL 44823 SECOND), NULL, NULL, DATE_ADD(CURDATE(), INTERVAL -3 DAY), NULL, NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Panduan Budidaya Ayam Petelur' WHERE p.kode_peminjaman LIKE '%-0065';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -2 DAY), '%Y%m%d'), '-', LPAD(66, 4, '0')), (SELECT id FROM users WHERE email = 'warga29@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), NULL, 'diajukan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -2 DAY), INTERVAL 54787 SECOND), NULL, NULL, NULL, 'Dikembalikan tepat waktu.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Filosofi Teras' WHERE p.kode_peminjaman LIKE '%-0066';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -25 DAY), '%Y%m%d'), '-', LPAD(67, 4, '0')), (SELECT id FROM users WHERE email = 'warga43@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -25 DAY), INTERVAL 46353 SECOND), DATE_ADD(CURDATE(), INTERVAL -24 DAY), DATE_ADD(CURDATE(), INTERVAL -17 DAY), DATE_ADD(CURDATE(), INTERVAL -23 DAY), NULL, NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Memulai Usaha Jasa Jahit' WHERE p.kode_peminjaman LIKE '%-0067';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -19 DAY), 'rusak_ringan', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0067';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -24 DAY), '%Y%m%d'), '-', LPAD(68, 4, '0')), (SELECT id FROM users WHERE email = 'warga22@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -24 DAY), INTERVAL 51935 SECOND), DATE_ADD(CURDATE(), INTERVAL -23 DAY), DATE_ADD(CURDATE(), INTERVAL -16 DAY), DATE_ADD(CURDATE(), INTERVAL -22 DAY), 'Siap diambil di perpustakaan desa.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Komputer Dasar Praktis' WHERE p.kode_peminjaman LIKE '%-0068';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -15 DAY), 'baik', 1, 500, 'belum_dibayar', 'Dikembalikan terlambat 1 hari.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0068';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -61 DAY), '%Y%m%d'), '-', LPAD(69, 4, '0')), (SELECT id FROM users WHERE email = 'warga44@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -61 DAY), INTERVAL 50951 SECOND), DATE_ADD(CURDATE(), INTERVAL -60 DAY), DATE_ADD(CURDATE(), INTERVAL -53 DAY), DATE_ADD(CURDATE(), INTERVAL -59 DAY), 'Dikembalikan tepat waktu.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Jagung untuk Pemula' WHERE p.kode_peminjaman LIKE '%-0069';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -58 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0069';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -1 DAY), '%Y%m%d'), '-', LPAD(70, 4, '0')), (SELECT id FROM users WHERE email = 'warga22@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), NULL, 'diajukan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -1 DAY), INTERVAL 54814 SECOND), NULL, NULL, NULL, '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Strategi Belajar Astronomi' WHERE p.kode_peminjaman LIKE '%-0070';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -5 DAY), '%Y%m%d'), '-', LPAD(71, 4, '0')), (SELECT id FROM users WHERE email = 'warga09@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dipinjam', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -5 DAY), INTERVAL 31276 SECOND), DATE_ADD(CURDATE(), INTERVAL -4 DAY), DATE_ADD(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL -3 DAY), 'Sudah diserahkan kepada peminjam.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Tari Tradisional dan Budaya Kita' WHERE p.kode_peminjaman LIKE '%-0071';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -53 DAY), '%Y%m%d'), '-', LPAD(72, 4, '0')), (SELECT id FROM users WHERE email = 'warga07@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -53 DAY), INTERVAL 36422 SECOND), DATE_ADD(CURDATE(), INTERVAL -52 DAY), DATE_ADD(CURDATE(), INTERVAL -45 DAY), DATE_ADD(CURDATE(), INTERVAL -51 DAY), 'Dikembalikan tepat waktu.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'IPA Terpadu untuk Pelajar' WHERE p.kode_peminjaman LIKE '%-0072';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -43 DAY), 'baik', 2, 1000, 'belum_dibayar', 'Dikembalikan terlambat 2 hari.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0072';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -77 DAY), '%Y%m%d'), '-', LPAD(73, 4, '0')), (SELECT id FROM users WHERE email = 'warga13@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -77 DAY), INTERVAL 37983 SECOND), DATE_ADD(CURDATE(), INTERVAL -76 DAY), DATE_ADD(CURDATE(), INTERVAL -69 DAY), DATE_ADD(CURDATE(), INTERVAL -75 DAY), NULL, NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Matematika Diskrit untuk Pemula' WHERE p.kode_peminjaman LIKE '%-0073';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -71 DAY), 'rusak_ringan', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0073';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -2 DAY), '%Y%m%d'), '-', LPAD(74, 4, '0')), (SELECT id FROM users WHERE email = 'warga32@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), NULL, 'diajukan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -2 DAY), INTERVAL 29759 SECOND), NULL, NULL, NULL, 'Siap diambil di perpustakaan desa.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Sejarah Bahasa Daerah di Desa' WHERE p.kode_peminjaman LIKE '%-0074';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -44 DAY), '%Y%m%d'), '-', LPAD(75, 4, '0')), (SELECT id FROM users WHERE email = 'warga28@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -44 DAY), INTERVAL 34481 SECOND), DATE_ADD(CURDATE(), INTERVAL -43 DAY), DATE_ADD(CURDATE(), INTERVAL -36 DAY), DATE_ADD(CURDATE(), INTERVAL -42 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Surat untuk Rangga' WHERE p.kode_peminjaman LIKE '%-0075';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -33 DAY), 'baik', 3, 1500, 'lunas', 'Dikembalikan terlambat 3 hari.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0075';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -97 DAY), '%Y%m%d'), '-', LPAD(76, 4, '0')), (SELECT id FROM users WHERE email = 'warga18@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -97 DAY), INTERVAL 37562 SECOND), DATE_ADD(CURDATE(), INTERVAL -96 DAY), DATE_ADD(CURDATE(), INTERVAL -89 DAY), DATE_ADD(CURDATE(), INTERVAL -95 DAY), 'Dikembalikan tepat waktu.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Memulai Usaha Budidaya Jamur' WHERE p.kode_peminjaman LIKE '%-0076';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -94 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0076';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -70 DAY), '%Y%m%d'), '-', LPAD(77, 4, '0')), (SELECT id FROM users WHERE email = 'warga23@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -70 DAY), INTERVAL 55931 SECOND), DATE_ADD(CURDATE(), INTERVAL -69 DAY), DATE_ADD(CURDATE(), INTERVAL -62 DAY), DATE_ADD(CURDATE(), INTERVAL -68 DAY), NULL, NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Lagu Tradisional dan Budaya Kita' WHERE p.kode_peminjaman LIKE '%-0077';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -64 DAY), 'rusak_ringan', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0077';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -24 DAY), '%Y%m%d'), '-', LPAD(78, 4, '0')), (SELECT id FROM users WHERE email = 'warga02@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'ditolak', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -24 DAY), INTERVAL 49939 SECOND), NULL, NULL, NULL, '', 'Buku sedang dalam perawatan perpustakaan.';
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Panduan Matematika' WHERE p.kode_peminjaman LIKE '%-0078';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -71 DAY), '%Y%m%d'), '-', LPAD(79, 4, '0')), (SELECT id FROM users WHERE email = 'warga38@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -71 DAY), INTERVAL 31331 SECOND), DATE_ADD(CURDATE(), INTERVAL -70 DAY), DATE_ADD(CURDATE(), INTERVAL -63 DAY), DATE_ADD(CURDATE(), INTERVAL -69 DAY), 'Menunggu verifikasi pengelola.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Pencegahan Stunting untuk Masyarakat Desa' WHERE p.kode_peminjaman LIKE '%-0079';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -64 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0079';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -51 DAY), '%Y%m%d'), '-', LPAD(80, 4, '0')), (SELECT id FROM users WHERE email = 'warga16@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -51 DAY), INTERVAL 36122 SECOND), DATE_ADD(CURDATE(), INTERVAL -50 DAY), DATE_ADD(CURDATE(), INTERVAL -43 DAY), DATE_ADD(CURDATE(), INTERVAL -49 DAY), 'Siap diambil di perpustakaan desa.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Teknik Merawat Kambing' WHERE p.kode_peminjaman LIKE '%-0080';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -45 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0080';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -2 DAY), '%Y%m%d'), '-', LPAD(81, 4, '0')), (SELECT id FROM users WHERE email = 'warga39@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), NULL, 'diajukan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -2 DAY), INTERVAL 31819 SECOND), NULL, NULL, NULL, 'Sudah diserahkan kepada peminjam.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Perjalanan Galih' WHERE p.kode_peminjaman LIKE '%-0081';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '%Y%m%d'), '-', LPAD(82, 4, '0')), (SELECT id FROM users WHERE email = 'warga09@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dibatalkan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -11 DAY), INTERVAL 27134 SECOND), NULL, NULL, DATE_ADD(CURDATE(), INTERVAL -8 DAY), 'Dikembalikan tepat waktu.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Jejak Rangga di Lereng Gunung' WHERE p.kode_peminjaman LIKE '%-0082';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -3 DAY), '%Y%m%d'), '-', LPAD(83, 4, '0')), (SELECT id FROM users WHERE email = 'warga02@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'disetujui', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -3 DAY), INTERVAL 45612 SECOND), NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 0 DAY), 'Sudah diserahkan kepada peminjam.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Sejarah Upacara Adat di Desa' WHERE p.kode_peminjaman LIKE '%-0083';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -52 DAY), '%Y%m%d'), '-', LPAD(84, 4, '0')), (SELECT id FROM users WHERE email = 'warga32@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -52 DAY), INTERVAL 40697 SECOND), DATE_ADD(CURDATE(), INTERVAL -51 DAY), DATE_ADD(CURDATE(), INTERVAL -44 DAY), DATE_ADD(CURDATE(), INTERVAL -50 DAY), NULL, NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Dongeng Bimo dan Kebun Nenek' WHERE p.kode_peminjaman LIKE '%-0084';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -40 DAY), 'baik', 4, 2000, 'lunas', 'Dikembalikan terlambat 4 hari.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0084';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -17 DAY), '%Y%m%d'), '-', LPAD(85, 4, '0')), (SELECT id FROM users WHERE email = 'warga33@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -17 DAY), INTERVAL 29102 SECOND), DATE_ADD(CURDATE(), INTERVAL -16 DAY), DATE_ADD(CURDATE(), INTERVAL -9 DAY), DATE_ADD(CURDATE(), INTERVAL -15 DAY), 'Menunggu verifikasi pengelola.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Nilai Toleransi dalam Kehidupan Sehari-hari' WHERE p.kode_peminjaman LIKE '%-0085';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -14 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0085';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -3 DAY), '%Y%m%d'), '-', LPAD(86, 4, '0')), (SELECT id FROM users WHERE email = 'warga13@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'disetujui', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -3 DAY), INTERVAL 38567 SECOND), NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 0 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Jejak Laras di Pelabuhan Tua' WHERE p.kode_peminjaman LIKE '%-0086';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -96 DAY), '%Y%m%d'), '-', LPAD(87, 4, '0')), (SELECT id FROM users WHERE email = 'warga41@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -96 DAY), INTERVAL 36003 SECOND), DATE_ADD(CURDATE(), INTERVAL -95 DAY), DATE_ADD(CURDATE(), INTERVAL -88 DAY), DATE_ADD(CURDATE(), INTERVAL -94 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Petualangan Lala di Pantai Selatan' WHERE p.kode_peminjaman LIKE '%-0087';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -87 DAY), 'baik', 1, 500, 'belum_dibayar', 'Dikembalikan terlambat 1 hari.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0087';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -18 DAY), '%Y%m%d'), '-', LPAD(88, 4, '0')), (SELECT id FROM users WHERE email = 'warga33@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'terlambat', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -18 DAY), INTERVAL 55256 SECOND), DATE_ADD(CURDATE(), INTERVAL -17 DAY), DATE_ADD(CURDATE(), INTERVAL -10 DAY), DATE_ADD(CURDATE(), INTERVAL -16 DAY), 'Dikembalikan tepat waktu.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Toleransi dan Budaya Kita' WHERE p.kode_peminjaman LIKE '%-0088';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -2 DAY), '%Y%m%d'), '-', LPAD(89, 4, '0')), (SELECT id FROM users WHERE email = 'warga04@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dipinjam', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -2 DAY), INTERVAL 46208 SECOND), DATE_ADD(CURDATE(), INTERVAL -1 DAY), DATE_ADD(CURDATE(), INTERVAL 6 DAY), DATE_ADD(CURDATE(), INTERVAL 0 DAY), 'Menunggu verifikasi pengelola.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Mengenal Sungai di Indonesia' WHERE p.kode_peminjaman LIKE '%-0089';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -3 DAY), '%Y%m%d'), '-', LPAD(90, 4, '0')), (SELECT id FROM users WHERE email = 'warga07@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'disetujui', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -3 DAY), INTERVAL 35992 SECOND), NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 0 DAY), 'Dikembalikan tepat waktu.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Mengenal Tradisi Panen di Nusantara' WHERE p.kode_peminjaman LIKE '%-0090';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL 0 DAY), '%Y%m%d'), '-', LPAD(91, 4, '0')), (SELECT id FROM users WHERE email = 'warga38@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), NULL, 'diajukan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 0 DAY), INTERVAL 35430 SECOND), NULL, NULL, NULL, 'Dikembalikan tepat waktu.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Jamur dan Pengobatan Tradisional untuk Masyarakat Desa' WHERE p.kode_peminjaman LIKE '%-0091';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -51 DAY), '%Y%m%d'), '-', LPAD(92, 4, '0')), (SELECT id FROM users WHERE email = 'warga30@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -51 DAY), INTERVAL 55868 SECOND), DATE_ADD(CURDATE(), INTERVAL -50 DAY), DATE_ADD(CURDATE(), INTERVAL -43 DAY), DATE_ADD(CURDATE(), INTERVAL -49 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Kimia Praktis' WHERE p.kode_peminjaman LIKE '%-0092';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -44 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0092';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -30 DAY), '%Y%m%d'), '-', LPAD(93, 4, '0')), (SELECT id FROM users WHERE email = 'warga12@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -30 DAY), INTERVAL 34634 SECOND), DATE_ADD(CURDATE(), INTERVAL -29 DAY), DATE_ADD(CURDATE(), INTERVAL -22 DAY), DATE_ADD(CURDATE(), INTERVAL -28 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Hidup Sehat: Panduan Gizi Seimbang' WHERE p.kode_peminjaman LIKE '%-0093';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -23 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0093';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -1 DAY), '%Y%m%d'), '-', LPAD(94, 4, '0')), (SELECT id FROM users WHERE email = 'warga27@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), NULL, 'diajukan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -1 DAY), INTERVAL 40973 SECOND), NULL, NULL, NULL, 'Siap diambil di perpustakaan desa.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Panduan Iklim dan Cuaca Sehari-hari' WHERE p.kode_peminjaman LIKE '%-0094';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -8 DAY), '%Y%m%d'), '-', LPAD(95, 4, '0')), (SELECT id FROM users WHERE email = 'warga35@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'ditolak', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -8 DAY), INTERVAL 37992 SECOND), NULL, NULL, NULL, 'Sudah diserahkan kepada peminjam.', 'Buku sedang dalam perawatan perpustakaan.';
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Belajar Matematika' WHERE p.kode_peminjaman LIKE '%-0095';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -2 DAY), '%Y%m%d'), '-', LPAD(96, 4, '0')), (SELECT id FROM users WHERE email = 'warga08@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'disetujui', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -2 DAY), INTERVAL 39943 SECOND), NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'Siap diambil di perpustakaan desa.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Teknik Merawat Kelapa' WHERE p.kode_peminjaman LIKE '%-0096';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -10 DAY), '%Y%m%d'), '-', LPAD(97, 4, '0')), (SELECT id FROM users WHERE email = 'warga11@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'terlambat', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -10 DAY), INTERVAL 42578 SECOND), DATE_ADD(CURDATE(), INTERVAL -9 DAY), DATE_ADD(CURDATE(), INTERVAL -2 DAY), DATE_ADD(CURDATE(), INTERVAL -8 DAY), NULL, NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Cabai untuk Pemula' WHERE p.kode_peminjaman LIKE '%-0097';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -3 DAY), '%Y%m%d'), '-', LPAD(98, 4, '0')), (SELECT id FROM users WHERE email = 'warga16@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'disetujui', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -3 DAY), INTERVAL 36401 SECOND), NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 0 DAY), 'Sudah diserahkan kepada peminjam.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Hidup Sehat: Panduan Pertolongan Pertama' WHERE p.kode_peminjaman LIKE '%-0098';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -2 DAY), '%Y%m%d'), '-', LPAD(99, 4, '0')), (SELECT id FROM users WHERE email = 'warga25@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dipinjam', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -2 DAY), INTERVAL 52635 SECOND), DATE_ADD(CURDATE(), INTERVAL -1 DAY), DATE_ADD(CURDATE(), INTERVAL 6 DAY), DATE_ADD(CURDATE(), INTERVAL 0 DAY), 'Siap diambil di perpustakaan desa.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Negeri 5 Menara' WHERE p.kode_peminjaman LIKE '%-0099';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -44 DAY), '%Y%m%d'), '-', LPAD(100, 4, '0')), (SELECT id FROM users WHERE email = 'warga05@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -44 DAY), INTERVAL 41641 SECOND), DATE_ADD(CURDATE(), INTERVAL -43 DAY), DATE_ADD(CURDATE(), INTERVAL -36 DAY), DATE_ADD(CURDATE(), INTERVAL -42 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Ikan Nila untuk Pemula' WHERE p.kode_peminjaman LIKE '%-0100';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -41 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0100';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -15 DAY), '%Y%m%d'), '-', LPAD(101, 4, '0')), (SELECT id FROM users WHERE email = 'warga14@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'ditolak', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -15 DAY), INTERVAL 57286 SECOND), NULL, NULL, NULL, NULL, 'Stok buku sedang tidak tersedia.';
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Dongeng Bimo dan Gunung Kecil' WHERE p.kode_peminjaman LIKE '%-0101';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -56 DAY), '%Y%m%d'), '-', LPAD(102, 4, '0')), (SELECT id FROM users WHERE email = 'warga42@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -56 DAY), INTERVAL 45894 SECOND), DATE_ADD(CURDATE(), INTERVAL -55 DAY), DATE_ADD(CURDATE(), INTERVAL -48 DAY), DATE_ADD(CURDATE(), INTERVAL -54 DAY), NULL, NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Mengenal Hutan Hujan' WHERE p.kode_peminjaman LIKE '%-0102';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -43 DAY), 'baik', 5, 2500, 'lunas', 'Dikembalikan terlambat 5 hari.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0102';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -82 DAY), '%Y%m%d'), '-', LPAD(103, 4, '0')), (SELECT id FROM users WHERE email = 'warga11@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -82 DAY), INTERVAL 29999 SECOND), DATE_ADD(CURDATE(), INTERVAL -81 DAY), DATE_ADD(CURDATE(), INTERVAL -74 DAY), DATE_ADD(CURDATE(), INTERVAL -80 DAY), 'Sudah diserahkan kepada peminjam.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Ensiklopedia Bintang dan Planet' WHERE p.kode_peminjaman LIKE '%-0103';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -78 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0103';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -1 DAY), '%Y%m%d'), '-', LPAD(104, 4, '0')), (SELECT id FROM users WHERE email = 'warga30@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dipinjam', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -1 DAY), INTERVAL 36509 SECOND), DATE_ADD(CURDATE(), INTERVAL 0 DAY), DATE_ADD(CURDATE(), INTERVAL 7 DAY), DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'Siap diambil di perpustakaan desa.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Kimia untuk Pemula' WHERE p.kode_peminjaman LIKE '%-0104';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -3 DAY), '%Y%m%d'), '-', LPAD(105, 4, '0')), (SELECT id FROM users WHERE email = 'warga28@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'disetujui', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -3 DAY), INTERVAL 28715 SECOND), NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 0 DAY), 'Siap diambil di perpustakaan desa.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Kios Pulsa: Peluang Usaha Desa' WHERE p.kode_peminjaman LIKE '%-0105';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -31 DAY), '%Y%m%d'), '-', LPAD(106, 4, '0')), (SELECT id FROM users WHERE email = 'warga04@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -31 DAY), INTERVAL 25292 SECOND), DATE_ADD(CURDATE(), INTERVAL -30 DAY), DATE_ADD(CURDATE(), INTERVAL -23 DAY), DATE_ADD(CURDATE(), INTERVAL -29 DAY), 'Menunggu verifikasi pengelola.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Surat untuk Maya' WHERE p.kode_peminjaman LIKE '%-0106';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -24 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0106';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -86 DAY), '%Y%m%d'), '-', LPAD(107, 4, '0')), (SELECT id FROM users WHERE email = 'warga08@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -86 DAY), INTERVAL 36414 SECOND), DATE_ADD(CURDATE(), INTERVAL -85 DAY), DATE_ADD(CURDATE(), INTERVAL -78 DAY), DATE_ADD(CURDATE(), INTERVAL -84 DAY), 'Dikembalikan tepat waktu.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Bahasa Daerah dan Budaya Kita' WHERE p.kode_peminjaman LIKE '%-0107';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -81 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0107';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -8 DAY), '%Y%m%d'), '-', LPAD(108, 4, '0')), (SELECT id FROM users WHERE email = 'warga10@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dibatalkan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -8 DAY), INTERVAL 54523 SECOND), NULL, NULL, DATE_ADD(CURDATE(), INTERVAL -5 DAY), 'Dikembalikan tepat waktu.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Budidaya Ayam Petelur' WHERE p.kode_peminjaman LIKE '%-0108';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -39 DAY), '%Y%m%d'), '-', LPAD(109, 4, '0')), (SELECT id FROM users WHERE email = 'warga45@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -39 DAY), INTERVAL 33236 SECOND), DATE_ADD(CURDATE(), INTERVAL -38 DAY), DATE_ADD(CURDATE(), INTERVAL -31 DAY), DATE_ADD(CURDATE(), INTERVAL -37 DAY), 'Sudah diserahkan kepada peminjam.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Dasar-Dasar Matematika' WHERE p.kode_peminjaman LIKE '%-0109';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -37 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0109';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -74 DAY), '%Y%m%d'), '-', LPAD(110, 4, '0')), (SELECT id FROM users WHERE email = 'warga06@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -74 DAY), INTERVAL 35427 SECOND), DATE_ADD(CURDATE(), INTERVAL -73 DAY), DATE_ADD(CURDATE(), INTERVAL -66 DAY), DATE_ADD(CURDATE(), INTERVAL -72 DAY), 'Sudah diserahkan kepada peminjam.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Rich Dad Poor Dad' WHERE p.kode_peminjaman LIKE '%-0110';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -71 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0110';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -2 DAY), '%Y%m%d'), '-', LPAD(111, 4, '0')), (SELECT id FROM users WHERE email = 'warga37@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), NULL, 'diajukan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -2 DAY), INTERVAL 43471 SECOND), NULL, NULL, NULL, NULL, NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Nilai Rumah Adat dalam Kehidupan Sehari-hari' WHERE p.kode_peminjaman LIKE '%-0111';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -17 DAY), '%Y%m%d'), '-', LPAD(112, 4, '0')), (SELECT id FROM users WHERE email = 'warga24@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'terlambat', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -17 DAY), INTERVAL 50728 SECOND), DATE_ADD(CURDATE(), INTERVAL -16 DAY), DATE_ADD(CURDATE(), INTERVAL -9 DAY), DATE_ADD(CURDATE(), INTERVAL -15 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Panduan Peternakan Ayam untuk UMKM' WHERE p.kode_peminjaman LIKE '%-0112';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -70 DAY), '%Y%m%d'), '-', LPAD(113, 4, '0')), (SELECT id FROM users WHERE email = 'warga21@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -70 DAY), INTERVAL 30167 SECOND), DATE_ADD(CURDATE(), INTERVAL -69 DAY), DATE_ADD(CURDATE(), INTERVAL -62 DAY), DATE_ADD(CURDATE(), INTERVAL -68 DAY), 'Sudah diserahkan kepada peminjam.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Senja di Kota Hujan' WHERE p.kode_peminjaman LIKE '%-0113';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -63 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0113';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -4 DAY), '%Y%m%d'), '-', LPAD(114, 4, '0')), (SELECT id FROM users WHERE email = 'warga15@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dipinjam', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -4 DAY), INTERVAL 56042 SECOND), DATE_ADD(CURDATE(), INTERVAL -3 DAY), DATE_ADD(CURDATE(), INTERVAL 4 DAY), DATE_ADD(CURDATE(), INTERVAL -2 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Usaha Ubi Kayu untuk Petani Desa' WHERE p.kode_peminjaman LIKE '%-0114';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -11 DAY), '%Y%m%d'), '-', LPAD(115, 4, '0')), (SELECT id FROM users WHERE email = 'warga39@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dibatalkan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -11 DAY), INTERVAL 34073 SECOND), NULL, NULL, DATE_ADD(CURDATE(), INTERVAL -8 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Nilai Kesenian Daerah dalam Kehidupan Sehari-hari' WHERE p.kode_peminjaman LIKE '%-0115';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -23 DAY), '%Y%m%d'), '-', LPAD(116, 4, '0')), (SELECT id FROM users WHERE email = 'warga40@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -23 DAY), INTERVAL 35363 SECOND), DATE_ADD(CURDATE(), INTERVAL -22 DAY), DATE_ADD(CURDATE(), INTERVAL -15 DAY), DATE_ADD(CURDATE(), INTERVAL -21 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Usaha Kopi untuk Petani Desa' WHERE p.kode_peminjaman LIKE '%-0116';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -21 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0116';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -49 DAY), '%Y%m%d'), '-', LPAD(117, 4, '0')), (SELECT id FROM users WHERE email = 'warga20@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola03@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -49 DAY), INTERVAL 28532 SECOND), DATE_ADD(CURDATE(), INTERVAL -48 DAY), DATE_ADD(CURDATE(), INTERVAL -41 DAY), DATE_ADD(CURDATE(), INTERVAL -47 DAY), 'Dikembalikan tepat waktu.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Mengenal Kesehatan Gigi' WHERE p.kode_peminjaman LIKE '%-0117';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -42 DAY), 'baik', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0117';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -3 DAY), '%Y%m%d'), '-', LPAD(118, 4, '0')), (SELECT id FROM users WHERE email = 'warga14@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dipinjam', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -3 DAY), INTERVAL 26784 SECOND), DATE_ADD(CURDATE(), INTERVAL -2 DAY), DATE_ADD(CURDATE(), INTERVAL 5 DAY), DATE_ADD(CURDATE(), INTERVAL -1 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Belajar Sejarah Indonesia' WHERE p.kode_peminjaman LIKE '%-0118';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -73 DAY), '%Y%m%d'), '-', LPAD(119, 4, '0')), (SELECT id FROM users WHERE email = 'warga37@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'dikembalikan', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -73 DAY), INTERVAL 38625 SECOND), DATE_ADD(CURDATE(), INTERVAL -72 DAY), DATE_ADD(CURDATE(), INTERVAL -65 DAY), DATE_ADD(CURDATE(), INTERVAL -71 DAY), '', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Dongeng Sinta dan Pantai Selatan' WHERE p.kode_peminjaman LIKE '%-0119';
INSERT INTO pengembalian (peminjaman_id, diterima_oleh, tanggal_kembali, kondisi_buku, hari_terlambat, denda, status_denda, catatan)
SELECT p.id, (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), DATE_ADD(CURDATE(), INTERVAL -68 DAY), 'rusak_ringan', 0, 0, 'tidak_ada', 'Dikembalikan tepat waktu, kondisi baik.' FROM peminjaman p WHERE p.kode_peminjaman LIKE '%-0119';
INSERT INTO peminjaman (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status, tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
SELECT CONCAT('PJM-', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL -9 DAY), '%Y%m%d'), '-', LPAD(120, 4, '0')), (SELECT id FROM users WHERE email = 'warga21@desabaca.id'), (SELECT id FROM perpustakaan LIMIT 1), (SELECT id FROM users WHERE email = 'pengelola02@desabaca.id'), 'terlambat', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL -9 DAY), INTERVAL 57564 SECOND), DATE_ADD(CURDATE(), INTERVAL -8 DAY), DATE_ADD(CURDATE(), INTERVAL -1 DAY), DATE_ADD(CURDATE(), INTERVAL -7 DAY), 'Menunggu verifikasi pengelola.', NULL;
INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1 FROM peminjaman p JOIN buku b ON b.judul = 'Bumi Manusia' WHERE p.kode_peminjaman LIKE '%-0120';

-- Hitung ulang stok tersedia: total dikurangi buku yang sedang dipinjam/terlambat
UPDATE stok_buku s SET s.jumlah_tersedia = s.jumlah_total - COALESCE((SELECT SUM(dp.jumlah) FROM detail_peminjaman dp JOIN peminjaman p ON p.id = dp.peminjaman_id WHERE dp.buku_id = s.buku_id AND p.status IN ('dipinjam', 'terlambat')), 0);


-- =====================================================================
-- VIEW BANTUAN
-- =====================================================================

-- Katalog buku beserta total ketersediaan fisik & status digital
CREATE OR REPLACE VIEW v_katalog_buku AS
SELECT
  b.id,
  b.judul,
  b.penulis,
  b.penerbit,
  b.tahun_terbit,
  b.isbn,
  b.tipe_akses,
  k.nama AS kategori,
  COALESCE(SUM(s.jumlah_tersedia), 0) AS total_tersedia,
  COALESCE(SUM(s.jumlah_total), 0)    AS total_koleksi,
  (bd.id IS NOT NULL AND bd.status = 'tersedia') AS tersedia_digital
FROM buku b
JOIN kategori k          ON k.id = b.kategori_id
LEFT JOIN stok_buku s    ON s.buku_id = b.id
LEFT JOIN buku_digital bd ON bd.buku_id = b.id
GROUP BY b.id, k.nama, bd.id, bd.status;

-- Riwayat peminjaman lengkap (untuk halaman riwayat warga & laporan pengelola)
CREATE OR REPLACE VIEW v_riwayat_peminjaman AS
SELECT
  p.id,
  p.kode_peminjaman,
  u.id           AS user_id,
  u.nama_lengkap AS peminjam,
  pp.nama        AS perpustakaan,
  b.judul,
  dp.jumlah,
  p.status,
  p.tanggal_pengajuan,
  p.tanggal_pinjam,
  p.tanggal_jatuh_tempo,
  pg.tanggal_kembali,
  pg.denda
FROM peminjaman p
JOIN users u              ON u.id = p.user_id
JOIN perpustakaan pp      ON pp.id = p.perpustakaan_id
JOIN detail_peminjaman dp ON dp.peminjaman_id = p.id
JOIN buku b               ON b.id = dp.buku_id
LEFT JOIN pengembalian pg ON pg.peminjaman_id = p.id;