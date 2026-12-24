# DesaBaca

Platform perpustakaan desa hybrid: katalog & baca buku digital secara online, plus pengajuan pinjam buku fisik yang tercatat sampai pengembalian.

![Beranda DesaBaca](docs/screen/DesaBaca%20-%20Beranda.png)

## Masalah

Perpustakaan desa yang dikelola manual sering memunculkan kendala:
- Warga sulit tahu koleksi buku yang tersedia tanpa datang langsung.
- Pencarian buku lambat karena belum ada katalog terpusat.
- Peminjaman buku fisik tidak tercatat rapi (status pengajuan, jatuh tempo, pengembalian).
- Buku digital belum punya kanal akses yang mudah dan terkontrol.
- Pengelola/admin sulit memantau stok, aktivitas peminjaman, dan data pengguna.

## Solusi

**DesaBaca** menyatukan layanan perpustakaan fisik dan digital dalam satu aplikasi web:

- **Katalog publik** — warga bisa jelajah, cari (judul/penulis/penerbit/kategori/ISBN), filter, dan lihat detail buku.
- **Akses buku digital** — buku dengan file digital bisa diakses/diunduh dari sistem.
- **Peminjaman fisik terstruktur** — alur jelas: diajukan → disetujui → dipinjam → dikembalikan (termasuk ditolak/dibatalkan/terlambat).
- **Dasbor pengelola** — kelola data buku, sampul & file digital, stok per perpustakaan, proses pengajuan, serah-terima, dan pengembalian (termasuk hitung keterlambatan/denda).
- **Dasbor admin** — kelola pengguna & peran, pantau koleksi/peminjaman, dan atur konfigurasi sistem (durasi pinjam, kuota, batas ambil, denda).
- **Akses berbasis peran** — `warga`, `pengelola`, `admin` dengan proteksi sesi & CSRF.

## Teknologi

- **Backend:** PHP native (tanpa framework), PDO (prepared statement), sesi login + CSRF
- **Basis data:** MySQL / MariaDB (InnoDB, `utf8mb4`)
- **Frontend:** HTML, CSS, JavaScript (vanilla)
- **UI:** Tailwind CSS v4 (browser CDN) + Google Fonts (Geist, Lora, JetBrains Mono)
- **Server lokal:** Laragon / Apache (PHP)

## Fitur Utama

| Peran | Fitur |
|---|---|
| Warga | Lihat katalog, cari & filter buku, lihat detail, akses e-book, ajukan pinjam, riwayat peminjaman |
| Pengelola | CRUD buku, unggah sampul & file digital, kelola stok, proses peminjaman & pengembalian, hitung denda keterlambatan |
| Admin | Kelola pengguna/perpustakaan/kategori/buku, pantau transaksi, pengaturan sistem |

## Struktur Folder

```text
<nama-proyek>/
  desabaca/
    assets/      # logo & aset statis
    db/          # skema basis data (database.sql)
    hooks/       # logika PHP (auth, katalog, peminjaman, dasbor, dll.)
    pages/       # halaman (public, auth, app, pengelola, admin)
    partials/    # komponen UI bersama (navbar, dll.)
    storages/    # file unggahan (sampul, e-book)
    styles/      # CSS
  docs/          # brief, kebutuhan, ERD, diagram, tangkapan layar
```

## Cara Menjalankan (Lokal)

1. Letakkan folder proyek di web root (contoh Laragon: `C:\laragon\www\<nama-proyek>`).
2. Buat basis data lalu impor skema:
   - Basis data: `desabaca`
   - File skema: `desabaca/db/database.sql`
3. Salin konfigurasi environment:
   ```bash
   cp desabaca/.env.example desabaca/.env
   ```
   Sesuaikan `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`.
4. Buka aplikasi melalui browser: `http://localhost/<nama-proyek>/desabaca/` (sesuaikan dengan konfigurasi web server).

> Akun contoh (pengembangan, lihat `.env.example`): `warga@desabaca.id`, `pengelola@desabaca.id`, `admin@desabaca.id` — kata sandi: `password`.

## Dokumentasi

- [Ringkasan](docs/00_BRIEF.md)
- [Gambaran Umum](docs/01_OVERVIEW.md)
- [Kebutuhan Fungsional](docs/02_FUNCTIONAL_REQUIREMENT.md)
- [ERD (gambar)](docs/ERD.png)
- [ERD (sumber)](docs/03_ERD.md)
- [Diagram Use Case](docs/USECASE_DIAGRAM.webp)
- [Diagram Aktivitas](docs/ACTIVITY_DIAGRAM.webp)

## Tampilan Halaman

| Halaman | Akses | Pratinjau |
|---|---|---|
| Beranda | Publik | ![Beranda](docs/screen/DesaBaca%20-%20Beranda.png) |
| Katalog | Publik | ![Katalog](docs/screen/DesaBaca%20-%20Katalog.png) |
| Katalog (pencarian/filter) | Publik | ![Katalog - pencarian/filter](docs/screen/DesaBaca%20-%20Katalog%20(1).png) |
| Login | Publik | ![Login](docs/screen/DesaBaca%20-%20Login.png) |
| Dasbor Pengelola | Pengelola | ![Dasbor Pengelola](docs/screen/DesaBaca%20-%20Dashboard%20Pengelola.png) |
| Dasbor Pengelola (peminjaman) | Pengelola | ![Dasbor Pengelola - peminjaman](docs/screen/DesaBaca%20-%20Dashboard%20Pengelola%20(1).png) |
| Dasbor Pengelola (pengembalian) | Pengelola | ![Dasbor Pengelola - pengembalian](docs/screen/DesaBaca%20-%20Dashboard%20Pengelola%20(2).png) |
| Dasbor Super Admin | Admin | ![Dasbor Super Admin](docs/screen/DesaBaca%20-%20Dashboard%20Super%20Admin.png) |

## Lisensi

Tentukan lisensi proyek ini sesuai kebutuhan (mis. MIT / proprietary).
