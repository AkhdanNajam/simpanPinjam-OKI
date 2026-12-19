<?php
// foto.php
// Menyajikan foto barang yang tersimpan permanen di tabel PostgreSQL foto_blob.
// URL yang disimpan di foto_barang.url_foto: 'foto.php?id=<id_blob>'
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/koneksi.php';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(404);
    exit;
}

try {
    $st = db()->prepare("SELECT mime, encode(data, 'base64') AS b64 FROM foto_blob WHERE id_blob = :id");
    $st->execute(['id' => $id]);
    $row = $st->fetch();
} catch (Throwable $e) {
    http_response_code(404);
    exit;
}

if (!$row || empty($row['b64'])) {
    http_response_code(404);
    exit;
}

$mime = (string)$row['mime'];
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(404);
    exit;
}

$etag = '"foto-blob-' . $id . '"';
header('Cache-Control: public, max-age=31536000, immutable');
header('ETag: ' . $etag);

if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string)$_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
    http_response_code(304);
    exit;
}

$bin = base64_decode((string)$row['b64'], true);
if ($bin === false) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($bin));
header('X-Content-Type-Options: nosniff');
echo $bin;
