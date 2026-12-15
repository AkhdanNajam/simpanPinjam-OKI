<?php
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/env.php';

// Nilai harus sama persis dengan constraint di database (chk_kondisi_*, chk_jenis_oki).
$KONDISI = ['baik', 'rusak_ringan', 'rusak_berat'];
$JENIS_OKI = ['LT', 'HMJ', 'UKM', 'Lainnya'];

// Cegah input pengguna terbaca sebagai HTML (XSS).
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

// Label kondisi untuk ditampilkan: "rusak_ringan" -> "Rusak ringan". Nilai di database tetap pakai garis bawah.
function label_kondisi(?string $k): string {
    return $k ? ucfirst(str_replace('_', ' ', $k)) : '-';
}

// Path relatif ke root proyek (logika yang sama dengan $base di header.php), dipakai untuk redirect.
function url(string $path = ''): string {
    $root = realpath(dirname(__DIR__));
    $dir = realpath(dirname($_SERVER['SCRIPT_FILENAME']));
    $rel = ltrim(str_replace('\\', '/', substr($dir, strlen($root))), '/');
    return ($rel === '' ? '' : str_repeat('../', substr_count($rel, '/') + 1)) . $path;
}
function redirect(string $path): void { header('Location: ' . url($path)); exit; }

// Flash message sekali tampil
function set_flash(string $type, string $pesan): void { $_SESSION['flash'] = ['type' => $type, 'pesan' => $pesan]; }
function get_flash(): ?array { $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }

function tgl_valid(string $s): bool {
    $d = DateTime::createFromFormat('Y-m-d', $s);
    return $d && $d->format('Y-m-d') === $s;
}
function jumlah_hari(string $dari, string $sampai): int {
    return (int)(new DateTime($dari))->diff(new DateTime($sampai))->days + 1;
}
function tgl_id(?string $s): string { return $s ? date('d/m/Y', strtotime($s)) : '-'; }
function int_positif($v): bool { return is_numeric($v) && (int)$v == $v && (int)$v >= 1; }

// Ambil parameter GET sebagai string aman (abaikan jika berupa array).
function get_str(string $k): string { $v = $_GET[$k] ?? ''; return is_string($v) ? trim($v) : ''; }

function nama_bulan(int $n): string {
    $b = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    return $b[$n] ?? '';
}
function bulan_valid(string $s): bool { return (bool)preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $s); }

// Tombol reset data demo hanya aktif bila APP_ENV bukan "production".
function demo_aktif(): bool { return getenv('APP_ENV') !== 'production'; }

/* ---------- CSRF ---------- */
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
// Panggil di setiap proses_*.php setelah memastikan method POST.
function csrf_cek(string $kembali = 'index.php'): void {
    $t = $_POST['csrf'] ?? '';
    $s = $_SESSION['csrf'] ?? '';
    if (!is_string($t) || !is_string($s) || $s === '' || !hash_equals($s, $t)) {
        set_flash('error', 'Sesi formulir kedaluwarsa. Silakan ulangi.');
        redirect($kembali);
    }
}

/* ---------- ekspor CSV ---------- */
function csv_sel($v): string {
    $s = (string)$v;
    return ($s !== '' && strpos("=+-@\t\r", $s[0]) !== false) ? "'" . $s : $s;   // cegah formula injection di Excel
}
function kirim_csv(string $namaFile, array $header, array $rows): void {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $namaFile . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $header, ',', '"', '\\');
    foreach ($rows as $r) fputcsv($out, array_map('csv_sel', $r), ',', '"', '\\');
    fclose($out);
    exit;
}

/* ---------- pagination ---------- */
// Potong array $rows menjadi maksimal $perHal baris per halaman (default 10).
function paginate_array(array $rows, int $perHal = 10, string $param = 'hal'): array {
    $perHal   = max(1, $perHal);
    $total    = count($rows);
    $totalHal = max(1, (int)ceil($total / $perHal));
    $hal      = max(1, min($totalHal, (int)($_GET[$param] ?? 1)));
    $offset   = ($hal - 1) * $perHal;

    return [
        'rows'      => array_slice($rows, $offset, $perHal),
        'total'     => $total,
        'hal'       => $hal,
        'total_hal' => $totalHal,
        'mulai'     => $total > 0 ? $offset + 1 : 0,
        'akhir'     => min($offset + $perHal, $total),
        'param'     => $param,
    ];
}

// Render navigasi pagination horizontal (mempertahankan parameter filter GET lainnya).
function render_pagination(array $pg, string $label = 'data', ?array $query = null): string {
    $total = (int)($pg['total'] ?? 0);
    if ($total <= 0) return '';

    $param     = (string)($pg['param'] ?? 'hal');
    $hal       = (int)($pg['hal'] ?? 1);
    $totalHal  = (int)($pg['total_hal'] ?? 1);
    $baseQuery = $query ?? $_GET;
    unset($baseQuery[$param]);
    $basePath  = strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '?') ?: basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));

    $urlHal = static function (int $h) use ($baseQuery, $param, $basePath): string {
        $q = $baseQuery;
        if ($h > 1) $q[$param] = $h;
        $qs = http_build_query($q);
        return $qs !== '' ? ('?' . $qs) : $basePath;
    };

    $out  = '<div class="pagination-bar no-print">';
    $out .= '<p class="pagination-info">Menampilkan ' . (int)$pg['mulai'] . '–' . (int)$pg['akhir']
          . ' dari ' . $total . ' ' . e($label)
          . ($totalHal > 1 ? ' (Halaman ' . $hal . ' dari ' . $totalHal . ')' : '')
          . '</p>';

    if ($totalHal > 1) {
        $out .= '<div class="pagination-nav" role="navigation" aria-label="Navigasi halaman ' . e($label) . '">';
        $out .= $hal > 1
            ? '<a href="' . e($urlHal($hal - 1)) . '">&larr; Sebelumnya</a>'
            : '<span class="nonaktif">&larr; Sebelumnya</span>';

        $awal  = max(1, $hal - 2);
        $akhir = min($totalHal, $hal + 2);
        if ($awal > 1) {
            $out .= '<a href="' . e($urlHal(1)) . '">1</a>';
            if ($awal > 2) $out .= '<span class="nonaktif">&hellip;</span>';
        }
        for ($i = $awal; $i <= $akhir; $i++) {
            $out .= $i === $hal
                ? '<span class="aktif" aria-current="page">' . $i . '</span>'
                : '<a href="' . e($urlHal($i)) . '">' . $i . '</a>';
        }
        if ($akhir < $totalHal) {
            if ($akhir < $totalHal - 1) $out .= '<span class="nonaktif">&hellip;</span>';
            $out .= '<a href="' . e($urlHal($totalHal)) . '">' . $totalHal . '</a>';
        }

        $out .= $hal < $totalHal
            ? '<a href="' . e($urlHal($hal + 1)) . '">Berikutnya &rarr;</a>'
            : '<span class="nonaktif">Berikutnya &rarr;</span>';
        $out .= '</div>';
    }

    $out .= '</div>';
    return $out;
}