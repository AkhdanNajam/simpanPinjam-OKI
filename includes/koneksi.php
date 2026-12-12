<?php
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/env.php';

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
    // ===== ISI DI SINI (database bersama) =====
    $cfg = [
        'host' => 'ep-late-sound-biewdjoa.c-5.ap-southeast-1.aws.neon.tech',
        'port' => '5432',
        'nama' => 'neondb',
        'user' => 'neondb_owner',
        'pass' => 'npg_lBEy1kM3GtzV',
        'endpoint' => '',
    ];

    // Environment variable menimpa nilai bawaan
    if ($url = getenv('DATABASE_URL')) {
        $u = parse_url($url);
        $cfg['host'] = $u['host'] ?? $cfg['host'];
        $cfg['port'] = (string) ($u['port'] ?? $cfg['port']);
        $cfg['nama'] = ltrim($u['path'] ?? '', '/') ?: $cfg['nama'];
        $cfg['user'] = isset($u['user']) ? urldecode($u['user']) : $cfg['user'];
        $cfg['pass'] = isset($u['pass']) ? urldecode($u['pass']) : $cfg['pass'];
    } else {
        $cfg['host'] = getenv('DB_HOST') ?: $cfg['host'];
        $cfg['port'] = getenv('DB_PORT') ?: $cfg['port'];
        $cfg['nama'] = getenv('DB_NAME') ?: $cfg['nama'];
        $cfg['user'] = getenv('DB_USER') ?: $cfg['user'];
        $cfg['pass'] = getenv('DB_PASS') ?: $cfg['pass'];
    }
    $cfg['endpoint'] = getenv('DB_ENDPOINT') ?: $cfg['endpoint'];

    // Detail error hanya tampil kalau APP_ENV=development
    $dev = getenv('APP_ENV') === 'development';

    $gagal = function (string $umum, string $detail = '') use ($dev) {
        error_log('Database: ' . $umum . ($detail !== '' ? ' | ' . $detail : ''));
        http_response_code(500);
        exit($umum . ($dev && $detail !== '' ? "\n\nDetail (hanya tampil saat development):\n" . $detail : ''));
    };

    if (!$cfg['host'] || !$cfg['nama'] || !$cfg['user'] || !$cfg['pass']) {
        $gagal(
            'Konfigurasi database belum lengkap.',
            'Isi environment variable DB_PASS (atau DATABASE_URL) di server/lokal.'
        );
    }

    if (!extension_loaded('pdo_pgsql')) {
        $gagal('Driver PostgreSQL belum aktif.', 'Aktifkan extension=pdo_pgsql dan extension=pgsql di php.ini, lalu restart server.');
    }

    // Neon butuh endpoint ID (bagian awal host, tanpa "-pooler") untuk libpq lama yang tidak mengirim SNI.
    $endpoint = $cfg['endpoint'];
    if ($endpoint === '' && substr($cfg['host'], -9) === 'neon.tech') {
        $endpoint = preg_replace('/-pooler$/', '', explode('.', $cfg['host'])[0]);
    }
    if (strtolower($endpoint) === 'off') {
        $endpoint = '';
    }

    // Neon mewajibkan SSL
    $dsn = "pgsql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['nama']};sslmode=require;connect_timeout=15";
    if ($endpoint !== '') {
        $dsn .= ";options='endpoint={$endpoint}'";
    }

    $opsi = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        // Pakai ulang koneksi antar request: tidak handshake SSL berulang (jauh lebih cepat kalau server jauh)
        PDO::ATTR_PERSISTENT         => getenv('DB_PERSISTENT') !== '0',
    ];

    try {
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], $opsi);
    } catch (PDOException $e) {
        $gagal('Gagal terhubung ke database.', $e->getMessage());
    }

    if (getenv('DB_SET_TZ') === '1') {
        try {
            $pdo->exec("SET TIME ZONE 'Asia/Jakarta'");
        } catch (PDOException $e) {
        }
    }

    return $pdo;
}