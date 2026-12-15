<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (ob_get_level() === 0) ob_start();   // agar redirect() tetap bisa dipanggil setelah header ini di-include
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/data.php';

// Halaman yang butuh login wajib mendefinisikan $wajib_login sebelum include header.php:
//   $wajib_login = [];                 -> wajib login, role apa saja
//   $wajib_login = ['admin', 'oki'];   -> wajib login, role tertentu
// Jika tidak didefinisikan (atau diisi false), halaman publik dan tamu tetap bisa mengakses.
$user = (isset($wajib_login) && $wajib_login !== false)
    ? require_login((array)$wajib_login)
    : user_now();
$jumlahNotif = ($user && ($user['role'] ?? '') === 'oki') ? jumlah_notif_baru($user['id']) : 0;

$__jobsheetRoot = dirname(__DIR__);
$__scriptDir = dirname($_SERVER['SCRIPT_FILENAME']);
$__rel = ltrim(str_replace('\\', '/', substr($__scriptDir, strlen($__jobsheetRoot))), '/');
$base = $__rel === '' ? '' : str_repeat('../', substr_count($__rel, '/') + 1);

if (!function_exists('nav_link')) {
    function nav_link($base, $path, $label, $activePaths = []) {
        $cur = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

        // Memeriksa halaman yang sama persis
        $on = substr($cur, -strlen('/' . $path)) === '/' . $path;

        // Memeriksa halaman lain dalam kelompok menu yang sama
        if (!$on) {
            foreach ($activePaths as $activePath) {
                $needle = '/' . trim($activePath, '/') . '/';

                if (strpos($cur, $needle) !== false) {
                    $on = true;
                    break;
                }
            }
        }

        return '<li><a href="' . $base . $path . '"' .
            ($on ? ' class="aktif" aria-current="page"' : '') .
            '>' . $label . '</a></li>';
    }
}
$notifLabel = 'Notifikasi' . ($jumlahNotif ? ' <span class="pill">' . (int)$jumlahNotif . '</span>' : '');
?>
<!DOCTYPE html>
<html lang="id">
<head>
 <meta charset="UTF-8">
 <meta name="viewport" content="width=device-width, initial-scale=1">
 <title>SIPINJAM OKI<?php echo isset($page_title) ? ' | ' . e($page_title) : ''; ?></title>
 <link rel="preconnect" href="https://fonts.googleapis.com">
 <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
 <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
 <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo $base; ?>assets/bootstrap-icons/bootstrap-icons.min.css">
 <link rel="stylesheet" href="<?php echo $base; ?>assets/css/style.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
<!-- CSS KHUSUS HALAMAN -->
<?php if (!empty($page_css)): ?>
    <?php
    $cssFile = __DIR__ . '/../' . ltrim($page_css, '/');
    $cssVersion = is_file($cssFile) ? filemtime($cssFile) : time();
    ?>

    <link rel="stylesheet"
          href="<?php echo e($base . ltrim($page_css, '/')); ?>?v=<?php echo $cssVersion; ?>">
<?php endif; ?>
</head>
<?php $tanpaHeader = !empty($sembunyikan_header); ?>
<!-- Class "app" dipakai untuk layout sidebar; halaman beranda pengunjung menonaktifkan header -->
<body class="<?php echo $tanpaHeader ? 'home-landing visitor-landing' : ('app' . (!$user ? ' visitor-landing' : '')); ?>">
<?php if (!$tanpaHeader): ?>
 <header>
  <h1><img src="<?php echo $base; ?>assets/img/logo.png" alt="" class="logo"><span>Pinjam OKI<small>Polinema</small></span></h1>
  <button type="button" id="nav-toggle-btn" class="nav-toggle-label" aria-label="Menu">&#9776;</button>
  <nav>
   <ul>
    <?php if (!$user): ?>
        <?php echo nav_link($base, 'pengunjung/index.php', 'Beranda'); ?>
        <?php echo nav_link($base, 'katalog/list.php', 'Katalog Barang', ['katalog/']); ?>
        <?php echo nav_link($base, 'login.php', 'Login'); ?>
    <?php else: ?>
        <?php echo nav_link($base, $user['role'] === 'admin' ? 'admin/index.php' : 'oki/index.php', 'Dashboard'); ?>
        <?php if ($user['role'] === 'admin'): ?>
            <?php echo nav_link($base, 'admin/organisasi/list.php', 'Daftar OKI', ['admin/organisasi']); ?>
            <?php echo nav_link($base, 'admin/barang/list.php', 'Daftar Barang', ['admin/barang']); ?>
            <?php echo nav_link($base, 'admin/peminjaman/list.php', 'Daftar Peminjaman', ['admin/peminjaman']); ?>
            <?php echo nav_link($base, 'admin/kategori/list.php', 'Kategori', ['admin/kategori']); ?>
        <?php elseif ($user['role'] === 'oki'): ?>
            <?php echo nav_link($base, 'oki/peminjaman/list.php', 'Daftar Peminjaman', ['peminjaman/']); ?>
            <?php echo nav_link($base, 'oki/barang/saya.php', 'Barang Saya', ['oki/barang']); ?>
        <?php endif; ?>
        <?php echo nav_link($base, 'katalog/list.php', 'Katalog Barang', ['katalog/']); ?>
        <?php echo nav_link($base, 'laporan/peminjaman.php', 'Laporan', ['laporan/']); ?>
        <?php if ($user['role'] === 'oki'): ?>
            <?php echo nav_link($base, 'notifikasi.php', $notifLabel); ?>
        <?php endif; ?>
        <?php echo nav_link($base, 'profil.php', 'Profil'); ?>
    <?php endif; ?>
   </ul>
   
    <!-- Bagian Bawah: Info Akun, Garis Pemisah, dan Logout -->
    <div style="margin-top: auto; width: 100%;">

    <!-- Info Akun -->
    <div class="akun" style="padding: 10px 15px 15px 15px;">
        <?php if ($user): ?>
            <div style="display: flex; align-items: center; gap: 15px;">
                <strong><?php echo e($user['nama'] ?? ''); ?></strong>
                <small><?php echo $user['role'] === 'admin' ? 'Admin' : 'OKI'; ?></small>
            </div>
        <?php else: ?>
            <strong>Pengunjung</strong><br>
            <small>Belum login</small>
        <?php endif; ?>
    </div>

        <!-- Garis Pemisah -->
        <hr style="border: none; border-top: 1px solid rgba(255, 255, 255, 0.2); margin: 5px 0;">

        <!-- Tombol Logout -->
        <?php if ($user): ?>
        <ul style="list-style: none; padding: 0; margin: 0;">
            <li>
                <form method="post" action="<?php echo $base; ?>logout.php" class="inline nav-logout" style="margin: 0;">
                    <?php echo csrf_field(); ?>
                    <button type="submit" style="width: 100%; text-align: left; background: transparent; border: none; color: inherit; cursor: pointer; padding: 10px 15px; border-radius: 6px; transition: background 0.2s;" onmouseover="this.style.background='rgba(255, 255, 255, 0.1)'" onmouseout="this.style.background='transparent'">Log out</button>
                </form>
            </li>
        </ul>
        <?php endif; ?>

    </div>
</nav>
 </header>
<?php endif; ?>
 <main>