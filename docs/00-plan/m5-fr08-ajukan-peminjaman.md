# Implementation Plan

**Task:** FR-08 — Warga mengajukan peminjaman buku fisik lewat modal di halaman detail
**Status:** `DONE`
**Created:** `2026-12-15`
**Updated:** `2026-12-15`

## 1. Discovery

- [x] `AGENTS.md` dan dokumentasi relevan dibaca.
- [x] Arsitektur dan konvensi proyek diperiksa.
- [x] Codebase dan reusable patterns diperiksa.
- [x] API / data contracts diperiksa jika relevan.

**Findings:**
- Relevant files:
  - `VERSION_2/pages/public/detail.php` — FR-05 sudah DB-backed; tombol "Ajukan Peminjaman" masih mengarah ke `../auth/login.php` untuk semua kondisi.
  - `VERSION_2/hooks/warga.php` — kosong, tempat query FR-08.
  - `VERSION_2/hooks/auth.php` — `e()`, `current_user()`, `require_role()`, `dashboard_for()`.
  - `VERSION_2/hooks/katalog.php` — pola function `snake_case` + `PDO` prepared statement yang akan diikuti.
  - `VERSION_2/pages/auth/login.php` — pola modal `<dialog>` native + Tailwind (`backdrop:`, `motion-safe:animate-[modal-in...]`, `showModal()`, tombol `[data-close]`).
  - `VERSION_2/styles/detail.css` — stylesheet halaman detail; belum punya `@keyframes modal-in`.
  - `VERSION_2/db/database.sql` — skema `peminjaman`, `detail_peminjaman`, `stok_buku`, `perpustakaan`, `log_aktivitas`, `pengaturan_sistem`, view `v_riwayat_peminjaman`.
- Current behavior: tamu dan warga login sama-sama diarahkan ke `login.php` saat menekan "Ajukan Peminjaman". Tidak ada form pengajuan, tidak ada insert ke `peminjaman`.
- Dependencies: `hooks/connect.php` (PDO), `hooks/auth.php` (session & guard), `hooks/katalog.php` (data buku untuk modal), `pengaturan_sistem` (batas peminjaman).
- Limitations:
  - `VERSION_2/index.php` masih kosong; semua halaman diakses langsung (`detail.php?id=N`).
  - Dashboard warga masih dummy; FR-09 (daftar pengajuan) belum ada.
  - Repo tidak punya mekanisme CSRF; form login juga tanpa token.

**Keputusan hasil eksplorasi:**
1. Satu buku per pengajuan, dibuka dari halaman detail. `detail_peminjaman.jumlah = 1`.
2. Stok hanya dicek saat pengajuan; `stok_buku.jumlah_tersedia` tidak diubah. Pengurangan/serah-terima milik FR-18/FR-19.
3. Perpustakaan dipilih otomatis: perpustakaan aktif pertama yang punya stok untuk buku itu; modal menampilkan nama, alamat, jam operasional.
4. Validasi server: stok > 0, tipe akses bukan `digital`, tidak ada pengajuan aktif untuk buku yang sama, jumlah peminjaman aktif < `maks_pinjaman_aktif`.
5. Setelah sukses: modal sukses berisi kode pengajuan, tetap di halaman detail.

## 2. Task Understanding

- **Problem:** Warga belum bisa mengajukan peminjaman buku fisik dari website; tombol yang ada hanya mengarah ke login tanpa alur lanjutan.
- **Expected Outcome:** Warga yang sudah login membuka modal dari halaman detail, mengirim pengajuan, mendapat kode `PJM-YYYYMMDD-NNNN`, dan baris `peminjaman` + `detail_peminjaman` + `log_aktivitas` tercatat.
- **Behavior Changes:**
  - Tamu: tombol "Ajukan Peminjaman" tetap mengarah ke `login.php`.
  - Warga: tombol membuka modal form.
  - Pengelola/admin: tombol pengajuan tidak ditampilkan (bukan aktor FR-08).
  - Buku `digital` saja atau stok 0: tombol pengajuan tidak ditampilkan.
- **Out of Scope:** FR-09 (daftar/riwayat pengajuan warga), FR-17/18/19 (pemrosesan pengelola), perubahan stok, pembatalan pengajuan oleh warga, notifikasi, upload/pengelolaan buku.

## 3. Technical Approach

- **Selected Approach:** POST ke `detail.php` sendiri dengan pola Post/Redirect/Get, logika data di `hooks/warga.php`, modal memakai `<dialog>` native seperti `login.php`. Tidak menambah dependency, tidak menambah front controller.
- **Architecture:**
  - `hooks/warga.php` — kumpulan function data FR-08 (pengaturan, ketersediaan perpustakaan, hitung aktif, cek duplikat, generator kode, insert transaksi).
  - `pages/public/detail.php` — handler POST sebelum output HTML, data modal, markup dua dialog, JS buka/tutup.
  - `styles/detail.css` — `@keyframes modal-in` dan sedikit aturan form modal.
- **Data Flow:**
  1. `GET detail.php?id=N` → data buku + perpustakaan berstok → tombol membuka modal.
  2. `POST detail.php?id=N` (`aksi=ajukan_peminjaman`) → `require_role(['warga'])` → validasi server → insert dalam transaksi → set session flash → redirect `detail.php?id=N`.
  3. `GET` hasil redirect membaca dan menghapus flash → modal sukses/gagal tampil otomatis.
- **Database / API:** tanpa perubahan skema. Insert ke `peminjaman` (`status='diajukan'`, `tanggal_pengajuan=NOW()`, `batas_ambil=NULL`), `detail_peminjaman` (`jumlah=1`), `log_aktivitas` (`aktivitas='ajukan_peminjaman'`).
- **UI / State:** `<dialog id="modal-peminjaman">` untuk form + pesan error, `<dialog id="modal-peminjaman-sukses">` untuk kode pengajuan. Fokus kembali ke tombol pemicu saat ditutup. Form berisi input `rencana_kembali` (date, wajib) + catatan opsional; durasi hari tampil live. Jika buku sama berstatus `diajukan`/`disetujui`/`dipinjam`, tombol pinjam disabled dengan label status (modal tidak dibuka).
- **Security:** guard role sebelum output, prepared statement untuk semua query, `e()` untuk semua output, POST-only, validasi ulang stok/duplikat di server (bukan hanya di UI).

**Kontrak function `hooks/warga.php`:**

| Function | Kontrak |
|---|---|
| `warga_pengaturan_peminjaman(PDO $pdo): array` | Baca `durasi_pinjam_hari`, `maks_buku_per_pinjam`, `maks_pinjaman_aktif`, `batas_ambil_hari` dari `pengaturan_sistem`; fallback default 7/3/3/2 bila baris tidak ada. |
| `warga_perpustakaan_stok(PDO $pdo, int $buku_id): ?array` | Perpustakaan `status='aktif'` pertama yang punya `stok_buku.jumlah_tersedia > 0` untuk buku itu; kolom `id, nama, alamat, jam_operasional, jumlah_tersedia`; `null` bila tidak ada. |
| `warga_peminjaman_aktif(PDO $pdo, int $user_id): int` | Jumlah `peminjaman` user dengan status `IN ('diajukan','disetujui','dipinjam')`. |
| `warga_peminjaman_duplikat(PDO $pdo, int $user_id, int $buku_id): bool` | True bila `warga_peminjaman_status_blokir()` bukan null. |
| `warga_peminjaman_status_blokir(PDO $pdo, int $user_id, int $buku_id): ?string` | Status peminjaman buku sama yang memblokir pengajuan ulang: `diajukan`/`disetujui`/`dipinjam`; `null` bila tidak ada. |
| `warga_peminjaman_kode(PDO $pdo): string` | `PJM-YYYYMMDD-NNNN`: ambil `MAX(kode_peminjaman)` hari ini, increment, `str_pad(..., 4, '0', STR_PAD_LEFT)`. |
| `warga_peminjaman_ajukan(PDO $pdo, int $user_id, int $buku_id, string $catatan = '', string $rencana_kembali = ''): array` | Return `['ok' => bool, 'kode' => ?string, 'pesan' => string]`. Validasi ulang di dalam, insert header + detail + log dalam satu transaksi, retry maksimal 3x bila `kode_peminjaman` bentrok (`23000`). |

**Aturan validasi `warga_peminjaman_ajukan()` (urutan):**
1. `rencana_kembali` wajib, format `Y-m-d`, tidak sebelum hari ini, maksimal +30 hari.
2. Buku ada dan `tipe_akses IN ('fisik','keduanya')`.
3. `warga_perpustakaan_stok()` tidak `null`.
4. `warga_peminjaman_status_blokir()` null (blokir: `diajukan`/`disetujui`/`dipinjam`).
5. `warga_peminjaman_aktif()` < `maks_peminjaman_aktif`.
6. `catatan` di-trim, dipotong maksimal 500 karakter; prefix `Rencana kembali: YYYY-MM-DD (N hari).` ditambahkan.
7. Semua gagal → `ok=false` dengan pesan Bahasa Indonesia; tidak ada baris tersimpan.

## 4. Scope & Constraints

**In Scope:**
- `hooks/warga.php` — function data FR-08.
- `pages/public/detail.php` — handler POST, data modal, markup modal, JS.
- `styles/detail.css` — keyframe dan gaya modal form.
- `AGENTS.md` — perbarui status FR-08 setelah implementasi tervalidasi.
- `docs/00-plan/m5-fr08-ajukan-peminjaman.md` — Execution Log & Final Report.

**Out of Scope:**
- Perubahan skema database atau `db/database.sql` (tidak perlu; `docs/03_ERD.md` tidak berubah).
- FR-09, FR-17, FR-18, FR-19, dashboard warga/pengelola.
- Pengurangan/penambahan `stok_buku`.
- Keranjang multi-buku, pembatalan oleh warga, notifikasi.
- Front controller/router, Composer, npm, framework test.
- Perubahan pada `login.php`, `auth.php`, `katalog.php`.

**Constraints:**
- PHP 8.5 native, PDO MySQL, prepared statement.
- Tailwind v4 CDN + CSS variables; urutan stylesheet `global.css` → `layouts.css` → `library.css` → `detail.css`.
- Teks UI dan komentar Bahasa Indonesia.
- Minimal diff; pola function mengikuti `hooks/katalog.php`, pola modal mengikuti `login.php`.

## 5. Implementation Phases

### Phase 1 — Function data FR-08

**Objective:** Semua query dan aturan FR-08 tersedia di `hooks/warga.php`, terpisah dari markup.

**Files:**
- MODIFY: `VERSION_2/hooks/warga.php`

**Tasks:**
- [x] Tulis header docblock: daftar function, keterangan FR-08, catatan prepared statement.
- [x] Implementasi `warga_pengaturan_peminjaman()` dengan fallback default.
- [x] Implementasi `warga_perpustakaan_stok()` (join `stok_buku` + `perpustakaan`, urut `jumlah_tersedia DESC, pp.id ASC`, `LIMIT 1`).
- [x] Implementasi `warga_peminjaman_aktif()` dan `warga_peminjaman_duplikat()`.
- [x] Implementasi `warga_peminjaman_kode()` dengan format `PJM-YYYYMMDD-NNNN`.
- [x] Implementasi `warga_peminjaman_ajukan()`: `beginTransaction()`, validasi berurutan, insert `peminjaman`, `detail_peminjaman`, `log_aktivitas`, `commit()`; `rollBack()` + pesan pada kegagalan; retry kode bentrok.
- [x] Pastikan `log_aktivitas` mencatat `aktivitas='ajukan_peminjaman'`, deskripsi berisi kode + judul, dan `ip_address` dari `$_SERVER['REMOTE_ADDR']` bila ada.

**Dependencies:** skema database existing (tidak ada perubahan).

**Validation:**
- [x] `php -l VERSION_2/hooks/warga.php` bersih.
- [x] Panggil function lewat `php -r` atau halaman sementara: `warga_perpustakaan_stok()` mengembalikan Perpustakaan Desa Sukamaju untuk "Negeri 5 Menara", `null` untuk "Atomic Habits".
- [x] `warga_peminjaman_ajukan()` pada user uji menghasilkan satu baris `peminjaman` + satu `detail_peminjaman` + satu `log_aktivitas`.

**Completion Criteria:** Semua function dapat dipanggil tanpa error, validasi menolak kasus stok 0 / duplikat / batas aktif, dan insert atomik.

### Phase 2 — Modal pengajuan di halaman detail

**Objective:** Warga dapat mengajukan dari `detail.php` lewat modal; tamu tetap diarahkan ke login.

**Files:**
- MODIFY: `VERSION_2/pages/public/detail.php`

**Tasks:**
- [x] Tambah `require_once __DIR__ . '/../../hooks/warga.php';` dan handler POST sebelum output HTML.
- [x] Handler POST: hanya `aksi=ajukan_peminjaman`, `require_role(['warga'])`, ambil `buku_id` (int), `catatan`, dan `rencana_kembali` dari `$_POST`, panggil `warga_peminjaman_ajukan()`, simpan flash ke `$_SESSION['flash_peminjaman']`, `header('Location: detail.php?id=' . $id)`, `exit`.
- [x] Baca dan `unset()` flash setelah data buku dimuat; siapkan `$perpus_stok` lewat `warga_perpustakaan_stok()`.
- [x] Ubah blok tombol "Ajukan Peminjaman": tamu → `<a href="../auth/login.php">`; warga → `<button type="button" data-open-peminjaman>`; role lain atau stok habis → tombol tidak dirender; status buku sama `diajukan/disetujui/dipinjam` → tombol disabled dengan label status.
- [x] Tambah `<dialog id="modal-peminjaman">`: judul, ringkasan buku (judul + penulis), info "Ambil di" (nama, alamat, jam operasional), input date `rencana_kembali` (wajib), textarea `catatan` (opsional, `maxlength="500"`), kotak error (tampil bila flash gagal), tombol Batal `[data-close]` dan Kirim.
- [x] Form modal: `method="post"` ke `detail.php?id=<?= $id ?>`, hidden `aksi=ajukan_peminjaman` dan `buku_id`.
- [x] Tambah `<dialog id="modal-peminjaman-sukses">`: kode pengajuan, status "Menunggu verifikasi pengelola", tombol Tutup.
- [x] JS IIFE: buka modal form, tutup lewat `[data-close]`/Escape/klik backdrop, fokus kembali ke tombol pemicu, disable tombol submit saat submit, hitung durasi hari live, buka modal sukses bila flash sukses, buka modal form + tampilkan pesan bila flash gagal.
- [x] Pastikan `aria-labelledby`/`aria-describedby` terpasang dan modal hanya dirender saat buku ditemukan.

**Dependencies:** Phase 1.

**Validation:**
- [x] `php -l VERSION_2/pages/public/detail.php` bersih.
- [x] Tamu membuka `detail.php?id=<Negeri 5 Menara>` → tombol mengarah ke `login.php`, tanpa modal.
- [x] Login warga → tombol membuka modal, data buku dan perpustakaan benar.
- [ ] Submit → redirect ke `detail.php?id=...`, modal sukses tampil dengan kode baru. (belum uji klik browser; logic PRG+flash terpasang)
- [ ] Refresh halaman hasil redirect → tidak ada pengajuan ganda. (belum uji browser; PRG+duplikat server ada)
- [x] Buku yang sudah aktif (status blokir) → tombol disabled berlabel status, modal form tidak dibuka.
- [x] Login pengelola/admin → tombol pengajuan tidak ada, tombol share tetap berfungsi.

**Completion Criteria:** Alur FR-08 berjalan end-to-end untuk warga dan tidak mengubah perilaku tamu maupun role lain.

### Phase 3 — Gaya modal, dokumentasi, dan validasi akhir

**Objective:** Modal konsisten dengan tema dan status proyek terdokumentasi.

**Files:**
- MODIFY: `VERSION_2/styles/detail.css`
- MODIFY: `AGENTS.md`
- MODIFY: `docs/00-plan/m5-fr08-ajukan-peminjaman.md`

**Tasks:**
- [x] Tambah `@keyframes modal-in` (form modal pakai class Tailwind existing; tidak perlu class `.peminjaman-form` terpisah).
- [x] Cek mode gelap: gunakan token `--card`, `--border`, `--muted-foreground`, `--destructive`.
- [x] Perbarui bagian "Status Functional Requirement" di `AGENTS.md`: FR-08 terimplementasi dengan catatan stok tidak dikurangi.
- [x] Isi Execution Log dan Final Report plan ini (termasuk follow-up).

**Dependencies:** Phase 2.

**Validation:**
- [x] `find VERSION_2 -name '*.php' -print0 | xargs -0 -n1 php -l` bersih.
- [ ] Modal tampil benar di viewport 360px dan desktop; tidak ada horizontal scroll. (belum uji browser manual)
- [ ] Escape, klik backdrop, dan tombol Batal menutup modal; fokus kembali ke tombol pemicu. (belum uji browser manual; handler JS terpasang)
- [x] `docs/03_ERD.md` tidak berubah karena tidak ada perubahan skema.

**Completion Criteria:** Tampilan modal rapi di terang/gelap dan mobile, dokumentasi status FR-08 diperbarui.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `VERSION_2/hooks/warga.php` | MODIFY | Function data FR-08: pengaturan, stok perpustakaan, aktif, duplikat, kode, insert transaksi | 1 |
| `VERSION_2/pages/public/detail.php` | MODIFY | Handler POST/PRG, tombol kondisional, dua modal, JS | 2 |
| `VERSION_2/styles/detail.css` | MODIFY | `@keyframes modal-in` dan gaya form modal | 3 |
| `AGENTS.md` | MODIFY | Status FR-08 | 3 |
| `docs/00-plan/m5-fr08-ajukan-peminjaman.md` | MODIFY | Execution Log & Final Report | 3 |

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| Seed `warga@desabaca.id` sudah punya 3 peminjaman aktif (diajukan, disetujui, dipinjam) | Jalur sukses tidak bisa diuji dengan akun seed | Uji batas aktif dengan akun seed; uji sukses dengan warga kedua atau ubah status satu baris seed secara lokal. Jangan ubah `db/database.sql` di scope ini. |
| Stok tidak direservasi | Dua warga bisa mengajukan eksemplar terakhir | Dicatat sebagai keputusan; FR-18 wajib cek ulang stok saat menyetujui. |
| `kode_peminjaman` bentrok saat pengajuan bersamaan | Insert gagal | Retry maksimal 3x pada SQLSTATE `23000`, lalu pesan "Coba lagi". |
| Double submit / refresh | Dua pengajuan identik | PRG + cek duplikat di server. |
| `require_role()` redirect untuk POST | Pengajuan tamu tidak pernah tersimpan | Tombol tamu tetap link login; handler tetap memanggil guard sebelum output. |
| Buku `digital` saja atau stok 0 | Tombol pengajuan membingungkan | Tombol tidak dirender bila `$tipe === 'digital'` atau `$perpus_stok === null`. |
| Tidak ada CSRF token di repo | Form bisa dipicu lintas situs | Dicatat sebagai risiko repo-wide; di luar scope, perlu perubahan terpisah. |
| `catatan` terlalu panjang | Data tidak rapi | `maxlength="500"` di UI + `mb_substr` di server. |
| Modal `<dialog>` di browser lama | Modal tidak tampil | `<dialog>` didukung semua browser modern; tidak perlu polyfill. |
| `batas_ambil` NULL saat diajukan | Warga tidak tahu batas ambil | Pengelola mengisi saat menyetujui (FR-18); modal hanya menampilkan status "Menunggu verifikasi pengelola". |

**Required Checks:**
- [x] Typecheck — tidak ada (PHP native).
- [x] Lint — `php -l` untuk file yang diubah (dan seluruh `VERSION_2/**/*.php`).
- [ ] Tests — tidak ada test framework; uji manual HTTP browser belum dilakukan.
- [x] Build — tidak ada build step.
- [x] Runtime / UI behavior (parsial) — harness CLI: tamu/warga/pengelola/admin + status blokir. Browser/mobile manual belum.
- [x] Security / authorization — guard role, prepared statement, `e()`, POST-only, validasi server.

## 8. Definition of Done

- [x] All approved phases completed.
- [x] Implementation follows approved scope (+ follow-up user tercatat di Deviations).
- [x] Relevant validations pass (lint + smoke/harness; browser manual tertunda).
- [x] No unauthorized changes.
- [x] Existing architecture is preserved.
- [x] Documentation updated if necessary.

## 9. Execution Log

| Phase | Status | Actual Changes | Validation |
|---|---|---|---|
| 1 | DONE | Tambah `VERSION_2/hooks/warga.php`: `warga_pengaturan_peminjaman()`, `warga_perpustakaan_stok()`, `warga_peminjaman_aktif()`, `warga_peminjaman_duplikat()`, `warga_peminjaman_kode()`, `warga_peminjaman_ajukan()` (validasi + transaksi insert `peminjaman`/`detail_peminjaman`/`log_aktivitas`, retry kode `23000`). | `php -l` bersih; smoke PHP: stok/perpus OK, limit/duplikat/digital ditolak, ajukan sukses menghasilkan kode+baris+log (data uji dibersihkan). |
| 2 | DONE | Ubah `VERSION_2/pages/public/detail.php`: POST `aksi=ajukan_peminjaman` + `require_role(['warga'])` + flash PRG redirect; tombol kondisional (tamu link login, warga modal, pengelola/admin tidak tampil, buku digital/stok kosong tidak tampil); modal form + modal sukses; JS buka/tutup/focus/disable submit. | `php -l` bersih; render harness CLI: guest dapat link login tanpa modal, warga dapat trigger+modal+nama perpustakaan, pengelola/admin tanpa tombol, buku digital-only tanpa tombol. |
| 3 | DONE | Tambah `@keyframes modal-in` di `VERSION_2/styles/detail.css`; update status FR-08 di `AGENTS.md`. | `find VERSION_2 -name '*.php' -print0 | xargs -0 -n1 php -l` bersih; skema DB tidak berubah. |

**Deviations:**
- Tidak ada perubahan skema/ERD.
- Follow-up user (setelah implementasi awal): tambah input `rencana_kembali` (date) + validasi server + hitung durasi; tanpa kolom DB baru, disimpan sebagai prefix `catatan`.
- Follow-up user: tombol pinjam diblokir per status buku sama (`diajukan` = "Pengajuan Sedang Diproses", `disetujui` = "Peminjaman Disetujui", `dipinjam` = "Buku Dipinjam"; status lain boleh ajukan). Server-side ikut dibatasi ke status blokir ini.
- Tes sukses fungsi dilakukan dengan user sementara lalu dibersihkan (seed warga sudah punya 3 peminjaman aktif).
- Server HTTP `php -S` tidak bisa dibind di lingkungan uji CLI ini; perilaku render diverifikasi lewat harness PHP CLI (`include` dengan session/GET simulasi).

## 10. Final Report

- **Summary:** FR-08 terimplementasi. Warga login dapat ajukan peminjaman buku fisik dari `detail.php` lewat modal; data tersimpan atomik (`peminjaman` + `detail_peminjaman` + `log_aktivitas`) dengan kode `PJM-YYYYMMDD-NNNN`. Stok tidak dikurangi. Form mewajibkan rencana tanggal kembali (maks 30 hari, durasi tampil live). Tombol pinjam dikunci per status buku sama (`diajukan`/`disetujui`/`dipinjam`).
- **Files Changed:** `VERSION_2/hooks/warga.php`, `VERSION_2/pages/public/detail.php`, `VERSION_2/styles/detail.css`, `AGENTS.md`, `docs/00-plan/m5-fr08-ajukan-peminjaman.md`.
- **Validation:** `php -l` semua file PHP VERSION_2 bersih. Smoke function: tanggal invalid/lampau/>30 hari ditolak; limit/duplikat/digital-only ditolak; ajukan sukses tercatat lalu dibersihkan. Render harness: tamu->login link, warga->modal+trigger, pengelola/admin->tanpa tombol, digital-only->tanpa tombol, status blokir (diajukan/disetujui/dipinjam) tampil label disabled, status lain aktif.
- **Limitations:** Stok tidak direservasi saat pengajuan (by design; FR-18 cek ulang). Tidak ada token CSRF (risiko repo-wide, pola existing). Rencana kembali disimpan sebagai prefix catatan (tanpa kolom DB). `php -S` bind tidak bisa diuji di lingkungan ini; butuh uji HTTP manual di browser/lerd.
- **Remaining Work:** FR-09 riwayat/pembatalan warga, FR-17/18/19 pemrosesan pengelola, mekanisme CSRF repo-wide.
- **Commit:** `255ecba` (`feat(peminjaman): ajukan peminjaman buku fisik dari detail (FR-08)`). PR: https://github.com/fjrfthrrhmn/WEB-PROGRAMMING/pull/5
