<?php
if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/data.php';
require_once __DIR__ . '/../../includes/foto.php';

$user = require_login(['oki']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('oki/barang/saya.php');
}

if (empty($_POST) && empty($_FILES) &&
    (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    set_flash('error', 'Ukuran data terlalu besar. Gunakan foto maksimal 2 MB.');
    redirect('oki/barang/saya.php');
}

csrf_cek('oki/barang/saya.php');
wajib_verified($user, 'oki/barang/saya.php');

$id = (int)($_POST['id'] ?? 0);
$b = get_barang($id);

if (!$b || $b['org'] !== $user['org']) {
    set_flash('error', 'Barang tidak ditemukan.');
    redirect('oki/barang/saya.php');
}

$balik = 'oki/barang/edit.php?id=' . $id;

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

if ($kode === '') $errors[] = 'Kode barang wajib diisi.';
elseif (mb_strlen($kode) > 50) $errors[] = 'Kode barang maksimal 50 karakter.';
elseif (!preg_match('/^[A-Z0-9][A-Z0-9_.\-]*$/', $kode)) $errors[] = 'Kode barang hanya boleh huruf, angka, titik, garis bawah, dan strip.';
elseif (kode_barang_ada($kode, $id)) $errors[] = 'Kode barang sudah dipakai unit lain.';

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

if (!int_positif($maks)) {
    $errors[] = 'Maksimal durasi pinjam minimal 1 hari.';
}

if (!in_array($kondisi, $KONDISI, true)) {
    $errors[] = 'Kondisi tidak valid.';
}

// Validasi foto baru
$fotoFile = $_FILES['foto'] ?? null;
[$galatFoto, $mimeFoto, $extFoto] = validasi_foto_upload($fotoFile);
if ($galatFoto !== null) $errors[] = $galatFoto;

// Jika ada kesalahan, kembali ke halaman edit
if ($errors) {
    set_flash('error', implode(' ', $errors));
    $_SESSION['old'] = compact('kode', 'nama', 'deskripsi', 'kategori', 'pj_nama', 'pj_telp', 'maks', 'kondisi', 'lokasi');
    redirect($balik);
}

// Simpan file foto baru jika dipilih
$urlFoto = null;
if ($mimeFoto !== null) {
    try {
        $urlFoto = simpan_foto_upload($fotoFile['tmp_name'], $mimeFoto, $extFoto);
    } catch (Throwable $e) {
        error_log($e->getMessage());
        set_flash('error', $e->getMessage());
        redirect($balik);
    }
}

// Simpan perubahan ke database
try {
    $galat = ubah_barang(
        $id,
        (int)$kategori,
        $kode,
        $nama,
        $deskripsi,
        $pj_nama,
        $pj_telp,
        (int)$maks,
        $kondisi,
        $lokasi
    );

    if ($galat !== null) {
        hapus_file_foto_lokal($urlFoto);
        set_flash('error', $galat);
        $_SESSION['old'] = compact('kode', 'nama', 'deskripsi', 'kategori', 'pj_nama', 'pj_telp', 'maks', 'kondisi', 'lokasi');
        redirect($balik);
    }

    // Foto baru menjadi foto utama, foto utama yang lama dihapus
    if ($urlFoto !== null) {
        tambah_foto($id, $urlFoto, true);
        if (!empty($b['id_foto'])) hapus_foto((int)$b['id_foto']);
    }

    set_flash('success', 'Data barang berhasil diperbarui.');
    redirect('oki/barang/saya.php');

} catch (Throwable $e) {
    hapus_file_foto_lokal($urlFoto);
    error_log($e->getMessage());

    set_flash('error', 'Data barang gagal diperbarui. Silakan coba lagi.');
    redirect($balik);
}