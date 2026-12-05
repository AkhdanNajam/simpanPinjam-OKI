
<?php
session_start();
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/data.php';

$user = require_login(['oki']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('oki/peminjaman/list.php');
}

$id = (int)($_POST['id'] ?? 0);
$detail = 'oki/peminjaman/detail.php?id=' . $id;

csrf_cek($detail);
wajib_verified($user, $detail);

$aksi = $_POST['aksi'] ?? '';
$p = get_peminjaman($id);

$gagal = function (string $pesan) use ($detail) {
    set_flash('error', $pesan);
    redirect($detail);
};

if (!$p) {
    $gagal('Peminjaman tidak ditemukan.');
}

$syarat = [
    'setuju' => 'menunggu',
    'tolak' => 'menunggu',
    'serah' => 'disetujui',
    'kembali' => 'dipinjam',
    'batal' => 'menunggu'
];

if (!isset($syarat[$aksi])) {
    $gagal('Aksi tidak dikenal.');
}

// Pemeriksaan hak akses
if ($aksi === 'batal') {
    if ($p['peminjam'] !== $user['org']) {
        $gagal('Bukan pengajuan Anda.');
    }
} elseif ($p['pemilik'] !== $user['org']) {
    $gagal('Bukan barang milik OKI Anda.');
}

// Pemeriksaan status
if ($p['status'] !== $syarat[$aksi]) {
    $gagal('Status harus ' . $syarat[$aksi] . '.');
}

$kondisi = $_POST['kondisi'] ?? '';
$alasan = trim($_POST['alasan'] ?? '');
$catatan = trim($_POST['catatan'] ?? '');

// Validasi kondisi serah terima
if ($aksi === 'serah' && !in_array($kondisi, $KONDISI, true)) {
    $gagal('Kondisi tidak valid.');
}

// Validasi alasan penolakan
if ($aksi === 'tolak' && $alasan === '') {
    $gagal('Isi alasan penolakan.');
}


// Ambil data pengembalian per barang
$items = [];

if ($aksi === 'kembali') {
    $data_items = $_POST['items'] ?? [];

    if (!is_array($data_items) || empty($data_items)) {
        $gagal('Masukkan barang yang ingin dikembalikan.');
    }

    foreach ($data_items as $item) {
        if (!is_array($item)) {
            $gagal('Data pengembalian tidak valid.');
        }

        $detail_id = (int)($item['id_detail'] ?? 0);
        $jumlah = (int)($item['jumlah_kembali'] ?? 0);
        $kondisi_item = $item['kondisi_kembali'] ?? '';
        $catatan_item = trim($item['catatan_kerusakan'] ?? '');

        // Jumlah nol dilewati
        if ($jumlah === 0) {
            continue;
        }

        if ($detail_id <= 0 || $jumlah < 1) {
            $gagal('Data barang yang dikembalikan tidak valid.');
        }

        if (!in_array($kondisi_item, $KONDISI, true)) {
            $gagal('Kondisi salah satu barang tidak valid.');
        }

        $items[] = [
            'id_detail' => $detail_id,
            'jumlah_kembali' => $jumlah,
            'kondisi_kembali' => $kondisi_item,
            'catatan_kerusakan' => $catatan_item
        ];
    }

    if (empty($items)) {
        $gagal('Masukkan jumlah barang yang ingin dikembalikan.');
    }
}

// Semua perubahan dijalankan dalam satu transaksi
$STATUS_BERUBAH = 'Status peminjaman sudah berubah, muat ulang halaman.';

$err = transaksi(function () use (
    $aksi,
    $id,
    $user,
    $syarat,
    $kondisi,
    $alasan,
    $catatan,
    $items,
    $STATUS_BERUBAH
) {
    $dari = $syarat[$aksi];

    if ($aksi === 'setuju') {
        // Cek ulang stok saat persetujuan
        $galat = cek_stok_persetujuan($id);
        if ($galat !== null) {
            return $galat;
        }

        $ok = ubah_status(
            $id,
            $user['id'],
            $dari,
            'disetujui',
            'Disetujui pemilik'
        );

    } elseif ($aksi === 'tolak') {
        $ok = ubah_status(
            $id,
            $user['id'],
            $dari,
            'ditolak',
            'Ditolak',
            $alasan
        );

    } elseif ($aksi === 'serah') {
        set_kondisi_keluar($id, $kondisi);

        $ok = ubah_status(
            $id,
            $user['id'],
            $dari,
            'dipinjam',
            'Serah terima, kondisi ' . $kondisi
        );

    } elseif ($aksi === 'kembali') {
        // Catat pengembalian per barang.
        // Fungsi ini juga menentukan apakah semua barang sudah kembali.
        return catat_pengembalian($id, $user['id'], $items);

    } else {
        $ok = ubah_status(
            $id,
            $user['id'],
            $dari,
            'dibatalkan',
            'Dibatalkan peminjam'
        );
    }

    return $ok ? null : $STATUS_BERUBAH;
});

if ($err !== null) {
    $gagal($err);
}

if ($aksi === 'kembali') {
    set_flash('success', 'Pengembalian barang berhasil dicatat.');
} else {
    set_flash('success', 'Status peminjaman diperbarui.');
}

redirect($detail);
