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
-- Data contoh: akun pengguna (SEED DEV)
-- Password semua akun: "password" (bcrypt). GANTI untuk produksi.
--   warga@desabaca.id      → warga
--   pengelola@desabaca.id  → pengelola
--   admin@desabaca.id      → admin
-- ---------------------------------------------------------------------
INSERT INTO users (perpustakaan_id, nama_lengkap, email, password, role, status) VALUES
  (NULL, 'Warga Contoh', 'warga@desabaca.id',
   '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', 'warga', 'aktif'),
  ((SELECT id FROM perpustakaan LIMIT 1), 'Pengelola Perpustakaan', 'pengelola@desabaca.id',
   '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', 'pengelola', 'aktif'),
  (NULL, 'Administrator DesaBaca', 'admin@desabaca.id',
   '$2y$10$hnJTxP25ijE3rRhXt33PieLvtRlchBf4ERN/zrr884jvhpyWjAa2W', 'admin', 'aktif');

-- ---------------------------------------------------------------------
-- Data contoh: buku (8 judul)
-- kategori diambil lewat slug agar tidak bergantung pada nilai id
-- ISBN dikosongkan (NULL) agar tidak salah data; isi sesuai buku fisik yang sebenarnya
-- ---------------------------------------------------------------------
INSERT INTO buku (kategori_id, judul, penulis, penerbit, tahun_terbit, isbn, bahasa, jumlah_halaman, deskripsi, tipe_akses) VALUES
  ((SELECT id FROM kategori WHERE slug = 'fiksi'),
   'Laskar Pelangi', 'Andrea Hirata', 'Bentang Pustaka', 2005, NULL, 'Indonesia', 529,
   'Novel tentang perjuangan sepuluh anak di Belitung untuk tetap bersekolah.', 'keduanya'),

  ((SELECT id FROM kategori WHERE slug = 'fiksi'),
   'Bumi Manusia', 'Pramoedya Ananta Toer', 'Hasta Mitra', 1980, NULL, 'Indonesia', 535,
   'Novel sejarah tentang Minke pada masa kolonial Hindia Belanda.', 'fisik'),

  ((SELECT id FROM kategori WHERE slug = 'fiksi'),
   'Negeri 5 Menara', 'Ahmad Fuadi', 'Gramedia Pustaka Utama', 2009, NULL, 'Indonesia', 423,
   'Kisah enam santri di pondok pesantren yang mengejar mimpi dengan semangat "man jadda wajada".', 'keduanya'),

  ((SELECT id FROM kategori WHERE slug = 'umum'),
   'Filosofi Teras', 'Henry Manampiring', 'Penerbit Buku Kompas', 2018, NULL, 'Indonesia', 346,
   'Pengantar filsafat Stoa untuk menghadapi masalah sehari-hari.', 'fisik'),

  ((SELECT id FROM kategori WHERE slug = 'ekonomi-umkm'),
   'Rich Dad Poor Dad', 'Robert T. Kiyosaki', 'Gramedia Pustaka Utama', 2000, NULL, 'Indonesia', 280,
   'Pengenalan literasi keuangan dan pola pikir tentang uang serta aset.', 'keduanya'),

  ((SELECT id FROM kategori WHERE slug = 'umum'),
   'Atomic Habits', 'James Clear', 'Gramedia Pustaka Utama', 2019, NULL, 'Indonesia', 352,
   'Cara membangun kebiasaan baik dan meninggalkan kebiasaan buruk lewat perubahan kecil.', 'digital'),

  ((SELECT id FROM kategori WHERE slug = 'anak-anak'),
   'Pangeran Kecil', 'Antoine de Saint-Exupéry', 'Gramedia Pustaka Utama', 2018, NULL, 'Indonesia', 120,
   'Dongeng klasik tentang seorang pangeran kecil yang berkelana antarplanet.', 'fisik'),

  ((SELECT id FROM kategori WHERE slug = 'pendidikan'),
   'Pendidikan Kaum Tertindas', 'Paulo Freire', 'LP3ES', 2008, NULL, 'Indonesia', 200,
   'Gagasan pendidikan yang membebaskan dan berpihak pada masyarakat.', 'digital');

-- ---------------------------------------------------------------------
-- Data contoh: buku digital (hanya untuk buku bertipe 'digital' / 'keduanya')
-- Semua baris memakai satu file contoh yang sama di storages/ebooks/;
-- ganti file_path dengan lokasi file sebenarnya saat manajemen file tersedia.
-- ---------------------------------------------------------------------
INSERT INTO buku_digital (buku_id, file_path, format_file, ukuran_file)
SELECT id, 'storages/ebooks/panduan_bernapas_untuk_pemula.pdf', 'pdf', 92 FROM buku WHERE judul = 'Laskar Pelangi';
INSERT INTO buku_digital (buku_id, file_path, format_file, ukuran_file)
SELECT id, 'storages/ebooks/panduan_bernapas_untuk_pemula.pdf', 'pdf', 92 FROM buku WHERE judul = 'Negeri 5 Menara';
INSERT INTO buku_digital (buku_id, file_path, format_file, ukuran_file)
SELECT id, 'storages/ebooks/panduan_bernapas_untuk_pemula.pdf', 'pdf', 92 FROM buku WHERE judul = 'Rich Dad Poor Dad';
INSERT INTO buku_digital (buku_id, file_path, format_file, ukuran_file)
SELECT id, 'storages/ebooks/panduan_bernapas_untuk_pemula.pdf', 'pdf', 92 FROM buku WHERE judul = 'Atomic Habits';
INSERT INTO buku_digital (buku_id, file_path, format_file, ukuran_file)
SELECT id, 'storages/ebooks/panduan_bernapas_untuk_pemula.pdf', 'pdf', 92 FROM buku WHERE judul = 'Pendidikan Kaum Tertindas';

-- ---------------------------------------------------------------------
-- Data contoh: stok buku fisik (hanya untuk buku bertipe 'fisik' / 'keduanya')
-- ---------------------------------------------------------------------
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 5, 5, 'A-01' FROM buku WHERE judul = 'Laskar Pelangi';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'A-02' FROM buku WHERE judul = 'Bumi Manusia';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 4, 4, 'A-03' FROM buku WHERE judul = 'Negeri 5 Menara';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 2, 2, 'B-01' FROM buku WHERE judul = 'Filosofi Teras';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 3, 3, 'C-01' FROM buku WHERE judul = 'Rich Dad Poor Dad';
INSERT INTO stok_buku (perpustakaan_id, buku_id, jumlah_total, jumlah_tersedia, lokasi_rak)
SELECT (SELECT id FROM perpustakaan LIMIT 1), id, 4, 4, 'D-01' FROM buku WHERE judul = 'Pangeran Kecil';

-- ---------------------------------------------------------------------
-- Data contoh: pengajuan peminjaman (untuk dashboard admin FR-30)
-- ---------------------------------------------------------------------
INSERT INTO peminjaman
  (kode_peminjaman, user_id, perpustakaan_id, diproses_oleh, status,
   tanggal_pengajuan, tanggal_pinjam, tanggal_jatuh_tempo, batas_ambil, catatan, alasan_penolakan)
VALUES
  ('PJM-20261210-0001',
   (SELECT id FROM users WHERE email = 'warga@desabaca.id'),
   (SELECT id FROM perpustakaan LIMIT 1), NULL, 'diajukan',
   '2026-12-10 09:15:00', NULL, NULL, '2026-12-14', 'Menunggu verifikasi pengelola.', NULL),
  ('PJM-20261209-0002',
   (SELECT id FROM users WHERE email = 'warga@desabaca.id'),
   (SELECT id FROM perpustakaan LIMIT 1),
   (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'disetujui',
   '2026-12-09 14:20:00', NULL, NULL, '2026-12-12', 'Siap diambil di perpustakaan desa.', NULL),
  ('PJM-20261205-0003',
   (SELECT id FROM users WHERE email = 'warga@desabaca.id'),
   (SELECT id FROM perpustakaan LIMIT 1),
   (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dipinjam',
   '2026-12-05 10:00:00', '2026-12-06', '2026-12-13', '2026-12-07', 'Sudah diserahkan kepada peminjam.', NULL),
  ('PJM-20261201-0004',
   (SELECT id FROM users WHERE email = 'warga@desabaca.id'),
   (SELECT id FROM perpustakaan LIMIT 1),
   (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'dikembalikan',
   '2026-12-01 08:30:00', '2026-12-01', '2026-12-08', '2026-12-02', 'Dikembalikan tepat waktu.', NULL),
  ('PJM-20261128-0005',
   (SELECT id FROM users WHERE email = 'warga@desabaca.id'),
   (SELECT id FROM perpustakaan LIMIT 1),
   (SELECT id FROM users WHERE email = 'pengelola@desabaca.id'), 'ditolak',
   '2026-11-28 16:45:00', NULL, NULL, NULL, NULL, 'Stok buku sedang tidak tersedia.');

INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1
FROM peminjaman p JOIN buku b ON b.judul = 'Laskar Pelangi'
WHERE p.kode_peminjaman = 'PJM-20261210-0001';

INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1
FROM peminjaman p JOIN buku b ON b.judul = 'Bumi Manusia'
WHERE p.kode_peminjaman = 'PJM-20261209-0002';

INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1
FROM peminjaman p JOIN buku b ON b.judul = 'Filosofi Teras'
WHERE p.kode_peminjaman = 'PJM-20261205-0003';

INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1
FROM peminjaman p JOIN buku b ON b.judul = 'Pangeran Kecil'
WHERE p.kode_peminjaman = 'PJM-20261201-0004';

INSERT INTO detail_peminjaman (peminjaman_id, buku_id, jumlah)
SELECT p.id, b.id, 1
FROM peminjaman p JOIN buku b ON b.judul = 'Rich Dad Poor Dad'
WHERE p.kode_peminjaman = 'PJM-20261128-0005';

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