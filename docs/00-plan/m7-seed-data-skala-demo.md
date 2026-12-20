# Implementation Plan

**Task:** `Seed data skala demo: 50 user, 200 buku, 120 peminjaman semua status`
**Status:** `COMPLETE`
**Created:** `2026-12-20`
**Updated:** `2026-12-20`

## 1. Discovery

- [x] `AGENTS.md` dan dokumentasi relevan dibaca.
- [x] Arsitektur dan konvensi proyek diperiksa.
- [x] Codebase dan reusable patterns diperiksa.
- [x] API / data contracts diperiksa jika relevan.

**Findings:**
- Relevant files: `VERSION_2/db/database.sql`, `VERSION_2/hooks/warga.php`, `VERSION_2/hooks/pengelola.php`, `docs/03_ERD.md`
- Current behavior: seed lama 3 user, 8 buku, 5 peminjaman (diajukan, disetujui, dipinjam, dikembalikan, ditolak). Belum ada terlambat & dibatalkan.
- Bentrok existing: peminjaman `dikembalikan` tanpa baris `pengembalian`; stok `dipinjam` tidak dikurangi; tanggal hardcode Desember 2026 (busuk saat re-import).
- Dependencies: `pengaturan_sistem` (durasi 7, maks aktif 3, maks buku/transaksi 3, batas ambil 2, denda 500/hari); transisi status di `pengelola_process_loan()` & `pengelola_process_return()`.
- Limitations: tidak ada cron yang set status `terlambat`; `warga_status_info()` melabeli `dipinjam` lewat jatuh tempo sebagai Terlambat. Seed harus: dipinjam = jatuh tempo >= hari ini, terlambat = jatuh tempo < hari ini.

## 2. Task Understanding

- **Problem:** Data dummy terlalu sedikit untuk demo/PPT dan tidak menampilkan semua status peminjaman; ada data bentrok.
- **Expected Outcome:** 50 user, 200 buku, 120 peminjaman mencakup 7 status, perpustakaan tetap 1, semua relasi konsisten.
- **Behavior Changes:** seed `database.sql` saja. Tidak ada perubahan kode aplikasi/skema.
- **Out of Scope:** unduhan_buku, log_aktivitas, registrasi mandiri, perubahan UI/hooks.

## 3. Technical Approach

- **Selected Approach:** generator PHP sekali jalan di `/tmp/opencode` (mt_srand tetap, tidak masuk repo) menghasilkan SQL fragment; splice ke section seed `database.sql`. Alasan: 450+ baris insert tidak layak tulis manual; hasil akhir deterministik di SQL yang ter-commit.
- **Architecture:** satu file diubah: `VERSION_2/db/database.sql`.
- **Data Flow:** import SQL → tabel terisi → katalog/riwayat/dashboard membaca seperti biasa.
- **Database / API:** tanpa DDL. Tanggal relatif `DATE_ADD(CURDATE(), INTERVAL d DAY)` agar tidak busuk. Kode `PJM-` via `CONCAT(DATE_FORMAT(tgl_pengajuan), seq)`. Stok `tersedia` dihitung ulang di SQL akhir: `total - SUM(detail dipinjam/terlambat)`.
- **UI / State:** none.
- **Security:** password seed tetap bcrypt "password" khusus dev (pola existing).

## 4. Scope & Constraints

**In Scope:**
- Users 50 = 45 warga + 3 pengelola + 2 admin; akun dev lama dipertahankan. Status user: 44 aktif, 3 nonaktif, 3 diblokir.
- Buku 200 (8 existing + 192 generate), 8 kategori existing. Tipe: 90 fisik, 50 digital, 60 keduanya. ISBN NULL.
- Peminjaman 120: diajukan 15, disetujui 10, dibatalkan 7, ditolak 10, dipinjam 18, terlambat 10, dikembalikan 50.
- Pengembalian untuk semua dikembalikan; denda = hari_terlambat x 500.

**Out of Scope:** perubahan skema, hooks, halaman; seed unduhan/log.

**Constraints:**
- Aktif (diajukan+disetujui+dipinjam+terlambat) maks 3/user.
- User nonaktif/diblokir hanya transaksi terminal.
- Buku digital-only tidak masuk detail_peminjaman.
- Satu user tidak meminjam buku sama di dua transaksi.
- Detail per transaksi 1-2 buku, qty 1.
- Perpustakaan tetap 1 baris.

## 5. Implementation Phases

### Phase 1 — Generate & splice seed
**Objective:** section seed baru di `database.sql`.
**Files:** MODIFY `VERSION_2/db/database.sql`
**Tasks:**
- [x] Generator `/tmp/opencode/seed_gen.php` output fragment SQL.
- [x] Splice fragment menggantikan seed lama (users s.d. pengembalian), view tidak berubah.
**Validation:** fragment lolos `php -l` (generator), splice diff hanya section seed.
**Completion Criteria:** `database.sql` memuat 50 user, 200 buku, 120 peminjaman.

### Phase 2 — Import & validasi invariant
**Objective:** data konsisten di MariaDB.
**Files:** none (DB lokal)
**Tasks:**
- [x] Import `database.sql` (script PDO `/tmp/opencode/import_validate.php`).
- [x] Query validasi: jumlah per tabel, 7 status > 0, dikembalikan punya pengembalian, rumus stok cocok, aktif/user <= 3, dipinjam jatuh tempo >= hari ini, terlambat < hari ini, tidak ada digital-only di detail.
**Validation:** semua query invariant kosong/sesuai target.
**Completion Criteria:** tidak ada baris bentrok; FK/check lolos import.

### Phase 3 — Smoke UI
**Objective:** halaman kunci tampil dengan data baru.
**Tasks:**
- [x] Katalog publik (200 buku), detail, riwayat warga per tab status, dashboard pengelola, dashboard admin.
**Validation:** HTTP 200, hitungan status cocok DB.
**Completion Criteria:** smoke lolos tanpa error.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `VERSION_2/db/database.sql` | MODIFY | Seed users/buku/stok/peminjaman/pengembalian | 1 |
| `/tmp/opencode/seed_gen.php` | CREATE (sementara) | Generator fragment SQL | 1 |

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| Tanggal seed busuk saat re-import | Status dipinjam/terlambat bertukar makna | Tanggal relatif CURDATE() |
| Stok tersedia drift dari detail | Katalog tampil salah | UPDATE hitung ulang dari detail di akhir seed + query validasi |
| User >3 aktif (violates app rule) | Riwayat tidak realistis | Generator cap 3 + validasi |
| Import destruktif DROP TABLE | Data lokal hilang | Pola existing; hanya DB dev `desabaca` |

**Required Checks:**
- [x] Import bersih tanpa error FK/CHECK/UNIQUE
- [x] Query invariant Phase 2
- [x] `php -l` generator; tidak ada PHP repo yang berubah
- [x] Runtime/UI behavior (Phase 3)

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
| 1 | COMPLETE | Generator + splice ke `VERSION_2/db/database.sql` (+1195/-114) | `php -l` generator bersih; counts users=50 books=200 loans=120 |
| 2 | COMPLETE | Import 508 statement sukses | 24 query invariant PASS; `warga@` punya 6 status (aktif tepat 3) |
| 3 | COMPLETE | Smoke hooks + HTTP lerd | katalog 200, login hash OK, riwayat counts OK, guard 302 ke login |

**Deviations:** bug generator kolom `cover` kurang nilai NULL — diperbaiki sebelum import final. Import via PDO splitter, bukan mysql client (php shim jalan di container, kredensial tetap dari `.env`). Pasca-review: seed yang semula ±20% multi-buku dirapikan jadi 1 buku/pengajuan sesuai alur warga FR-08 (`warga_peminjaman_ajukan` satu `$buku_id`); import ulang detail=120, semua invariant tetap PASS.

## 10. Final Report

- **Summary:** Seed demo diperbesar: 50 user (45 warga/3 pengelola/2 admin), 200 buku (8 kategori × 25), 110 buku digital, 150 stok, 120 peminjaman semua 7 status + 50 pengembalian. Perpustakaan tetap 1. Tanggal relatif CURDATE(), stok dihitung ulang dari detail.
- **Files Changed:** `VERSION_2/db/database.sql`, `docs/00-plan/m7-seed-data-skala-demo.md`
- **Validation:** import 508 statement OK; counts perpus=1 users=50 buku=200 peminjaman=120; status diajukan15 disetujui10 dibatalkan7 ditolak10 dipinjam18 terlambat10 dikembalikan50; 24 invariant PASS (tanpa pengembalian yatim, stok cocok, aktif/user ≤3, tidak ada digital-only di detail, matematika denda cocok); smoke `katalog_buku`=200, `login(password)` OK & password salah ditolak, `warga_riwayat_counts` warga@ = 6 transaksi, admin users50/books200/loans120; HTTP `web-programming.test/VERSION_2/pages/public/katalog.php`=200, login=200, riwayat & pengelola guest=302 ke login; `php -l` bersih.
- **Limitations:** judul buku generate template (bukan katalog nyata); ISBN NULL; file digital semua menunjuk satu PDF contoh (pola existing); unduhan_buku/log_aktivitas tidak di-seed. Semua peminjaman seed 1 buku/pengajuan, sesuai UI warga saat ini.
- **Remaining Work:** -
- **Commit:** `feat(db): seed demo 50 user, 200 buku, 120 peminjaman semua status`

---
