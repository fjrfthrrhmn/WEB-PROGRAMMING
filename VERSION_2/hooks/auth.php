<?php
declare(strict_types=1);

/**
 * Session & otorisasi DesaBaca — kumpulan function autentikasi.
 *
 * Daftar function:
 *   e($value)                     escape HTML
 *   current_user()                user yang sedang login (atau null)
 *   dashboard_for($role)          path dashboard sesuai role
 *   require_guest()               FR-01/11/20 - halaman login (tamu saja)
 *   require_role([...])           FR-01/11/20 - proteksi dashboard
 *   login($pdo, $email, $password) FR-01/11/20 - login semua role
 *   logout()                      FR-02/12/21 - logout semua role
 *   auth_csrf_token()             token CSRF anti-CSRF form profil
 *   auth_verify_csrf($token)      verifikasi token CSRF form profil
 */

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

$pdo = require __DIR__ . '/connect.php';

/** Escape teks sebelum ditampilkan di HTML (mencegah XSS). */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** User yang sedang login, atau null. */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/**
 * Halaman dashboard tujuan berdasarkan role.
 * Path `../...` berlaku karena semua halaman dashboard & auth
 * sama-sama berada satu level di dalam folder `pages/`.
 */
function dashboard_for(string $role): string
{
    // Warga mendarat di beranda publik; halaman anggota (riwayat) dibuka dari sana.
    if ($role === 'warga') {
        return '../public/beranda.php';
    }

    if ($role === 'pengelola') {
        return '../pengelola/dashboard.php';
    }

    return '../admin/dashboard.php';
}

/**
 * FR-01 / FR-11 / FR-20: halaman login.
 * Hanya untuk tamu; jika sudah login, langsung arahkan ke dashboard sesuai role.
 */
function require_guest(): void
{
    $user = current_user();

    if ($user !== null) {
        header('Location: ' . dashboard_for($user['role']));
        exit;
    }
}

/**
 * FR-01 / FR-11 / FR-20: proteksi halaman dashboard.
 * Wajib login (dan opsional role tertentu). Redirect bila tidak berhak.
 *
 * @param string[] $roles Role yang diizinkan; kosong = semua role login.
 * @return array User session.
 */
function require_role(array $roles = []): array
{
    $user = current_user();

    if ($user === null) {
        header('Location: ../auth/login.php');
        exit;
    }

    if ($roles !== [] && !in_array($user['role'], $roles, true)) {
        header('Location: ' . dashboard_for($user['role']));
        exit;
    }

    return $user;
}

/**
 * FR-01 (Warga) / FR-11 (Pengelola) / FR-20 (Admin): login semua role.
 * Verifikasi email & kata sandi, lalu simpan identitas ke session.
 *
 * @return string|null Pesan error jika gagal, atau null jika berhasil.
 */
function login(PDO $pdo, string $email, string $password): ?string
{
    $email = strtolower(trim($email));

    if ($email === '' || $password === '') {
        return 'Email dan kata sandi wajib diisi.';
    }

    // 1. Cari akun berdasarkan email.
    $stmt = $pdo->prepare(
        'SELECT id, nama_lengkap, email, password, role, status, foto_profil
           FROM users WHERE email = :email LIMIT 1'
    );
    $stmt->execute(['email' => $email]);
    $account = $stmt->fetch();

    // 2. Cocokkan kata sandi dan pastikan akun aktif.
    $password_cocok = $account !== false && password_verify($password, $account['password']);
    $akun_aktif = $account !== false && $account['status'] === 'aktif';

    if (!$password_cocok || !$akun_aktif) {
        return 'Email atau kata sandi salah, atau akun tidak aktif.';
    }

    // 3. Simpan identitas user ke session.
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'           => (int) $account['id'],
        'nama_lengkap' => $account['nama_lengkap'],
        'email'        => $account['email'],
        'role'         => $account['role'],
        'foto_profil'  => $account['foto_profil'] ?? null,
    ];

    // 4. Catat waktu login terakhir.
    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id')
        ->execute(['id' => $account['id']]);

    return null;
}

/**
 * FR-02 (Warga) / FR-12 (Pengelola) / FR-21 (Admin): logout semua role.
 * Hapus data user dari session lalu hancurkan session di server.
 */
function logout(): void
{
    session_unset();
    session_destroy();
}

/** Buat/ambil token CSRF untuk form profil (kunci session terpisah dari admin). */
function auth_csrf_token(): string
{
    if (empty($_SESSION['auth_csrf_token']) || !is_string($_SESSION['auth_csrf_token'])) {
        $_SESSION['auth_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['auth_csrf_token'];
}

/** Verifikasi token CSRF form profil. */
function auth_verify_csrf(?string $token): bool
{
    $stored = $_SESSION['auth_csrf_token'] ?? null;

    return is_string($stored) && $stored !== ''
        && is_string($token) && $token !== ''
        && hash_equals($stored, $token);
}
