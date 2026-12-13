<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

if (file_exists(__DIR__ . '/env.php')) {
    require_once __DIR__ . '/env.php';
}

function db(): PDO
{
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    $cfg = [
        'host'     => getenv('DB_HOST') ?: '',
        'port'     => getenv('DB_PORT') ?: '5432',
        'nama'     => getenv('DB_NAME') ?: '',
        'user'     => getenv('DB_USER') ?: '',
        'pass'     => getenv('DB_PASS') ?: '',
        'endpoint' => getenv('DB_ENDPOINT') ?: '',
    ];

    // Timpa konfigurasi jika DATABASE_URL tersedia (prioritas utama di Railway)
    if ($url = getenv('DATABASE_URL')) {
        $u = parse_url($url);
        if ($u !== false) {
            $cfg['host'] = $u['host'] ?? $cfg['host'];
            $cfg['port'] = isset($u['port']) ? (string) $u['port'] : $cfg['port'];
            $cfg['nama'] = isset($u['path']) ? ltrim($u['path'], '/') : $cfg['nama'];
            $cfg['user'] = isset($u['user']) ? urldecode($u['user']) : $cfg['user'];
            $cfg['pass'] = isset($u['pass']) ? urldecode($u['pass']) : $cfg['pass'];
        }
    }

    $dev = getenv('APP_ENV') === 'development';

    $gagal = static function (string $umum, string $detail = '') use ($dev): never {
        error_log('Database: ' . $umum . ($detail !== '' ? ' | ' . $detail : ''));
        http_response_code(500);
        exit($umum . ($dev && $detail !== '' ? "\n\nDetail (development):\n" . $detail : ''));
    };

    if ($cfg['host'] === '' || $cfg['nama'] === '' || $cfg['user'] === '' || $cfg['pass'] === '') {
        $gagal(
            'Konfigurasi database belum lengkap.',
            'Pastikan DATABASE_URL (atau DB_HOST, DB_NAME, DB_USER, DB_PASS) sudah diatur di environment variable.'
        );
    }

    if (!extension_loaded('pdo_pgsql')) {
        $gagal(
            'Driver PostgreSQL belum aktif.',
            'Aktifkan extension=pdo_pgsql dan extension=pgsql di php.ini, lalu restart server.'
        );
    }

    // Pertahankan sufiks "-pooler" agar konsisten dengan SNI Neon
    $endpoint = $cfg['endpoint'];
    if ($endpoint === '' && str_ends_with($cfg['host'], 'neon.tech')) {
        $endpoint = explode('.', $cfg['host'])[0];
    }
    if (strtolower($endpoint) === 'off') {
        $endpoint = '';
    }

    $dsn = sprintf(
        'pgsql:host=%s;port=%s;dbname=%s;sslmode=require;connect_timeout=15',
        $cfg['host'],
        $cfg['port'],
        $cfg['nama']
    );

    if ($endpoint !== '') {
        $dsn .= ";options='endpoint={$endpoint}'";
    }

    // Matikan persistent connection saat memakai pooler eksternal kecuali diaktifkan eksplisit
    $isPooler   = str_contains($cfg['host'], '-pooler');
    $persistent = getenv('DB_PERSISTENT') !== false
        ? getenv('DB_PERSISTENT') === '1'
        : !$isPooler;

    $opsi = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_PERSISTENT         => $persistent,
        // Wajib aktif pada pooler transaksi (PgBouncer / Neon -pooler) agar tidak mengirim DEALLOCATE di tengah transaksi
        PDO::ATTR_EMULATE_PREPARES   => true,
    ];

    try {
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], $opsi);
    } catch (PDOException $e) {
        $gagal('Gagal terhubung ke database.', $e->getMessage());
    }

    if (getenv('DB_SET_TZ') === '1') {
        try {
            $pdo->exec("SET TIME ZONE 'Asia/Jakarta'");
        } catch (PDOException) {
            // Abaikan jika pooler dalam mode transaction tidak mengizinkan SET sesi
        }
    }

    return $pdo;
}