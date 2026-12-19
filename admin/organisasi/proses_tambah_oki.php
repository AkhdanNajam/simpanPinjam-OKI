<?php
if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/data.php';

$user = require_login(['admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin/organisasi/tambah_oki.php');
}

if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    set_flash('error', 'ukuran data terlalu besar.');
    redirect('admin/organisasi/tambah_oki.php');
}

csrf_cek('admin/organisasi/tambah_oki.php');

// Ambil data form OKI & akun login
$nama             = trim($_POST['nama'] ?? '');
$jenis            = trim($_POST['jenis'] ?? '');
$kontak           = trim($_POST['kontak'] ?? '');
$statusAkun       = trim($_POST['status_akun'] ?? 'aktif');
$pengurus         = trim($_POST['pengurus'] ?? '');
$email            = trim($_POST['email'] ?? '');
$password         = $_POST['password'] ?? '';

$errors = [];

// Validasi data OKI sesuai constraint database (varchar(100), varchar(20))
if ($nama === '') $errors[] = 'Nama OKI wajib diisi.';
elseif (mb_strlen($nama) > 100) $errors[] = 'Nama OKI maksimal 100 karakter.';
elseif (org_nama_ada($nama)) $errors[] = 'Nama OKI sudah terdaftar.';

if (!in_array($jenis, $JENIS_OKI, true)) {
    $errors[] = 'Jenis OKI tidak valid.';
}
if ($kontak === '') $errors[] = 'Kontak wajib diisi.';
elseif (mb_strlen($kontak) > 20 || !preg_match('/^[0-9+\-\s]{6,20}$/', $kontak)) {
    $errors[] = 'Kontak harus 6–20 karakter (angka, +, -, atau spasi).';
}
if (!in_array($statusAkun, ['aktif', 'nonaktif'], true)) {
    $errors[] = 'Status akun tidak valid.';
}
$statusVerifikasi = $statusAkun === 'aktif' ? 'terverifikasi' : 'ditolak';

// Validasi akun login OKI
if (mb_strlen($pengurus) > 100) {
    $errors[] = 'Nama pengurus maksimal 100 karakter.';
}
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'Format email login tidak valid.';
} elseif (mb_strlen($email) > 100) {
    $errors[] = 'Email maksimal 100 karakter.';
} elseif (email_ada($email)) {
    $errors[] = 'Email login sudah terdaftar.';
}
if (mb_strlen($password) < 6) {
    $errors[] = 'Password minimal 6 karakter.';
}

// Jika validasi gagal
if ($errors) {
    set_flash('error', implode(' ', $errors));
    $_SESSION['old'] = compact(
        'nama', 'jenis', 'kontak', 'statusAkun',
        'pengurus', 'email'
    );
    redirect('admin/organisasi/tambah_oki.php');
}

$namaPengurus = $pengurus !== '' ? $pengurus : mb_substr('Perwakilan ' . $nama, 0, 100);
$hashPassword = password_hash($password, PASSWORD_DEFAULT);

// Simpan data organisasi (organisasi) terlebih dahulu, lalu akun login (users) dalam satu transaksi
try {
    $err = transaksi(function () use (
        $nama, $jenis, $kontak, $statusVerifikasi,
        $namaPengurus, $email, $hashPassword
    ) {
        $idOrg = (int)q_val("
            INSERT INTO organisasi (nama_organisasi, jenis_oki, kontak, status_verifikasi)
            VALUES (:nama_organisasi, :jenis_oki, :kontak, :status_verifikasi)
            RETURNING id_organisasi
        ", [
            'nama_organisasi'   => $nama,
            'jenis_oki'         => $jenis,
            'kontak'            => $kontak,
            'status_verifikasi' => $statusVerifikasi,
        ]);

        if ($idOrg <= 0) {
            return 'Gagal menyimpan data organisasi.';
        }

        q("
            INSERT INTO users (id_organisasi, nama, email, password, role)
            VALUES (:id_organisasi, :nama, :email, :password, 'oki')
        ", [
            'id_organisasi' => $idOrg,
            'nama'          => $namaPengurus,
            'email'         => $email,
            'password'      => $hashPassword,
        ]);

        return null;
    });

    if ($err !== null) {
        throw new RuntimeException($err);
    }

    unset($_SESSION['old']);
    set_flash('success', 'Data OKI dan akun login berhasil ditambahkan.');
    redirect('admin/organisasi/list.php');

} catch (Throwable $e) {
    error_log($e->getMessage());

    $_SESSION['old'] = compact(
        'nama', 'jenis', 'kontak', 'statusAkun',
        'pengurus', 'email'
    );

    $pesan = ($e instanceof PDOException && kode_unik($e))
        ? 'Nama organisasi atau email sudah terdaftar.'
        : 'Data OKI gagal ditambahkan: ' . $e->getMessage();

    set_flash('error', $pesan);
    redirect('admin/organisasi/tambah_oki.php');
}