# Implementation Plan

**Task:** Detail Buku DB-backed, Baca Online, Unduh Buku Digital (FR-05, FR-06, FR-07) + Filter Jenis Buku pada Katalog
**Status:** `APPROVED`
**Created:** 2026-12-14
**Updated:** 2026-12-14

## 1. Discovery

- [x] `AGENTS.md` dan dokumentasi relevan dibaca.
- [x] Arsitektur dan konvensi proyek diperiksa.
- [x] Codebase dan reusable patterns diperiksa.
- [x] API / data contracts diperiksa jika relevan.

**Findings:**
- Relevant files: `VERSION_2/pages/public/detail.php` (421 baris, seluruhnya statis), `VERSION_2/pages/public/katalog.php` (241 baris, DB-backed), `VERSION_2/hooks/katalog.php`, `VERSION_2/hooks/auth.php`, `VERSION_2/db/database.sql`, `VERSION_2/styles/detail.css`, `VERSION_2/.htaccess`, `VERSION_2/storages/ebooks/panduan_bernapas_untuk_pemula.pdf`, `docs/03_ERD.md`, `AGENTS.md`.
- Current behavior:
  - `detail.php` menampilkan satu buku dummy (judul, penulis, rating, ulasan, metadata, sampul hardcoded) dan empat kartu "Buku Lainnya" dummy. Tidak memuat `connect.php`/`auth.php`.
  - `katalog.php` sudah membaca `q`, `kategori`, `urut` dari `$_GET` lewat `hooks/katalog.php`; belum ada filter `tipe_akses`.
  - `buku_digital` berisi 5 baris seed; `file_path` menunjuk `storage/ebook/*` yang tidak ada. Satu file nyata tersedia di `VERSION_2/storages/ebooks/panduan_bernapas_untuk_pemula.pdf` (93.934 byte, 1 halaman, PDF 1.4).
  - `v_katalog_buku` mengirim agregat stok dan boolean `tersedia_digital`, tanpa `bahasa`, `jumlah_halaman`, `deskripsi`, `cover`, atau detail file.
  - `hooks/auth.php` sudah menyediakan `$pdo`, `e()`, `current_user()`, dan `require_role()`; `require_role()` mengarahkan ke `../auth/login.php` sehingga cocok untuk skrip di `pages/public/`.
- Dependencies: view `v_katalog_buku`, tabel `buku_digital` + `unduhan_buku`, helper `hooks/katalog.php`, kelas CSS `styles/detail.css`.
- Limitations:
  - `unduhan_buku.user_id` `NOT NULL`, jadi pencatatan unduhan mensyaratkan login.
  - Webroot adalah `VERSION_2`, sehingga file di `VERSION_2/storages/` dapat disajikan langsung oleh nginx. `.htaccess` hanya berlaku untuk Apache; `php -S` tetap menyajikan file apa pun.
  - EPUB/MOBI tidak bisa dirender browser.
  - Rating/ulasan tidak ada di skema.
  - `buku.cover` seluruh seed `NULL`, padahal `assets/books/` berisi 15 gambar.

## 2. Task Understanding

- **Problem:** Warga belum bisa melihat detail dan ketersediaan buku nyata (FR-05), membaca buku digital (FR-06), atau mengunduhnya (FR-07). Katalog juga belum bisa difilter berdasarkan jenis akses buku.
- **Expected Outcome:**
  - `detail.php?id=<id>` menampilkan data buku dari database: sampul, kategori, tipe akses, penulis, penerbit, tahun terbit, bahasa, jumlah halaman, deskripsi, stok fisik, dan status digital. Ketersediaan dihitung dari `v_katalog_buku`.
  - Buku digital yang tersedia menampilkan tombol "Baca Online" dan "Unduh". Keduanya mensyaratkan login.
  - Halaman baca merender PDF inline; EPUB/MOBI menampilkan panel bahwa format belum bisa dibaca di browser beserta tombol unduh.
  - Unduhan mencatat baris `unduhan_buku` dan menaikkan `buku_digital.jumlah_unduhan`.
  - Katalog memiliki filter jenis buku: Semua, Fisik, Digital.
- **Behavior Changes:**
  - `detail.php` berhenti menjadi halaman statis; id tidak valid menghasilkan 404.
  - Tombol baca/unduh untuk tamu mengarah ke login, bukan langsung ke file.
  - Katalog mengirim parameter GET baru `jenis`.
  - Seed `buku_digital` berubah; `buku.cover` tetap `NULL` (sampul placeholder sampai pengelola mengisi lewat FR-14).
- **Out of Scope:**
  - FR-08/FR-09 pengajuan dan riwayat peminjaman.
  - FR-13 s.d. FR-19 CRUD buku dan proses peminjaman pengelola.
  - Upload file digital, manajemen `buku_digital` oleh pengelola.
  - Rating/ulasan, pagination, redesign UI.
  - Perubahan skema tabel, view baru, dependency baru.

## 3. Technical Approach

- **Selected Approach:** PHP native + PDO prepared statement, mengikuti pola `hooks/admin.php`/`hooks/katalog.php`. Semua akses file lewat satu endpoint PHP yang dijaga `require_role()`, dengan validasi path (path jail) dan whitelist MIME.
- **Architecture:**
  - `hooks/katalog.php` diperluas: `katalog_jenis_valid()`, parameter `$jenis` pada `katalog_buku()`, `katalog_detail()`, `katalog_buku_lain()`.
  - `pages/public/katalog.php` menambah select jenis.
  - `pages/public/detail.php` membaca `id`, memanggil helper, merender.
  - `pages/public/ebook.php` (baru) melayani tiga mode: `baca` (HTML reader), `file` (stream inline), `unduh` (stream attachment + audit).
- **Data Flow:**
  - Detail: `GET id` → `(int)` → `katalog_detail()` → `null` ? 404 : render; `katalog_buku_lain()` untuk 4 buku kategori sama.
  - Katalog: `GET q, kategori, urut, jenis` → whitelist → `katalog_buku()` → render.
  - Ebook: `GET id, mode` → `require_role()` → `SELECT bd.*, b.judul FROM buku_digital bd JOIN buku b` dengan `status='tersedia'` → validasi path → stream / render.
  - Unduh: `INSERT unduhan_buku (user_id, buku_digital_id, ip_address)` lalu `UPDATE buku_digital SET jumlah_unduhan = jumlah_unduhan + 1`, dalam satu transaksi, sebelum `readfile()`.
- **Database / API:**
  - Tanpa perubahan skema.
  - Seed `database.sql`: lima baris `buku_digital` diarahkan ke `storages/ebooks/panduan_bernapas_untuk_pemula.pdf`, `format_file='pdf'`, `ukuran_file=92` (93.934 byte dibulatkan ke KB).
  - `buku.cover` tidak diubah; detail memakai placeholder yang sama dengan katalog.
  - Filter jenis: `fisik` → `v.tipe_akses IN ('fisik','keduanya')`; `digital` → `IN ('digital','keduanya')`; kosong → semua.
- **UI / State:**
  - Detail memakai kelas `detail.css` yang sudah ada; badge kategori memakai warna stabil seperti `katalog.php`; rating/ulasan dihapus; tombol peminjaman tetap ada (mengarah ke login, FR-08 di luar scope).
  - Select jenis mempertahankan nilai bersama `q`, `kategori`, `urut`.
  - Reader: `iframe` PDF setinggi layar, tombol kembali ke detail; EPUB/MOBI: panel fallback + tombol unduh.
- **Security:**
  - `require_role()` sebelum output pada `ebook.php`.
  - `id` selalu `(int)`; query prepared statement.
  - `file_path` dari DB di-resolve `realpath()` dan wajib diawali `realpath(VERSION_2 . '/storages/ebooks')`; tolak bila file tidak ada atau di luar folder.
  - MIME dari whitelist ekstensi (`pdf`, `epub`, `mobi`); `X-Content-Type-Options: nosniff`; `Content-Disposition` dengan nama file yang sudah dibersihkan.
  - `session_write_close()` sebelum `readfile()` agar session tidak terkunci saat streaming.
  - Deny langsung: `VERSION_2/.htaccess` `FilesMatch "\.(pdf|epub|mobi)$"` + nginx lerd `location ^~ /storages/ { deny all; }`.
  - Semua output dinamis lewat `e()`.

## 4. Scope & Constraints

**In Scope:**
- Filter jenis buku di katalog (`jenis`).
- Helper detail dan buku terkait di `hooks/katalog.php`.
- `detail.php` DB-backed untuk buku fisik, digital, dan keduanya.
- Endpoint `ebook.php` mode `baca`, `file`, `unduh`, dengan guard login dan audit unduhan.
- Seed `buku_digital` di `database.sql`.
- Deny akses langsung file ebook (`.htaccess` + nginx lerd).
- Update status FR-05/06/07, struktur direktori, dan known gaps di `AGENTS.md`.

**Out of Scope:**
- FR-08/09, FR-13 s.d. FR-19, FR-23 s.d. FR-26.
- Rating, ulasan, pagination, rekomendasi di luar kategori sama.
- Upload/CRUD `buku_digital`, kategori, atau perubahan skema.
- Perubahan `hooks/auth.php`, `hooks/connect.php`, dashboard.
- Dependency baru, build step, atau framework.

**Constraints:**
- PHP 8.5 native, PDO, Tailwind CDN, `re-icon`.
- Perubahan minimal; ikuti pola `hooks/katalog.php` dan `katalog.php`.
- Bahasa UI dan komentar Bahasa Indonesia.
- `detail.php` dan `ebook.php` wajib memanggil guard sebelum output.
- Import `database.sql` destruktif; dijalankan lewat MCP lerd setelah seed diubah.

## 5. Implementation Phases

### Phase 1 — Seed Buku Digital

**Objective:** Data seed menunjuk file ebook yang benar-benar ada.

**Files:**
- MODIFY: `VERSION_2/db/database.sql`

**Tasks:**
- [ ] Ubah lima baris `INSERT INTO buku_digital` agar memakai `storages/ebooks/panduan_bernapas_untuk_pemula.pdf`, `format_file='pdf'`, `ukuran_file=92`.
- [ ] Perbarui komentar seed bahwa file contoh dipakai bersama oleh semua buku digital.
- [ ] Import ulang database lewat MCP lerd setelah seed diubah.

**Dependencies:** File `VERSION_2/storages/ebooks/panduan_bernapas_untuk_pemula.pdf` sudah ada.

**Validation:**
- [ ] `grep -c "panduan_bernapas_untuk_pemula.pdf" VERSION_2/db/database.sql` = 5.
- [ ] Import ulang database lewat MCP lerd, lalu cek `SELECT COUNT(*) FROM buku_digital` = 5.
- [ ] Cek `file_path`, `format_file`, `ukuran_file` kelima baris sesuai seed.

**Completion Criteria:** Seed konsisten dengan file nyata; ebook bisa dibuka tanpa mengganti data manual.

### Phase 2 — Helper Katalog: Filter Jenis, Detail, Buku Terkait

**Objective:** Semua query data untuk katalog dan detail tersedia di satu helper.

**Files:**
- MODIFY: `VERSION_2/hooks/katalog.php`

**Tasks:**
- [ ] Tambah `katalog_jenis_valid(string $jenis): string` dengan whitelist `''`, `fisik`, `digital`; selain itu kosong.
- [ ] Tambah parameter keempat `$jenis = ''` pada `katalog_buku()`; terapkan `v.tipe_akses IN (...)` sesuai semantik saling mencakup.
- [ ] Tambah `katalog_detail(PDO $pdo, int $id): ?array` — join `buku`, `kategori`, `v_katalog_buku`, dan `buku_digital`; kembalikan `null` bila tidak ada.
- [ ] Tambah `katalog_buku_lain(PDO $pdo, int $id, string $kategori, int $limit = 4): array` — kategori sama, `id <> :id`, urut judul, `LIMIT` diikat sebagai integer.
- [ ] Perbarui docblock daftar function dan tandai FR-05/06/07.

**Dependencies:** Phase 1 (data seed) tidak wajib, tapi disarankan untuk validasi.

**Validation:**
- [ ] `php -l VERSION_2/hooks/katalog.php`.
- [ ] Smoke test CLI: `katalog_buku($pdo, '', '', 'judul_asc', 'fisik')` mengembalikan 4 buku (Bumi Manusia, Filosofi Teras, Pangeran Kecil, dan satu `keduanya` lain sesuai data), `digital` mengembalikan buku `digital` + `keduanya`.
- [ ] `katalog_detail($pdo, 1)` mengembalikan 1 baris; `katalog_detail($pdo, 999999)` mengembalikan `null`.
- [ ] `katalog_buku_lain($pdo, 1, 'Fiksi')` maksimal 4 baris tanpa id 1.

**Completion Criteria:** Helper mengembalikan data terfilter dan detail lengkap tanpa error PDO.

### Phase 3 — Filter Jenis Buku di Katalog

**Objective:** Warga bisa memfilter katalog berdasarkan jenis akses.

**Files:**
- MODIFY: `VERSION_2/pages/public/katalog.php`

**Tasks:**
- [ ] Baca `$_GET['jenis']` dan normalisasi lewat `katalog_jenis_valid()`.
- [ ] Teruskan `$jenis` ke `katalog_buku()`.
- [ ] Tambah select `name="jenis"` berisi `Semua Jenis`, `Fisik`, `Digital` dengan atribut `selected` dari state.
- [ ] Pastikan submit tetap membawa `q`, `kategori`, dan `urut` (semua field ada dalam satu form GET).
- [ ] Jaga tata letak mobile: grup select tetap `flex-wrap`/lebar penuh di layar kecil.

**Dependencies:** Phase 2.

**Validation:**
- [ ] `php -l VERSION_2/pages/public/katalog.php`.
- [ ] `?jenis=fisik` hanya menampilkan buku `fisik` dan `keduanya`; `?jenis=digital` hanya `digital` dan `keduanya`.
- [ ] Kombinasi `?q=laskar&jenis=digital&kategori=Fiksi&urut=judul_desc` mempertahankan state form.
- [ ] `?jenis=DROP TABLE` jatuh ke semua jenis.
- [ ] Tampilan mobile tidak rusak.

**Completion Criteria:** Filter jenis berfungsi, terpilih ulang setelah submit, dan tidak mengganggu filter yang sudah ada.

### Phase 4 — Detail Buku DB-backed

**Objective:** FR-05 selesai: detail dan ketersediaan buku berasal dari database.

**Files:**
- MODIFY: `VERSION_2/pages/public/detail.php`

**Tasks:**
- [ ] Tambah `declare(strict_types=1);`, `require_once` `hooks/auth.php` dan `hooks/katalog.php` di awal file.
- [ ] Ambil `id` dari `$_GET`, cast `(int)`, panggil `katalog_detail()`; bila `null` atau `id < 1` kirim `http_response_code(404)` dan tampilkan state "Buku tidak ditemukan" dengan tautan ke katalog.
- [ ] Ganti judul dokumen menjadi `DesaBaca - <judul>`.
- [ ] Render sampul dari `cover` + fallback placeholder seperti `katalog.php`.
- [ ] Render badge kategori (warna stabil), badge tipe akses, dan status ketersediaan: `Tersedia` bila stok fisik > 0 atau digital tersedia; `Tidak tersedia` bila keduanya habis.
- [ ] Hapus blok rating/ulasan.
- [ ] Render deskripsi dari `deskripsi`, fallback "Belum ada deskripsi untuk buku ini."
- [ ] Isi metadata: penulis, bahasa, kategori, tahun terbit, jumlah halaman, penerbit, ISBN (bila ada), tipe akses, stok `total_tersedia / total_koleksi`.
- [ ] Sembunyikan baris stok fisik untuk buku `digital`; sembunyikan info digital untuk buku `fisik`.
- [ ] Aksi digital: bila `tersedia_digital` dan tipe akses bukan `fisik`, tampilkan tombol "Baca Online" → `ebook.php?id=<id>&mode=baca` dan "Unduh" → `ebook.php?id=<id>&mode=unduh`; bila belum login, arahkan ke `../auth/login.php`.
- [ ] Pertahankan tombol "Ajukan Peminjaman" → `../auth/login.php` (FR-08 di luar scope) dan tombol bagikan.
- [ ] Ganti empat kartu statis "Buku Lainnya" dengan loop `katalog_buku_lain()`; sembunyikan section bila kosong.
- [ ] Semua output dinamis lewat `e()`; ID lewat `(int)`.

**Dependencies:** Phase 1 dan Phase 2.

**Validation:**
- [ ] `php -l VERSION_2/pages/public/detail.php`.
- [ ] `detail.php?id=1` menampilkan data Laskar Pelangi dari DB, sampul tampil.
- [ ] `detail.php?id=<buku fisik>` tidak menampilkan tombol baca/unduh.
- [ ] `detail.php?id=<buku digital>` menampilkan tombol baca/unduh tanpa baris stok fisik.
- [ ] `detail.php` tanpa `id` dan `detail.php?id=999999` mengembalikan 404 dengan halaman rapi.
- [ ] `detail.php?id=1<script>` tetap menjadi id numerik aman.
- [ ] "Buku Lainnya" maksimal 4 buku kategori sama dan tidak memuat buku yang sedang dibuka.

**Completion Criteria:** Tidak ada data dummy tersisa di detail; FR-05 terpenuhi dari database.

### Phase 5 — Endpoint Baca dan Unduh

**Objective:** FR-06/FR-07 berfungsi dengan guard login, path jail, dan audit unduhan.

**Files:**
- CREATE: `VERSION_2/pages/public/ebook.php`

**Tasks:**
- [ ] `declare(strict_types=1);`, muat `hooks/auth.php`; panggil `require_role()` sebelum output.
- [ ] Ambil `id` (`(int)`) dan `mode` dari `$_GET`; whitelist `baca`, `file`, `unduh`; default `baca`.
- [ ] Query `buku_digital` join `buku` dengan `status='tersedia'`; bila tidak ada, `http_response_code(404)`.
- [ ] Resolve `realpath(VERSION_2 . '/' . $file_path)`; tolak bila `false`, bukan file, atau tidak diawali `realpath(VERSION_2 . '/storages/ebooks')` → 404.
- [ ] Tentukan MIME dari ekstensi (`pdf` → `application/pdf`, `epub` → `application/epub+zip`, `mobi` → `application/x-mobipocket-ebook`); ekstensi lain ditolak.
- [ ] Mode `file`: `Content-Type`, `Content-Length`, `Content-Disposition: inline`, `X-Content-Type-Options: nosniff`, `session_write_close()`, `readfile()`, `exit`.
- [ ] Mode `unduh`: dalam transaksi, `INSERT INTO unduhan_buku (user_id, buku_digital_id, ip_address)` dan `UPDATE buku_digital SET jumlah_unduhan = jumlah_unduhan + 1`; commit; lalu header `attachment` + nama file bersih (slug judul + ekstensi) dan stream.
- [ ] Mode `baca`: render halaman reader memakai navbar/footer publik; PDF → `iframe src="ebook.php?id=<id>&mode=file"`; EPUB/MOBI → panel "Format ini belum bisa dibaca langsung di browser" + tombol unduh; tombol kembali ke `detail.php?id=<id>`.
- [ ] Jangan tampilkan `file_path` mentah di HTML.
- [ ] Komentar function/aksi Bahasa Indonesia dan tandai FR-06/FR-07.

**Dependencies:** Phase 1 dan Phase 4.

**Validation:**
- [ ] `php -l VERSION_2/pages/public/ebook.php`.
- [ ] Tamu membuka `ebook.php?id=1&mode=baca` → redirect `../auth/login.php`.
- [ ] Login sebagai `warga@desabaca.id`, buka reader PDF → iframe memuat file, `Content-Type: application/pdf`.
- [ ] Unduh → respons `attachment`, `unduhan_buku` bertambah 1, `jumlah_unduhan` bertambah 1.
- [ ] Mode `file` untuk buku `fisik` yang tidak punya `buku_digital` → 404.
- [ ] `id=999999` → 404; `mode=../../etc/passwd` jatuh ke `baca`.
- [ ] File di luar `storages/ebooks` (uji dengan baris DB sementara) ditolak.
- [ ] Unduhan ganda menaikkan counter dua kali dan mencatat dua baris.

**Completion Criteria:** FR-06/FR-07 berjalan hanya untuk user login, file tidak bisa diambil lewat path arbitrer, dan unduhan tercatat.

### Phase 6 — Blokir Akses Langsung ke File

**Objective:** URL langsung ke file ebook tidak melewati guard login.

**Files:**
- MODIFY: `VERSION_2/.htaccess`
- CONFIG (di luar repo, mesin lokal): nginx site override lewat `site nginx_write`

**Tasks:**
- [ ] Tambah `FilesMatch "\.(pdf|epub|mobi)$"` dengan `Require all denied` di `VERSION_2/.htaccess`.
- [ ] Tambah `location ^~ /storages/ { deny all; }` pada nginx site DesaBaca via `site nginx_write` (scope `location`).
- [ ] Catat di plan/AGENTS bahwa `php -S` tetap menyajikan file langsung; mode produksi wajib nginx/Apache.

**Dependencies:** Phase 5.

**Validation:**
- [ ] `curl -I http://<site>/storages/ebooks/panduan_bernapas_untuk_pemula.pdf` → 403/404, bukan 200.
- [ ] `curl -I http://<site>/pages/public/ebook.php?id=1&mode=file` tanpa sesi → 302 ke login.
- [ ] Reader tetap bisa memuat file lewat endpoint setelah deny aktif.

**Completion Criteria:** File tidak dapat diakses langsung, sementara endpoint login tetap berfungsi.

### Phase 7 — Dokumentasi

**Objective:** Status proyek sesuai implementasi.

**Files:**
- MODIFY: `AGENTS.md`

**Tasks:**
- [ ] Pindahkan FR-05/06/07 ke "Sudah terimplementasi" dengan catatan guard login dan fallback EPUB/MOBI.
- [ ] Perbarui struktur direktori: `pages/public/ebook.php`, `storages/ebooks/`.
- [ ] Perbarui alur request untuk detail dan ebook.
- [ ] Perbarui known gaps: `detail.php` tidak lagi statis; catat batasan `php -S`, EPUB/MOBI, dan rating yang tidak ada di skema.
- [ ] Isi Execution Log dan Final Report plan ini setelah implementasi.

**Dependencies:** Phase 1–6.

**Validation:**
- [ ] Isi `AGENTS.md` cocok dengan kode.
- [ ] Tidak ada klaim FR-08/09 selesai.
- [ ] `docs/00-plan/m4-fr05-07-detail-buku-digital.md` diperbarui.

**Completion Criteria:** Dokumentasi tidak lagi menyebut detail sebagai dummy dan mencatat batasan yang nyata.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `VERSION_2/db/database.sql` | MODIFY | Seed `buku_digital` | 1 |
| `VERSION_2/hooks/katalog.php` | MODIFY | Filter jenis, detail, buku terkait | 2 |
| `VERSION_2/pages/public/katalog.php` | MODIFY | Select filter jenis | 3 |
| `VERSION_2/pages/public/detail.php` | MODIFY | FR-05 detail DB-backed | 4 |
| `VERSION_2/pages/public/ebook.php` | CREATE | FR-06/07 reader + stream + audit | 5 |
| `VERSION_2/.htaccess` | MODIFY | Deny akses langsung file ebook | 6 |
| `AGENTS.md` | MODIFY | Status FR, struktur, known gaps | 7 |

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| File ebook dapat diakses langsung lewat webroot | Guard login terlewati | `FilesMatch` deny + nginx `deny all`; catat batasan `php -S` |
| `file_path` di DB berisi `../` atau path absolut | Path traversal / baca file sembarang | `realpath()` + prefix wajib `storages/ebooks` |
| `readfile()` menahan session lock | Request lain dari user sama mengantre | `session_write_close()` sebelum streaming |
| Unduhan dicatat lalu streaming gagal | Counter naik tanpa file terkirim | Catat setelah validasi file; kegagalan streaming diterima sebagai batasan |
| EPUB/MOBI dibuka di reader | Halaman kosong | Deteksi format, tampilkan fallback + tombol unduh |
| `detail.php` id tidak valid | Error SQL / halaman rusak | Cast `(int)`, guard `id < 1`, 404 |
| `LIMIT` di `katalog_buku_lain` diikat sebagai string | Syntax error | Bind dengan `PDO::PARAM_INT` atau interpolasi integer yang sudah di-cast |
| Import `database.sql` destruktif | Data lokal hilang | Jalankan lewat MCP lerd setelah seed final; snapshot bila perlu |
| `jumlah_unduhan` dan `unduhan_buku` tidak sinkron | Laporan salah | Keduanya ditulis dalam satu transaksi |
| Cover kosong di seed | Detail tanpa sampul | Placeholder teks/ikon seperti `katalog.php`; diisi pengelola lewat FR-14 |
| Nama file unduhan mengandung karakter aneh | Header rusak | Bersihkan ke slug ASCII + ekstensi |

**Required Checks:**
- [ ] Typecheck (`php -l` pada semua file yang diubah/dibuat)
- [ ] Runtime / UI behavior (daftar URL uji Phase 3, 4, 5)
- [ ] Security / authorization (tamu, role, path traversal, XSS, akses langsung file)
- [ ] Database (import seed, hitung baris, counter unduhan)
- [ ] Tidak ada perubahan `.env` atau kredensial

## 8. Definition of Done

- [ ] Semua phase disetujui dan selesai; scope tidak melebar.
- [ ] `php -l` bersih untuk semua file yang diubah.
- [ ] FR-05 detail membaca database, bukan dummy.
- [ ] FR-06 reader berfungsi; EPUB/MOBI punya fallback jelas.
- [ ] FR-07 unduh berfungsi, tercatat di `unduhan_buku` dan `jumlah_unduhan`.
- [ ] Filter jenis buku berfungsi dan mempertahankan filter lain.
- [ ] File ebook tidak bisa diakses tanpa login lewat endpoint maupun URL langsung.
- [ ] Semua output dinamis memakai `e()`.
- [ ] `AGENTS.md` dan plan diperbarui.
- [ ] Tidak ada perubahan skema, dependency, atau file di luar scope.
- [ ] Commit memakai conventional commit.

## 9. Execution Log

| Phase | Status | Actual Changes | Validation |
|---|---|---|---|
| 1 | PENDING | `<result>` | `<result>` |
| 2 | PENDING | `<result>` | `<result>` |
| 3 | PENDING | `<result>` | `<result>` |
| 4 | PENDING | `<result>` | `<result>` |
| 5 | PENDING | `<result>` | `<result>` |
| 6 | PENDING | `<result>` | `<result>` |
| 7 | PENDING | `<result>` | `<result>` |

**Deviations:** `<approved changes and reasons>`

## 10. Final Report

- **Summary:** `<implementation summary>`
- **Files Changed:** `<actual paths>`
- **Validation:** `<commands and results>`
- **Limitations:** `<known issues>`
- **Remaining Work:** `<unfinished tasks>`
- **Commit:** `<conventional commit message>`
