<?php
session_start();
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/data.php';
$user = require_login(['oki']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('katalog/list.php');
csrf_cek('katalog/list.php');
wajib_verified($user, 'katalog/list.php');

$keperluan = trim($_POST['keperluan'] ?? '');
$catatan   = trim($_POST['catatan'] ?? '');
$pj_nama   = trim($_POST['pj_nama'] ?? '');
$pj_telp   = trim($_POST['pj_telp'] ?? '');
$f         = trim($_POST['tgl_pinjam'] ?? '');
$t         = trim($_POST['tgl_kembali'] ?? '');

// Daftar id unit barang (satu id = satu unit fisik), tanpa duplikat
$ids = [];
foreach ((is_array($_POST['barang'] ?? null) ? $_POST['barang'] : []) as $v) {
    $id = (int)$v;
    if ($id > 0) $ids[$id] = $id;
}
$ids = array_values($ids);

// Data lama untuk mengisi ulang form bila ada yang salah
$old = [
    'barang' => $ids,
    'tgl_pinjam' => $f,
    'tgl_kembali' => $t,
    'pj_nama' => $pj_nama,
    'pj_telp' => $pj_telp,
    'keperluan' => $keperluan,
    'catatan' => $catatan,
];

if (!$ids) {
    set_flash('error', 'Pilih minimal satu barang.');
    redirect('katalog/list.php');
}
$balik = 'oki/peminjaman/ajukan.php?id=' . $ids[0];

$errors = [];
if ($keperluan === '') $errors[] = 'Keperluan wajib diisi.';
if ($pj_nama === '') $errors[] = 'Nama penanggung jawab wajib diisi.';
elseif (mb_strlen($pj_nama) > 100) $errors[] = 'Nama penanggung jawab maksimal 100 karakter.';
if ($pj_telp === '') $errors[] = 'No. telepon penanggung jawab wajib diisi.';
elseif (!preg_match('/^[0-9+()\s\-]{6,20}$/', $pj_telp)) $errors[] = 'No. telepon penanggung jawab tidak valid.';

$hari = hari_ini();
$tanggalOk = true;
if (!tgl_valid($f) || !tgl_valid($t)) { $errors[] = 'Isi tanggal pinjam dan tanggal kembali dengan benar.'; $tanggalOk = false; }
elseif ($f < $hari) { $errors[] = 'Tanggal pinjam tidak boleh di masa lalu.'; $tanggalOk = false; }
elseif ($t < $f) { $errors[] = 'Tanggal kembali sebelum tanggal pinjam.'; $tanggalOk = false; }

$orgPemilik = null;
$maksMin = 0; // 0 = tanpa batas
$daftar = [];

foreach ($ids as $id) {
    $b = get_barang($id);
    if (!$b || !in_array($b['status'], ['tersedia', 'dipinjam'], true) || $b['org'] === $user['org'] || $b['org_verif'] !== 'terverifikasi') {
        $errors[] = 'Ada barang yang tidak tersedia untuk dipinjam.';
        continue;
    }
    $n = $b['nama'] . ' (' . $b['kode'] . ')';

    if ($orgPemilik === null) $orgPemilik = (int)$b['org'];
    elseif ($orgPemilik !== (int)$b['org']) $errors[] = 'Semua barang harus berasal dari satu OKI pemilik.';

    if (!empty($b['maks'])) $maksMin = $maksMin === 0 ? (int)$b['maks'] : min($maksMin, (int)$b['maks']);
    $daftar[] = ['id' => $id, 'nama' => $n];
}

// Satu rentang tanggal untuk seluruh barang, jadi harus muat di batas hari terpendek
if (!$errors && $tanggalOk && $maksMin > 0) {
    $lama = jumlah_hari($f, $t);
    if ($lama > $maksMin) {
        $errors[] = "Rentang $lama hari melebihi batas $maksMin hari milik barang dengan batas terpendek. Persempit tanggalnya.";
    }
}

// Cek ketersediaan tiap unit pada rentang tanggal
if (!$errors && $tanggalOk) {
    foreach ($daftar as $d) {
        if (!unit_tersedia($d['id'], $f, $t)) {
            $errors[] = "{$d['nama']} sudah terpakai / bentrok jadwal pada tanggal tersebut.";
        }
    }
}

if ($errors) {
    set_flash('error', implode(' ', array_unique($errors)));
    $_SESSION['old'] = $old;
    redirect($balik);
}

// buat_peminjaman() mengecek ulang dengan kunci baris barang, lalu menyimpan semuanya dalam satu transaksi
$galat = null;
$pid = buat_peminjaman($user, $ids, $f, $t, $keperluan, $catatan, $pj_nama, $pj_telp, $galat);
if ($pid === null) {
    set_flash('error', $galat ?: 'Pengajuan gagal, barang bentrok jadwal.');
    $_SESSION['old'] = $old;
    redirect($balik);
}
set_flash('success', 'Pengajuan terkirim, menunggu persetujuan pemilik.');
redirect('oki/peminjaman/list.php');