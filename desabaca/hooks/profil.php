<?php
declare(strict_types=1);

/**
 * Logika profil pengguna — semua role login.
 *
 * Daftar function:
 *   profil_ambil($pdo, $userId)                    data diri milik user
 *   profil_update($pdo, $userId, $input)           ubah data diri
 *   profil_ganti_password($pdo, $userId, ...)      ganti kata sandi
 *   profil_ganti_foto($pdo, $userId, $file)        ganti foto profil privat
 *
 * Semua function menerima ID dari session (bukan input) dan memakai
 * prepared statement. Return aksi tulis: ['ok' => bool, 'message' => string].
 */

/** Batas ukuran foto profil: tepat 2 MB. */
const PROFIL_FOTO_MAKS = 2 * 1024 * 1024;

/**
 * Data diri user berdasarkan ID session.
 * `nik` sengaja tidak diambil (tidak ditampilkan/diedit di halaman profil).
 */
function profil_ambil(PDO $pdo, int $userId): ?array
{
    if ($userId < 1) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT id, nama_lengkap, email, no_telepon, alamat, foto_profil, role, status
           FROM users WHERE id = :id LIMIT 1'
    );
    $stmt->execute(['id' => $userId]);
    $row = $stmt->fetch();

    return $row === false ? null : $row;
}

/**
 * Ubah data diri: nama_lengkap, email, no_telepon, alamat.
 * `role`, `status`, `perpustakaan_id`, dan `nik` tidak bisa diubah di sini.
 *
 * @return array{ok:bool,message:string}
 */
function profil_update(PDO $pdo, int $userId, array $input): array
{
    if ($userId < 1) {
        return ['ok' => false, 'message' => 'Sesi pengguna tidak valid. Silakan masuk kembali.'];
    }

    $nama     = trim((string) ($input['nama_lengkap'] ?? ''));
    $email    = strtolower(trim((string) ($input['email'] ?? '')));
    $telepon  = trim((string) ($input['no_telepon'] ?? ''));
    $alamat   = trim((string) ($input['alamat'] ?? ''));

    if ($nama === '' || $email === '') {
        return ['ok' => false, 'message' => 'Nama lengkap dan email wajib diisi.'];
    }
    if (mb_strlen($nama) > 150 || mb_strlen($email) > 150) {
        return ['ok' => false, 'message' => 'Nama lengkap atau email terlalu panjang.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => 'Format email tidak valid.'];
    }
    if (mb_strlen($telepon) > 20) {
        return ['ok' => false, 'message' => 'Nomor telepon maksimal 20 karakter.'];
    }

    $cek = $pdo->prepare('SELECT id FROM users WHERE email = :email AND id <> :id LIMIT 1');
    $cek->execute(['email' => $email, 'id' => $userId]);
    if ($cek->fetch() !== false) {
        return ['ok' => false, 'message' => 'Email sudah digunakan oleh pengguna lain.'];
    }

    try {
        $stmt = $pdo->prepare(
            'UPDATE users
                SET nama_lengkap = :nama, email = :email,
                    no_telepon = :telepon, alamat = :alamat
              WHERE id = :id'
        );
        $stmt->bindValue(':nama', $nama);
        $stmt->bindValue(':email', $email);
        $stmt->bindValue(':telepon', $telepon === '' ? null : $telepon, $telepon === '' ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':alamat', $alamat === '' ? null : $alamat, $alamat === '' ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':id', $userId, PDO::PARAM_INT);
        $stmt->execute();
    } catch (PDOException $e) {
        // Bentrok unik email (race) atau kegagalan lain: jangan bocorkan detail error.
        return ['ok' => false, 'message' => 'Data diri gagal disimpan. Email mungkin sudah digunakan pengguna lain.'];
    }

    return ['ok' => true, 'message' => 'Data diri berhasil diperbarui.'];
}

/**
 * Ganti kata sandi. Urutan cek: konfirmasi sama, panjang baru >= 8,
 * kata sandi sekarang benar, kata sandi baru berbeda dari sekarang.
 *
 * @return array{ok:bool,message:string}
 */
function profil_ganti_password(PDO $pdo, int $userId, string $lama, string $baru, string $konfirmasi): array
{
    if ($userId < 1) {
        return ['ok' => false, 'message' => 'Sesi pengguna tidak valid. Silakan masuk kembali.'];
    }
    if ($baru !== $konfirmasi) {
        return ['ok' => false, 'message' => 'Konfirmasi kata sandi baru tidak sama.'];
    }
    if (strlen($baru) < 8) {
        return ['ok' => false, 'message' => 'Kata sandi baru minimal 8 karakter.'];
    }

    $stmt = $pdo->prepare('SELECT password FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $userId]);
    $hash = $stmt->fetchColumn();

    if (!is_string($hash) || $hash === '' || !password_verify($lama, $hash)) {
        return ['ok' => false, 'message' => 'Kata sandi saat ini salah.'];
    }
    if (password_verify($baru, $hash)) {
        return ['ok' => false, 'message' => 'Kata sandi baru tidak boleh sama dengan kata sandi saat ini.'];
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    if (!is_string($ip) || $ip === '' || mb_strlen($ip) > 45) {
        $ip = null;
    }

    try {
        $pdo->beginTransaction();

        $pdo->prepare('UPDATE users SET password = :password WHERE id = :id')
            ->execute(['password' => password_hash($baru, PASSWORD_DEFAULT), 'id' => $userId]);

        $pdo->prepare(
            "INSERT INTO log_aktivitas (user_id, aktivitas, deskripsi, ip_address)
             VALUES (:user_id, 'ganti_password', :deskripsi, :ip_address)"
        )->execute([
            'user_id'     => $userId,
            'deskripsi'   => 'Mengganti kata sandi akun.',
            'ip_address'  => $ip,
        ]);

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'message' => 'Kata sandi gagal diganti. Coba lagi.'];
    }

    return ['ok' => true, 'message' => 'Kata sandi berhasil diganti.'];
}

/**
 * Ganti foto profil dari entri `$_FILES['foto']`.
 *
 * Hanya jpeg/png/webp (cek `finfo_file`, bukan nama/ekstensi klien),
 * maks 2 MB, nama file acak, disimpan di `storages/profil/` (privat).
 * File asli disimpan apa adanya tanpa re-encode.
 *
 * @return array{ok:bool,message:string}
 */
function profil_ganti_foto(PDO $pdo, int $userId, array $file): array
{
    if ($userId < 1) {
        return ['ok' => false, 'message' => 'Sesi pengguna tidak valid. Silakan masuk kembali.'];
    }

    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if (is_array($error)) {
        return ['ok' => false, 'message' => 'File foto tidak valid.'];
    }
    $error = (int) $error;

    if ($error === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'message' => 'Pilih file foto terlebih dahulu.'];
    }
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        return ['ok' => false, 'message' => 'Ukuran foto melebihi batas yang diizinkan (maksimal 2 MB).'];
    }
    if ($error === UPLOAD_ERR_PARTIAL) {
        return ['ok' => false, 'message' => 'Foto hanya terunggah sebagian. Silakan coba lagi.'];
    }
    if ($error !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'message' => 'Foto gagal diunggah. Silakan coba lagi.'];
    }

    $sumber = (string) ($file['tmp_name'] ?? '');
    if ($sumber === '' || !is_uploaded_file($sumber)) {
        return ['ok' => false, 'message' => 'Foto gagal diunggah. Silakan coba lagi.'];
    }

    $ukuran = filesize($sumber);
    if ($ukuran === false || $ukuran === 0) {
        return ['ok' => false, 'message' => 'File foto kosong.'];
    }
    if ($ukuran > PROFIL_FOTO_MAKS) {
        return ['ok' => false, 'message' => 'Ukuran foto melebihi batas maksimal 2 MB.'];
    }

    // MIME dari isi file; ekstensi tujuan selalu dari peta ini.
    $peta_mime = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = $finfo === false ? false : finfo_file($finfo, $sumber);
    if ($finfo !== false) {
        finfo_close($finfo);
    }
    if (!is_string($mime) || !isset($peta_mime[$mime])) {
        return ['ok' => false, 'message' => 'Format foto harus JPEG, PNG, atau WebP.'];
    }

    $folder = __DIR__ . '/../storages/profil';
    if (!is_dir($folder) && !@mkdir($folder, 0755, true) && !is_dir($folder)) {
        return ['ok' => false, 'message' => 'Folder foto profil tidak tersedia. Coba lagi nanti.'];
    }

    $nama_baru = 'profil_' . $userId . '_' . bin2hex(random_bytes(16)) . '.' . $peta_mime[$mime];
    $tujuan    = $folder . '/' . $nama_baru;

    if (!move_uploaded_file($sumber, $tujuan)) {
        return ['ok' => false, 'message' => 'Foto gagal disimpan. Coba lagi.'];
    }

    $relatif = 'storages/profil/' . $nama_baru;

    $stmt = $pdo->prepare('SELECT foto_profil FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $userId]);
    $lama = $stmt->fetchColumn();
    $foto_lama = is_string($lama) && $lama !== '' ? $lama : null;

    try {
        $pdo->prepare('UPDATE users SET foto_profil = :foto WHERE id = :id')
            ->execute(['foto' => $relatif, 'id' => $userId]);
    } catch (PDOException $e) {
        @unlink($tujuan);
        return ['ok' => false, 'message' => 'Foto profil gagal disimpan. Coba lagi.'];
    }

    // UPDATE sukses: hapus foto lama, wajib lolos jail folder profil.
    if ($foto_lama !== null && $foto_lama !== $relatif) {
        $folder_asli = realpath($folder);
        $file_lama   = realpath(__DIR__ . '/../' . ltrim($foto_lama, '/'));
        if ($folder_asli !== false && $file_lama !== false && is_file($file_lama)
            && str_starts_with($file_lama, $folder_asli . DIRECTORY_SEPARATOR)) {
            @unlink($file_lama);
        }
    }

    return ['ok' => true, 'message' => 'Foto profil berhasil diperbarui.'];
}
