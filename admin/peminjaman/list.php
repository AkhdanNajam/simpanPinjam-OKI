<?php
$page_title  = "Peminjaman";
$wajib_login = ['admin'];
include __DIR__ . '/../../includes/header.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/sipinjam-oki');
}

$flash = get_flash();
$semua = daftar_peminjaman('semua');
$KOND  = $KONDISI;

// ---------- Filter & pencarian ----------
$cari   = trim($_GET['q'] ?? '');
$status = trim($_GET['status'] ?? '');

// Kumpulkan daftar status yang ada di data untuk dropdown
$daftar_status = [];
foreach ($semua as $p) {
    $s = status_tampil($p);
    $daftar_status[$s] = $s;
}
ksort($daftar_status);

$tersaring = array_filter($semua, function ($p) use ($cari, $status) {
    if ($status !== '' && status_tampil($p) !== $status) {
        return false;
    }
    if ($cari !== '') {
        $gudang = strtolower(
            ($p['item_teks'] ?? '') . ' ' .
            ($p['keperluan'] ?? '') . ' ' .
            ($p['peminjam_nama'] ?? '') . ' ' .
            ($p['pemilik_nama'] ?? '')
        );
        if (strpos($gudang, strtolower($cari)) === false) {
            return false;
        }
    }
    return true;
});
$tersaring = array_values($tersaring);

// ---------- Tabel ----------
function tabel_pinjam(array $rows, string $mode, array $KOND): void {
    $judul_kolom = $mode === 'masuk'
        ? 'Peminjam'
        : ($mode === 'keluar' ? 'Pemilik' : 'Peminjam → Pemilik');
?>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Barang</th>
                    <th><?php echo $judul_kolom; ?></th>
                    <th>Tanggal</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="6">Belum ada data.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $p): ?>
                    <?php
                    $id = (int)($p['id_peminjaman'] ?? $p['id'] ?? 0);

                    if ($mode === 'masuk') {
                        $pihak = e($p['peminjam_nama'] ?? '');
                    } elseif ($mode === 'keluar') {
                        $pihak = e($p['pemilik_nama'] ?? '');
                    } else {
                        $pihak = e($p['peminjam_nama'] ?? '') . ' → ' . e($p['pemilik_nama'] ?? '');
                    }

                    $tgl_kembali = $p['tgl_kembali_rencana'] ?? $p['tgl_rencana'] ?? '';
                    $alasan_teks = $p['alasan_penolakan'] ?? $p['alasan'] ?? '';
                    ?>
                    <tr>
                        <td><?php echo $id; ?></td>
                        <td>
                            <?php echo e($p['item_teks'] ?? ''); ?><br>
                            <small><?php echo e($p['keperluan'] ?? ''); ?></small>
                        </td>
                        <td><?php echo $pihak; ?></td>
                        <td>
                            <?php echo tgl_id($p['tgl_pinjam'] ?? ''); ?>
                            – <?php echo tgl_id($tgl_kembali); ?>
                        </td>
                        <td>
                            <?php echo badge(status_tampil($p)); ?>
                            <?php if (!empty($alasan_teks)): ?>
                                <br><small><?php echo e($alasan_teks); ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="<?php echo BASE_URL; ?>/admin/peminjaman/detail.php?id=<?php echo $id; ?>"
                               class="btn-icon btn-detail"
                               title="Detail"
                               aria-label="Detail">
                                <i class="bi-info-circle"></i>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php } ?>

<section>
    <h2>Peminjaman</h2>

    <?php if ($flash): ?>
        <p class="flash flash-<?php echo e($flash['type']); ?>">
            <?php echo e($flash['pesan']); ?>
        </p>
    <?php endif; ?>

    <form method="get" class="filter-bar">
        <input type="text" name="q" placeholder="Cari barang, keperluan, atau nama..."
               value="<?php echo e($cari); ?>">

        <select name="status">
            <option value="">Semua status</option>
            <?php foreach ($daftar_status as $s): ?>
                <option value="<?php echo e($s); ?>" <?php echo $s === $status ? 'selected' : ''; ?>>
                    <?php echo e($s); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit">Filter</button>
        <?php if ($cari !== '' || $status !== ''): ?>
            <a href="<?php echo BASE_URL; ?>/admin/peminjaman/index.php">Reset</a>
        <?php endif; ?>
    </form>

    <h3>Semua Peminjaman (<?php echo count($tersaring); ?> dari <?php echo count($semua); ?>)</h3>
    <?php tabel_pinjam($tersaring, 'semua', $KOND); ?>
</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>