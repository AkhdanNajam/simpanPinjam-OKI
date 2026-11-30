<?php
$page_title  = "Detail Peminjaman";
$wajib_login = ['admin'];
include __DIR__ . '/../../includes/header.php';

$id = (int)($_GET['id'] ?? 0);

// Cari peminjaman dengan id tersebut dari data yang sudah ada
$data = null;
foreach (daftar_peminjaman('semua') as $p) {
    $pid = (int)($p['id_peminjaman'] ?? $p['id'] ?? 0);
    if ($pid === $id) {
        $data = $p;
        break;
    }
}
?>

<section>
    <h2>Detail Peminjaman</h2>

    <?php if (!$data): ?>
        <p class="flash flash-error">Data peminjaman dengan ID <?php echo $id; ?> tidak ditemukan.</p>
        <p><a href="list.php">&larr; Kembali ke daftar</a></p>
    <?php else: ?>
        <?php
        $tgl_kembali = $data['tgl_kembali_rencana'] ?? $data['tgl_rencana'] ?? '';
        $alasan_teks = $data['alasan_penolakan'] ?? $data['alasan'] ?? '';
        ?>
        <div class="table-responsive">
            <table>
                <tbody>
                    <tr>
                        <th>ID Peminjaman</th>
                        <td><?php echo $id; ?></td>
                    </tr>
                    <tr>
                        <th>Barang</th>
                        <td><?php echo e($data['item_teks'] ?? '-'); ?></td>
                    </tr>
                    <tr>
                        <th>Keperluan</th>
                        <td><?php echo e($data['keperluan'] ?? '-'); ?></td>
                    </tr>
                    <tr>
                        <th>Peminjam</th>
                        <td><?php echo e($data['peminjam_nama'] ?? '-'); ?></td>
                    </tr>
                    <tr>
                        <th>Pemilik</th>
                        <td><?php echo e($data['pemilik_nama'] ?? '-'); ?></td>
                    </tr>
                    <tr>
                        <th>Tanggal Pinjam</th>
                        <td><?php echo tgl_id($data['tgl_pinjam'] ?? ''); ?></td>
                    </tr>
                    <tr>
                        <th>Rencana Kembali</th>
                        <td><?php echo tgl_id($tgl_kembali); ?></td>
                    </tr>
                    <tr>
                        <th>Status</th>
                        <td><?php echo badge(status_tampil($data)); ?></td>
                    </tr>
                    <?php if (!empty($alasan_teks)): ?>
                    <tr>
                        <th>Alasan Penolakan</th>
                        <td><?php echo e($alasan_teks); ?></td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <p><a href="list.php" class="btn">&larr; Kembali ke daftar</a></p>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>