<?php
$page_title  = "Peminjaman";
$wajib_login = ['admin'];

require_once __DIR__ . '/../../includes/header.php';

$flash = get_flash();
$semua = daftar_peminjaman('semua');
$KOND  = $KONDISI ?? [];

// Filter dan pencarian
$cari   = trim($_GET['q'] ?? '');
$status = trim($_GET['status'] ?? '');

// Daftar status
$daftar_status = [];
foreach ($semua as $p) {
    $s = status_tampil($p);
    $daftar_status[$s] = $s;
}
ksort($daftar_status);

// Filter data peminjaman
$cari_lower = strtolower($cari);
$tersaring  = array_values(array_filter($semua, function ($p) use ($cari_lower, $status) {
    if ($status !== '' && status_tampil($p) !== $status) {
        return false;
    }

    if ($cari_lower !== '') {
        $gudang = strtolower(
            ($p['item_teks'] ?? '') . ' ' .
            ($p['keperluan'] ?? '') . ' ' .
            ($p['peminjam_nama'] ?? '') . ' ' .
            ($p['pemilik_nama'] ?? '')
        );

        if (strpos($gudang, $cari_lower) === false) {
            return false;
        }
    }

    return true;
}));

// Pagination: tampilkan 10 peminjaman terbaru per halaman
$pgPinjam = paginate_array($tersaring, 10);

// Fungsi tabel peminjaman
function tabel_pinjam(array $rows, string $mode, array $KOND): void
{
    $judul_kolom = $mode === 'masuk'
        ? 'Peminjam'
        : ($mode === 'keluar'
            ? 'Pemilik'
            : 'Peminjam → Pemilik');
    ?>
    <div class="table-responsive">
        <table class="tabel-admin-pinjam">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Barang</th>
                    <th><?php echo e($judul_kolom); ?></th>
                    <th>Tanggal</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr class="baris-kosong">
                    <td colspan="6">Belum ada data.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($rows as $p): ?>
                    <?php
                    $id = (int) ($p['id_peminjaman'] ?? $p['id'] ?? 0);

                    if ($mode === 'masuk') {
                        $pihak = e($p['peminjam_nama'] ?? '-');
                    } elseif ($mode === 'keluar') {
                        $pihak = e($p['pemilik_nama'] ?? '-');
                    } else {
                        $pihak = e($p['peminjam_nama'] ?? '-') . ' → ' . e($p['pemilik_nama'] ?? '-');
                    }

                    $tgl_kembali = $p['tgl_kembali_rencana'] ?? $p['tgl_rencana'] ?? '';
                    $alasan_teks = $p['alasan_penolakan'] ?? $p['alasan'] ?? '';
                    ?>
                    <tr>
                        <td data-label="ID"><span>#<?php echo $id; ?></span></td>
                        <td data-label="Barang">
                            <span class="ap-barang"><?php echo e($p['item_teks'] ?? '-'); ?></span>
                            <?php if (!empty($p['keperluan'])): ?>
                                <small class="catatan"><?php echo e($p['keperluan']); ?></small>
                            <?php endif; ?>
                        </td>
                        <td data-label="<?php echo e($judul_kolom); ?>"><span><?php echo $pihak; ?></span></td>
                        <td data-label="Tanggal">
                            <span>
                                <?php echo tgl_id($p['tgl_pinjam'] ?? ''); ?>
                                –
                                <?php echo tgl_id($tgl_kembali); ?>
                            </span>
                        </td>
                        <td data-label="Status">
                            <span>
                                <?php echo badge(status_tampil($p)); ?>
                                <?php if ($alasan_teks !== ''): ?>
                                    <br>
                                    <small class="catatan"><?php echo e($alasan_teks); ?></small>
                                <?php endif; ?>
                            </span>
                        </td>
                        <td data-label="Aksi" class="kolom-aksi">
                            <?php if ($id > 0): ?>
                                <a
                                    href="detail.php?id=<?php echo $id; ?>"
                                    class="btn-icon btn-detail"
                                    title="Lihat Detail"
                                    aria-label="Lihat Detail"
                                >
                                    <i class="bi bi-info-circle"></i>
                                </a>
                            <?php else: ?>
                                <span>-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}
?>
<style>
.tabel-admin-pinjam td small.catatan { display: block; margin-top: 2px; line-height: 1.35; }

@media (max-width: 700px) {
    .filter-admin-pinjam > div {
        grid-column: 1 / -1;
    }
    .filter-admin-pinjam .filter-aksi {
        grid-column: 1 / -1;
        display: flex;
        width: 100%;
        gap: .5rem;
    }
    .filter-admin-pinjam .btn-cari {
        flex: 1;
        width: auto;
        height: 42px;
        gap: 6px;
        padding: 0 1rem;
        font-weight: 600;
    }
    .filter-admin-pinjam .btn-cari::after {
        content: "Filter Peminjaman";
        font-size: .9rem;
    }
    .filter-admin-pinjam .btn-reset {
        flex: 0 0 44px;
        width: 44px;
        height: 42px;
    }

    .tabel-admin-pinjam { table-layout: auto; min-width: 0 !important; }
    .tabel-admin-pinjam thead { display: none; }
    .tabel-admin-pinjam,
    .tabel-admin-pinjam tbody,
    .tabel-admin-pinjam tbody tr,
    .tabel-admin-pinjam tbody td { display: block; }

    .tabel-admin-pinjam tbody tr:not(.baris-kosong) {
        display: flex;
        flex-direction: column;
        margin-bottom: .9rem;
        padding: .95rem 1rem;
        border: 1px solid #d8e0ec;
        border-radius: 12px;
        background: #fff;
        box-shadow: 0 2px 8px rgba(15, 23, 42, .04);
    }
    .tabel-admin-pinjam tbody td {
        display: grid;
        grid-template-columns: 7.8rem minmax(0, 1fr);
        align-items: center;
        gap: .5rem;
        padding: .35rem 0;
        border-bottom: 0;
        border-top: 1px dashed #eef2f7;
        text-align: left !important;
        overflow-wrap: anywhere;
    }
    .tabel-admin-pinjam tbody td[data-label]::before {
        content: attr(data-label);
        color: var(--tinta-2);
        font-size: .8rem;
        font-weight: 700;
    }
    .tabel-admin-pinjam tbody td[data-label="Barang"] {
        order: -3;
        display: block;
        padding: 0 0 .5rem;
        margin-bottom: .1rem;
        border-top: 0;
    }
    .tabel-admin-pinjam tbody td[data-label="Barang"]::before { display: none; }
    .tabel-admin-pinjam tbody td[data-label="Barang"] .ap-barang {
        display: block;
        font-size: 1.02rem;
        font-weight: 700;
        color: var(--biru-tua);
        line-height: 1.35;
    }
    .tabel-admin-pinjam tbody td[data-label="Barang"] small.catatan {
        font-size: .82rem;
        font-weight: 400;
        color: var(--tinta-2);
        margin-top: .2rem;
    }
    .tabel-admin-pinjam tbody td[data-label="ID"] { order: -2; }
    .tabel-admin-pinjam tbody td[data-label="Status"] { order: -1; }

    .tabel-admin-pinjam tbody tr.baris-kosong td {
        display: block;
        border-top: 0;
        padding: 1rem 0;
        text-align: center !important;
        color: var(--tinta-2);
    }

    .tabel-admin-pinjam tbody td.kolom-aksi {
        order: 10;
        display: block;
        padding: .65rem 0 0;
        margin-top: .35rem;
        border-top: 1px solid var(--garis);
    }
    .tabel-admin-pinjam tbody td.kolom-aksi::before { display: none; }
    .tabel-admin-pinjam .btn-icon.btn-detail {
        width: 100%;
        height: 40px;
        gap: 6px;
        background: var(--biru);
        font-size: .95rem;
    }
    .tabel-admin-pinjam .btn-icon.btn-detail::after {
        content: "Lihat Detail";
        font-size: .85rem;
        font-weight: 600;
    }
}
</style>

<section>
    <h2>Peminjaman</h2>

    <?php if ($flash): ?>
        <p class="flash flash-<?php echo e($flash['type']); ?>">
            <?php echo e($flash['pesan']); ?>
        </p>
    <?php endif; ?>

    <!-- Filter dan pencarian -->
    <form method="get" class="filter-bar filter-admin-pinjam">
        <div>
            <label for="q">Cari barang / keperluan / OKI</label>
            <input
                type="text"
                id="q"
                name="q"
                placeholder="Cari barang, keperluan, atau nama..."
                value="<?php echo e($cari); ?>"
            >
        </div>

        <div>
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">Semua status</option>
                <?php foreach ($daftar_status as $s): ?>
                    <option
                        value="<?php echo e($s); ?>"
                        <?php echo $s === $status ? 'selected' : ''; ?>
                    >
                        <?php echo e($s); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-aksi">
            <button type="submit" class="btn-icon btn-cari" title="Filter" aria-label="Filter"><i class="bi bi-search"></i></button>
            <?php if ($cari !== '' || $status !== ''): ?>
                <a href="list.php" class="btn-icon btn-reset" title="Reset" aria-label="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
            <?php endif; ?>
        </div>
    </form>

    <h3>
        Daftar Peminjaman
        (<?php echo $pgPinjam['total']; ?> dari <?php echo count($semua); ?>)
    </h3>

    <?php tabel_pinjam($pgPinjam['rows'], 'semua', $KOND); ?>
    <?php echo render_pagination($pgPinjam, 'peminjaman'); ?>
<!--  --></section>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>