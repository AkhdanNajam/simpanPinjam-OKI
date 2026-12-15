<?php
$page_title = "Barang Saya";
$wajib_login = ['oki'];
include __DIR__ . '/../../includes/header.php';

$flash = get_flash();
$milik = barang_milik($user['org']);
$pgMilik = paginate_array($milik, 10);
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
.tabel-barang td small.catatan { display: block; margin-top: 2px; line-height: 1.35; }
.tabel-barang td code { white-space: nowrap; }

@media (max-width: 700px) {
    .bar-barang-saya {
        display: flex;
        flex-direction: column;
        align-items: stretch;
        gap: .65rem;
    }
    .bar-barang-saya .btn-tambah-barang {
        width: 100%;
        height: 42px;
        justify-content: center;
    }

    /* Kartu Barang Saya di layar HP */
    .tabel-barang { table-layout: auto; min-width: 0 !important; }
    .tabel-barang colgroup,
    .tabel-barang thead { display: none; }
    .tabel-barang,
    .tabel-barang tbody,
    .tabel-barang tbody tr,
    .tabel-barang tbody td { display: block; }

    .tabel-barang tbody tr:not(.baris-kosong) {
        display: flex;
        flex-direction: column;
        margin-bottom: .9rem;
        padding: .95rem 1rem;
        border: 1px solid #d8e0ec;
        border-radius: 12px;
        background: #fff;
        box-shadow: 0 2px 8px rgba(15, 23, 42, .04);
    }
    .tabel-barang tbody td {
        display: grid;
        grid-template-columns: 7.6rem minmax(0, 1fr);
        align-items: center;
        gap: .5rem;
        padding: .35rem 0;
        border-bottom: 0;
        border-top: 1px dashed #eef2f7;
        text-align: left !important;
        overflow-wrap: anywhere;
    }
    .tabel-barang tbody td[data-label]::before {
        content: attr(data-label);
        color: var(--tinta-2);
        font-size: .8rem;
        font-weight: 700;
    }
    .tabel-barang tbody td[data-label="Nama Barang"] {
        order: -3;
        display: block;
        padding: 0 0 .5rem;
        margin-bottom: .1rem;
        border-top: 0;
    }
    .tabel-barang tbody td[data-label="Nama Barang"]::before {
        display: none;
    }
    .tabel-barang tbody td[data-label="Nama Barang"] > .nilai-barang {
        font-size: 1.05rem;
        font-weight: 700;
        color: var(--biru-tua);
        line-height: 1.35;
    }
    .tabel-barang tbody td[data-label="Nama Barang"] small.catatan {
        font-size: .82rem;
        font-weight: 400;
        color: var(--tinta-2);
        margin-top: .2rem;
    }
    .tabel-barang tbody td[data-label="Kode"] { order: -2; }
    .tabel-barang tbody td[data-label="Kode"] code { white-space: normal; overflow-wrap: anywhere; }
    .tabel-barang tbody td[data-label="Status"] { order: -1; }

    .tabel-barang tbody tr.baris-kosong td {
        display: block;
        border-top: 0;
        padding: 1rem 0;
        text-align: center !important;
        color: var(--tinta-2);
    }

    /* Tombol aksi 2x2 langsung di bagian bawah kartu */
    .tabel-barang tbody td.kolom-aksi {
        order: 10;
        display: block;
        padding: .65rem 0 0;
        margin-top: .35rem;
        border-top: 1px solid var(--garis);
    }
    .tabel-barang tbody td.kolom-aksi::before {
        display: none;
    }
    .tabel-barang .menu-titik {
        display: block;
        width: 100%;
    }
    .tabel-barang .btn-titik {
        display: none !important;
    }
    .tabel-barang .menu-titik-list,
    .tabel-barang .menu-titik-list[hidden] {
        display: grid !important;
        grid-template-columns: 1fr 1fr;
        gap: .5rem;
        position: static !important;
        top: auto !important;
        left: auto !important;
        min-width: 0;
        width: 100%;
        padding: 0;
        background: transparent;
        border: 0;
        border-radius: 0;
        box-shadow: none;
    }
    .tabel-barang .menu-titik-list > a,
    .tabel-barang .menu-titik-list > .menu-nonaktif,
    .tabel-barang .menu-titik-list > form button {
        justify-content: center;
        padding: .52rem .65rem;
        border-radius: 8px;
        font-size: .84rem;
        font-weight: 600;
        min-height: 38px;
    }
    .tabel-barang .menu-titik-list > a {
        background: #f3f6fb;
        border: 1px solid #d0d9e8;
        color: var(--biru-tua);
    }
    /* Tombol Ubah dibuat biru utama */
    .tabel-barang .menu-titik-list > a:nth-child(3) {
        background: var(--biru);
        border-color: var(--biru);
        color: #fff;
    }
    .tabel-barang .menu-titik-list > a:nth-child(3):hover {
        background: var(--biru-tua);
    }
    .tabel-barang .menu-titik-list > form {
        display: flex;
        width: 100%;
    }
    .tabel-barang .menu-titik-list > form button {
        width: 100%;
        background: #fff7ed;
        border: 1px solid #fed7aa;
        color: #9a3412;
    }
    .tabel-barang .menu-titik-list > .menu-nonaktif {
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        color: #94a3b8;
    }
}
</style>

<section>
    <div class="judul-bar bar-barang-saya">
        <h2>Barang Saya</h2>
        <a class="btn-icon btn-tambah-barang" href="tambah.php" title="Tambah Barang" aria-label="Tambah Barang"><i class="bi bi-plus-lg"></i> Tambah Barang</a>
    </div>

    <?php if ($flash): ?>
        <p class="flash flash-<?php echo e($flash['type']); ?>">
            <?php echo e($flash['pesan']); ?>
        </p>
    <?php endif; ?>

    <p class="catatan">Daftar barang milik OKI Anda. Setiap baris adalah satu unit barang fisik dengan kode barang sendiri.</p>

    <div class="table-responsive">
        <table class="tabel-barang">
            <colgroup>
                <col style="width:14%"><col style="width:20%"><col style="width:14%">
                <col style="width:18%"><col style="width:9%"><col style="width:10%">
                <col style="width:9%"><col style="width:6%">
            </colgroup>
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama Barang</th>
                    <th>Kategori</th>
                    <th>Penanggung Jawab</th>
                    <th class="tengah">Maks. hari</th>
                    <th>Kondisi</th>
                    <th class="tengah">Status</th>
                    <th class="tengah">Aksi</th>
                </tr>
            </thead>

            <tbody>
                <?php if (empty($pgMilik['rows'])): ?>
                    <tr class="baris-kosong">
                        <td colspan="8">
                            Belum ada barang. Silakan tambah lewat menu Tambah Barang.
                        </td>
                    </tr>

                <?php else: ?>
                    <?php foreach ($pgMilik['rows'] as $b): ?>
                        <?php
                        // status unit: tersedia / dipinjam / pemeliharaan / nonaktif
                        $aktif = $b['status'] !== 'nonaktif';
                        $sedangDipinjam = $b['status'] === 'dipinjam';
                        $lbl = $aktif ? 'Nonaktifkan' : 'Aktifkan';
                        ?>
                        <tr>
                            <td data-label="Kode"><span class="nilai-barang"><code><?php echo e($b['kode']); ?></code></span></td>
                            <td data-label="Nama Barang">
                                <span class="nilai-barang">
                                    <?php echo e($b['nama']); ?>
                                    <?php if (!empty($b['lokasi'])): ?><small class="catatan">Lokasi: <?php echo e($b['lokasi']); ?></small><?php endif; ?>
                                </span>
                            </td>
                            <td data-label="Kategori"><span class="nilai-barang"><?php echo e($b['kategori']); ?></span></td>
                            <td data-label="Penanggung Jawab">
                                <span class="nilai-barang">
                                    <?php echo e($b['pj_nama']); ?>
                                    <small class="catatan"><?php echo e($b['pj_telp']); ?></small>
                                </span>
                            </td>
                            <td data-label="Maks. hari" class="tengah"><span class="nilai-barang"><?php echo !empty($b['maks']) ? (int)$b['maks'] . ' hari' : '–'; ?></span></td>
                            <td data-label="Kondisi"><span class="nilai-barang"><?php echo e(label_kondisi($b['kondisi'])); ?></span></td>
                            <td data-label="Status" class="tengah"><span class="nilai-barang"><?php echo badge($b['status']); ?></span></td>

                            <td data-label="Aksi" class="kolom-aksi tengah">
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
    <?php echo render_pagination($pgMilik, 'barang'); ?>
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