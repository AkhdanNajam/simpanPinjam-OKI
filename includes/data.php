<?php
// Seluruh akses data (PostgreSQL via PDO). Halaman tidak menulis SQL langsung; semuanya lewat fungsi di sini.
// Skema: organisasi, users, kategori, barang (1 baris = 1 unit fisik), foto_barang, peminjaman,
//        detail_peminjaman, pengembalian, detail_pengembalian, log_status, notifikasi,
//        view v_peminjaman_status.
//
// Konvensi: fungsi yang mengubah beberapa tabel sekaligus dan bertanda "Panggil di dalam transaksi()"
// harus dibungkus transaksi() oleh pemanggil. Fungsi lain yang mengembalikan ?string sudah
// membungkus transaksinya sendiri (null = sukses, string = pesan galat).
require_once __DIR__ . '/koneksi.php';

const KONDISI_VALID = ['baik', 'rusak_ringan', 'rusak_berat'];
// Tanggal "hari ini" di zona waktu Asia/Jakarta (dipakai di SQL).
const SQL_HARI_INI = "((CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Jakarta')::date)";

/* ---------- helper umum ---------- */
function hari_ini(): string {
    return (new DateTime('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
}

function q(string $sql, array $params = []): PDOStatement {
    try {
        $st = db()->prepare($sql);
        $st->execute($params);
        return $st;
    } catch (Throwable $e) {
        $code = $e->getCode();
        $parameterInfo = [];

        foreach ($params as $name => $value) {
            $parameterInfo[$name] = [
                'type'  => gettype($value),
                'value' => is_scalar($value) ? $value : null,
            ];
        }

        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 6);

        $log = "\n========== QUERY GAGAL ==========\n";
        $log .= "Waktu: " . date('Y-m-d H:i:s') . "\n";
        $log .= "SQLSTATE/Code: " . $code . "\n";
        $log .= "Pesan: " . $e->getMessage() . "\n";
        $log .= "Query:\n" . $sql . "\n";
        $log .= "Parameter: " . json_encode($parameterInfo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
        $log .= "Lokasi pemanggilan:\n" . json_encode($trace, JSON_UNESCAPED_SLASHES) . "\n";
        $log .= "================================\n";

        @file_put_contents(
            sys_get_temp_dir() . '/sipinjam-transaksi-error.log',
            $log,
            FILE_APPEND | LOCK_EX
        );

        throw $e;
    }
}

function q_all(string $sql, array $params = []): array {
    return q($sql, $params)->fetchAll();
}

function q_row(string $sql, array $params = []): ?array {
    $r = q($sql, $params)->fetch();
    return $r === false ? null : $r;
}

function q_val(string $sql, array $params = []) {
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

// Jalankan $fn dalam transaksi. $fn mengembalikan null bila sukses, atau string pesan galat (rollback).
function transaksi(callable $fn): ?string {
    $pdo = db();

    if ($pdo->inTransaction()) {
        try {
            $pdo->rollBack();
        } catch (Throwable $ignore) {
        }
    }

    $pdo->beginTransaction();
    try {
        $galat = $fn();
        if ($galat !== null) {
            $pdo->rollBack();
            return $galat;
        }
        $pdo->commit();
        return null;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            try {
                $pdo->rollBack();
            } catch (Throwable $ignore) {
            }
        }
        throw $e;
    }
}

function ints(?array $r, string ...$kolom): ?array {
    if ($r) foreach ($kolom as $k) if (isset($r[$k])) $r[$k] = (int)$r[$k];
    return $r;
}
function kode_unik(PDOException $e): bool { return $e->getCode() === '23505'; }

/* ---------- potongan SQL ketersediaan ---------- */
// EXISTS: unit $barang sudah terpakai (disetujui/dipinjam dan belum dikembalikan) pada rentang awal..akhir.
// $awal, $akhir, $kecuali adalah EKSPRESI SQL (bukan nilai), supaya tiap placeholder cukup dipakai sekali.
function sql_bentrok(string $awal, string $akhir, string $kecuali = '0', string $barang = 'b.id_barang'): string {
    return "EXISTS (
        SELECT 1
        FROM detail_peminjaman dpx
        JOIN peminjaman px ON px.id_peminjaman = dpx.id_peminjaman
        WHERE dpx.id_barang = $barang
          AND dpx.status_persetujuan = 'disetujui'
          AND NOT EXISTS (
              SELECT 1 FROM detail_pengembalian drx WHERE drx.id_detail = dpx.id_detail
          )
          AND px.id_peminjaman <> $kecuali
          AND px.status IN ('disetujui', 'dipinjam')
          AND px.tgl_pinjam <= $akhir
          AND (
              (px.status = 'disetujui' AND px.tgl_kembali >= $awal)
              OR (px.status = 'dipinjam' AND GREATEST(px.tgl_kembali, " . SQL_HARI_INI . ") >= $awal)
          )
    )";
}

// Versi berparameter: butuh parameter :awal, :akhir, :kec (lihat par_bentrok).
function sql_bentrok_param(): string {
    return sql_bentrok('CAST(:awal AS date)', 'CAST(:akhir AS date)', 'CAST(:kec AS integer)');
}
function par_bentrok(string $awal, string $akhir, int $kecuali = 0): array {
    return ['awal' => $awal, 'akhir' => $akhir, 'kec' => $kecuali];
}
// EXISTS: unit sedang dipinjam (status peminjaman 'dipinjam', belum dikembalikan). $tambahan = syarat AND opsional.
function sql_keluar(string $tambahan = ''): string {
    return "EXISTS (
        SELECT 1
        FROM detail_peminjaman dpk
        JOIN peminjaman pk2 ON pk2.id_peminjaman = dpk.id_peminjaman
        WHERE dpk.id_barang = b.id_barang
          AND dpk.status_persetujuan = 'disetujui'
          AND pk2.status = 'dipinjam'
          AND NOT EXISTS (
              SELECT 1 FROM detail_pengembalian drk WHERE drk.id_detail = dpk.id_detail
          )
          $tambahan
    )";
}
// LEFT JOIN LATERAL untuk foto utama barang (alias f: f.url_foto, f.id_foto).
const SQL_FOTO_UTAMA = "LEFT JOIN LATERAL (
        SELECT id_foto, url_foto
        FROM foto_barang
        WHERE id_barang = b.id_barang
        ORDER BY is_utama DESC, id_foto ASC
        LIMIT 1
    ) f ON TRUE";

/* ---------- autentikasi ---------- */
// 'org' = id_organisasi milik akun (NULL untuk admin).
// Status aktif/nonaktif akun OKI disimpan di organisasi.status_verifikasi ('terverifikasi' = aktif, selain itu = nonaktif).
const SQL_USER = "SELECT u.id_user AS id,
        COALESCE(o.nama_organisasi, 'Administrator') AS nama,
        u.nama AS nama_user,
        u.email,
        u.role,
        u.id_organisasi AS org,
        CASE WHEN u.role = 'admin' OR o.status_verifikasi = 'terverifikasi' THEN 1 ELSE 0 END AS aktif";

function user_now() {
    if (!isset($_SESSION['uid'])) return null;
    $u = ints(q_row(SQL_USER . " FROM users u LEFT JOIN organisasi o ON o.id_organisasi = u.id_organisasi
        WHERE u.id_user = :id", ['id' => $_SESSION['uid']]), 'org', 'aktif');
    // Sesi harus cocok dengan akunnya (email disimpan saat login) dan akun masih aktif.
    if (!$u || strtolower((string)$u['email']) !== strtolower((string)($_SESSION['uemail'] ?? '')) || !(int)$u['aktif']) {
        unset($_SESSION['uid'], $_SESSION['uemail']);
        return null;
    }
    return $u;
}
function cari_user_email(string $email): ?array {
    return ints(q_row(SQL_USER . ", u.password AS hash FROM users u LEFT JOIN organisasi o ON o.id_organisasi = u.id_organisasi
        WHERE lower(u.email) = lower(:e)", ['e' => $email]), 'org', 'aktif');
}
function terverifikasi(array $u): bool {
    if (($u['role'] ?? '') === 'admin') return true;
    if (empty($u['org'])) return false;
    return q_val("SELECT status_verifikasi FROM organisasi WHERE id_organisasi = :id", ['id' => $u['org']]) === 'terverifikasi';
}
function require_login(array $roles = []): array {
    $u = user_now();
    if (!$u) { set_flash('error', 'Silakan login terlebih dahulu.'); redirect('login.php'); }
    if ($roles && !in_array($u['role'], array_map('strtolower', $roles), true)) {
        set_flash('error', 'Anda tidak punya akses ke halaman itu.');
        redirect('index.php');
    }
    return $u;
}
function wajib_verified(array $u, string $kembali): void {
    if (($u['role'] ?? '') !== 'admin' && empty($u['org'])) {
        set_flash('error', 'Akun Anda belum terhubung ke organisasi (OKI).');
        redirect($kembali);
    }
    if (!terverifikasi($u)) { set_flash('error', 'Akun OKI Anda sedang dinonaktifkan oleh Admin.'); redirect($kembali); }
}

/* ---------- organisasi ---------- */
function org_nama_ada(string $nama): bool { return (bool)q_val("SELECT 1 FROM organisasi WHERE lower(nama_organisasi) = lower(:n)", ['n' => $nama]); }
function email_ada(string $email): bool { return (bool)q_val("SELECT 1 FROM users WHERE lower(email) = lower(:e)", ['e' => $email]); }
function org_ada(int $id): bool { return (bool)q_val("SELECT 1 FROM organisasi WHERE id_organisasi = :id", ['id' => $id]); }

// Daftar OKI baru: buat organisasi dulu, lalu user yang mewakilinya.
// $pengurus = nama user (default: nama organisasi). Mengembalikan null bila sukses, atau pesan galat.
function daftar_oki(string $nama, string $jenis, string $kontak, string $email, string $hash, string $pengurus = ''): ?string {
    $pengurus = trim($pengurus) !== '' ? trim($pengurus) : $nama;
    try {
        return transaksi(function () use ($nama, $jenis, $kontak, $email, $hash, $pengurus) {
            $oid = (int)q_val("INSERT INTO organisasi (nama_organisasi, jenis_oki, kontak, status_verifikasi)
                VALUES (:n, :j, :k, 'menunggu') RETURNING id_organisasi",
                ['n' => $nama, 'j' => $jenis, 'k' => $kontak]);
            q("INSERT INTO users (id_organisasi, nama, email, password, role) VALUES (:o, :nm, :e, :h, 'oki')",
                ['o' => $oid, 'nm' => $pengurus, 'e' => $email, 'h' => $hash]);
            return null;
        });
    } catch (PDOException $e) {
        if (kode_unik($e)) return 'Nama organisasi atau email sudah terdaftar.';
        throw $e;
    }
}
function statistik_beranda(?int $orgPemilik): array {
    $s = q_row("SELECT
        (SELECT COUNT(*) FROM barang WHERE status <> 'nonaktif') AS aktif,
        (SELECT COUNT(*) FROM organisasi WHERE status_verifikasi = 'terverifikasi') AS oki_ok,
        (SELECT COUNT(*) FROM peminjaman WHERE status IN ('menunggu', 'diproses', 'disetujui', 'dipinjam')) AS jalan");
    $s['masuk'] = $orgPemilik === null ? 0 :
        (int)q_val("SELECT COUNT(*) FROM peminjaman WHERE id_organisasi_pemilik = :o AND status = 'menunggu'", ['o' => $orgPemilik]);
    return array_map('intval', $s);
}
// Satu baris per organisasi; email/akun diambil dari user pertama organisasi tersebut.
function daftar_org(bool $hanya_aktif = false): array {
    $sql = "SELECT o.id_organisasi AS id, o.id_organisasi AS id_organisasi, o.id_organisasi AS akun_id,
                   o.nama_organisasi AS nama, o.jenis_oki AS jenis, o.kontak,
                   o.status_verifikasi AS verif,
                   CASE WHEN o.status_verifikasi = 'terverifikasi' THEN 'aktif' ELSE 'nonaktif' END AS status,
                   CASE WHEN o.status_verifikasi = 'terverifikasi' THEN 1 ELSE 0 END AS aktif,
                   u.email, u.nama AS nama_user, u.role
            FROM organisasi o
            LEFT JOIN LATERAL (
                SELECT email, nama, role
                FROM users
                WHERE id_organisasi = o.id_organisasi
                ORDER BY id_user
                LIMIT 1
            ) u ON TRUE";
    if ($hanya_aktif) $sql .= " WHERE o.status_verifikasi = 'terverifikasi'";
    return q_all($sql . " ORDER BY o.nama_organisasi ASC");
}
function set_verifikasi(int $org, string $status): void {
    q("UPDATE organisasi SET status_verifikasi = :s WHERE id_organisasi = :id", ['s' => $status, 'id' => $org]);
}
function set_status_akun_org(int $org, bool $aktif): void {
    set_verifikasi($org, $aktif ? 'terverifikasi' : 'ditolak');
}
function toggle_akun_org(int $org): bool {
    $sekarang = q_val("SELECT status_verifikasi FROM organisasi WHERE id_organisasi = :id", ['id' => $org]);
    $baruAktif = $sekarang !== 'terverifikasi';
    set_status_akun_org($org, $baruAktif);
    return $baruAktif;
}

/* ---------- foto barang (hanya URL / path relatif) ---------- */
function base_url_path(): string {
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if (preg_match('#/(oki/barang)/[^/]+\.php$#', $script)) {
        return '../..';
    }
    if (preg_match('#/(katalog|oki|admin)/[^/]+\.php$#', $script)) {
        return '..';
    }
    return '.';
}
function url_foto_barang(?string $raw): string
{
    $raw = trim((string)$raw);
    if ($raw === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $raw)) {
        return $raw;
    }
    $rel = ltrim($raw, '/');
    if (preg_match('#^foto\.php\?id=\d+$#', $rel)) {
        return url($rel);
    }
    if (!is_file(dirname(__DIR__) . '/' . $rel)) {
        return '';
    }
    return url($rel);
}

// Menambah kunci foto_url dari kolom foto_raw (url_foto foto utama).
function lampirkan_foto_url(array $r): array {
    $r = ints($r, 'id', 'org', 'tersedia', 'id_foto');
    $r['foto_url'] = url_foto_barang($r['foto_raw'] ?? null);
    return $r;
}
function daftar_foto(int $barang): array {
    $rows = q_all("SELECT id_foto, url_foto, is_utama FROM foto_barang
                   WHERE id_barang = :b ORDER BY is_utama DESC, id_foto ASC", ['b' => $barang]);
    foreach ($rows as &$r) $r['foto_url'] = url_foto_barang($r['url_foto']);
    return $rows;
}
// Tambah foto. Foto pertama otomatis jadi utama. Mengembalikan id_foto.
function tambah_foto(int $barang, string $url, bool $utama = false): int {
    $id = 0;
    transaksi(function () use (&$id, $barang, $url, $utama) {
        $belum_ada = !q_val("SELECT 1 FROM foto_barang WHERE id_barang = :b LIMIT 1", ['b' => $barang]);
        $utama = $utama || $belum_ada;
        if ($utama) q("UPDATE foto_barang SET is_utama = FALSE WHERE id_barang = :b", ['b' => $barang]);
        $id = (int)q_val("INSERT INTO foto_barang (id_barang, url_foto, is_utama)
            VALUES (:b, :u, CAST(:ut AS boolean)) RETURNING id_foto",
            ['b' => $barang, 'u' => $url, 'ut' => $utama ? 'true' : 'false']);
        return null;
    });
    return $id;
}
function jadikan_foto_utama(int $id_foto): void {
    transaksi(function () use ($id_foto) {
        $b = q_val("SELECT id_barang FROM foto_barang WHERE id_foto = :f", ['f' => $id_foto]);
        if (!$b) return null;
        q("UPDATE foto_barang SET is_utama = FALSE WHERE id_barang = :b", ['b' => $b]);
        q("UPDATE foto_barang SET is_utama = TRUE WHERE id_foto = :f", ['f' => $id_foto]);
        return null;
    });
}
function hapus_foto(int $id_foto): void {
    $r = q_row("DELETE FROM foto_barang WHERE id_foto = :f RETURNING id_barang, url_foto, is_utama", ['f' => $id_foto]);
    if (!$r) return;
    // Bila yang dihapus foto utama, jadikan foto tertua yang tersisa sebagai utama.
    if ($r['is_utama']) {
        q("UPDATE foto_barang SET is_utama = TRUE WHERE id_foto = (
              SELECT id_foto FROM foto_barang WHERE id_barang = :b ORDER BY id_foto LIMIT 1)",
            ['b' => $r['id_barang']]);
    }
    // Hapus blob database (foto.php?id=...) atau file lokal jika tidak dipakai barang lain; URL eksternal dibiarkan.
    $val = trim((string)$r['url_foto']);
    if ($val !== '' && !preg_match('#^https?://#i', $val)) {
        $masihDipakai = (bool)q_val("SELECT 1 FROM foto_barang WHERE url_foto = :u LIMIT 1", ['u' => $val]);
        if (!$masihDipakai) {
            if (preg_match('#^foto\.php\?id=(\d+)$#', ltrim($val, '/'), $m)) {
                try {
                    q("DELETE FROM foto_blob WHERE id_blob = :id", ['id' => (int)$m[1]]);
                } catch (Throwable $ignore) {
                }
            } else {
                $file = dirname(__DIR__) . '/' . ltrim($val, '/');
                if (is_file($file)) @unlink($file);
            }
        }
    }
}

/* ---------- beranda: barang tersedia ---------- */
// Unit milik OKI lain (terverifikasi) yang bisa dipinjam hari ini.
function barang_tersedia(int $org_id, int $limit = 3): array {
    $hari = hari_ini();
    $rows = q_all("
        SELECT b.id_barang AS id, b.kode_barang AS kode, b.nama_barang AS nama,
               f.id_foto, f.url_foto AS foto_raw, o.nama_organisasi AS pemilik_nama,
               1 AS tersedia
        FROM barang b
        JOIN organisasi o ON o.id_organisasi = b.id_organisasi
        " . SQL_FOTO_UTAMA . "
        WHERE b.status = 'tersedia'
          AND o.status_verifikasi = 'terverifikasi'
          AND b.id_organisasi <> :org
          AND NOT " . sql_bentrok_param() . "
        ORDER BY b.id_barang DESC
        LIMIT " . max(1, $limit),
        ['org' => $org_id] + par_bentrok($hari, $hari)
    );
    return array_map('lampirkan_foto_url', $rows);
}

// Unit milik $org yang berstatus tersedia (tidak sedang dipinjam / pemeliharaan / nonaktif).
// 'tersedia' = 1 bila unit bebas pada $hari, 0 bila pada $hari sedang terjadwal.
function barang_aktif_org(int $org, ?string $hari = null): array {
    $hari = $hari ?: hari_ini();
    $rows = q_all("
        SELECT b.id_barang AS id, b.kode_barang AS kode, b.nama_barang AS nama,
               b.kondisi, b.maks_hari AS maks, b.status,
               f.id_foto, f.url_foto AS foto_raw,
               CASE WHEN NOT " . sql_bentrok_param() . " THEN 1 ELSE 0 END AS tersedia
        FROM barang b
        JOIN organisasi o ON o.id_organisasi = b.id_organisasi
        " . SQL_FOTO_UTAMA . "
        WHERE b.id_organisasi = :org
          AND b.status = 'tersedia'
          AND o.status_verifikasi = 'terverifikasi'
        ORDER BY b.nama_barang, b.kode_barang
    ", ['org' => $org] + par_bentrok($hari, $hari));
    return array_map(fn($r) => lampirkan_foto_url(ints($r, 'id', 'maks', 'tersedia')), $rows);
}

/* ---------- barang ---------- */
function daftar_kategori(): array {
    return q_all("SELECT id_kategori AS id, nama_kategori AS nama FROM kategori ORDER BY nama_kategori");
}
function kategori_ada($id): bool {
    return (bool)q_val("SELECT 1 FROM kategori WHERE id_kategori = :id", ['id' => (int)$id]);
}
function kode_barang_ada(string $kode, int $kecuali_id = 0): bool {
    return (bool)q_val("SELECT 1 FROM barang WHERE lower(kode_barang) = lower(:k) AND id_barang <> :id",
        ['k' => $kode, 'id' => $kecuali_id]);
}
// Saran kode berikutnya: PREFIX-001, PREFIX-002, ... (mis. LPT-003).
function kode_barang_berikutnya(string $prefix): string {
    $prefix = strtoupper(trim($prefix));
    $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $prefix) . '-%';
    $maks = 0;
    foreach (q_all("SELECT kode_barang FROM barang WHERE kode_barang LIKE :l", ['l' => $like]) as $r) {
        if (preg_match('/-(\d+)$/', $r['kode_barang'], $m)) $maks = max($maks, (int)$m[1]);
    }
    return sprintf('%s-%03d', $prefix, $maks + 1);
}

// Katalog: semua unit non-nonaktif milik OKI aktif. tersedia = 1 hanya bila status 'tersedia' dan bebas pada $hari.
function katalog_barang(string $hari): array {
    $rows = q_all("
        SELECT b.id_barang AS id, b.id_organisasi AS org, o.nama_organisasi AS org_nama,
               k.nama_kategori AS kategori, b.kode_barang AS kode, b.nama_barang AS nama,
               b.kondisi, b.maks_hari AS maks, b.status, b.lokasi,
               f.id_foto, f.url_foto AS foto_raw,
               CASE WHEN b.status = 'tersedia' AND NOT " . sql_bentrok_param() . " THEN 1 ELSE 0 END AS tersedia
        FROM barang b
        JOIN organisasi o ON o.id_organisasi = b.id_organisasi
        JOIN kategori k ON k.id_kategori = b.id_kategori
        " . SQL_FOTO_UTAMA . "
        WHERE b.status <> 'nonaktif'
          AND o.status_verifikasi = 'terverifikasi'
        ORDER BY b.nama_barang, b.kode_barang
    ", par_bentrok($hari, $hari));
    return array_map('lampirkan_foto_url', $rows);
}
// Semua unit milik $org beserta status pemantauan (keluar/terlambat bernilai 0 atau 1).
function barang_milik(int $org): array {
    $rows = q_all("
        SELECT b.id_barang AS id, b.kode_barang AS kode, k.nama_kategori AS kategori,
               b.nama_barang AS nama, b.maks_hari AS maks, b.kondisi, b.status, b.lokasi,
               b.nama_penanggung_jawab AS pj_nama, b.no_telp_penanggung_jawab AS pj_telp,
               f.id_foto, f.url_foto AS foto_raw,
               EXISTS (SELECT 1 FROM detail_peminjaman dp WHERE dp.id_barang = b.id_barang) AS pernah_dipinjam,
               (" . sql_keluar() . ")::int AS keluar,
               (" . sql_keluar("AND pk2.tgl_kembali < CAST(:hari AS date)") . ")::int AS terlambat
        FROM barang b
        JOIN kategori k ON k.id_kategori = b.id_kategori
        " . SQL_FOTO_UTAMA . "
        WHERE b.id_organisasi = :org
        ORDER BY b.nama_barang, b.kode_barang
    ", ['org' => $org, 'hari' => hari_ini()]);
    return array_map(fn($r) => lampirkan_foto_url(ints($r, 'maks', 'keluar', 'terlambat')), $rows);
}
// Status pemantauan unit: tersedia / sedang dipinjam / terlambat / pemeliharaan / nonaktif.
function status_pantau(array $b): string {
    $s = $b['status'] ?? '';
    if ($s === 'nonaktif' || $s === 'pemeliharaan') return $s;
    if ((int)($b['terlambat'] ?? 0) > 0) return 'terlambat';
    if ((int)($b['keluar'] ?? 0) > 0) return 'sedang dipinjam';
    return 'tersedia';
}
function get_barang(int $id): ?array {
    $r = q_row("SELECT b.id_barang AS id, b.id_organisasi AS org, o.nama_organisasi AS org_nama,
            o.status_verifikasi AS org_verif, k.nama_kategori AS kategori, b.nama_barang AS nama,
            b.kode_barang AS kode, b.deskripsi, b.id_kategori AS kat_id, b.kondisi, b.lokasi,
            b.maks_hari AS maks, b.status,
            b.nama_penanggung_jawab AS pj_nama, b.no_telp_penanggung_jawab AS pj_telp,
            f.id_foto, f.url_foto AS foto_raw
        FROM barang b
        JOIN organisasi o ON o.id_organisasi = b.id_organisasi
        JOIN kategori k ON k.id_kategori = b.id_kategori
        " . SQL_FOTO_UTAMA . "
        WHERE b.id_barang = :id", ['id' => $id]);
    return $r ? lampirkan_foto_url(ints($r, 'id', 'org', 'maks', 'kat_id')) : null;
}
// Tambah satu unit barang. $foto_url (opsional) disimpan sebagai foto utama. Kode duplikat -> PDOException 23505.
function tambah_barang(int $org, int $kategori, string $kode, string $nama, string $pj_nama, string $pj_telp,
                       ?int $maks, string $kondisi, string $lokasi, string $deskripsi = '', ?string $foto_url = null): int {
    $id = 0;
    transaksi(function () use (&$id, $org, $kategori, $kode, $nama, $pj_nama, $pj_telp, $maks, $kondisi, $lokasi, $deskripsi, $foto_url) {
        $id = (int)q_val("INSERT INTO barang (id_organisasi, id_kategori, kode_barang, nama_barang, deskripsi,
                nama_penanggung_jawab, no_telp_penanggung_jawab, kondisi, status, lokasi, maks_hari)
            VALUES (:o, :k, :kode, :n, :d, :pj, :tel, :kd, 'tersedia', :l, :m) RETURNING id_barang",
            ['o' => $org, 'k' => $kategori, 'kode' => $kode, 'n' => $nama, 'd' => $deskripsi,
             'pj' => $pj_nama, 'tel' => $pj_telp, 'kd' => $kondisi, 'l' => $lokasi, 'm' => $maks]);
        if ($foto_url !== null && trim($foto_url) !== '') {
            q("INSERT INTO foto_barang (id_barang, url_foto, is_utama) VALUES (:b, :u, TRUE)",
                ['b' => $id, 'u' => $foto_url]);
        }
        return null;
    });
    return $id;
}
// Ubah status unit: 'tersedia' / 'pemeliharaan' / 'nonaktif'. Unit yang sedang dipinjam tidak bisa diubah.
function ubah_status_barang(int $id, string $status): ?string {
    if (!in_array($status, ['tersedia', 'pemeliharaan', 'nonaktif'], true)) return 'Status barang tidak valid.';
    $sekarang = q_val("SELECT status FROM barang WHERE id_barang = :id", ['id' => $id]);
    if ($sekarang === null) return 'Barang tidak ditemukan.';
    if ($sekarang === 'dipinjam') return 'Barang sedang dipinjam, status tidak dapat diubah.';
    if ($status !== 'tersedia' && barang_terjadwal($id)) return 'Barang masih punya peminjaman yang disetujui/berjalan.';
    q("UPDATE barang SET status = :s WHERE id_barang = :id", ['s' => $status, 'id' => $id]);
    return null;
}
// Aktif <-> nonaktif. Unit yang sedang dipinjam atau masih terjadwal dibiarkan (kembalian: null / pesan galat).
function toggle_barang(int $id): ?string {
    $s = q_val("SELECT status FROM barang WHERE id_barang = :id", ['id' => $id]);
    if ($s === null) return 'Barang tidak ditemukan.';
    return ubah_status_barang($id, $s === 'nonaktif' ? 'tersedia' : 'nonaktif');
}
function barang_pernah_dipinjam(int $id): bool {
    return (bool)q_val("SELECT 1 FROM detail_peminjaman WHERE id_barang = :id LIMIT 1", ['id' => $id]);
}
// Unit masih punya peminjaman disetujui/dipinjam yang belum dikembalikan (masa depan maupun berjalan).
function barang_terjadwal(int $id): bool {
    return (bool)q_val("SELECT " . sql_bentrok("DATE '1900-01-01'", "DATE '9999-12-31'", '0', 'CAST(:id AS integer)') . " AS x", ['id' => $id]);
}
function hapus_barang(int $id): void {
    $fotos = q_all("SELECT id_foto FROM foto_barang WHERE id_barang = :id", ['id' => $id]);
    foreach ($fotos as $f) hapus_foto((int)$f['id_foto']);
    q("DELETE FROM barang WHERE id_barang = :id", ['id' => $id]);
}
// Mengembalikan null bila sukses, atau pesan galat.
function ubah_barang(int $id, int $kategori, string $kode, string $nama, string $deskripsi,
                     string $pj_nama, string $pj_telp, ?int $maks, string $kondisi, string $lokasi): ?string {
    try {
        return transaksi(function () use ($id, $kategori, $kode, $nama, $deskripsi, $pj_nama, $pj_telp, $maks, $kondisi, $lokasi) {
            q("SELECT id_barang FROM barang WHERE id_barang = :id FOR UPDATE", ['id' => $id]);
            q("UPDATE barang SET
                    id_kategori = :k, kode_barang = :kode, nama_barang = :n, deskripsi = :d,
                    nama_penanggung_jawab = :pj, no_telp_penanggung_jawab = :tel,
                    maks_hari = :m, kondisi = :kd, lokasi = :l
               WHERE id_barang = :id",
                ['k' => $kategori, 'kode' => $kode, 'n' => $nama, 'd' => $deskripsi, 'pj' => $pj_nama,
                 'tel' => $pj_telp, 'm' => $maks, 'kd' => $kondisi, 'l' => $lokasi, 'id' => $id]);
            return null;
        });
    } catch (PDOException $e) {
        if (kode_unik($e)) return 'Kode barang sudah dipakai unit lain.';
        throw $e;
    }
}

/* ---------- pencarian & kalender ---------- */
// $f: q, kategori, jenis, dari, sampai, ada, kecuali_org. tersedia = 1 bila unit bebas di SELURUH rentang dari..sampai.
function cari_barang(array $f = [], bool $hanya_aktif = false): array {
    $dari = !empty($f['dari']) ? $f['dari'] : hari_ini();
    $sampai = !empty($f['sampai']) ? $f['sampai'] : $dari;
    $p = par_bentrok($dari, $sampai);
    $w = [];

    if ($hanya_aktif) $w[] = "b.status <> 'nonaktif' AND o.status_verifikasi = 'terverifikasi'";
    if (!empty($f['q'])) {
        $w[] = "(b.nama_barang ILIKE :q1 OR b.deskripsi ILIKE :q2 OR b.kode_barang ILIKE :q3)";
        $p['q1'] = $p['q2'] = $p['q3'] = '%' . $f['q'] . '%';
    }
    if (!empty($f['kategori'])) { $w[] = "b.id_kategori = :kat"; $p['kat'] = (int)$f['kategori']; }
    if (!empty($f['jenis']))    { $w[] = "o.jenis_oki = :jenis"; $p['jenis'] = $f['jenis']; }
    // Sembunyikan barang milik organisasi tertentu (mis. katalog OKI tidak menampilkan barang sendiri)
    if (!empty($f['kecuali_org'])) { $w[] = "b.id_organisasi <> :ko"; $p['ko'] = (int)$f['kecuali_org']; }

    $sql = "
        SELECT b.id_barang AS id, b.id_organisasi AS org,
               o.nama_organisasi AS org_nama, o.nama_organisasi AS org_name, o.jenis_oki AS jenis,
               k.nama_kategori AS kategori, b.kode_barang AS kode, b.nama_barang AS nama, b.deskripsi,
               b.status, b.kondisi, b.maks_hari AS maks, b.lokasi,
               f.id_foto, f.url_foto AS foto_raw,
               CASE WHEN b.status = 'tersedia' AND NOT " . sql_bentrok_param() . " THEN 1 ELSE 0 END AS tersedia
        FROM barang b
        JOIN organisasi o ON o.id_organisasi = b.id_organisasi
        JOIN kategori k ON k.id_kategori = b.id_kategori
        " . SQL_FOTO_UTAMA;
    if ($w) $sql .= " WHERE " . implode(' AND ', $w);
    $sql .= " ORDER BY b.nama_barang, b.kode_barang";

    $rows = array_map('lampirkan_foto_url', q_all($sql, $p));
    if (!empty($f['ada'])) $rows = array_values(array_filter($rows, fn($r) => (int)$r['tersedia'] > 0));
    return $rows;
}
// Status pemakaian unit untuk setiap hari awal..akhir. Hasil: ['YYYY-MM-DD' => 0|1] (1 = terpakai).
function terpakai_per_hari(int $barang, string $awal, string $akhir): array {
    $n = (int)(new DateTime($awal))->diff(new DateTime($akhir))->days;
    $rows = q_all("
        SELECT to_char(g.hari, 'YYYY-MM-DD') AS tgl,
               (" . sql_bentrok('g.hari', 'g.hari', '0', 'CAST(:barang AS integer)') . ")::int AS terpakai
        FROM (
            SELECT CAST(:awal AS date) + i AS hari
            FROM generate_series(0, CAST(:n AS integer)) AS i
        ) g
        ORDER BY g.hari
    ", ['barang' => $barang, 'awal' => $awal, 'n' => $n]);
    $out = [];
    foreach ($rows as $r) $out[$r['tgl']] = (int)$r['terpakai'];
    return $out;
}
function jadwal_barang(int $barang, string $awal, string $akhir): array {
    return q_all("SELECT p.id_peminjaman AS id, po.nama_organisasi AS peminjam, u.nama AS user_peminjam,
            p.tgl_pinjam, p.tgl_kembali AS tgl_rencana, p.status, p.keperluan,
            p.nama_penanggung_jawab AS pj_nama, p.no_telp_penanggung_jawab AS pj_telp
        FROM detail_peminjaman dp
        JOIN peminjaman p ON p.id_peminjaman = dp.id_peminjaman
        JOIN users u ON u.id_user = p.id_user_peminjam
        LEFT JOIN organisasi po ON po.id_organisasi = u.id_organisasi
        WHERE dp.id_barang = :b
          AND dp.status_persetujuan = 'disetujui'
          AND p.status IN ('disetujui', 'dipinjam')
          AND p.tgl_pinjam <= CAST(:akhir AS date) AND p.tgl_kembali >= CAST(:awal AS date)
        ORDER BY p.tgl_pinjam, p.id_peminjaman", ['b' => $barang, 'akhir' => $akhir, 'awal' => $awal]);
}

/* ---------- kategori (admin) ---------- */
function kategori_dengan_jumlah(): array {
    return q_all("SELECT k.id_kategori AS id, k.id_kategori, k.nama_kategori AS nama,
                   (SELECT COUNT(*) FROM barang b WHERE b.id_kategori = k.id_kategori) AS jumlah
            FROM kategori k ORDER BY k.nama_kategori ASC");
}
function simpan_kategori(int $id, string $nama): ?string {
    if (q_val("SELECT 1 FROM kategori WHERE lower(nama_kategori) = lower(:n) AND id_kategori <> :id", ['n' => $nama, 'id' => $id]))
        return 'Nama kategori sudah ada.';
    try {
        if ($id === 0) q("INSERT INTO kategori (nama_kategori) VALUES (:n)", ['n' => $nama]);
        else q("UPDATE kategori SET nama_kategori = :n WHERE id_kategori = :id", ['n' => $nama, 'id' => $id]);
        return null;
    } catch (PDOException $e) {
        if (kode_unik($e)) return 'Nama kategori sudah ada.';
        throw $e;
    }
}
function hapus_kategori(int $id): ?string {
    if (q_val("SELECT 1 FROM barang WHERE id_kategori = :id LIMIT 1", ['id' => $id]))
        return 'Kategori tidak dapat dihapus karena masih digunakan oleh barang.';
    q("DELETE FROM kategori WHERE id_kategori = :id", ['id' => $id]);
    return null;
}

/* ---------- profil & akun ---------- */
function get_org(int $id): ?array {
    return ints(q_row("SELECT id_organisasi AS id, nama_organisasi AS nama, jenis_oki AS jenis, kontak, status_verifikasi AS verif,
            CASE WHEN status_verifikasi = 'terverifikasi' THEN 1 ELSE 0 END AS aktif
        FROM organisasi WHERE id_organisasi = :id", ['id' => $id]), 'id', 'aktif');
}
// Nama user (pengurus) dari users.nama.
function nama_pengurus($user_id) {
    return q_val("SELECT nama FROM users WHERE id_user = :user_id", ['user_id' => $user_id]);
}
function ubah_profil(int $org, int $uid, string $nama, string $jenis, string $kontak, string $pengurus): ?string {
    try {
        return transaksi(function () use ($org, $uid, $nama, $jenis, $kontak, $pengurus) {
            q("UPDATE organisasi SET nama_organisasi = :n, jenis_oki = :j, kontak = :k WHERE id_organisasi = :id",
                ['n' => $nama, 'j' => $jenis, 'k' => $kontak, 'id' => $org]);
            if (trim($pengurus) !== '') {
                q("UPDATE users SET nama = :n WHERE id_user = :u", ['n' => trim($pengurus), 'u' => $uid]);
            }
            return null;
        });
    } catch (PDOException $e) {
        if (kode_unik($e)) return 'Nama organisasi sudah dipakai OKI lain.';
        throw $e;
    }
}
function ganti_password($user_id, $password_lama, $password_baru) {
    $hash = q_val("SELECT password FROM users WHERE id_user = :user_id", ['user_id' => $user_id]);
    if (!$hash || !password_verify($password_lama, $hash)) return false;
    q("UPDATE users SET password = :hash WHERE id_user = :user_id",
        ['hash' => password_hash($password_baru, PASSWORD_DEFAULT), 'user_id' => $user_id]);
    return true;
}
function org_punya_peminjaman(int $id): bool {
    return (bool)q_val("SELECT 1
        FROM peminjaman p
        JOIN users u ON u.id_user = p.id_user_peminjam
        WHERE u.id_organisasi = :a OR p.id_organisasi_pemilik = :b
        LIMIT 1", ['a' => $id, 'b' => $id]);
}
function hapus_org(int $id): ?string {
    if (org_punya_peminjaman($id)) return 'OKI sudah punya riwayat peminjaman, tidak bisa dihapus.';
    return transaksi(function () use ($id) {
        foreach (q_all("SELECT id_barang FROM barang WHERE id_organisasi = :id", ['id' => $id]) as $b)
            hapus_foto_barang_semua((int)$b['id_barang']);
        q("DELETE FROM barang WHERE id_organisasi = :id", ['id' => $id]);
        q("DELETE FROM users WHERE id_organisasi = :id AND role <> 'admin'", ['id' => $id]);
        q("DELETE FROM organisasi WHERE id_organisasi = :id", ['id' => $id]);
        return null;
    });
}
function hapus_foto_barang_semua(int $barang): void {
    foreach (q_all("SELECT id_foto FROM foto_barang WHERE id_barang = :b", ['b' => $barang]) as $f)
        hapus_foto((int)$f['id_foto']);
}

/* ---------- dashboard ---------- */
function dashboard_oki(int $org): array {
    $s = q_row("SELECT
        (SELECT COUNT(*) FROM barang WHERE id_organisasi = :o1) AS total_barang,
        (SELECT COUNT(*) FROM peminjaman WHERE id_organisasi_pemilik = :o2 AND status = 'menunggu') AS masuk,
        (SELECT COUNT(*) FROM peminjaman p JOIN users u ON u.id_user = p.id_user_peminjam
          WHERE (p.id_organisasi_pemilik = :o3 OR u.id_organisasi = :o4)
            AND p.status IN ('disetujui', 'dipinjam')) AS aktif,
        (SELECT COUNT(*) FROM peminjaman p JOIN users u ON u.id_user = p.id_user_peminjam
          WHERE p.id_organisasi_pemilik = :o5 OR u.id_organisasi = :o6) AS total",
        ['o1' => $org, 'o2' => $org, 'o3' => $org, 'o4' => $org, 'o5' => $org, 'o6' => $org]);
    return array_map('intval', $s);
}
function dashboard_admin(): array {
    $s = q_row("SELECT
        (SELECT COUNT(*) FROM organisasi WHERE status_verifikasi = 'terverifikasi') AS oki_aktif,
        (SELECT COUNT(*) FROM organisasi WHERE status_verifikasi <> 'terverifikasi') AS oki_nonaktif,
        (SELECT COUNT(*) FROM organisasi WHERE status_verifikasi = 'menunggu') AS oki_menunggu,
        (SELECT COUNT(*) FROM organisasi) AS oki_total,
        (SELECT COUNT(*) FROM barang WHERE status <> 'nonaktif') AS barang_aktif,
        (SELECT COUNT(*) FROM peminjaman WHERE status IN ('menunggu', 'diproses', 'disetujui', 'dipinjam')) AS berjalan,
        (SELECT COUNT(*) FROM peminjaman) AS total,
        (SELECT COUNT(*) FROM peminjaman WHERE status = 'dipinjam' AND tgl_kembali < CAST(:h AS date)) AS terlambat",
        ['h' => hari_ini()]);
    return array_map('intval', $s);
}

/* ---------- query peminjaman (dipakai bersama) ---------- */
// Kunci penting: peminjam (id organisasi peminjam), pemilik, tgl_rencana, tgl_aktual (dari view),
// alasan (gabungan alasan penolakan per barang), pj_nama/pj_telp (penanggung jawab peminjaman),
// user_peminjam_* (user yang mengajukan).
const SQL_PINJAM = "SELECT p.*, p.id_peminjaman AS id,
        u.id_organisasi AS id_organisasi_peminjam,
        u.id_organisasi AS peminjam, p.id_organisasi_pemilik AS pemilik,
        p.tgl_kembali AS tgl_rencana, v.tgl_kembali_aktual AS tgl_aktual,
        v.alasan_penolakan AS alasan, v.durasi_hari, v.is_terlambat, v.hari_terlambat,
        p.nama_penanggung_jawab AS pj_nama, p.no_telp_penanggung_jawab AS pj_telp,
        u.nama AS user_peminjam_nama, u.email AS user_peminjam_email,
        po.nama_organisasi AS peminjam_nama, po.jenis_oki AS jenis_peminjam, po.jenis_oki AS peminjam_jenis,
        po.kontak AS peminjam_kontak, pk.nama_organisasi AS pemilik_nama,
        (SELECT string_agg(b.nama_barang || ' (' || b.kode_barang || ')', ', ' ORDER BY b.nama_barang, b.kode_barang)
           FROM detail_peminjaman dp JOIN barang b ON b.id_barang = dp.id_barang
          WHERE dp.id_peminjaman = p.id_peminjaman) AS item_teks,
        (SELECT string_agg(DISTINCT k.nama_kategori, ', ')
           FROM detail_peminjaman dp JOIN barang b ON b.id_barang = dp.id_barang
           JOIN kategori k ON k.id_kategori = b.id_kategori
          WHERE dp.id_peminjaman = p.id_peminjaman) AS kategori_teks
    FROM peminjaman p
    JOIN users u ON u.id_user = p.id_user_peminjam
    LEFT JOIN organisasi po ON po.id_organisasi = u.id_organisasi
    LEFT JOIN organisasi pk ON pk.id_organisasi = p.id_organisasi_pemilik
    LEFT JOIN v_peminjaman_status v ON v.id_peminjaman = p.id_peminjaman";

// $id_org = 0 untuk semua OKI (admin).
function peminjaman_terbaru(int $id_org = 0, int $limit = 5): array {
    $sql = SQL_PINJAM;
    $params = [];
    if ($id_org > 0) {
        $sql .= " WHERE u.id_organisasi = :o1 OR p.id_organisasi_pemilik = :o2";
        $params = ['o1' => $id_org, 'o2' => $id_org];
    }
    return q_all($sql . " ORDER BY p.tgl_pengajuan DESC, p.id_peminjaman DESC LIMIT " . max(1, $limit), $params);
}

/* ---------- laporan ---------- */
// $bulan = YYYY-MM (tanggal pengajuan). Filter kosong/0 berarti semua.
function laporan_peminjaman($bulan, $org_id, $jenis_peminjam, $kategori_id) {
    $sql = SQL_PINJAM . " WHERE 1=1";
    $params = [];
    if (!empty($bulan))                              { $sql .= " AND to_char(p.tgl_pengajuan AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM') = :bulan"; $params['bulan'] = $bulan; }
    if (!empty($org_id) && (int)$org_id > 0)         { $sql .= " AND (u.id_organisasi = :org_peminjam OR p.id_organisasi_pemilik = :org_pemilik)"; $params['org_peminjam'] = (int)$org_id; $params['org_pemilik'] = (int)$org_id; }
    if (!empty($jenis_peminjam))                     { $sql .= " AND po.jenis_oki = :jenis_oki"; $params['jenis_oki'] = $jenis_peminjam; }
    if (!empty($kategori_id) && (int)$kategori_id > 0) {
        $sql .= " AND EXISTS (SELECT 1 FROM detail_peminjaman dp JOIN barang b ON b.id_barang = dp.id_barang WHERE dp.id_peminjaman = p.id_peminjaman AND b.id_kategori = :kat_id)";
        $params['kat_id'] = (int)$kategori_id;
    }
    return q_all($sql . " ORDER BY p.tgl_pinjam DESC, p.id_peminjaman DESC", $params);
}
// Inventaris per unit (1 baris = 1 unit fisik) beserta transaksi aktif atau riwayat peminjaman terakhirnya.
// keluar/tersedia/terlambat bernilai 0 atau 1.
function inventaris($kategori_id = 0, $org_id = 0, $jenis_oki = '') {
    $sql = "
        SELECT b.id_barang AS id, b.kode_barang AS kode, b.nama_barang AS nama,
               k.nama_kategori AS kategori, b.kondisi, b.status, b.lokasi,
               b.nama_penanggung_jawab AS pj_nama, b.no_telp_penanggung_jawab AS pj_telp,
               o.nama_organisasi AS org_nama, o.jenis_oki AS jenis,
               COALESCE(t.sedang_keluar, 0) AS keluar,
               CASE WHEN b.status = 'tersedia' AND NOT " . sql_bentrok(SQL_HARI_INI, SQL_HARI_INI) . " THEN 1 ELSE 0 END AS tersedia,
               CASE WHEN COALESCE(t.sedang_keluar, 0) = 1 AND t.tgl_kembali < " . SQL_HARI_INI . " THEN 1 ELSE 0 END AS terlambat,
               t.tgl_pinjam AS tanggal_pinjam,
               t.tgl_kembali AS tanggal_kembali,
               t.tgl_kembali_aktual AS tanggal_kembali_aktual,
               t.peminjam_nama
        FROM barang b
        LEFT JOIN kategori k ON k.id_kategori = b.id_kategori
        LEFT JOIN organisasi o ON o.id_organisasi = b.id_organisasi
        LEFT JOIN LATERAL (
            SELECT p.id_peminjaman,
                   p.tgl_pinjam,
                   p.tgl_kembali,
                   (pg.tgl_pengembalian AT TIME ZONE 'Asia/Jakarta')::date AS tgl_kembali_aktual,
                   po.nama_organisasi AS peminjam_nama,
                   CASE WHEN p.status = 'dipinjam' AND dk.id_detail_pengembalian IS NULL THEN 1 ELSE 0 END AS sedang_keluar
            FROM detail_peminjaman d
            JOIN peminjaman p ON p.id_peminjaman = d.id_peminjaman
            JOIN users u ON u.id_user = p.id_user_peminjam
            LEFT JOIN organisasi po ON po.id_organisasi = u.id_organisasi
            LEFT JOIN detail_pengembalian dk ON dk.id_detail = d.id_detail
            LEFT JOIN pengembalian pg ON pg.id_pengembalian = dk.id_pengembalian
            WHERE d.id_barang = b.id_barang
              AND d.status_persetujuan = 'disetujui'
              AND (
                  p.status IN ('dipinjam', 'selesai')
                  OR (p.status = 'disetujui' AND p.tgl_pinjam <= " . SQL_HARI_INI . ")
              )
            ORDER BY
                CASE
                    WHEN p.status = 'dipinjam' AND dk.id_detail_pengembalian IS NULL THEN 0
                    WHEN p.status = 'disetujui' AND dk.id_detail_pengembalian IS NULL THEN 1
                    ELSE 2
                END ASC,
                COALESCE((pg.tgl_pengembalian AT TIME ZONE 'Asia/Jakarta')::date, p.tgl_pinjam) DESC,
                p.id_peminjaman DESC
            LIMIT 1
        ) t ON TRUE
        WHERE b.status <> 'nonaktif'
    ";
    $params = [];
    if (!empty($kategori_id)) { $sql .= " AND b.id_kategori = :kat";   $params['kat'] = (int)$kategori_id; }
    if (!empty($org_id))      { $sql .= " AND b.id_organisasi = :org"; $params['org'] = (int)$org_id; }
    if (!empty($jenis_oki))   { $sql .= " AND o.jenis_oki = :jenis";   $params['jenis'] = $jenis_oki; }
    $sql .= " ORDER BY o.nama_organisasi ASC, b.nama_barang ASC, b.kode_barang ASC";

    return q_all($sql, $params);
}

/* ---------- logika peminjaman ---------- */
// Apakah unit bisa dipinjam pada rentang dari..sampai (status unit dan tidak ada bentrok jadwal).
// $kecuali = id peminjaman yang diabaikan (mis. saat persetujuan peminjaman itu sendiri).
function unit_tersedia(int $barang, string $dari, string $sampai, int $kecuali = 0): bool {
    return (bool)q_val("
        SELECT (b.status = 'tersedia' AND NOT " . sql_bentrok_param() . ")
        FROM barang b
        WHERE b.id_barang = :id
    ", par_bentrok($dari, $sampai, $kecuali) + ['id' => $barang]);
}
function nama_item(int $pid): string {
    return (string)q_val("SELECT string_agg(b.nama_barang || ' (' || b.kode_barang || ')', ', ' ORDER BY b.nama_barang, b.kode_barang)
        FROM detail_peminjaman dp JOIN barang b ON b.id_barang = dp.id_barang WHERE dp.id_peminjaman = :p", ['p' => $pid]);
}
// $mode: 'semua' (admin), 'masuk' (OKI sebagai pemilik), 'keluar' (OKI sebagai peminjam)
function daftar_peminjaman(string $mode, int $org_id = 0) {
    if ($mode === 'semua')  return q_all(SQL_PINJAM . " ORDER BY p.tgl_pengajuan DESC, p.id_peminjaman DESC");
    if ($mode === 'masuk')  return q_all(SQL_PINJAM . " WHERE p.id_organisasi_pemilik = :o ORDER BY p.tgl_pengajuan DESC, p.id_peminjaman DESC", ['o' => $org_id]);
    if ($mode === 'keluar') return q_all(SQL_PINJAM . " WHERE u.id_organisasi = :o ORDER BY p.tgl_pengajuan DESC, p.id_peminjaman DESC", ['o' => $org_id]);
    return [];
}
function get_peminjaman($id) {
    return q_row(SQL_PINJAM . " WHERE p.id_peminjaman = :id", ['id' => $id]);
}
// Satu baris per unit dalam peminjaman, lengkap dengan keputusan persetujuan dan data pengembaliannya.
// sudah_kembali / sisa_kembali bernilai 0 atau 1.
function item_peminjaman($pid): array {
    $rows = q_all("
        SELECT dp.id_detail, b.id_barang, b.kode_barang AS kode, b.nama_barang AS nama,
               b.kondisi AS kondisi_barang,
               f.id_foto, f.url_foto AS foto_raw,
               dp.status_persetujuan, dp.alasan_penolakan, dp.kondisi_keluar, dp.catatan,
               dk.kondisi_kembali, dk.catatan_kerusakan,
               to_char(pg.tgl_pengembalian AT TIME ZONE 'Asia/Jakarta', 'DD/MM/YYYY HH24:MI') AS waktu_kembali,
               (dk.id_detail_pengembalian IS NOT NULL)::int AS sudah_kembali,
               (dp.status_persetujuan = 'disetujui' AND dk.id_detail_pengembalian IS NULL)::int AS sisa_kembali,
               COALESCE(dk.kondisi_kembali, dp.kondisi_keluar) AS kondisi_terakhir
        FROM detail_peminjaman dp
        JOIN barang b ON b.id_barang = dp.id_barang
        " . SQL_FOTO_UTAMA . "
        LEFT JOIN detail_pengembalian dk ON dk.id_detail = dp.id_detail
        LEFT JOIN pengembalian pg ON pg.id_pengembalian = dk.id_pengembalian
        WHERE dp.id_peminjaman = :pid
        ORDER BY b.nama_barang, b.kode_barang
    ", ['pid' => $pid]);
    return array_map('lampirkan_foto_url', $rows);
}
function riwayat_peminjaman($pid): array {
    return q_all("SELECT to_char(l.created_at AT TIME ZONE 'Asia/Jakarta', 'DD/MM/YYYY HH24:MI') AS waktu,
                   to_char(l.created_at AT TIME ZONE 'Asia/Jakarta', 'DD/MM/YYYY HH24:MI') AS tanggal,
                   COALESCE(u.nama, 'Sistem') AS user_nama,
                   l.status_sebelumnya AS lama, l.status_baru AS baru, l.keterangan AS ket
            FROM log_status l LEFT JOIN users u ON u.id_user = l.id_user
            WHERE l.id_peminjaman = :pid ORDER BY l.created_at DESC, l.id_log DESC", ['pid' => $pid]);
}

// Buat pengajuan. $items = daftar id barang (atau array ['id' => ...]); satu baris barang = satu unit fisik.
// Mengembalikan id peminjaman, atau null bila gagal (pesan ada di $galat).
function buat_peminjaman(
    array $user,
    array $items,
    string $dari,
    string $sampai,
    string $keperluan,
    string $catatan,
    string $pj_nama,
    string $pj_telp,
    ?string &$galat = null
): ?int {
    $galat = null;

    $ids = [];
    foreach ($items as $it) {
        $id = (int)(is_array($it) ? ($it['id'] ?? 0) : $it);
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }
    $ids = array_values($ids);
    sort($ids);

    if (!$ids) {
        $galat = 'Pilih minimal satu barang.';
        return null;
    }
    if (empty($user['org'])) {
        $galat = 'Hanya akun OKI yang dapat mengajukan peminjaman.';
        return null;
    }
    if (trim($pj_nama) === '' || trim($pj_telp) === '') {
        $galat = 'Nama dan no. telepon penanggung jawab wajib diisi.';
        return null;
    }
    if ($sampai < $dari) {
        $galat = 'Tanggal kembali tidak boleh sebelum tanggal pinjam.';
        return null;
    }

    $pid = null;

    try {
        $galat = transaksi(function () use (&$pid, $user, $ids, $dari, $sampai, $keperluan, $catatan, $pj_nama, $pj_telp) {
            $orgPemilik = null;
            $daftar = [];

            foreach ($ids as $idBarang) {
                $b = get_barang($idBarang);
                if (!$b || $b['status'] !== 'tersedia') {
                    return 'Ada barang yang sedang dipinjam atau tidak tersedia untuk dipinjam.';
                }
                if ((int)$b['org'] === (int)$user['org']) {
                    return 'Tidak dapat meminjam barang milik organisasi sendiri.';
                }
                if ($b['org_verif'] !== 'terverifikasi') {
                    return 'Organisasi pemilik barang belum terverifikasi.';
                }

                if ($orgPemilik === null) {
                    $orgPemilik = (int)$b['org'];
                } elseif ($orgPemilik !== (int)$b['org']) {
                    return 'Barang dalam satu pengajuan harus berasal dari satu OKI pemilik.';
                }

                q("SELECT id_barang FROM barang WHERE id_barang = :id FOR UPDATE", ['id' => $idBarang]);

                if (!unit_tersedia($idBarang, $dari, $sampai)) {
                    return 'Barang ' . $b['nama'] . ' (' . $b['kode'] . ') sudah terpakai pada tanggal tersebut.';
                }

                $daftar[] = [
                    'id'   => $idBarang,
                    'nama' => $b['nama'],
                    'kode' => $b['kode'],
                ];
            }

            $pid = (int)q_val("
                INSERT INTO peminjaman (
                    id_user_peminjam, id_organisasi_pemilik, nama_penanggung_jawab,
                    no_telp_penanggung_jawab, tgl_pinjam, tgl_kembali, keperluan, catatan, status
                )
                VALUES (:u, :pk, :pj, :tel, :d, :s, :kp, :ct, 'menunggu')
                RETURNING id_peminjaman
            ", [
                'u'   => $user['id'],
                'pk'  => $orgPemilik,
                'pj'  => trim($pj_nama),
                'tel' => trim($pj_telp),
                'd'   => $dari,
                's'   => $sampai,
                'kp'  => $keperluan,
                'ct'  => $catatan,
            ]);

            if ($pid <= 0) {
                return 'Gagal membuat data peminjaman.';
            }

            foreach ($daftar as $b) {
                q("
                    INSERT INTO detail_peminjaman (id_peminjaman, id_barang, id_organisasi_pemilik)
                    VALUES (:p, :b, :o)
                ", [
                    'p' => $pid,
                    'b' => $b['id'],
                    'o' => $orgPemilik,
                ]);
            }

            q("
                INSERT INTO log_status (id_peminjaman, id_user, status_sebelumnya, status_baru, keterangan)
                VALUES (:p, :u, NULL, 'menunggu', 'Pengajuan dibuat')
            ", [
                'p' => $pid,
                'u' => $user['id'],
            ]);

            $peminjam = q_val(
                "SELECT nama_organisasi FROM organisasi WHERE id_organisasi = :id",
                ['id' => $user['org']]
            );
            $ringkasan = implode(', ', array_map(
                fn($b) => $b['nama'] . ' (' . $b['kode'] . ')',
                $daftar
            ));
            notif_org($orgPemilik, $pid, 'Pengajuan baru', "$peminjam mengajukan peminjaman $ringkasan (#$pid)");

            return null;
        });
    } catch (PDOException $e) {
        $pdo = db();
        if ($pdo->inTransaction()) {
            try {
                $pdo->rollBack();
            } catch (Throwable $ignore) {
            }
        }

        $prev = $e->getPrevious();
        $debugLog = "\n========== GAGAL BUAT_PEMINJAMAN ==========\n";
        $debugLog .= "Waktu: " . date('Y-m-d H:i:s') . "\n";
        $debugLog .= "SQLSTATE: " . $e->getCode() . "\n";
        $debugLog .= "Pesan: " . $e->getMessage() . "\n";
        if ($prev) {
            $debugLog .= "Previous [" . $prev->getCode() . "]: " . $prev->getMessage() . "\n";
        }
        $debugLog .= "User ID: " . ($user['id'] ?? 'null') . " | Org ID: " . ($user['org'] ?? 'null') . "\n";
        $debugLog .= "Barang IDs: " . json_encode($ids) . " | Tgl: $dari s/d $sampai\n";
        $debugLog .= "Trace:\n" . $e->getTraceAsString() . "\n";
        $debugLog .= "===========================================\n";
        @file_put_contents(sys_get_temp_dir() . '/sipinjam-transaksi-error.log', $debugLog, FILE_APPEND | LOCK_EX);

        if ($e->getCode() === 'P0001') {
            $galat = $e->getMessage();
            return null;
        }

        if ($e->getCode() === '25P02') {
            $galat = 'Transaksi database terganggu sebelum proses selesai. Silakan coba ulangi pengajuan.';
            return null;
        }

        $galat = 'Gagal [' . $e->getCode() . ']: ' . $e->getMessage();
        return null;
    }

    return $galat === null ? $pid : null;
}

/* ---------- notifikasi ---------- */
// Kirim ke SEMUA user milik organisasi $org.
function notif_org(int $org, int $pid, string $judul, string $pesan): void {
    q("INSERT INTO notifikasi (id_user, id_peminjaman, judul, pesan)
       SELECT u.id_user, CAST(:p AS integer), CAST(:j AS varchar), CAST(:m AS text)
       FROM users u WHERE u.id_organisasi = :o",
        ['p' => $pid, 'j' => $judul, 'm' => $pesan, 'o' => $org]);
}
// Kirim ke satu user.
function notif_user(int $uid, int $pid, string $judul, string $pesan): void {
    q("INSERT INTO notifikasi (id_user, id_peminjaman, judul, pesan)
       VALUES (:u, :p, :j, :m)", ['u' => $uid, 'p' => $pid, 'j' => $judul, 'm' => $pesan]);
}
function jumlah_notif_baru($id_user) {
    return (int)q_val("SELECT COUNT(*) FROM notifikasi WHERE id_user = :uid AND is_read = FALSE", ['uid' => $id_user]);
}
function daftar_notifikasi($user_id) {
    return q_all("SELECT id_notifikasi AS id, id_notifikasi, id_peminjaman AS pid, judul, pesan,
                   is_read AS dibaca, created_at AS waktu
            FROM notifikasi WHERE id_user = :user_id ORDER BY created_at DESC, id_notifikasi DESC", ['user_id' => $user_id]);
}
function tandai_notif_dibaca($user_id) {
    return q("UPDATE notifikasi SET is_read = TRUE WHERE id_user = :user_id", ['user_id' => $user_id]);
}

/* ---------- alur status peminjaman ---------- */
// Ubah status secara atomik (hanya jika status saat ini = $dari). Panggil di dalam transaksi().
// - 'ditolak'  : semua barang yang masih 'menunggu' ikut ditolak (alasan = $alasan, atau $ket).
// - 'dipinjam' : semua barang yang disetujui berstatus 'dipinjam'.

function ubah_status(int $pid, int $uid, string $dari, string $baru, string $ket = '', ?string $alasan = null): bool {
    $debugFile = sys_get_temp_dir() . '/sipinjam-debug-batal.log';

    $tulisLog = function (string $pesan) use ($debugFile) {
        @file_put_contents(
            $debugFile,
            date('Y-m-d H:i:s') . ' | ' . $pesan . PHP_EOL,
            FILE_APPEND
        );
    };

    $tulisLog("MULAI: ID=$pid, UID=$uid, $dari => $baru");

    try {
        $p = q_row("UPDATE peminjaman SET status = :baru
            WHERE id_peminjaman = :id AND status = :dari
            RETURNING id_user_peminjam AS peminjam_user, id_organisasi_pemilik AS pemilik",
            ['baru' => $baru, 'id' => $pid, 'dari' => $dari]);

        $tulisLog("TAHAP 1: UPDATE peminjaman berhasil");

        if (!$p) {
            $tulisLog("BERHENTI: Data peminjaman tidak ditemukan atau status tidak sesuai");
            return false;
        }

        if ($baru === 'ditolak') {
            $teks = trim((string)$alasan) !== '' ? trim((string)$alasan)
                  : (trim($ket) !== '' ? trim($ket) : 'Pengajuan ditolak oleh pemilik barang.');

            q("UPDATE detail_peminjaman SET status_persetujuan = 'ditolak', alasan_penolakan = :a
               WHERE id_peminjaman = :p AND status_persetujuan = 'menunggu'",
                ['a' => $teks, 'p' => $pid]);

            $tulisLog("TAHAP 2: UPDATE detail_peminjaman berhasil");
        }

        if ($baru === 'dipinjam') {
            q("UPDATE barang SET status = 'dipinjam'
               WHERE id_barang IN (SELECT id_barang FROM detail_peminjaman
                                   WHERE id_peminjaman = :p AND status_persetujuan = 'disetujui')",
                ['p' => $pid]);

            $tulisLog("TAHAP 2: UPDATE barang berhasil");
        }

        $tulisLog("TAHAP 3: Sebelum INSERT log_status");

        q("INSERT INTO log_status (id_peminjaman, id_user, status_sebelumnya, status_baru, keterangan)
           VALUES (:p, :u, NULLIF(CAST(:l AS varchar), ''), :b, NULLIF(CAST(:k AS text), ''))",
            ['p' => $pid, 'u' => $uid, 'l' => $dari, 'b' => $baru, 'k' => $ket]);

        $tulisLog("TAHAP 4: INSERT log_status berhasil");

        $n = nama_item($pid);
        $tulisLog("TAHAP 5: nama_item berhasil");

        if (in_array($baru, ['disetujui', 'ditolak', 'dipinjam', 'selesai'], true)) {
            notif_user((int)$p['peminjam_user'], $pid, 'Status peminjaman', "Peminjaman $n (#$pid): $baru");
            $tulisLog("TAHAP 6: notif_user berhasil");
        }

        if ($baru === 'dibatalkan') {
            notif_org((int)$p['pemilik'], $pid, 'Pengajuan dibatalkan', "Pengajuan $n (#$pid) dibatalkan oleh peminjam");
            $tulisLog("TAHAP 6: notif_org berhasil");
        }

        $tulisLog("SELESAI: ubah_status berhasil");
        return true;

    } catch (Throwable $e) {
        $tulisLog("ERROR: " . get_class($e));
        $tulisLog("PESAN: " . $e->getMessage());

        if ($e instanceof PDOException) {
            $tulisLog("SQLSTATE: " . $e->getCode());
            $tulisLog("ERROR INFO: " . json_encode($e->errorInfo));
        }

        throw $e;
    }
}

// Cek ulang bentrok jadwal saat persetujuan; baris barang dikunci. Panggil di dalam transaksi().
// $id_detail = daftar id_detail yang akan disetujui (default: semua barang yang belum ditolak).
function cek_stok_persetujuan(int $pid, ?array $id_detail = null): ?string {
    $p = get_peminjaman($pid);
    if (!$p) return 'Peminjaman tidak ditemukan.';
    q("SELECT b.id_barang FROM barang b JOIN detail_peminjaman dp ON dp.id_barang = b.id_barang
       WHERE dp.id_peminjaman = :p ORDER BY b.id_barang FOR UPDATE OF b", ['p' => $pid]);

    $rows = q_all("SELECT dp.id_detail, dp.id_barang, b.nama_barang AS nama, b.kode_barang AS kode
                   FROM detail_peminjaman dp JOIN barang b ON b.id_barang = dp.id_barang
                   WHERE dp.id_peminjaman = :p AND dp.status_persetujuan <> 'ditolak'", ['p' => $pid]);
    foreach ($rows as $i) {
        if ($id_detail !== null && !in_array((int)$i['id_detail'], array_map('intval', $id_detail), true)) continue;
        if (!unit_tersedia((int)$i['id_barang'], $p['tgl_pinjam'], $p['tgl_rencana'], $pid))
            return 'Bentrok jadwal: ' . $i['nama'] . ' (' . $i['kode'] . ') sudah terpakai pada tanggal tersebut.';
    }
    return null;
}
// Persetujuan PER BARANG oleh pemilik. Panggil di dalam transaksi().
// $keputusan = [id_detail => ['status' => 'disetujui'|'ditolak', 'alasan' => '...']]; semua barang harus diputuskan.
// Status peminjaman menjadi 'disetujui' bila minimal satu barang disetujui, selain itu 'ditolak'.
function simpan_persetujuan(int $pid, int $uid, array $keputusan): ?string {
    $p = q_row("SELECT status FROM peminjaman WHERE id_peminjaman = :p FOR UPDATE", ['p' => $pid]);
    if (!$p || $p['status'] !== 'menunggu') return 'Peminjaman tidak dalam status menunggu.';

    $detail = q_all("SELECT id_detail FROM detail_peminjaman WHERE id_peminjaman = :p", ['p' => $pid]);
    $setuju = [];
    foreach ($detail as $d) {
        $id = (int)$d['id_detail'];
        $k = $keputusan[$id] ?? null;
        $st = $k['status'] ?? '';
        if (!in_array($st, ['disetujui', 'ditolak'], true))
            return 'Setiap barang harus diputuskan: disetujui atau ditolak.';
        if ($st === 'ditolak' && trim((string)($k['alasan'] ?? '')) === '')
            return 'Alasan penolakan wajib diisi untuk barang yang ditolak.';
        if ($st === 'disetujui') $setuju[] = $id;
    }

    if ($setuju && ($err = cek_stok_persetujuan($pid, $setuju)) !== null) return $err;

    foreach ($detail as $d) {
        $id = (int)$d['id_detail'];
        $k = $keputusan[$id];
        q("UPDATE detail_peminjaman
           SET status_persetujuan = :s, alasan_penolakan = CAST(:a AS text)
           WHERE id_detail = :d AND id_peminjaman = :p",
            ['s' => $k['status'], 'a' => $k['status'] === 'ditolak' ? trim($k['alasan']) : null, 'd' => $id, 'p' => $pid]);
    }

    $baru = $setuju ? 'disetujui' : 'ditolak';
    $ket = $setuju ? count($setuju) . ' dari ' . count($detail) . ' barang disetujui' : 'Semua barang ditolak';
    return ubah_status($pid, $uid, 'menunggu', $baru, $ket) ? null : 'Status peminjaman sudah berubah.';
}

// Pastikan seluruh unit yang disetujui pada $pid sudah dikembalikan dari peminjaman sebelumnya dan siap diserahkan.
// Panggil di dalam transaksi().
function cek_serah_terima(int $pid): ?string {
    $rows = q_all("
        SELECT b.id_barang, b.nama_barang AS nama, b.kode_barang AS kode, b.status,
               (" . sql_keluar("AND pk2.id_peminjaman <> :p1") . ")::int AS masih_keluar
        FROM detail_peminjaman dp
        JOIN barang b ON b.id_barang = dp.id_barang
        WHERE dp.id_peminjaman = :p2
          AND dp.status_persetujuan = 'disetujui'
        ORDER BY b.id_barang
        FOR UPDATE OF b
    ", ['p1' => $pid, 'p2' => $pid]);

    foreach ($rows as $r) {
        if (in_array($r['status'], ['pemeliharaan', 'nonaktif'], true)) {
            return 'Barang ' . $r['nama'] . ' (' . $r['kode'] . ') sedang dalam status ' . $r['status'] . ', tidak dapat diserahkan.';
        }
        if ((int)$r['masih_keluar'] > 0) {
            return 'Barang ' . $r['nama'] . ' (' . $r['kode'] . ') masih belum dikembalikan dari peminjaman sebelumnya. Catat pengembaliannya terlebih dahulu.';
        }
    }
    return null;
}
// Catat kondisi barang saat diserahkan (hanya barang yang disetujui).
// $kondisi bisa berupa: array [id_detail => kondisi] (per unit), string (sama untuk semua), atau null.
// Unit yang tidak disebut kondisinya diisi dengan kondisi barang saat ini.
function set_kondisi_keluar(int $pid, $kondisi = null): void {
    if (is_array($kondisi)) {
        foreach ($kondisi as $idDetail => $k) {
            if (!in_array($k, KONDISI_VALID, true)) continue;
            q("UPDATE detail_peminjaman SET kondisi_keluar = :k
               WHERE id_detail = :d AND id_peminjaman = :p AND status_persetujuan = 'disetujui'",
                ['k' => $k, 'd' => (int)$idDetail, 'p' => $pid]);
        }
        $kondisi = null; // sisanya: pakai kondisi barang saat ini
        q("UPDATE detail_peminjaman dp SET kondisi_keluar = b.kondisi
           FROM barang b
           WHERE b.id_barang = dp.id_barang AND dp.id_peminjaman = :p
             AND dp.status_persetujuan = 'disetujui' AND dp.kondisi_keluar IS NULL", ['p' => $pid]);
        return;
    }
    q("UPDATE detail_peminjaman dp
       SET kondisi_keluar = COALESCE(CAST(:k AS varchar), b.kondisi)
       FROM barang b
       WHERE b.id_barang = dp.id_barang
         AND dp.id_peminjaman = :p
         AND dp.status_persetujuan = 'disetujui'",
        ['k' => $kondisi, 'p' => $pid]);
}

// Catat pengembalian (boleh bertahap). Panggil di dalam transaksi(). $uid = user penerima.
// $items = [['id_detail' => n, 'kondisi_kembali' => 'baik|rusak_ringan|rusak_berat', 'catatan_kerusakan' => '...'], ...]
// Satu barang = satu unit, jadi tidak ada jumlah. Bila semua barang yang disetujui sudah kembali, status menjadi 'selesai'.
function catat_pengembalian(int $pid, int $uid, array $items): ?string {
    if (empty($items)) return 'Pilih minimal satu barang untuk dikembalikan.';

    $p = q_row("SELECT id_peminjaman, status, id_user_peminjam, id_organisasi_pemilik
                FROM peminjaman WHERE id_peminjaman = :p FOR UPDATE", ['p' => $pid]);
    if (!$p || $p['status'] !== 'dipinjam') return 'Peminjaman tidak dalam status dipinjam.';

    // Penerima harus admin atau user dari organisasi pemilik barang.
    if (!q_val("SELECT 1 FROM users WHERE id_user = :u AND (role = 'admin' OR id_organisasi = :o)",
               ['u' => $uid, 'o' => $p['id_organisasi_pemilik']]))
        return 'Hanya pemilik barang atau admin yang dapat mencatat pengembalian.';

    $dipilih = [];
    foreach ($items as $item) {
        $idDetail = (int)($item['id_detail'] ?? 0);
        $kondisi = $item['kondisi_kembali'] ?? '';

        if ($idDetail <= 0) return 'Barang yang dikembalikan tidak valid.';
        if (isset($dipilih[$idDetail])) return 'Barang yang sama tidak boleh dimasukkan dua kali.';
        $dipilih[$idDetail] = true;

        if (!in_array($kondisi, KONDISI_VALID, true)) return 'Kondisi barang tidak valid.';

        $d = q_row("SELECT dp.status_persetujuan,
                           EXISTS (SELECT 1 FROM detail_pengembalian dr WHERE dr.id_detail = dp.id_detail) AS sudah
                    FROM detail_peminjaman dp
                    WHERE dp.id_detail = :d AND dp.id_peminjaman = :p
                    FOR UPDATE", ['d' => $idDetail, 'p' => $pid]);
        if (!$d) return 'Barang tidak ditemukan dalam transaksi ini.';
        if ($d['status_persetujuan'] !== 'disetujui') return 'Barang yang ditolak tidak perlu dikembalikan.';
        if ($d['sudah']) return 'Barang ini sudah dikembalikan sebelumnya.';
    }

    $idPengembalian = (int)q_val("
        INSERT INTO pengembalian (id_peminjaman, id_user_peminjam, id_user_penerima)
        VALUES (:p, :peminjam, :penerima)
        RETURNING id_pengembalian
    ", ['p' => $pid, 'peminjam' => $p['id_user_peminjam'], 'penerima' => $uid]);

    foreach ($items as $item) {
        $idDetail = (int)$item['id_detail'];
        $kondisi = $item['kondisi_kembali'];
        $catatan = trim((string)($item['catatan_kerusakan'] ?? ''));

        q("INSERT INTO detail_pengembalian (id_pengembalian, id_peminjaman, id_detail, kondisi_kembali, catatan_kerusakan)
           VALUES (:pg, :p, :d, :k, :c)",
            ['pg' => $idPengembalian, 'p' => $pid, 'd' => $idDetail, 'k' => $kondisi, 'c' => $catatan !== '' ? $catatan : null]);

        // Unit kembali: kondisi diperbarui; rusak berat masuk pemeliharaan, selain itu tersedia lagi.
        q("UPDATE barang
           SET kondisi = :k1,
               status = CASE WHEN :k2 = 'rusak_berat' THEN 'pemeliharaan' ELSE 'tersedia' END
           WHERE id_barang = (SELECT id_barang FROM detail_peminjaman WHERE id_detail = :d)",
            ['k1' => $kondisi, 'k2' => $kondisi, 'd' => $idDetail]);
    }

    // Masih ada barang yang disetujui tetapi belum kembali?
    $sisa = (int)q_val("
        SELECT COUNT(*)
        FROM detail_peminjaman dp
        WHERE dp.id_peminjaman = :p
          AND dp.status_persetujuan = 'disetujui'
          AND NOT EXISTS (SELECT 1 FROM detail_pengembalian dr WHERE dr.id_detail = dp.id_detail)
    ", ['p' => $pid]);

    if ($sisa === 0) {
        if (!ubah_status($pid, $uid, 'dipinjam', 'selesai', 'Seluruh barang telah dikembalikan.'))
            return 'Gagal memperbarui status peminjaman.';
    }
    return null;
}
function riwayat_pengembalian($pid): array {
    return q_all("
        SELECT to_char(pg.tgl_pengembalian AT TIME ZONE 'Asia/Jakarta', 'DD/MM/YYYY HH24:MI') AS waktu,
               b.nama_barang AS nama, b.kode_barang AS kode,
               dk.kondisi_kembali, dk.catatan_kerusakan,
               up.nama AS petugas, ub.nama AS peminjam
        FROM pengembalian pg
        JOIN detail_pengembalian dk ON dk.id_pengembalian = pg.id_pengembalian
        JOIN detail_peminjaman dp ON dp.id_detail = dk.id_detail
        JOIN barang b ON b.id_barang = dp.id_barang
        LEFT JOIN users up ON up.id_user = pg.id_user_penerima
        LEFT JOIN users ub ON ub.id_user = pg.id_user_peminjam
        WHERE pg.id_peminjaman = :pid
        ORDER BY pg.tgl_pengembalian DESC, dk.id_detail_pengembalian DESC
    ", ['pid' => $pid]);
}

// Status tampilan: "dipinjam" yang lewat tanggal rencana dianggap terlambat.
function status_tampil(array $p): string {
    return ($p['status'] === 'dipinjam' && $p['tgl_rencana'] < hari_ini()) ? 'terlambat' : $p['status'];
}
function badge(string $s): string { return '<span class="badge st-' . e(str_replace(' ', '-', $s)) . '">' . e($s) . '</span>'; }

/* ---------- reset data demo ---------- */
// Mengosongkan semua tabel lalu memuat data dummy (database/seed.sql = simpinjam_oki_dummy.sql).
function reset_data_demo(): void {
    db()->exec("TRUNCATE notifikasi, log_status, foto_barang, detail_pengembalian, pengembalian,
                detail_peminjaman, peminjaman, barang, kategori, users, organisasi RESTART IDENTITY CASCADE");
    db()->exec(file_get_contents(dirname(__DIR__) . '/database/seed.sql'));
}

// Ambil daftar item beserta foto utama untuk halaman Detail Peminjaman.
function detail_peminjaman_items(int $id_peminjaman): array {
    $rows = q_all("
        SELECT dp.id_detail, dp.id_peminjaman, dp.id_barang,
               dp.status_persetujuan, dp.alasan_penolakan,
               dp.kondisi_keluar, dk.kondisi_kembali, dk.catatan_kerusakan,
               (dk.id_detail_pengembalian IS NOT NULL)::int AS sudah_kembali,
               b.kode_barang AS kode, b.nama_barang AS nama,
               b.kondisi, b.maks_hari AS maks, b.lokasi,
               f.id_foto, f.url_foto AS foto_raw
        FROM detail_peminjaman dp
        JOIN barang b ON b.id_barang = dp.id_barang
        " . SQL_FOTO_UTAMA . "
        LEFT JOIN detail_pengembalian dk ON dk.id_detail = dp.id_detail
        WHERE dp.id_peminjaman = :id
        ORDER BY b.nama_barang, b.kode_barang, dp.id_detail
    ", ['id' => $id_peminjaman]);

    return array_map(function ($r) {
        $r = ints($r, 'id_detail', 'id_peminjaman', 'id_barang', 'maks', 'id_foto', 'sudah_kembali');
        $r['foto_url'] = url_foto_barang($r['foto_raw'] ?? null);
        return $r;
    }, $rows);
}

// Ambil daftar barang terpilih beserta foto utama untuk halaman Ajukan Peminjaman.
function barang_untuk_ajukan(array $ids): array {
    $bersih = [];
    foreach ($ids as $id) {
        $n = (int)$id;
        if ($n > 0) $bersih[$n] = $n;
    }
    $bersih = array_values($bersih);
    if (!$bersih) return [];

    $ph = [];
    $params = [];
    foreach ($bersih as $i => $n) {
        $k = ':b' . $i;
        $ph[] = $k;
        $params[$k] = $n;
    }

    $rows = q_all("
        SELECT b.id_barang AS id, b.id_organisasi AS org,
               o.nama_organisasi AS org_nama,
               b.kode_barang AS kode, b.nama_barang AS nama,
               b.kondisi, b.maks_hari AS maks, b.status, b.lokasi,
               f.id_foto, f.url_foto AS foto_raw
        FROM barang b
        JOIN organisasi o ON o.id_organisasi = b.id_organisasi
        " . SQL_FOTO_UTAMA . "
        WHERE b.id_barang IN (" . implode(', ', $ph) . ")
        ORDER BY b.nama_barang, b.kode_barang
    ", $params);

    return array_map(function ($r) {
        $r = ints($r, 'id', 'org', 'maks', 'id_foto');
        $r['foto_url'] = url_foto_barang($r['foto_raw'] ?? null);
        return $r;
    }, $rows);
}

// Lengkapi foto otomatis satu kali untuk barang katalog yang belum punya foto atau file lokalnya hilang.
function sinkron_foto_barang_bawaan(): void {
    $penanda = sys_get_temp_dir() . '/sipinjam_foto_sync_v2.done';
    if (is_file($penanda)) {
        return;
    }

    $petaKode = [
        'BEM-TND-001'  => 'uploads/barang/28bd9491f8de17c0eaeed7643d35e06e.webp',
        'BEM-TND-002'  => 'uploads/barang/28bd9491f8de17c0eaeed7643d35e06e.webp',
        'BEM-MJL-001'  => 'uploads/barang/1e34d2c1ad377cff4d501f1e367a0640.webp',
        'BEM-MIC-001'  => 'uploads/barang/1d4e2c051305dcdee81570f27e2bfbfa.jpg',
        'BEM-PL-003'   => 'uploads/barang/palu-sidang.jpg',
        'HMTI-PRY-001' => 'uploads/barang/3ad4cbf5ee7c020b023d5f1e3dce8d94.webp',
        'HMTI-KAM-001' => 'uploads/barang/kamera-dslr.jpg',
        'HMTI-TRP-001' => 'uploads/barang/tripod.jpg',
        'HME-KBL-001'  => 'uploads/barang/kabel-roll.jpg',
        'HME-KBL-002'  => 'uploads/barang/kabel-roll.jpg',
        'HME-LYR-001'  => 'uploads/barang/layar-proyektor.jpg',
        'HME-PRY'      => 'uploads/barang/3ad4cbf5ee7c020b023d5f1e3dce8d94.webp',
        'PP-SND-001'   => 'uploads/barang/84a1aba29200e453832214315055589f.jpg',
        'PP-MIC-001'   => 'uploads/barang/1d4e2c051305dcdee81570f27e2bfbfa.jpg',
        'PP-MIC-002'   => 'uploads/barang/1d4e2c051305dcdee81570f27e2bfbfa.jpg',
    ];

    $petaNama = [
        'tenda lipat'       => 'uploads/barang/28bd9491f8de17c0eaeed7643d35e06e.webp',
        'meja lipat'        => 'uploads/barang/1e34d2c1ad377cff4d501f1e367a0640.webp',
        'proyektor'         => 'uploads/barang/3ad4cbf5ee7c020b023d5f1e3dce8d94.webp',
        'layar proyektor'   => 'uploads/barang/layar-proyektor.jpg',
        'palu sidang'       => 'uploads/barang/palu-sidang.jpg',
        'kamera dslr'       => 'uploads/barang/kamera-dslr.jpg',
        'tripod'            => 'uploads/barang/tripod.jpg',
        'kabel roll'        => 'uploads/barang/kabel-roll.jpg',
        'sound system'      => 'uploads/barang/84a1aba29200e453832214315055589f.jpg',
        'mikrofon wireless' => 'uploads/barang/1d4e2c051305dcdee81570f27e2bfbfa.jpg',
        'mic wireless'      => 'uploads/barang/1d4e2c051305dcdee81570f27e2bfbfa.jpg',
    ];

    $placeholderDummy = [
        'uploads/barang/68dc78f73203ee5d1e6d48929d6cc87d.jpg',
        'uploads/barang/bd23f5713aca40d58445600263e42f6d.jpg',
        'uploads/barang/5ce61677d835ed30224dd633fa1d8e00.png',
    ];

    try {
        $root = dirname(__DIR__);
        $rows = q_all("
            SELECT b.id_barang AS id, b.kode_barang AS kode, b.nama_barang AS nama,
                   f.id_foto, f.url_foto AS foto_raw
            FROM barang b
            " . SQL_FOTO_UTAMA
        );

        transaksi(function () use ($rows, $petaKode, $petaNama, $placeholderDummy, $root) {
            foreach ($rows as $r) {
                $idBarang = (int)$r['id'];
                $kode = strtoupper(trim((string)($r['kode'] ?? '')));
                $nama = mb_strtolower(trim((string)($r['nama'] ?? '')));
                $target = $petaKode[$kode] ?? $petaNama[$nama] ?? null;

                if ($target === null || !is_file($root . '/' . $target)) {
                    continue;
                }

                $raw = trim((string)($r['foto_raw'] ?? ''));
                $idFoto = !empty($r['id_foto']) ? (int)$r['id_foto'] : 0;

                // Cek apakah foto saat ini kosong, file lokalnya hilang, atau masih memakai gambar dummy/logo
                $fotoKosongAtauDummy = ($idFoto === 0)
                    || ($raw === '')
                    || str_contains($raw, 'placehold.co')
                    || in_array($raw, $placeholderDummy, true)
                    || (!preg_match('#^(https?://|foto\.php\?id=\d+$)#i', ltrim($raw, '/')) && !is_file($root . '/' . ltrim($raw, '/')));

                if (!$fotoKosongAtauDummy) {
                    continue;
                }

                q("UPDATE foto_barang SET is_utama = FALSE WHERE id_barang = :b", ['b' => $idBarang]);

                if ($idFoto > 0) {
                    q("UPDATE foto_barang SET url_foto = :u, is_utama = TRUE WHERE id_foto = :f", [
                        'u' => $target,
                        'f' => $idFoto,
                    ]);
                } else {
                    q("INSERT INTO foto_barang (id_barang, url_foto, is_utama) VALUES (:b, :u, TRUE)", [
                        'b' => $idBarang,
                        'u' => $target,
                    ]);
                }
            }
            return null;
        });

        @file_put_contents($penanda, date('c'));
    } catch (Throwable $e) {
        error_log('Sinkron foto bawaan gagal: ' . $e->getMessage());
    }
}

sinkron_foto_barang_bawaan();