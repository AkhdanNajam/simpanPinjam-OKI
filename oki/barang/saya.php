<?php
$page_title = "Barang Saya";
$wajib_login = ['oki'];
include __DIR__ . '/../../includes/header.php';

$flash = get_flash();
$milik = barang_milik($user['org']);
?>

<style>
/* Menu aksi titik tiga (dropdown memakai posisi fixed agar tidak terpotong oleh .table-responsive) */
.menu-titik { display: inline-block; }
.menu-titik .btn-titik {
    cursor: pointer; background: transparent; border: 0; box-shadow: none;
    color: #475569; padding: 6px 8px; border-radius: 6px; font-size: 18px; line-height: 1;
}
.menu-titik .btn-titik:hover,
.menu-titik .btn-titik[aria-expanded="true"] { background: #f1f5f9; color: #1e293b; }
.menu-titik-list {
    position: fixed; z-index: 1000; min-width: 190px; padding: 4px;
    background: #fff; border: 1px solid #e2e8f0; border-radius: 8px;
    box-shadow: 0 8px 24px rgba(0, 0, 0, .12);
}
.menu-titik-list[hidden] { display: none; }
.menu-titik-list form { margin: 0; }
.menu-titik-list a,
.menu-titik-list button,
.menu-titik-list .menu-nonaktif {
    display: flex; align-items: center; gap: 8px; width: 100%; box-sizing: border-box;
    padding: 8px 12px; background: none; border: 0; border-radius: 6px;
    color: #1e293b; font: inherit; text-align: left; text-decoration: none; cursor: pointer;
}
.menu-titik-list a:hover,
.menu-titik-list button:hover { background: #f1f5f9; }
.menu-titik-list .menu-nonaktif { color: #94a3b8; cursor: not-allowed; }
</style>

<section>
    <h2>Barang Saya</h2>

    <?php if ($flash): ?>
        <p class="flash flash-<?php echo e($flash['type']); ?>">
            <?php echo e($flash['pesan']); ?>
        </p>
    <?php endif; ?>

    <p>
        <a class="btn-icon btn-tambah-barang" href="tambah.php" title="Tambah Barang" aria-label="Tambah Barang"><i class="bi bi-plus-lg"></i> Tambah Barang</a>
    </p>

    <p class="catatan">Daftar barang milik OKI Anda. Setiap baris adalah satu unit barang fisik dengan kode barang sendiri.</p>

    <div class="table-responsive">
        <table class="tabel-barang">
            <colgroup>
                <col style="width:7%"><col style="width:10%"><col style="width:20%">
                <col style="width:10%"><col style="width:13%"><col style="width:6%">
                <col style="width:8%"><col style="width:9%"><col style="width:11%">
                <col style="width:6%">
            </colgroup>
            <thead>
                <tr>
                    <th>Foto</th>
                    <th>Kode</th>
                    <th>Nama Barang</th>
                    <th>Kategori</th>
                    <th>Penanggung Jawab</th>
                    <th class="tengah">Maks. hari</th>
                    <th>Kondisi</th>
                    <th>Status</th>
                    <th>Pemantauan</th>
                    <th class="tengah">Aksi</th>
                </tr>
            </thead>

            <tbody>
                <?php if (empty($milik)): ?>
                    <tr>
                        <td colspan="10">
                            Belum ada barang. Silakan tambah lewat menu Tambah Barang.
                        </td>
                    </tr>

                <?php else: ?>
                    <?php foreach ($milik as $b): ?>
                        <?php
                        // status unit: tersedia / dipinjam / pemeliharaan / nonaktif
                        $aktif = $b['status'] !== 'nonaktif';
                        $sedangDipinjam = $b['status'] === 'dipinjam';
                        $lbl = $aktif ? 'Nonaktifkan' : 'Aktifkan';
                        ?>
                        <tr>
                            <td>
                                <?php if (!empty($b['foto_url'])): ?>
                                    <img
                                        src="<?php echo e($b['foto_url']); ?>"
                                        alt="<?php echo e($b['nama']); ?>"
                                        style="width:70px;height:60px;object-fit:cover;border-radius:6px;"
                                    >
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>

                            <td><code><?php echo e($b['kode']); ?></code></td>
                            <td>
                                <?php echo e($b['nama']); ?>
                                <?php if (!empty($b['lokasi'])): ?><small class="catatan">Lokasi: <?php echo e($b['lokasi']); ?></small><?php endif; ?>
                            </td>
                            <td><?php echo e($b['kategori']); ?></td>
                            <td>
                                <?php echo e($b['pj_nama']); ?>
                                <small class="catatan"><?php echo e($b['pj_telp']); ?></small>
                            </td>
                            <td class="tengah"><?php echo !empty($b['maks']) ? (int)$b['maks'] : '–'; ?></td>
                            <td><?php echo e(label_kondisi($b['kondisi'])); ?></td>
                            <td><?php echo badge($b['status']); ?></td>

                            <td><?php echo $aktif ? badge(status_pantau($b)) : '-'; ?></td>

                            <td class="kolom-aksi tengah">
                                <div class="menu-titik">
                                    <button type="button" class="btn-titik" title="Aksi" aria-label="Aksi untuk <?php echo e($b['nama']); ?>" aria-haspopup="true" aria-expanded="false">
                                        <i class="bi bi-three-dots-vertical"></i>
                                    </button>

                                    <div class="menu-titik-list" role="menu" hidden>
                                        <a role="menuitem" href="<?php echo $base; ?>katalog/detail.php?id=<?php echo (int)$b['id']; ?>">
                                            <i class="bi bi-info-circle"></i> Detail
                                        </a>
                                        <a role="menuitem" href="<?php echo $base; ?>katalog/kalender.php?id=<?php echo (int)$b['id']; ?>">
                                            <i class="bi bi-calendar-event"></i> Kalender
                                        </a>
                                        <a role="menuitem" href="edit.php?id=<?php echo (int)$b['id']; ?>">
                                            <i class="bi bi-pencil-square"></i> Ubah
                                        </a>

                                        <?php if ($sedangDipinjam): ?>
                                            <span class="menu-nonaktif" title="Unit sedang dipinjam">
                                                <i class="bi bi-slash-circle"></i> Nonaktifkan
                                            </span>
                                        <?php else: ?>
                                            <form method="post" action="proses_aksi.php" class="inline" data-konfirmasi="<?php echo $lbl; ?> barang ini?">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="aksi" value="toggle">
                                                <input type="hidden" name="id" value="<?php echo (int)$b['id']; ?>">
                                                <button type="submit" role="menuitem">
                                                    <i class="bi <?php echo $aktif ? 'bi-slash-circle' : 'bi-check-circle'; ?>"></i> <?php echo $lbl; ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<script>
(function () {
    var terbuka = null;

    function tutup() {
        if (!terbuka) return;
        terbuka.list.hidden = true;
        terbuka.btn.setAttribute('aria-expanded', 'false');
        terbuka = null;
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.btn-titik');

        if (btn) {
            var list = btn.closest('.menu-titik').querySelector('.menu-titik-list');
            var sama = terbuka && terbuka.list === list;
            tutup();
            if (sama) return;

            list.hidden = false;
            btn.setAttribute('aria-expanded', 'true');

            // Posisi fixed mengikuti tombol; naik ke atas bila tidak muat di bawah
            var r = btn.getBoundingClientRect();
            var tinggi = list.offsetHeight, lebar = list.offsetWidth;
            var atas = r.bottom + 4;
            if (atas + tinggi > window.innerHeight - 8) atas = Math.max(8, r.top - tinggi - 4);
            var kiri = Math.max(8, Math.min(r.right - lebar, window.innerWidth - lebar - 8));
            list.style.top = atas + 'px';
            list.style.left = kiri + 'px';

            terbuka = { btn: btn, list: list };
            return;
        }

        // Klik di dalam menu (link / tombol) tetap diproses; klik di luar menutup
        if (!e.target.closest('.menu-titik-list')) tutup();
    });

    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') tutup(); });
    window.addEventListener('scroll', tutup, true);
    window.addEventListener('resize', tutup);
})();
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>