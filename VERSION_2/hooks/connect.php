<?php
declare(strict_types=1);

/**
 * Koneksi database DesaBaca (PDO / MySQL).
 * Kredensial diambil dari file .env bila ada, atau dari environment.
 */

// 1. Muat isi file .env bila tersedia.
$envFile = __DIR__ . '/../.env';

if (is_file($envFile)) {
    // Baca semua baris, abaikan baris kosong.
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

    // Abaikan baris komentar yang diawali tanda '#'.
    $lines = array_filter($lines, static function (string $line): bool {
        return !str_starts_with(ltrim($line), '#');
    });

    // Baca pasangan "KEY=VALUE" lalu simpan sebagai environment variable.
    // Environment yang sudah ada tidak ditimpa.
    $env = parse_ini_string(implode(PHP_EOL, $lines), false, INI_SCANNER_RAW) ?: [];

    foreach ($env as $key => $value) {
        if (getenv($key) === false) {
            putenv($key . '=' . $value);
        }
    }
}

// 2. Ambil konfigurasi dengan nilai default agar tetap jalan tanpa .env.
$dbHost = getenv('DB_HOST') ?: '127.0.0.1';
$dbPort = getenv('DB_PORT') ?: '3306';
$dbName = getenv('DB_NAME') ?: 'desabaca';
$dbUser = getenv('DB_USER') ?: 'root';

$dbPass = getenv('DB_PASS');
if ($dbPass === false) {
    $dbPass = '';
}

$dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";

$pdo = new PDO($dsn, $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
]);

return $pdo;
