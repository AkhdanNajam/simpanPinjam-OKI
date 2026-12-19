<?php
$page_title = "Detail Barang";
// $wajib_login sengaja TIDAK didefinisikan: detail barang bisa dilihat tamu (sama seperti katalog).
include __DIR__ . '/../includes/header.php';

$id = (int)($_GET['id'] ?? 0);
$b = get_barang($id);

$boleh = $b && (
    ($user && $user['role'] === 'admin') ||
    ($user && $user['role'] === 'oki' && $b['org'] === $user['org']) ||
    ($b['status'] !== 'nonaktif' && $b['org_verif'] === 'terverifikasi')
);

if (!$boleh) {
    set_flash('error', 'Barang tidak ditemukan.');
    redirect('katalog/list.php');
}

// Satu barang = satu unit fisik: hanya bisa dipinjam bila status 'tersedia' (sudah dikembalikan)
$milikSendiri = $user && $user['role'] === 'oki' && $b['org'] === $user['org'];
$barangTersedia = $b['status'] === 'tersedia' && $b['org_verif'] === 'terverifikasi';

$bisaPinjam = $user &&
    $user['role'] === 'oki' &&
    !$milikSendiri &&
    $barangTersedia;
?>

<section class="detail-page">

    <div class="detail-card">

        <div class="detail-heading">
            <h2>Detail Barang</h2>
            <a href="<?php echo $milikSendiri ? '../oki/barang/saya.php' : 'list.php'; ?>" class="btn btn-outline">&larr; Kembali</a>
        </div>

        <div class="detail-photo">
            <?php if (!empty($b['foto_url'])): ?>

                <img
                    src="<?php echo e($b['foto_url']); ?>"
                    alt="<?php echo e($b['nama']); ?>"
                >

            <?php else: ?>
                <div class="detail-photo-empty">
                    <span>&#128247;</span>
                    <small>Foto barang</small>
                </div>
            <?php endif; ?>
        </div>

        <div class="detail-info">

            <div class="detail-field">
                <label>Kode Barang</label>
                <div><code><?php echo e($b['kode']); ?></code></div>
            </div>

            <div class="detail-field">
                <label>Nama Barang</label>
                <div><?php echo e($b['nama']); ?></div>
            </div>

            <div class="detail-field">
                <label>Kategori</label>
                <div><?php echo e($b['kategori']); ?></div>
            </div>

            <div class="detail-field">
                <label>Status</label>
                <div><?php echo badge($b['status']); ?></div>
            </div>

            <div class="detail-field">
                <label>Kondisi</label>
                <div><?php echo e(label_kondisi($b['kondisi'])); ?></div>
            </div>

            <div class="detail-field">
                <label>Deskripsi</label>
                <div>
                    <?php echo !empty($b['deskripsi'])
                        ? nl2br(e($b['deskripsi']))
                        : 'Tidak ada deskripsi.'; ?>
                </div>
            </div>

            <div class="detail-field">
                <label>Lokasi Penyimpanan</label>
                <div>
                    <?php echo e($b['lokasi'] ?: '-'); ?>
                </div>
            </div>

            <div class="detail-field">
                <label>Pemilik</label>
                <div><?php echo e($b['org_nama']); ?></div>
            </div>

            <div class="detail-field">
                <label>Penanggung Jawab</label>
                <div>
                    <?php echo e($b['pj_nama']); ?>
                    <?php if (!empty($b['pj_telp'])): ?>
                        <br><small><?php echo e($b['pj_telp']); ?></small>
                    <?php endif; ?>
                </div>
            </div>

            <div class="detail-field">
                <label>Maksimal Peminjaman</label>
                <div><?php echo !empty($b['maks']) ? (int)$b['maks'] . ' Hari' : '-'; ?></div>
            </div>

            <div class="detail-action">

                <?php if ($bisaPinjam): ?>

                    <a class="btn"
                       href="../oki/peminjaman/ajukan.php?id=<?php echo (int)$b['id']; ?>">
                        Ajukan Peminjaman
                    </a>

                <?php elseif (!$user && $barangTersedia): ?>

                    <a class="btn" href="../login.php">
                        Login untuk Meminjam
                    </a>

                <?php elseif (!$milikSendiri && $b['status'] === 'dipinjam'): ?>

                    <p class="catatan" style="margin: 0;">Barang sedang dipinjam dan dapat dipinjam kembali setelah dikembalikan.</p>

                <?php endif; ?>
            </div>

        </div>
    </div>

</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>