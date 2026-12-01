<?php
// Arahkan pengguna ke halaman sesuai status login dan role.
if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/data.php';

$user = user_now();

if (!$user) {
    redirect('pengunjung/index.php');
}

if (($user['role'] ?? '') === 'admin') {
    redirect('admin/index.php');
}

if (($user['role'] ?? '') === 'oki') {
    redirect('oki/index.php');
}

// Jika role tidak dikenali, arahkan kembali ke halaman login.
$_SESSION = [];
redirect('login.php');
