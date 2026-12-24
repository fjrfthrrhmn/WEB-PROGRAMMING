<?php
declare(strict_types=1);

/**
 * Endpoint foto profil privat milik user yang sedang login.
 *
 * Tanpa parameter id: foto selalu diambil dari `foto_profil` user sesi,
 * jadi tidak ada permukaan IDOR. File diakses lewat jail `realpath()`
 * ke `storages/profil/`, bukan URL statis langsung.
 */

require_once __DIR__ . '/../../hooks/auth.php';

// Guard login sebelum ada output apa pun.
$user = require_role();

$tidak_ditemukan = static function (): never {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Foto profil tidak ditemukan.';
    exit;
};

$stmt = $pdo->prepare('SELECT foto_profil FROM users WHERE id = :id LIMIT 1');
$stmt->execute(['id' => (int) $user['id']]);
$path = $stmt->fetchColumn();

if (!is_string($path) || trim($path) === '') {
    $tidak_ditemukan();
}

$folder    = realpath(__DIR__ . '/../../storages/profil');
$kandidat  = realpath(__DIR__ . '/../../' . ltrim($path, '/'));

if ($folder === false || $kandidat === false || !is_file($kandidat)
    || !str_starts_with($kandidat, $folder . DIRECTORY_SEPARATOR)) {
    $tidak_ditemukan();
}

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime  = $finfo === false ? false : finfo_file($finfo, $kandidat);
if ($finfo !== false) {
    finfo_close($finfo);
}

if (!is_string($mime) || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    $tidak_ditemukan();
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($kandidat));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-cache');

// Lepas session lock sebelum streaming file.
session_write_close();
readfile($kandidat);
