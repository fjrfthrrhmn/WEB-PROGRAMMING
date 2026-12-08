<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

function kirimRespons(int $kodeStatus, array $data): void
{
    http_response_code($kodeStatus);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    kirimRespons(405, [
        'success' => false,
        'message' => 'Metode permintaan harus POST.',
    ]);
}

$nama = trim($_POST['nama'] ?? '');
$statusKeanggotaan = trim($_POST['status_keanggotaan'] ?? '');
$jumlahBuku = trim($_POST['jumlah_buku'] ?? '');
$jumlahBukuValid = filter_var($jumlahBuku, FILTER_VALIDATE_INT);

if ($nama === '' || $statusKeanggotaan === '' || $jumlahBuku === '') {
    kirimRespons(422, [
        'success' => false,
        'message' => 'Nama, status keanggotaan, dan jumlah buku wajib diisi.',
    ]);
}

if ($jumlahBukuValid === false || $jumlahBukuValid < 0) {
    kirimRespons(422, [
        'success' => false,
        'message' => 'Jumlah buku harus berupa angka bulat 0 atau lebih.',
    ]);
}

$layak = $jumlahBukuValid < 3;

kirimRespons(200, [
    'success' => true,
    'data' => [
        'nama' => $nama,
        'status_keanggotaan' => $statusKeanggotaan,
        'jumlah_buku' => $jumlahBukuValid,
        'layak' => $layak,
        'keterangan' => $layak
            ? 'Layak meminjam buku.'
            : 'Tidak layak meminjam buku karena sudah meminjam 3 buku atau lebih.',
    ],
]);
