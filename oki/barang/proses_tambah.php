<?php
if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/data.php';
require_once __DIR__ . '/../../includes/foto.php';

$user = require_login(['oki']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('oki/barang/tambah.php');
}

if (empty($_POST) && empty($_FILES) &&
    (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    set_flash('error', 'Ukuran data terlalu besar. Gunakan foto maksimal 2 MB.');
    redirect('oki/barang/tambah.php');
}

csrf_cek('oki/barang/tambah.php');
wajib_verified($user, 'oki/barang/tambah.php');

// Ambil data form (satu pengiriman = satu unit barang fisik)
$kode      = strtoupper(trim($_POST['kode'] ?? ''));
$nama      = trim($_POST['nama'] ?? '');
$deskripsi = trim($_POST['deskripsi'] ?? '');
$kategori  = trim($_POST['kategori'] ?? '');
$pj_nama   = trim($_POST['pj_nama'] ?? '');
$pj_telp   = trim($_POST['pj_telp'] ?? '');
$maks      = $_POST['maks'] ?? '';
$kondisi   = trim($_POST['kondisi'] ?? '');
$lokasi    = trim($_POST['lokasi'] ?? '');

$errors = [];

// Validasi barang (panjang maksimal mengikuti kolom di database)
if ($kode === '') $errors[] = 'Kode barang wajib diisi.';
elseif (mb_strlen($kode) > 50) $errors[] = 'Kode barang maksimal 50 karakter.';
elseif (!preg_match('/^[A-Z0-9][A-Z0-9_.\-]*$/', $kode)) $errors[] = 'Kode barang hanya boleh huruf, angka, titik, garis bawah, dan strip.';
elseif (kode_barang_ada($kode)) $errors[] = 'Kode barang sudah dipakai unit lain.';

if ($nama === '') $errors[] = 'Nama barang wajib diisi.';
if (mb_strlen($nama) > 100) $errors[] = 'Nama barang maksimal 100 karakter.';
if (mb_strlen($deskripsi) > 500) $errors[] = 'Deskripsi maksimal 500 karakter.';
if (mb_strlen($lokasi) > 150) $errors[] = 'Lokasi maksimal 150 karakter.';
if (!int_positif($kategori) || !kategori_ada((int)$kategori)) {
    $errors[] = 'Pilih kategori yang tersedia.';
}

if ($pj_nama === '') $errors[] = 'Nama penanggung jawab wajib diisi.';
if (mb_strlen($pj_nama) > 100) $errors[] = 'Nama penanggung jawab maksimal 100 karakter.';
if ($pj_telp === '') $errors[] = 'No. telepon penanggung jawab wajib diisi.';
elseif (!preg_match('/^[0-9+()\s\-]{6,20}$/', $pj_telp)) $errors[] = 'No. telepon penanggung jawab tidak valid.';

if (!int_positif($maks)) $errors[] = 'Maksimal durasi pinjam minimal 1 hari.';
if (!in_array($kondisi, $KONDISI, true)) $errors[] = 'Kondisi tidak valid.';
if (empty($user['org'])) $errors[] = 'Akun Anda belum terhubung ke OKI.';

// Validasi foto
$fotoFile = $_FILES['foto'] ?? null;
[$galatFoto, $mimeFoto, $extFoto] = validasi_foto_upload($fotoFile);
if ($galatFoto !== null) $errors[] = $galatFoto;

$old = compact('kode', 'nama', 'deskripsi', 'kategori', 'pj_nama', 'pj_telp', 'maks', 'kondisi', 'lokasi');

// Jika validasi gagal
if ($errors) {
    set_flash('error', implode(' ', $errors));
    $_SESSION['old'] = $old;
    redirect('oki/barang/tambah.php');
}

// Simpan foto (jika ada). Yang masuk database hanya URL / path-nya.
$urlFoto = null;
if ($mimeFoto !== null) {
    try {
        $urlFoto = simpan_foto_upload($fotoFile['tmp_name'], $mimeFoto, $extFoto);
    } catch (Throwable $e) {
        error_log($e->getMessage());
        set_flash('error', $e->getMessage());
        $_SESSION['old'] = $old;
        redirect('oki/barang/tambah.php');
    }
}

// Simpan barang (tambah_barang sudah membungkus transaksinya sendiri)
try {
    tambah_barang(
        (int)$user['org'],
        (int)$kategori,
        $kode,
        $nama,
        $pj_nama,
        $pj_telp,
        (int)$maks,
        $kondisi,
        $lokasi,
        $deskripsi,
        $urlFoto
    );
} catch (Throwable $e) {
    hapus_file_foto_lokal($urlFoto); // batalkan file yang sudah terlanjur tersimpan
    error_log($e->getMessage());

    $pesan = ($e instanceof PDOException && kode_unik($e))
        ? 'Kode barang sudah dipakai unit lain.'
        : 'Barang gagal ditambahkan. Silakan coba lagi.';

    set_flash('error', $pesan);
    $_SESSION['old'] = $old;
    redirect('oki/barang/tambah.php');
}

set_flash('success', 'Barang berhasil ditambahkan.');
redirect('oki/barang/saya.php');