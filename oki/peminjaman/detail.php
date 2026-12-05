<?php
$page_title = "Detail Peminjaman";
$wajib_login = ['admin', 'oki'];
include __DIR__ . '/../../includes/header.php';

$id = (int)($_GET['id'] ?? 0);
$p = get_peminjaman($id);

if (!$p) {
    set_flash('error', 'Peminjaman tidak ditemukan.');
    redirect('oki/peminjaman/list.php');
}

$org_id = (int)($user['org'] ?? 0);

$is_pemilik = (
    $user['role'] === 'admin' ||
    (int)$p['id_organisasi_pemilik'] === $org_id
);

$is_peminjam = (
    $user['role'] === 'admin' ||
    (int)$p['id_organisasi_peminjam'] === $org_id
);

if (!$is_pemilik && !$is_peminjam) {
    set_flash('error', 'Anda tidak memiliki akses ke peminjaman ini.');
    redirect('oki/peminjaman/list.php');
}

$KOND = $KONDISI ?? ['baik', 'rusak ringan', 'rusak berat'];

$barang = item_peminjaman($p['id']);
$riwayat_kembali = riwayat_pengembalian($p['id']);
$riwayat_status = riwayat_peminjaman($p['id']);

$total_barang = 0;
$total_kembali = 0;
$total_sisa = 0;

foreach ($barang as $i) {
    $total_barang += (int)$i['jumlah'];
    $total_kembali += (int)$i['sudah_kembali'];
    $total_sisa += (int)$i['sisa_kembali'];
}

// Jumlah langkah yang sudah selesai untuk tiap status
$langkah_selesai = [
    'menunggu' => 1,
    'disetujui' => 2,
    'dipinjam' => 3,
    'selesai' => 4
][$p['status']] ?? 0;

$label = ['Pengajuan', 'Persetujuan', 'Serah Terima', 'Pengembalian'];
?>

<section class="pjd">

    <div class="pjd-head">
        <div class="pjd-judul">
            <h2>Detail Peminjaman #<?php echo (int)$p['id']; ?></h2>
            <?php echo badge(status_tampil($p)); ?>
        </div>

        <a href="list.php" class="btn btn-outline">&larr; Kembali</a>
    </div>

    <?php if (in_array($p['status'], ['ditolak', 'dibatalkan'], true)): ?>

        <div class="pjd-info-status">
            Pengajuan ini berstatus
            <strong><?php echo e($p['status']); ?></strong>.
            <?php if (!empty($p['alasan'])): ?>
                Keterangan: <?php echo e($p['alasan']); ?>
            <?php endif; ?>
        </div>

    <?php else: ?>

        <ol class="pjd-card pjd-langkah">
            <?php foreach ($label as $i => $l): ?>
                <?php
                $no = $i + 1;
                $kelas = '';
                $ket = 'Belum';

                if ($no <= $langkah_selesai) {
                    $kelas = 'selesai';
                    $ket = 'Selesai';
                } elseif ($no === $langkah_selesai + 1) {
                    $kelas = 'berjalan';
                    $ket = 'Sedang berjalan';
                }
                ?>
                <li class="<?php echo $kelas; ?>">
                    <?php echo $no . '. ' . e($l); ?>
                    <small><?php echo $ket; ?></small>
                </li>
            <?php endforeach; ?>
        </ol>

    <?php endif; ?>

    <div class="pjd-kolom">

        <div class="pjd-utama">

            <?php if ($is_pemilik && $p['status'] === 'menunggu'): ?>

                <div class="pjd-card">
                    <h3>Proses Pengajuan</h3>
                    <p class="pjd-muted">Tinjau permohonan sebelum memberikan keputusan.</p>

                    <form method="post" action="proses_aksi.php" class="pjd-baris">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                        <input type="hidden" name="aksi" value="setuju">

                        <button type="submit" class="pjd-setuju">Setujui Pengajuan</button>
                    </form>

                    <form method="post" action="proses_aksi.php" class="pjd-baris pjd-pisah">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                        <input type="hidden" name="aksi" value="tolak">

                        <label>
                            Alasan penolakan (wajib jika ditolak)
                            <input type="text" name="alasan" required>
                        </label>

                        <button type="submit" class="pjd-tolak">Tolak Pengajuan</button>
                    </form>
                </div>

            <?php elseif ($is_pemilik && $p['status'] === 'disetujui'): ?>

                <div class="pjd-card">
                    <h3>Serah Terima Barang</h3>
                    <p class="pjd-muted">Pengajuan telah disetujui. Silakan proses serah terima barang.</p>

                    <form method="post" action="proses_aksi.php" class="pjd-baris">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                        <input type="hidden" name="aksi" value="serah">

                        <label>
                            Kondisi keluar
                            <select name="kondisi" required>
                                <?php foreach ($KOND as $k): ?>
                                    <option value="<?php echo e($k); ?>"><?php echo e($k); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <button type="submit">Proses Serah Terima</button>
                    </form>
                </div>

            <?php elseif ($is_pemilik && $p['status'] === 'dipinjam'): ?>

                <?php if ($total_sisa > 0): ?>

                    <div class="pjd-card">
                        <h3>Pengembalian Barang</h3>
                        <p class="pjd-muted">
                            Isi jumlah yang dikembalikan sekarang. Biarkan 0 jika belum dikembalikan.
                            Pengembalian bisa dilakukan sebagian dan beberapa kali.
                        </p>

                        <form method="post" action="proses_aksi.php">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                            <input type="hidden" name="aksi" value="kembali">

                            <?php foreach ($barang as $i): ?>
                                <?php
                                $sisa = (int)$i['sisa_kembali'];
                                if ($sisa <= 0) continue;

                                $detail_id = (int)$i['id_detail'];
                                ?>

                                <div class="pjd-item">
                                    <div class="pjd-item-head">
                                        <strong><?php echo e($i['nama']); ?></strong>
                                        <span class="pjd-muted">
                                            Dipinjam <?php echo (int)$i['jumlah']; ?>
                                            &middot; Kembali <?php echo (int)$i['sudah_kembali']; ?>
                                            &middot; <strong>Sisa <?php echo $sisa; ?></strong>
                                        </span>
                                    </div>

                                    <input type="hidden"
                                        name="items[<?php echo $detail_id; ?>][id_detail]"
                                        value="<?php echo $detail_id; ?>">

                                    <div class="pjd-isian">
                                        <label>
                                            Jumlah
                                            <input type="number"
                                                name="items[<?php echo $detail_id; ?>][jumlah_kembali]"
                                                min="0"
                                                max="<?php echo $sisa; ?>"
                                                value="0">
                                        </label>

                                        <label>
                                            Kondisi kembali
                                            <select name="items[<?php echo $detail_id; ?>][kondisi_kembali]">
                                                <?php foreach ($KOND as $k): ?>
                                                    <option value="<?php echo e($k); ?>"><?php echo e($k); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>

                                        <label>
                                            Catatan kerusakan / keterangan
                                            <input type="text"
                                                name="items[<?php echo $detail_id; ?>][catatan_kerusakan]"
                                                placeholder="Opsional">
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>

                            <div class="pjd-kanan">
                                <button type="submit">Simpan Pengembalian</button>
                            </div>
                        </form>
                    </div>

                <?php else: ?>

                    <div class="pjd-info-status">Semua barang telah dikembalikan.</div>

                <?php endif; ?>

            <?php endif; ?>

            <div class="pjd-card">
                <h3>Daftar Barang</h3>

                <div class="table-responsive">
                    <table class="pjd-tabel">
                        <thead>
                            <tr>
                                <th>Barang</th>
                                <th>Jumlah</th>
                                <th>Kembali</th>
                                <th>Sisa</th>
                                <th>Kondisi keluar</th>
                                <th>Kondisi terakhir</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$barang): ?>
                                <tr>
                                    <td colspan="6">Tidak ada detail barang.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($barang as $i): ?>
                                    <tr>
                                        <td><?php echo e($i['nama']); ?></td>
                                        <td><?php echo (int)$i['jumlah']; ?></td>
                                        <td><?php echo (int)$i['sudah_kembali']; ?></td>
                                        <td><?php echo (int)$i['sisa_kembali']; ?></td>
                                        <td><?php echo e($i['kondisi_keluar'] ?: '-'); ?></td>
                                        <td><?php echo e($i['kondisi_terakhir'] ?: '-'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="pjd-card">
                <h3>Riwayat Pengembalian</h3>

                <?php if ($riwayat_kembali): ?>
                    <ul class="pjd-list">
                        <?php foreach ($riwayat_kembali as $r): ?>
                            <li>
                                <strong><?php echo e($r['nama']); ?></strong>
                                &times; <?php echo (int)$r['jumlah_kembali']; ?>
                                &middot; <?php echo e($r['kondisi_kembali']); ?>
                                <div class="pjd-muted">
                                    <?php echo e($r['waktu']); ?> &middot; <?php echo e($r['petugas']); ?>
                                </div>
                                <?php if (!empty($r['catatan_kerusakan'])): ?>
                                    <div class="pjd-muted">Catatan: <?php echo e($r['catatan_kerusakan']); ?></div>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="pjd-muted">Belum ada pengembalian barang.</p>
                <?php endif; ?>
            </div>

            <div class="pjd-card">
                <h3>Riwayat Status</h3>

                <?php if ($riwayat_status): ?>
                    <ul class="pjd-list">
                        <?php foreach ($riwayat_status as $l): ?>
                            <li>
                                <?php echo e($l['lama'] ?: 'baru'); ?> &rarr;
                                <strong><?php echo e($l['baru']); ?></strong>
                                <div class="pjd-muted">
                                    <?php echo e($l['waktu']); ?> &middot; <?php echo e($l['user_nama'] ?? 'Sistem'); ?>
                                </div>
                                <?php if (!empty($l['ket'])): ?>
                                    <div class="pjd-muted"><?php echo e($l['ket']); ?></div>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="pjd-muted">Belum ada riwayat perubahan status.</p>
                <?php endif; ?>
            </div>

        </div>

        <div class="pjd-samping">

            <div class="pjd-card pjd-angka">
                <div><strong><?php echo $total_barang; ?></strong><span class="pjd-muted">Dipinjam</span></div>
                <div><strong><?php echo $total_kembali; ?></strong><span class="pjd-muted">Kembali</span></div>
                <div><strong><?php echo $total_sisa; ?></strong><span class="pjd-muted">Sisa</span></div>
            </div>

            <div class="pjd-card">
                <h3>Informasi</h3>

                <dl class="pjd-data">
                    <div class="lebar">
                        <dt>Peminjam</dt>
                        <dd><strong><?php echo e($p['peminjam_nama'] ?? '-'); ?></strong></dd>
                    </div>
                    <div class="lebar">
                        <dt>Pemilik</dt>
                        <dd><strong><?php echo e($p['pemilik_nama'] ?? '-'); ?></strong></dd>
                    </div>
                    <div class="lebar">
                        <dt>Keperluan</dt>
                        <dd><?php echo nl2br(e($p['keperluan'] ?? '-')); ?></dd>
                    </div>
                    <div class="lebar">
                        <dt>Catatan tambahan</dt>
                        <dd><?php echo !empty($p['catatan']) ? nl2br(e($p['catatan'])) : '-'; ?></dd>
                    </div>
                    <div class="garis">
                        <dt>Pengajuan</dt>
                        <dd><?php echo tgl_id($p['tgl_pengajuan'] ?? null); ?></dd>
                    </div>
                    <div class="garis">
                        <dt>Pinjam</dt>
                        <dd><?php echo tgl_id($p['tgl_pinjam'] ?? null); ?></dd>
                    </div>
                    <div>
                        <dt>Rencana kembali</dt>
                        <dd><?php echo tgl_id($p['tgl_rencana'] ?? null); ?></dd>
                    </div>
                    <div>
                        <dt>Kembali aktual</dt>
                        <dd><?php echo tgl_id($p['tgl_aktual'] ?? null); ?></dd>
                    </div>
                </dl>
            </div>

        </div>
    </div>

</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>