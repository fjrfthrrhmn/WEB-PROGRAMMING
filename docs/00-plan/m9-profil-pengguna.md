# Implementation Plan

**Task:** `Profil pengguna: ubah data diri, ganti password (tidak boleh sama dengan password sekarang), dan foto profil privat maks 2 MB`
**Status:** `COMPLETE`
**Created:** `2026-12-22`
**Updated:** `2026-12-22`

## 1. Discovery

- [x] `AGENTS.md` dan dokumentasi relevan dibaca.
- [x] Arsitektur dan konvensi proyek diperiksa.
- [x] Codebase dan reusable patterns diperiksa.
- [x] API / data contracts diperiksa jika relevan.

**Findings:**
- Relevant files: `VERSION_2/hooks/auth.php`, `VERSION_2/hooks/admin.php`, `VERSION_2/hooks/pengelola.php`, `VERSION_2/hooks/warga.php`, `VERSION_2/pages/app/riwayat.php`, `VERSION_2/pages/public/ebook.php`, `VERSION_2/pages/pengelola/dashboard.php`, `VERSION_2/pages/admin/dashboard.php`, `VERSION_2/partials/navbar.php`, `VERSION_2/db/database.sql`, `VERSION_2/.htaccess`, `docs/02_FUNCTIONAL_REQUIREMENT.md`.
- Current behavior: tidak ada halaman profil dan tidak ada FR profil/ganti password mandiri (`docs/02_FUNCTIONAL_REQUIREMENT.md` lompat FR-09 ke FR-11; FR-10 kosong). User hanya bisa diubah admin lewat FR-24 (`hooks/admin.php`). Kolom `users` (`database.sql:86-109`): `nama_lengkap`, `email` (UNIQUE), `password` hash, `nik` CHAR(16) UNIQUE NULL, `no_telepon` VARCHAR(20) NULL, `alamat` TEXT NULL, `foto_profil` VARCHAR(255) NULL — `foto_profil` belum dibaca/ditulis kode mana pun.
- Session: `login()` di `hooks/auth.php:111-133` hanya menyimpan `id`, `nama_lengkap`, `email`, `role` ke `$_SESSION['user']`. Navbar (`partials/navbar.php:42-45`) menampilkan inisial dari nama di session, jadi perubahan profil wajib sinkron session.
- Password: hash hanya ada di DB. Validasi existing hanya minimal 6 karakter di `admin_normalize_user_input()` (`hooks/admin.php:197`). Tidak ada handler upload di seluruh repo (`$_FILES`/`move_uploaded_file` kosong); cover buku kini ketik path manual di form pengelola (`pages/pengelola/dashboard.php:893`).
- Reusable patterns: POST/PRG + flash session di `pages/app/riwayat.php:18-34`; halaman app memuat `partials/navbar.php` (riwayat.php:99); cek email unik milik id lain di `hooks/admin.php:265`; CSRF token hanya ada sebagai duplikat `admin_csrf_token()` (`hooks/admin.php:51`) dan `pengelola_csrf_token()` (`hooks/pengelola.php:19`), halaman warga belum memakai CSRF; audit `log_aktivitas` kolom `(user_id, aktivitas, deskripsi, ip_address)` di `hooks/warga.php:268-276`; file privat diakses lewat controller + jail `realpath()` di `pages/public/ebook.php:47`; akses langsung `storages/` dideny via `.htaccess` (Apache) dan override nginx lerd (catatan AGENTS.md).
- Dependencies: `hooks/auth.php` (session, guard, `$pdo` global), `hooks/connect.php` tidak disentuh, tabel `users` dan `log_aktivitas` existing, `partials/navbar.php` dipakai halaman publik dan app.
- Limitations: environment lokal `upload_max_filesize`/`post_max_size` 64M, `gd` dan `fileinfo` tersedia; produksi bisa berbeda sehingga `UPLOAD_ERR_INI_SIZE` perlu pesan khusus. PHP session native tanpa registry sesi: sesi perangkat lain tidak bisa dimatikan dari server.

## 2. Task Understanding

- **Problem:** Pengguna yang login (semua role) tidak bisa mengubah data dirinya, mengganti password secara mandiri, maupun memasang foto profil. Satu-satunya jalan sekarang lewat admin (FR-24), dan tidak ada larangan memakai kembali password yang sama saat password (kelak) diganti.
- **Expected Outcome:** Satu halaman profil untuk semua role login berisi tiga form terpisah: (1) data diri — `nama_lengkap`, `email`, `no_telepon`, `alamat`; (2) ganti password — wajib password sekarang benar, baru minimal 8 karakter, konfirmasi sama, dan baru != password sekarang; (3) foto profil privat — jpeg/png/webp saja, maks 2 MB, file asli disimpan, hanya milik user login yang bisa mengakses, tampil di navbar menggantikan inisial.
- **Behavior Changes:** Menu dropdown navbar semua user login mendapat item Profil; header dashboard pengelola dan admin mendapat link Profil. Sesudah update data diri, navbar langsung menampilkan nama/email baru tanpa login ulang. Sesudah ganti password, user tetap login di sesi aktif (ID sesi di-regenerate), password lama tidak bisa dipakai login, password sama persis dengan sebelumnya ditolak. Sesudah ganti foto, avatar navbar dan halaman profil menampilkan foto baru; foto lama terhapus dari disk.
- **Out of Scope:** `nik` tidak ditampilkan dan tidak bisa diedit (keputusan user); `role`, `status`, `perpustakaan_id` tidak bisa diubah sendiri; tombol hapus foto (hanya ganti); re-encode/resize/strip EXIF (file asli disimpan apa adanya, keputusan user); format gif; riwayat password lama (hanya cek != password sekarang); verifikasi email baru; mematikan sesi perangkat lain; flow lupa/reset password tamu; perubahan skema DB/`docs/03_ERD.md`; penomoran FR baru di `docs/02_FUNCTIONAL_REQUIREMENT.md`.

## 3. Technical Approach

- **Selected Approach:** Hook data baru `VERSION_2/hooks/profil.php` (fungsi terima `PDO`, return `['ok' => bool, 'message' => string]`, pola `hooks/admin.php`), halaman baru `VERSION_2/pages/app/profil.php` memakai POST/PRG + flash session ala `pages/app/riwayat.php`, dan endpoint serve foto baru `VERSION_2/pages/app/foto-profil.php` meniru jail `ebook.php` tetapi tanpa parameter id (hanya foto milik sesi login, sehingga tidak ada permukaan IDOR). Helper CSRF baru berprefix `auth_` di `hooks/auth.php` agar tidak menabrak `admin_*`/`pengelola_*` dan tidak menjadi copy ketiga tanpa rumah.
- **Architecture:**
  - `profil_ambil(PDO $pdo, int $userId): ?array` — SELECT `id, nama_lengkap, email, no_telepon, alamat, foto_profil, role, status` by id. `nik` sengaja tidak diambil.
  - `profil_update(PDO $pdo, int $userId, array $input): array` — trim & validasi: nama wajib, email `strtolower` + `FILTER_VALIDATE_EMAIL` + unik untuk id lain (pola `hooks/admin.php:265`), `no_telepon` maks 20 karakter (kosong = NULL), `alamat` trim (kosong = NULL). UPDATE prepared statement, `id` hanya dari session, tidak pernah dari input.
  - `profil_ganti_password(PDO $pdo, int $userId, string $lama, string $baru, string $konfirmasi): array` — urutan cek: konfirmasi sama, panjang baru >= 8, `password_verify($lama, $hash)` benar, `password_verify($baru, $hash)` salah (sama dengan sekarang = tolak). Sukses: UPDATE `password = password_hash($baru, PASSWORD_DEFAULT)` + INSERT `log_aktivitas` pola `hooks/warga.php:268` (aktivitas `ganti_password`).
  - `profil_ganti_foto(PDO $pdo, int $userId, array $file): array` — terima entri `$_FILES['foto']`: map error code ke pesan Bahasa Indonesia (`UPLOAD_ERR_INI_SIZE`/`UPLOAD_ERR_FORM_SIZE` menjadi pesan jelas soal batas server/2 MB, `UPLOAD_ERR_PARTIAL` ditolak); `is_uploaded_file`; size 0 ditolak, size > 2097152 (2*1024*1024) ditolak; `finfo_file` MIME wajib dalam peta `{image/jpeg: jpg, image/png: png, image/webp: webp}` dan ekstensi diambil dari peta ini (nama & ekstensi asli dibuang); nama tujuan `profil_<userId>_<bin2hex(random_bytes(16))>.<ext>` di `VERSION_2/storages/profil/`; `move_uploaded_file`; UPDATE `foto_profil = 'storages/profil/<nama>'` dalam try/catch — gagal DB = unlink file baru; sukses = unlink foto lama setelah `realpath()`-nya lolos jail folder profil.
  - `auth_csrf_token(): string` / `auth_verify_csrf(?string $token): bool` di `hooks/auth.php`, pola sama dengan `admin_csrf_token()` (`hash_equals`).
- **Data Flow:** GET `profil.php` -> `require_role()` (semua role login; tamu redirect login) -> `profil_ambil()` -> render 3 form (semua POST berisi token CSRF) -> POST `aksi=profil|password|foto` -> verifikasi CSRF -> panggil fungsi hook -> simpan hasil ke `$_SESSION['flash_profil']` -> redirect ke `profil.php` (PRG). Handler sukses: `profil` menyinkron `$_SESSION['user']['nama_lengkap'/'email']`; `password` memanggil `session_regenerate_id(true)`; `foto` menyinkron `$_SESSION['user']['foto_profil']`. Foto ditampilkan via GET `foto-profil.php` -> `require_role()` -> baca `foto_profil` segar dari DB by id session -> jail `realpath()` ke `storages/profil/` -> header `Content-Type` dari MIME hasil `finfo`, `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-cache` -> `readfile()`.
- **Database / API:** tanpa perubahan skema/DDL. Menulis `users.nama_lengkap/email/no_telepon/alamat/password/foto_profil/updated_at` (otomatis) dan INSERT `log_aktivitas` untuk ganti password. Nilai `foto_profil` disimpan relatif terhadap root `VERSION_2/` (pola sama dengan `buku.cover` dan `buku_digital.file_path`).
- **UI / State:**
  - `pages/app/profil.php`: layout halaman app existing, muat `partials/navbar.php` seperti riwayat. Form data diri: nama, email (editable), no telepon, alamat; tanpa field NIK sama sekali. Form password: password sekarang, baru, konfirmasi (`autocomplete="current-password"` / `"new-password"`). Form foto: input file `accept="image/jpeg,image/png,image/webp"` + teks batas 2 MB; pratinjau foto sekarang bila ada; tanpa tombol hapus. Semua output dinamis lewat `e()`; flash sukses/gagal dari session.
  - `partials/navbar.php`: item menu Profil untuk semua user login (desktop dropdown + menu seluler, pola `$di_app` existing untuk URL); blok avatar menampilkan `<img src="...foto-profil.php">` bila `foto_profil` di session terisi, selain itu fallback inisial existing.
  - Link Profil di header `pages/pengelola/dashboard.php` (dekat tombol Keluar) dan `pages/admin/dashboard.php` (dekat tombol logout) menuju `../app/profil.php`.
- **Security:** guard `require_role()` sebelum output; semua query prepared statement dengan `id` dari session; CSRF di ketiga form POST; password tidak pernah dibandingkan plaintext — selalu `password_verify` ke hash DB; alasan gagal password lama generik (tidak membocorkan beda "password salah" vs lain); upload tidak mempercayai nama ekstensi/mime dari part klien — hanya `finfo_file` + peta MIME-ke-ekstensi, nama file acak, folder deny akses langsung (`.htaccess` di `storages/profil/` + override nginx lerd existing), serve hanya foto milik sendiri dengan `nosniff`; tidak ada file yang dieksekusi PHP karena ekstensi akhir selalu dari peta gambar.

## 4. Scope & Constraints

**In Scope:**
- `hooks/profil.php` baru: `profil_ambil`, `profil_update`, `profil_ganti_password`, `profil_ganti_foto`.
- Helper CSRF `auth_csrf_token`/`auth_verify_csrf` di `hooks/auth.php`; `login()` menambah kolom `foto_profil` ke SELECT dan ke array session.
- Halaman `pages/app/profil.php` (3 form, POST/PRG, flash) dan endpoint privat `pages/app/foto-profil.php`.
- Folder `VERSION_2/storages/profil/` dengan `.htaccess` deny all dan `.gitkeep`; isi terupload diabaikan git via `VERSION_2/.gitignore`.
- Navbar: item Profil semua role + avatar foto; link Profil di dashboard pengelola dan admin.
- Samakan minimal password admin menjadi 8 di `hooks/admin.php` (satu baris validasi + pesan) agar konsisten dengan password baru profil.
- Update `AGENTS.md` (alur request & status FR profil/foto, catatan deny `storages/profil/`).

**Out of Scope:**
- `nik` tampil/edit; ubah `role`/`status`/`perpustakaan_id` oleh diri sendiri; hapus foto; kompresi/resize/strip EXIF; gif/bmp; riwayat password; verifikasi email; logout paksa sesi lain; lupa password; skema DB/`docs/03_ERD.md`/`docs/02_FUNCTIONAL_REQUIREMENT.md`; refactor helper CSRF admin/pengelola; halaman lain di luar File Map.

**Constraints:**
- PHP 8.5 native, tanpa framework/Composer/build step/package.json; Tailwind CDN + CSS existing; `declare(strict_types=1);` di file baru; komentar & teks UI Bahasa Indonesia; output dinamis wajib `e()`; query wajib prepared statement.
- Maks foto tepat 2*1024*1024 byte di sisi server (cek klien hanya UX); MIME whitelist jpeg/png/webp via `finfo_file`.
- Jangan mengubah `docs/TEMPLATE.PLAN.md`; jangan menambah dependency; file asli disimpan tanpa re-encode (EXIF apa adanya — keputusan sadar user, dicatat di Risks).

## 5. Implementation Phases

### Phase 1 — Fondasi hook dan CSRF

**Objective:** Logika profil, ganti password, dan validasi foto teruji di level fungsi sebelum ada halaman.

**Files:**
- CREATE: `VERSION_2/hooks/profil.php`
- MODIFY: `VERSION_2/hooks/auth.php`

**Tasks:**
- [x] Tambah `auth_csrf_token()` dan `auth_verify_csrf()` di `hooks/auth.php` (pola `admin_csrf_token`, `hash_equals`).
- [x] `login()`: tambah `foto_profil` pada SELECT dan pada array `$_SESSION['user']`.
- [x] Tulis `profil_ambil()`, `profil_update()` (email unik id lain, no telepon maks 20, alamat kosong = NULL), `profil_ganti_password()` (cek konfirmasi, >= 8, verify lama, tolak baru == lama via `password_verify($baru, $hash)`, INSERT `log_aktivitas`) di `hooks/profil.php`.
- [x] Samakan minimal password admin menjadi 8 di `admin_normalize_user_input()` (`hooks/admin.php:197`).

**Dependencies:** tidak ada.

**Validation:**
- [x] `php -l VERSION_2/hooks/profil.php VERSION_2/hooks/auth.php VERSION_2/hooks/admin.php` bersih.
- [x] Panggil fungsi via CLI terhadap DB dev: update profil tersimpan; email duplikat ditolak; ganti password dengan lama salah / baru < 8 / konfirmasi beda / baru == lama ditolak; baru valid diterima dan password lama gagal `password_verify` sesudahnya.

**Completion Criteria:** Keempat perilaku fungsi terverifikasi via CLI; belum ada perubahan tampilan.

### Phase 2 — Folder privat dan endpoint foto

**Objective:** File foto hanya bisa diakses user login pemiliknya, bukan lewat URL statis.

**Files:**
- CREATE: `VERSION_2/storages/profil/.htaccess`, `VERSION_2/storages/profil/.gitkeep`
- CREATE: `VERSION_2/pages/app/foto-profil.php`
- MODIFY: `VERSION_2/.gitignore`

**Tasks:**
- [x] `.htaccess` berisi deny all untuk folder; `.gitignore` mengabaikan isi `storages/profil/` selain `.htaccess`/`.gitkeep`.
- [x] `foto-profil.php`: `require_role()` tanpa argumen; tanpa parameter id; 404 bila `foto_profil` kosong, file hilang, atau `realpath()` di luar `storages/profil/`; header MIME dari `finfo`, `nosniff`, `Cache-Control: private, no-cache`; `readfile()`.

**Dependencies:** Phase 1 (kolom `foto_profil` di session tidak wajib di endpoint; endpoint membaca DB segar).

**Validation:**
- [x] `php -l VERSION_2/pages/app/foto-profil.php` bersih.
- [x] Taruh file uji di `storages/profil/`: GET langsung path file = 403 di lerd/Apache; GET `foto-profil.php` tanpa login redirect login; dengan login sebagai pemilik = 200 dengan Content-Type gambar; user lain tetap hanya bisa melihat fotonya sendiri (tidak ada jalan meminta foto orang lain).

**Completion Criteria:** Tidak ada jalur akses foto selain endpoint terautentikasi.

### Phase 3 — Halaman profil dan upload foto

**Objective:** User bisa mengubah data diri, password, dan foto dari satu halaman dengan pola POST/PRG existing.

**Files:**
- CREATE: `VERSION_2/pages/app/profil.php`
- MODIFY: `VERSION_2/hooks/profil.php` (tambah `profil_ganti_foto()`)

**Tasks:**
- [x] `profil.php`: guard `require_role()` sebelum output; muat navbar partial; dispatch POST berdasarkan `aksi` (`profil`, `password`, `foto`) sesudah `auth_verify_csrf()`; hasil ke `$_SESSION['flash_profil']` lalu redirect PRG.
- [x] Form data diri (nama, email, no telepon, alamat — tanpa NIK) memanggil `profil_update()`; sukses menyinkron session nama/email.
- [x] Form password memanggil `profil_ganti_password()`; sukses memanggil `session_regenerate_id(true)`.
- [x] `profil_ganti_foto()`: map error code upload, `is_uploaded_file`, size 0 / > 2097152 ditolak, `finfo_file` whitelist jpeg/png/webp ke ekstensi peta, nama acak, `move_uploaded_file`, UPDATE try/catch dengan unlink file baru bila gagal, unlink foto lama (jail realpath) bila sukses. Form foto tanpa input file = tidak berubah. Sukses menyinkron session `foto_profil`.
- [x] Form foto `enctype="multipart/form-data"`, `accept` jpeg/png/webp, teks batas 2 MB, pratinjau foto sekarang dari endpoint Phase 2.

**Dependencies:** Phase 1, Phase 2.

**Validation:**
- [x] `php -l VERSION_2/pages/app/profil.php VERSION_2/hooks/profil.php` bersih.
- [x] Uji HTTP lerd semua role: update data diri tampil di navbar tanpa login ulang; email duplikat ditolak dengan flash; password lama salah, konfirmasi beda, < 8 karakter, dan sama dengan sekarang masing-masing ditolak; password baru valid = login pakai baru bisa, lama tidak; foto > 2 MB ditolak; file teks di-rename `.jpg` (gagal cek MIME) ditolak; png/webp valid tampil; foto lama hilang dari disk sesudah ganti; POST tanpa token CSRF ditolak tanpa perubahan; tamu GET profil redirect login.

**Completion Criteria:** Ketiga form bekerja end-to-end untuk warga, pengelola, admin.

### Phase 4 — Integrasi navbar, dashboard, dan dokumentasi

**Objective:** Profil terjangkau dari semua area dan tercatat di dokumentasi proyek.

**Files:**
- MODIFY: `VERSION_2/partials/navbar.php`
- MODIFY: `VERSION_2/pages/pengelola/dashboard.php`
- MODIFY: `VERSION_2/pages/admin/dashboard.php`
- MODIFY: `AGENTS.md`

**Tasks:**
- [x] Navbar: item Profil di dropdown desktop dan menu seluler untuk semua user login (URL pola `$di_app` existing); avatar = `<img>` foto bila `foto_profil` session terisi, fallback inisial bila tidak (termasuk sesi lama sebelum login ulang).
- [x] Tambah link Profil di header dashboard pengelola (dekat Keluar) dan admin (dekat logout) ke `../app/profil.php`.
- [x] Update `AGENTS.md`: alur request profil/password/foto, status fitur, catatan deny `storages/profil/` (termasuk batas `php -S`).

**Dependencies:** Phase 3.

**Validation:**
- [x] `php -l` bersih untuk ketiga file PHP yang diubah.
- [x] Klik navigasi dari beranda/katalog (publik), riwayat (app), dashboard pengelola, dashboard admin selalu sampai ke `profil.php`; avatar foto tampil di navbar halaman publik & app; user tanpa foto tetap melihat inisial.

**Completion Criteria:** Semua titik masuk terhubung; AGENTS.md mencerminkan perilaku aktual.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `VERSION_2/hooks/profil.php` | CREATE | `profil_ambil`, `profil_update`, `profil_ganti_password`, `profil_ganti_foto` | 1, 3 |
| `VERSION_2/hooks/auth.php` | MODIFY | CSRF `auth_*`; `login()` SELECT + session `foto_profil` | 1 |
| `VERSION_2/hooks/admin.php` | MODIFY | Minimal password admin 6 menjadi 8 | 1 |
| `VERSION_2/storages/profil/.htaccess` | CREATE | Deny akses langsung Apache | 2 |
| `VERSION_2/storages/profil/.gitkeep` | CREATE | Folder ter-commit | 2 |
| `VERSION_2/.gitignore` | MODIFY | Abaikan file terupload di `storages/profil/` | 2 |
| `VERSION_2/pages/app/foto-profil.php` | CREATE | Serve foto privat milik sesi login (jail realpath) | 2 |
| `VERSION_2/pages/app/profil.php` | CREATE | Halaman profil: form data diri, password, foto (POST/PRG) | 3 |
| `VERSION_2/partials/navbar.php` | MODIFY | Menu Profil semua role; avatar foto/inisial | 4 |
| `VERSION_2/pages/pengelola/dashboard.php` | MODIFY | Link Profil di header | 4 |
| `VERSION_2/pages/admin/dashboard.php` | MODIFY | Link Profil di header | 4 |
| `AGENTS.md` | MODIFY | Catat alur & status fitur profil | 4 |

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| File asli berisi EXIF/GPS dari ponsel (tanpa re-encode, keputusan user) | Metadata lokasi ikut tersimpan & tersaji ke pemilik | Dicatat sadar; upgrade path bila diperlukan: re-encode GD (sudah tersedia) di `profil_ganti_foto()` |
| Server produksi `upload_max_filesize` < 2 MB | Foto sah tetap ditolak PHP sebelum kode jalan | Pesan khusus `UPLOAD_ERR_INI_SIZE`; validasi lokal 64M lolos |
| `php -S` menyajikan file statis langsung | URL file `storages/profil/` bisa diakses tanpa login di server dev itu (sama seperti ebook) | Nama acak 128-bit sulit ditebak; lerd/Apache tetap deny; keterbatasan dicatat di AGENTS.md |
| Crash di antara `move_uploaded_file` dan UPDATE | File yatim di disk | try/catch UPDATE = unlink file baru; foto lama hanya dihapus sesudah UPDATE sukses |
| Browser cache avatar lama sesudah ganti foto | Foto baru tak langsung terlihat | `Cache-Control: private, no-cache` di endpoint |
| Sesi perangkat lain tetap valid sesudah ganti password | Perangkat dengan sesi lama tetap login | Keterbatasan PHP session native tanpa registry; sesi aktif di-regenerate; butuh tabel sesi bila kelak diinginkan |
| Email diganti tanpa verifikasi alamat baru | Login berikutnya memakai email baru; tautan akun bergantung ketepatan input | Cek format + unik id lain; perubahan dicatat lewat flash; verifikasi email di luar scope |
| Sesi login lama (sebelum rilis) belum punya `foto_profil` di session | Avatar jatuh ke inisial sampai login ulang | Akses session memakai fallback null-safe di navbar & sinkron sesudah ganti foto |

**Required Checks:**
- [x] Typecheck (N/A — PHP native tanpa typechecker; `php -l` sebagai gantinya)
- [x] Lint (N/A — tidak ada linter di repo; `php -l` sebagai gantinya)
- [x] Tests (tidak ada test suite; validasi CLI fungsi Phase 1 + uji HTTP Phase 3)
- [x] Build (N/A — tanpa build step)
- [x] Runtime / UI behavior
- [x] Security / authorization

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
| 1 | DONE | `VERSION_2/hooks/profil.php` baru (`profil_ambil` tanpa `nik`, `profil_update`, `profil_ganti_password`); `auth_csrf_token`/`auth_verify_csrf` + `foto_profil` di `login()` (`VERSION_2/hooks/auth.php`); minimal password admin 6→8 (`VERSION_2/hooks/admin.php`) | `php -l` bersih; CLI 16/16 PASS (update tersimpan, email duplikat & telepon >20 ditolak, password lama salah/<8/konfirmasi beda/baru==lama ditolak, ganti valid + `log_aktivitas`, kode error upload terpetakan); akun dev direstore |
| 2 | DONE | `VERSION_2/storages/profil/.htaccess` + `.gitkeep`, `VERSION_2/.gitignore`, endpoint `VERSION_2/pages/app/foto-profil.php` (tanpa parameter id, jail `realpath()`, `finfo`, `nosniff`, `Cache-Control: private, no-cache`) | `php -l` bersih; HTTP lerd: tamu 302 ke login, pemilik 200 `image/png` + `nosniff`, akses statis langsung file 403 |
| 3 | DONE | `VERSION_2/pages/app/profil.php` (3 form POST/PRG + CSRF, sinkron session, regenerate ID sesi sesudah ganti password) + `profil_ganti_foto()` di `hooks/profil.php` (finfo whitelist jpeg/png/webp, maks tepat 2.097.152 byte, nama acak, unlink aman) | `php -l` bersih; HTTP lerd semua role lolos: update tampil di navbar tanpa login ulang, email duplikat/flash password ditolak sesuai kasus, password baru bisa login & lama tidak, foto >2 MB & teks-renamed-`.jpg` ditolak, PNG/WebP valid, foto lama terhapus, POST tanpa CSRF tak mengubah data, tamu redirect login |
| 4 | DONE | Navbar: menu Profil semua role (desktop + seluler) & avatar foto/inisial (`VERSION_2/partials/navbar.php`); link Profil di dashboard pengelola & admin; `AGENTS.md` (alur request, status profil, catatan deny `storages/profil/`) | `php -l` seluruh `VERSION_2` bersih; navigasi beranda/riwayat/dashboard pengelola/admin sampai ke `profil.php`; avatar foto tampil, tanpa foto tetap inisial |

**Deviations:** Pasca-selesai atas permintaan user: (1) form foto profil disatukan ke form Data Diri (satu submit multipart; foto opsional, hanya diproses bila file dipilih) — section Foto Profil terpisah dihapus; (2) dua pill Data Diri/Ubah Password mengganti panel form lewat JS DOM (tab awal server-side dari `?tab=`/flash PRG); pratinjau + input foto profil berada di dalam panel Data Diri — di bawah judul "Data Diri" dan di atas input nama (klarifikasi user: bukan section terpisah di atas halaman) — dengan pratinjau file terpilih langsung berubah. Eksekusi di branch `feat/profil-pengguna` tanpa worktree lokal, sesuai permintaan user (bukan worktree lerd). Token CSRF profil memakai kunci session `auth_csrf_token` yang terpisah dari `csrf_token` admin agar tidak saling menimpa (tetap pola `hash_equals` yang sama). Uji HTTP memakai situs lerd yang sudah ada (`web-programming.test/VERSION_2`) karena `php -S` lokal berjalan di container lerd.

## 10. Final Report

- **Summary:** Halaman profil satu untuk semua role login: ubah data diri (nama, email unik, telepon maks 20, alamat; tanpa NIK), ganti password mandiri (lama wajib benar via `password_verify`, baru ≥ 8 dan ≠ lama, audit `log_aktivitas`, sesi aktif tetap login), dan foto profil privat (JPEG/PNG/WebP via `finfo_file`, maks 2 MB, nama acak, hanya pemilik yang bisa mengakses lewat endpoint terautentikasi, tampil sebagai avatar navbar). Ditambah CSRF `auth_*`, sinkronisasi session, menu/link Profil di navbar & dashboard pengelola/admin, dan minimal password admin disamakan menjadi 8. Tanpa perubahan skema DB.
- **Files Changed:** `VERSION_2/hooks/profil.php` (baru), `VERSION_2/hooks/auth.php`, `VERSION_2/hooks/admin.php`, `VERSION_2/storages/profil/.htaccess` (baru), `VERSION_2/storages/profil/.gitkeep` (baru), `VERSION_2/.gitignore`, `VERSION_2/pages/app/foto-profil.php` (baru), `VERSION_2/pages/app/profil.php` (baru), `VERSION_2/partials/navbar.php`, `VERSION_2/pages/pengelola/dashboard.php`, `VERSION_2/pages/admin/dashboard.php`, `AGENTS.md`, plan ini.
- **Validation:** `find VERSION_2 -name '*.php' -print0 | xargs -0 -n1 php -l` bersih. CLI: 16/16 assert lolos. HTTP lerd (`web-programming.test/VERSION_2`, cookies per role): seluruh skenario Fase 2–4 lolos, termasuk tamu 302, CSRF, duplikat email, semua kasus password, foto >2 MB/palsu/PNG/WebP, rotasi foto (lama terhapus), deny statis 403, avatar navbar, link dashboard pengelola/admin. Akun dev warga direstore persis semula sesudah uji (nama, telepon, hash password, `foto_profil`, log uji dibersihkan).
- **Limitations:** Foto asli disimpan tanpa re-encode sehingga EXIF/GPS ikut tersimpan (keputusan sadar, upgrade path: re-encode GD di `profil_ganti_foto()`). Server dengan `upload_max_filesize` < 2 MB menolak foto sah (pesan khusus `UPLOAD_ERR_INI_SIZE` sudah ada). Di `php -S` file `storages/profil/` tetap bisa diakses statis langsung (lerd/Apache deny). Sesi perangkat lain tidak dimatikan sesudah ganti password (PHP session native tanpa registry).
- **Remaining Work:** Tidak ada dari plan ini. Di luar scope: FR-08, FR-13 s.d. FR-19, FR-23 s.d. FR-26/28/29, hapus foto, verifikasi email.
- **Commit:** `feat(profil): ubah data diri, ganti password, dan foto profil privat` di branch `feat/profil-pengguna`
