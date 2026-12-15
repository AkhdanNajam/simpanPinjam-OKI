<?php
$page_title = "Notifikasi";
$wajib_login = ['oki'];
include __DIR__ . '/includes/header.php';
$mine = daftar_notifikasi($user['id']);
$pgNotif = paginate_array($mine, 10);
?>
<style>
/* Seluruh baris notifikasi bisa diklik */
.notif li { padding: 0; }
.notif li .notif-isi { padding: .75rem .9rem; }
.notif li a.notif-isi { display: block; color: inherit; text-decoration: none; }
.notif li a.notif-isi:hover { background: rgba(31, 58, 138, .06); }
.notif li a.notif-isi:hover .notif-lihat { text-decoration: underline; }
.notif .notif-lihat { color: var(--biru); font-weight: 600; white-space: nowrap; }
</style>
<section>
    <h2>Notifikasi</h2>
    <?php if (!$mine): ?>
        <p>Belum ada notifikasi.</p>
    <?php else: ?>
        <ul class="notif">
            <?php foreach ($pgNotif['rows'] as $n): ?>
                <?php $pid = (int)($n['pid'] ?? 0); ?>
                <li class="<?php echo $n['dibaca'] ? '' : 'baru'; ?>">
                    <?php if ($pid > 0): ?>
                        <a class="notif-isi" href="oki/peminjaman/detail.php?id=<?php echo $pid; ?>">
                    <?php else: ?>
                        <div class="notif-isi">
                    <?php endif; ?>
                        <strong><?php echo e($n['judul']); ?></strong>
                        <small><?php echo e($n['waktu']); ?></small><br>
                        <?php echo e($n['pesan']); ?>
                        <!-- <?php if ($pid > 0): ?><span class="notif-lihat">Lihat detail &rarr;</span><?php endif; ?> -->
                    <?php echo $pid > 0 ? '</a>' : '</div>'; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php echo render_pagination($pgNotif, 'notifikasi'); ?>
    <?php endif; ?>
</section>
<?php
// Tandai terbaca setelah ditampilkan (yang "baru" tetap terlihat pada kunjungan ini).
tandai_notif_dibaca($user['id']);
include __DIR__ . '/includes/footer.php';