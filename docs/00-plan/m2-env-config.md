# Implementation Plan

**Task:** Add `.env.example` for DB config with a minimal env loader (seed users stay in `db/database.sql`)
**Status:** APPROVED
**Created:** 2026-12-13
**Updated:** 2026-12-13

## 1. Discovery

- [x] `AGENTS.md` dan dokumentasi relevan dibaca. (tidak ada AGENTS.md)
- [x] Arsitektur dan konvensi proyek diperiksa.
- [x] Codebase dan reusable patterns diperiksa.
- [x] API / data contracts diperiksa jika relevan.

**Findings:**
- Relevant files: `VERSION_2/hooks/connect.php`, `VERSION_2/db/database.sql`.
- Current behavior: `connect.php` reads `getenv('DB_*')` but no `.env` loader exists; seed users are hardcoded in `database.sql`.
- Dependencies: PHP `parse_ini_file` (stdlib).
- Limitations: no `.env`, no `.gitignore`.

## 2. Task Understanding

- **Problem:** Butuh template konfigurasi DB yang bisa dipakai tanpa commit kredensial.
- **Expected Outcome:** `.env.example` tersedia, `.env` dibaca otomatis, `.env` di-ignore git.
- **Behavior Changes:** Kredensial DB dapat diatur lewat `.env` (OS env tetap menang). Seed users tetap dari `database.sql`.
- **Out of Scope:** Env-driven seed users, dependency dotenv, per-environment files.

## 3. Technical Approach

- **Selected Approach:** Loader stdlib `parse_ini_file` di `connect.php`; `putenv` hanya bila env belum diset.
- **Architecture:** `hooks/connect.php` tetap satu-satunya titik koneksi.
- **Data Flow:** `.env` → `putenv` → `getenv` → DSN PDO.
- **Database / API:** Tambah `DB_PORT` (default 3306). Tidak ada perubahan skema/seed.
- **UI / State:** Tidak ada.
- **Security:** `.env` di-ignore git; `.htaccess` menolak akses web ke `.env` (Apache/Laragon).

## 4. Scope & Constraints

**In Scope:**
- `.env.example`, `.gitignore`, `.htaccess`, loader + `DB_PORT` di `connect.php`.

**Out of Scope:**
- Seed script, perubahan `database.sql`, dependency baru.

**Constraints:**
- Minimal, stdlib, tanpa mengubah arsitektur.

## 5. Implementation Phases

### Phase 1 — Env config

**Objective:** `.env` terbaca dan aman.

**Files:**
- CREATE: `VERSION_2/.env.example`, `VERSION_2/.gitignore`, `VERSION_2/.htaccess`
- MODIFY: `VERSION_2/hooks/connect.php`

**Tasks:**
- [x] Buat `.env.example` (DB saja).
- [x] Buat `.gitignore` (`.env`).
- [x] Buat `.htaccess` (deny `.env`).
- [x] Tambah loader + `DB_PORT` di `connect.php`.

**Dependencies:** none.

**Validation:**
- [x] `php -l hooks/connect.php`.
- [x] `.env` terbaca; login smoke test lolos.
- [x] `.env` ter-ignore git.

**Completion Criteria:** Konfigurasi DB via `.env` berfungsi dan aman.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `VERSION_2/.env.example` | CREATE | template DB | 1 |
| `VERSION_2/.gitignore` | CREATE | ignore `.env` | 1 |
| `VERSION_2/.htaccess` | CREATE | deny `.env` | 1 |
| `VERSION_2/hooks/connect.php` | MODIFY | loader + port | 1 |

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| `.env` ter-commit | kebocoran kredensial | `.gitignore` + `.env.example` saja |
| `.env` diakses via web | kebocoran | `.htaccess` deny (Apache) |
| `parse_ini_file` gagal | config default dipakai | `?: []` fallback |

**Required Checks:**
- [x] Typecheck (`php -l`)
- [x] Runtime / UI behavior
- [x] Security / authorization

## 8. Definition of Done

- [x] `.env.example` ada dan `.env` terbaca.
- [x] `.env` tidak masuk git.
- [x] Login tetap berfungsi.

## 9. Execution Log

| Phase | Status | Actual Changes | Validation |
|---|---|---|---|
| 1 | COMPLETE | 3 file baru + loader | PASS |

## 10. Final Report

- **Summary:** `.env.example` + loader DB minimal.
- **Files Changed:** lihat File Map.
- **Validation:** `php -l`, runtime login, git ignore.
- **Limitations:** `.htaccess` hanya berlaku di Apache; built-in server tidak.
- **Remaining Work:** none.
- **Commit:** `chore(config): add .env.example and env loader`
