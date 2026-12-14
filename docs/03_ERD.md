# ERD — DesaBaca

> **Nama File:** `03_ERD.md`  
> **Tujuan:** Mendokumentasikan Entity Relationship Diagram, relasi, constraint, dan alur status database DesaBaca.  
> **Sumber:** `VERSION_2/db/database.sql`  
> **Status:** SOURCE / REFERENCE  
> **Versi:** 1.0.0

---

## 1. Ringkasan

Database `desabaca` menyimpan data perpustakaan desa dengan konsep hybrid:

- **Buku fisik** — stok per perpustakaan, pengajuan peminjaman, serah-terima,
  pengembalian, dan denda.
- **Buku digital** — file PDF/EPUB/MOBI dan riwayat unduhan warga.
- **Katalog** — buku, kategori, dan relasi ke perpustakaan.
- **Pengguna** — warga, pengelola, admin.
- **Audit & konfigurasi** — log aktivitas dan pengaturan sistem.

DBMS: MySQL 8.x / MariaDB 10.5+, engine InnoDB, charset `utf8mb4`.

---

## 2. ERD

```mermaid
erDiagram
    perpustakaan |o--o{ users : "menaungi pengelola"
    perpustakaan ||--o{ stok_buku : "menyimpan stok"
    perpustakaan ||--o{ peminjaman : "lokasi transaksi"

    users |o--o{ buku : "created_by"
    users ||--o{ peminjaman : "mengajukan"
    users |o--o{ peminjaman : "memproses"
    users |o--o{ pengembalian : "menerima"
    users ||--o{ unduhan_buku : "mengunduh"
    users |o--o{ log_aktivitas : "aktivitas"

    kategori |o--o{ kategori : "sub-kategori"
    kategori ||--o{ buku : "mengelompokkan"

    buku ||--o| buku_digital : "file digital"
    buku ||--o{ stok_buku : "stok fisik"
    buku ||--o{ detail_peminjaman : "dipinjam"

    peminjaman ||--o{ detail_peminjaman : "berisi"
    peminjaman ||--o| pengembalian : "dikembalikan"

    buku_digital ||--o{ unduhan_buku : "riwayat unduh"

    perpustakaan {
        int id PK
        varchar nama
        text alamat
        varchar desa
        varchar kecamatan
        varchar kabupaten
        varchar no_telepon
        varchar email
        varchar jam_operasional
        text deskripsi
        enum status
        timestamp created_at
        timestamp updated_at
    }

    users {
        int id PK
        int perpustakaan_id FK
        varchar nama_lengkap
        varchar email UK
        varchar password
        char nik UK
        varchar no_telepon
        text alamat
        varchar foto_profil
        enum role
        enum status
        datetime last_login_at
        timestamp created_at
        timestamp updated_at
    }

    kategori {
        int id PK
        int parent_id FK
        varchar nama UK
        varchar slug UK
        text deskripsi
        timestamp created_at
        timestamp updated_at
    }

    buku {
        int id PK
        int kategori_id FK
        varchar judul
        varchar penulis
        varchar penerbit
        year tahun_terbit
        varchar isbn UK
        varchar bahasa
        smallint jumlah_halaman
        text deskripsi
        varchar cover
        enum tipe_akses
        int created_by FK
        timestamp created_at
        timestamp updated_at
    }

    buku_digital {
        int id PK
        int buku_id FK, UK
        varchar file_path
        enum format_file
        int ukuran_file
        int jumlah_unduhan
        enum status
        timestamp created_at
        timestamp updated_at
    }

    stok_buku {
        int id PK
        int perpustakaan_id FK
        int buku_id FK
        int jumlah_total
        int jumlah_tersedia
        varchar lokasi_rak
        enum kondisi
        timestamp updated_at
    }

    peminjaman {
        int id PK
        varchar kode_peminjaman UK
        int user_id FK
        int perpustakaan_id FK
        int diproses_oleh FK
        enum status
        datetime tanggal_pengajuan
        date tanggal_pinjam
        date tanggal_jatuh_tempo
        date batas_ambil
        text catatan
        varchar alasan_penolakan
        timestamp created_at
        timestamp updated_at
    }

    detail_peminjaman {
        int id PK
        int peminjaman_id FK
        int buku_id FK
        tinyint jumlah
    }

    pengembalian {
        int id PK
        int peminjaman_id FK, UK
        int diterima_oleh FK
        date tanggal_kembali
        enum kondisi_buku
        smallint hari_terlambat
        decimal denda
        enum status_denda
        text catatan
        timestamp created_at
    }

    unduhan_buku {
        int id PK
        int user_id FK
        int buku_digital_id FK
        varchar ip_address
        timestamp downloaded_at
    }

    log_aktivitas {
        bigint id PK
        int user_id FK
        varchar aktivitas
        text deskripsi
        varchar ip_address
        timestamp created_at
    }

    pengaturan_sistem {
        int id PK
        varchar kunci UK
        text nilai
        varchar keterangan
        timestamp updated_at
    }
```

Keterangan: `|o` = boleh kosong / nol, `||` = wajib satu, `o{` = nol atau banyak,
`o|` = nol atau satu. FK nullable digambarkan sebagai relasi opsional.

---

## 3. Entitas & Atribut

### 3.1 `perpustakaan`

Menyimpan data Balai/Perpustakaan Desa.

| Kolom | Tipe | Constraint |
|---|---|---|
| `id` | `INT UNSIGNED` | PK, auto increment |
| `nama` | `VARCHAR(150)` | NOT NULL |
| `alamat` | `TEXT` | NOT NULL |
| `desa` | `VARCHAR(100)` | NOT NULL |
| `kecamatan` | `VARCHAR(100)` | NULL |
| `kabupaten` | `VARCHAR(100)` | NULL |
| `no_telepon` | `VARCHAR(20)` | NULL |
| `email` | `VARCHAR(150)` | NULL |
| `jam_operasional` | `VARCHAR(255)` | NULL |
| `deskripsi` | `TEXT` | NULL |
| `status` | `ENUM('aktif','nonaktif')` | NOT NULL, default `aktif` |
| `created_at` / `updated_at` | `TIMESTAMP` | otomatis |

### 3.2 `users`

Akun warga, pengelola, dan admin.

| Kolom | Tipe | Constraint |
|---|---|---|
| `id` | `INT UNSIGNED` | PK, auto increment |
| `perpustakaan_id` | `INT UNSIGNED` | FK → `perpustakaan.id`, NULL untuk warga/admin, `ON DELETE SET NULL` |
| `nama_lengkap` | `VARCHAR(150)` | NOT NULL |
| `email` | `VARCHAR(150)` | NOT NULL, UNIQUE `uq_users_email` |
| `password` | `VARCHAR(255)` | NOT NULL, hash bcrypt/argon2 |
| `nik` | `CHAR(16)` | NULL, UNIQUE `uq_users_nik` |
| `no_telepon` | `VARCHAR(20)` | NULL |
| `alamat` | `TEXT` | NULL |
| `foto_profil` | `VARCHAR(255)` | NULL |
| `role` | `ENUM('warga','pengelola','admin')` | NOT NULL, default `warga` |
| `status` | `ENUM('aktif','nonaktif','diblokir')` | NOT NULL, default `aktif` |
| `last_login_at` | `DATETIME` | NULL |
| `created_at` / `updated_at` | `TIMESTAMP` | otomatis |

Index: `idx_users_role`, `idx_users_perpustakaan`.

### 3.3 `kategori`

Kategori buku, mendukung sub-kategori melalui `parent_id`.

| Kolom | Tipe | Constraint |
|---|---|---|
| `id` | `INT UNSIGNED` | PK, auto increment |
| `parent_id` | `INT UNSIGNED` | FK → `kategori.id`, NULL, `ON DELETE SET NULL` |
| `nama` | `VARCHAR(100)` | NOT NULL, UNIQUE `uq_kategori_nama` |
| `slug` | `VARCHAR(120)` | NOT NULL, UNIQUE `uq_kategori_slug` |
| `deskripsi` | `TEXT` | NULL |
| `created_at` / `updated_at` | `TIMESTAMP` | otomatis |

### 3.4 `buku`

Data induk katalog buku. `tipe_akses` menentukan jalur fisik, digital, atau keduanya.

| Kolom | Tipe | Constraint |
|---|---|---|
| `id` | `INT UNSIGNED` | PK, auto increment |
| `kategori_id` | `INT UNSIGNED` | NOT NULL, FK → `kategori.id`, `ON DELETE RESTRICT` |
| `judul` | `VARCHAR(255)` | NOT NULL |
| `penulis` | `VARCHAR(200)` | NOT NULL |
| `penerbit` | `VARCHAR(150)` | NULL |
| `tahun_terbit` | `YEAR` | NULL |
| `isbn` | `VARCHAR(20)` | NULL, UNIQUE `uq_buku_isbn` |
| `bahasa` | `VARCHAR(50)` | NOT NULL, default `Indonesia` |
| `jumlah_halaman` | `SMALLINT UNSIGNED` | NULL |
| `deskripsi` | `TEXT` | NULL |
| `cover` | `VARCHAR(255)` | NULL |
| `tipe_akses` | `ENUM('fisik','digital','keduanya')` | NOT NULL, default `fisik` |
| `created_by` | `INT UNSIGNED` | FK → `users.id`, NULL, `ON DELETE SET NULL` |
| `created_at` / `updated_at` | `TIMESTAMP` | otomatis |

Index: `idx_buku_kategori`, `idx_buku_judul`, `idx_buku_penulis`,
`ft_buku_pencarian` FULLTEXT (`judul`, `penulis`, `penerbit`).

### 3.5 `buku_digital`

File digital untuk satu buku. Relasi maksimal satu file per buku.

| Kolom | Tipe | Constraint |
|---|---|---|
| `id` | `INT UNSIGNED` | PK, auto increment |
| `buku_id` | `INT UNSIGNED` | NOT NULL, UNIQUE `uq_buku_digital_buku`, FK → `buku.id`, `ON DELETE CASCADE` |
| `file_path` | `VARCHAR(255)` | NOT NULL |
| `format_file` | `ENUM('pdf','epub','mobi')` | NOT NULL, default `pdf` |
| `ukuran_file` | `INT UNSIGNED` | NULL, satuan KB |
| `jumlah_unduhan` | `INT UNSIGNED` | NOT NULL, default 0 |
| `status` | `ENUM('tersedia','tidak_tersedia')` | NOT NULL, default `tersedia` |
| `created_at` / `updated_at` | `TIMESTAMP` | otomatis |

### 3.6 `stok_buku`

Stok fisik buku per perpustakaan. Tabel pivot M:N `buku` ↔ `perpustakaan`.

| Kolom | Tipe | Constraint |
|---|---|---|
| `id` | `INT UNSIGNED` | PK, auto increment |
| `perpustakaan_id` | `INT UNSIGNED` | NOT NULL, FK → `perpustakaan.id`, `ON DELETE CASCADE` |
| `buku_id` | `INT UNSIGNED` | NOT NULL, FK → `buku.id`, `ON DELETE CASCADE` |
| `jumlah_total` | `INT UNSIGNED` | NOT NULL, default 0 |
| `jumlah_tersedia` | `INT UNSIGNED` | NOT NULL, default 0 |
| `lokasi_rak` | `VARCHAR(50)` | NULL |
| `kondisi` | `ENUM('baik','rusak_ringan','rusak_berat')` | NOT NULL, default `baik` |
| `updated_at` | `TIMESTAMP` | otomatis |

Constraint:
- UNIQUE `uq_stok_perpus_buku` (`perpustakaan_id`, `buku_id`)
- CHECK `chk_stok_valid`: `jumlah_tersedia <= jumlah_total`
- Index `idx_stok_buku` (`buku_id`)

### 3.7 `peminjaman`

Header transaksi peminjaman buku fisik.

| Kolom | Tipe | Constraint |
|---|---|---|
| `id` | `INT UNSIGNED` | PK, auto increment |
| `kode_peminjaman` | `VARCHAR(30)` | NOT NULL, UNIQUE `uq_peminjaman_kode` |
| `user_id` | `INT UNSIGNED` | NOT NULL, FK → `users.id`, `ON DELETE RESTRICT` (warga peminjam) |
| `perpustakaan_id` | `INT UNSIGNED` | NOT NULL, FK → `perpustakaan.id`, `ON DELETE RESTRICT` |
| `diproses_oleh` | `INT UNSIGNED` | FK → `users.id`, NULL, `ON DELETE SET NULL` (pengelola) |
| `status` | `ENUM(...)` | NOT NULL, default `diajukan` |
| `tanggal_pengajuan` | `DATETIME` | NOT NULL, default `CURRENT_TIMESTAMP` |
| `tanggal_pinjam` | `DATE` | NULL |
| `tanggal_jatuh_tempo` | `DATE` | NULL |
| `batas_ambil` | `DATE` | NULL |
| `catatan` | `TEXT` | NULL |
| `alasan_penolakan` | `VARCHAR(255)` | NULL |
| `created_at` / `updated_at` | `TIMESTAMP` | otomatis |

Nilai `status`: `diajukan`, `disetujui`, `dipinjam`, `dikembalikan`,
`ditolak`, `dibatalkan`, `terlambat`.

Index: `idx_peminjaman_user`, `idx_peminjaman_perpus`,
`idx_peminjaman_status`, `idx_peminjaman_jatuh_tempo`.

### 3.8 `detail_peminjaman`

Buku-buku dalam satu transaksi. Tabel pivot M:N `peminjaman` ↔ `buku`.

| Kolom | Tipe | Constraint |
|---|---|---|
| `id` | `INT UNSIGNED` | PK, auto increment |
| `peminjaman_id` | `INT UNSIGNED` | NOT NULL, FK → `peminjaman.id`, `ON DELETE CASCADE` |
| `buku_id` | `INT UNSIGNED` | NOT NULL, FK → `buku.id`, `ON DELETE RESTRICT` |
| `jumlah` | `TINYINT UNSIGNED` | NOT NULL, default 1 |

Constraint: UNIQUE `uq_detail_peminjaman_buku` (`peminjaman_id`, `buku_id`).
Index: `idx_detail_buku`.

### 3.9 `pengembalian`

Pencatatan pengembalian buku. Maksimal satu pengembalian per peminjaman.

| Kolom | Tipe | Constraint |
|---|---|---|
| `id` | `INT UNSIGNED` | PK, auto increment |
| `peminjaman_id` | `INT UNSIGNED` | NOT NULL, UNIQUE `uq_pengembalian_peminjaman`, FK → `peminjaman.id`, `ON DELETE CASCADE` |
| `diterima_oleh` | `INT UNSIGNED` | FK → `users.id`, NULL, `ON DELETE SET NULL` |
| `tanggal_kembali` | `DATE` | NOT NULL |
| `kondisi_buku` | `ENUM('baik','rusak_ringan','rusak_berat','hilang')` | NOT NULL, default `baik` |
| `hari_terlambat` | `SMALLINT UNSIGNED` | NOT NULL, default 0 |
| `denda` | `DECIMAL(10,2)` | NOT NULL, default 0.00 |
| `status_denda` | `ENUM('tidak_ada','belum_dibayar','lunas')` | NOT NULL, default `tidak_ada` |
| `catatan` | `TEXT` | NULL |
| `created_at` | `TIMESTAMP` | otomatis |

Index: `idx_pengembalian_tanggal`.

### 3.10 `unduhan_buku`

Riwayat unduhan buku digital oleh warga.

| Kolom | Tipe | Constraint |
|---|---|---|
| `id` | `INT UNSIGNED` | PK, auto increment |
| `user_id` | `INT UNSIGNED` | NOT NULL, FK → `users.id`, `ON DELETE CASCADE` |
| `buku_digital_id` | `INT UNSIGNED` | NOT NULL, FK → `buku_digital.id`, `ON DELETE CASCADE` |
| `ip_address` | `VARCHAR(45)` | NULL |
| `downloaded_at` | `TIMESTAMP` | NOT NULL, default `CURRENT_TIMESTAMP` |

Index: `idx_unduhan_user`, `idx_unduhan_buku_digital`.

### 3.11 `log_aktivitas`

Jejak audit aktivitas pengguna.

| Kolom | Tipe | Constraint |
|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, auto increment |
| `user_id` | `INT UNSIGNED` | FK → `users.id`, NULL, `ON DELETE SET NULL` |
| `aktivitas` | `VARCHAR(100)` | NOT NULL |
| `deskripsi` | `TEXT` | NULL |
| `ip_address` | `VARCHAR(45)` | NULL |
| `created_at` | `TIMESTAMP` | NOT NULL, default `CURRENT_TIMESTAMP` |

Index: `idx_log_user`, `idx_log_created`.

### 3.12 `pengaturan_sistem`

Konfigurasi sistem key-value. Tabel mandiri tanpa foreign key.

| Kolom | Tipe | Constraint |
|---|---|---|
| `id` | `INT UNSIGNED` | PK, auto increment |
| `kunci` | `VARCHAR(100)` | NOT NULL, UNIQUE `uq_pengaturan_kunci` |
| `nilai` | `TEXT` | NULL |
| `keterangan` | `VARCHAR(255)` | NULL |
| `updated_at` | `TIMESTAMP` | otomatis |

---

## 4. Matriks Relasi

| Parent | Child | Foreign Key | Kardinalitas | On Delete |
|---|---|---|---|---|
| `perpustakaan` | `users` | `users.perpustakaan_id` | 1 → 0..N | `SET NULL` |
| `perpustakaan` | `stok_buku` | `stok_buku.perpustakaan_id` | 1 → 0..N | `CASCADE` |
| `perpustakaan` | `peminjaman` | `peminjaman.perpustakaan_id` | 1 → 0..N | `RESTRICT` |
| `users` | `buku` | `buku.created_by` | 1 → 0..N | `SET NULL` |
| `users` | `peminjaman` | `peminjaman.user_id` | 1 → 0..N | `RESTRICT` |
| `users` | `peminjaman` | `peminjaman.diproses_oleh` | 1 → 0..N | `SET NULL` |
| `users` | `pengembalian` | `pengembalian.diterima_oleh` | 1 → 0..N | `SET NULL` |
| `users` | `unduhan_buku` | `unduhan_buku.user_id` | 1 → 0..N | `CASCADE` |
| `users` | `log_aktivitas` | `log_aktivitas.user_id` | 1 → 0..N | `SET NULL` |
| `kategori` | `kategori` | `kategori.parent_id` | 1 → 0..N (self) | `SET NULL` |
| `kategori` | `buku` | `buku.kategori_id` | 1 → 0..N | `RESTRICT` |
| `buku` | `buku_digital` | `buku_digital.buku_id` | 1 → 0..1 | `CASCADE` |
| `buku` | `stok_buku` | `stok_buku.buku_id` | 1 → 0..N | `CASCADE` |
| `buku` | `detail_peminjaman` | `detail_peminjaman.buku_id` | 1 → 0..N | `RESTRICT` |
| `peminjaman` | `detail_peminjaman` | `detail_peminjaman.peminjaman_id` | 1 → 0..N | `CASCADE` |
| `peminjaman` | `pengembalian` | `pengembalian.peminjaman_id` | 1 → 0..1 | `CASCADE` |
| `buku_digital` | `unduhan_buku` | `unduhan_buku.buku_digital_id` | 1 → 0..N | `CASCADE` |

Relasi M:N:

- `buku` ↔ `perpustakaan` melalui `stok_buku`.
- `buku` ↔ `peminjaman` melalui `detail_peminjaman`.

---

## 5. Alur Status

### 5.1 Peminjaman

```text
diajukan
  ├── disetujui
  │     ├── dipinjam
  │     │     ├── dikembalikan
  │     │     └── terlambat
  │     └── dibatalkan
  └── ditolak
```

Makna:

| Status | Arti |
|---|---|
| `diajukan` | Warga mengajukan, menunggu verifikasi pengelola |
| `disetujui` | Disetujui, menunggu pengambilan di Balai Desa |
| `dipinjam` | Buku sudah diserahkan |
| `dikembalikan` | Buku sudah dikembalikan dan dicatat |
| `ditolak` | Pengajuan ditolak, alasan di `alasan_penolakan` |
| `dibatalkan` | Pengajuan dibatalkan |
| `terlambat` | Melewati `tanggal_jatuh_tempo` |

### 5.2 Pengguna

```text
aktif → nonaktif
aktif → diblokir
nonaktif / diblokir → aktif
```

Login hanya diizinkan untuk `status = 'aktif'`.

### 5.3 Stok dan akses buku

- `buku.tipe_akses`: `fisik`, `digital`, `keduanya`.
- `buku_digital.status`: `tersedia`, `tidak_tersedia`.
- `stok_buku.kondisi`: `baik`, `rusak_ringan`, `rusak_berat`.
- `stok_buku.jumlah_tersedia` tidak boleh melebihi `jumlah_total`.

### 5.4 Denda

- `pengembalian.status_denda`: `tidak_ada`, `belum_dibayar`, `lunas`.
- `denda` dihitung di aplikasi; database hanya menyimpan hasil akhir.

---

## 6. View Bantuan

### 6.1 `v_katalog_buku`

Katalog buku + total stok fisik + status digital.

Kolom: `id`, `judul`, `penulis`, `penerbit`, `tahun_terbit`, `isbn`,
`tipe_akses`, `kategori`, `total_tersedia`, `total_koleksi`,
`tersedia_digital`.

Catatan: `total_tersedia` dan `total_koleksi` adalah agregat dari
`stok_buku`; `tersedia_digital` bernilai benar jika `buku_digital`
ada dan berstatus `tersedia`.

### 6.2 `v_riwayat_peminjaman`

Riwayat peminjaman lengkap untuk warga dan laporan pengelola.

Kolom: `id`, `kode_peminjaman`, `user_id`, `peminjam`, `perpustakaan`,
`judul`, `jumlah`, `status`, `tanggal_pengajuan`, `tanggal_pinjam`,
`tanggal_jatuh_tempo`, `tanggal_kembali`, `denda`.

Catatan: view ini melakukan `JOIN` ke `detail_peminjaman`; satu transaksi
dengan beberapa buku akan menghasilkan beberapa baris.

---

## 7. Data Seed

`database.sql` bersifat **destruktif**: seluruh tabel di-`DROP` lalu dibuat ulang.

| Data | Jumlah / Nilai |
|---|---|
| Perpustakaan | 1 — Perpustakaan Desa Sukamaju |
| Pengguna | 3 — warga, pengelola, admin |
| Kategori | 8 |
| Buku | 8 |
| Buku digital | 5 |
| Stok buku | 6 |
| Peminjaman | 5, dengan status berbeda |
| Pengaturan sistem | 6 key |

Akun dev:

```text
warga@desabaca.id      / password
pengelola@desabaca.id  / password
admin@desabaca.id      / password
```

Password seed adalah hash bcrypt dari `password`. **Ganti untuk produksi.**

Pengaturan awal:

| Kunci | Nilai |
|---|---|
| `nama_aplikasi` | `DesaBaca` |
| `durasi_pinjam_hari` | `7` |
| `maks_buku_per_pinjam` | `3` |
| `maks_pinjaman_aktif` | `3` |
| `batas_ambil_hari` | `2` |
| `denda_per_hari` | `500` |

---

## 8. Catatan Implementasi

- `users.perpustakaan_id` hanya diisi untuk pengelola; warga dan admin `NULL`.
- `users.nik` dan `buku.isbn` unique tetapi nullable; MySQL/MariaDB
  mengizinkan banyak `NULL`.
- `buku_digital` unik per `buku_id`, sehingga satu buku hanya punya satu file.
- `pengembalian` unik per `peminjaman_id`, sehingga satu transaksi hanya
  bisa dikembalikan sekali.
- `detail_peminjaman` unik per (`peminjaman_id`, `buku_id`); buku yang sama
  tidak boleh muncul dua kali dalam satu transaksi.
- `stok_buku` unik per (`perpustakaan_id`, `buku_id`); satu buku hanya punya
  satu baris stok di satu perpustakaan.
- `peminjaman` menyimpan `diproses_oleh` terpisah dari `user_id` agar
  peminjam dan pengelola yang memproses dapat dibedakan.
- Belum ada tabel favorit/wishlist, reservasi stok, atau antrean digital.
  Jika fitur tersebut ditambahkan, buat plan dan migrasi terpisah.
- `v_katalog_buku` dan `v_riwayat_peminjaman` adalah view, bukan tabel;
  jangan menambahkan foreign key ke view.

---

## 9. Aturan Perubahan Skema

1. `VERSION_2/db/database.sql` adalah source of truth skema saat ini.
2. Setiap perubahan tabel, kolom, relasi, enum, index, atau view wajib
   memperbarui dokumen ini.
3. Jangan mengubah `database.sql` tanpa plan yang disetujui.
4. Pertahankan `FOREIGN_KEY_CHECKS`, `utf8mb4`, InnoDB, dan urutan
   `DROP TABLE` (child → parent).
5. Jangan menghapus constraint `chk_stok_valid` atau unique key yang
   mencegah data ganda.
