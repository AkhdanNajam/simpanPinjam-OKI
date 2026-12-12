<?php
// Skrip CLI untuk memigrasikan foto lokal (uploads/barang/...) di database ke Cloudinary.
// Jalankan dari root proyek setelah mengisi CLOUDINARY_* di .env atau environment variable:
//   php database/migrasi_foto_cloudinary.php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Skrip ini hanya dapat dijalankan lewat CLI.');
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/data.php';
require_once __DIR__ . '/../includes/foto.php';

if (!cloudinary_aktif()) {
    fwrite(STDERR, "Gagal: CLOUDINARY_CLOUD_NAME, CLOUDINARY_API_KEY, dan CLOUDINARY_API_SECRET belum lengkap.\n");
    exit(1);
}

$rows = q_all("SELECT id_foto, id_barang, url_foto FROM foto_barang WHERE url_foto !~* '^https?://' ORDER BY id_foto ASC");
if (!$rows) {
    echo "Tidak ada foto lokal yang perlu dimigrasi.\n";
    exit(0);
}

$root = dirname(__DIR__);
$finfo = new finfo(FILEINFO_MIME_TYPE);
$sukses = 0;
$gagal = 0;

foreach ($rows as $r) {
    $idFoto = (int)$r['id_foto'];
    $rel = ltrim(trim((string)$r['url_foto']), '/');
    $abs = $root . '/' . $rel;

    if (!is_file($abs)) {
        fwrite(STDERR, "[LEWAT] id_foto=$idFoto: file tidak ditemukan ($rel)\n");
        $gagal++;
        continue;
    }

    $mime = $finfo->file($abs);
    if (!isset(FOTO_FORMAT[$mime])) {
        fwrite(STDERR, "[LEWAT] id_foto=$idFoto: format tidak didukung ($mime)\n");
        $gagal++;
        continue;
    }

    try {
        $secureUrl = upload_cloudinary($abs, $mime);
        q("UPDATE foto_barang SET url_foto = :u WHERE id_foto = :id", ['u' => $secureUrl, 'id' => $idFoto]);
        echo "[OK] id_foto=$idFoto (barang={$r['id_barang']}) -> $secureUrl\n";
        $sukses++;
    } catch (Throwable $e) {
        fwrite(STDERR, "[GAGAL] id_foto=$idFoto: " . $e->getMessage() . "\n");
        $gagal++;
    }
}

echo "Selesai. Berhasil: $sukses, Gagal/Dilewati: $gagal\n";
