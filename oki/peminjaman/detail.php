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

// Hanya user OKI pemilik barang yang boleh memproses (admin hanya melihat)
$bisa_proses = $user['role'] === 'oki' && (int)$p['id_organisasi_pemilik'] === $org_id;

$KOND = $KONDISI ?? KONDISI_VALID;
function lbl_kondisi(?string $k): string {
    return $k ? ucfirst(str_replace('_', ' ', $k)) : '-';
}

function foto_item(array $item): string {
    if (!empty($item['foto_url'])) {
        return (string)$item['foto_url'];
    }
    if (function_exists('url_foto_barang')) {
        $u = url_foto_barang($item['foto_raw'] ?? $item['url_foto'] ?? null);
        if ($u !== '') return $u;
    }
    return "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='125' height='125' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='1.5'%3E%3Crect x='3' y='3' width='18' height='18' rx='3'/%3E%3Ccircle cx='8.5' cy='8.5' r='1.5'/%3E%3Cpath d='M3 17l5-5 4 4 3-3 6 6'/%3E%3C/svg%3E";
}

$barang = item_peminjaman($p['id']);
$riwayat_kembali = riwayat_pengembalian($p['id']);
$riwayat_status = riwayat_peminjaman($p['id']);

// Satu baris = satu unit fisik
$total_barang = count($barang);
$total_kembali = 0;
$total_sisa = 0;
$barang_disetujui = [];
$barang_belum_kembali = [];

foreach ($barang as $i) {
    $total_kembali += (int)$i['sudah_kembali'];
    $total_sisa += (int)$i['sisa_kembali'];
    if ($i['status_persetujuan'] === 'disetujui') $barang_disetujui[] = $i;
    if ((int)$i['sisa_kembali'] === 1) $barang_belum_kembali[] = $i;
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

<style>
.pjd-thumb {
    width: 76px;
    height: 76px;
    object-fit: cover;
    border-radius: 10px;
    border: 1px solid #e2e8f0;
    background: #f8fafc;
    flex-shrink: 0;
}
.pjd-thumb-sm {
    width: 38px;
    height: 38px;
    object-fit: cover;
    border-radius: 6px;
    border: 1px solid #e2e8f0;
    background: #f8fafc;
    flex-shrink: 0;
}
.pjd-item-flex {
    display: flex;
    align-items: center;
    gap: 12px;
    flex: 1 1 auto;
    min-width: 0;
}
.pjd-barang-cell {
    display: flex;
    align-items: center;
    gap: 10px;
}
@media (max-width: 520px) {
    .pjd-thumb { width: 56px; height: 56px; }
    .pjd-item-flex { gap: 10px; }
}
</style>

<section class="pjd">

    <div class="pjd-head">
        <div class="pjd-judul">
            <h2>Detail Peminjaman #<?php echo (int)$p['id']; ?></h2>
            <?php echo badge(status_tampil($p)); ?>
        </div>

        <a href="list.php" class="btn btn-outline">&larr; Kembali</a>
    </div>

    <?php $flash = get_flash(); if ($flash): ?>
        <p class="flash flash-<?php echo e($flash['type']); ?>"><?php echo e($flash['pesan']); ?></p>
    <?php endif; ?>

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

            <?php if ($bisa_proses && $p['status'] === 'menunggu'): ?>

                <div class="pjd-card">
                    <h3>Proses Pengajuan</h3>
                    <p class="pjd-muted">
                        Putuskan tiap barang. Penolakan wajib disertai alasan.
                        Pengajuan disetujui bila minimal satu barang disetujui.
                    </p>

                    <form method="post" action="proses_aksi.php" id="form-putuskan">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                        <input type="hidden" name="aksi" value="putuskan">

                        <div class="pjd-putus-daftar">
                            <?php foreach ($barang as $i): ?>
                                <?php $d = (int)$i['id_detail']; ?>
                                <div class="pjd-putus">
                                    <div class="pjd-putus-baris">
                                        <div class="pjd-item-flex">
                                            <img src="<?php echo e(foto_item($i)); ?>" alt="<?php echo e($i['nama']); ?>" class="pjd-thumb">
                                            <div class="pjd-putus-info">
                                                <strong><?php echo e($i['nama']); ?></strong>
                                                <code><?php echo e($i['kode']); ?></code>
                                                <div class="pjd-muted">Kondisi saat ini: <?php echo e(lbl_kondisi($i['kondisi_barang'])); ?></div>
                                            </div>
                                        </div>

                                        <div class="pjd-seg" role="radiogroup" aria-label="Keputusan untuk <?php echo e($i['nama']); ?> <?php echo e($i['kode']); ?>">
                                            <label class="seg-setuju">
                                                <input type="radio" name="keputusan[<?php echo $d; ?>][status]" value="disetujui" checked>
                                                <span>Setujui</span>
                                            </label>
                                            <label class="seg-tolak">
                                                <input type="radio" name="keputusan[<?php echo $d; ?>][status]" value="ditolak">
                                                <span>Tolak</span>
                                            </label>
                                        </div>
                                    </div>

                                    <label class="pjd-alasan" hidden>
                                        <span class="sr-only">Alasan penolakan <?php echo e($i['nama']); ?> <?php echo e($i['kode']); ?></span>
                                        <input type="text" name="keputusan[<?php echo $d; ?>][alasan]" maxlength="300" placeholder="Alasan penolakan">
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="pjd-putus-foot">
                            <span class="pjd-muted" id="ringkas-putus" aria-live="polite">
                                <?php echo count($barang); ?> disetujui, 0 ditolak
                            </span>
                            <button type="submit" class="pjd-simpan">Simpan keputusan</button>
                        </div>
                    </form>
                </div>

                <script>
                (function () {
                    var form = document.getElementById('form-putuskan');
                    var ringkas = document.getElementById('ringkas-putus');

                    function hitung() {
                        var setuju = form.querySelectorAll('input[type=radio][value=disetujui]:checked').length;
                        var tolak = form.querySelectorAll('input[type=radio][value=ditolak]:checked').length;
                        ringkas.textContent = setuju + ' disetujui, ' + tolak + ' ditolak';
                    }

                    form.querySelectorAll('.pjd-putus').forEach(function (box) {
                        var wrap = box.querySelector('.pjd-alasan');
                        var inp = wrap.querySelector('input');
                        box.addEventListener('change', function (e) {
                            if (e.target.type !== 'radio') return;
                            var tolak = e.target.value === 'ditolak';
                            wrap.hidden = !tolak;
                            inp.required = tolak;
                            if (tolak) inp.focus(); else inp.value = '';
                            hitung();
                        });
                    });
                })();
                </script>

            <?php elseif ($bisa_proses && $p['status'] === 'disetujui'): ?>

                <div class="pjd-card">
                    <h3>Serah Terima Barang</h3>
                    <p class="pjd-muted">
                        Pengajuan telah disetujui. Catat kondisi setiap barang saat diserahkan,
                        lalu proses serah terima.
                    </p>

                    <form method="post" action="proses_aksi.php">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                        <input type="hidden" name="aksi" value="serah">

                        <?php foreach ($barang_disetujui as $i): ?>
                            <?php $d = (int)$i['id_detail']; ?>
                            <div class="pjd-item">
                                <div class="pjd-item-head pjd-item-flex">
                                    <img src="<?php echo e(foto_item($i)); ?>" alt="<?php echo e($i['nama']); ?>" class="pjd-thumb-sm">
                                    <div>
                                        <strong><?php echo e($i['nama']); ?></strong>
                                        <code><?php echo e($i['kode']); ?></code>
                                    </div>
                                </div>
                                <div class="pjd-isian">
                                    <label>
                                        Kondisi keluar
                                        <select name="kondisi[<?php echo $d; ?>]" required>
                                            <?php foreach ($KOND as $k): ?>
                                                <option value="<?php echo e($k); ?>" <?php echo $k === $i['kondisi_barang'] ? 'selected' : ''; ?>>
                                                    <?php echo e(lbl_kondisi($k)); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <div class="pjd-kanan">
                            <button type="submit">Proses Serah Terima</button>
                        </div>
                    </form>
                </div>

            <?php elseif ($bisa_proses && $p['status'] === 'dipinjam'): ?>

                <?php if ($barang_belum_kembali): ?>

                    <div class="pjd-card">
                        <h3>Pengembalian Barang</h3>
                        <p class="pjd-muted">
                            Centang barang yang dikembalikan sekarang dan isi kondisinya.
                            Pengembalian bisa dilakukan sebagian dan beberapa kali.
                        </p>

                        <form method="post" action="proses_aksi.php">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                            <input type="hidden" name="aksi" value="kembali">

                            <?php foreach ($barang_belum_kembali as $i): ?>
                                <?php
                                $d = (int)$i['id_detail'];
                                $kond_awal = $i['kondisi_keluar'] ?: $i['kondisi_barang'];
                                ?>

                                <div class="pjd-item">
                                    <div class="pjd-item-head pjd-item-flex">
                                        <img src="<?php echo e(foto_item($i)); ?>" alt="<?php echo e($i['nama']); ?>" class="pjd-thumb-sm">
                                        <div>
                                            <strong><?php echo e($i['nama']); ?></strong>
                                            <code><?php echo e($i['kode']); ?></code>
                                            <span class="pjd-muted">Kondisi keluar: <?php echo e(lbl_kondisi($i['kondisi_keluar'])); ?></span>
                                        </div>
                                    </div>

                                    <input type="hidden"
                                        name="items[<?php echo $d; ?>][id_detail]"
                                        value="<?php echo $d; ?>">

                                    <div class="pjd-isian">
                                        <label>
                                            <input type="checkbox" name="items[<?php echo $d; ?>][kembali]" value="1">
                                            Dikembalikan
                                        </label>

                                        <label>
                                            Kondisi kembali
                                            <select name="items[<?php echo $d; ?>][kondisi_kembali]">
                                                <?php foreach ($KOND as $k): ?>
                                                    <option value="<?php echo e($k); ?>" <?php echo $k === $kond_awal ? 'selected' : ''; ?>>
                                                        <?php echo e(lbl_kondisi($k)); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>

                                        <label>
                                            Catatan kerusakan / keterangan
                                            <input type="text"
                                                name="items[<?php echo $d; ?>][catatan_kerusakan]"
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
                                <th>Kode</th>
                                <th>Barang</th>
                                <th>Persetujuan</th>
                                <th>Kondisi keluar</th>
                                <th>Pengembalian</th>
                                <th>Kondisi kembali</th>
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
                                        <td><code><?php echo e($i['kode']); ?></code></td>
                                        <td>
                                            <div class="pjd-barang-cell">
                                                <img src="<?php echo e(foto_item($i)); ?>" alt="<?php echo e($i['nama']); ?>" class="pjd-thumb-sm">
                                                <span><?php echo e($i['nama']); ?></span>
                                            </div>
                                        </td>
                                        <td>
                                            <?php echo badge($i['status_persetujuan']); ?>
                                            <?php if (!empty($i['alasan_penolakan'])): ?>
                                                <small class="pjd-muted"><?php echo e($i['alasan_penolakan']); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo e(lbl_kondisi($i['kondisi_keluar'])); ?></td>
                                        <td>
                                            <?php if ($i['status_persetujuan'] !== 'disetujui'): ?>
                                                -
                                            <?php elseif ((int)$i['sudah_kembali'] === 1): ?>
                                                Sudah kembali
                                                <small class="pjd-muted"><?php echo e($i['waktu_kembali']); ?></small>
                                            <?php else: ?>
                                                Belum kembali
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php echo e(lbl_kondisi($i['kondisi_kembali'])); ?>
                                            <?php if (!empty($i['catatan_kerusakan'])): ?>
                                                <small class="pjd-muted"><?php echo e($i['catatan_kerusakan']); ?></small>
                                            <?php endif; ?>
                                        </td>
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
                                <code><?php echo e($r['kode']); ?></code>
                                &middot; <?php echo e(lbl_kondisi($r['kondisi_kembali'])); ?>
                                <div class="pjd-muted">
                                    <?php echo e($r['waktu']); ?> &middot; diterima oleh <?php echo e($r['petugas'] ?? '-'); ?>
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
                <div><strong><?php echo $total_barang; ?></strong><span class="pjd-muted">Barang</span></div>
                <div><strong><?php echo $total_kembali; ?></strong><span class="pjd-muted">Kembali</span></div>
                <div><strong><?php echo $total_sisa; ?></strong><span class="pjd-muted">Belum kembali</span></div>
            </div>

            <div class="pjd-card">
                <h3>Informasi</h3>

                <dl class="pjd-data">
                    <div class="lebar">
                        <dt>Peminjam</dt>
                        <dd><strong><?php echo e($p['peminjam_nama'] ?? '-'); ?></strong></dd>
                    </div>
                    <div class="lebar">
                        <dt>Diajukan oleh</dt>
                        <dd><?php echo e($p['user_peminjam_nama'] ?? '-'); ?></dd>
                    </div>
                    <div class="lebar">
                        <dt>Penanggung jawab peminjaman</dt>
                        <dd>
                            <?php echo e($p['pj_nama'] ?? '-'); ?>
                            <?php if (!empty($p['pj_telp'])): ?>
                                <br><small><?php echo e($p['pj_telp']); ?></small>
                            <?php endif; ?>
                        </dd>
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
                        <dd>
                            <?php echo tgl_id($p['tgl_aktual'] ?? null); ?>
                            <?php if (!empty($p['is_terlambat']) && (int)($p['hari_terlambat'] ?? 0) > 0): ?>
                                <br><small class="pjd-muted">Terlambat <?php echo (int)$p['hari_terlambat']; ?> hari</small>
                            <?php endif; ?>
                        </dd>
                    </div>
                </dl>
            </div>

        </div>
    </div>

</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>