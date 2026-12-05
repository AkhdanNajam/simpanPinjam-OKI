<?php
session_start();
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/data.php';
$user = require_login(['oki']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('katalog/list.php');
csrf_cek('katalog/list.php');
wajib_verified($user, 'katalog/list.php');

$keperluan = trim($_POST['keperluan'] ?? '');
$catatan = trim($_POST['catatan'] ?? '');
$mentah = is_array($_POST['items'] ?? null) ? array_values($_POST['items']) : [];

// Data lama untuk mengisi ulang form bila ada yang salah
$old = [
    'keperluan' => $keperluan,
    'catatan' => $catatan,
    'items' => array_map(fn($r) => [
        'barang' => (int)($r['barang'] ?? 0),
        'jumlah' => (int)($r['jumlah'] ?? 1),
        'tgl_pinjam' => trim($r['tgl_pinjam'] ?? ''),
        'tgl_kembali' => trim($r['tgl_kembali'] ?? ''),
    ], $mentah),
];
$idPertama = (int)($mentah[0]['barang'] ?? 0);
if ($idPertama <= 0) {
    set_flash('error', 'Pilih minimal satu barang.');
    redirect('katalog/list.php');
}
$balik = 'oki/peminjaman/ajukan.php?id=' . $idPertama;

$errors = [];
if ($keperluan === '') $errors[] = 'Keperluan wajib diisi.';

$items = [];        // untuk buat_peminjaman(): id + jumlah
$dipakai = [];
$awal = $akhir = null;
$maksMin = PHP_INT_MAX;
$hari = date('Y-m-d');
$orgPemilik = null;

foreach ($mentah as $r) {
    $id = (int)($r['barang'] ?? 0);
    $jumlah = $r['jumlah'] ?? '';
    $f = trim($r['tgl_pinjam'] ?? '');
    $t = trim($r['tgl_kembali'] ?? '');

    $b = get_barang($id);
    if (!$b || $b['status'] !== 'aktif' || $b['org'] === $user['org'] || $b['org_verif'] !== 'terverifikasi') {
        $errors[] = 'Ada barang yang tidak tersedia untuk dipinjam.';
        continue;
    }
    $n = $b['nama'];

    if (isset($dipakai[$id])) { $errors[] = "$n dimasukkan dua kali."; continue; }
    $dipakai[$id] = true;

    if ($orgPemilik === null) $orgPemilik = (int)$b['org'];
    elseif ($orgPemilik !== (int)$b['org']) $errors[] = 'Semua barang harus berasal dari satu OKI pemilik.';

    if (!int_positif($jumlah)) { $errors[] = "Jumlah $n minimal 1."; continue; }
    if (!tgl_valid($f) || !tgl_valid($t)) { $errors[] = "Isi tanggal pinjam dan kembali $n dengan benar."; continue; }
    if ($f < $hari) { $errors[] = "Tanggal pinjam $n tidak boleh di masa lalu."; continue; }
    if ($t < $f) { $errors[] = "Tanggal kembali $n sebelum tanggal pinjam."; continue; }
    if (jumlah_hari($f, $t) > $b['maks']) { $errors[] = "$n melebihi batas maksimal {$b['maks']} hari."; continue; }

    $items[] = ['id' => $id, 'jumlah' => (int)$jumlah, 'nama' => $n];
    $awal = ($awal === null || $f < $awal) ? $f : $awal;
    $akhir = ($akhir === null || $t > $akhir) ? $t : $akhir;
    $maksMin = min($maksMin, (int)$b['maks']);
}

if (!$items && !$errors) $errors[] = 'Pilih minimal satu barang.';

if (!$errors) {
    // Versi sederhana: seluruh barang dicatat untuk rentang terluas, jadi rentang itu harus muat di batas terpendek
    $lamaRentang = jumlah_hari($awal, $akhir);
    if ($lamaRentang > $maksMin) {
        $errors[] = "Rentang $lamaRentang hari melebihi batas $maksMin hari milik barang dengan batas terpendek. Persempit tanggalnya.";
    }
}

if (!$errors) {
    foreach ($items as $it) {
        $sisa = stok_tersedia($it['id'], $awal, $akhir);
        if ($it['jumlah'] > $sisa) {
            $errors[] = "Stok {$it['nama']} tidak cukup / bentrok jadwal (tersedia $sisa).";
        }
    }
}

if ($errors) {
    set_flash('error', implode(' ', array_unique($errors)));
    $_SESSION['old'] = $old;
    redirect($balik);
}

$pid = buat_peminjaman(
    $user,
    array_map(fn($it) => ['id' => $it['id'], 'jumlah' => $it['jumlah']], $items),
    $awal,
    $akhir,
    $keperluan,
    $catatan
);
if ($pid === null) {
    set_flash('error', 'Stok tidak cukup / bentrok jadwal.');
    $_SESSION['old'] = $old;
    redirect($balik);
}
set_flash('success', 'Pengajuan terkirim, menunggu persetujuan pemilik.');
redirect('oki/peminjaman/list.php');