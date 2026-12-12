<?php
$page_title  = "Detail Peminjaman";
$wajib_login = ['admin'];

require_once __DIR__ . '/../../includes/config.php';
// Jika ada file auth / fungsi get_peminjaman, item_peminjaman, riwayat_*, badge, dll.,
// pastikan sudah dimuat di config.php atau sebelum redirect/header.php.

$id = (int)($_GET['id'] ?? 0);

if ($id < 1) {
    set_flash('error', 'ID peminjaman tidak valid.');
    redirect('admin/peminjaman/list.php');
}

$p = get_peminjaman($id);

if (!$p) {
    set_flash('error', 'Data peminjaman tidak ditemukan.');
    redirect('admin/peminjaman/list.php');
}

$barang          = item_peminjaman($id);
$riwayat_kembali = riwayat_pengembalian($id);
$riwayat_status  = riwayat_peminjaman($id);

$status = (string)($p['status'] ?? '');

$total_barang  = count($barang);
$total_kembali = 0;
$total_sisa    = 0;

foreach ($barang as $i) {
    $total_kembali += (int)($i['sudah_kembali'] ?? 0);
    $total_sisa    += (int)($i['sisa_kembali'] ?? 0);
}

$urutan_status = ['menunggu', 'disetujui', 'dipinjam', 'selesai'];

$label_status = [
    'menunggu'  => 'Pengajuan',
    'disetujui' => 'Persetujuan',
    'dipinjam'  => 'Serah Terima',
    'selesai'   => 'Pengembalian',
];

$posisi = array_search($status, $urutan_status, true);

include __DIR__ . '/../../includes/header.php';
?>

<style>
.admin-detail {
    max-width: 1100px;
    margin: 0 auto;
}

.admin-detail-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.admin-detail-header h2 {
    margin: 0;
}

.admin-detail-card {
    background: var(--card-bg, #fff);
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 18px;
    margin-bottom: 18px;
}

.admin-detail-card h3 {
    margin: 0 0 14px;
}

.admin-detail-card p {
    line-height: 1.7;
    margin: 7px 0;
}

.admin-detail-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    margin: 18px 0;
}

.admin-detail-stat {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 16px;
}

.admin-detail-stat small {
    display: block;
    color: #64748b;
    margin-bottom: 6px;
}

.admin-detail-stat strong {
    font-size: 24px;
}

.admin-detail-timeline {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 8px;
    padding: 0;
    margin: 20px 0 4px;
    list-style: none;
}

.admin-detail-timeline li {
    text-align: center;
    color: #64748b;
    font-size: 13px;
}

.admin-detail-timeline li span {
    display: flex;
    width: 30px;
    height: 30px;
    margin: 0 auto 7px;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: #e2e8f0;
    color: #475569;
    font-weight: 600;
}

.admin-detail-timeline li.selesai span {
    background: #16a34a;
    color: white;
}

.admin-detail-timeline li.berikut {
    color: #15803d;
    font-weight: 600;
}

.admin-detail-timeline li.berikut span {
    outline: 3px solid #bbf7d0;
}

.admin-detail-table {
    width: 100%;
    border-collapse: collapse;
}

.admin-detail-table th,
.admin-detail-table td {
    padding: 11px;
    border-bottom: 1px solid #e2e8f0;
    text-align: left;
    vertical-align: top;
}

.admin-detail-table th {
    background: #f8fafc;
    white-space: nowrap;
}

.admin-detail-empty {
    color: #64748b;
}

.admin-detail-note {
    padding: 13px 15px;
    border-radius: 8px;
    background: #fffbeb;
    border: 1px solid #fde68a;
    margin-bottom: 18px;
}

@media (max-width: 700px) {
    .admin-detail-grid {
        grid-template-columns: 1fr;
    }

    .admin-detail-timeline {
        gap: 3px;
    }

    .admin-detail-timeline li {
        font-size: 11px;
    }

    .admin-detail-table {
        min-width: 650px;
    }
}
</style>

<section class="admin-detail">

    <div class="admin-detail-header">
        <div>
            <h2>Detail Peminjaman #<?php echo (int)$p['id']; ?></h2>
            <p><?php echo badge(status_tampil($p)); ?></p>
        </div>

        <a href="list.php" class="btn">&larr; Kembali</a>
    </div>

    <?php if (in_array($status, ['ditolak', 'dibatalkan'], true)): ?>

        <div class="admin-detail-note">
            Peminjaman berstatus <strong><?php echo e($status); ?></strong>.
            <?php if (!empty($p['alasan'])): ?>
                Keterangan: <?php echo e($p['alasan']); ?>
            <?php endif; ?>
        </div>

    <?php else: ?>

        <div class="admin-detail-card">
            <h3>Progres Peminjaman</h3>

            <ol class="admin-detail-timeline">
                <?php foreach ($urutan_status as $index => $kode): ?>
                    <?php
                    $selesai = $posisi !== false && $index < $posisi;
                    $berikut = $posisi !== false && $index === $posisi;
                    ?>
                    <li class="<?php echo $selesai ? 'selesai' : ''; ?> <?php echo $berikut ? 'berikut' : ''; ?>">
                        <span><?php echo $index + 1; ?></span>
                        <?php echo e($label_status[$kode]); ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>

    <?php endif; ?>

    <div class="admin-detail-grid">
        <div class="admin-detail-stat">
            <small>Total barang dipinjam</small>
            <strong><?php echo $total_barang; ?></strong>
        </div>

        <div class="admin-detail-stat">
            <small>Sudah dikembalikan</small>
            <strong><?php echo $total_kembali; ?></strong>
        </div>

        <div class="admin-detail-stat">
            <small>Belum dikembalikan</small>
            <strong><?php echo $total_sisa; ?></strong>
        </div>
    </div>

    <div class="admin-detail-card">
        <h3>Informasi Peminjaman</h3>

        <p>
            <strong>Organisasi Peminjam:</strong>
            <?php echo e($p['peminjam_nama'] ?? '-'); ?>
        </p>

        <p>
            <strong>Organisasi Pemilik:</strong>
            <?php echo e($p['pemilik_nama'] ?? '-'); ?>
        </p>

        <p>
            <strong>Keperluan:</strong><br>
            <?php echo nl2br(e($p['keperluan'] ?? '-')); ?>
        </p>

        <p>
            <strong>Catatan Tambahan:</strong><br>
            <?php echo !empty($p['catatan']) ? nl2br(e($p['catatan'])) : '-'; ?>
        </p>

        <p>
            <strong>Tanggal Pengajuan:</strong>
            <?php echo tgl_id($p['tgl_pengajuan'] ?? null); ?>
        </p>

        <p>
            <strong>Tanggal Pinjam:</strong>
            <?php echo tgl_id($p['tgl_pinjam'] ?? null); ?>
        </p>

        <p>
            <strong>Rencana Pengembalian:</strong>
            <?php echo tgl_id($p['tgl_rencana'] ?? null); ?>
        </p>

        <p>
            <strong>Tanggal Pengembalian Aktual:</strong>
            <?php echo tgl_id($p['tgl_aktual'] ?? null); ?>
        </p>

        <?php if (!empty($p['alasan'])): ?>
            <p>
                <strong>Alasan/Keterangan:</strong><br>
                <?php echo nl2br(e($p['alasan'])); ?>
            </p>
        <?php endif; ?>
    </div>

    <div class="admin-detail-card">
        <h3>Daftar Barang</h3>

        <div class="table-responsive">
            <table class="admin-detail-table">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Kode</th>
                        <th>Nama Barang</th>
                        <th>Persetujuan</th>
                        <th>Pengembalian</th>
                        <th>Kondisi Keluar</th>
                        <th>Kondisi Kembali Terakhir</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (!$barang): ?>
                        <tr>
                            <td colspan="7">Tidak ada detail barang.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($barang as $index => $item): ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td><code><?php echo e($item['kode'] ?? '-'); ?></code></td>
                                <td><?php echo e($item['nama'] ?? '-'); ?></td>
                                <td>
                                    <?php echo badge($item['status_persetujuan'] ?? '-'); ?>
                                    <?php if (!empty($item['alasan_penolakan'])): ?>
                                        <br><small class="admin-detail-empty"><?php echo e($item['alasan_penolakan']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (($item['status_persetujuan'] ?? '') !== 'disetujui'): ?>
                                        -
                                    <?php elseif ((int)($item['sudah_kembali'] ?? 0) === 1): ?>
                                        Sudah kembali
                                        <?php if (!empty($item['waktu_kembali'])): ?>
                                            <br><small class="admin-detail-empty"><?php echo e($item['waktu_kembali']); ?></small>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        Belum kembali
                                    <?php endif; ?>
                                </td>
                                <td><?php echo e(label_kondisi($item['kondisi_keluar'] ?? null)); ?></td>
                                <td><?php echo e(label_kondisi($item['kondisi_terakhir'] ?? null)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="admin-detail-card">
        <h3>Riwayat Pengembalian</h3>

        <?php if ($riwayat_kembali): ?>
            <div class="table-responsive">
                <table class="admin-detail-table">
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Barang</th>
                            <th>Kondisi</th>
                            <th>Catatan</th>
                            <th>Petugas</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($riwayat_kembali as $r): ?>
                            <tr>
                                <td><?php echo e($r['waktu']); ?></td>
                                <td><?php echo e($r['nama']); ?> <code><?php echo e($r['kode']); ?></code></td>
                                <td><?php echo e(label_kondisi($r['kondisi_kembali'])); ?></td>
                                <td><?php echo e($r['catatan_kerusakan'] ?: '-'); ?></td>
                                <td><?php echo e($r['petugas'] ?? '-'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="admin-detail-empty">Belum ada pengembalian barang.</p>
        <?php endif; ?>
    </div>

    <div class="admin-detail-card">
        <h3>Riwayat Status</h3>

        <?php if ($riwayat_status): ?>
            <ul class="notif">
                <?php foreach ($riwayat_status as $log): ?>
                    <li>
                        <small><?php echo e($log['waktu'] ?? '-'); ?></small>
                        &mdash;
                        <?php echo e($log['user_nama'] ?? 'Sistem'); ?>:
                        <?php echo e($log['lama'] ?: 'baru'); ?>
                        &rarr;
                        <strong><?php echo e($log['baru'] ?? '-'); ?></strong>

                        <?php if (!empty($log['ket'])): ?>
                            (<?php echo e($log['ket']); ?>)
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="admin-detail-empty">Belum ada riwayat perubahan status.</p>
        <?php endif; ?>
    </div>

    <a href="list.php" class="btn">&larr; Kembali ke Daftar Peminjaman</a>

</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>