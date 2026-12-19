<?php
session_start();
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/data.php';
require_login(['admin']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('admin/organisasi/list.php');
csrf_cek('admin/organisasi/list.php');

$aksi = $_POST['aksi'] ?? '';
$id = (int)($_POST['id'] ?? 0);
if (!org_ada($id)) { set_flash('error', 'OKI tidak ditemukan.'); redirect('admin/organisasi/list.php'); }

if ($aksi === 'aktif' || $aksi === 'ok') {
    set_status_akun_org($id, true);
    set_flash('success', 'Akun OKI berhasil diaktifkan.');
} elseif ($aksi === 'nonaktif' || $aksi === 'no') {
    set_status_akun_org($id, false);
    set_flash('success', 'Akun OKI berhasil dinonaktifkan.');
} elseif ($aksi === 'akun') {
    $baruAktif = toggle_akun_org($id);
    set_flash('success', $baruAktif ? 'Akun OKI berhasil diaktifkan.' : 'Akun OKI berhasil dinonaktifkan.');
} elseif ($aksi === 'hapus') {
    $galat = hapus_org($id);
    set_flash($galat ? 'error' : 'success', $galat ?: 'OKI dihapus.');
} else {
    set_flash('error', 'Aksi tidak dikenal.');
}
redirect('admin/organisasi/list.php');
