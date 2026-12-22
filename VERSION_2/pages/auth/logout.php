<?php
declare(strict_types=1);

require_once __DIR__ . '/../../hooks/auth.php';

// FR-02 / FR-11 / FR-20: logout lalu kembali ke halaman login.
logout();

header('Location: login.php');
exit;
