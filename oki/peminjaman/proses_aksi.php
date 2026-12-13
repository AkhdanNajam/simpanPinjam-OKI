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

// aksi => status peminjaman yang disyaratkan
$syarat = [
    'putuskan' => 'menunggu',   // persetujuan per barang (menggantikan setuju/tolak)
    'serah'    => 'disetujui',
    'kembali'  => 'dipinjam',
    'batal'    => 'menunggu'
];

if (!isset($syarat[$aksi])) {
    $gagal('Aksi tidak dikenal.');
}

// Pemeriksaan hak akses (peminjam = organisasi dari user yang mengajukan)
if ($aksi === 'batal') {
    if ((int)$p['peminjam'] !== (int)$user['org']) {
        $gagal('Bukan pengajuan Anda.');
    }
} elseif ((int)$p['pemilik'] !== (int)$user['org']) {
    $gagal('Bukan barang milik OKI Anda.');
}

// Pemeriksaan status
if ($p['status'] !== $syarat[$aksi]) {
    $gagal('Status harus ' . $syarat[$aksi] . '.');
}

/* ---------- baca dan validasi input per aksi ---------- */
$keputusan = [];   // putuskan: [id_detail => ['status' => ..., 'alasan' => ...]]
$kondisiMap = [];  // serah: [id_detail => kondisi_keluar]
$items = [];       // kembali: daftar unit yang dikembalikan

if ($aksi === 'putuskan') {
    $in = $_POST['keputusan'] ?? [];
    if (!is_array($in) || empty($in)) {
        $gagal('Data keputusan tidak ditemukan.');
    }
    foreach ($in as $idDetail => $row) {
        $st = is_array($row) ? ($row['status'] ?? '') : '';
        if (!in_array($st, ['disetujui', 'ditolak'], true)) {
            $gagal('Setiap barang harus diputuskan: disetujui atau ditolak.');
        }
        $alasan = trim((string)($row['alasan'] ?? ''));
        if ($st === 'ditolak' && $alasan === '') {
            $gagal('Isi alasan penolakan untuk barang yang ditolak.');
        }
        $keputusan[(int)$idDetail] = ['status' => $st, 'alasan' => $alasan];
    }
}

if ($aksi === 'serah') {
    $in = $_POST['kondisi'] ?? [];
    if (!is_array($in) || empty($in)) {
        $gagal('Kondisi keluar barang belum diisi.');
    }
    foreach ($in as $idDetail => $k) {
        if (!in_array($k, $KONDISI, true)) {
            $gagal('Kondisi keluar salah satu barang tidak valid.');
        }
        $kondisiMap[(int)$idDetail] = $k;
    }
}

if ($aksi === 'kembali') {
    $in = $_POST['items'] ?? [];
    if (!is_array($in) || empty($in)) {
        $gagal('Pilih barang yang ingin dikembalikan.');
    }
    foreach ($in as $item) {
        if (!is_array($item)) {
            $gagal('Data pengembalian tidak valid.');
        }
        // Hanya unit yang dicentang
        if (empty($item['kembali'])) {
            continue;
        }

        $detail_id = (int)($item['id_detail'] ?? 0);
        $kondisi_item = $item['kondisi_kembali'] ?? '';

        if ($detail_id <= 0) {
            $gagal('Data barang yang dikembalikan tidak valid.');
        }
        if (!in_array($kondisi_item, $KONDISI, true)) {
            $gagal('Kondisi salah satu barang tidak valid.');
        }

        $items[] = [
            'id_detail' => $detail_id,
            'kondisi_kembali' => $kondisi_item,
            'catatan_kerusakan' => trim((string)($item['catatan_kerusakan'] ?? ''))
        ];
    }

    if (empty($items)) {
        $gagal('Centang minimal satu barang yang dikembalikan.');
    }
}

/* ---------- semua perubahan dijalankan dalam satu transaksi ---------- */
$STATUS_BERUBAH = 'Status peminjaman sudah berubah, muat ulang halaman.';

try {
    $err = transaksi(function () use (
        $aksi,
        $id,
        $user,
        $syarat,
        $keputusan,
        $kondisiMap,
        $items,
        $STATUS_BERUBAH
    ) {
        $dari = $syarat[$aksi];

        if ($aksi === 'putuskan') {
            // Persetujuan per barang; status peminjaman menjadi 'disetujui' bila minimal satu barang
            // disetujui, selain itu 'ditolak'. Bentrok jadwal dicek ulang di dalam fungsi ini.
            return simpan_persetujuan($id, $user['id'], $keputusan);

        } elseif ($aksi === 'serah') {
            if (($errSerah = cek_serah_terima($id)) !== null) {
                return $errSerah;
            }
            // Kondisi keluar dicatat per unit, lalu semua barang yang disetujui berstatus 'dipinjam'
            set_kondisi_keluar($id, $kondisiMap);

            $ok = ubah_status(
                $id,
                $user['id'],
                $dari,
                'dipinjam',
                'Serah terima barang'
            );

        } elseif ($aksi === 'kembali') {
            // Catat pengembalian per unit. Fungsi ini juga menentukan apakah semua barang sudah kembali
            // (status otomatis menjadi 'selesai').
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
} catch (PDOException $e) {
    error_log('Gagal memproses aksi peminjaman #' . $id . ' (' . $aksi . '): ' . $e->getMessage());
    $gagal('Perubahan gagal disimpan karena terjadi kesalahan database. Silakan coba lagi.');
}

if ($err !== null) {
    $gagal($err);
}

if ($aksi === 'kembali') {
    set_flash('success', 'Pengembalian barang berhasil dicatat.');
} elseif ($aksi === 'putuskan') {
    set_flash('success', 'Keputusan persetujuan tersimpan.');
} else {
    set_flash('success', 'Status peminjaman diperbarui.');
}

redirect($detail);