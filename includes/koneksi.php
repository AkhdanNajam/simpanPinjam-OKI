<?php
// Koneksi PostgreSQL (Neon) via PDO.
//
// Konfigurasi: nilai bawaan di bawah dipakai untuk development; di Render bisa ditimpa lewat
// DATABASE_URL atau DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS (environment variable).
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
    // ===== ISI DI SINI (database bersama) =====
    $cfg = [
        'host' => 'ep-late-sound-biewdjoa.c-5.ap-southeast-1.aws.neon.tech',
        'port' => '5432',
        'nama' => 'neondb',
        'user' => 'neondb_owner',
        'pass' => 'npg_lBEy1kM3GtzV',
        'endpoint' => '',
    ];
    // ==========================================

    // Environment variable (mis. di Render) menimpa nilai di atas
    if ($url = getenv('DATABASE_URL')) {
        $u = parse_url($url);
        $cfg['host'] = $u['host'] ?? $cfg['host'];
        $cfg['port'] = (string)($u['port'] ?? $cfg['port']);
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

    // Neon butuh endpoint ID (bagian awal host, tanpa "-pooler"). libpq lama (mis. PHP di Windows) tidak
    // mengirimnya otomatis lewat SNI, jadi diisi otomatis dari host agar jalan di semua komputer.
    if ($cfg['endpoint'] === '' && substr($cfg['host'], -9) === 'neon.tech') {
        $cfg['endpoint'] = preg_replace('/-pooler$/', '', explode('.', $cfg['host'])[0]);
    }

    // Di production pesan galat tidak boleh membocorkan detail; saat development ditampilkan apa adanya.
    $dev = getenv('APP_ENV') !== 'production';
    $gagal = function (string $umum, string $detail = '') use ($dev) {
        error_log('Database: ' . $umum . ($detail !== '' ? ' | ' . $detail : ''));
        http_response_code(500);
        exit($umum . ($dev && $detail !== '' ? "\n\nDetail (hanya tampil saat development):\n" . $detail : ''));
    };

    if (!$cfg['host'] || !$cfg['nama'] || !$cfg['user'] || !$cfg['pass']) {
        $gagal('Konfigurasi database belum lengkap.', 'Isi host, nama, user, dan password di includes/koneksi.php (atau lewat environment variable).');
    }

    if (!extension_loaded('pdo_pgsql')) {
        $gagal('Driver PostgreSQL belum aktif.', 'Aktifkan extension=pdo_pgsql dan extension=pgsql di php.ini, lalu restart Apache.');
    }

    // Neon mewajibkan SSL
    $dsn = "pgsql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['nama']};sslmode=require;connect_timeout=15";
    if ($cfg['endpoint'] !== '') {
        $dsn .= ";options='endpoint={$cfg['endpoint']}'";
    }

    try {
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } catch (PDOException $e) {
        $gagal('Gagal terhubung ke database.', $e->getMessage());
    }

    try {
        $pdo->exec("SET TIME ZONE 'Asia/Jakarta'");
    } catch (PDOException $e) {
    }

    return $pdo;
}