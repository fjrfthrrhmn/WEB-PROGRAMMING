# Implementation Plan

**Task:** `Beranda dinamis: kategori, daftar buku, dan CTA dari database`
**Status:** `COMPLETE`
**Created:** `2026-12-21`
**Updated:** `2026-12-21`

## 1. Discovery

- [x] `AGENTS.md` dan dokumentasi relevan dibaca.
- [x] Arsitektur dan konvensi proyek diperiksa.
- [x] Codebase dan reusable patterns diperiksa.
- [x] API / data contracts diperiksa jika relevan.

**Findings:**
- Relevant files: `VERSION_2/pages/public/beranda.php`, `VERSION_2/pages/public/katalog.php`, `VERSION_2/hooks/katalog.php`, `VERSION_2/hooks/auth.php`, `VERSION_2/partials/navbar.php`, `VERSION_2/db/database.sql` (view `v_katalog_buku`, tabel `kategori`, `buku`, `perpustakaan`), `VERSION_2/styles/categories.css`.
- Current behavior: `beranda.php` (905 baris) hanya memulai session manual untuk navbar dan tidak memuat `hooks/connect.php`/`auth.php`. Section **Kategori** hardcode 3 kartu (Fiksi & Novel, Pendidikan, Sejarah & Budaya) dengan 3 gambar `assets/books/*.jpg` per kartu dan anchor `#koleksi`. Section **Daftar Buku** hardcode 8 kartu berisi lorem ipsum, rating bintang palsu (4.8), tombol share tanpa fungsi, dan link `detail.php` tanpa `?id=`. Section **Informasi** (`#lokasi`) hardcode alamat/jam/link.
- Reusable patterns: `katalog.php` memakai `require_once hooks/auth.php` (menyediakan session, `$pdo`, `e()`) + `hooks/katalog.php`; badge kategori berwarna `hsl(crc32($nama) % 360 32% 30%)`; cover `buku.cover` dir-relatif terhadap `VERSION_2/` (`'../../' . ltrim($cover, '/')`) dengan fallback placeholder ikon + inisial judul; `$label_akses = ['fisik' => 'Fisik', 'digital' => 'Digital', 'keduanya' => 'Fisik & Digital']`.
- Data contracts: `v_katalog_buku` menyediakan `id, judul, penulis, penerbit, tahun_terbit, isbn, tipe_akses, kategori, total_tersedia, total_koleksi, tersedia_digital`; `buku` punya `deskripsi, cover, created_at`; `kategori` punya `id, parent_id, nama, slug, deskripsi` (8 kategori seed, semua `parent_id NULL`); 200 buku seed, seluruh `cover` NULL.
- Auth flow: `current_user()` dari session; `dashboard_for('warga')` sudah mengembalikan `../public/beranda.php`; `require_guest()` sudah mengarahkan warga yang login ke beranda. `VERSION_2/pages/app/dashboard.php` tidak dipakai dan tidak dirujuk navbar/flow saat ini.
- Limitations: tidak ada kolom gambar/warna per kategori; rating/ulasan dan fitur share tidak ada di skema; `beranda.php` belum membaca DB sama sekali.

## 2. Task Understanding

- **Problem:** Beranda masih statis dengan konten lorem ipsum, data buku/rating/link palsu, kategori tidak sesuai database, dan CTA yang selalu mengarah ke halaman login.
- **Expected Outcome:** Tiga bagian beranda memakai data nyata dari database — kategori (dinamis dari tabel `kategori` + 3 buku pertama per kategori), daftar buku (8 buku terbaru dari DB), dan CTA hero sadar-status login — tanpa sisa lorem ipsum, rating palsu, tombol share mati, atau link detail tanpa id. Section Informasi perpustakaan tetap statis.
- **Behavior Changes:** Pengunjung beranda (tamu maupun login) melihat kategori dan buku yang benar-benar ada di DB; kartu kategori menautkan ke katalog terfilter dan sampul buku ke detail buku; tombol "Mulai Membaca" mengikuti status login.
- **Out of Scope:** Section Informasi/Perpustakaan (`#lokasi`) tetap statis; tidak ada perubahan skema/ERD; tidak menyentuh `VERSION_2/pages/app/dashboard.php`; tidak membuat halaman `/informasi-perpustakaan`; tidak menambah rating, ulasan, atau share; tidak mengubah `partials/navbar.php`, `partials/footer.php`, atau halaman lain selain yang tercantum di File Map.

## 3. Technical Approach

- **Selected Approach:** Hook data baru `VERSION_2/hooks/beranda.php` berisi dua function (pola sama dengan `hooks/katalog.php`: terima `PDO`, prepared statement, return array siap-render). `beranda.php` memuat `hooks/auth.php` + `hooks/beranda.php`, menghapus blok session manual, lalu merender section dinamis dengan `e()` dan fallback cover ala `katalog.php`.
- **Architecture:**
  - `beranda_buku_terbaru(PDO $pdo, int $limit = 8): array` — `SELECT` kolom yang dibutuhkan dari `v_katalog_buku v JOIN buku b ON b.id = v.id ORDER BY b.created_at DESC, b.id DESC LIMIT n` (limit di-clamp 1..12).
  - `beranda_kategori_dengan_buku(PDO $pdo, int $per_kategori = 3): array` — ambil semua `kategori` urut `nama ASC`; ambil buku (`id, judul, cover, kategori_id`) urut `kategori_id, judul ASC, id ASC` dalam satu query; kelompokkan di PHP lalu potong `$per_kategori` per kategori. Total 2 query (tanpa N+1). Setiap item: `id, nama, slug, deskripsi, buku => [[id, judul, cover], ...]`.
- **Data Flow:** request `beranda.php` → `require hooks/auth.php` (session + `$pdo`) → panggil 2 function hook → loop render kategori & buku dengan `e()` → HTML.
- **Database / API:** tanpa perubahan skema/DDL. Membaca `kategori`, `buku`, `v_katalog_buku`.
- **UI / State:**
  - **Kategori:** tampilkan semua kategori DB (8 saat seed) dalam grid `md:grid-cols-2 xl:grid-cols-3` yang sudah ada. Gradasi kartu memakai palet 3 gradasi existing yang di-cycle berdasarkan indeks (deterministik), ikon dekoratif existing di-cycle, judul `kategori.nama`, deskripsi `kategori.deskripsi` (fallback kalimat umum). Tiap kartu punya 3 slot sampul berisi 3 buku pertama kategori itu: jika `cover` ada → `<img>`; jika NULL → placeholder inisial judul (gaya sama dengan katalog); jika buku kurang dari 3 → hanya slot yang ada. Link sampul → `detail.php?id=<id>`, tautan kartu/judul → `katalog.php?kategori=<urlencode(nama)>`.
  - **Daftar Buku:** 8 buku terbaru, grid 2 kolom existing. Kartu memakai cover/fallback placeholder katalog, badge kategori berwarna `crc32`, badge tipe akses (Fisik/Digital/Fisik & Digital) + info ketersediaan nyata (`total_tersedia`/`total_koleksi` untuk fisik, status digital untuk `tersedia_digital`), judul, `buku.deskripsi` (dipotong wajar, fallback teks netral), `— penulis`, tombol `Lihat Sekarang` → `detail.php?id=<id>`. **Hapus** rating bintang dan tombol share. Paragraf deskripsi section diganti teks nyata (tanpa lorem ipsum). Empty state bila tabel `buku` kosong.
  - **Hero CTA:** tamu → `../auth/login.php`; user yang sudah login (termasuk warga) → `beranda.php` (tidak pernah ke `pages/app/dashboard.php`). `dashboard_for('warga')` yang sudah ada tidak diubah.
  - **Informasi:** tidak disentuh.
- **Security:** semua output dinamis lewat `e()`; query prepared/terparameter; `limit` di-clamp integer; path cover tetap relatif `../../` seperti `katalog.php`.

## 4. Scope & Constraints

**In Scope:**
- Hook baru `hooks/beranda.php` (2 function).
- Refactor `pages/public/beranda.php`: load auth+hook, section Kategori dinamis, section Daftar Buku dinamis (8 buku terbaru), CTA hero conditional, hapus lorem ipsum/rating/share/link detail tanpa id.
- Update `AGENTS.md` bagian alur request/status agar beranda tercatat DB-backed (bukan statis).

**Out of Scope:**
- `#lokasi` / informasi perpustakaan (tetap static), `partials/footer.php`, `partials/navbar.php`, `pages/app/dashboard.php`, skema DB/`docs/03_ERD.md`, halaman lain.
- Fitur share, rating, ulasan, filter/pencarian di beranda, pagination.

**Constraints:**
- PHP 8.5 native, tanpa framework/Composer/build step; Tailwind CDN + CSS existing.
- Minimal changes; ikuti pola `katalog.php`/`hooks/katalog.php`; teks UI Bahasa Indonesia; komentar Bahasa Indonesia; `declare(strict_types=1);`.
- Jangan mengubah `docs/TEMPLATE.PLAN.md`; jangan menambah dependency; jangan memperbaiki link mati di luar scope (mis. `/informasi-perpustakaan`, footer legal).

## 5. Implementation Phases

### Phase 1 — Hook data beranda

**Objective:** Function pengambilan data beranda siap dipakai dan teruji terhadap DB.

**Files:**
- CREATE: `VERSION_2/hooks/beranda.php`

**Tasks:**
- [x] Tulis `beranda_buku_terbaru(PDO $pdo, int $limit = 8)` dengan query `v_katalog_buku` + `buku` (cover, deskripsi, created_at) urut `created_at DESC, id DESC`, limit clamp 1..12.
- [x] Tulis `beranda_kategori_dengan_buku(PDO $pdo, int $per_kategori = 3)` dengan 2 query (kategori + semua buku ringkas), pengelompokan di PHP, potong 3 buku pertama per kategori (urut judul ASC, id ASC).
- [x] Tambahkan docblock daftar function ala `hooks/katalog.php`.

**Dependencies:** DB lokal terisi seed m7 (200 buku, 8 kategori).

**Validation:**
- [x] `php -l VERSION_2/hooks/beranda.php` bersih.
- [x] Panggil function via CLI/lerd: 8 buku terbaru, 8 kategori, masing-masing ≤3 buku; total query 2 (cek lerd dumps/analyze_queries).

**Completion Criteria:** Kedua function mengembalikan data sesuai kontrak tanpa error/warning.

### Phase 2 — Render beranda dinamis

**Objective:** Beranda menampilkan kategori dan buku nyata, bersih dari konten dummy.

**Files:**
- MODIFY: `VERSION_2/pages/public/beranda.php`

**Tasks:**
- [x] Ganti blok session manual dengan `require_once hooks/auth.php` + `hooks/beranda.php` (tetap mempertahankan `$nav_active = 'beranda'` untuk navbar).
- [x] Panggil `beranda_kategori_dengan_buku($pdo)` dan `beranda_buku_terbaru($pdo, 8)`.
- [x] Render section Kategori: loop kategori DB, gradasi/ikon palet existing di-cycle, 3 sampul buku pertama (img atau placeholder inisial), link sampul ke `detail.php?id=`, link kategori ke `katalog.php?kategori=`.
- [x] Render section Daftar Buku: loop 8 buku terbaru, cover/placeholder, badge kategori `crc32`, badge tipe akses + ketersediaan, deskripsi, penulis, tombol `detail.php?id=`. Hapus rating, tombol share, lorem ipsum; ganti deskripsi section dengan teks nyata.
- [x] Tambah empty state untuk kategori tanpa buku / daftar buku kosong.
- [x] Hero CTA conditional: tamu → `../auth/login.php`, user login → `beranda.php`.
- [x] Pastikan section `#lokasi` tidak berubah.

**Dependencies:** Phase 1.

**Validation:**
- [x] `php -l VERSION_2/pages/public/beranda.php` bersih.
- [x] `grep -nE 'Lorem|lorem|4\.8|Bagikan' VERSION_2/pages/public/beranda.php` tidak ada hasil.
- [x] HTTP lerd: beranda tamu 200, beranda user warga login 200; judul/penulis/kategori tampil cocok DB; link detail memuat `?id=` valid; link kategori membuka katalog terfilter.
- [x] Cek `lerd` dumps/`optimize_route` untuk beranda: tidak ada N+1/slow query baru.
- [x] Placeholder tampil untuk semua buku (cover NULL) dan tidak ada broken image.

**Completion Criteria:** Semua section dinamis (kategori, daftar buku, CTA) berfungsi dengan data DB; info perpustakaan tetap statis; tidak ada sisa konten dummy.

### Phase 3 — Dokumentasi & verifikasi akhir

**Objective:** Dokumentasi status selaras dan validasi menyeluruh.

**Files:**
- MODIFY: `AGENTS.md`

**Tasks:**
- [x] Perbarui bagian alur request/FR di `AGENTS.md`: beranda kini DB-backed untuk kategori & daftar buku, info perpustakaan statis, `pages/app/dashboard.php` tidak digunakan.
- [x] Isi Execution Log & Final Report plan ini setelah implementasi.

**Dependencies:** Phase 2.

**Validation:**
- [x] `find VERSION_2 -name '*.php' -print0 | xargs -0 -n1 php -l` bersih.
- [x] Smoke HTTP ulang beranda tamu & login via lerd.
- [x] `git diff --stat` hanya memuat file di File Map.

**Completion Criteria:** Plan `COMPLETE`, dokumentasi akurat, tidak ada perubahan di luar scope.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `VERSION_2/hooks/beranda.php` | CREATE | Query buku terbaru & kategori + 3 buku pertama | 1 |
| `VERSION_2/pages/public/beranda.php` | MODIFY | Render kategori/buku dinamis, CTA conditional, bersihkan dummy | 2 |
| `AGENTS.md` | MODIFY | Catat status beranda DB-backed | 3 |
| `docs/00-plan/m8-beranda-dinamis.md` | MODIFY | Execution Log & Final Report saat eksekusi | 3 |

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| Semua `cover` NULL di seed | Kartu tanpa gambar/broken image | Fallback placeholder inisial judul seperti `katalog.php` |
| Kategori punya <3 buku | Slot sampul kosong / error | Render hanya buku yang ada; empty state bila 0 buku |
| Seed `created_at` buku mirip | Urutan tidak stabil | Tie-breaker `id DESC` |
| Query kategori per item memicu N+1 | Beranda lambat | 2 query total + grouping PHP; verifikasi `optimize_route` |
| Link footer/`#lokasi` masih hardcoded | Tidak terkait scope | Dibiarkan; dicatat sebagai known gap existing |
| `beranda.php` dipanggil sebagai tamu tanpa `connect.php` | Error koneksi | `hooks/auth.php` sudah memuat `connect.php` dan return `$pdo` |
| XSS dari data DB | Celah keamanan | Semua output lewat `e()`, `urlencode` untuk parameter kategori |

**Required Checks:**
- [x] Typecheck (tidak ada; PHP native) — `php -l` semua file PHP
- [x] Lint — tidak ada linter di repo; `php -l`
- [x] Tests — tidak ada test suite; verifikasi manual query + HTTP
- [x] Build — tidak ada build step
- [x] Runtime / UI behavior — beranda tamu & login, kategori, buku, link detail/katalog, placeholder cover
- [x] Security / authorization — escaping `e()`, prepared statement, tidak menyentuh session guard

## 8. Definition of Done

- [x] All approved phases completed.
- [x] Implementation follows approved scope.
- [x] Relevant validations pass.
- [x] No unauthorized changes.
- [x] Existing architecture is preserved.
- [x] Documentation updated if necessary.

## 9. Execution Log

| Phase | Status | Actual Changes | Validation |
|---|---|---|---|
| 1 | DONE | `VERSION_2/hooks/beranda.php` baru: `beranda_buku_terbaru()` (clamp 1..12, urut `created_at DESC, id DESC`) dan `beranda_kategori_dengan_buku()` (2 query + grouping PHP, potong 3/kategori) | `php -l` bersih; CLI: 8 buku terbaru (pertama id 200), 8 kategori × 3 buku |
| 2 | DONE | `beranda.php`: ganti session manual dengan `hooks/auth.php` + `hooks/beranda.php`; section Kategori dinamis (gradasi/ikon existing di-cycle, sampul ke `detail.php?id=`, judul ke `katalog.php?kategori=`); Daftar Buku dinamis 8 terbaru (badge `crc32` + tipe akses + stok/digital, tanpa rating/share/lorem); CTA hero conditional; `#lokasi` tidak berubah | `php -l` bersih; `grep -nE 'Lorem\|lorem\|4\.8\|Bagikan'` bersih; HTTP lerd tamu 200 (32 link `detail.php?id=`, 8 link kategori, CTA ke login), warga login 200 (CTA `beranda.php`), `katalog.php?kategori=Fiksi` 200, `detail.php?id=200` 200; tidak ada `<img>` sampul (semua `cover` NULL → placeholder); lerd lens: 3 query, 0 issue, ~4,6 ms (tanpa N+1) |
| 3 | DONE | `AGENTS.md`: struktur direktori (+`hooks/beranda.php`), alur request beranda DB-backed, status "Beranda dinamis"; plan ini ditandai `COMPLETE` | `php -l` semua `VERSION_2` bersih; smoke HTTP ulang tamu & login 200; `git status` hanya file File Map (`AGENTS.md` gitignored, di luar diff) |

**Deviations:** Eksekusi di worktree lerd branch `feat/beranda-dinamis` (domain `feat-beranda-dinamis.web-programming.test`). `AGENTS.md` gitignored sehingga tidak masuk diff branch; file yang sama disinkronkan ke checkout utama (`/home/dii/Documents/code/WebProgramming/WEB-PROGRAMMING/AGENTS.md`), mengikuti preseden m6. Perubahan lanjutan atas permintaan user: section Kategori kini hanya menampilkan 3 kategori dengan jumlah buku terbanyak (`COUNT(b.id) DESC`, tie-breaker `nama ASC`, `LIMIT 3` di `beranda_kategori_dengan_buku()`), bukan semua kategori DB.

## 10. Final Report

- **Summary:** Beranda kini DB-backed: 3 kategori dengan buku terbanyak dari tabel `kategori` dengan 3 buku pertama per kategori (sampul → detail, judul → katalog terfilter), 8 buku terbaru dengan badge kategori/tipe akses/ketersediaan nyata, dan CTA hero sadar status login. Lorem ipsum, rating palsu, tombol share mati, dan link detail tanpa id dihapus. Section informasi perpustakaan tetap statis.
- **Files Changed:** `VERSION_2/hooks/beranda.php` (baru), `VERSION_2/pages/public/beranda.php`, `AGENTS.md` (gitignored), plan ini.
- **Validation:** `php -l` seluruh `VERSION_2` bersih. HTTP lerd (worktree): beranda tamu 200 dan beranda warga login 200 cocok DB; link detail/kategori valid; placeholder tampil untuk cover NULL tanpa broken image. Lerd `request lenses`: 3 query total, `issues` kosong (tanpa N+1/slow query).
- **Limitations:** Semua `cover` seed masih NULL sehingga sampul memakai placeholder sampai pengelola mengisi lewat FR-14. Link `#lokasi` (`/informasi-perpustakaan`, footer legal) tetap hardcoded sesuai out of scope.
- **Remaining Work:** FR-08 (ajukan peminjaman), FR-13 s.d. FR-19 (pengelola), FR-23 s.d. FR-29 (admin) — di luar scope plan ini.
- **Commit:** `feat(beranda): kategori dan daftar buku dinamis dari database` di branch `feat/beranda-dinamis` (worktree lerd).
