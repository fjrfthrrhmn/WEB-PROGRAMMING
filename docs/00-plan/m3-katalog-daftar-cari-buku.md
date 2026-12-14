# Implementation Plan

**Task:** Implement Katalog Buku — FR-03 (Melihat Daftar Buku) dan FR-04 (Mencari Buku)
**Status:** DONE
**Created:** 2026-12-14
**Updated:** 2026-12-14

## 1. Discovery

- [x] `AGENTS.md` dan dokumentasi relevan dibaca.
- [x] Arsitektur dan konvensi proyek diperiksa.
- [x] Codebase dan reusable patterns diperiksa.
- [x] API / data contracts diperiksa jika relevan.

**Findings:**
- Relevant files: `VERSION_2/pages/public/katalog.php` (statis, 10 kartu buku), `VERSION_2/pages/public/beranda.php`, `VERSION_2/pages/public/detail.php`, `VERSION_2/hooks/auth.php`, `VERSION_2/hooks/connect.php`, `VERSION_2/hooks/admin.php`, `VERSION_2/db/database.sql`, `docs/03_ERD.md`, `docs/02_FUNCTIONAL_REQUIREMENT.md`.
- Current behavior: `katalog.php` hanya HTML + Tailwind, tidak memuat `connect.php`; daftar buku, kategori, dan rating masih dummy. Input cari, filter kategori, dan sort belum terhubung ke database. Tombol "Lihat Sekarang" mengarah ke anchor `#detail-buku-*`.
- Dependencies: `hooks/auth.php` sudah menyediakan `$pdo` dan `e()`; view `v_katalog_buku` sudah menyediakan agregat stok dan status digital; `buku` menyediakan `deskripsi` dan `cover`.
- Limitations: `v_katalog_buku` tidak memuat `deskripsi`/`cover`; `buku.cover` NULL di seed; tidak ada pagination; `styles/catalog.css` direferensikan tetapi tidak ada; banyak tautan `.html` di halaman.

## 2. Task Understanding

- **Problem:** Warga belum bisa melihat daftar buku nyata dari database maupun mencari buku berdasarkan judul/informasi buku (FR-03, FR-04).
- **Expected Outcome:** Halaman katalog publik menampilkan buku dari tabel `buku` beserta kategori, stok fisik, dan status digital; pencarian `q` mencocokkan judul/penulis/penerbit/kategori/ISBN; filter kategori dan urutan judul berfungsi.
- **Behavior Changes:** Kartu buku dirender dari hasil query; form cari mengirim GET; hasil kosong menampilkan empty state; tombol detail mengarah ke `detail.php?id=<id>`.
- **Out of Scope:** FR-05 detail buku DB-backed, FR-06 baca digital, FR-07 unduh, FR-08/09 peminjaman, pagination, rating, redesign UI, perubahan skema database, dependency baru.

## 3. Technical Approach

- **Selected Approach:** PHP native + PDO prepared statements. Reuse `hooks/auth.php` untuk `$pdo` dan `e()`. Query memakai view `v_katalog_buku` yang di-join ke `buku` untuk `deskripsi` dan `cover`.
- **Architecture:** Helper data baru `hooks/katalog.php` mengikuti pola `hooks/admin.php` (function menerima `PDO`, mengembalikan array siap-render). `pages/public/katalog.php` hanya membaca `$_GET`, memanggil helper, lalu merender HTML.
- **Data Flow:** GET `q`, `kategori`, `urut` → normalisasi/whitelist → query `v_katalog_buku JOIN buku` → array baris → loop kartu HTML. Filter kategori diisi dari tabel `kategori`.
- **Database / API:** Tidak ada perubahan skema. View `v_katalog_buku` sudah ada di `database.sql`. Sort memakai whitelist `judul_asc`/`judul_desc`; input lain jatuh ke `judul_asc`.
- **UI / State:** Form GET berisi input cari, select kategori, select urutan, dan tombol submit. Select kategori/urutan memakai atribut `selected`. Kartu menampilkan sampul `cover` atau placeholder, badge tipe akses, stok, dan status digital. Empty state saat hasil kosong.
- **Security:** Semua input user lewat prepared statement; arah `ORDER BY` hanya dari whitelist; semua output dinamis lewat `e()`; tidak ada SQL yang disusun dari input mentah.

## 4. Scope & Constraints

**In Scope:**
- Helper `katalog_buku()` dan `katalog_kategori()`.
- Konversi `katalog.php` dari kartu statis ke render database.
- Pencarian `q`, filter kategori, urut judul A-Z/Z-A.
- Sampul `cover` + fallback placeholder.
- Tautan `detail.php?id=<id>`.
- Perbaikan tautan `.html` → `.php` dan referensi `styles/catalog.css` yang tidak ada, hanya di `katalog.php`.
- Update status FR-03/FR-04 dan known gaps di `AGENTS.md`.

**Out of Scope:**
- Detail buku, baca/unduh digital, peminjaman, pagination, rating, sorting lain.
- Perubahan `database.sql`, `docs/03_ERD.md`, atau halaman publik lain.
- Refactor `hooks/auth.php`, `hooks/connect.php`, atau dashboard.

**Constraints:**
- Perubahan minimal; ikuti pola `hooks/admin.php`.
- Tanpa dependency baru; Tailwind CDN dan `re-icon` yang sudah ada.
- Mobile-first; jangan merusak layout responsif.
- Bahasa UI dan komentar Bahasa Indonesia.

## 5. Implementation Phases

### Phase 1 — Helper Data Katalog

**Objective:** Function query katalog tersedia dan bisa dipanggil halaman.

**Files:**
- CREATE: `VERSION_2/hooks/katalog.php`

**Tasks:**
- [x] Buat `katalog_buku(PDO $pdo, string $q = '', string $kategori = '', string $urut = 'judul_asc'): array`.
- [x] Query `v_katalog_buku v JOIN buku b ON b.id = v.id`; pilih kolom view + `b.deskripsi`, `b.cover`.
- [x] Terapkan `WHERE` dinamis: `q` dengan lima placeholder LIKE terpisah (`judul`, `penulis`, `penerbit`, `kategori`, `isbn`); `kategori` dengan `v.kategori = :kategori`.
- [x] Terapkan `ORDER BY v.judul ASC|DESC` hanya dari whitelist `judul_asc`/`judul_desc`.
- [x] Buat `katalog_kategori(PDO $pdo): array` — `SELECT nama FROM kategori ORDER BY nama ASC`.
- [x] Komentar function dan FR mengikuti gaya `hooks/admin.php`.

**Dependencies:** View `v_katalog_buku` dan data seed sudah ada.

**Validation:**
- [x] `php -l VERSION_2/hooks/katalog.php`.
- [x] Smoke test query via CLI: tanpa filter, `q=Laskar`, `kategori=Fiksi`, `urut=judul_desc`.
- [x] Query dengan tanda kutip (`'`) tidak error.

**Completion Criteria:** Helper mengembalikan baris katalog terfilter dan daftar kategori tanpa error.

### Phase 2 — Halaman Katalog

**Objective:** `katalog.php` menampilkan dan mencari buku dari database.

**Files:**
- MODIFY: `VERSION_2/pages/public/katalog.php`

**Tasks:**
- [x] Tambah `declare(strict_types=1);`, `require_once` `hooks/auth.php` dan `hooks/katalog.php` di awal file.
- [x] Baca `q`, `kategori`, `urut` dari `$_GET` dengan default aman.
- [x] Panggil `katalog_buku()` dan `katalog_kategori()`.
- [x] Bungkus input cari + select + submit dalam `<form method="get" action="katalog.php">`; isi `value`/`selected` dari state; tambah tombol "Cari".
- [x] Isi opsi kategori dari tabel; hapus opsi hardcoded.
- [x] Ganti opsi sort menjadi `judul_asc` (Judul A-Z) dan `judul_desc` (Judul Z-A); hapus opsi rating.
- [x] Ganti 10 `<article>` statis dengan loop `foreach ($buku_rows as $buku)`; tampilkan `judul`, `penulis`, `penerbit`, `tahun_terbit`, `deskripsi`, `kategori`.
- [x] Badge tipe akses (`fisik`/`digital`/`keduanya`), stok `total_tersedia / total_koleksi`, dan indikator digital (`tersedia_digital`).
- [x] Sampul: `<img>` dari `b.cover` bila terisi, jika tidak placeholder (blok warna + inisial judul/ikon buku).
- [x] Tautan "Lihat Sekarang" → `detail.php?id=<?= (int) $buku['id'] ?>`.
- [x] Tambah empty state saat `$buku_rows` kosong.
- [x] Semua output dinamis lewat `e()`; ID numerik lewat cast `(int)`.
- [x] Perbaiki tautan `.html` yang file `.php`-nya ada di halaman ini; hapus `<link rel="stylesheet" href="../../styles/catalog.css" />`.

**Dependencies:** Phase 1.

**Validation:**
- [x] `php -l VERSION_2/pages/public/katalog.php`.
- [x] `http://localhost:8000/pages/public/katalog.php` menampilkan 8 buku seed.
- [x] `?q=laskar` menampilkan Laskar Pelangi.
- [x] `?kategori=Fiksi` hanya menampilkan kategori Fiksi.
- [x] `?urut=judul_desc` mengurutkan judul Z-A.
- [x] `?q=tidakada` menampilkan empty state.
- [x] `?q=<script>alert(1)</script>` tidak mengeksekusi script.
- [x] Filter kategori/urutan tetap membawa nilai `q`.
- [x] Tampilan mobile dan desktop tidak rusak.

**Completion Criteria:** Daftar, pencarian, filter kategori, dan urutan berjalan dari database; tidak ada error PHP/PDO.

### Phase 3 — Dokumentasi

**Objective:** Status proyek dan known gaps sesuai implementasi.

**Files:**
- MODIFY: `AGENTS.md`

**Tasks:**
- [x] Pindahkan FR-03/FR-04 ke bagian "Sudah terimplementasi".
- [x] Perbarui catatan "halaman publik masih statis" agar hanya berlaku untuk beranda/detail.
- [x] Tambah `hooks/katalog.php` ke struktur direktori.
- [x] Hapus known gap `styles/catalog.css` bila referensinya sudah dihapus dari `katalog.php`.

**Dependencies:** Phase 2.

**Validation:**
- [x] Isi `AGENTS.md` cocok dengan kondisi kode.
- [x] Tidak ada klaim FR-05/FR-06/FR-07 selesai.

**Completion Criteria:** Dokumentasi tidak lagi menyebut katalog sebagai dummy/statis.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `VERSION_2/hooks/katalog.php` | CREATE | Helper query daftar buku + kategori | 1 |
| `VERSION_2/pages/public/katalog.php` | MODIFY | Halaman katalog DB-backed + form cari/filter/urut | 2 |
| `AGENTS.md` | MODIFY | Status FR dan known gaps | 3 |

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| `v_katalog_buku` belum terpasang di DB lokal | Halaman error | View sudah ada di `database.sql`; validasi query sebelum render |
| Named placeholder PDO dipakai berulang | Error native prepared statement | Gunakan lima placeholder LIKE terpisah (`:q1`–`:q5`) |
| `ORDER BY` dari input user | SQL injection | Whitelist `judul_asc`/`judul_desc`, selain itu default |
| `q` mengandung `%`/`_` | Pencarian terlalu luas | Perilaku LIKE diterima; catat sebagai batasan, escape bila diperlukan |
| `cover` berisi path asing | Gambar rusak / path tidak valid | Escape output; fallback placeholder bila kosong/gagal |
| Katalog besar | Query LIKE lambat | FULLTEXT `ft_buku_pencarian` sudah tersedia; optimasi saat data bertambah |
| Session start di halaman publik | Overhead kecil | Diterima; reuse `auth.php` untuk `$pdo` dan `e()` |
| Output dinamis tanpa `e()` | XSS | Wajib `e()` untuk semua teks/atribut dari DB dan `$_GET` |

**Required Checks:**
- [x] Typecheck (`php -l` pada file yang diubah)
- [x] Runtime / UI behavior (8 URL uji di Phase 2)
- [x] Security / authorization (XSS probe, kutip pada `q`, sort whitelist)
- [x] Tidak ada perubahan `.env` atau kredensial

## 8. Definition of Done

- [x] Semua phase plan selesai dan scope tidak melebar.
- [x] `php -l` bersih untuk file yang diubah.
- [x] Katalog menampilkan data database, bukan dummy.
- [x] Pencarian, filter kategori, dan urutan berfungsi.
- [x] Tidak ada tautan `.html` mati atau referensi `styles/catalog.css` di halaman katalog.
- [x] Semua output dinamis memakai `e()`.
- [x] `AGENTS.md` diperbarui.
- [x] Tidak ada perubahan skema/dependency.
- [x] Commit memakai conventional commit.

## 9. Execution Log

| Phase | Status | Actual Changes | Validation |
|---|---|---|---|
| 1 | DONE | `hooks/katalog.php`: `katalog_buku()` (JOIN view + buku, 5 placeholder LIKE, filter kategori, whitelist ORDER BY), `katalog_kategori()`, `katalog_urut_valid()`. | `php -l` bersih; smoke test 8/1/3/1/0 baris; kutip `'` & `" OR 1=1 --` aman. |
| 2 | DONE | `pages/public/katalog.php`: render DB, form GET (q/kategori/urut), badge kategori+tipe akses, stok, indikator digital, cover+placeholder, empty state, `detail.php?id=`. `declare(strict_types=1)`, tautan nav `.php`, `catalog.css` dihapus. | `php -l` bersih; 200 pada semua URL uji; desc/asc benar; `q`/`kategori`/`urut` terpilih ulang; XSS ter-escape; `urut=DROP TABLE` jatuh ke default. |
| 3 | DONE | `AGENTS.md`: FR-03/FR-04 pindah ke terimplementasi, FR-05–09 tetap belum, `hooks/katalog.php` di struktur, alur request & known gaps diperbarui. | Isi cocok dengan kode; tidak ada klaim FR-05/06/07 selesai. |

**Deviations:**
- `styles/catalog.css` memang tidak ada; bukan membuat file baru, referensinya dihapus dan kelas yang dipakai berasal dari Tailwind + `global.css` (sesuai constraint minimal).
- Warna badge kategori dihitung dari `crc32(nama)` (HSL stabil) alih-alih peta warna hardcoded — lebih sedikit kode dan tetap konsisten.
- Badge/harga rating dummy dihapus karena rating tidak ada di skema (out of scope).
- Tautan footer legal (`privacy-policy.html`, dll.) tetap `.html` karena file `.php` tujuannya belum ada; dicatat di known gaps.

## 10. Final Report

- **Summary:** FR-03/FR-04 selesai. Katalog publik kini membaca buku dari
  database dengan pencarian (judul/penulis/penerbit/kategori/ISBN), filter
  kategori, dan urutan judul A-Z/Z-A. Kartu menampilkan sampul (fallback
  placeholder), badge kategori & tipe akses, stok fisik, indikator digital,
  dan tautan ke `detail.php?id=`.
- **Files Changed:** `VERSION_2/hooks/katalog.php` (baru),
  `VERSION_2/pages/public/katalog.php`, `AGENTS.md` (lokal/ignored).
- **Validation:** `php -l` bersih seluruh `VERSION_2`; semua URL uji 200;
  asc/desc terverifikasi; state form dipertahankan; XSS ter-escape;
  input `urut` liar jatuh ke default; kutip & `%`/`_` tidak memicu error.
- **Limitations:** Tanpa pagination; `q` dengan `%`/`_` diperlakukan sebagai
  wildcard LIKE; rating/ulasan tidak ada di skema; `detail.php` masih statis.
- **Remaining Work:** FR-05 detail DB-backed, FR-06/07 baca/unduh digital,
  FR-08/09 pengajuan peminjaman, pagination saat data bertambah.
- **Commit:** `feat(katalog): tampilkan daftar & pencarian buku dari database (FR-03/04)`
