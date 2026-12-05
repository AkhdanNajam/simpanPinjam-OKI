<?php
// includes/foto.php
// Helper upload foto barang. Database hanya menyimpan URL / path relatif (foto_barang.url_foto).
//
// Penyimpanan otomatis memilih:
//   - Cloudinary, jika environment variable CLOUDINARY_CLOUD_NAME, CLOUDINARY_API_KEY,
//     dan CLOUDINARY_API_SECRET terisi (dipakai saat deploy di Render) -> URL https://...
//   - Folder lokal uploads/barang/ (dipakai saat development di Laragon) -> 'uploads/barang/xxx.jpg'

const FOTO_MAKS_BYTE = 2 * 1024 * 1024; // 2 MB
const FOTO_FORMAT = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];

// Validasi file dari $_FILES['foto'].
// Mengembalikan [pesanGalat|null, mime|null, ext|null]. Tanpa file -> [null, null, null].
function validasi_foto_upload(?array $file): array {
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) return [null, null, null];

    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE)
        return ['Ukuran foto maksimal 2 MB.', null, null];
    if ($file['error'] !== UPLOAD_ERR_OK)
        return ['Gagal mengunggah foto.', null, null];
    if (!is_uploaded_file($file['tmp_name']))
        return ['File foto tidak valid.', null, null];
    if ($file['size'] > FOTO_MAKS_BYTE)
        return ['Ukuran foto maksimal 2 MB.', null, null];

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset(FOTO_FORMAT[$mime]))
        return ['Format foto harus JPG, PNG, atau WEBP.', null, null];
    if (@getimagesize($file['tmp_name']) === false)
        return ['File bukan gambar yang valid.', null, null];

    return [null, $mime, FOTO_FORMAT[$mime]];
}

function cloudinary_aktif(): bool {
    return getenv('CLOUDINARY_CLOUD_NAME') && getenv('CLOUDINARY_API_KEY') && getenv('CLOUDINARY_API_SECRET');
}

// Simpan file upload, kembalikan nilai untuk foto_barang.url_foto. Melempar RuntimeException bila gagal.
function simpan_foto_upload(string $tmpPath, string $mime, string $ext): string {
    if (cloudinary_aktif()) return upload_cloudinary($tmpPath, $mime);

    $folder = dirname(__DIR__) . '/uploads/barang/';
    if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder))
        throw new RuntimeException('Folder foto gagal dibuat.');

    $nama = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($tmpPath, $folder . $nama))
        throw new RuntimeException('Gagal menyimpan foto barang.');

    return 'uploads/barang/' . $nama;
}

// Signed upload ke Cloudinary tanpa SDK. Mengembalikan secure_url.
function upload_cloudinary(string $tmpPath, string $mime): string {
    $cloud  = getenv('CLOUDINARY_CLOUD_NAME');
    $key    = getenv('CLOUDINARY_API_KEY');
    $secret = getenv('CLOUDINARY_API_SECRET');

    $timestamp = time();
    $folder    = 'simpinjam/barang';
    $signature = sha1("folder={$folder}&timestamp={$timestamp}" . $secret);

    $ch = curl_init("https://api.cloudinary.com/v1_1/{$cloud}/image/upload");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_POSTFIELDS     => [
            'file'      => new CURLFile($tmpPath, $mime),
            'api_key'   => $key,
            'timestamp' => $timestamp,
            'folder'    => $folder,
            'signature' => $signature,
        ],
    ]);
    $response = curl_exec($ch);
    $status   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error    = curl_error($ch);
    curl_close($ch);

    if ($response === false) throw new RuntimeException('Gagal menghubungi storage: ' . $error);

    $data = json_decode($response, true);
    if ($status !== 200 || empty($data['secure_url']))
        throw new RuntimeException('Upload ke storage gagal: ' . ($data['error']['message'] ?? "HTTP {$status}"));

    return $data['secure_url'];
}

// Hapus file lokal hasil simpan_foto_upload() (dipakai untuk membatalkan bila simpan database gagal).
// URL eksternal (Cloudinary) dibiarkan.
function hapus_file_foto_lokal(?string $url): void {
    $url = trim((string)$url);
    if ($url === '' || preg_match('#^https?://#i', $url)) return;
    $file = dirname(__DIR__) . '/' . ltrim($url, '/');
    if (is_file($file)) @unlink($file);
}