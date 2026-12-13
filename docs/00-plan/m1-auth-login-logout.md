# Implementation Plan

**Task:** Implement Authentication & Authorization — FR-01, FR-02, FR-11, FR-12, FR-20, FR-21 (login/logout for Warga, Pengelola, Admin)
**Status:** APPROVED
**Created:** 2026-12-13
**Updated:** 2026-12-13

## 1. Discovery

- [x] `AGENTS.md` dan dokumentasi relevan dibaca. (tidak ada AGENTS.md; `docs/00_BRIEF.md`, `01_OVERVIEW.md`, `02_FUNCTIONAL_REQUIREMENT.md` dibaca)
- [x] Arsitektur dan konvensi proyek diperiksa.
- [x] Codebase dan reusable patterns diperiksa.
- [x] API / data contracts diperiksa jika relevan.

**Findings:**
- Relevant files: `VERSION_2/hooks/connect.php` (kosong), `VERSION_2/pages/auth/login.php`, `VERSION_2/temp/js/login.js`, `VERSION_2/pages/app/dashboard.php`, `VERSION_2/pages/admin/dashboard.php`, `VERSION_2/db/database.sql`, `VERSION_2/pages/public/{beranda,katalog,detail}.php`.
- Current behavior: belum ada autentikasi/otorisasi; login masih demo client-side (kredensial hardcoded), belum ada session, dashboard memakai data dummy/statis, link logout mengarah ke file `.html` yang tidak ada.
- Dependencies: PHP 8.1.10 dengan `PDO` + `pdo_mysql`; MySQL 8.0.30 (`C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe`).
- Limitations: database `desabaca` belum diimpor; tidak ada baris `users` (seed akun kosong); link login publik memakai ekstensi `.html`.

## 2. Task Understanding

- **Problem:** FR-01/02/11/12/20/21 mensyaratkan login & logout per role, dengan redirect warga ke `app/dashboard.php` dan pengelola/admin ke `admin/dashboard.php`, serta proteksi halaman.
- **Expected Outcome:** Login server-side tervalidasi terhadap tabel `users`, session tersimpan, logout menghapus session, dan akses lintas role ditolak/dialihkan.
- **Behavior Changes:** Form login memproses POST ke server; dashboard hanya dapat diakses role yang berhak; tombol Keluar benar-benar mengakhiri session.
- **Out of Scope:** FR-03 s.d. FR-25, wiring data dashboard nyata, redesign UI, manajemen pengguna admin.

## 3. Technical Approach

- **Selected Approach:** PHP native + PDO prepared statements + PHP session + bcrypt (`password_verify`), redirect berbasis role.
- **Architecture:** `hooks/connect.php` menyediakan `$pdo`; `hooks/auth.php` menyediakan helper session/role; login & logout sebagai endpoint di `pages/auth/`.
- **Data Flow:** POST login → query `users` by email → verifikasi password & status `aktif` → `session_regenerate_id` → simpan identitas → 302 ke dashboard role.
- **Database / API:** Seed 3 akun (warga/pengelola/admin) di `db/database.sql`; tidak ada perubahan skema.
- **UI / State:** Login menampilkan modal error dari `$error`; dashboard menampilkan identitas user login dan link logout.
- **Security:** Prepared statements, `password_verify`, pesan error generik, session cookie `HttpOnly` + `SameSite=Lax`, regenerate ID saat login, guard role pada setiap halaman terproteksi.

## 4. Scope & Constraints

**In Scope:**
- Koneksi DB, helper auth, login/logout server-side, guard role, seed akun, perbaikan link login/logout/identitas.

**Out of Scope:**
- Fitur selain FR-01/02/11/12/20/21.

**Constraints:**
- Reuse UI/pattern yang ada; perubahan minimal; tanpa dependency baru.

## 5. Implementation Phases

### Phase 1 — DB + Auth Core

**Objective:** Koneksi database dan helper autentikasi/otorisasi tersedia; akun seed siap.

**Files:**
- CREATE: `VERSION_2/hooks/auth.php`
- MODIFY: `VERSION_2/hooks/connect.php`
- MODIFY: `VERSION_2/db/database.sql`

**Tasks:**
- [x] Isi `connect.php` dengan PDO (env override, utf8mb4, exception mode).
- [x] Buat `auth.php`: session start, `current_user()`, `dashboard_for()`, `require_role()`.
- [x] Tambah seed `users` (warga/pengelola/admin) dengan hash bcrypt.
- [x] Impor `db/database.sql` ke MySQL.

**Dependencies:** MySQL berjalan.

**Validation:**
- [x] `php -l` bersih.
- [x] PDO connect + 3 baris users terbaca.

**Completion Criteria:** DB `desabaca` terimpor dengan 3 akun; helper auth dapat di-require.

### Phase 2 — Login & Logout

**Objective:** Login/logout server-side berfungsi dengan redirect role.

**Files:**
- MODIFY: `VERSION_2/pages/auth/login.php`
- CREATE: `VERSION_2/pages/auth/logout.php`
- MODIFY: `VERSION_2/pages/public/beranda.php`, `katalog.php`, `detail.php`
- DELETE: `VERSION_2/temp/js/login.js`

**Tasks:**
- [x] Tambah handler PHP di atas `login.php` (GET logged-in redirect, POST verify, redirect role).
- [x] Ganti `action="#"` → `action=""`; hapus referensi JS demo; inline JS toggle password + buka modal error.
- [x] Buat `logout.php` (destroy session + cookie, redirect login).
- [x] Perbaiki link `login.html` → `login.php` dan link kembali `.html` → `.php`.
- [x] Hapus JS demo kredensial.

**Dependencies:** Phase 1.

**Validation:**
- [x] Kredensial valid → dashboard sesuai role.
- [x] Kredensial salah / nonaktif → modal error.

**Completion Criteria:** 3 role dapat login dan logout.

### Phase 3 — Authorization Guards + Identity

**Objective:** Halaman terproteksi & menampilkan identitas user login.

**Files:**
- MODIFY: `VERSION_2/pages/app/dashboard.php`
- MODIFY: `VERSION_2/pages/admin/dashboard.php`

**Tasks:**
- [x] `require_role(['warga'])` di `app/dashboard.php` sebelum output; map identitas session.
- [x] `require_role(['pengelola','admin'])` di `admin/dashboard.php`; override identitas JS dengan user login.
- [x] Ganti link logout ke `../auth/logout.php` dan tambah tombol Keluar admin.

**Dependencies:** Phase 2.

**Validation:**
- [x] Tanpa session → redirect login.
- [x] Warga ↔ admin cross-access dialihkan ke dashboard role masing-masing.

**Completion Criteria:** Guard + identity + logout aktif di kedua dashboard.

### Phase 4 — Validation

**Objective:** Verifikasi end-to-end.

**Tasks:**
- [x] `php -l` semua file PHP yang diubah.
- [x] Jalankan `php -S localhost:8000 -t C:\laragon\www\1_WEB` dan uji login/guard/logout via HTTP.

**Validation:**
- [x] Login warga/pengelola/admin → 302 ke dashboard benar.
- [x] Guard & logout sesuai.

**Completion Criteria:** Semua alur lolos.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `VERSION_2/hooks/connect.php` | MODIFY | PDO connection | 1 |
| `VERSION_2/hooks/auth.php` | CREATE | session + role helpers | 1 |
| `VERSION_2/db/database.sql` | MODIFY | seed users | 1 |
| `VERSION_2/pages/auth/login.php` | MODIFY | server-side login | 2 |
| `VERSION_2/pages/auth/logout.php` | CREATE | logout all roles | 2 |
| `VERSION_2/pages/public/beranda.php` | MODIFY | login link fix | 2 |
| `VERSION_2/pages/public/katalog.php` | MODIFY | login link fix | 2 |
| `VERSION_2/pages/public/detail.php` | MODIFY | login link fix | 2 |
| `VERSION_2/pages/app/dashboard.php` | MODIFY | guard + identity + logout | 3 |
| `VERSION_2/pages/admin/dashboard.php` | MODIFY | guard + identity + logout | 3 |
| `VERSION_2/temp/js/login.js` | DELETE | remove fake auth | 2 |

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| DB belum diimpor / kredensial beda | login gagal | impor CLI + env override |
| Output sebelum session/header | redirect gagal | require auth sebelum HTML |
| Cross-role access | bypass otorisasi | `require_role` di tiap dashboard |
| Seed password di repo | risiko dev | dokumentasi dev-only |

**Required Checks:**
- [x] Typecheck (`php -l`)
- [ ] Lint (tidak tersedia)
- [ ] Tests (tidak ada framework)
- [x] Build (PHP native)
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
| 1 | COMPLETE | PDO connect, auth.php, seed users | DB terimpor, 3 users |
| 2 | COMPLETE | login/logout server-side, link fixes | redirect role OK |
| 3 | COMPLETE | guards + identity + logout | cross-access redirect OK |
| 4 | COMPLETE | php -l + runtime | PASS |

**Deviations:** `temp/js/login.js` dihapus karena berisi kredensial demo hardcoded.

## 10. Final Report

- **Summary:** Autentikasi server-side (PDO + session + bcrypt) dan otorisasi berbasis role untuk FR-01/02/11/12/20/21.
- **Files Changed:** lihat File Map.
- **Validation:** `php -l` bersih; login/guard/logout diuji via server lokal.
- **Limitations:** akun seed memakai password dev `password`; data dashboard masih dummy.
- **Remaining Work:** FR lainnya.
- **Commit:** `feat(auth): implement role-based login and logout`
