<?php
// Koneksi PostgreSQL via PDO
date_default_timezone_set('Asia/Jakarta');

function db(): PDO {
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    $host = getenv('DB_HOST') ?: 'ep-late-sound-biewdjoa-pooler.c-5.ap-southeast-1.aws.neon.tech';
    $port = getenv('DB_PORT') ?: '5432';
    $nama = getenv('DB_NAME') ?: 'neondb';
    $user = getenv('DB_USER') ?: 'neondb_owner';
    $pass = getenv('DB_PASS') ?: 'npg_lBEy1kM3GtzV';

    if (!$host || !$nama || !$user || !$pass) {
        error_log('Konfigurasi database belum lengkap.');
        http_response_code(500);
        exit('Konfigurasi database belum lengkap.');
    }

    try {
        $dsn = "pgsql:host=$host;port=$port;dbname=$nama;sslmode=require";

        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        $pdo->exec("SET TIME ZONE 'Asia/Jakarta'");

    } catch (PDOException $e) {
        error_log('Database connection error: ' . $e->getMessage());
        http_response_code(500);
        exit('Gagal terhubung ke database.');
    }

    return $pdo;
}
