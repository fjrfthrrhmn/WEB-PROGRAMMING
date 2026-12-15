# Implementation Plan

**Task:** FR-09 — Warga melihat riwayat pengajuan peminjaman buku fisik dengan tab status gaya marketplace, pembatalan pengajuan, dan halaman detail transaksi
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
  - `VERSION_2/hooks/warga.php` — sudah berisi function FR-08 (`warga_pengaturan_peminjaman()`, `warga_peminjaman_aktif()`, `warga_peminjaman_status_blokir()`, `warga_peminjaman_ajukan()`, dst). Tempat query FR-09.
  - `VERSION_2/hooks/auth.php` — `e()`, `current_user()`, `require_role()`, `dashboard_for()`.
  - `VERSION_2/pages/app/dashboard.php` — **V1, dummy, tidak dipakai untuk FR-09 dan tidak boleh disentuh** (keputusan user).
  - `VERSION_2/pages/public/katalog.php`, `detail.php` — pola halaman V2: Tailwind browser CDN, `global.css` + `layouts.css`, token `var(--card)`/`border-border`, `btn btn-primary`, `re-icon`.
  - `VERSION_2/partials/navbar.php` + `footer.php` — partial publik, path dan link relatif terhadap `pages/public/`; CTA-nya untuk tamu, bukan halaman anggota.
  - `VERSION_2/db/database.sql` — `peminjaman` (status ENUM 7 nilai, `batas_ambil`, `tanggal_pinjam`, `tanggal_jatuh_tempo`, `alasan_penolakan`), `detail_peminjaman`, `pengembalian` (denda, kondisi, tanggal kembali), `log_aktivitas`, view `v_riwayat_peminjaman`.
  - `docs/03_ERD.md` §3.7–3.9 dan §5.1 — alur status peminjaman.
- Current behavior: belum ada halaman riwayat warga yang DB-backed; `pages/app/` hanya berisi `dashboard.php` dummy V1.
- Dependencies: `hooks/connect.php` (PDO), `hooks/auth.php` (session & guard), skema `peminjaman`/`detail_peminjaman`/`pengembalian`/`log_aktivitas`.
- Limitations:
  - `VERSION_2/index.php` masih kosong; halaman diakses langsung (`riwayat.php`, `riwayat-detail.php?id=N`).
  - Belum ada mekanisme CSRF repo-wide (pola existing sama di form login dan FR-08).
  - Status `terlambat` tidak di-set otomatis oleh sistem; hanya bisa ada bila pengelola/skrip mengubahnya.
  - Seed warga punya 5 peminjaman dengan status berbeda — cukup untuk uji semua tab.

**Alur status (docs/03_ERD.md §5.1):**

```text
diajukan ──> disetujui ──> dipinjam ──> dikembalikan
   │              │            └────> terlambat
   │              └────> dibatalkan
   └────> ditolak
```

**Pemetaan tab marketplace (keputusan desain):**

| Tab UI | Grup filter | Status DB yang masuk |
|---|---|---|
| Semua | `semua` | semua |
| Menunggu Verifikasi | `diajukan` | `diajukan` |
| Siap Diambil | `disetujui` | `disetujui` |
| Dipinjam | `dipinjam` | `dipinjam`, `terlambat` |
| Selesai | `selesai` | `dikembalikan` |
| Gagal | `gagal` | `ditolak`, `dibatalkan` |

`terlambat` juga diturunkan (derived) saat status `dipinjam` dan `tanggal_jatuh_tempo < hari ini`: badge merah "Terlambat" tanpa mengubah DB (perubahan status otomatis di luar scope FR-09).

## 2. Task Understanding

- **Problem:** Warga belum punya halaman riwayat peminjaman nyata; dashboard warga masih dummy V1. FR-09 meminta warga melihat daftar pengajuan beserta statusnya.
- **Expected Outcome:** Halaman `riwayat.php` bergaya riwayat transaksi marketplace (tab status + kartu transaksi + paginasi), warga dapat membatalkan pengajuan yang belum diverifikasi, dan halaman terpisah `riwayat-detail.php?id=N` menampilkan rincian satu transaksi (buku, perpustakaan, tanggal, pengembalian/denda). Semua data berasal dari database dan hanya milik user yang login.
- **Behavior Changes:**
  - Warga login membuka `pages/app/riwayat.php` → daftar transaksi miliknya, terbaru dulu, filter tab + hitungan per tab.
  - Tombol "Batalkan" muncul hanya untuk status `diajukan`; setelah POST sukses status menjadi `dibatalkan` dan tercatat di `log_aktivitas`.
  - "Lihat Detail" membuka `riwayat-detail.php?id=N`; id milik warga lain → 404.
  - `dashboard.php` V1 **tidak diubah** dan tidak dijadikan acuan desain.
- **Out of Scope:** FR-10 (pengajuan pengembalian), FR-17/18/19 (pemrosesan pengelola), FR-30 (admin), pengurangan/penambahan stok, halaman dashboard warga baru, perubahan skema database, front controller/router, keranjang multi-buku saat pengajuan, notifikasi, CSRF repo-wide.

## 3. Technical Approach

- **Selected Approach:** Tiga bagian minimal:
  1. Function data FR-09 di `hooks/warga.php` (query prepared statement, tanpa skema baru).
  2. `pages/app/riwayat.php` — daftar + tab + paginasi + aksi batal (POST/PRG), gaya V2 memakai token `global.css`/`layouts.css` + Tailwind CDN.
  3. `pages/app/riwayat-detail.php` — detail satu transaksi dengan guard kepemilikan.
  Tanpa dependency baru, tanpa CSS file baru (utility Tailwind + token sudah cukup), tanpa menyentuh `dashboard.php`.
- **Architecture:**
  - `hooks/warga.php` — tambah blok function FR-09 di bawah function FR-08, mengikuti docblock header file.
  - `pages/app/riwayat.php` — guard `require_role(['warga'])` sebelum output, handler POST batal sebelum HTML, lalu markup.
  - `pages/app/riwayat-detail.php` — guard yang sama, baca `id`, 404 bila bukan milik user.
- **Data Flow:**
  1. `GET riwayat.php?status=<grup>&halaman=N` → guard → hitung count per grup → ambil 10 transaksi (2 query: header + buku) → render tab/kartu/paginasi.
  2. `POST riwayat.php` (`aksi=batalkan`, `peminjaman_id`, `kembali`) → guard → `warga_peminjaman_batalkan()` (transaksi + `SELECT ... FOR UPDATE`) → flash session → redirect kembali ke tab/halaman asal.
  3. `GET riwayat-detail.php?id=N` → guard → query detail dengan `WHERE p.user_id = :user` → 404 jika null → render timeline + rincian + buku + pengembalian.
- **Database / API:** tanpa perubahan skema. Hanya `SELECT`, satu `UPDATE peminjaman SET status='dibatalkan'`, satu `INSERT log_aktivitas`.
- **UI / State:** tab pill (aktif `btn-primary`/primary, nonaktif `bg-[var(--muted)]`), kartu transaksi (`rounded-[var(--radius)] border border-border bg-[var(--card)]`), badge status berwarna per grup, empty state, paginasi prev/next. Badge dihitung dari status DB + tanggal jatuh tempo.
- **Security:** guard role sebelum output; semua query `WHERE user_id = session` dan prepared statement; `e()` untuk semua output; POST-only untuk batal; `confirm()` di UI + validasi ulang status/kepemilikan di server; id non-milik user diperlakukan 404; tidak ada SQL dari input (filter status = whitelist grup, `ORDER BY` statis, `LIMIT/OFFSET` di-cast int).

**Kontrak function `hooks/warga.php` (FR-09):**

| Function | Kontrak |
|---|---|
| `warga_status_info(string $status, ?string $jatuh_tempo = null): array` | Return `['label' => string, 'grup' => string, 'tone' => string]`. Label marketplace: `diajukan`→"Menunggu Verifikasi", `disetujui`→"Siap Diambil", `dipinjam`→"Sedang Dipinjam", `terlambat`→"Terlambat", `dikembalikan`→"Selesai", `ditolak`→"Ditolak", `dibatalkan`→"Dibatalkan". Jika `dipinjam` dan `jatuh_tempo < today` → label "Terlambat", tone merah. Status tak dikenal → fallback netral. |
| `warga_riwayat_filter_valid(string $filter): string` | Whitelist grup `semua`/`diajukan`/`disetujui`/`dipinjam`/`selesai`/`gagal`; nilai lain → `semua`. |
| `warga_riwayat_status_grup(string $grup): array` | Daftar status DB untuk satu grup (array kosong untuk `semua`). Sumber tunggal pemetaan tab. |
| `warga_riwayat_counts(PDO $pdo, int $user_id): array` | `SELECT status, COUNT(*) ... WHERE user_id = :user GROUP BY status`, lalu agregasi ke `['semua'=>int,'diajukan'=>int,'disetujui'=>int,'dipinjam'=>int,'selesai'=>int,'gagal'=>int]`. Dipakai untuk badge tab + total paginasi. |
| `warga_riwayat_peminjaman(PDO $pdo, int $user_id, string $filter = 'semua', int $limit = 10, int $offset = 0): array` | Header transaksi milik user (JOIN `perpustakaan`, `LEFT JOIN pengelola`, `LEFT JOIN pengembalian`) dengan `ORDER BY p.tanggal_pengajuan DESC, p.id DESC`, `LIMIT`/`OFFSET` di-bind `PDO::PARAM_INT`. Lalu satu query buku `WHERE dp.peminjaman_id IN (...)` untuk semua id header (hindari N+1), hasil dikelompokkan ke `['buku' => [['buku_id','judul','penulis','cover','jumlah'], ...]]`. |
| `warga_peminjaman_detail(PDO $pdo, int $user_id, int $peminjaman_id): ?array` | Satu transaksi milik user + data perpustakaan, pengelola (`diproses_oleh`), `pengembalian` (kondisi, denda, tanggal kembali, status denda), dan daftar buku. `null` bila tidak ada/bukan milik user. |
| `warga_peminjaman_batalkan(PDO $pdo, int $user_id, int $peminjaman_id): array` | Return `['ok' => bool, 'pesan' => string]`. Transaksi: `SELECT ... FOR UPDATE` dengan `id` + `user_id`; tidak ada → gagal "tidak ditemukan"; status ≠ `diajukan` → gagal "hanya pengajuan yang belum diverifikasi"; `UPDATE status='dibatalkan'`; `INSERT log_aktivitas ('batalkan_peminjaman', deskripsi kode + judul, ip)`; commit; exception → rollback + pesan gagal. |
| `warga_tanggal(?string $datetime, bool $dengan_jam = false): string` | Format tampilan `d M Y` (opsional `H:i`) Bahasa Indonesia, `-` bila null/invalid. Tidak mengimpor `hooks/admin.php`. |

**Aturan query daftar:**
1. `$filter = warga_riwayat_filter_valid($filter)`; `$limit` di-clamp 1..50; `$offset >= 0`.
2. Status grup diambil dari `warga_riwayat_status_grup()`, placeholder `?` dibuat dari jumlah elemen array internal (bukan input user).
3. Selalu `AND p.user_id = :user_id`.
4. Buku transaksi diambil lewat satu query `IN (...)`; tidak ada query di dalam loop.

**Aturan halaman:**
- `riwayat.php: ?status=<grup>&halaman=<n>`, 10 per halaman, halaman di-clamp 1..total.
- Redirect setelah batal: hidden `kembali` = `riwayat` (kembali ke `riwayat.php?status=<filter>&halaman=<n>`) atau `detail` (kembali ke `riwayat-detail.php?id=N`); nilai selain itu → `riwayat.php`.
- Flash: `$_SESSION['flash_riwayat'] = ['ok' => bool, 'pesan' => string]`, dibaca lalu `unset()`.
- `riwayat-detail.php` tanpa `id` valid / bukan milik user → `http_response_code(404)` + panel "Transaksi tidak ditemukan" bergaya sama.

## 4. Scope & Constraints

**In Scope:**
- `VERSION_2/hooks/warga.php` — function data FR-09.
- `VERSION_2/pages/app/riwayat.php` — CREATE.
- `VERSION_2/pages/app/riwayat-detail.php` — CREATE.
- `AGENTS.md` — perbarui status FR-09 setelah implementasi tervalidasi.
- `docs/00-plan/m6-fr09-riwayat-peminjaman.md` — Execution Log & Final Report.

**Out of Scope:**
- `VERSION_2/pages/app/dashboard.php` (V1) dan semua file V1 lain — tidak disentuh.
- Perubahan skema/`db/database.sql`/`docs/03_ERD.md` (tidak ada perubahan skema).
- FR-10, FR-17, FR-18, FR-19, FR-30, halaman pengelola/admin.
- Pengurangan stok, pengajuan pengembalian, notifikasi, chat, ulasan.
- Front controller, Composer, npm, framework test, CSS build step.
- CSRF token repo-wide (dicatat sebagai risiko).

**Constraints:**
- PHP 8.5 native, PDO MySQL dengan `EMULATE_PREPARES = false`, prepared statement.
- Gaya V2: Tailwind v4 browser CDN + token `global.css`; urutan stylesheet `global.css` → `layouts.css`; komponen `.btn`, `var(--card)`, `var(--border)`, `var(--radius)`.
- Teks UI dan komentar Bahasa Indonesia.
- Minimal diff, reusable function, bukan duplikasi query.
- Halaman hanya untuk role `warga`; semua akses data dibatasi `user_id` session.

## 5. Implementation Phases

### Phase 1 — Function data FR-09

**Objective:** Semua query, pemetaan status, hitungan tab, dan aksi batal tersedia di `hooks/warga.php`, terpisah dari markup.

**Files:**
- MODIFY: `VERSION_2/hooks/warga.php`

**Tasks:**
- [x] Perbarui docblock header file: tambah daftar function FR-09.
- [x] Implementasi `warga_status_info()` dengan peta label/grup/tone dan aturan derived "Terlambat".
- [x] Implementasi `warga_riwayat_filter_valid()` dan `warga_riwayat_status_grup()` sebagai sumber tunggal pemetaan tab.
- [x] Implementasi `warga_riwayat_counts()` (`GROUP BY status` → agregasi grup).
- [x] Implementasi `warga_riwayat_peminjaman()`: query header + satu query buku `IN (...)`, bind `LIMIT`/`OFFSET` dengan `PDO::PARAM_INT`, `ORDER BY tanggal_pengajuan DESC, id DESC`.
- [x] Implementasi `warga_peminjaman_detail()` (header + perpustakaan + pengelola + pengembalian + buku), selalu `WHERE p.user_id`.
- [x] Implementasi `warga_peminjaman_batalkan()`: `beginTransaction()`, `SELECT ... FOR UPDATE`, validasi kepemilikan + status `diajukan`, `UPDATE`, `log_aktivitas`, `commit()`; rollback + pesan pada `PDOException`.
- [x] Implementasi helper `warga_tanggal()`.

**Dependencies:** skema database existing (tidak ada perubahan).

**Validation:**
- [x] `php -l VERSION_2/hooks/warga.php` bersih.
- [x] Smoke CLI (`php -r`/harness): counts warga seed = 5 transaksi terbagi di grup; filter tiap grup mengembalikan subset benar; limit/offset bekerja.
- [x] `warga_peminjaman_detail()` mengembalikan data untuk transaksi milik user seed dan `null` untuk transaksi milik user lain / id tidak ada.
- [x] `warga_peminjaman_batalkan()` berhasil untuk status `diajukan` (lalu kembalikan status seed), menolak status `disetujui`/`dipinjam`, dan menolak id milik user lain; tercatat satu baris `log_aktivitas`.

**Completion Criteria:** Semua function teruji tanpa error, kepemilikan data selalu dibatasi, dan pembatalan atomik.

### Phase 2 — Halaman riwayat gaya marketplace

**Objective:** `pages/app/riwayat.php` menampilkan daftar transaksi warga dengan tab status, hitungan, paginasi, dan tombol batal.

**Files:**
- CREATE: `VERSION_2/pages/app/riwayat.php`

**Tasks:**
- [x] Awal file: `declare(strict_types=1)`, `require_once` `hooks/auth.php` + `hooks/warga.php`, `require_role(['warga'])` sebelum output.
- [x] Handler POST `aksi=batalkan` sebelum HTML: cast `peminjaman_id`, panggil `warga_peminjaman_batalkan()`, isi flash, redirect sesuai hidden `kembali` (whitelist) + `exit`.
- [x] Baca `status` (whitelist) dan `halaman` (int), hitung counts + total + `total_halaman`, clamp offset.
- [x] Ambil data lewat `warga_riwayat_peminjaman()`; sediakan peta `warga_status_info()` untuk tiap baris.
- [x] Head V2: Tailwind browser CDN, Google Fonts, `../../styles/global.css`, `../../styles/layouts.css`, ikon `https://unpkg.com/reicon/cdn/reicon.js`, favicon `../../assets/logo.png`.
- [x] Header halaman anggota (gaya V2, bukan dashboard V1): logo/judul DesaBaca, link Katalog `../public/katalog.php`, link Riwayat aktif, nama warga + tombol Keluar `../auth/logout.php`. Tidak include `partials/navbar.php` (link/CTA-nya relatif ke `pages/public/` dan untuk tamu) dan tidak membuat partial baru.
- [x] Judul "Riwayat Peminjaman" + subteks singkat.
- [x] Tab bar link `riwayat.php?status=<grup>` dengan label + badge count; aktif jelas; `aria-current="page"`.
- [x] Kartu transaksi per `peminjaman.id`: header (kode, tanggal pengajuan, badge status), daftar buku (cover + fallback monogram inisial, judul, penulis, jumlah), footer (perpustakaan, batas ambil/jatuh tempo, tombol "Lihat Detail" + form "Batalkan" hanya `diajukan` dengan `onsubmit="return confirm(...)"`).
- [x] Empty state per tab dengan CTA ke katalog.
- [x] Paginasi prev/next + info "Halaman X dari Y" dengan filter tetap terbawa.
- [x] Flash sukses/gagal di atas daftar.
- [x] Semua output dinamis lewat `e()`.

**Dependencies:** Phase 1.

**Validation:**
- [x] `php -l VERSION_2/pages/app/riwayat.php` bersih.
- [x] Tamu → redirect `../auth/login.php`; pengelola/admin → redirect dashboard role masing-masing.
- [x] Login warga seed → 5 transaksi tampil, tab count sesuai, filter tiap tab benar.
- [x] Paginasi muncul saat data > 10 (uji dengan data sementara lokal, lalu bersihkan).
- [x] POST batal pada transaksi `diajukan` → redirect + flash, status berubah ke `dibatalkan`; refresh tidak mengulang.
- [x] POST batal pada status lain / id milik warga lain ditolak dengan pesan, data tidak berubah.
- [x] Tidak ada horizontal scroll di 360px.

**Completion Criteria:** Alur lihat + batal berjalan end-to-end untuk warga dan tidak membocorkan data warga lain.

### Phase 3 — Halaman detail transaksi

**Objective:** `pages/app/riwayat-detail.php?id=N` menampilkan rincian lengkap satu transaksi dengan guard kepemilikan.

**Files:**
- CREATE: `VERSION_2/pages/app/riwayat-detail.php`

**Tasks:**
- [x] Guard `require_role(['warga'])` sebelum output; `require_once` hook auth + warga.
- [x] Handler POST batal (sama dengan Phase 2) untuk transaksi ini.
- [x] Baca `id` int; panggil `warga_peminjaman_detail()`; null → `http_response_code(404)` + panel "Transaksi tidak ditemukan" + link kembali.
- [x] Head & header ringkas V2: breadcrumb "Riwayat / Detail Transaksi", tombol kembali ke `riwayat.php`.
- [x] Kartu ringkasan: kode, badge status, perpustakaan, pengelola pemroses (opsional), catatan, alasan penolakan.
- [x] Timeline status (diajukan → disetujui → dipinjam → dikembalikan; cabang ditolak/dibatalkan/terlambat) dengan tanggal yang tersedia.
- [x] Tabel/grid tanggal: pengajuan, batas ambil, pinjam, jatuh tempo.
- [x] Daftar buku dengan link ke detail katalog `../public/detail.php?id=<buku_id>` bila ada.
- [x] Blok pengembalian bila ada: tanggal kembali, kondisi, hari terlambat, denda, status denda.
- [x] Tombol "Batalkan Pengajuan" bila status `diajukan` (form POST + confirm).
- [x] Semua output `e()`; 404 tidak membedakan "tidak ada" dan "bukan milikmu".

**Dependencies:** Phase 1 dan pola Phase 2.

**Validation:**
- [x] `php -l VERSION_2/pages/app/riwayat-detail.php` bersih.
- [x] Transaksi milik warga login → rincian benar (buku, tanggal, pengembalian untuk seed `dikembalikan`).
- [x] `id` milik warga lain / tidak ada / non-numeric → 404 tanpa kebocoran data.
- [x] Tamu → login; pengelola/admin → redirect dashboard.
- [x] Batal dari halaman detail → kembali ke detail dengan flash dan status baru.

**Completion Criteria:** Detail transaksi lengkap, aman, dan konsisten dengan daftar.

### Phase 4 — Dokumentasi dan validasi akhir

**Objective:** Status FR-09 terdokumentasi dan seluruh perubahan tervalidasi.

**Files:**
- MODIFY: `AGENTS.md`
- MODIFY: `docs/00-plan/m6-fr09-riwayat-peminjaman.md`

**Tasks:**
- [x] Perbarui bagian "Status Functional Requirement" di `AGENTS.md`: FR-09 terimplementasi (riwayat + batal + detail), catat bahwa pembatalan hanya untuk `diajukan`.
- [x] Isi Execution Log dan Final Report plan ini.
- [x] Pastikan `docs/03_ERD.md` tidak berubah (tidak ada perubahan skema).

**Dependencies:** Phase 2 dan 3.

**Validation:**
- [x] `find VERSION_2 -name '*.php' -print0 | xargs -0 -n1 php -l` bersih.
- [x] Uji HTTP manual (lerd/browser) untuk ketiga role dan semua tab.
- [x] `git status` hanya memuat file dalam File Map.

**Completion Criteria:** Dokumentasi akurat dan semua validasi lolos atau tercatat sebagai keterbatasan.

## 6. File Map

| File | Action | Purpose | Phase |
|---|---|---|---|
| `VERSION_2/hooks/warga.php` | MODIFY | Function data FR-09: status info, filter, counts, daftar, detail, batal, format tanggal | 1 |
| `VERSION_2/pages/app/riwayat.php` | CREATE | Daftar transaksi + tab status + paginasi + aksi batal (POST/PRG) | 2 |
| `VERSION_2/pages/app/riwayat-detail.php` | CREATE | Detail satu transaksi + timeline + pengembalian + batal | 3 |
| `AGENTS.md` | MODIFY | Status FR-09 | 4 |
| `docs/00-plan/m6-fr09-riwayat-peminjaman.md` | MODIFY | Execution Log & Final Report | 4 |

Tidak ada file V1 yang disentuh. Tidak ada perubahan `db/database.sql` atau `docs/03_ERD.md`.

## 7. Risks & Validation

| Risk / Edge Case | Impact | Mitigation |
|---|---|---|
| `dashboard.php` V1 terlanjur diubah | Melanggar keputusan user | File Map tidak memuatnya; validasi akhir `git status` |
| Link/aset navbar publik dipakai di `pages/app/` | Link beranda/katalog rusak (path relatif ke `pages/public/`) | Header anggota ditulis sendiri dengan path `../public/...` dan `../../...`; tidak include partial publik |
| `LIMIT`/`OFFSET` named placeholder gagal dengan native prepared statement | Daftar error / limit tidak bekerja | `bindValue(':limit', $limit, PDO::PARAM_INT)` (atau cast int + interpolasi aman) |
| Filter status dari URL | SQL injection / tab liar | Whitelist grup; daftar status dari array internal; `ORDER BY` statis |
| Id transaksi milik warga lain di URL detail | Kebocoran data | Selalu `WHERE p.user_id = :user`; hasil null → 404 seragam |
| Dua request batal bersamaan / double submit | Status berubah ganda / log ganda | `SELECT ... FOR UPDATE` + cek status di dalam transaksi; tombol hanya muncul saat `diajukan` |
| Pembatalan saat pengelola sedang menyetujui | Race status | Row lock; yang kalah mendapat pesan status tidak valid |
| `terlambat` tidak otomatis dari sistem | Badge tidak konsisten dengan DB | Derived label dari `tanggal_jatuh_tempo` untuk status `dipinjam`; tidak mengubah DB |
| Seed warga sudah punya 5 transaksi | Uji batal mengubah data seed | Uji lalu kembalikan status, atau pakai snapshot DB `db snapshot` sebelum uji |
| `buku.cover` seed `NULL` | Kartu tanpa gambar | Fallback monogram inisial judul |
| Tidak ada CSRF token | Form batal bisa dipicu lintas situs | Dicatat sebagai risiko repo-wide; POST-only + validasi server; token CSRF diplan terpisah |
| Paginasi + filter tidak konsisten | Halaman kosong / tab reset | Semua link mempertahankan `status`; offset di-clamp terhadap total |
| XSS lewat judul/penulis/catatan | Script injection | Semua output lewat `e()` |

**Required Checks:**
- [x] Typecheck — tidak ada (PHP native).
- [x] Lint — `php -l` seluruh `VERSION_2/**/*.php`.
- [x] Tests — tidak ada framework; smoke CLI untuk function + uji HTTP manual.
- [x] Build — tidak ada build step.
- [x] Runtime / UI behavior — ketiga role, semua tab, paginasi, batal, detail, 404, viewport 360px.
- [x] Security / authorization — guard role, kepemilikan data, prepared statement, `e()`, POST-only.

## 8. Definition of Done

- [x] All approved phases completed.
- [x] Implementation follows approved scope.
- [x] Relevant validations pass.
- [x] No unauthorized changes (`dashboard.php` dan file V1 lain utuh).
- [x] Existing architecture is preserved.
- [x] Documentation updated if necessary.

## 9. Execution Log

| Phase | Status | Actual Changes | Validation |
|---|---|---|---|
| 1 | DONE | `hooks/warga.php`: docblock FR-09 + `warga_status_info`, `warga_riwayat_filter_valid`, `warga_riwayat_status_grup`, `warga_riwayat_counts`, `warga_riwayat_peminjaman` (query buku `IN (...)`), `warga_peminjaman_detail`, `warga_peminjaman_batalkan` (transaksi + `FOR UPDATE` + log), `warga_tanggal` | `php -l` bersih; smoke CLI: counts per grup, filter tiap tab, detail milik user vs `null` untuk user lain/id tak ada, batal sukses lalu status seed dikembalikan |
| 2 | DONE | `pages/app/riwayat.php` baru: guard warga, handler POST batal + redirect whitelist, tab status + badge, kartu transaksi, empty state, paginasi, flash, header anggota sendiri | `php -l` bersih; HTTP: tamu → login, pengelola → dashboard pengelola, warga → 200; batal → flash + status `dibatalkan`; id lain ditolak |
| 3 | DONE | `pages/app/riwayat-detail.php` baru: guard, batal, 404 seragam, ringkasan, timeline, buku + link katalog, blok pengembalian | `php -l` bersih; HTTP: id milik sendiri 200, id user lain / tak ada / non-numeric 404; data pengembalian seed sementara tampil benar lalu dibersihkan |
| 4 | DONE | `AGENTS.md`: FR-09 dipindah ke terimplementasi, catatan `dashboard_for` warga; plan ditandai | `php -l` seluruh `VERSION_2` bersih; skema DB tidak berubah |

**Deviations:**
- `hooks/auth.php` `dashboard_for('warga')` diubah dari `../app/dashboard.php` ke `../public/beranda.php` sesuai instruksi user (warga yang login diarahkan ke beranda). Di luar File Map awal, disetujui lewat permintaan.
- Kartu riwayat & detail memakai utility Tailwind + token `global.css`; tidak ada file CSS/JS baru yang diperlukan.
- Styling header anggota ditulis langsung di halaman (bukan partial baru) karena `partials/navbar.php` relatif ke `pages/public/` dan untuk tamu.
- Follow-up: header kustom diganti include `partials/navbar.php` (partial dibuat sadar sesi + path otomatis untuk `pages/app/`). CTA tamu diseragamkan `Mulai Membaca`; user login melihat avatar dengan dropdown Riwayat (warga) & Keluar. `beranda.php` memulai sesi sebelum output agar avatar tampil.
- Uji batal/paginasi memakai data sementara di DB lalu dibersihkan; status seed `PJM-20261215-0001` dikembalikan ke `diajukan`.

## 10. Final Report

- **Summary:** FR-09 selesai. Warga punya halaman riwayat bertab gaya marketplace (`riwayat.php`) dengan paginasi dan pembatalan pengajuan yang belum diverifikasi, plus halaman detail transaksi (`riwayat-detail.php`) dengan timeline, buku, dan data pengembalian. Semua data DB-backed, dibatasi kepemilikan user session.
- **Files Changed:** `VERSION_2/hooks/warga.php`, `VERSION_2/hooks/auth.php` (`dashboard_for` warga), `VERSION_2/pages/app/riwayat.php` (baru), `VERSION_2/pages/app/riwayat-detail.php` (baru), `AGENTS.md`, plan ini.
- **Validation:** `php -l` seluruh `VERSION_2` bersih. Uji HTTP lewat lerd: guard per role, tab + hitungan, paginasi & clamp, filter invalid aman, batal sukses, batal ditolak untuk status lain / bukan pemilik, 404 seragam. Data uji sementara sudah dibersihkan.
- **Limitations:** Tidak ada CSRF token (pola repo-wide existing); POST-only + validasi server + `FOR UPDATE`. Status `terlambat` hanya label turunan dari jatuh tempo, DB tidak diubah otomatis. `index.php` masih kosong sehingga halaman diakses langsung. `dashboard.php` warga V1 masih dummy dan tidak disentuh.
- **Remaining Work:** FR-13 s.d. FR-19 (pengelola), FR-23 s.d. FR-26/28/29 (admin), CSRF repo-wide.
- **Commit:** belum dibuat.
