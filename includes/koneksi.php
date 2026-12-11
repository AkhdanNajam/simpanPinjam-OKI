<?php
// Koneksi PostgreSQL (Neon) via PDO.
//
// Urutan konfigurasi (yang belakangan menimpa yang di depan):
//   1. koneksi.local.php  -> hanya untuk development lokal, JANGAN di-commit (masukkan ke .gitignore)
//   2. DATABASE_URL atau DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS (environment variable di hosting)
//
// Variabel opsional:
//   APP_ENV=development  -> tampilkan detail error (default: disembunyikan)
//   DB_ENDPOINT          -> endpoint ID Neon manual; isi "off" untuk menonaktifkan pengisian otomatis
//   DB_PERSISTENT=0      -> matikan koneksi persisten (default: aktif)
//   DB_SET_TZ=1          -> jalankan SET TIME ZONE 'Asia/Jakarta' (default: mati, hemat 1x bolak-balik)

date_default_timezone_set('Asia/Jakarta');

function db(): PDO {
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    $cfg = [
        'host' => 'ep-late-sound-biewdjoa.c-5.ap-southeast-1.aws.neon.tech',
        'port' => '5432',
        'nama' => 'neondb',
        'user' => 'neondb_owner',
        'pass' => 'npg_lBEy1kM3GtzV',
        'endpoint' => '',
        'dev'      => false,
    ];

    // 1. File lokal (tidak di-commit)
    $lokal = __DIR__ . '/koneksi.local.php';
    if (is_file($lokal)) {
        $cfg = array_merge($cfg, (array) require $lokal);
    }

    // 2. Environment variable menimpa nilai di atas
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

    // Detail error hanya tampil kalau APP_ENV=development (atau 'dev' => true di koneksi.local.php)
    $dev = getenv('APP_ENV') === 'development' || $cfg['dev'] === true;

    $gagal = function (string $umum, string $detail = '') use ($dev) {
        error_log('Database: ' . $umum . ($detail !== '' ? ' | ' . $detail : ''));
        http_response_code(500);
        exit($umum . ($dev && $detail !== '' ? "\n\nDetail (hanya tampil saat development):\n" . $detail : ''));
    };

    if (!$cfg['host'] || !$cfg['nama'] || !$cfg['user'] || !$cfg['pass']) {
        $gagal(
            'Konfigurasi database belum lengkap.',
            'Isi DATABASE_URL (atau DB_HOST, DB_NAME, DB_USER, DB_PASS) di environment variable, atau buat koneksi.local.php untuk lokal.'
        );
    }

    if (!extension_loaded('pdo_pgsql')) {
        $gagal('Driver PostgreSQL belum aktif.', 'Aktifkan extension=pdo_pgsql dan extension=pgsql di php.ini, lalu restart server.');
    }

    // Neon butuh endpoint ID (bagian awal host, tanpa "-pooler") untuk libpq lama yang tidak mengirim SNI.
    // Isi "off" di DB_ENDPOINT kalau muncul error soal startup parameter "options" (biasanya di host -pooler).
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
        // Pakai ulang koneksi antar request agar tidak handshake SSL berulang (lebih cepat kalau server jauh)
        PDO::ATTR_PERSISTENT         => getenv('DB_PERSISTENT') !== '0',
    ];

    try {
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], $opsi);
    } catch (PDOException $e) {
        $gagal('Gagal terhubung ke database.', $e->getMessage());
    }

    // Opsional: hindari 1x bolak-balik ke server di setiap request jika tidak dibutuhkan
    if (getenv('DB_SET_TZ') === '1') {
        try {
            $pdo->exec("SET TIME ZONE 'Asia/Jakarta'");
        } catch (PDOException $e) {
        }
    }

    return $pdo;
}